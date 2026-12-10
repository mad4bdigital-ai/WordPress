#!/usr/bin/env python3
"""Guard browser impact candidates and generation-bound recheck acknowledgement."""
from pathlib import Path
import subprocess
source = Path(__file__).resolve().parents[1] / 'includes/class-mad4b-scp-content-readiness-alerts.php'
s = source.read_text(encoding='utf-8')
# Assertions follow the same facade-owned methods after extraction.
traits = (
    'trait-mad4b-scp-content-readiness-browser-events.php',
    'trait-mad4b-scp-content-readiness-cache-receipts.php',
    'trait-mad4b-scp-content-readiness-browser-impact.php',
    'trait-mad4b-scp-content-readiness-browser-dispatch.php',
)
for name in traits:
    assert "require_once __DIR__.'/" + name + "';" in s
    path=source.with_name(name)
    subprocess.run(['php','-l',str(path)],check=True,capture_output=True,text=True)
    s += '\n' + path.read_text(encoding='utf-8')
for token in (
    "private static function ack_browser_recheck(array $input,?array $validated_raw=null):bool",
    "($item['generation']??'')!==$r['generation']",
    "$captured===false||$requested===false||$captured<$requested||$captured>time()+300",
    "($check['kind']??null)==='page_probe_complete'",
    "($check['status']??null)!=='passed'",
    "public static function browser_impact_candidates($id, $cursor=0, $limit=100):array",
    "'elementor_display_conditions_not_verified'",
    "$scope_digest=hash('sha256'",
    "current_user_can('manage_options')",
    "if($impact['complete'])",
    "for($offset=0;$offset<$impact['total'];$offset+=250)",
    "MAD4B_SCP_Browser_Context_Coverage::record(",
    "if($batch['scope_digest']!==$impact['scope_digest']",
    "'conditions'=>$conditions,'nodes'=>$nodes,",
    "'blockers'=>$blockers,",
    "!isset($u['query'])",
    "$cursor=$impact['next_cursor']??null",
    "$next<=$cursor",
    "browser_page_checks_pass($input,$url)",
    "'recheck_acknowledged'=>(",
):
    if token == "'recheck_acknowledged'=>(":
        assert "['recheck_acknowledged']=self::ack_browser_recheck($ack_input,$raw_source)" in s
        assert "$ack_input['component_instances']['complete']=false" in s
    else:
        assert token in s, token
subprocess.run(['php', '-l', str(source)], check=True, capture_output=True, text=True)
print('browser-recheck-impact-contract: PASS')

impact_trait = (source.parent / "trait-mad4b-scp-content-readiness-browser-impact.php").read_text(encoding="utf-8")
assert "$id,$urls,$viewport_plan['viewports'],$direct_invocation_candidates,$scope_digest" in impact_trait, "rendered consumer join must inspect the full route inventory, not the current cursor page slice"
assert "discover_rendered_template_consumers" in impact_trait and "coverage_complete'=>false" in (source.parent / "class-mad4b-scp-presentation-browser-evidence.php").read_text(encoding="utf-8")

assert "if($page>2000)" not in s, "fixed inventory cap must not truncate silently"

assert s.count("apply_filters('wpml_active_languages'")==1, "WPML language inventory must be resolved once"
assert "wpml_language_inventory_unavailable" in s

for token in ("static $request_snapshots=[]", "if(isset($request_snapshots[$id]))", "array_slice($snapshot['all_pages'],$cursor,$limit)", "$request_snapshots[$id]=$snapshot"):
    assert token in s, token

for hook in ("created_term", "edited_term", "delete_term", "set_object_terms"):
    assert "add_action('"+hook+"'" in s, hook
assert "is_taxonomy_viewable($taxonomy)" in s

assert "add_action('transition_post_status'" in s
assert "browser_post_status_changed($new_status,$old_status,$post)" in s
assert "public_status_changed" in s

assert "($check['page']??null)!==$url" in s
assert "array_is_list($checks)" in s

assert (Path(__file__).resolve().parent / "browser-page-receipt-runtime.php").exists()

assert "get_post_status((int)$item['object_id'])!=='publish'" in s
assert "'reason'=>'sitewide_recheck'" in s

