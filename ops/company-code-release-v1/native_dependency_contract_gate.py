#!/usr/bin/env python3
"""Non-authorizing dependency contract review of exact Git source.

Reuse the existing architecture tokenizer and persistent workers. Lexical
observations are candidates, not proof of call reachability or permission.
"""
import argparse
import collections
import hashlib
import json
import re
import subprocess
import time
from pathlib import Path

from architecture_inventory import InventoryWorkers

ROOTS = ("wp-content/plugins", "wp-content/mu-plugins", "wp-content/themes")
SCHEMA = "mad4b.native-dependency-contract-review.v1"
ACTOR = {"current_user_can", "user_can", "get_current_user_id",
         "wp_get_current_user", "is_user_logged_in", "current_user_can_for_site",
         "wp_get_session_token", "wp_verify_nonce", "check_admin_referer",
         "check_ajax_referer"}
CONFIG = {"get_option", "get_site_option", "get_network_option",
          "add_option", "update_option", "delete_option", "add_site_option",
          "update_site_option", "delete_site_option", "register_setting",
          "unregister_setting", "get_theme_mod", "set_theme_mod", "remove_theme_mod"}
TAXONOMY = {"get_terms", "get_term", "get_term_by", "wp_get_post_terms",
            "wp_get_object_terms", "wp_set_object_terms", "wp_add_object_terms",
            "wp_remove_object_terms", "get_taxonomy", "taxonomy_exists",
            "register_taxonomy", "wp_insert_term", "wp_update_term", "wp_delete_term"}
SCHEMA_APIS = {"get_post_type_object", "post_type_exists", "register_post_type",
               "register_meta", "register_post_meta", "register_term_meta",
               "get_registered_meta_keys", "register_block_type"}
PROVIDER_METHODS = {"get_fields_for_context", "get_query_by_id", "get_item_for_edit",
                    "parse_options", "get_glossaries_for_js", "get_current_object",
                    "set_current_object", "get_items", "set_setting", "get_setting"}
HOOKS = {"apply_filters", "do_action", "add_action", "add_filter", "has_action",
         "has_filter", "remove_action", "remove_filter"}
WRITES = {"WRITE", "WRITES", "SQL_WRITE_CANDIDATE", "SQL_MUTATION_CANDIDATE",
          "SQL_EFFECT_UNRESOLVED", "UNREGISTERS"}
EXPLICIT_WRITE_APIS = {"wp_set_object_terms", "wp_add_object_terms", "wp_remove_object_terms",
                       "wp_insert_term", "wp_update_term", "wp_delete_term",
                       "wp_insert_post", "wp_update_post", "wp_delete_post",
                       "set_setting", "update_network_option"}
REVIEW_CLASSES = {"actor_context", "translation", "configuration",
                  "field_storage", "native_schema", "taxonomy", "provider_configuration"}

def digest(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True, separators=(",", ":"),
                                     ensure_ascii=True).encode()).hexdigest()

def git(repo, *args):
    return subprocess.check_output(["git", "-C", str(repo), *args], timeout=120)

def exact_commit(repo, commit):
    if not re.fullmatch(r"[0-9a-f]{40}", commit) or git(repo, "rev-parse", commit+"^{commit}").decode().strip() != commit:
        raise ValueError("EXACT_COMMIT_REQUIRED")

def role(path):
    parts = path.lower().split("/")
    if any(x in {"tests", "test", "fixtures", "vendor", "node_modules"} for x in parts):
        return "test_or_vendor_candidate"
    return "runtime_source_candidate"

def identifier(value):
    # Only lexical identifiers; never export argument payloads or option values.
    if value is None:
        return None
    if isinstance(value, str) and re.fullmatch(r"[A-Za-z0-9_.:/\\-]{1,200}", value):
        return value
    return "sha256:"+digest(value)

def api_category(api, literal):
    if api in ACTOR:
        return "actor_context"
    if api.startswith("wpml_") or (api in HOOKS and isinstance(literal, str) and literal.startswith(("wpml_", "icl_"))):
        return "translation"
    if api in CONFIG:
        return "configuration"
    if api.endswith("_meta") or api.endswith("_metadata") or api in {"get_metadata", "update_metadata", "add_metadata", "delete_metadata"}:
        return "field_storage"
    if api in SCHEMA_APIS:
        return "native_schema"
    if api in TAXONOMY:
        return "taxonomy"
    if api in PROVIDER_METHODS or api in {"jet_engine", "jet_smart_filters", "elementor"}:
        return "provider_configuration"
    if api in HOOKS:
        if isinstance(literal, str) and literal.startswith(("jet-engine", "jet_engine", "jet-smart-filters", "jet_smart_filters", "elementor/")):
            return "provider_configuration"
        return "hook"
    if api in {"register_rest_route", "wp_register_ability", "wp_get_ability", "wp_has_ability"}:
        return "entrypoint"
    if api.startswith(("wp_schedule_", "as_schedule_", "as_enqueue_", "wp_next_scheduled")):
        return "scheduler"
    return None

