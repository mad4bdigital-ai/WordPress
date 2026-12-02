#!/usr/bin/env python3
import subprocess
from pathlib import Path
import unittest
ROOT=Path(__file__).resolve().parents[1]
SOURCE='wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-readiness-alerts.php'
BASE='5ded198a1f3968c675b059e529bb6b196f70feaa'
TRAITS=[('browser-events', 'Browser_Events'), ('cache-receipts', 'Cache_Receipts'), ('browser-impact', 'Browser_Impact'), ('browser-dispatch', 'Browser_Dispatch')]
CONST="    const BROWSER_QUEUE='mad4b_browser_recheck_queue_v1';\n"
def reconstruct(facade, bodies):
    for name,cls in TRAITS:
        require="require_once __DIR__.'/trait-mad4b-scp-content-readiness-"+name+".php';\n"
        use='    use MAD4B_SCP_Content_Readiness_'+cls+'_Trait;\n'
        assert facade.count(require)==facade.count(use)==1
        facade=facade.replace(require,'').replace(use,'')
    assert facade.count(CONST)==1
    facade=facade.replace(CONST,'')
    first=bodies[0]
    marker='    /** Native provider identity, not guessed post type names or numeric IDs. */'
    assert first.count(marker)==1
    first=first.replace(marker,CONST+marker)
    anchor='    public static function summary($issues=null) {'
    assert facade.count(anchor)==1
    return facade.replace(anchor,first+''.join(bodies[1:])+anchor)
class Extraction(unittest.TestCase):
    def test_exact_method_extraction(self):
        facade=(ROOT/SOURCE).read_text()
        bodies=[]
        for name,cls in TRAITS:
            path=(ROOT/SOURCE).with_name('trait-mad4b-scp-content-readiness-'+name+'.php')
            text=path.read_text()
            marker='trait MAD4B_SCP_Content_Readiness_'+cls+'_Trait {\n'
            self.assertEqual(text.count(marker),1)
            self.assertTrue(text.endswith('}\n'))
            self.assertLessEqual(len(text.splitlines()),900)
            bodies.append(text.split(marker,1)[1][:-2])
        self.assertLessEqual(len(facade.splitlines()),900)
        original=subprocess.check_output(['git','show',BASE+':'+SOURCE],cwd=ROOT).decode()
        self.assertEqual(reconstruct(facade,bodies),original)
        modified=bodies[:];modified[0]+='    // changed bytes\n'
        self.assertNotEqual(reconstruct(facade,modified),original)
if __name__=='__main__':unittest.main()
