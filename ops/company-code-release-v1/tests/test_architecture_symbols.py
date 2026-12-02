import importlib.util
import json
import pathlib
import subprocess
import unittest

ROOT=pathlib.Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('graph',ROOT/'architecture_graph.py')
graph=importlib.util.module_from_spec(spec)
spec.loader.exec_module(graph)

def extract(source):
    return json.loads(subprocess.check_output(['php',str(ROOT/'architecture_source_tokens.php')],input=source.encode()))['evidence']

class SymbolsTest(unittest.TestCase):
    def test_namespaces_methods_calls_and_anchored_loads(self):
        source=r"""<?php
namespace Demo;
interface Service { public function run(); }
trait Helper { public function help() {} }
class Provider implements Service { public function run() { \Demo\boot(); } }
function boot() {}
require_once __DIR__ . '/lib.php';
include $dynamic;
"""
        rows=extract(source)
        defs={r['literal'] for r in rows if r['edge']=='DEFINES_SYMBOL'}
        self.assertEqual(defs,{'demo\\service','demo\\service::run','demo\\helper','demo\\helper::help','demo\\provider','demo\\provider::run','demo\\boot'})
        self.assertEqual([r['literal'] for r in rows if r['edge']=='REFERENCES_SYMBOL'],['demo\\boot'])
        self.assertEqual([r['literal'] for r in rows if r['operation']=='php_include'],['/lib.php',None])
        base='wp-content/plugins/demo/'
        files=[{'path':base+name,'placement':base.rstrip('/'),'blob':'b'*40,'observations':obs} for name,obs in [('main.php',rows),('lib.php',[])]]
        result=graph.build_graph({'source_commit':'a'*40,'gaps':[],'files':files},{'components':[]})
        loads=[e for e in result['edges'] if e['relation']=='LOADS_CANDIDATE']
        self.assertEqual(loads[0]['target'],'source_file:'+base+'lib.php')
        self.assertEqual(len(result['symbol_resolution']['unresolved_loads']),1)
        self.assertFalse(result['transfer_authorized'])
    def test_unique_cross_file_candidate_not_certified(self):
        files=[]
        for path,source in [('provider/main.php','<?php namespace Demo; function boot() {}'),('consumer/main.php',r'<?php \Demo\boot();'),('consumer/tests/mock.php','<?php namespace Demo; function boot() {}')]:
            files.append({'path':'wp-content/plugins/'+path,'placement':'wp-content/plugins/'+path.split('/')[0],'blob':'b'*40,'observations':extract(source)})
        result=graph.build_graph({'source_commit':'a'*40,'gaps':[],'files':files},{'components':[]})
        calls=[e for e in result['edges'] if e['relation']=='CALLS_CANDIDATE']
        self.assertEqual(len(calls),1)
        self.assertEqual(calls[0]['target'],'source_file:wp-content/plugins/provider/main.php')
        self.assertFalse(result['ownership_certified'])

    def test_guard_and_forwarding_candidates_not_equivalence(self):
        rows=extract("""<?php
if (!function_exists('legacy')) {
    function legacy($x) { return replacement($x); }
    add_action('init','legacy');
}
else { function not_guarded() {} }
if (!class_exists('Fallback', false)) { class Fallback {} }
if (!function_exists('wrong') || true) { function wrong() {} }
function replacement($x) { return $x; }
function not_wrapper($x) { touch('x'); return replacement($x); }
""")
        definitions={r['literal']:r for r in rows if r['edge']=='DEFINES_SYMBOL'}
        self.assertEqual(definitions['legacy']['lexical_guards'][0]['symbol'],'legacy')
        self.assertEqual(definitions['not_guarded']['lexical_guards'],[])
        self.assertEqual(definitions['wrong']['lexical_guards'],[])
        self.assertFalse(definitions['fallback']['lexical_guards'][0]['autoload'])
        self.assertIsNone(definitions['not_wrapper']['forwarding_candidate'])
        path='wp-content/plugins/demo/main.php'
        result=graph.build_graph({'source_commit':'a'*40,'gaps':[],'files':[{'path':path,'placement':'wp-content/plugins/demo','blob':'b'*40,'observations':rows}]},{'components':[]})
        candidates=result['compatibility_bridge_candidates']
        self.assertEqual({(r['classification'],r['symbol']) for r in candidates},{('CONDITIONAL_FALLBACK_CANDIDATE','php_function:legacy'),('CONDITIONAL_FALLBACK_CANDIDATE','php_class:fallback'),('FORWARDING_WRAPPER_CANDIDATE','php_function:legacy')})
        self.assertTrue(all(not r['runtime_verified'] for r in candidates))
        registration=[e for e in result['edges'] if e['relation']=='SUBSCRIBES'][0]
        self.assertEqual(registration['evidence']['lexical_guards'][0]['symbol'],'legacy')
        self.assertFalse(result['transfer_authorized'])

    def test_parent_loader_and_identical_source_groups(self):
        rows=extract("""<?php
require_once dirname(__DIR__) . '/modules/owner.php';
require dirname(__DIR__, 2) . '/shared.php';
include dirname(__DIR__, $unknown) . '/shared.php';
""")
        paths=['wp-content/plugins/example/includes/loader.php','wp-content/plugins/example/modules/owner.php','wp-content/plugins/shared.php','wp-content/mu-plugins/owner.php']
        files=[{'path':path,'placement':'/'.join(path.split('/')[:3]),'blob':('a' if i in (1,3) else str(i))*40,'observations':rows if i==0 else []} for i,path in enumerate(paths)]
        result=graph.build_graph({'source_commit':'c'*40,'gaps':[],'files':files},{'components':[]})
        targets={e['target'] for e in result['edges'] if e['relation']=='LOADS_CANDIDATE'}
        self.assertEqual(targets,{'source_file:'+paths[1],'source_file:'+paths[2]})
        self.assertEqual(len(result['symbol_resolution']['unresolved_loads']),1)
        self.assertEqual(result['identical_source_groups'][0]['files'],sorted([paths[1],paths[3]]))
        self.assertFalse(result['identical_source_groups'][0]['removal_authorized'])
