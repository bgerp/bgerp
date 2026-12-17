#!/usr/bin/python3 -I
"""Deny outgoing connections for a local converter. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import ctypes as c
import errno
import os
import sys


class Arg(c.Structure):
    _fields_ = [("arg", c.c_uint), ("op", c.c_int), ("datum_a", c.c_uint64), ("datum_b", c.c_uint64)]


DENY = 0x50000 | errno.EPERM
NOTIFY = 0x7fc00000


def load_filter(rules):
    """Load one libseccomp filter and keep its optional notification descriptor."""
    lib = c.CDLL("libseccomp.so.2")
    lib.seccomp_init.argtypes = [c.c_uint32]
    lib.seccomp_init.restype = c.c_void_p
    lib.seccomp_syscall_resolve_name.argtypes = [c.c_char_p]
    lib.seccomp_rule_add_array.argtypes = [c.c_void_p, c.c_uint32, c.c_int, c.c_uint, c.POINTER(Arg)]
    lib.seccomp_load.argtypes = lib.seccomp_release.argtypes = [c.c_void_p]
    lib.seccomp_release.restype = None
    ctx = lib.seccomp_init(0x7fff0000)  # SCMP_ACT_ALLOW
    if not ctx:
        raise RuntimeError("Cannot initialize the converter network filter")
    try:
        for name, arg, action in rules:
            nr = lib.seccomp_syscall_resolve_name(name)
            count = len(arg) if isinstance(arg, c.Array) else int(arg is not None)
            if nr < 0 or lib.seccomp_rule_add_array(ctx, action, nr, count, arg):
                raise RuntimeError("Cannot apply converter rule for " + name.decode())
        if lib.seccomp_load(ctx):
            raise RuntimeError("Cannot load the converter network filter")
        if any(action == NOTIFY for _, _, action in rules):
            lib.seccomp_notify_fd.argtypes = [c.c_void_p]
            return os.dup(lib.seccomp_notify_fd(ctx))
    finally:
        lib.seccomp_release(ctx)


def stream_socket_rules():
    """Keep Unix IPC and TCP streams, without datagrams or raw sockets."""
    import socket

    rules = [(b"socket", Arg(0, 6, socket.AF_INET6, 0), DENY)]  # SCMP_CMP_GT
    for family in range(socket.AF_INET6):
        if family not in (socket.AF_UNIX, socket.AF_INET):
            rules.append((b"socket", Arg(0, 4, family, 0), DENY))
    for bit in (2, 4, 8):
        rules.append((b"socket", Arg(1, 7, bit, bit), DENY))  # SCMP_CMP_MASKED_EQ
    rules.append((b"socket", Arg(2, 6, socket.IPPROTO_TCP, 0), DENY))
    for protocol in range(1, socket.IPPROTO_TCP):
        rules.append((b"socket", Arg(2, 4, protocol, 0), DENY))
    return rules


def send_rules():
    # send() on a connected socket can use sendto with a NULL destination.
    rules = [(b"sendto", Arg(4, 1, 0, 0), DENY)]
    rules.extend((name, None, DENY) for name in (b"sendmsg", b"sendmmsg", b"io_uring_setup"))
    return rules


def private_rules():
    """Converters do not inspect other tasks, grant debugging exceptions or export keys."""
    rules = [(name, None, DENY) for name in (b"ptrace", b"process_vm_readv", b"process_vm_writev", b"pidfd_getfd")]
    rules.append((b"prctl", Arg(0, 7, 0xffffffff, 0x59616d61), DENY))  # PR_SET_PTRACER
    # Only getsockopt(IPPROTO_TCP, TCP_AO_GET_KEYS). Both arguments are 32-bit integers.
    opts = (Arg * 2)(Arg(1, 7, 0xffffffff, 6), Arg(2, 7, 0xffffffff, 41))
    rules.append((b"getsockopt", opts, DENY))
    return rules


def restrict(uno, private=False, job_socket=False):
    rules = send_rules() + [(b"connect", None, DENY)]
    if job_socket:
        # LibreOffice uses OSL_SOCKET_PATH only if access(..., W_OK) fails on /tmp and /var/tmp.
        if os.uname().machine == "aarch64":
            rules.append((b"faccessat", Arg(2, 4, os.W_OK, 0), DENY))
        else:
            rules.append((b"access", Arg(1, 4, os.W_OK, 0), DENY))
    if private:
        rules.extend(private_rules())
    if not uno:
        rules.append((b"socket", None, DENY))
    load_filter(rules)


if __name__ == "__main__":
    office = os.environ.pop("BGERP_UNO_OFFICE", "")
    command = ([office] if office else []) + sys.argv[1:]
    os.closerange(3, os.sysconf("SC_OPEN_MAX"))
    if "BGERP_JOB_FILES" in os.environ or command[0] in ("--job-files", "--job-read", "--job-tesseract", "--job-markitdown"):
        from pathlib import Path
        sys.dont_write_bytecode = True
        sys.path.insert(0, str(Path(__file__).resolve().parent))
        from jobFiles import apply_job, convert, extract_text, job_environment, restrict as restrict_files
        if command[0] == "--job-files":
            sys.exit(convert(__file__, *command[1:]))
        if command[0] in ("--job-tesseract", "--job-markitdown"):
            sys.exit(extract_text(__file__, *command))
        if command[0] == "--job-read":
            # pdfinfo and grep read the last argument and write to stdout.
            command = command[1:]
            env = job_environment()
            os.environ.clear()
            os.environ.update(env)
            restrict_files(None, command[-1])
        else:
            apply_job()
    folder = office and os.environ.pop("BGERP_JOB_SOCKET", "")
    if folder:
        import shutil
        import subprocess
        os.chdir(folder)
        os.environ["OSL_SOCKET_PATH"] = "."
        # oosplash requires a shared temporary directory. Start the headless binary directly.
        path = os.path.realpath(shutil.which(office) or office)
        binary = os.path.join(os.path.dirname(path), "soffice.bin")
        if os.path.basename(path) == "soffice" and os.path.isfile(binary):
            command[0] = binary
    restrict(bool(office), os.environ.pop("BGERP_PRIVATE_OFFICE", "") == "1", bool(folder))
    if folder:
        # A newly initialized profile requests a single restart from the launcher.
        status = subprocess.call(command)
        if status != 81:
            sys.exit(status)
    os.execvp(command[0], command)
