#!/usr/bin/env bash
set -euo pipefail

# Match the newest local Linux build used by WorkspaceNavigationTest.
shopt -s nullglob
builds=(.browsers/chrome-headless-shell/linux-*/chrome-headless-shell-linux64/chrome-headless-shell)
if (( ${#builds[@]} == 0 )); then
    echo 'Primero ejecuta npm run browser:install en Linux.' >&2
    exit 1
fi
chrome=$(printf '%s\n' "${builds[@]}" | sort -V | tail -n 1)
if version=$(LC_ALL=C "$chrome" --version 2>&1); then
    echo "$version"
    exit 0
fi
if [[ $version != *'error while loading shared libraries:'* ]]; then
    echo "$version" >&2
    exit 1
fi

# Chrome distributes its Debian/Ubuntu requirements with each release.
manifest="${chrome%/*}/deb.deps"
if [[ ! -s $manifest ]] || ! command -v apt-get >/dev/null; then
    echo 'Se requieren Ubuntu o Debian con apt-get y el archivo deb.deps de Chrome.' >&2
    exit 1
fi
apt=(apt-get)
if (( EUID != 0 )); then
    apt=(sudo apt-get)
fi

echo 'Faltan bibliotecas de Chrome. APT instalará las dependencias del navegador.'
"${apt[@]}" update
"${apt[@]}" satisfy -y --no-remove --no-install-recommends -- "$(paste -sd, "$manifest")"
"$chrome" --version
