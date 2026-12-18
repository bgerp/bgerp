#!/usr/bin/env bash
# bash install-ubuntu.sh [среда] [--init]. bgERP изпълнява --init с потребителя на PHP.
set -euo pipefail

package="$(cd "$(dirname "$0")" && pwd)"
ef_root="$(cd "$package/../.." && pwd)"
venv="${1:-$ef_root/vendor/proofview}"
runtime="$venv-python"
# Фиксиран python-build-standalone за машини без работещ python3 с venv.
release=20261215
version=3.13.18
work=""
trap 'if [[ -n $work ]]; then rm -rf -- "$work"; fi' EXIT

mkdir -p -- "$(dirname -- "$venv")"
if [[ "${2:-}" == "--init" ]]; then
    # PHP не пази изхода на инсталатора.
    exec >"$venv-install.log" 2>&1
fi
if command -v flock >/dev/null 2>&1; then
    exec 9>"$venv.lock"
    flock -w 300 9 || { echo "Another ProofView installation is running." >&2; exit 1; }
fi

system_install() {
    command -v python3 >/dev/null 2>&1 || return 1
    python3 -m venv "$venv" || return 1
    "$venv/bin/python" -m pip install -r "$package/worker/requirements.txt"
}

runtime_install() {
    local arch sum name url
    arch="$(uname -m)"
    case "$arch" in
        x86_64) sum=ff74eb4cbfedf13968cb04545b4626bbcd1c05bf976f7dbaa625cb5143ef44b7 ;;
        aarch64) sum=6ba18019c976442543df14609e3c8d32943a85dff417900cea3fc9290a61748d ;;
        *) echo "No Python runtime is pinned for $arch." >&2; return 1 ;;
    esac
    getconf GNU_LIBC_VERSION >/dev/null 2>&1 || { echo "The Python runtime requires glibc." >&2; return 1; }
    if ! "$runtime/bin/python3" -I -c "import platform, sys; sys.exit(platform.python_version() != '$version')" 2>/dev/null; then
        name="cpython-$version+$release-$arch-unknown-linux-gnu-install_only_stripped.tar.gz"
        url="https://github.com/astral-sh/python-build-standalone/releases/download/$release/${name/+/%2B}"
        work="$(mktemp -d "$venv-download.XXXXXX")" || return 1
        echo "Downloading $url"
        if command -v curl >/dev/null 2>&1; then
            curl -fsSL --proto '=https' --proto-redir '=https' --tlsv1.2 --retry 2 --max-time 300 -o "$work/python.tar.gz" "$url" || return 1
        else
            wget -q --https-only --timeout=60 --tries=2 -O "$work/python.tar.gz" "$url" || return 1
        fi
        # Контролната сума е в пакета, затова подменен файл от изданието се отхвърля.
        echo "$sum  $work/python.tar.gz" | sha256sum -c --quiet - || { echo "Checksum mismatch for $name." >&2; return 1; }
        tar -xzf "$work/python.tar.gz" -C "$work" --no-same-owner || return 1
        { rm -rf -- "$runtime" && mv -- "$work/python" "$runtime"; } || return 1
    fi
    "$runtime/bin/python3" -I -m venv --clear "$venv" || return 1
    "$venv/bin/python" -I -m pip install --isolated --disable-pip-version-check --no-input --no-cache-dir \
        --require-hashes --only-binary=:all: -r "$package/worker/requirements.lock"
}

if ! system_install; then
    echo "The system python3 cannot prepare the environment. Installing Python $version from python-build-standalone." >&2
    runtime_install || { echo "Install python3-venv or set the Python path in the package settings." >&2; exit 1; }
fi
if [[ "${2:-}" == "--init" ]]; then
    "$venv/bin/python" -I -B "$package/worker/render.py" --check
else
    "$venv/bin/python" -B "$package/tests/test_render.py"
fi
