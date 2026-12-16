#!/usr/bin/python3 -I
"""Job-local UNO connections only. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import array
import ctypes as c
import errno
import fcntl
import os
from pathlib import Path
import platform
import select
import signal
import socket
import struct
import sys

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parent))
from offline import Arg, DENY, NOTIFY, load_filter, private_rules, send_rules


LIBC = c.CDLL(None, use_errno=True)
# Linux UAPI for 64-bit x86 and ARM. Never guess syscall numbers on other ABIs.
RECV, SEND, VALID, ADDFD = 0xc0502100, 0xc0182101, 0x40082102, 0x40182103
SECCOMP = c.CDLL("libseccomp.so.2")
CONNECT = SECCOMP.seccomp_syscall_resolve_name(b"connect")
BIND = SECCOMP.seccomp_syscall_resolve_name(b"bind")
LOOPBACK = "127.0.0.1"


class IOVec(c.Structure):
    _fields_ = [("base", c.c_void_p), ("size", c.c_size_t)]


def check(status):
    if status < 0:
        code = c.get_errno()
        raise OSError(code, os.strerror(code))
    return status


def confine(channel, parent, allow_listen, private):
    """Landlock forbids direct TCP even if notification handling fails."""
    check(LIBC.prctl(1, signal.SIGKILL, 0, 0, 0))  # PR_SET_PDEATHSIG
    if os.getppid() != parent:
        raise RuntimeError("Missing Office supervisor")
    check(LIBC.prctl(38, 1, 0, 0, 0))  # PR_SET_NO_NEW_PRIVS
    policy = (c.c_uint64 * 2)(0, 3)  # handled_access_net = BIND_TCP | CONNECT_TCP
    fd = check(LIBC.syscall(444, c.byref(policy), c.sizeof(policy), 0))
    try:
        check(LIBC.syscall(446, fd, 0))
    finally:
        os.close(fd)

    # AF_UNIX is needed for Office IPC. Permit only stream sockets, no datagrams.
    rules = [(b"socket", Arg(0, 6, socket.AF_INET6, 0), DENY)]  # SCMP_CMP_GT
    for family in range(socket.AF_INET6):
        if family not in (socket.AF_UNIX, socket.AF_INET):
            rules.append((b"socket", Arg(0, 4, family, 0), DENY))
    for bit in (2, 4, 8):
        rules.append((b"socket", Arg(1, 7, bit, bit), DENY))  # SCMP_CMP_MASKED_EQ
    rules.append((b"socket", Arg(2, 6, socket.IPPROTO_TCP, 0), DENY))
    for protocol in range(1, socket.IPPROTO_TCP):
        rules.append((b"socket", Arg(2, 4, protocol, 0), DENY))
    rules.append((b"connect", None, NOTIFY))
    if not allow_listen:
        rules.append((b"listen", None, DENY))
    for size in (16, 28):
        rules.append((b"bind", Arg(2, 4, size, 0), NOTIFY))
    if private:
        rules.extend(private_rules())
    listener = load_filter(rules)
    channel.sendmsg([b"x"], [(socket.SOL_SOCKET, socket.SCM_RIGHTS, array.array("i", [listener]))])
    channel.close()
    os.closerange(3, os.sysconf("SC_OPEN_MAX"))
    if "BGERP_JOB_FILES" in os.environ:
        from jobFiles import apply_job
        apply_job()
    load_filter(send_rules())


def local_port(pid, address, size):
    """Read only the notifying task's IPv4 or IPv4-mapped loopback sockaddr."""
    if size not in (16, 28):
        return None
    buf = c.create_string_buffer(size)
    local, remote = IOVec(c.addressof(buf), size), IOVec(address, size)
    if LIBC.process_vm_readv(pid, c.byref(local), 1, c.byref(remote), 1, 0) != size:
        return None
    family = struct.unpack_from("=H", buf)[0]
    ipv4 = size == 16 and family == socket.AF_INET and buf.raw[4:8] == socket.inet_aton(LOOPBACK)
    mapped = size == 28 and family == socket.AF_INET6 and buf.raw[8:24] == socket.inet_pton(socket.AF_INET6, "::ffff:" + LOOPBACK)
    if ipv4 or mapped:
        return struct.unpack_from("!H", buf, 2)[0]
    return None


