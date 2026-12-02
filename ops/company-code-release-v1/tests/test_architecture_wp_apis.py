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
