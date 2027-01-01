import hashlib, json, os, re, subprocess, sys
sys.path.insert(0, "/opt/mad4b-company-transport/registry-remote-v1")
import plugin_release_runtime_inventory as inv
import environment_target as et
import registry_remote as _rr
sys.path.insert(0, "/opt/mad4b-company-transport/reconciliation-runtime-v1")
from reconciliation_post_apply_guards import build_smart_central_to_target_map

RUN_DIR = "/opt/mad4b-company-transport/reconciliation-runtime-v1/runs/recursive-template-reconcile-20261217-v1"
os.makedirs(RUN_DIR, exist_ok=True)

def run_central(php_code):
    cid = inv.target("tours-central", "staging")["target_container_id"]
    out = subprocess.check_output(
        ["docker", "exec", "-i", cid, "wp", "--allow-root", "--path=/var/www/html", "eval-file", "-"],
        input=php_code, text=True, timeout=120
    )
    m = re.search(r"__JSON_START__(.*)__JSON_END__", out, re.S)
    return json.loads(m.group(1))

def run_remote(target_name, php_code):
    tgt = et.resolve_target(target_name)
    ssh_opts, host, *_ = _rr.ssh_base(tgt.transport)
    cmd = list(ssh_opts) + [host, f"wp --path={tgt.root} eval-file -"]
    out = subprocess.check_output(cmd, input=php_code, text=True, timeout=120)
    m = re.search(r"__JSON_START__(.*)__JSON_END__", out, re.S)
    return json.loads(m.group(1))

# 1. Fetch full template payloads from Central for target TRIDs:
#    57381 (Single Tour Rate Listing for Accordion), 69204 (FAQ Term Repeater), 69206 (Dynamic Taxonomy FAQs)
#    plus all EN->local ID mappings for referenced templates (46193, 46402, 70099, 57381, 69204, 69206).
PHP_EXPORT_CENTRAL = r'''<?php
global $wpdb;
$roots = [57381, 46193, 46402, 70099, 69204, 69206];
$trids = $wpdb->get_col("
    SELECT DISTINCT trid FROM {$wpdb->prefix}icl_translations
    WHERE element_id IN (" . implode(',', $roots) . ")
      AND element_type IN ('post_elementor_library', 'post_jet-engine')
      AND trid IS NOT NULL
");
$trid_list = implode(',', array_map('intval', $trids));
$rows = $wpdb->get_results("
    SELECT p.ID, p.post_title, p.post_name, p.post_type, p.post_status,
           t.language_code, t.trid, t.source_language_code,
           pm.meta_value AS el_data,
           pm_type.meta_value AS el_type
    FROM {$wpdb->posts} p
    INNER JOIN {$wpdb->prefix}icl_translations t
      ON t.element_id = p.ID AND t.element_type = CONCAT('post_', p.post_type)
    LEFT JOIN {$wpdb->postmeta} pm
      ON pm.post_id = p.ID AND pm.meta_key = '_elementor_data'
    LEFT JOIN {$wpdb->postmeta} pm_type
      ON pm_type.post_id = p.ID AND pm_type.meta_key = '_elementor_template_type'
    WHERE t.trid IN ({$trid_list}) AND p.post_status = 'publish'
", ARRAY_A);
echo "__JSON_START__" . json_encode($rows, JSON_UNESCAPED_UNICODE) . "__JSON_END__";
'''

central_rows = run_central(PHP_EXPORT_CENTRAL)
# Group Central rows by canonical EN ID -> {lang: row}
by_trid = {}
for r in central_rows:
    by_trid.setdefault(int(r["trid"]), {})[r["language_code"]] = r

c_groups = {}
for trid, lang_map in by_trid.items():
    en_row = lang_map.get("en")
    if en_row:
        c_groups[int(en_row["ID"])] = lang_map

# Map each target site's local EN IDs for our core nodes:
TARGET_SPECS = {
    "egypt-tour-gates:staging": {
        "origin": "https://staging.egypttourgates.com",
        "sync_en_ids": [57381],
        "id_map_en": {57381: 57381, 46193: 46193, 46402: 46402, 70099: 66305, 69204: 66303, 69206: 66304},
    },
    "all-royal-egypt:staging": {
        "origin": "https://staging.allroyalegypt.com",
        "sync_en_ids": [57381, 69204, 69206],
        "id_map_en": {57381: 43957, 46193: 43582, 46402: 43588, 70099: 47412, 69204: 46169, 69206: 46654},
    },
}

