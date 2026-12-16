"""Restricted Office failure paths. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import importlib.util
import os
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest import mock


spec = importlib.util.spec_from_file_location("worker", Path(__file__).resolve().parents[1] / "restricted.py")
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)


class RestrictedOffice(unittest.TestCase):
    def test_missing_guard(self):
        with tempfile.TemporaryDirectory() as work, mock.patch.object(subprocess, "Popen") as start:
            for backend in ("jod", "unoconv"):
                with self.assertRaises(RuntimeError):
                    worker.run(Path(work, "missing"), "soffice", backend, "client", "input", Path(work, "out"))
                with self.assertRaises(RuntimeError):
                    worker.run("/bin/true", "soffice", backend, "client", "input", Path(work, "out"),
                               client_guard=Path(work, "missing"))
            start.assert_not_called()

    def test_no_fallback(self):
        """A failed Office launch must not hand the file to Unoconv."""
        with tempfile.TemporaryDirectory() as work, mock.patch.object(subprocess, "run") as client:
            with self.assertRaises(RuntimeError):
                worker.run("/bin/false", "soffice", "unoconv", "client", "in", Path(work, "out"))
            client.assert_not_called()
            self.assertEqual(list(Path(work).iterdir()), [])

    def test_partial_output(self):
        """A failed or timed out CLI cannot leave a partial output or a running worker."""
        with tempfile.TemporaryDirectory() as work:
            cli = Path(work, "java")
            for end, error in (("exit 1", subprocess.CalledProcessError), ("exec sleep 30", subprocess.TimeoutExpired)):
                cli.write_text('#!/bin/sh\necho $$ > "$HOME/../pid"\necho partial > "$HOME/../out"\n' + end)
                cli.chmod(0o700)
                with self.assertRaises(error):
                    worker.run("/bin/false", "soffice", "jod", cli, "-jar", "app", "in", Path(work, "out"), timeout=1)
                self.assertFalse(Path(work, "out").exists())
                self.assertFalse(list(Path(work).glob("office-*")))
                with self.assertRaises(ProcessLookupError):
                    os.killpg(int(Path(work, "pid").read_text()), 0)

    def test_csv_encoding(self):
        with tempfile.TemporaryDirectory() as work:
            source = Path(work, "export.csv")
            for encoding in ("utf-8", "cp1251"):
                source.write_text("Място,Сума\nСофия,12.5\n", encoding=encoding)
                self.assertEqual(bool(worker.csv_options(source)), encoding == "utf-8")


if __name__ == "__main__":
    unittest.main()