assert "ID > %d ORDER BY ID ASC LIMIT 250" in s
assert "'paged'=>$page++" not in s

for hook in ('added_post_meta','updated_post_meta','deleted_post_meta'):
    assert "add_action('"+hook+"',array(__CLASS__,'browser_elementor_meta_changed'),100,4)" in s
assert "self::browser_post_changed((int)$object_id,$post,true)" in s
assert "'_elementor_data','_elementor_page_settings','_elementor_conditions'" in s
# Generated CSS is not an input to the readiness queue.
handler=s.split('public static function browser_elementor_meta_changed(',1)[1].split('public static function browser_post_status_changed(',1)[0]
assert "'_elementor_css'" not in handler

assert "t.term_id > %d ORDER BY t.term_id ASC LIMIT 250" in s
assert "'offset'=>$page*250" not in s

for blocker in ("taxonomy_link_resolution_failed:","taxonomy_translation_resolution_failed:","taxonomy_translation_link_failed:"):
    assert blocker in s, blocker

assert "public_permalink_resolution_failed:" in s
assert "public_translation_permalink_failed:" in s

assert "dependency_permalink_resolution_failed:" in s

assert "foreach(get_taxonomies(['public'=>true],'objects') as $taxonomy){\n            // A public taxonomy" in s
assert "if(!is_taxonomy_viewable($taxonomy))continue;" in s

assert "public_archive_link_resolution_failed:" in s
assert "get_post_type_archive_link($type->name)" in s

assert "public_url_scope_rejected:" in s
assert "if(!$allowed)$rejected_urls++;" in s

assert "$captured===false||$requested===false||$captured<$requested||$captured>time()+300" in s

assert "is_wp_error($link)||!is_string($link)||$link===''" in s
assert "is_wp_error($translated_link)||!is_string($translated_link)||$translated_link===''" in s

coverage = source.with_name('class-mad4b-scp-browser-context-coverage.php').read_text()
assert "$at===false||$at<$requested||$at>time()+300" in coverage
assert "($item['scope_digest']??null)!==$scope" in coverage
assert "MAD4B_SCP_Browser_Context_Coverage::page_covered(" in s
assert s.count("'viewport_plan'=>$viewport_plan")==2
assert "strtotime($receipt['captured_at'])<strtotime($item['requested_at'])" not in s

assert "wpml_language_home_unavailable:" in s
assert "apply_filters('wpml_permalink',home_url('/'),$language_code,true)" in s

assert "if(!$impact_post)$blockers[]='impact_object_unavailable'" in s
assert "elseif($impact_post->post_type==='elementor_library')" in s

assert "$dependency_snapshot=$graph['snapshot_sha256']??null" in s
assert s.count("'dependency_snapshot'=>$dependency_snapshot")==2
assert "dependency_snapshot_unavailable" in s
assert "'_elementor_data','_elementor_page_settings'" in s

assert "!self::browser_index_response_fresh($input,$item,$validated_raw)" in s
assert "$receipt['request_started_ms']>$item['origin_acknowledged_ms']" in s
assert "($item['origin_pending']??null)!==false" in s

# Execute queue lifecycle regression alongside the existing impact contract.
subprocess.run(['php',str(source.parent.parent / 'tests/browser-template-retirement-queue-runtime.php')],check=True)

# Native definition filtering and language-scoped public permalink consumers.
locale=(source.parent / "class-mad4b-scp-locale-experience-alerts.php").read_text(encoding="utf-8")
dispatch=(source.parent / "trait-mad4b-scp-content-readiness-browser-dispatch.php").read_text(encoding="utf-8")
events=(source.parent / "trait-mad4b-scp-content-readiness-browser-events.php").read_text(encoding="utf-8")
assert "browser_public_post_permalink((int)$item['object_id'])" in dispatch
assert "browser_is_definition_post_type($type->name)" in impact_trait
assert "browser_public_post_permalink((int)$post_id)" in impact_trait
assert "browser_public_post_permalink((int)$translated,$lang)" in impact_trait
assert "$reason=$family.'_definition_changed';" in events
assert "'tours-and-activities'" not in locale
subprocess.run(['php',str(source.parent.parent / 'tests/browser-wpml-origin-runtime.php')],check=True)
