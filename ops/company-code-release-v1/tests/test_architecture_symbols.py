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
