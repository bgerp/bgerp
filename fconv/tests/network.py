"""Local converter network checks. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import errno
import os
from pathlib import Path
import socket
import subprocess
import sys
import unittest


GUARD = Path(__file__).resolve().parents[1] / "offline.py"


class Network(unittest.TestCase):
    def test_converter(self):
        """A child of an ordinary converter cannot create a socket."""
        env = os.environ.copy()
        env.pop("BGERP_UNO_OFFICE", None)
        subprocess.run([GUARD, sys.executable, "-c",
                        "import subprocess,sys; subprocess.run(sys.argv[1:], check=True)",
                        sys.executable, __file__, "converter"], env=env, check=True, timeout=10)

    def test_office(self):
        """Office can receive a local UNO client, but cannot initiate TCP or UDP traffic."""
        env = dict(os.environ, BGERP_UNO_OFFICE=sys.executable)
        subprocess.run([GUARD, __file__, "office"], env=env, check=True, timeout=10)


if __name__ == "__main__":
    if sys.argv[1:] == ["converter"]:
        with unittest.TestCase().assertRaises(PermissionError):
            socket.socket()
    elif sys.argv[1:] == ["office"]:
        with socket.socket() as listener:
            listener.bind(("127.0.0.1", 0))
            listener.listen(1)
            for kind in (socket.SOCK_STREAM, socket.SOCK_DGRAM):
                with socket.socket(socket.AF_INET, kind) as client:
                    with unittest.TestCase().assertRaises(PermissionError) as error:
                        if kind == socket.SOCK_STREAM:
                            client.connect(listener.getsockname())
                        else:
                            client.sendto(b"test", listener.getsockname())
                    unittest.TestCase().assertEqual(error.exception.errno, errno.EPERM)
    else:
        unittest.main()
