"""CI contract: exact-origin LiteSpeed purge keeps new scope guards."""
import unittest
import subprocess
import sys
import tempfile
import json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
SRC=ROOT/'wp-content/plugins/mad4b-site-control-plane/includes/adapters/class-mad4b-scp-litespeed-adapter.php'
WF=ROOT/'.github/workflows/mad4b-site-control-plane.yml'
class PurgeScope(unittest.TestCase):
 def test_same_origin_required_before_purge(self):
  text=SRC.read_text()
  start=text.index('public function purge_url(')
  body=text[start:text.index('public function purge_all()',start)]
  for witness in (
   'wp_parse_url( home_url() )',
   "strtolower( $target['scheme']",
   "strtolower( $target['host']",
   "isset( $target['port'] )",
   "isset( $target['user'] )",
   "isset( $target['pass'] )",
   "isset( $target['fragment'] )",
   'Only the exact enrolled WordPress site origin can be purged.',
  ):
   self.assertIn(witness,body)
  self.assertLess(body.index('Only the exact enrolled WordPress site origin can be purged.'),
                  body.index("do_action( 'litespeed_purge_url'"))
 def test_workflow_asserts_current_stronger_source(self):
  wf=WF.read_text()
  self.assertIn('Only the exact enrolled WordPress site origin can be purged.',wf)
  self.assertNotIn('Only this WordPress site can be purged',wf)
class FixtureConfig(unittest.TestCase):
 def setUp(self):
  runner=ROOT/'wp-content/plugins/mad4b-site-control-plane/tests/run-query-cache-redis-process-fixture.sh'
  self.code=runner.read_text().split("<<'PYCONF'\n",1)[1].split("\nPYCONF",1)[0]
  self.native_root="""<?php
const CONF_FILE = '.litespeed_conf.php';
const CONF_FILE_LEGACY = '.litespeed_conf.dat';
const CONF_FILE_GUARD = 'fixture';
function parse_conf_file() {}
"""
  self.dual="$data_file = file_exists( WP_CONTENT_DIR . '/.litespeed_conf.php' ) ? WP_CONTENT_DIR . '/.litespeed_conf.php' : WP_CONTENT_DIR . '/.litespeed_conf.dat';"
 def run_config(self,dropin,expected,native_root=None):
  with tempfile.TemporaryDirectory() as path:
   root=Path(path)
   (root/'object-cache.php').write_text(dropin)
   src=root/'plugins/litespeed-cache/src'
   src.mkdir(parents=True)
   (src/'root.cls.php').write_text(self.native_root if native_root is None else native_root)
   run=subprocess.run([sys.executable,'-c',self.code,path],capture_output=True,text=True)
   if expected is None:
    self.assertNotEqual(run.returncode,0)
    self.assertFalse(list(root.glob('.litespeed_conf.*')))
    return
   self.assertEqual(run.returncode,0,run.stderr)
   files=list(root.glob('.litespeed_conf.*'))
   self.assertEqual([f.name for f in files],[expected])
   raw=files[0].read_text()
   if expected.endswith('.php'):
    self.assertTrue(raw.startswith("<?php exit; // LiteSpeed Cache runtime configuration. Do not edit. ?>\n"))
    raw=raw.split('\n',1)[1]
   self.assertEqual(json.loads(raw)['object-host'],'/fixture-socket/redis.sock')
 def test_guarded_only(self):
  self.run_config("WP_CONTENT_DIR . '/.litespeed_conf.php'",'.litespeed_conf.php')
 def test_legacy_only(self):
  self.run_config("WP_CONTENT_DIR . '/.litespeed_conf.dat'",'.litespeed_conf.dat')
 def test_recognized_dual_prefers_guarded(self):
  self.run_config(self.dual,'.litespeed_conf.php')
 def test_dual_without_precedence_fails(self):
  self.run_config("'.litespeed_conf.php'; '.litespeed_conf.dat';",None)
 def test_dual_without_parser_contract_fails(self):
  self.run_config(self.dual,None,'<?php')
 def test_unknown_fails(self):
  self.run_config('unknown',None)
if __name__=='__main__':unittest.main()
