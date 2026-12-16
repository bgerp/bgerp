#!/usr/bin/python3 -I
"""Deny outgoing connections for a local converter. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import ctypes as c
import errno
import os
import sys


class Arg(c.Structure):
    _fields_ = [("arg", c.c_uint), ("op", c.c_int), ("datum_a", c.c_uint64), ("datum_b", c.c_uint64)]


def restrict(uno):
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
        # LibreOffice accepts the local UNO connection. Only the client connects.
        rules = [b"connect", b"sendmsg", b"sendmmsg", b"sendto", b"io_uring_setup"]
        if not uno:
            rules.append(b"socket")
        for name in rules:
            nr = lib.seccomp_syscall_resolve_name(name)
            # send() on a connected socket can use sendto with a NULL destination.
            arg = Arg(4, 1, 0, 0) if name == b"sendto" else None  # SCMP_CMP_NE
            if nr < 0 or lib.seccomp_rule_add_array(ctx, 0x50000 | errno.EPERM, nr, int(arg is not None), arg):
                raise RuntimeError("Cannot apply converter rule for " + name.decode())
        if lib.seccomp_load(ctx):
            raise RuntimeError("Cannot load the converter network filter")
    finally:
        lib.seccomp_release(ctx)


if __name__ == "__main__":
    office = os.environ.pop("BGERP_UNO_OFFICE", "")
    command = ([office] if office else []) + sys.argv[1:]
    os.closerange(3, os.sysconf("SC_OPEN_MAX"))
    restrict(bool(office))
    os.execvp(command[0], command)
