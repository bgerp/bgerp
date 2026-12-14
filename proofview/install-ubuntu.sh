#!/usr/bin/env bash
set -euo pipefail

package="$(cd "$(dirname "$0")" && pwd)"
ef_root="$(cd "$package/../.." && pwd)"
venv="${1:-$ef_root/vendor/proofview}"
python3 -m venv "$venv"
"$venv/bin/python" -m pip install -r "$package/worker/requirements.txt"
if [[ "${2:-}" == "--init" ]]; then
    "$venv/bin/python" -I -B "$package/worker/render.py" --check
else
    "$venv/bin/python" -B "$package/tests/test_render.py"
fi
