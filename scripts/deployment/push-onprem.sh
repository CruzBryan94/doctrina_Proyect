#!/usr/bin/env bash
set -euo pipefail

fail() { printf '%s\n' "$*" >&2; exit 1; }

cd "$(git rev-parse --show-toplevel)"
[[ $(git branch --show-current) == onprem ]] || fail 'Abre el directorio de la rama onprem antes de publicar.'
[[ -z $(git status --porcelain) ]] || fail 'Guarda tus cambios en un commit antes de publicar.'

git fetch origin refs/heads/onprem
remote=$(git rev-parse FETCH_HEAD)
local=$(git rev-parse HEAD)
if [[ "$remote" == "$local" ]]; then
    echo 'onprem ya esta publicada. La version se conserva.'
    exit 0
fi
git merge-base --is-ancestor "$remote" "$local" ||
    fail 'origin/onprem tiene cambios pendientes de integrar. Actualiza la rama y vuelve a intentar.'

version=$(git show HEAD:VERSION)
pattern='^0\.2\.(0|[1-9][0-9]*)$'
[[ "$version" =~ $pattern ]] || fail 'El archivo VERSION debe tener el formato 0.2.N.'
patch=${BASH_REMATCH[1]}

if git cat-file -e "$remote:VERSION" 2>/dev/null; then
    previous=$(git show "$remote:VERSION")
    [[ "$previous" =~ $pattern ]] || fail 'La version publicada debe tener el formato 0.2.N.'
    previous_patch=${BASH_REMATCH[1]}
    if (( patch == previous_patch )); then
        version="0.2.$((patch + 1))"
        printf '%s\n' "$version" > VERSION
        git add -- VERSION
        git commit -m "Publicar ARTEMIS V.$version" -- VERSION
    elif (( patch != previous_patch + 1 )); then
        fail 'La version local debe coincidir con la publicada o ser exactamente una revision mayor.'
    fi
fi

git push origin HEAD:refs/heads/onprem
printf 'ARTEMIS V.%s publicada en onprem.\n' "$version"