def profile(path, blob, observations):
    groups = collections.defaultdict(lambda: {"dependencies": [], "effects": [], "fingerprints": []})
    # Native resource evidence carries literal arguments and named scopes.
    # Callable evidence supplies additional APIs and side-effect candidates.
    resource_sites = {(r.get("caller"), r.get("line"), r["operation"])
                      for r in observations if not r["operation"].startswith("php_")}
    for r in observations:
        op = r["operation"]
        caller = r.get("caller") or "@file-or-unattributed"
        if op in {"php_method_definition", "php_function_definition"}:
            name = r.get("literal")
            if isinstance(name, str) and r.get("callable_token_sha256"):
                groups[name]["fingerprints"].append(r["callable_token_sha256"])
            continue
        literal = r.get("literal")
        api = op
        if op in {"php_callable_site", "php_top_level_call"}:
            api = (r.get("method") or (literal if isinstance(literal, str) else "")).lower()
            api = api.split("::")[-1].lstrip("\\")
            if not api:
                if r.get("call_kind") == "UNRESOLVED":
                    groups[caller]["dependencies"].append({"class": "dynamic_dispatch", "api": "unresolved_call",
                                                           "resource": None, "resolution": "UNRESOLVED", "line": r["line"]})
                if r.get("effect") in WRITES:
                    groups[caller]["effects"].append({"api": "unresolved_call", "line": r["line"], "effect": r["effect"]})
                continue
            if r.get("effect") in WRITES or api in EXPLICIT_WRITE_APIS:
                groups[caller]["effects"].append({"api": api, "line": r["line"], "effect": r.get("effect") or "WRITE_CANDIDATE"})
            if (r.get("caller"), r.get("line"), api) in resource_sites:
                continue
            literal = None  # a symbol name is not a resource identifier
        elif op.startswith("php_"):
            continue
        elif r.get("edge") in WRITES or api in EXPLICIT_WRITE_APIS:
            groups[caller]["effects"].append({"api": api, "line": r["line"], "effect": r.get("edge")})
        category = api_category(api, literal)
        if category:
            groups[caller]["dependencies"].append({
                "class": category, "api": api, "resource": identifier(literal),
                "resolution": "LEXICAL_IDENTIFIER" if literal is not None else "RESOURCE_UNRESOLVED",
                "line": r["line"]})
    out = []
    for caller, g in sorted(groups.items()):
        deps = sorted(g["dependencies"], key=lambda x: (x["line"], x["class"], x["api"], str(x["resource"])))
        effects = sorted(g["effects"], key=lambda x: (x["line"], x["api"]))
        if not deps and not effects:
            continue
        classes = sorted({d["class"] for d in deps})
        # Bind review to actual callable bytes where available. For unresolved
        # lexical scopes the whole file identity is the conservative fallback.
        identity = {"path": path, "caller": caller,
                    "callable_fingerprints": sorted(g["fingerprints"]) or [blob],
                    "dependencies": sorted(digest({k: v for k, v in d.items() if k != "line"}) for d in deps),
                    "effects": sorted(digest({k: v for k, v in d.items() if k != "line"}) for d in effects)}
        out.append({"path": path, "blob": blob, "caller": caller, "role": role(path),
                    "signature": digest(identity), "classes": classes,
                    "dependencies": deps, "effects": effects,
                    "review_candidate": bool(effects and REVIEW_CLASSES.intersection(classes)),
                    "runtime_authorized": False})
    return out

