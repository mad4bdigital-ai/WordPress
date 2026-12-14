"""Exact detached FAORE candidate evidence, not an installer or approval."""
import hashlib
import json
import tempfile
import unittest
import subprocess
import sys
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
MANIFEST=ROOT/'release/detached-runtime-99608e3781.json'


def sha(data):
    return hashlib.sha256(data).hexdigest()


class DetachedRuntimeReleaseTests(unittest.TestCase):
    def test_exact_bundle_and_original_lock(self):
        row=json.loads(MANIFEST.read_text())
        digest=row.pop('manifest_sha256')
        self.assertEqual(digest,sha(json.dumps(row,sort_keys=True,separators=(',',':')).encode()))
        self.assertFalse(row['publication_authorized'])
        self.assertFalse(row['owner_enrolled'])
        self.assertFalse(row['service_activated'])
        self.assertTrue(row['release_root'].endswith('/'+row['source_commit']))
        owner=row['owner_candidate']
        self.assertEqual(owner['locks'],['/run/lock/mad4b-central-wpcli-site.lock'])
        self.assertEqual(owner['file_claims'],[
            {k:f[k] for k in ('source','target')} for f in row['files']])
        service=(ROOT/'release/97-shared-wpcli-slot.conf.CANDIDATE').read_bytes()
        self.assertEqual(sha(service),row['service_candidate']['sha256'])
        text=service.decode()
        self.assertIn('WorkingDirectory='+row['release_root'],text)
        self.assertIn('flock -n -E 75 '+owner['locks'][0],text)
        self.assertIn(row['release_root']+'/stdio_probe_auto.py',text)
        self.assertNotIn('/source-git/',text)
        self.assertIn('SuccessExitStatus=75',text)

    def test_five_file_import_closure_in_detached_fixture(self):
        row=json.loads(MANIFEST.read_text())
        with tempfile.TemporaryDirectory() as temp:
            for f in row['files']:
                name=Path(f['source']).name
                # Historical evidence binds the immutable candidate commit,
                # not today's moving checkout. Never rewrite its digest.
                raw=subprocess.check_output(
                    ['git','show',row['source_commit']+':'+f['source']],
                    cwd=ROOT,timeout=10)
                self.assertEqual(sha(raw),f['sha256'])
                compile(raw,name,'exec')
                (Path(temp)/name).write_bytes(raw)
            subprocess.run([sys.executable,'-B','-c',
                'import stdio_probe_auto, broker_313_readiness, stdio_read_probe'],
                cwd=temp,check=True,timeout=10)

    def test_current_runtime_import_closure_separate_from_historical_proof(self):
        row=json.loads(MANIFEST.read_text())
        with tempfile.TemporaryDirectory() as temp:
            for f in row['files']:
                name=Path(f['source']).name
                raw=(ROOT/name).read_bytes()
                compile(raw,name,'exec')
                (Path(temp)/name).write_bytes(raw)
            subprocess.run([sys.executable,'-B','-c',
                'import stdio_probe_auto, broker_313_readiness, stdio_read_probe'],
                cwd=temp,check=True,timeout=10)
