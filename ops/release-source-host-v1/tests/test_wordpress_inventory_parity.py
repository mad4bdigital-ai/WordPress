"""Cross-language source-bound inventory tests; no live site or signing."""
import json, os, pathlib, subprocess, tempfile, unittest
import source_preflight as p

ROOT=pathlib.Path(__file__).resolve().parents[3]
MU=ROOT/'wp-content/mu-plugins/532-mad4b-release-source-admission.php'
POLICY=json.loads((pathlib.Path(p.__file__).parent/'policy.json').read_text())
PHP=r'''
define('ABSPATH',__DIR__);
define('WP_CONTENT_DIR',$argv[1].'/wp-content');
function add_action(...$args){}
class WP_Error {public $code,$data;function __construct($code,$msg='',$data=[]){$this->code=$code;$this->data=$data;}}
function is_wp_error($x){return $x instanceof WP_Error;}
require $argv[2];
$r=MAD4B_Release_Source_Admission::current_site_inventory();
echo json_encode(is_wp_error($r)?['error'=>$r->code,'data'=>$r->data]:$r);
'''
class InventoryParity(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory(dir=os.environ.get("MAD4B_INVENTORY_TEST_TMPDIR"))
  self.site=pathlib.Path(self.tmp.name)
  self.mu=self.site/'wp-content/mu-plugins'
  self.mu.mkdir(parents=True)
  self.plugin=self.site/'wp-content/plugins/mad4b-site-control-plane'
  self.plugin.mkdir(parents=True)
  (self.plugin/'main.php').write_text('<?php')
 def tearDown(self):
  self.tmp.cleanup()
 def wp(self):
  return json.loads(subprocess.check_output(['php','-r',PHP,str(self.site),str(MU)]))
 def parity(self):
  expected=p.inventory_live(self.site,POLICY)
  self.assertEqual(self.wp(),{'sha256':p.inventory_digest(expected),'files':len(expected)})
 def test_every_original_root_and_suffix(self):
  (self.mu/'001-mad4b-boot.php').write_text('boot')
  (self.mu/'unmanaged.php').write_text('excluded')
  for name in p.MU_NESTED_ROOTS:
   d=self.mu/name;d.mkdir()
   (d/'.hidden.php').write_text('hidden')
   (d/'backup.js.bak').write_text('backup')
   for suffix in p.MU_SOURCE_SUFFIXES:
    (d/('file'+suffix.upper())).write_text(name+suffix)
  self.parity()
 def test_all_original_aliases(self):
  for name,alias in p.MU_LEGACY_ALIASES.items():
   d=self.site/'wp-content/plugins'/alias;d.mkdir(parents=True)
   (d/'module.php').write_text(name)
   (self.mu/name).symlink_to(d,target_is_directory=True)
  self.parity()
 def test_wrong_alias_denied(self):
  (self.mu/'assets').symlink_to(self.plugin,target_is_directory=True)
  with self.assertRaises(p.Blocked):p.inventory_live(self.site,POLICY)
  self.assertIn('error',self.wp())
 def test_nested_symlink_denied(self):
  d=self.mu/'assets';d.mkdir()
  (d/'linked.php').symlink_to(self.plugin/'main.php')
  with self.assertRaises(p.Blocked):p.inventory_live(self.site,POLICY)
  self.assertIn('error',self.wp())
 def test_unreadable_directory_reports_exact_logical_path(self):
  # Build and inspect a disposable filesystem using actual PHP UID 33,
  # not a mocked permission predicate. No deployed directory is touched.
  script=r"""
  define('ABSPATH',__DIR__);
  $base=sys_get_temp_dir().'/mad4b-permission-fixture-'.bin2hex(random_bytes(8));
  if(!function_exists('posix_setuid')||posix_geteuid()!==0){echo 'SKIP';exit;}
  mkdir($base,0755);chmod($base,0755);chown($base,33);
  define('WP_CONTENT_DIR',$base.'/wp-content');
  $root=WP_CONTENT_DIR.'/plugins/mad4b-site-control-plane';
  mkdir($root,0755,true);
  foreach([WP_CONTENT_DIR,dirname($root),$root] as $path){chmod($path,0755);chown($path,33);}
  $blocked=$root.'/.mad4b-stage.fixture';
  mkdir($blocked,0700);chmod($blocked,0700);
  function add_action(...$args){}
  class WP_Error {public $code,$data;function __construct($c,$m='',$d=[]){$this->code=$c;$this->data=$d;}}
  function is_wp_error($v){return $v instanceof WP_Error;}
  require $argv[1];
  if(!posix_setgid(33)||!posix_setuid(33))throw new RuntimeException('fixture uid drop failed');
  try{
    $r=MAD4B_Release_Source_Admission::current_site_inventory();
    echo json_encode(is_wp_error($r)?['error'=>$r->code,'data'=>$r->data]:$r);
  }finally{
    rmdir($blocked);rmdir($root);rmdir(dirname($root));rmdir(WP_CONTENT_DIR);rmdir($base);
  }
  """
  raw=subprocess.check_output(['php','-r',script,str(MU)]).decode()
  if raw=='SKIP':self.skipTest('root and POSIX fixture required')
  self.assertEqual(json.loads(raw),{'error':'mad4b_preflight_inventory_directory_unreadable','data':{'inventory_path':'plugin/.mad4b-stage.fixture','inventory_complete':False}})
 def test_nested_change_invalidates_digest(self):
  d=self.mu/'assets';d.mkdir();f=d/'a.css';f.write_text('old')
  self.parity();before=self.wp();f.write_text('new');self.parity()
  self.assertNotEqual(before['sha256'],self.wp()['sha256'])
if __name__=='__main__':unittest.main()
