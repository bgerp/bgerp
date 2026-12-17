"""Filesystem rules for one local conversion. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

from contextlib import contextmanager
import ctypes as c
import json
import os
from pathlib import Path
import platform
import re
import shutil
import stat
import subprocess
import sys
import tempfile


# Linux UAPI. ABI 3 includes REFER and TRUNCATE. Do not silently drop either.
EXECUTE, WRITE, READ, LIST = 1, 2, 4, 8
HANDLED = (1 << 15) - 1
WORK = HANDLED & ~(EXECUTE | (1 << 6) | (1 << 11) | (1 << 10))  # No devices or FIFOs.
POLICY = "BGERP_JOB_FILES"


class PathRule(c.Structure):
    _pack_ = 1
    _fields_ = [("access", c.c_uint64), ("parent", c.c_int32)]


def restrict(work, source, resources=(), programs=()):
    """Install a deny-by-default Landlock domain before executing a converter."""
    if platform.machine() not in ("x86_64", "aarch64") or c.sizeof(c.c_void_p) != 8:
        raise RuntimeError("Unsupported converter filesystem ABI")
    libc = c.CDLL(None, use_errno=True)

    def check(result):
        if result < 0:
            code = c.get_errno()
            raise OSError(code, os.strerror(code))
        return result

    abi = check(libc.syscall(444, 0, 0, 1))
    if abi < 3:
        raise RuntimeError("Landlock ABI 3 or newer required")
    mask = c.c_uint64(HANDLED)
    rules = check(libc.syscall(444, c.byref(mask), c.sizeof(mask), 0))

    def allow(path, access, optional=False):
        try:
            fd = os.open(path, os.O_PATH | os.O_CLOEXEC)
        except FileNotFoundError:
            if optional:
                return
            raise
        try:
            if not stat.S_ISDIR(os.fstat(fd).st_mode):
                access &= READ | WRITE | EXECUTE
            rule = PathRule(access, fd)
            check(libc.syscall(445, rules, 1, c.byref(rule), 0))
        finally:
            os.close(fd)

    try:
        # Keep the application, uploads, shared temp files and other processes outside the domain.
        for path in ("/usr/bin", "/usr/lib", "/usr/lib64", "/lib", "/lib64", "/bin"):
            allow(path, READ | LIST | EXECUTE, True)
        for path in ("/etc/ld.so.cache", "/etc/localtime", "/etc/fonts", "/etc/libreoffice",
                     "/etc/hosts", "/etc/nsswitch.conf", "/etc/papersize", "/etc/ImageMagick-6",
                     "/usr/share/fonts", "/usr/local/share/fonts", "/var/cache/fontconfig",
                     "/usr/share/fontconfig", "/usr/share/libreoffice", "/usr/share/locale",
                     "/var/lib/libreoffice/share/prereg/bundled", "/var/spool/libreoffice/uno_packages/cache",
                     "/usr/share/zoneinfo", "/usr/share/ghostscript", "/usr/share/poppler", "/usr/share/liblangtag",
                     "/usr/share/color/icc", "/var/lib/ghostscript/fonts",
                     "/usr/share/inkscape", "/usr/share/ImageMagick-6", "/usr/share/mime",
                     "/usr/share/glib-2.0", "/usr/share/icu", "/usr/share/hunspell",
                     "/usr/share/dict", "/usr/share/java", "/etc/ca-certificates/java",
                     "/usr/share/ca-certificates-java", "/etc/ssl/certs/java/cacerts",
                     "/proc/cpuinfo", "/proc/meminfo", "/dev/urandom", "/dev/random"):
            allow(path, READ | LIST, True)
        for path in Path("/etc").glob("java-*-openjdk"):
            allow(path, READ | LIST)
        allow("/dev/null", READ | WRITE)
        if not Path(source).is_file():
            raise ValueError("Invalid input file")
        allow(source, READ)
        for path in resources:
            if Path(path).resolve() in map(Path, ("/", "/tmp", "/home", "/var", "/etc", "/proc", "/usr")):
                raise ValueError("Invalid converter resource")
            allow(path, READ | LIST)
        for path in programs:
            if not Path(path).is_file():
                raise ValueError("Invalid converter executable")
            allow(path, READ | EXECUTE)
        if work is not None:
            allow(work, WORK)
        check(libc.prctl(38, 1, 0, 0, 0))  # PR_SET_NO_NEW_PRIVS
        check(libc.syscall(446, rules, 0))
    finally:
        os.close(rules)


def apply_job():
    """The trusted UNO supervisors keep their key and descriptors outside the converter."""
    policy = os.environ.pop(POLICY, None)
    if policy is not None:
        work, source, resources, programs = json.loads(policy)
        os.chdir(work)
        restrict(work, source, resources, programs)


def expected_name(target, name):
    """Some converters write page sequences or sidecar images instead of a single file."""
    if name == target.name or (not target.suffix and name == target.name + ".png"):
        return True
    stem, suffix = re.escape(target.stem), re.escape(target.suffix)
    if target.suffix.lower() in (".html", ".htm"):
        return re.fullmatch(stem + r"_html_[\w.-]+\.(?:png|jpe?g|gif|svg|bmp)", name, re.I)
    if target.suffix.lower() in (".png", ".jpg", ".jpeg") or target.name.endswith("-%d.tiff"):
        return re.fullmatch(re.escape(re.sub(r"-%d$", "", target.stem)) + r"-\d+" + suffix, name)
    return False


def job_environment():
    return {k: v for k, v in os.environ.items() if k in ("PATH", "LANG", "LC_ALL", "LC_CTYPE", "TZ")}


@contextmanager
def stage(source, destination, resources=(), programs=(), office=True):
    """Only publish regular files from the isolated output directory after success."""
    target = Path(destination).absolute()
    if not Path(source).is_file() or target.exists() or target.is_symlink():
        raise ValueError("Invalid converter input or existing destination")
    with tempfile.TemporaryDirectory(prefix="files-", dir=target.parent) as folder:
        work = Path(folder)
        out = work / "out"
        out.mkdir()
        env = dict(job_environment(), HOME=folder, TMPDIR=folder, TMP=folder, TEMP=folder, XDG_RUNTIME_DIR=folder,
                   MAGICK_TMPDIR=folder, XDG_CACHE_HOME=folder, XDG_CONFIG_HOME=folder)
        if office:
            env["BGERP_JOB_SOCKET"] = folder
        env[POLICY] = json.dumps([folder, os.path.abspath(source), list(resources), list(programs)])
        yield str(out / target.name), env
        if not stat.S_ISDIR(out.lstat().st_mode):
            raise ValueError("Invalid converter output directory")
        results = sorted(out.iterdir(), key=lambda p: p.name == target.name)
        if not results or (office and results[-1].name != target.name):
            raise ValueError("Missing converter output")
        for result in results:
            info = result.lstat()
            if (not stat.S_ISREG(info.st_mode) or info.st_nlink != 1 or not expected_name(target, result.name)
                    or os.path.lexists(target.parent / result.name)):
                raise ValueError("Invalid converter output")
        for result in results:
            # No overwrite of the job script, input link or pre-existing siblings.
            os.link(result, target.parent / result.name, follow_symlinks=False)


def office_files(guard, office, backend, args):
    """Resources installed outside system directories are specific to the selected adapter."""
    programs = [guard, shutil.which(office) or office]
    resources = []
    if backend == "jod":
        libraries = Path(args[2]).parent
        resources.append(str(libraries))
        if "-r" in args:
            resources.append(args[args.index("-r") + 1])
    elif backend == "unoconv":
        for cmd in args[:args.index("-f")]:
            programs.append(shutil.which(cmd) or cmd)
    else:
        resources.append(args[0])
    return resources, programs


def extract_text(guard, mode, program, *args):
    """Keep the original input name and publish only the expected text file."""
    binary = shutil.which(program) or program
    resources = []
    if mode == "--job-tesseract":
        source, base = args[:2]
        suffix = ".tsv" if args[-1] == "tsv" else ".txt"
        destination = base + suffix
        for path in ("/usr/share/tesseract-ocr", "/usr/share/tessdata", "/usr/local/share/tessdata"):
            if Path(path).is_dir():
                resources.append(path)
    else:
        source, option, destination = args[-3:]
        if option != "-o":
            raise ValueError("Missing MarkItDown output option")
        if Path("/etc/mime.types").is_file():
            resources.append("/etc/mime.types")
        # A dedicated Python environment may live outside the system directories.
        root = Path(binary).resolve().parent.parent
        if (root / "pyvenv.cfg").is_file():
            resources.extend((str(root / "pyvenv.cfg"), str(root / "lib")))
    with stage(source, destination, resources, [binary], office=False) as (output, env):
        command = list(args)
        if mode == "--job-tesseract":
            command[1] = output[:-len(suffix)]
        else:
            command[-1] = output
        status = subprocess.call([guard, binary, *command], env=env, stdin=subprocess.DEVNULL)
        if status:
            raise RuntimeError("Text extraction failed (exit %d)" % status)


def convert(guard, source, destination, program, *args):
    """Run a local PDF or image utility. Redirect only its output argument, never a password."""
    fonts = os.environ.get("BGERP_JOB_FONTS")
    resources = [fonts] if fonts else []
    config = os.environ.get("FONTCONFIG_FILE")
    if fonts and config and Path(config).is_file():
        resources.append(config)
    with stage(source, destination, resources, [shutil.which(program) or program], office=False) as (output, env):
        if fonts:
            env["GS_FONTPATH"] = fonts
            if config:
                env["FONTCONFIG_FILE"] = config
        command = list(args)
        for i, arg in enumerate(command):
            if (i == len(command) - 1 and arg == destination) or (
                    arg.startswith(("-sOutputFile=", "--export-")) and arg.partition("=")[2] == destination):
                command[i] = arg[:-len(destination)] + output
                break
        else:
            raise ValueError("Missing converter output option")
        # Do not include arguments (possibly a PDF password) in exception messages.
        status = subprocess.call([guard, program, *command], env=env, stdin=subprocess.DEVNULL)
        if status:
            raise RuntimeError("Conversion failed (exit %d)" % status)


if __name__ == "__main__":
    if sys.argv[1:] != ["--check"]:
        sys.exit(2)
    # Real check under the web user, including inheritance across exec. The parent cleans up.
    with tempfile.TemporaryDirectory() as folder:
        root = Path(folder)
        (root / "source").write_bytes(b"test")
        (root / "other").touch()
        probe = """import sys
with open(sys.argv[1], 'rb') as f, open(sys.argv[3], 'wb') as out:
    out.write(f.read())
try:
    open(sys.argv[2], 'rb')
except PermissionError:
    sys.exit(0)
sys.exit(1)"""
        convert(str(Path(__file__).with_name("offline.py")), root / "source", str(root / "output"),
                sys.executable, "-I", "-c", probe, str(root / "source"), str(root / "other"), str(root / "output"))
        if (root / "output").read_bytes() != b"test":
            sys.exit(1)
