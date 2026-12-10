import subprocess
import tempfile
import unittest
from pathlib import Path

NATIVE=Path(__file__).resolve().parents[1]/'wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/mad4b-company-neutral-admin-links.php'
MU=Path('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy/wp-content/mu-plugins/mad4b-company-neutral-admin-links.php')
SOURCE=NATIVE if NATIVE.is_file() else MU

class AdminAliasContract(unittest.TestCase):
    def test_aliases_and_admin_hooks(self):
        self.assertTrue(SOURCE.is_file())
        with tempfile.TemporaryDirectory() as d:
            runner=Path(d)/'test.php'
            runner.write_text('''<?php
const ABSPATH='/tmp/';
$GLOBALS['hooks']=[];
function is_admin(){return true;}
function add_filter($h,$cb,$p=10,$args=1){$GLOBALS['hooks'][$h][$p][]=$cb;}
function add_action($h,$cb,$p=10,$args=1){add_filter($h,$cb,$p,$args);}
$_SERVER['SCRIPT_NAME']='/wp-admin/index.php';
require $argv[1];
function check($condition,$name){if(!$condition){fwrite(STDERR,$name." failed\\n");exit(2);}}
check(mad4b_company_admin_page_aliases()['abk-date-formats']==='accommodation-date-formats','alias');
check(mad4b_company_admin_link('/wp-admin/admin.php?page=abk-selling-options')==='/wp-admin/admin.php?page=accommodation-selling-options','link');
check(mad4b_company_admin_link('/wp-admin/admin.php?page=unrelated')==='/wp-admin/admin.php?page=unrelated','unrelated');
check(isset($GLOBALS['hooks']['wp_redirect'][10]),'redirect hook');
check(isset($GLOBALS['hooks']['clean_url'][20]),'clean url hook');
check(isset($GLOBALS['hooks']['jet-engine/compatibility/translate-string'][1]),'label hook');
echo "PASS\\n";
''')
            result=subprocess.run(['docker','exec','php-wkgtkzta35wkkgouwt6ruljc','php','-d','display_errors=1','-r',runner.read_text().removeprefix('<?php'),'/var/www/html/wp-content/'+('plugins/mad4b-platform/modules/presentation/mu-batch/' if SOURCE==NATIVE else 'mu-plugins/')+SOURCE.name],capture_output=True,text=True)
            self.assertEqual(result.returncode,0,result.stderr)
            self.assertIn('PASS',result.stdout)