def serve_one(listener, peer, ports, key):
    """Never continue the original syscall. Supply a new socket to a fixed local endpoint."""
    data = bytearray(80)
    fcntl.ioctl(listener, RECV, data)
    ident, tid, _, call, _, _, target, address, size = struct.unpack_from("=QIIiIQQQQ", data)
    fcntl.ioctl(listener, VALID, struct.pack("=Q", ident))
    port = local_port(tid, address, size)
    error = -errno.EPERM
    allowed = (call == BIND and port in ports) or (call == CONNECT and port == peer)
    if 3 <= target < os.sysconf("SC_OPEN_MAX") and allowed:
        try:
            with socket.socket() as sock:
                if key is not None:
                    from officePorts import authenticate
                    authenticate(sock, key)
                if call == BIND:
                    sock.bind((LOOPBACK, port))
                else:
                    sock.settimeout(1)
                    sock.connect((LOOPBACK, peer))
                    sock.setblocking(True)
                    sock.setsockopt(socket.IPPROTO_TCP, socket.TCP_NODELAY, 1)
                # SECCOMP_ADDFD_FLAG_SETFD replaces the unconnected socket.
                request = struct.pack("=QIIII", ident, 1, sock.fileno(), target, os.O_CLOEXEC)
                fcntl.ioctl(listener, ADDFD, request)
                error = 0
        except socket.timeout:
            # TCP-AO drops unsigned resets during startup. The UNO client retries ECONNREFUSED.
            error = -errno.ECONNREFUSED if key is not None else -errno.EPERM
        except OSError as exc:
            error = -(exc.errno or errno.EPERM)
    fcntl.ioctl(listener, SEND, struct.pack("=QqiI", ident, 0, error, 0))


def run(peer, ports, command, key=None):
    if platform.machine() not in ("x86_64", "aarch64") or c.sizeof(c.c_void_p) != 8:
        raise RuntimeError("Unsupported Office client isolation ABI")
    parent, child = socket.socketpair()
    supervisor = os.getpid()
    pid = os.fork()
    if pid == 0:
        parent.close()
        confine(child, supervisor, bool(ports), key is not None)
        os.execvp(command[0], command)
    child.close()
    with parent:
        _, ancillary, _, _ = parent.recvmsg(1, socket.CMSG_SPACE(4))
    if not ancillary:
        os.waitpid(pid, 0)
        raise RuntimeError("Office client isolation unavailable")
    listener = struct.unpack("=i", ancillary[0][2])[0]
    poll = select.poll()
    poll.register(listener, select.POLLIN)
    try:
        while True:
            done, status = os.waitpid(pid, os.WNOHANG)
            if done:
                return os.WEXITSTATUS(status) if os.WIFEXITED(status) else 128 + os.WTERMSIG(status)
            events = poll.poll(100)
            if events and events[0][1] & select.POLLIN:
                try:
                    serve_one(listener, peer, ports, key)
                except OSError as exc:
                    if exc.errno not in (errno.ENOENT, errno.EINTR):
                        raise
    finally:
        os.close(listener)


def check_support(private):
    """Test the actual kernel and container policy under the calling user's identity."""
    with socket.socket() as test:
        test.bind((LOOPBACK, 0))
        port = test.getsockname()[1]
    key = os.urandom(32) if private else None
    return run(port, {port}, [sys.executable, "-I", __file__, "--probe", str(port)], key)


if __name__ == "__main__":
    # exec resets dumpability. Protect the supervisor again before reading its key.
    if sys.argv[1:2] in (["--check-ports"], ["--key-fd"]):
        from officePorts import protect_memory
        protect_memory()
    if sys.argv[1:] in (["--check"], ["--check-ports"]):
        sys.exit(check_support(sys.argv[1] == "--check-ports"))
    if sys.argv[1] == "--probe":
        address = (LOOPBACK, int(sys.argv[2]))
        with socket.socket() as test:
            test.bind(address)
            test.listen(1)
            with socket.create_connection(address, timeout=2):
                pass
        with socket.socket() as test:
            sys.exit(0 if test.connect_ex(("127.0.0.2", address[1])) == errno.EPERM else 1)
    key = None
    if sys.argv[1] == "--key-fd":
        with os.fdopen(int(sys.argv[2]), "rb") as stream:
            key = stream.read(32)
        if len(key) != 32:
            raise RuntimeError("Missing Office port key")
        del sys.argv[1:3]
    sys.exit(run(int(sys.argv[1]), {int(p) for p in sys.argv[2].split(",") if p}, sys.argv[3:], key))
