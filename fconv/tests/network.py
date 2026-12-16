"""Local converter network checks. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import errno
import os
from pathlib import Path
import socket
import subprocess
import sys
import unittest


GUARD = Path(__file__).resolve().parents[1] / "offline.py"
CLIENT = GUARD.with_name("officeClient.py")
LOCAL = "127.0.0.1"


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
        subprocess.run([GUARD, __file__, "listener"], env=env, check=True, timeout=10)

    @unittest.skipUnless(os.environ.get("BGERP_TEST_CLIENTS") == "1", "Optional Office client filter")
    def test_clients(self):
        """Check the real client filter across exec and an additional subprocess."""
        subprocess.run([CLIENT, "--check"], check=True, timeout=10)
        with socket.socket() as job, socket.socket() as other:
            for sock in (job, other):
                sock.bind((LOCAL, 0))
                sock.listen(4)
            port = str(job.getsockname()[1])
            command = [CLIENT, port, "", sys.executable, "-c",
                       "import subprocess,sys; subprocess.run(sys.argv[1:], check=True)",
                       sys.executable, __file__, "client", port, str(other.getsockname()[1])]
            subprocess.run(command, check=True, timeout=10)
            for _ in range(2):
                job.settimeout(2)
                with job.accept()[0] as connection:
                    self.assertEqual(connection.recv(4), b"test")
            # The nested Office filter must deny even the client's permitted endpoint.
            env = dict(os.environ, BGERP_UNO_OFFICE=sys.executable)
            subprocess.run([CLIENT, port, port, GUARD, __file__, "office", port],
                           env=env, check=True, timeout=10)
            failure = subprocess.run([CLIENT, port, "", sys.executable, "-c", "exit(7)"], timeout=10)
            self.assertEqual(failure.returncode, 7)


def check_client(port, other):
    """Only this client's own endpoint can receive a connection."""
    test = unittest.TestCase()
    for family, host in ((socket.AF_INET, LOCAL), (socket.AF_INET6, "::ffff:" + LOCAL)):
        with socket.socket(family) as sock:
            sock.connect((host, port))
            sock.sendall(b"test")
    for host, number in ((LOCAL, other), ("127.0.0.2", port)):
        with socket.socket() as sock:
            test.assertEqual(sock.connect_ex((host, number)), errno.EPERM)
    with socket.socket(socket.AF_INET6) as sock:
        test.assertEqual(sock.connect_ex(("::1", port)), errno.EPERM)
    with socket.socket(socket.AF_UNIX) as sock:
        test.assertEqual(sock.connect_ex("\0office-test"), errno.EPERM)
    with test.assertRaises(PermissionError):
        socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    with socket.socket() as sock:
        with test.assertRaises(PermissionError):
            sock.bind((LOCAL, 0))
        with test.assertRaises(PermissionError):
            sock.listen(1)


def check_office(address):
    """Office cannot initiate connections even when an inherited client filter permits UNO."""
    for kind in (socket.SOCK_STREAM, socket.SOCK_DGRAM):
        with unittest.TestCase().assertRaises(PermissionError) as error:
            with socket.socket(socket.AF_INET, kind) as client:
                if kind == socket.SOCK_STREAM:
                    client.connect(address)
                else:
                    client.sendto(b"test", address)
        unittest.TestCase().assertEqual(error.exception.errno, errno.EPERM)


if __name__ == "__main__":
    if sys.argv[1:] == ["converter"]:
        with unittest.TestCase().assertRaises(PermissionError):
            socket.socket()
    elif sys.argv[1:] == ["listener"]:
        with socket.socket() as listener:
            listener.bind((LOCAL, 0))
            listener.listen(1)
            check_office(listener.getsockname())
    elif sys.argv[1:2] == ["office"]:
        # A real Office job has its own reserved port. Avoid requesting a second listener.
        check_office((LOCAL, int(sys.argv[2]) if len(sys.argv) > 2 else 0))
    elif sys.argv[1:2] == ["client"]:
        check_client(int(sys.argv[2]), int(sys.argv[3]))
    else:
        unittest.main()
