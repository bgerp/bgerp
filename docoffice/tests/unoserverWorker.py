"""Unoserver worker lifecycle checks. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import importlib.util
import os
from pathlib import Path
import signal
import subprocess
import tempfile
import unittest
from unittest import mock

spec = importlib.util.spec_from_file_location(
    "worker", Path(__file__).resolve().parents[1] / "unoserver" / "convert.py"
)
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)


class Lifecycle(unittest.TestCase):
    """Real child processes with simulated success, client failure and timeout."""

    def test_network_guard(self):
        """Both launch paths must stop if the configured guard cannot start."""
        for extension in ("csv", "xlsx"):
            with self.subTest(extension=extension), tempfile.TemporaryDirectory() as directory:
                source = Path(directory, "input." + extension)
                source.write_text("test", encoding="utf-8")
                output = Path(directory, "output.pdf")
                guard = str(Path(directory, "missing guard"))
                with mock.patch.object(worker.subprocess, "Popen") as start:
                    with self.assertRaises(RuntimeError):
                        worker.convert(directory, "soffice", str(source), str(output), "/bin/true", guard)
                    start.assert_not_called()
                with mock.patch.object(worker.subprocess, "Popen", side_effect=FileNotFoundError) as launch:
                    with self.assertRaises(FileNotFoundError):
                        worker.convert(directory, "soffice", str(source), str(output), guard)
                launch.assert_called_once()
                command = launch.call_args.args[0]
                program = command[0] if extension == "csv" else command[command.index("--executable") + 1]
                self.assertEqual(program, guard)
                self.assertEqual(launch.call_args.kwargs["env"]["BGERP_UNO_OFFICE"], "soffice")
                self.assertFalse(output.exists())

    def test_html_input_filter(self):
        """Load HTML as Writer only for DOCX; keep other imports autodetected."""
        for source, extension, expected in (
            ("form.html", ".docx", ["--input-filter", "HTML (StarWriter)"]),
            ("form.HTM", ".DOCX", ["--input-filter", "HTML (StarWriter)"]),
            ("form.html", ".pdf", []), ("form.html", ".odt", []),
            ("form.html", ".rtf", []), ("form.docx", ".html", []),
            ("form.odt", ".docx", []), ("table.xlsx", ".pdf", []),
        ):
            with self.subTest(source=source, extension=extension), tempfile.TemporaryDirectory() as directory:
                output = Path(directory, "result" + extension)

                def client(*args, **kwargs):
                    """Complete the simulated conversion without starting Office."""
                    output.write_bytes(b"document")

                with mock.patch.object(worker.subprocess, "Popen"), \
                     mock.patch.object(worker.subprocess, "run", side_effect=client) as run, \
                     mock.patch.object(worker.os, "killpg"):
                    worker.convert(directory, "soffice", source, str(output))
                command = run.call_args.args[0]
                if expected:
                    position = command.index("--input-filter")
                    self.assertEqual(command[position:position + 2], expected)
                else:
                    self.assertNotIn("--input-filter", command)

    def test_cleanup(self):
        """Stop the owned process, preserve unrelated processes and remove the profile."""
        original_popen = subprocess.Popen
        sentinel = original_popen([worker.sys.executable, "-c", "import time; time.sleep(60)"])
        try:
            for failure in (None, subprocess.CalledProcessError(1, "client"),
                            subprocess.TimeoutExpired("client", 180), SystemExit(143)):
                children = []

                def start(command, **options):
                    """Replace only the server executable; retain real process isolation."""
                    self.assertTrue(options["start_new_session"])
                    self.assertEqual(command[1:3], ["-m", "unoserver.server"])
                    child = original_popen([worker.sys.executable, "-c", "import time; time.sleep(60)"], **options)
                    children.append(child)
                    return child

                with tempfile.TemporaryDirectory() as directory:
                    def client(*args, **kwargs):
                        """Model a complete or partially written output file."""
                        Path(directory, "out.pdf").write_bytes(b"partial" if failure else b"complete")
                        if failure is not None:
                            raise failure

                    with mock.patch.object(worker.subprocess, "Popen", side_effect=start), \
                         mock.patch.object(worker.subprocess, "run", side_effect=client) as run:
                        if failure is None:
                            worker.convert(directory, "soffice", "input.docx", directory + "/out.pdf")
                        else:
                            with self.assertRaises(type(failure)):
                                worker.convert(directory, "soffice", "input.docx", directory + "/out.pdf")
                        self.assertEqual(run.call_args.kwargs["timeout"], 180)
                    self.assertEqual(list(Path(directory).iterdir()), [] if failure else [Path(directory, "out.pdf")])
                self.assertIsNotNone(children[0].poll())
                self.assertIsNone(sentinel.poll())
                with self.assertRaises(ProcessLookupError):
                    os.killpg(children[0].pid, 0)
        finally:
            sentinel.terminate()
            sentinel.wait()

    def test_signal(self):
        """Termination unwinds the worker rather than leaving its server running."""
        with self.assertRaises(SystemExit) as result:
            worker.interrupt(signal.SIGTERM, None)
        self.assertEqual(result.exception.code, 143)


if __name__ == "__main__":
    unittest.main()
