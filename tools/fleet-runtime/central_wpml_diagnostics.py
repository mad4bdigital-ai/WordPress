#!/usr/bin/env python3
"""Read-only live WP-CLI diagnosis for Central's Semantic Queue items.

Diagnoses:
- 13 storage_readback_conflict
- 56 family_unresolved
- 36 RELATION_TRID_RECONCILE_CANDIDATE (related_program_terms)
- 84 MEDIA_IDENTITY_RECONCILE_CANDIDATE (attachment TRID equivalence vs genuine gap)
"""
import json, sys
from collections import Counter
from pathlib import Path

RT = Path("/opt/mad4b-company-transport/reconciliation-runtime-v1")
sys.path.insert(0, str(RT))
from plugin_release_runtime_inventory import target as inv_target
from mutation_guard import atomic_json

QUEUE_FILE = RT / "runs/wpml-113-semantic-queue-20261217-v2/tours-central-staging.semantic-queue.json"
OUT_DIR = RT / "runs/wpml-113-semantic-queue-20261217-v2"

q = json.loads(QUEUE_FILE.read_text(encoding="utf-8"))
items = q["items"]

storage_ids = [i["source_identity"]["id"] for i in items if i["decision"] == "DIAGNOSE_STORAGE_CONFLICT_BEFORE_QUALIFICATION"]
unresolved_items = [i["source_identity"] for i in items if i["decision"] == "DIAGNOSE_IDENTITY_BEFORE_QUALIFICATION"]
rel_items = [i for i in items if i["decision"] == "RELATION_TRID_RECONCILE_CANDIDATE"]
media_items = [i for i in items if i["decision"] == "MEDIA_IDENTITY_RECONCILE_CANDIDATE"]

payload = {
    "storage_ids": storage_ids,
    "unresolved": unresolved_items,
    "rel_scopes": [{"id": i["source_identity"]["id"], "trid": i["source_identity"]["trid"], "targets": i["target_identity"]["target_element_ids"], "keys": i["meta_keys"]} for i in rel_items],
    "media_scopes": [{"kind": i["entity_kind"], "type": i["entity_type"], "id": i["source_identity"]["id"], "trid": i["source_identity"]["trid"], "targets": i["target_identity"]["target_element_ids"], "keys": i["meta_keys"]} for i in media_items],
}