def scan(repo, commit, workers, cache):
    exact_commit(repo, commit)
    entries = git(repo, "ls-tree", "-rz", commit, "--", *ROOTS).split(b"\0")
    profiles, gaps, files = [], [], []
    for entry in entries:
        if not entry or not entry.lower().endswith(b".php"):
            continue
        meta, raw_path = entry.split(b"\t", 1)
        mode, kind, oid = meta.decode().split()
        path = raw_path.decode("utf-8", "strict")
        if kind != "blob" or mode not in {"100644", "100755"}:
            gaps.append({"path": path, "reason": "NON_REGULAR_SOURCE"})
            continue
        try:
            # Cache by blob AND path: path-specific signatures cannot be reused
            # for renamed files. Cache compact profiles, not full token trees.
            key = (oid, path)
            if key not in cache:
                cache[key] = profile(path, oid, workers.extract(workers.blob(oid)))
            profiles.extend(cache[key])
            files.append({"path": path, "blob": oid})
        except (ValueError, OSError, KeyError, TypeError, subprocess.SubprocessError) as exc:
            gaps.append({"path": path, "reason": type(exc).__name__})
    return {"commit": commit, "files": files, "profiles": profiles, "gaps": gaps}

def classify(base, head, reviews, tracked_tests):
    old = {p["signature"] for p in base["profiles"] if p["review_candidate"]}
    rows = []
    for p in head["profiles"]:
        if not p["review_candidate"] or p["role"] != "runtime_source_candidate":
            continue
        if p["signature"] in old:
            state = "historical_dependency_review"
        else:
            review = reviews.get(p["signature"])
            valid = (isinstance(review, dict) and review.get("scope") in {"web_only", "trusted_cli", "shared_runtime"}
                     and isinstance(review.get("reason"), str) and bool(review["reason"].strip())
                     and isinstance(review.get("tests"), list) and bool(review["tests"])
                     and all(isinstance(t, str) and t in tracked_tests for t in review["tests"]))
            state = "declared_review_evidence" if valid else "new_dependency_review_required"
        rows.append({"path": p["path"], "caller": p["caller"], "signature": p["signature"],
                     "classes": p["classes"], "state": state, "runtime_certified": False})
    return rows


def fixture_diagnostics(stdout, stderr, exit_code, elapsed, reason=None):
    """Bound diagnostic evidence; never use output to authorize a fixture."""
    def stream(value):
        raw = value if isinstance(value, bytes) else (value or "").encode("utf-8", errors="replace")
        # Keep structural evidence without persisting arbitrary fixture secrets.
        return {"bytes": len(raw), "sha256": hashlib.sha256(raw).hexdigest()}
    combined = b" ".join(v if isinstance(v, bytes) else (v or "").encode("utf-8", errors="replace")
                         for v in (stdout, stderr)).lower()
    category = reason or ("PASS" if exit_code == 0 else "SYNTAX_ERROR" if b"parse error" in combined
                          else "DEPENDENCY_MISSING" if any(x in combined for x in
                          (b"undefined function", b"class not found", b"failed opening required"))
                          else "ASSERTION_FAILED" if b"assertionerror" in combined
                          else "RUNTIME_ERROR" if b"fatal error" in combined
                          else "NONZERO_EXIT")
    return {"classification": category, "duration_ms": round(elapsed * 1000),
            "stdout": stream(stdout), "stderr": stream(stderr)}


def verify_review_tests(repo, head, rows, reviews, runner=subprocess.run):
    """Execute declared hermetic PHP fixtures on the exact checked-out source.

    The workflow has read-only token permissions and no deployment secrets.
    This is test evidence, not proof that a declaration covers every branch.
    Unsupported test formats fail closed; no shell or caller-supplied command.
    """
    if git(repo, "rev-parse", "HEAD").decode().strip() != head:
        raise ValueError("REVIEW_TEST_HEAD_MISMATCH")
    results = {}
    for row in rows:
        if row["state"] != "declared_review_evidence":
            continue
        for path in reviews[row["signature"]]["tests"]:
            if path in results:
                continue
            fixture = repo / path
            expected = git(repo, "show", head + ":" + path)
            if (fixture.suffix != ".php" or fixture.is_symlink()
                    or not fixture.is_file() or fixture.read_bytes() != expected):
                results[path] = {"passed": False, "reason": "UNSUPPORTED_OR_CHANGED_FIXTURE"}
                continue
            started = time.monotonic()
            try:
                result = runner(["php", str(fixture)], cwd=repo, capture_output=True,
                                timeout=120, check=False)
                results[path] = {"passed": result.returncode == 0,
                                 "fixture_sha256": hashlib.sha256(expected).hexdigest(),
                                 "exit_code": result.returncode,
                                 "diagnostics": fixture_diagnostics(getattr(result, "stdout", None),
                                     getattr(result, "stderr", None), result.returncode, time.monotonic()-started)}
            except (OSError, subprocess.SubprocessError) as exc:
                results[path] = {"passed": False, "reason": type(exc).__name__,
                                 "fixture_sha256": hashlib.sha256(expected).hexdigest(),
                                 "diagnostics": fixture_diagnostics(getattr(exc, "stdout", None),
                                     getattr(exc, "stderr", None), None, time.monotonic()-started,
                                     "TIMEOUT" if isinstance(exc, subprocess.TimeoutExpired) else "EXECUTION_ERROR")}
    for row in rows:
        if row["state"] == "declared_review_evidence":
            required = reviews[row["signature"]]["tests"]
            row["state"] = ("review_fixture_passed" if all(results.get(x, {}).get("passed") is True for x in required)
                            else "review_fixture_failed")
    return results

