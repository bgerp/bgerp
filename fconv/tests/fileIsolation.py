"""Job-local file access tests. Copyright 2026 Experta EOOD. GPL-3.0-or-later."""

import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest import mock


ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
from jobFiles import stage


PROBE = """
import os, sys, subprocess
from pathlib import Path
source, other, output = map(Path, sys.argv[1:])
assert source.read_bytes() == b'input'
assert 'TEST_SECRET' not in os.environ
link = output.parent / 'link'
link.symlink_to(other)
for operation in (other.read_bytes, link.read_bytes, lambda: os.listdir(source.parent),
                  lambda: source.write_bytes(b'changed'), lambda: os.truncate(source, 0),
                  lambda: other.write_bytes(b'changed'), lambda: other.rename(output),
                  lambda: os.link(other, output), lambda: (other.parent / 'foreign').touch()):
    try:
        operation()
    except OSError as exc:
        if exc.errno not in (1, 13, 18):
            raise
    else:
        sys.exit('Unexpected access')
link.unlink()
child = subprocess.run([sys.executable, '-I', '-c', 'import sys;open(sys.argv[1])', other],
                       stderr=subprocess.PIPE)
assert child.returncode != 0 and b'PermissionError' in child.stderr
output.write_bytes(b'result')
"""


class Isolation(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        self.other = self.root / "other"
        self.other.write_bytes(b"private")
        data = self.root / "data"
        data.write_bytes(b"input")
        self.source = self.root / "Кирилица ' тест.docx"
        self.source.symlink_to(data)
        self.target = self.root / "output.pdf"

    def test_converter_and_child(self):
        with mock.patch.dict(os.environ, TEST_SECRET="secret"):
            subprocess.run([ROOT / "offline.py", "--job-files", self.source, self.target,
                            "/usr/bin/python3", "-I", "-c", PROBE, self.source, self.other, self.target],
                           check=True, timeout=10)
        self.assertEqual(self.target.read_bytes(), b"result")
        self.assertEqual(self.other.read_bytes(), b"private")
        self.assertEqual(self.source.read_bytes(), b"input")

    def test_office_client(self):
        with stage(self.source, self.target) as (output, env):
            subprocess.run([ROOT / "officeClient.py", "12345", "", "/usr/bin/python3", "-I",
                            "-c", PROBE, self.source, self.other, output], env=env, check=True, timeout=10)
        self.assertEqual(self.target.read_bytes(), b"result")

    def test_failed_or_unsafe_output(self):
        for kind in ("failure", "symlink", "link", "sidecar", "directory"):
            with self.subTest(kind=kind), self.assertRaises((ValueError, RuntimeError)):
                with stage(self.source, self.target) as (output, env):
                    path = Path(output)
                    if kind == "symlink":
                        path.symlink_to(self.other)
                    elif kind == "link":
                        os.link(self.other, path)
                    elif kind == "directory":
                        path.parent.rmdir()
                        path.parent.symlink_to(self.root)
                    else:
                        path.write_bytes(b"partial")
                        if kind == "failure":
                            raise RuntimeError("converter failed")
                        path.with_name("callback.sh").touch()
            self.assertFalse(self.target.exists())
            self.assertFalse((self.root / "callback.sh").exists())
            self.assertEqual(self.other.read_bytes(), b"private")
            self.assertFalse(list(self.root.glob("files-*")))

    def test_preserve_existing_output(self):
        self.target.write_bytes(b"existing")
        with self.assertRaises(ValueError), stage(self.source, self.target):
            self.fail("Existing output accepted")
        self.assertEqual(self.target.read_bytes(), b"existing")

    def test_converter_failure(self):
        command = [ROOT / "offline.py", "--job-files", self.source, self.target,
                   "/usr/bin/python3", "-I", "-c",
                   "import sys;open(sys.argv[-1],'w').write('partial');sys.exit(1)", self.target]
        result = subprocess.run(command, stderr=subprocess.PIPE, timeout=10)
        self.assertNotEqual(result.returncode, 0)
        self.assertIn(b"Conversion failed (exit 1)", result.stderr)
        self.assertFalse(self.target.exists())
        self.assertFalse(list(self.root.glob("files-*")))


if __name__ == "__main__":
    unittest.main()
