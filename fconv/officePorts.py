"""One TCP-AO key per local Office job. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import ctypes as c
from functools import partial
import os
import resource
import socket
import struct
import subprocess


def protect_memory():
    """Run in the controller and supervisors before they generate or receive a key."""
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
    # A piped crash handler can ignore RLIMIT_CORE. Limit the mappings it receives.
    if os.access("/proc/self/coredump_filter", os.W_OK):
        with open("/proc/self/coredump_filter", "w") as mask:
            mask.write("0")
    libc = c.CDLL(None)
    if libc.prctl(4, 0, 0, 0, 0) != 0 or libc.prctl(3, 0, 0, 0, 0) != 0:  # PR_SET/GET_DUMPABLE
        raise RuntimeError("Cannot protect Office controller memory")


def authenticate(sock, key):
    """Linux tcp_ao_add and tcp_ao_info_opt. Require signed segments from every peer."""
    if len(key) != 32:
        raise ValueError("Missing Office port key")
    rule = struct.pack("=H2x4s120x64sIIH6B80s", socket.AF_INET, socket.inet_aton("127.0.0.1"),
                       b"hmac(sha256)", 0, 0, 0, 32, 1, 1, 16, 0, len(key), key)
    sock.setsockopt(socket.IPPROTO_TCP, 38, rule)  # TCP_AO_ADD_KEY
    sock.setsockopt(socket.IPPROTO_TCP, 40, struct.pack("=I44x", 4))  # TCP_AO_INFO: ao_required


def job_commands():
    """Pass the secret to each supervisor over an unnamed socket, outside argv and env."""
    protect_memory()
    key = os.urandom(32)
    with socket.socket() as test:
        authenticate(test, key)  # Fail before launching Office on unsupported kernels.

    def launch(function, command, **options):
        reader, writer = socket.socketpair()
        with reader:
            with writer:
                writer.sendall(key)
            fd = reader.fileno()
            return function([command[0], "--key-fd", str(fd)] + command[1:],
                            pass_fds=(fd,), **options)

    def connect(address, timeout):
        sock = socket.socket()
        try:
            authenticate(sock, key)
            sock.settimeout(timeout)
            sock.connect(address)
            return sock
        except BaseException:
            sock.close()
            raise

    return partial(launch, subprocess.Popen), partial(launch, subprocess.run), connect