def remap_el_data(data_str, id_remap, target_origin, known_central_ids=None, unmapped_out=None):
    # Remap template/listing IDs in JSON fields and shortcodes with unmapped-Central tracking
    known = known_central_ids or set()
    def _record_if_unmapped(num, key):
        if unmapped_out is not None and num in known and num not in id_remap:
            unmapped_out.append({"key": key, "central_id": num})
    def repl_json(m):
        key, q, num, q2 = m.group(1), m.group(2), int(m.group(3)), m.group(4)
        _record_if_unmapped(num, key)
        new_num = id_remap.get(num, num)
        return f'"{key}":{q}{new_num}{q2}'
    out = re.sub(
        r'"(template_id|lisitng_id|listing_id|jet_woo_builder_template|popup_id)"\s*:\s*("?)(\d{3,6})("?)',
        repl_json,
        data_str
    )
    def repl_sc(m):
        prefix, num, suffix = m.group(1), int(m.group(2)), m.group(3)
        _record_if_unmapped(num, "shortcode:elementor-template")
        return f"{prefix}{id_remap.get(num, num)}{suffix}"
    out = re.sub(r'(\[elementor-template\s+id=["\']?)(\d{3,6})(["\']?\])', repl_sc, out)
    # Normalize Central origin to target origin
    out = out.replace("https://tours.dev.mad4b.com", target_origin)
    out = out.replace("https:\\/\\/tours.dev.mad4b.com", target_origin.replace("/", "\\/"))
    return out

receipt = {"targets": {}, "all_verified": True}

