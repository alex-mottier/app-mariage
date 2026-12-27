#!/usr/bin/env bash
# Test de table de changes.sh (tâche 6c) : entrée (un chemin par ligne) => sorties lint/types/tests/bundle/image/tests_front/browser.
# Sans dépendance : lancé par le job `changes` et en local (`.github/scripts/changes.test.sh`).
set -uo pipefail
dir="$(cd "$(dirname "$0")" && pwd)"
fail=0

# check <nom> <entrée> <attendu : lint types tests bundle image tests_front browser, en 0/1>
check() {
  local name="$1" input="$2" expected="$3" out got
  out="$(printf '%b' "$input" | "$dir/changes.sh")"
  got="$(printf '%s\n' "$out" | sed 's/^[a-z_]*=//' | sed 's/true/1/; s/false/0/' | tr '\n' ' ' | sed 's/ $//')"
  if [ "$got" != "$expected" ]; then
    echo "FAIL $name : attendu '$expected', obtenu '$got'"
    fail=1
  else
    echo "ok   $name"
  fi
}

check "docs"            'docs/a.md\nREADME.md\n'                   "1 0 0 0 0 0 0"
check "renovate"        'renovate.json\n'                          "1 0 0 0 0 0 0"
check "vue"             'resources/views/app.blade.php\n'          "0 0 1 1 0 1 1"
check "php seul"        'tests/Feature/X.php\n'                    "1 1 1 0 0 1 0"
check "test navigateur" 'tests/Browser/GuestRsvpTest.php\n'        "1 1 1 0 0 1 1"
check "app"             'app/A.php\n'                              "1 1 1 1 0 1 0"
check "dockerfile"      'Dockerfile\n'                             "0 0 0 0 1 0 0"
check "compose"         'compose.yaml\n'                           "1 0 1 0 1 1 0"
check "workflow"        '.github/workflows/ci.yml\n'               "1 1 1 1 1 1 1"
check "md hors liste"   'tests/Fixtures/x.md\n'                    "1 1 1 0 0 1 0"
check "md racine inconnu" 'NOTES.md\n'                             "1 1 1 1 1 1 1"
check "inconnu"         'foo.bar\n'                                "1 1 1 1 1 1 1"
check "diff vide"       ''                                         "1 1 1 1 1 1 1"
check "sans saut final" 'docs/a.md'                                "1 0 0 0 0 0 0"
check "renommage"       'app/A.php\ndocs/A.md\n'                   "1 1 1 1 0 1 0"
check "guillemets"      '"d\\303\\251/x.md"\n'                     "1 1 1 1 1 1 1"
check "injection"       'weird"$(touch PWN)\n'                     "1 1 1 1 1 1 1"
# Tâche 6d : front seul = groupe `front` + navigateur, sans la suite serveur.
check "front js"        'resources/js/pages/a.tsx\n'               "1 1 0 1 0 1 1"
check "front css"       'resources/css/app.css\n'                  "1 1 0 1 0 1 1"
check "front outils"    'vite.config.ts\ntsconfig.json\ncomponents.json\nbundle-budget.json\nscripts/x.mjs\n' "1 1 0 1 0 1 1"
check "definition bloc" 'resources/js/blocks/definitions/hero.ts\n' "1 1 0 1 0 1 1"
check "schema blocs"    'resources/blocks/site-document.schema.json\n' "1 1 1 1 0 1 1"
check "front et back"   'resources/js/a.tsx\napp/A.php\n'          "1 1 1 1 0 1 1"
check "front et docs"   'resources/js/a.tsx\ndocs/a.md\n'          "1 1 0 1 0 1 1"
check "back et docs"    'app/A.php\ndocs/a.md\n'                   "1 1 1 1 0 1 0"
check "front et inconnu" 'resources/js/a.tsx\nfoo.bar\n'           "1 1 1 1 1 1 1"
[ ! -e PWN ] || { echo "FAIL PWN créé"; rm -f PWN; fail=1; }

out="$(printf 'docs/a.md\n' | RUN_ALL=true "$dir/changes.sh" | tr '\n' ' ')"
[ "$out" = "lint=true types=true tests=true bundle=true image=true tests_front=true browser=true " ] && echo "ok   RUN_ALL" || { echo "FAIL RUN_ALL : $out"; fail=1; }

exit "$fail"
