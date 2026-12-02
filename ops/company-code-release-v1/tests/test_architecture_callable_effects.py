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


    def test_namespace_import_parent_and_indirect(self):
        graph=self.make_graph({'main.php':r"""<?php
namespace App;
use Vendor\Base as Root;
use Vendor\Writer as W;
use function Vendor\persist as store;
class Provider extends Root {
 function boot(){\add_action('wp_ajax_nopriv_fixture',[self::class,'render']);}
 function render(){parent::render(); $this->inherited(); W::write(); store(); \call_user_func([$this,'extra']);}
 function extra(){\wp_mail('a','b','c');}
 function unrelated(){\update_option('unrelated',1);}
}
""",'base.php':r"""<?php
namespace Vendor;
class Base {
 function render(){\wp_insert_post([]);}
 function inherited(){\wp_cache_set('a',1);}
}
class Writer { static function write(){\wp_update_post([]);} }
function persist(){\update_option('a',1);}
"""})
        report=review_ajax_effects(graph,['wp_ajax_nopriv_fixture'])['callable_review'][0]
        self.assertEqual({v['symbol'] for v in report['visited']},{
            r'app\provider::render',r'vendor\base::render',r'vendor\base::inherited',r'vendor\writer::write',r'vendor\persist',r'app\provider::extra'})
        self.assertEqual({e['effect'] for e in report['effects']},{'WRITE','WRITES','CACHE_WRITE','EXTERNAL'})
        self.assertFalse(report['read_only_certified'])

    def test_namespaced_unknown_fallback_and_late_static_dispatch(self):
        graph=self.make_graph({'main.php':r"""<?php
namespace App;
class Provider{
 function boot(){\add_action('wp_ajax_nopriv_fixture',[$this,'render']);}
 function render(){ static::save(); helper(); \call_user_func([$this,$_GET['method']]); }
}
"""})
        report=review_ajax_effects(graph,['wp_ajax_nopriv_fixture'])['callable_review'][0]
        self.assertEqual(len(report['visited']),1)
        self.assertTrue({'RECEIVER_UNRESOLVED','DYNAMIC_CALLBACK'}<={g['reason'] for g in report['gaps']})


    def test_sql_literals_are_candidates_not_read_proof(self):
        graph=self.make_graph({'main.php':"""<?php
function render(){ global $wpdb;
 $wpdb->get_results('DELETE FROM fixture');
 $wpdb->query('SELECT value FROM fixture');
 $wpdb->query($unknown);
 $wpdb->query('WITH q AS (SELECT 1) SELECT * FROM q');
 $wpdb->insert('fixture',[]);
}
add_action('wp_ajax_nopriv_fixture','render');
"""})
        report=review_ajax_effects(graph,['wp_ajax_nopriv_fixture'])['callable_review'][0]
        self.assertEqual(sorted(e['effect'] for e in report['effects']),sorted([
            'SQL_MUTATION_CANDIDATE','SQL_READ_VERB_CANDIDATE','SQL_EFFECT_UNRESOLVED','SQL_EFFECT_UNRESOLVED','SQL_WRITE_CANDIDATE']))
        self.assertNotIn('DELETE FROM',json.dumps(report))
        self.assertFalse(report['read_only_certified'])


    def test_runtime_target_requires_exact_source(self):
        graph=self.make_graph({'main.php':"<?php class Provider { function render(){ $this->$method(); } function selected(){wp_insert_post([]);} }"})
        hook='wp_ajax_nopriv_fixture'
        receipt={'contract':'mad4b.native-selected-callable-observation.v1','hook':hook,
            'symbol':'provider::selected','path':'wp-content/plugins/fixture/main.php','blob':'b'*40,
            'authorizing':False,'read_only_certified':False}
        report=review_ajax_effects(graph,[hook],observed_targets=[receipt])['callable_review'][0]
        self.assertEqual(report['observed_target_roots'][0]['symbol'],'provider::selected')
        self.assertEqual(report['effects'][0]['effect'],'WRITE')
        self.assertFalse(report['read_only_certified'])
        with self.assertRaises(ValueError):
            review_ajax_effects(graph,[hook],observed_targets=[{**receipt,'blob':'c'*40}])


    def test_receiver_candidates_and_simple_trait(self):
        graph=self.make_graph({'main.php':"""<?php
interface WriterContract { function write(); }
trait Shared { function persist(){wp_insert_post([]);} }
class Writer implements WriterContract {
 use Shared;
 function write(){ $this->persist(); }
}
class Other implements WriterContract { function write(){wp_mail('a','b','c');} }
function render(WriterContract $writer){
 $writer->write();
 $local=new Writer();
 $local->write();
}
add_action('wp_ajax_nopriv_fixture','render');
"""})
        report=review_ajax_effects(graph,['wp_ajax_nopriv_fixture'])['callable_review'][0]
        self.assertTrue({'writer::write','other::write','shared::persist'}<={v['symbol'] for v in report['visited']})
        self.assertEqual({x['effect'] for x in report['effects']},{'WRITE','EXTERNAL'})
        self.assertTrue(any(g['reason']=='RECEIVER_TYPE_CANDIDATE_UNVERIFIED' for g in report['gaps']))
        self.assertFalse(report['read_only_certified'])

    def test_trait_conflict_not_silently_resolved(self):
        graph=self.make_graph({'main.php':"""<?php
trait A { function work(){wp_insert_post([]);} }
trait B { function work(){wp_mail('a','b','c');} }
class Provider { use A,B { A::work insteadof B; } function render(){ $this->work(); } }
add_action('wp_ajax_nopriv_fixture',[Provider::class,'render']);
"""})
        report=review_ajax_effects(graph,['wp_ajax_nopriv_fixture'])['callable_review'][0]
        self.assertTrue(any(g['reason']=='TRAIT_COMPOSITION_UNRESOLVED' for g in report['gaps']))
        self.assertFalse(report['coverage_complete'])
