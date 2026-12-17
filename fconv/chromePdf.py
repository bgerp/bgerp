#!/usr/bin/python3 -I
"""Network filter for Chrome PDF jobs. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import os
from pathlib import Path
import socket
import sys

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parent))
from offline import Arg, DENY, load_filter, stream_socket_rules


def restrict():
    # PHP connects to the DevTools listener. Chrome needs sendmsg for Unix IPC.
    rules = stream_socket_rules()
    rules.extend((name, None, DENY) for name in (b"connect", b"io_uring_setup", b"sendmmsg"))
    rules.append((b"sendto", Arg(4, 1, 0, 0), DENY))
    fast = socket.MSG_FASTOPEN
    rules.append((b"sendmsg", Arg(2, 7, fast, fast), DENY))
    load_filter(rules)


if __name__ == "__main__":
    os.closerange(3, os.sysconf("SC_OPEN_MAX"))
    restrict()
    if sys.argv[1:] == ["--check"]:
        sys.exit(0)
    binary = os.environ.pop("BGERP_PDF_CHROME")
    # Keep Crashpad and cache writes in the temporary profile owned by chrome-php.
    for arg in sys.argv[1:]:
        if arg.startswith("--user-data-dir="):
            os.environ["XDG_CONFIG_HOME"] = os.environ["XDG_CACHE_HOME"] = arg.split("=", 1)[1]
    os.execv(binary, [binary] + sys.argv[1:])
