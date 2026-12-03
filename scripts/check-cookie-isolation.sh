#!/usr/bin/env bash
# Vérifie, avec curl et un pot à cookies, l'isolation des cookies entre hôtes sur la pile Docker EN COURS
# (ADR 003, S3, S4). Lecture seule : seulement des GET sur la page d'accueil de chaque hôte.
#
# Usage : scripts/check-cookie-isolation.sh [--cacert docker/.local/caddy-root.crt]   (après `make up` et `make trust`)
# Les hôtes et le port viennent de .env.docker (APP_HOST, ADMIN_HOST, GUEST_DOMAIN, HTTPS_PORT).
set -euo pipefail

cd "$(dirname "$0")/.."
# Lecture ciblée de 4 variables : le fichier n'est jamais exécuté.
env_value() { grep -E "^$1=" .env.docker | tail -1 | cut -d= -f2- | tr -d '"'; }
APP_HOST=$(env_value APP_HOST); ADMIN_HOST=$(env_value ADMIN_HOST)
GUEST_DOMAIN=$(env_value GUEST_DOMAIN); HTTPS_PORT=$(env_value HTTPS_PORT)

curl_opts=(--silent --show-error --max-time 10)
[ "${1:-}" = "--cacert" ] && curl_opts+=(--cacert "${2:?chemin du certificat}") || curl_opts+=(--cacert docker/.local/caddy-root.crt)

jar=$(mktemp)
trap 'rm -f "$jar"' EXIT
fail=0
ok() { echo "OK   $*"; }
ko() { echo "KO   $*"; fail=1; }

# Un nom de cookie de session par groupe d'hôtes (les deux sites invités partagent le leur).
expected_cookie() {
	case $1 in
	"$APP_HOST") echo __Host-app-session ;;
	"$ADMIN_HOST") echo __Host-admin-session ;;
	*) echo __Host-guest-session ;;
	esac
}

hosts=("$APP_HOST" "$ADMIN_HOST" "demo.$GUEST_DOMAIN" "autre.$GUEST_DOMAIN")

# 1. Un même « navigateur » (un seul pot) visite chaque hôte.
for host in "${hosts[@]}"; do
	code=$(curl "${curl_opts[@]}" -c "$jar" -b "$jar" -o /dev/null -w '%{http_code}' "https://$host:$HTTPS_PORT/")
	[ "$code" = 200 ] && ok "GET $host -> 200" || ko "GET $host -> $code (attendu 200)"
done

# 2. Format du pot : `#HttpOnly_<hôte>  <sous-domaines TRUE|FALSE>  <chemin>  <secure>  <expire>  <nom>  <valeur>`.
rows=$(grep -v '^# ' "$jar" | grep -v '^$' || true)

while IFS=$'\t' read -r domain subdomains path secure _ name _; do
	[ -n "$domain" ] || continue
	host=${domain#\#HttpOnly_}
	label="$name sur $host"
	[ "$subdomains" = FALSE ] && ok "$label : sans Domain (host-only)" || ko "$label : Domain présent (partagé avec les sous-domaines)"
	[ "$path" = / ] && ok "$label : Path=/" || ko "$label : Path=$path"
	[ "$secure" = TRUE ] && ok "$label : Secure" || ko "$label : pas Secure"
	if [ "$name" != XSRF-TOKEN ]; then
		[ "$name" = "$(expected_cookie "$host")" ] && ok "$label : cookie $name (préfixe __Host-, nom du groupe)" || ko "$label : nom attendu $(expected_cookie "$host")"
		[[ "$domain" == \#HttpOnly_* ]] && ok "$label : HttpOnly" || ko "$label : pas HttpOnly"
	fi
done <<<"$rows"

# 3. Chaque hôte a ses propres cookies, de valeurs distinctes ; aucun n'est envoyé ailleurs.
session_values=$(awk -F'\t' '$6 ~ /^__Host-/ {print $7}' <<<"$rows" | sort)
[ "$(wc -l <<<"$session_values" | tr -d ' ')" = "${#hosts[@]}" ] && ok "${#hosts[@]} cookies de session, un par hôte" || ko "nombre de cookies de session inattendu"
[ "$(uniq <<<"$session_values" | wc -l | tr -d ' ')" = "${#hosts[@]}" ] && ok "valeurs de session toutes différentes" || ko "valeurs de session partagées"

for host in "${hosts[@]}"; do
	sent=$(curl "${curl_opts[@]}" -b "$jar" -o /dev/null -v "https://$host:$HTTPS_PORT/" 2>&1 | grep -i '^> cookie:' || true)
	count=$(grep -o '__Host-[^=]*=' <<<"$sent" | wc -l | tr -d ' ')
	[ "$count" = 1 ] && ok "requête vers $host : 1 seul cookie de session envoyé" || ko "requête vers $host : $count cookies de session envoyés (attendu 1)"
done

exit "$fail"
