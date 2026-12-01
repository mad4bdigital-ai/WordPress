#!/usr/bin/env python3
"""Guard browser impact candidates and generation-bound recheck acknowledgement."""
from pathlib import Path
import subprocess
source = Path(__file__).resolve().parents[1] / 'includes/class-mad4b-scp-content-readiness-alerts.php'
s = source.read_text(encoding='utf-8')
for token in (
    "private static function ack_browser_recheck(array $input):bool",
    "($item['generation']??'')!==$r['generation']",
    "strtotime($input['captured_at'])<strtotime($item['requested_at'])",
    "($check['kind']??null)==='page_probe_complete'",
    "($check['status']??null)!=='passed'",
    "public static function browser_impact_candidates($id, $cursor=0, $limit=100):array",
    "'elementor_display_conditions_not_verified'",
    "'scope_digest'=>hash('sha256'",
    "current_user_can('manage_options')",
    "if($impact['complete'])",
    "for($offset=0;$offset<$impact['total'];$offset+=250)",
    "if(isset($item['scope_digest'])",
    "if($batch['scope_digest']!==$impact['scope_digest']",
    "'conditions'=>$conditions,'nodes'=>$nodes,'blockers'=>$blockers",
    "!isset($u['query'])",
    "$cursor=$impact['next_cursor']??null",
    "$next<=$cursor",
    "browser_page_checks_pass($input,$url)",
    "'recheck_acknowledged'=>(",
):
    if token == "'recheck_acknowledged'=>(":
        assert "['recheck_acknowledged']=self::ack_browser_recheck($input)" in s
    else:
        assert token in s, token
subprocess.run(['php', '-l', str(source)], check=True, capture_output=True, text=True)
print('browser-recheck-impact-contract: PASS')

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