def review_queue(rows):
    """Group work by source without collapsing distinct callable evidence."""
    grouped = collections.defaultdict(list)
    for row in rows:
        if row["state"] in {"new_dependency_review_required", "review_fixture_failed"}:
            grouped[row["path"]].append({k: row[k] for k in ("caller", "signature", "classes", "state")})
    return [{"path": path, "pending": len(group), "callables": group}
            for path, group in sorted(grouped.items(), key=lambda pair: (-len(pair[1]), pair[0]))]


def main():
    p = argparse.ArgumentParser()
    p.add_argument("--repo", type=Path, required=True)
    p.add_argument("--base", required=True)
    p.add_argument("--head", required=True)
    p.add_argument("--output", type=Path, required=True)
    p.add_argument("--enforce", action="store_true")
    a = p.parse_args()
    repo = a.repo.resolve()
    exact_commit(repo, a.base)
    exact_commit(repo, a.head)
    workers = InventoryWorkers(repo, Path(__file__).resolve().with_name("architecture_source_tokens.php"))
    try:
        cache = {}
        base = scan(repo, a.base, workers, cache)
        head = scan(repo, a.head, workers, cache)
    finally:
        workers.close()
    tracked = set(git(repo, "ls-tree", "-r", "--name-only", a.head).decode().splitlines())
    manifest = "ops/company-code-release-v1/native-dependency-reviews.json"
    reviews = {}
    if manifest in tracked:
        reviews = json.loads(git(repo, "show", a.head+":"+manifest))
        if not isinstance(reviews, dict) or any(not re.fullmatch(r"[0-9a-f]{64}", k) for k in reviews):
            raise ValueError("INVALID_REVIEW_REGISTRY")
    tests = {f for f in tracked if ("/tests/" in f or f.startswith("tests/")) and f.endswith((".py", ".php", ".sh", ".mjs", ".js"))}
    review = classify(base, head, reviews, tests)
    test_results = verify_review_tests(repo, a.head, review, reviews)
    counts = dict(collections.Counter(r["state"] for r in review))
    gap_count = len(base["gaps"])+len(head["gaps"])
    blocked = bool(gap_count or counts.get("new_dependency_review_required") or counts.get("review_fixture_failed"))
    queue = review_queue(review)
    for item in queue:
        print("DEPENDENCY_REVIEW", item["pending"], json.dumps(item["path"]))
    out = {"pending_source_count": len(queue), "review_queue": queue, "contract": SCHEMA, "base_commit": a.base, "head_commit": a.head,
           "base_files": len(base["files"]), "head_files": len(head["files"]),
           "source_extraction_complete": not gap_count, "gaps": base["gaps"]+head["gaps"],
           "dependency_classes": dict(collections.Counter(c for p in head["profiles"] for c in p["classes"])),
           "review_counts": counts, "review": review, "review_test_results": test_results, "head_source_files": head["files"],
           "dependency_profiles": head["profiles"], "worker_stats": workers.stats,
           "gate_pass": not blocked, "runtime_certified": False, "live_evidence_attached": False,
           "authorizing": False, "mutation_performed": False}
    a.output.parent.mkdir(parents=True, exist_ok=True)
    a.output.write_text(json.dumps(out, indent=2, sort_keys=True)+"\n", encoding="utf-8")
    print(json.dumps({k: out[k] for k in ("base_files", "head_files", "source_extraction_complete", "dependency_classes", "review_counts", "gate_pass")}))
    return int(bool(a.enforce and blocked))

if __name__ == "__main__":
    raise SystemExit(main())
