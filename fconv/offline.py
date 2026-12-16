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
            if nr < 0 or lib.seccomp_rule_add_array(ctx, action, nr, int(arg is not None), arg):
                raise RuntimeError("Cannot apply converter rule for " + name.decode())
        if lib.seccomp_load(ctx):
            raise RuntimeError("Cannot load the converter network filter")
        if any(action == NOTIFY for _, _, action in rules):
            lib.seccomp_notify_fd.argtypes = [c.c_void_p]
            return os.dup(lib.seccomp_notify_fd(ctx))
    finally:
        lib.seccomp_release(ctx)


def send_rules():
    # send() on a connected socket can use sendto with a NULL destination.
    rules = [(b"sendto", Arg(4, 1, 0, 0), DENY)]
    rules.extend((name, None, DENY) for name in (b"sendmsg", b"sendmmsg", b"io_uring_setup"))
    return rules


def restrict(uno):
    rules = send_rules() + [(b"connect", None, DENY)]
    if not uno:
        rules.append((b"socket", None, DENY))
    load_filter(rules)


if __name__ == "__main__":
    office = os.environ.pop("BGERP_UNO_OFFICE", "")
    command = ([office] if office else []) + sys.argv[1:]
    os.closerange(3, os.sysconf("SC_OPEN_MAX"))
    restrict(bool(office))
    os.execvp(command[0], command)