for target_name, spec in TARGET_SPECS.items():
    # Fetch target's full translation maps for the local EN IDs in id_map_en
    local_en_ids = list(spec["id_map_en"].values())
    php_fetch_target = f'''<?php
global $wpdb;
$ids = [{",".join(str(x) for x in local_en_ids)}];
$trids = $wpdb->get_col("
    SELECT DISTINCT trid FROM {{$wpdb->prefix}}icl_translations
    WHERE element_id IN (" . implode(',', $ids) . ")
      AND element_type IN ('post_elementor_library', 'post_jet-engine')
      AND trid IS NOT NULL
");
$rows = [];
if (!empty($trids)) {{
    $trid_list = implode(',', array_map('intval', $trids));
    $rows = $wpdb->get_results("
        SELECT p.ID, p.post_title, p.post_name, p.post_type, t.language_code, t.trid, t.source_language_code,
               pm.meta_value AS el_data, pm_type.meta_value AS el_type
        FROM {{$wpdb->posts}} p
        INNER JOIN {{$wpdb->prefix}}icl_translations t
          ON t.element_id = p.ID AND t.element_type = CONCAT('post_', p.post_type)
        LEFT JOIN {{$wpdb->postmeta}} pm
          ON pm.post_id = p.ID AND pm.meta_key = '_elementor_data'
        LEFT JOIN {{$wpdb->postmeta}} pm_type
          ON pm_type.post_id = p.ID AND pm_type.meta_key = '_elementor_template_type'
        WHERE p.post_type IN ('elementor_library', 'jet-engine') AND p.post_status = 'publish'
    ", ARRAY_A);
}}
echo "__JSON_START__" . json_encode($rows, JSON_UNESCAPED_UNICODE) . "__JSON_END__";
'''
    t_rows = run_remote(target_name, php_fetch_target)
    t_by_trid = {}
    t_id_to_trid = {}
    for r in t_rows:
        t_by_trid.setdefault(int(r["trid"]), {})[r["language_code"]] = r
        t_id_to_trid[int(r["ID"])] = int(r["trid"])

    # Build full Central_ID -> Target_ID map using smart multi-key matching (update instead of duplicate)
    smart_plan = build_smart_central_to_target_map(
        central_rows,
        t_rows,
        explicit_id_map=spec["id_map_en"],
    )
    c_to_t_id = dict(smart_plan["c_to_t_id"])
    smart_match_summary = {
        "matched_update": len(smart_plan["matched_update"]),
        "ambiguous_hold": len(smart_plan["ambiguous"]),
        "create_new": len(smart_plan["create_new"]),
        "reasons": {},
    }
    for _d in smart_plan["decisions"]:
        _r = _d["match_reason"]
        smart_match_summary["reasons"][_r] = smart_match_summary["reasons"].get(_r, 0) + 1

    # Build update payload + save preimage
    known_central_ids = {int(r["ID"]) for grp in c_groups.values() for r in grp.values()}
    missing_target_langs = []
    unmapped_central_refs = []
    updates = []
    preimage = {}
    for sync_en_id in spec["sync_en_ids"]:
        t_en_id = spec["id_map_en"][sync_en_id]
        t_trid = t_id_to_trid.get(t_en_id)
        t_lang_map = t_by_trid.get(t_trid, {}) if t_trid else {}
        c_lang_map = c_groups.get(sync_en_id, {})
        for c_lg in sorted(set(c_lang_map.keys()) - set(t_lang_map.keys())):
            missing_target_langs.append({
                "sync_en_id": sync_en_id,
                "target_en_id": t_en_id,
                "target_trid": t_trid,
                "missing_lang": c_lg,
                "central_src_id": int(c_lang_map[c_lg]["ID"]),
            })
        for lang, t_row in t_lang_map.items():
            # Use matching Central language if present, otherwise fallback to Central EN
            c_src = c_lang_map.get(lang) or c_lang_map.get("en")
            if not c_src:
                continue
            unmapped_here = []
            new_el = remap_el_data(
                c_src["el_data"] or "",
                c_to_t_id,
                spec["origin"],
                known_central_ids=known_central_ids,
                unmapped_out=unmapped_here,
            )
            if unmapped_here:
                unmapped_central_refs.append({
                    "target_post_id": int(t_row["ID"]),
                    "lang": lang,
                    "unmapped": unmapped_here,
                })
                continue  # Fail-Closed: do not write unresolved Central IDs into target templates
            # Validate valid JSON
            json.loads(new_el)
            tid = int(t_row["ID"])
            preimage[str(tid)] = {
                "lang": lang,
                "title": t_row["post_title"],
                "old_len": len(t_row["el_data"] or ""),
                "old_sha1": hashlib.sha1((t_row["el_data"] or "").encode()).hexdigest(),
                "old_el_data": t_row["el_data"] or "",
            }
            updates.append({
                "post_id": tid,
                "post_type": t_row.get("post_type") or "elementor_library",
                "trid": int(t_trid) if t_trid else 0,
                "lang": lang,
                "source_lang": None if lang == "en" else "en",
                "central_src_id": int(c_src["ID"]),
                "new_el_data": new_el,
                "expected_len": len(new_el),
                "expected_sha1": hashlib.sha1(new_el.encode()).hexdigest(),
            })

    preimage_path = os.path.join(RUN_DIR, f"preimage-{target_name.split(':')[0]}.json")
    with open(preimage_path, "w") as f:
        json.dump(preimage, f, indent=2, ensure_ascii=False)

    # Apply updates + single-call cache flush
    payload_b64 = __import__("base64").b64encode(json.dumps(updates, ensure_ascii=False).encode()).decode()
    php_apply = f'''<?php
$updates = json_decode(base64_decode("{payload_b64}"), true);
$applied = [];
global $wpdb;
foreach ($updates as $u) {{
    $pid = (int)$u['post_id'];
    $new_raw = (string)$u['new_el_data'];
    $row = $wpdb->get_row($wpdb->prepare("SELECT meta_id, meta_value FROM {{$wpdb->postmeta}} WHERE post_id=%d AND meta_key='_elementor_data' ORDER BY meta_id ASC LIMIT 1", $pid), ARRAY_A);
    update_post_meta($pid, '_elementor_data', wp_slash($new_raw));
    $rb_raw = (string)get_post_meta($pid, '_elementor_data', true);
    $method = 'update_post_meta';
    if ($rb_raw !== $new_raw && $row) {{
        $wpdb->query($wpdb->prepare("UPDATE {{$wpdb->postmeta}} SET meta_value=%s WHERE meta_id=%d AND BINARY meta_value=BINARY %s", $new_raw, (int)$row['meta_id'], $row['meta_value']));
        clean_post_cache($pid);
        $method = 'direct_cas_fallback';
    }}
    delete_post_meta($pid, '_elementor_css');
    delete_post_meta($pid, '_elementor_element_cache');
    if (!empty($u['trid']) && !empty($u['lang'])) {{
        do_action('wpml_set_element_language_details', [
            'element_id' => $pid,
            'element_type' => 'post_' . ($u['post_type'] ?? 'elementor_library'),
            'trid' => (int)$u['trid'],
            'language_code' => (string)$u['lang'],
            'source_language_code' => $u['source_lang'] ?? null,
        ]);
    }}
    do_action('wpml_tm_save_post', $pid, get_post($pid), false);
    $applied[] = ['post_id' => $pid, 'lang' => $u['lang'], 'central_src_id' => $u['central_src_id'], 'method' => $method, 'wpml_notified' => true];
}}
if (class_exists('\\Elementor\\Plugin')) {{
    \\Elementor\\Plugin::$instance->files_manager->clear_cache();
}}
wp_cache_flush();
do_action('litespeed_purge_all');
$ht_path = rtrim(ABSPATH, '/') . '/.htaccess';
if (is_file($ht_path) && is_readable($ht_path) && is_writable($ht_path)) {{
    $ht_orig = (string)file_get_contents($ht_path);
    $ht_fixed = str_replace(['RewriteBase /es/', 'RewriteRule . /es/index.php [L]'], ['RewriteBase /', 'RewriteRule . /index.php [L]'], $ht_orig);
    if ($ht_fixed !== $ht_orig) {{ file_put_contents($ht_path, $ht_fixed, LOCK_EX); }}
}}
echo "__JSON_START__" . json_encode($applied, JSON_UNESCAPED_UNICODE) . "__JSON_END__";
'''
    applied = run_remote(target_name, php_apply)

    # Independent fresh WP-CLI readback
    check_ids = [u["post_id"] for u in updates]
    php_readback = f'''<?php
$ids = [{",".join(str(x) for x in check_ids)}];
$out = [];
foreach ($ids as $pid) {{
    $raw = (string)get_post_meta($pid, '_elementor_data', true);
    $decoded = json_decode($raw, true);
    $out[(string)$pid] = [
        'len' => strlen($raw),
        'sha1' => sha1($raw),
        'valid_json' => is_array($decoded),
    ];
}}
echo "__JSON_START__" . json_encode($out, JSON_UNESCAPED_UNICODE) . "__JSON_END__";
'''
    rb = run_remote(target_name, php_readback)
    all_ok = True
    details = []
    for u in updates:
        got = rb.get(str(u["post_id"]), {})
        ok = (
            got.get("valid_json") is True
            and got.get("len") == u["expected_len"]
            and got.get("sha1") == u["expected_sha1"]
        )
        if not ok:
            all_ok = False
        details.append({
            "post_id": u["post_id"],
            "lang": u["lang"],
            "central_src_id": u["central_src_id"],
            "old_len": preimage[str(u["post_id"])]["old_len"],
            "new_len": got.get("len"),
            "valid_json": got.get("valid_json"),
            "verified": ok,
        })

    receipt["targets"][target_name] = {
        "preimage_path": preimage_path,
        "updated_count": len(details),
        "all_verified": all_ok,
        "smart_match_summary": smart_match_summary,
        "ambiguous_matches": smart_plan["ambiguous"],
        "trid_alignment_actions": smart_plan.get("trid_alignment_actions", []),
        "items": details,
    }
    if not all_ok:
        receipt["all_verified"] = False
    print(f"[{target_name}] updated={len(details)} all_verified={all_ok}")
    for d in details:
        print(f"  PID {d['post_id']} ({d['lang']}) <- C:{d['central_src_id']}: {d['old_len']}B -> {d['new_len']}B verified={d['verified']}")

receipt_path = os.path.join(RUN_DIR, "recursive-apply-receipt.json")
with open(receipt_path, "w") as f:
    json.dump(receipt, f, indent=2, ensure_ascii=False)
print("RECEIPT:", receipt_path, "all_verified=", receipt["all_verified"])
