from pathlib import Path
import json
import subprocess
import sys
import tempfile
import unittest

SOURCE=Path(__file__).resolve().parents[1]/'integrations/registry_digest_subprocess.py'
ROOT=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
PLANS=Path('/var/lib/mad4b/dynamic-operation-registry/plans')

class RegistryDigestSubprocessTests(unittest.TestCase):
    def test_fresh_process_discovers_enrolled_operations(self):
        with tempfile.TemporaryDirectory() as td:
            proc=subprocess.run([sys.executable,'-I',str(SOURCE),str(ROOT),str(PLANS),'/var/lib/mad4b/dynamic-operation-registry/swap.lock'],capture_output=True,text=True,timeout=25)
        self.assertEqual(proc.returncode,0,proc.stderr)
        rows=json.loads(proc.stdout)
        self.assertGreaterEqual(len(rows),1)
        self.assertIn('company.code.release',rows.values())

    def test_missing_root_fails_closed(self):
        with tempfile.TemporaryDirectory() as td:
            proc=subprocess.run([sys.executable,'-I',str(SOURCE),str(Path(td)/'missing'),str(PLANS),'/var/lib/mad4b/dynamic-operation-registry/swap.lock'],capture_output=True,text=True,timeout=15)
        self.assertNotEqual(proc.returncode,0)
        self.assertFalse(proc.stdout.strip())
