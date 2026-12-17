"""Job-local LibreOffice for JODConverter and Unoconv. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import os
from pathlib import Path
import shutil
import signal
import socket
import subprocess
import sys
import tempfile
import time


def interrupt(signum, frame):
    """Run the same process cleanup on cancellation and timeout."""
    raise SystemExit(128 + signum)


def csv_options(source):
    """Unoconv with older LibreOffice otherwise reads UTF-8 exports as Windows-1252."""
    if Path(source).suffix.lower() == ".csv":
        try:
            with open(source, encoding="utf-8-sig") as stream:
                header = stream.readline(8192)
                if "," in header and ";" not in header and "\t" not in header:
                    while stream.read(65536):
                        pass
                    return ["-i", "FilterOptions=44,34,76,1"]
        except UnicodeDecodeError:
            pass
    return []


def stop(process):
    """Stop only this job's process group, including any remaining children."""
    try:
        os.killpg(process.pid, signal.SIGTERM)
        try:
            process.wait(timeout=5)
        except subprocess.TimeoutExpired:
            pass
        os.killpg(process.pid, signal.SIGKILL)
    except ProcessLookupError:
        pass
    process.wait()


def run(guard, office, backend, *args, timeout=180, client_guard=None, private=False, environment=None):
    """Always guard Office and optionally restrict the client to its own UNO port."""
    *client, source, destination = args
    output = Path(destination)
    existed = output.exists()
    if not office or not os.path.isfile(guard) or not os.access(guard, os.X_OK):
        raise RuntimeError("Missing Office executable or network guard")
    if client_guard is not None and not os.access(client_guard, os.X_OK):
        raise RuntimeError("Missing Office client network guard")
    start, execute, connect = subprocess.Popen, subprocess.run, socket.create_connection
    if private:
        if not client_guard:
            raise RuntimeError("Private Office ports require the client guard")
        sys.dont_write_bytecode = True
        sys.path.insert(0, str(Path(client_guard).resolve().parent))
        from officePorts import job_commands
        start, execute, connect = job_commands()
    with tempfile.TemporaryDirectory(prefix="office-", dir=output.parent) as work:
        env = dict(environment or os.environ, BGERP_UNO_OFFICE=office, HOME=work)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            address = sock.getsockname()
            port = str(address[1])
        if backend == "jod":
            # Each CLI starts Office itself. Give it only the guarded executables.
            program = Path(work, "program")
            program.mkdir()
            for name in ("soffice.bin", "soffice"):
                (program / name).symlink_to(guard)
            if client[1] == "-jar":
                client.insert(1, "-Doffice.home=" + work)
            else:
                client.extend(["--office-home", work, "--host-name", "127.0.0.1"])
                if environment is not None:
                    # The Unix manager enumerates other jobs via /proc. This job owns its process group.
                    client.extend(["--process-manager", "org.jodconverter.local.process.PureJavaProcessManager"])
            client.insert(1, "-Djava.io.tmpdir=" + work)
            command = client + ["--port", port, source, destination]
            if client_guard:
                if private:
                    command.insert(1, "-XX:+DisableAttachMechanism")
                # Java starts the Office listener in its own process tree.
                command = [client_guard, port, port] + command
        elif backend == "unoconv":
            if environment is not None:
                # Avoid Unoconv's glob over /usr and /opt.
                env["UNO_PATH"] = "/usr/lib/libreoffice/program"
            if Path(source).suffix.lower() == ".csv" and Path(source).is_symlink():
                # UNO follows fileman's link to an extensionless blob and opens it in Writer.
                source = shutil.copyfile(source, os.path.join(work, "input.csv"))
            command = [guard, "--headless", "--norestore", "--nologo", "--nofirststartwizard",
                       "-env:UserInstallation=" + Path(work, "profile").as_uri(),
                       "--accept=socket,host=127.0.0.1,port=" + port + ";urp;StarOffice.ComponentContext"]
            client.extend(csv_options(source))
            client.extend(["--no-launch", "--server", "127.0.0.1", "--port", port, "-o", destination, source])
            if client_guard:
                client = [client_guard, port, ""] + client
                if private:
                    # Here the listener starts separately from the Unoconv client.
                    command = [client_guard, port, port] + command
        else:
            raise ValueError("Unknown Office converter")

        deadline = time.monotonic() + timeout
        complete = False
        process = start(command, env=env, start_new_session=True, stdin=subprocess.DEVNULL)
        try:
            while process.poll() is None:
                if time.monotonic() >= deadline:
                    raise subprocess.TimeoutExpired(command, timeout)
                try:
                    process.wait(timeout=0.3)
                    break
                except subprocess.TimeoutExpired:
                    pass
                # LibreOffice normally connects to its own port to wake accept() on
                # shutdown. The guard blocks that too, so the parent wakes it.
                try:
                    with connect(address, timeout=0.2):
                        pass
                except OSError:
                    continue
                if backend == "unoconv":
                    execute(client, check=True, env=env, stdin=subprocess.DEVNULL, timeout=max(1, deadline - time.monotonic()))
                    break
            if backend == "unoconv" and process.poll() is not None:
                raise RuntimeError("Guarded Office stopped unexpectedly")
            if backend == "jod" and process.returncode:
                raise subprocess.CalledProcessError(process.returncode, command)
            if not output.is_file() or not output.stat().st_size:
                raise RuntimeError("Missing Office conversion result")
            complete = True
        finally:
            stop(process)
            # fileman accepts an existing file, even one left by a failed conversion.
            if not complete and not existed and output.is_file():
                output.unlink()


if __name__ == "__main__":
    signal.signal(signal.SIGTERM, interrupt)
    if sys.argv[1] == "--client-guard":
        private = sys.argv[3] == "--private-ports"
        args = sys.argv[4:] if private else sys.argv[3:]
        if args[0] == "--job-files":
            _, guard, office, backend, *client, source, destination = args
            sys.dont_write_bytecode = True
            sys.path.insert(0, str(Path(guard).resolve().parent))
            from jobFiles import office_files, stage
            with stage(source, destination, *office_files(guard, office, backend, client)) as (output, env):
                run(guard, office, backend, *client, source, output, client_guard=sys.argv[2],
                    private=private, environment=env)
        else:
            run(*args, client_guard=sys.argv[2], private=private)
    else:
        run(*sys.argv[1:])
