#!/usr/bin/env bash
# Test de table de changes.sh (tâche 6c) : entrée (un chemin par ligne) => sorties lint/types/tests/bundle/image.
# Sans dépendance : lancé par le job `changes` et en local (`.github/scripts/changes.test.sh`).
set -uo pipefail
dir="$(cd "$(dirname "$0")" && pwd)"
fail=0

# check <nom> <entrée> <attendu : lint types tests bundle image, en 0/1>
check() {
  local name="$1" input="$2" expected="$3" out got
  out="$(printf '%b' "$input" | "$dir/changes.sh")"
  got="$(printf '%s\n' "$out" | sed 's/^[a-z]*=//' | sed 's/true/1/; s/false/0/' | tr '\n' ' ' | sed 's/ $//')"
  if [ "$got" != "$expected" ]; then
    echo "FAIL $name : attendu '$expected', obtenu '$got'"
    fail=1
  else
    echo "ok   $name"
  fi
}

check "docs"            'docs/a.md\nREADME.md\n'                   "1 0 0 0 0"
check "renovate"        'renovate.json\n'                          "1 0 0 0 0"
check "vue"             'resources/views/app.blade.php\n'          "0 0 1 1 0"
check "php seul"        'tests/Feature/X.php\n'                    "1 1 1 0 0"
check "app"             'app/A.php\n'                              "1 1 1 1 0"
check "dockerfile"      'Dockerfile\n'                             "0 0 0 0 1"
check "compose"         'compose.yaml\n'                           "1 0 1 0 1"
check "workflow"        '.github/workflows/ci.yml\n'               "1 1 1 1 1"
check "md hors liste"   'tests/Fixtures/x.md\n'                    "1 1 1 0 0"
check "md racine inconnu" 'NOTES.md\n'                             "1 1 1 1 1"
check "inconnu"         'foo.bar\n'                                "1 1 1 1 1"
check "diff vide"       ''                                         "1 1 1 1 1"
check "sans saut final" 'docs/a.md'                                "1 0 0 0 0"
check "renommage"       'app/A.php\ndocs/A.md\n'                   "1 1 1 1 0"
check "guillemets"      '"d\\303\\251/x.md"\n'                     "1 1 1 1 1"
check "injection"       'weird"$(touch PWN)\n'                     "1 1 1 1 1"
[ ! -e PWN ] || { echo "FAIL PWN créé"; rm -f PWN; fail=1; }

out="$(printf 'docs/a.md\n' | RUN_ALL=true "$dir/changes.sh" | tr '\n' ' ')"
[ "$out" = "lint=true types=true tests=true bundle=true image=true " ] && echo "ok   RUN_ALL" || { echo "FAIL RUN_ALL : $out"; fail=1; }

exit "$fail"
