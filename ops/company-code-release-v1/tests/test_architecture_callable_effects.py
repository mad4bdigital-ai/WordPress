import pathlib,subprocess,json,sys,unittest
ROOT=pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT))
from architecture_graph import build_graph
from architecture_impact import review_ajax_effects

class CallableReviewTest(unittest.TestCase):
    def make_graph(self,files):
        rows=[]
        for name,source in files.items():
            evidence=json.loads(subprocess.check_output(['php',str(ROOT/'architecture_source_tokens.php')],input=source.encode()))['evidence']
            rows.append({'path':'wp-content/plugins/fixture/'+name,'placement':'wp-content/plugins/fixture','blob':'b'*40,'observations':evidence})
        return build_graph({'source_commit':'a'*40,'gaps':[],'files':rows},{'components':[]})

    def test_named_callback_scope_and_transitive_effect(self):
        graph=self.make_graph({'main.php':"""<?php
class Provider {
 function boot(){add_action('wp_ajax_nopriv_fixture', [$this,'render']);}
 function render(){ $this->helper(); do_action('fixture_render'); }
 function helper(){ self::step(); }
 static function step(){ shared_write(); }
 function unrelated(){ update_option('unrelated',1); }
}
""",'helper.php':"""<?php
function shared_write(){ wp_insert_post([]); }
function on_render(){ global $wpdb; $wpdb->query($sql); }
add_action('fixture_render','on_render');
"""})
        report=review_ajax_effects(graph,['wp_ajax_nopriv_fixture'])['callable_review'][0]
        self.assertEqual(report['roots'][0]['callback'],'provider::render')
        self.assertEqual({v['symbol'] for v in report['visited']},{'provider::render','provider::helper','provider::step','shared_write','on_render'})
        self.assertEqual({e['effect'] for e in report['effects']},{'WRITE','SQL_EFFECT_UNRESOLVED'})
        self.assertNotIn('unrelated',str(report['effects']))
        self.assertFalse(report['read_only_certified'])
        self.assertFalse(report['coverage_complete'])
        self.assertTrue(any(g['reason']=='HOOK_RUNTIME_SUBSCRIBERS_UNVERIFIED' for g in report['gaps']))

    def test_dynamic_scope_and_ambiguous_targets(self):
        graph=self.make_graph({'main.php':"""<?php
function render(){ $cb(); $object->write(); $f=function(){update_option('closure',1);}; helper(); }
function helper(){}
add_action('wp_ajax_nopriv_fixture','render');
""",'other.php':'<?php function helper(){update_option("other",1);}'})
        report=review_ajax_effects(graph,['wp_ajax_nopriv_fixture'])['callable_review'][0]
        self.assertEqual({v['symbol'] for v in report['visited']},{'render'})
        self.assertTrue({'DYNAMIC_CALL','RECEIVER_UNRESOLVED','CLOSURE_SCOPE','AMBIGUOUS_DEFINITION'}<={g['reason'] for g in report['gaps']})
        self.assertFalse(report['read_only_certified'])