PHP = r'''
$input = json_decode(file_get_contents('php://stdin'), true);
global $wpdb;
$icl = $wpdb->prefix . 'icl_translations';

$out = [
    'site' => home_url('/'),
    'storage_conflicts' => [],
    'family_unresolved' => [],
    'relation_trid' => [],
    'media_identity' => [],
];

// 1. Diagnose storage_readback_conflict (posts)
foreach ($input['storage_ids'] as $pid) {
    $trid = $wpdb->get_var($wpdb->prepare("SELECT trid FROM `$icl` WHERE element_id=%d AND element_type LIKE 'post_%%' LIMIT 1", $pid));
    $members = $wpdb->get_results($wpdb->prepare("SELECT element_id, language_code, element_type FROM `$icl` WHERE trid=%d", $trid), ARRAY_A);
    $dups = [];
    foreach ($members as $m) {
        $mid = (int)$m['element_id'];
        $rows = $wpdb->get_results($wpdb->prepare("SELECT meta_key, COUNT(*) AS cnt FROM {$wpdb->postmeta} WHERE post_id=%d GROUP BY meta_key HAVING cnt > 1", $mid), ARRAY_A);
        if ($rows) {
            $dups[$mid] = $rows;
        }
    }
    $p = get_post($pid);
    $out['storage_conflicts'][] = [
        'post_id' => $pid,
        'post_type' => $p ? $p->post_type : null,
        'post_status' => $p ? $p->post_status : null,
        'trid' => (int)$trid,
        'member_count' => count($members),
        'duplicate_meta_keys' => $dups,
    ];
}

// 2. Diagnose family_unresolved
foreach ($input['unresolved'] as $u) {
    $kind = $u['kind'];
    $type = $u['type'];
    $id = (int)$u['id'];
    if ($kind === 'post') {
        $p = get_post($id);
        $icl_rows = $wpdb->get_results($wpdb->prepare("SELECT trid, element_type, language_code, source_language_code FROM `$icl` WHERE element_id=%d AND element_type=%s", $id, $type), ARRAY_A);
        $trid = $icl_rows ? (int)$icl_rows[0]['trid'] : 0;
        $fam = $trid ? $wpdb->get_results($wpdb->prepare("SELECT element_id, element_type, language_code, source_language_code FROM `$icl` WHERE trid=%d", $trid), ARRAY_A) : [];
        $missing_members = 0;
        $statuses = [];
        foreach ($fam as $fm) {
            $mp = get_post((int)$fm['element_id']);
            if (!$mp) { $missing_members++; $statuses[] = 'missing'; }
            else { $statuses[] = $mp->post_status . ':' . $mp->post_type; }
        }
        $out['family_unresolved'][] = [
            'kind' => 'post', 'type' => $type, 'id' => $id,
            'root_exists' => (bool)$p,
            'root_status' => $p ? $p->post_status : null,
            'root_post_type' => $p ? $p->post_type : null,
            'trid' => $trid,
            'family_size' => count($fam),
            'missing_members' => $missing_members,
            'member_statuses' => array_values(array_unique($statuses)),
        ];
    } else {
        $tax = substr($type, 4);
        $tt = $wpdb->get_row($wpdb->prepare("SELECT term_taxonomy_id, term_id, taxonomy FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id=%d OR (term_id=%d AND taxonomy=%s) LIMIT 1", $id, $id, $tax), ARRAY_A);
        $icl_rows = $wpdb->get_results($wpdb->prepare("SELECT trid, element_type, language_code, source_language_code FROM `$icl` WHERE element_id=%d AND element_type=%s", $id, $type), ARRAY_A);
        $trid = $icl_rows ? (int)$icl_rows[0]['trid'] : 0;
        $fam = $trid ? $wpdb->get_results($wpdb->prepare("SELECT element_id, language_code FROM `$icl` WHERE trid=%d", $trid), ARRAY_A) : [];
        $out['family_unresolved'][] = [
            'kind' => 'term', 'type' => $type, 'id' => $id,
            'tt_found' => (bool)$tt,
            'tt_taxonomy' => $tt ? $tt['taxonomy'] : null,
            'trid' => $trid,
            'family_size' => count($fam),
        ];
    }
}

// Helper: get WPML trid for a term_id (via term_taxonomy_id) or post_id
$term_trid_cache = [];
$get_term_trid = function($term_id) use ($wpdb, $icl, &$term_trid_cache) {
    $tid = (int)$term_id;
    if ($tid <= 0) return null;
    if (array_key_exists($tid, $term_trid_cache)) return $term_trid_cache[$tid];
    $ttid = $wpdb->get_var($wpdb->prepare("SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id=%d LIMIT 1", $tid));
    if (!$ttid) { $term_trid_cache[$tid] = null; return null; }
    $trid = $wpdb->get_var($wpdb->prepare("SELECT trid FROM `$icl` WHERE element_id=%d AND element_type LIKE 'tax_%%' LIMIT 1", (int)$ttid));
    $term_trid_cache[$tid] = $trid ? (int)$trid : null;
    return $term_trid_cache[$tid];
};

$att_trid_cache = [];
$get_att_trid = function($att_id) use ($wpdb, $icl, &$att_trid_cache) {
    $aid = (int)$att_id;
    if ($aid <= 0) return null;
    if (array_key_exists($aid, $att_trid_cache)) return $att_trid_cache[$aid];
    $trid = $wpdb->get_var($wpdb->prepare("SELECT trid FROM `$icl` WHERE element_id=%d AND element_type='post_attachment' LIMIT 1", $aid));
    $att_trid_cache[$aid] = $trid ? (int)$trid : null;
    return $att_trid_cache[$aid];
};

$extract_ids = function($val) {
    if (is_numeric($val)) return [(int)$val];
    if (is_string($val)) {
        $val = trim($val);
        if ($val === '') return [];
        if (preg_match('/^\d+(,\d+)*$/', $val)) return array_map('intval', explode(',', $val));
        $maybe = maybe_unserialize($val);
        if (is_array($maybe)) $val = $maybe;
        else return [];
    }
    if (is_array($val)) {
        $ids = [];
        array_walk_recursive($val, function($v, $k) use (&$ids) {
            if (is_numeric($v) && (int)$v > 0 && ($k === 'id' || is_int($k))) $ids[] = (int)$v;
        });
        return array_values(array_unique($ids));
    }
    return [];
};

// 3. Diagnose RELATION_TRID_RECONCILE_CANDIDATE (related_program_terms)
foreach ($input['rel_scopes'] as $rs) {
    $sid = (int)$rs['id'];
    $sval = get_post_meta($sid, 'related_program_terms', true);
    $sids = $extract_ids($sval);
    $strids = array_values(array_filter(array_map($get_term_trid, $sids)));
    sort($strids);
    $t_outcomes = [];
    foreach ($rs['targets'] as $tid) {
        $tval = get_post_meta((int)$tid, 'related_program_terms', true);
        $tids = $extract_ids($tval);
        $ttrids = array_values(array_filter(array_map($get_term_trid, $tids)));
        sort($ttrids);
        if (empty($tids) && !empty($sids)) $status = 'target_missing_relation';
        elseif (!empty($strids) && $strids === $ttrids) $status = 'semantically_equivalent_trid';
        elseif ($sids === $tids) $status = 'same_raw_ids';
        else $status = 'trid_divergent';
        $t_outcomes[] = ['target_id' => (int)$tid, 'status' => $status, 'src_ids' => $sids, 'tgt_ids' => $tids, 'src_trids' => $strids, 'tgt_trids' => $ttrids];
    }
    $out['relation_trid'][] = ['source_id' => $sid, 'trid' => $rs['trid'], 'targets' => $t_outcomes];
}

// 4. Diagnose MEDIA_IDENTITY_RECONCILE_CANDIDATE
foreach ($input['media_scopes'] as $ms) {
    $kind = $ms['kind'];
    $sid = (int)$ms['id'];
    $key_results = [];
    foreach ($ms['keys'] as $mk) {
        $sval = ($kind === 'post') ? get_post_meta($sid, $mk, true) : get_term_meta($sid, $mk, true);
        $sids = $extract_ids($sval);
        $strids = array_values(array_filter(array_map($get_att_trid, $sids)));
        sort($strids);
        foreach ($ms['targets'] as $tid) {
            $tval = ($kind === 'post') ? get_post_meta((int)$tid, $mk, true) : get_term_meta((int)$tid, $mk, true);
            $tids = $extract_ids($tval);
            $ttrids = array_values(array_filter(array_map($get_att_trid, $tids)));
            sort($ttrids);
            if (empty($tids) && !empty($sids)) $status = 'target_missing_media';
            elseif (empty($sids) && !empty($tids)) $status = 'target_only_media';
            elseif (!empty($strids) && $strids === $ttrids) $status = 'semantically_equivalent_att_trid';
            elseif ($sids === $tids && !empty($sids)) $status = 'same_raw_att_id';
            else $status = 'media_divergent';
            $key_results[] = ['meta_key' => $mk, 'target_id' => (int)$tid, 'status' => $status];
        }
    }
    $out['media_identity'][] = ['kind' => $kind, 'type' => $ms['type'], 'source_id' => $sid, 'results' => $key_results];
}

echo wp_json_encode($out);
'''

