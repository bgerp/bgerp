"""Single-job Unoserver bridge. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import os
import signal
import socket
import subprocess
import sys
import tempfile
from pathlib import Path


def interrupt(signum, frame):
    """Allow the conversion's finally block to clean up on termination."""
    raise SystemExit(128 + signum)


def convert(library, office, source, destination, guard=None, client_guard=None, port_option=None, environment=None):
    """Use upstream server/client, bounded execution and an owned process group."""
    output = Path(destination)
    existed = output.exists()
    environment = dict(environment or os.environ, PYTHONPATH=library, PYTHONDONTWRITEBYTECODE="1")
    if client_guard is not None and (not guard or not os.access(client_guard, os.X_OK)):
        raise RuntimeError("Missing Office network guard")
    if port_option is not None and (port_option != "--private-ports" or not client_guard):
        raise RuntimeError("Invalid Office port configuration")
    if port_option:
        sys.dont_write_bytecode = True
        sys.path.insert(0, str(Path(client_guard).resolve().parent))
        from officePorts import job_commands, protect_memory
    if guard:
        environment["BGERP_UNO_OFFICE"] = office
        office = guard
    with tempfile.TemporaryDirectory(prefix="unoserver-", dir=Path(destination).parent) as work:
        utf8_csv = False
        if Path(source).suffix.lower() == ".csv":
            if port_option:
                protect_memory()
            try:
                Path(source).read_text(encoding="utf-8-sig")
                utf8_csv = True
            except UnicodeDecodeError:
                pass
        # Reserve both ports together, so the OS cannot return the same port twice.
        with socket.socket() as rpc, socket.socket() as uno:
            rpc.bind(("127.0.0.1", 0))
            uno.bind(("127.0.0.1", 0))
            rpc_port = str(rpc.getsockname()[1])
            uno_port = str(uno.getsockname()[1])
        command = [sys.executable, "-m", "unoserver.server", "--port", rpc_port,
                   "--uno-port", uno_port, "--executable", office,
                   "--user-installation", work, "--temp-dir", work,
                   "--conversion-timeout", "120", "--quiet"]
        start, execute = subprocess.Popen, subprocess.run
        if utf8_csv:
            if port_option:
                # Direct CSV import has no client supervisor to apply the process rules.
                environment["BGERP_PRIVATE_OFFICE"] = "1"
            # Unoserver 3.7 has no import FilterOptions; older Office needs explicit UTF-8.
            # Keep fconv's CSV symlink name. LibreOffice uses this basename for its output.
            command = [office, "--headless", "--norestore",
                       "-env:UserInstallation=" + Path(work, "profile").as_uri(),
                       "--infilter=Text - txt - csv (StarCalc):44,34,76,1",
                       "--convert-to", output.suffix[1:], "--outdir", work,
                       str(Path(source).absolute())]
        elif client_guard:
            if port_option:
                start, execute, _ = job_commands()
            # The RPC server talks only to UNO and starts both local listeners.
            command = [client_guard, uno_port, rpc_port + "," + uno_port] + command
        server = start(command, env=environment, start_new_session=True, stdin=subprocess.DEVNULL)
        try:
            if utf8_csv:
                code = server.wait(timeout=180)
                if code:
                    raise subprocess.CalledProcessError(code, command)
                Path(work, Path(source).stem + output.suffix).replace(output)
            else:
                input_filter = []
                if Path(source).suffix.lower() in (".html", ".htm") and output.suffix.lower() == ".docx":
                    # WebDocument has no DOCX export filter; load HTML as a Writer document.
                    input_filter = ["--input-filter", "HTML (StarWriter)"]
                client = [client_guard, rpc_port, ""] if client_guard else []
                execute(
                    client + [sys.executable, "-c", "from unoserver.client import converter_main; converter_main()",
                     "--port", rpc_port, "--host-location", "local", "--quiet"] + input_filter + [
                     str(Path(source).resolve()), str(output.resolve())],
                    env=environment, check=True, timeout=180, stdin=subprocess.DEVNULL,
                )
            if not output.is_file() or output.stat().st_size == 0:
                raise RuntimeError("Unoserver did not produce a document")
        except BaseException:
            # fileman checks existence; a partial output must not look successful.
            if not existed and output.is_file():
                output.unlink()
            raise
        finally:
            # Stop only this job's server and Office children, including on timeout.
            try:
                os.killpg(server.pid, signal.SIGTERM)
                try:
                    server.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    pass
                os.killpg(server.pid, signal.SIGKILL)
            except ProcessLookupError:
                pass
            server.wait()


if __name__ == "__main__":
    signal.signal(signal.SIGTERM, interrupt)
    if sys.argv[-1] == "--job-files":
        library, office, source, destination, guard, client, *options = sys.argv[1:-1]
        sys.dont_write_bytecode = True
        sys.path.insert(0, str(Path(guard).resolve().parent))
        from jobFiles import office_files, stage
        with stage(source, destination, *office_files(guard, office, "unoserver", [library])) as (output, env):
            convert(library, office, source, output, guard, client, *options, environment=env)
    else:
        convert(*sys.argv[1:])
