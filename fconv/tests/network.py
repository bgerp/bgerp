"""Local converter network checks. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import ctypes
import errno
import os
from pathlib import Path
import resource
import select
import socket
import subprocess
import sys
import unittest
from unittest import mock


GUARD = Path(__file__).resolve().parents[1] / "offline.py"
CLIENT = GUARD.with_name("officeClient.py")
LOCAL = "127.0.0.1"


class Network(unittest.TestCase):
    def test_chrome_pdf(self):
        """Allow the local DevTools listener, deny outgoing TCP and UDP even in a child."""
        guard = GUARD.with_name("chromePdf.py")
        subprocess.run([guard, "--check"], check=True, timeout=10)
        env = dict(os.environ, BGERP_PDF_CHROME=sys.executable)
        subprocess.run([guard, "-c", "import subprocess,sys; subprocess.run(sys.argv[1:], check=True)",
                        sys.executable, __file__, "listener"], env=env, check=True, timeout=10)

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

    @unittest.skipUnless(os.environ.get("BGERP_TEST_CLIENTS") in ("1", "private"), "Optional Office client filter")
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

    @unittest.skipUnless(os.environ.get("BGERP_TEST_CLIENTS") == "private", "Optional TCP-AO protection")
    def test_private_ports(self):
        """Only the current job can use its listener, even if another job knows the port."""
        # Keep the controller's irreversible core limit local to the test job.
        subprocess.run([sys.executable, "-IB", __file__, "private-job"], check=True, timeout=30)

    def private_job(self):
        sys.path.insert(0, str(CLIENT.parent))
        import officePorts
        with mock.patch.object(officePorts, "protect_memory", side_effect=RuntimeError), mock.patch.object(os, "urandom") as key:
            with self.assertRaises(RuntimeError):
                officePorts.job_commands()
            key.assert_not_called()
        with mock.patch.object(officePorts, "authenticate", side_effect=OSError(errno.ENOPROTOOPT, "TCP-AO")):
            with self.assertRaises(OSError):
                officePorts.job_commands()
        missing = subprocess.run([CLIENT, "--key-fd", "0", "1", "", "/bin/true"],
                                 input=b"", stderr=subprocess.PIPE, timeout=5)
        self.assertNotEqual(missing.returncode, 0)
        subprocess.run([CLIENT, "--check-ports"], check=True, timeout=10)
        start, execute, _ = officePorts.job_commands()
        self.assertEqual(ctypes.CDLL(None).prctl(3, 0, 0, 0, 0), 0)  # PR_GET_DUMPABLE
        self.assertEqual(resource.getrlimit(resource.RLIMIT_CORE), (0, 0))
        env = dict(os.environ, BGERP_UNO_OFFICE=sys.executable, BGERP_PRIVATE_OFFICE="1")
        subprocess.run([GUARD, "-I", __file__, "private-csv"], env=env, check=True, timeout=5)
        with socket.socket() as test:
            test.bind((LOCAL, 0))
            port = str(test.getsockname()[1])
        server = start([CLIENT, port, port, sys.executable, "-I", __file__, "private-server", port],
                       stdout=subprocess.PIPE)
        try:
            self.assertTrue(select.select([server.stdout], [], [], 5)[0])
            self.assertEqual(server.stdout.readline(), b"ready\n")
            client = [CLIENT, port, "", sys.executable, "-I", __file__, "private-client", port]
            execute(client, timeout=5, check=True)
            for host in (LOCAL, "127.0.0.2"):
                with socket.socket() as sock:
                    sock.bind((host, 0))
                    sock.settimeout(0.2)
                    self.assertNotEqual(sock.connect_ex((LOCAL, int(port))), 0)
            _, other, _ = officePorts.job_commands()
            other(client + ["wrong-key"], timeout=5, check=True)
            execute(client, timeout=5, check=True)
            self.assertEqual(server.wait(timeout=5), 0)
        finally:
            server.terminate()
            server.wait(timeout=5)
            server.stdout.close()


def check_private_process():
    """The program still has the restrictions after exec, including direct CSV import."""
    test = unittest.TestCase()
    test.assertEqual(resource.getrlimit(resource.RLIMIT_CORE), (0, 0))
    libc = ctypes.CDLL(None, use_errno=True)
    test.assertEqual(libc.prctl(0x59616d61, 0, 0, 0, 0), -1)  # PR_SET_PTRACER
    test.assertEqual(ctypes.get_errno(), errno.EPERM)
    test.assertEqual(libc.process_vm_readv(os.getpid(), None, 0, None, 0, 0), -1)
    test.assertEqual(ctypes.get_errno(), errno.EPERM)
    with socket.socket() as sock:
        test.assertEqual(sock.getsockopt(socket.SOL_SOCKET, socket.SO_TYPE), socket.SOCK_STREAM)
        with test.assertRaises(PermissionError):
            sock.getsockopt(socket.IPPROTO_TCP, 41)  # TCP_AO_GET_KEYS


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
    elif sys.argv[1:] == ["private-job"]:
        Network().private_job()
    elif sys.argv[1:] == ["private-csv"]:
        check_private_process()
    elif sys.argv[1:2] == ["private-server"]:
        check_private_process()
        with socket.socket() as server:
            server.bind((LOCAL, int(sys.argv[2])))
            server.listen(4)
            server.settimeout(8)
            print("ready", flush=True)
            for _ in range(2):
                with server.accept()[0] as connection:
                    connection.settimeout(2)
                    unittest.TestCase().assertEqual(connection.recv(4), b"test")
                    connection.sendall(b"ok")
    elif sys.argv[1:2] == ["private-client"]:
        check_private_process()
        with socket.socket() as sock:
            sock.settimeout(3)
            address = (LOCAL, int(sys.argv[2]))
            if sys.argv[3:] == ["wrong-key"]:
                unittest.TestCase().assertNotEqual(sock.connect_ex(address), 0)
            else:
                sock.connect(address)
                sock.sendall(b"test")
                unittest.TestCase().assertEqual(sock.recv(2), b"ok")
    else:
        unittest.main()