import subprocess
t = inv_target("tours-central", "staging")
argv = ["docker", "exec", "-i", "-u", "www-data", t["target_container_id"], "wp", "--path=/var/www/html", "eval", PHP]
cp = subprocess.run(argv, input=json.dumps(payload), text=True, capture_output=True, timeout=180)
if cp.returncode != 0:
    print("STDERR:", cp.stderr[-1500:])
    sys.exit(cp.returncode)

data = json.loads(cp.stdout)
out_path = OUT_DIR / "central-live-diagnostics-v1.json"
if not out_path.exists():
    atomic_json(out_path, data)

print("=== 1. STORAGE READBACK CONFLICTS (13) ===")
dup_yes = sum(1 for x in data["storage_conflicts"] if x["duplicate_meta_keys"])
print(f"Total: {len(data['storage_conflicts'])}, with duplicate meta rows: {dup_yes}")
for x in data["storage_conflicts"][:5]:
    print(" ", x["post_type"], x["post_id"], "status=", x["post_status"], "members=", x["member_count"], "dups_keys=", {k: [r['meta_key'] for r in v[:5]] for k, v in x["duplicate_meta_keys"].items()})

print("\n=== 2. FAMILY UNRESOLVED (56) ===")
u_reasons = Counter()
for x in data["family_unresolved"]:
    if x["kind"] == "post":
        key = (x["type"], f"root_exists={x['root_exists']}", f"root_status={x['root_status']}", f"missing_members={x['missing_members'] > 0}", f"statuses={','.join(x['member_statuses'][:3])}")
    else:
        key = (x["type"], f"tt_found={x['tt_found']}", f"trid={x['trid']>0}")
    u_reasons[key] += 1
for k, v in u_reasons.most_common(20):
    print(f"  {v}x {k}")

print("\n=== 3. RELATION TRID (36 scopes) ===")
rel_c = Counter()
for x in data["relation_trid"]:
    for t in x["targets"]:
        rel_c[t["status"]] += 1
print("  Target-level counts:", dict(rel_c))

print("\n=== 4. MEDIA IDENTITY (84 scopes) ===")
med_c = Counter()
for x in data["media_identity"]:
    for r in x["results"]:
        med_c[(x["type"], r["status"])] += 1
for k, v in med_c.most_common():
    print(f"  {k}: {v}")
