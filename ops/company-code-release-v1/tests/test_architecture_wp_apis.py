import importlib.util
import json
import pathlib
import subprocess
import unittest

ROOT=pathlib.Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('graph',ROOT/'architecture_graph.py')
graph=importlib.util.module_from_spec(spec)
spec.loader.exec_module(graph)

class WordPressApiTest(unittest.TestCase):
    def test_resource_positions_and_distinct_stores(self):
        source=r"""<?php
wp_schedule_event(time(), 'daily', 'daily_job');
as_schedule_recurring_action(time(), 60, 'async_job');
register_setting('group', 'setting');
get_site_option('setting');
set_transient('setting', 1);
wp_register_script('shared', 'a.js');
wp_register_style('shared', 'a.css');
add_menu_page('Title','Menu','read','slug', 'callback');
add_submenu_page('parent','Title','Menu','read','sub', 'callback');
user_can($user,'manage_options');
wp_schedule_single_event(time(), $unknown);
"""
        rows=json.loads(subprocess.check_output(['php',str(ROOT/'architecture_source_tokens.php')],input=source.encode()))['evidence']
        self.assertEqual([r['literal'] for r in rows if r['operation'] in graph.DOMAINS],['daily_job','async_job','setting','setting','setting','shared','shared','slug','sub','manage_options',None])
        path='wp-content/plugins/example/main.php'
        result=graph.build_graph({'source_commit':'a'*40,'gaps':[],'files':[{'path':path,'placement':'wp-content/plugins/example','blob':'b'*40,'observations':rows}]},{'components':[]})
        ids={n['id'] for n in result['nodes']}
        self.assertTrue({'cron_hook:daily_job','action_scheduler_hook:async_job','option:setting','site_option:setting','transient:setting','script_handle:shared','style_handle:shared','admin_menu:slug','admin_menu:sub','capability:manage_options'}<=ids)
        self.assertFalse(result['ownership_certified'])
        self.assertEqual(len(result['findings']),1)

    def test_ajax_candidates_not_authority(self):
        source=b"<?php add_action('wp_ajax_nopriv_new_provider', 'cb'); add_action('wp_ajax_new_provider', 'cb'); add_action($dynamic,'cb');"
        rows=json.loads(subprocess.check_output(['php',str(ROOT/'architecture_source_tokens.php')],input=source))['evidence']
        files=[{'path':p,'placement':'wp-content/plugins/example','blob':'b'*40,'observations':rows} for p in ['wp-content/plugins/example/main.php','wp-content/plugins/example/tests/test.php']]
        result=graph.build_graph({'source_commit':'a'*40,'gaps':[],'files':files},{'components':[]})
        candidates=result['ajax_operation_candidates']
        self.assertEqual(len(candidates),2)
        self.assertEqual({r['action'] for r in candidates},{'new_provider'})
        self.assertEqual({r['anonymous'] for r in candidates},{True,False})
        self.assertTrue(all(not r['authorizing'] and not r['read_only_certified'] and r['registration_condition']=='UNRESOLVED' for r in candidates))

    def test_scoped_resource_identity_and_callable_attribution(self):
        source=b'''<?php
function read_local(){get_option('shared');} function write_local(){update_option('shared',1);}
class Owner { function boot(){register_post_meta('tour','rate',[]);register_post_meta('property','rate',[]);wp_register_ability('fixture/inspect',[]);register_rest_route('fixture/v1','/read',['methods'=>'GET','callback'=>'read_local']);} function save(){update_post_meta(1,'rate',42);update_term_meta(1,'rate',42);update_metadata('custom',1,'rate',42);set_theme_mod('rate',42);} }
function unknown(){register_post_meta($dynamic,'rate',[]); $callback=function(){update_option('closure',1);};}
'''
        rows=json.loads(subprocess.check_output(['php',str(ROOT/'architecture_source_tokens.php')],input=source))['evidence']
        evidence=[r for r in rows if r['operation'] in graph.DOMAINS]
        self.assertEqual([r['caller'] for r in evidence[:2]],['read_local','write_local'])
        self.assertEqual(evidence[2]['caller'],'owner::boot')
        self.assertEqual(evidence[-2]['literal'],None)
        self.assertIsNone(evidence[-1]['caller'])
        path='wp-content/plugins/example/main.php'
        g=graph.build_graph({'source_commit':'a'*40,'gaps':[],'files':[{'path':path,'placement':'wp-content/plugins/example','blob':'b'*40,'observations':rows}]},{'components':[]})
        ids={n['id'] for n in g['nodes']}
        self.assertTrue({'post_meta_schema:["tour","rate"]','post_meta_schema:["property","rate"]','post_meta_key:rate','term_meta_key:rate','metadata_store_key:["custom","rate"]','theme_mod:rate','ability:fixture/inspect','rest_endpoint:GET fixture/v1/read'}<=ids)
        endpoint=next(e for e in g['edges'] if e['target']=='rest_endpoint:GET fixture/v1/read' and e['relation']=='REGISTERS')
        self.assertEqual(endpoint['evidence']['caller'],'owner::boot')

    def test_namespaced_alias_not_attributed_to_wordpress_api(self):
        source=br'''<?php namespace Test; use function Other\update_option; function run(){update_option('alias',1);\update_option('native',1);get_option('fallback');}'''
        rows=json.loads(subprocess.check_output(['php',str(ROOT/'architecture_source_tokens.php')],input=source))['evidence']
        resource={r['literal']:r for r in rows if r['operation'] in graph.DOMAINS}
        self.assertEqual(resource['alias']['api_binding'],'UNRESOLVED')
        self.assertIsNone(resource['alias']['caller'])
        self.assertEqual(resource['native']['caller'],r'test\run')
        self.assertEqual(resource['native']['api_binding'],'LEXICAL_GLOBAL_CANDIDATE')
        self.assertEqual(resource['fallback']['api_binding'],'UNRESOLVED')
