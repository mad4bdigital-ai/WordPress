#!/usr/bin/env python3
"""Produce non-authorizing semantic delta evidence for a premium provider.

The baseline archive is located from Git history by its governed SHA-256.
No live WordPress runtime is used as certification authority. The report
contains structural metadata only; it never copies proprietary source code.
"""

from __future__ import annotations

import argparse
import base64
import hashlib
import io
import json
import pathlib
import re
import subprocess
import sys
import zipfile

ROOT = pathlib.Path(__file__).resolve().parents[1]
CONTROL = ROOT / "wp-content/plugins/mad4b-site-control-plane"
CONTRACT = json.loads((CONTROL / "config/certified-providers.json").read_text(encoding="utf-8"))

PLUGIN_ENTRIES = {
    "jetengine": "jet-engine.php",
    "jetsmartfilters": "jet-smart-filters.php",
}

RISK_MARKERS = {
    "eval": r"\beval\s*\(",
    "shell_exec": r"\bshell_exec\s*\(",
    "exec": r"(?<![A-Za-z0-9_])exec\s*\(",
    "system": r"(?<![A-Za-z0-9_])system\s*\(",
    "passthru": r"\bpassthru\s*\(",
    "proc_open": r"\bproc_open\s*\(",
    "file_put_contents": r"\bfile_put_contents\s*\(",
    "wp_remote": r"\bwp_remote_(?:get|post|request)\s*\(",
    "wpdb": r"\$wpdb\b",
    "register_rest_route": r"\bregister_rest_route\s*\(",
    "permission_callback": r"permission_callback",
    "manage_options": r"manage_options",
    "mcp": r"(?i)\bmcp\b",
}


def sha256(raw: bytes) -> str:
    return hashlib.sha256(raw).hexdigest()


def run(*args: str) -> bytes:
    return subprocess.check_output(args, cwd=ROOT, stderr=subprocess.DEVNULL)


def git_history(path: str) -> list[str]:
    raw = run("git", "log", "--format=%H", "--follow", "--", path)
    return [line.strip() for line in raw.decode().splitlines() if line.strip()]


def blob_at(commit: str, path: str) -> bytes | None:
    try:
        return run("git", "show", f"{commit}:{path}")
    except subprocess.CalledProcessError:
        return None


def find_baseline(path: str, expected_sha: str) -> tuple[str, bytes]:
    seen = set()
    for commit in git_history(path):
        raw = blob_at(commit, path)
        if raw is None:
            continue
        digest = sha256(raw)
        if digest in seen:
            continue
        seen.add(digest)
        if digest == expected_sha:
            return commit, raw
    raise SystemExit(f"baseline archive SHA not found in Git history: {path} {expected_sha}")


def locate_main(names: set[str], basename: str) -> str:
    matches = sorted(
        n for n in names
        if not n.endswith("/")
        and "__MACOSX/" not in n
        and (n == basename or n.endswith("/" + basename))
    )
    if len(matches) != 1:
        raise SystemExit(f"expected one main plugin entry {basename}, got {matches}")
    return matches[0]


def locate_relative(names: set[str], prefix: str, relative: str) -> str | None:
    exact = prefix + relative
    if exact in names:
        return exact
    matches = sorted(
        n for n in names
        if not n.endswith("/")
        and "__MACOSX/" not in n
        and (n == relative or n.endswith("/" + relative))
    )
    return matches[0] if len(matches) == 1 else None


def package_manifest(zf: zipfile.ZipFile) -> dict:
    """Compare complete archive entries, not just reviewed critical files.

    Excludes compression and timestamp metadata only. This is package comparison
    evidence, not runtime equivalence or certification evidence.
    """
    entries = zf.infolist()
    if len(entries) > 20000 or sum(e.file_size for e in entries) > 536870912:
        raise SystemExit("package comparison exceeds bounded inventory")
    manifest = {}
    for entry in entries:
        name = entry.filename
        if (not name or name in manifest or "\\" in name or name.startswith("/")
                or any(part in ("", ".", "..") for part in name.rstrip("/").split("/"))):
            raise SystemExit("package comparison has ambiguous entry identity")
        digest = hashlib.sha256()
        with zf.open(entry) as stream:
            while chunk := stream.read(1048576):
                digest.update(chunk)
        manifest[name] = [digest.hexdigest(), entry.file_size, entry.create_system, entry.external_attr]
    return manifest


def plugin_content_manifest(manifest: dict, main_entry: str) -> dict:
    # Normalize only the identified enclosing plugin directory. Preserve
    # entries outside it separately, and never drop any non-directory entry.
    prefix = main_entry.rsplit("/", 1)[0] + "/" if "/" in main_entry else ""
    result = {}
    for name, evidence in manifest.items():
        if name == prefix and name.endswith("/"):
            continue
        logical = "plugin/" + name[len(prefix):] if name.startswith(prefix) else "outside/" + name
        result[logical] = evidence[:2]
    return result


def compare_package_manifests(old: dict, new: dict) -> dict:
    shared = old.keys() & new.keys()
    changed = sorted(name for name in shared if old[name] != new[name])
    added = sorted(new.keys() - old.keys())
    removed = sorted(old.keys() - new.keys())
    def digest(manifest):
        return sha256(json.dumps(manifest, sort_keys=True, separators=(",", ":")).encode())
    return {
        "baseline_manifest_sha256": digest(old),
        "candidate_manifest_sha256": digest(new),
        "baseline_entry_count": len(old), "candidate_entry_count": len(new),
        "changed_entries": changed, "added_entries": added, "removed_entries": removed,
        "unchanged_entry_count": len(shared) - len(changed),
        "compared_entries_identical": not (changed or added or removed),
        "runtime_equivalence_verified": False, "certification_reuse_authorized": False,
    }


def inspect_archive(raw: bytes, provider: str, governed_paths: list[str]) -> dict:
    with zipfile.ZipFile(io.BytesIO(raw)) as zf:
        manifest = package_manifest(zf)
        names = set(manifest)
        main = locate_main(names, PLUGIN_ENTRIES[provider])
        prefix = main.rsplit("/", 1)[0] + "/" if "/" in main else ""
        header = zf.read(main).decode("utf-8", errors="replace")[:65536]
        version_match = re.search(r"^\s*\*?\s*Version:\s*([^\r\n]+)", header, re.I | re.M)
        if not version_match:
            raise SystemExit(f"{provider}: version header missing")
        files = {}
        missing = []
        for relative in governed_paths:
            member = locate_relative(names, prefix, relative)
            if member is None:
                missing.append(relative)
                continue
            raw_file = zf.read(member)
            files[relative] = {
                "sha256": sha256(raw_file),
                "bytes": len(raw_file),
                "raw": raw_file,
            }
        return {
            "version": version_match.group(1).strip(),
            "main_entry": main,
            "files": files,
            "missing": missing,
            "package_manifest": manifest,
        }


def symbols(raw: bytes) -> dict:
    text = raw.decode("utf-8", errors="replace")
    functions = sorted(set(re.findall(r"\bfunction\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(", text)))
    classes = sorted(set(re.findall(r"\b(?:class|interface|trait)\s+([A-Za-z_][A-Za-z0-9_]*)\b", text)))
    hooks = sorted(set(
        name
        for _, name in re.findall(
            r"\b(add_action|add_filter)\s*\(\s*['\"]([^'\"]+)['\"]",
            text,
        )
    ))
    routes = sorted(set(
        f"{ns}:{route}"
        for ns, route in re.findall(
            r"\bregister_rest_route\s*\(\s*['\"]([^'\"]+)['\"]\s*,\s*['\"]([^'\"]+)['\"]",
            text,
        )
    ))
    risks = {name: len(re.findall(pattern, text)) for name, pattern in RISK_MARKERS.items()}
    return {
        "lines": text.count("\n") + (1 if text else 0),
        "functions": functions,
        "classes": classes,
        "hooks": hooks,
        "rest_routes": routes,
        "risk_marker_counts": risks,
    }


def probe_declarations(raw: bytes, main_entry: str, wanted: set[tuple[str, str]]) -> dict:
    """Lexical candidates only, not a PHP parser or transitive dependency graph."""
    found = {symbol: set() for symbol in wanted}
    prefix = main_entry.rsplit("/", 1)[0] + "/" if "/" in main_entry else ""
    with zipfile.ZipFile(io.BytesIO(raw)) as archive:
        for entry in archive.infolist():
            name = entry.filename
            if not name.startswith(prefix) or not name.lower().endswith(".php"):
                continue
            source = archive.read(entry).decode("utf-8", errors="replace")
            namespaces = re.findall(r"^\s*namespace\s+([A-Za-z_][A-Za-z0-9_\\]*)\s*[;{]", source, re.M)
            if len(namespaces) > 1:
                continue
            namespace = namespaces[0] + "\\" if namespaces else ""
            for kind in ("class", "function"):
                for symbol in re.findall(r"^\s*(?:(?:final|abstract|readonly)\s+)*"+kind+r"\s+([A-Za-z_][A-Za-z0-9_]*)\s*(?=[({\s])", source, re.M):
                    identity = (kind, (namespace + symbol).lower())
                    if identity in found:
                        found[identity].add("plugin/" + name[len(prefix):])
    return found


def capability_delta(provider: str, old_raw: bytes, new_raw: bytes,
                     old: dict, new: dict, content_delta: dict, catalog: dict) -> dict:
    capabilities = catalog.get("providers", {}).get(provider, {}).get("capabilities", {})
    by_capability = {}
    for cid, capability in sorted(capabilities.items()):
        wanted = set()
        for probe in capability.get("probes", []):
            kind = probe.get("type")
            for field, symbol_kind in (("classes", "class"), ("functions", "function")):
                wanted.update((symbol_kind, value.lstrip("\\").lower())
                              for value in probe.get(field, []) if isinstance(value, str))
            if kind in ("class_any", "function_any"):
                wanted.update((kind.split("_")[0], value.lstrip("\\").lower())
                              for value in probe.get("values", []) if isinstance(value, str))
        by_capability[cid] = wanted
    wanted = set().union(*by_capability.values())
    before = probe_declarations(old_raw, old["main_entry"], wanted)
    after = probe_declarations(new_raw, new["main_entry"], wanted)
    changed = set(content_delta["changed_entries"] + content_delta["added_entries"] + content_delta["removed_entries"])
    rows = {}
    for cid, wanted in by_capability.items():
        paths = set().union(*(before[s] | after[s] for s in wanted))
        missing = sorted(kind + ":" + name for kind, name in wanted if not before[(kind, name)] or not after[(kind, name)])
        direct = sorted(paths & changed)
        state = ("direct_probe_candidate_changed" if direct else
                 "probe_coverage_incomplete" if not wanted or missing else
                 "direct_probe_candidates_unchanged")
        rows[cid] = {
            "state": state,
            "risk": capabilities[cid].get("risk"),
            "abilities": capabilities[cid].get("abilities", []),
            "declaration_candidate_paths": sorted(paths),
            "changed_declaration_candidate_paths": direct,
            "unresolved_probe_symbols": missing,
            "dependency_coverage_verified": False,
            "certification_reuse_authorized": False,
        }
    return {"contract": "mad4b.provider-capability-semantic-impact.v1",
            "provider": provider, "capabilities": rows,
            "capability_count": len(rows), "lexical_probe_candidates_only": True,
            "dependency_coverage_verified": False, "certification_reuse_authorized": False,
            "authorizing": False}


# Tokenize source as data. No PHP from either archive is executed.
PHP_DECLARATION_TOKENS = r"""
function token_hash($tokens) {
    $out=[];
    foreach ($tokens as $t) {
        if (is_array($t)) {
            if (in_array($t[0],[T_WHITESPACE,T_COMMENT],true)) continue;
            $out[]=[token_name($t[0]),base64_encode($t[1])];
        } else $out[]=['literal',base64_encode($t)];
    }
    return hash('sha256',json_encode($out));
}
function declaration_spans($raw) {
    $t=array_values(array_filter(token_get_all($raw,TOKEN_PARSE),
        static fn($v)=>!is_array($v)||!in_array($v[0],[T_WHITESPACE,T_COMMENT],true)));
    $out=[];
    for($i=0,$n=count($t);$i<$n;$i++){
        if(!is_array($t[$i])||!in_array($t[$i][0],[T_CLASS,T_FUNCTION],true))continue;
        $kind=$t[$i][0]===T_CLASS?'class':'function';
        $j=$i+1;
        if($kind==='function'&&isset($t[$j])&&
           ($t[$j]==='&'||(is_array($t[$j])&&$t[$j][1]==='&')))$j++;
        if(!isset($t[$j])||!is_array($t[$j])||$t[$j][0]!==T_STRING)continue;
        $name=strtolower($t[$j][1]);
        $par=0;$square=0;$body=null;
        for($k=$j+1;$k<$n;$k++){
            $v=$t[$k];
            if($v==='(')$par++;
            elseif($v===')')$par--;
            elseif($v==='['||is_array($v)&&$v[0]===T_ATTRIBUTE)$square++;
            elseif($v===']')$square--;
            elseif($par===0&&$square===0&&($v==='{'||$v===';')){$body=$k;break;}
        }
        if($body===null)continue;
        $end=$body;
        if($t[$body]==='{'){
            $depth=1;
            for($end=$body+1;$end<$n;$end++){
                $v=$t[$end];
                if($v==='{'||is_array($v)&&in_array($v[0],[T_CURLY_OPEN,T_DOLLAR_OPEN_CURLY_BRACES],true))$depth++;
                elseif($v==='}'&&--$depth===0)break;
            }
            if($depth!==0)continue;
        }
        $out[$kind.':'.$name][]=token_hash(array_slice($t,$i,$end-$i+1));
    }
    ksort($out);
    return ['state'=>'tokenized','declarations'=>$out,'file_token_sha256'=>token_hash($t)];
}
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$out=[];
foreach($input as $key=>$encoded){
    try{
        $raw=base64_decode($encoded,true);
        if($raw===false)throw new RuntimeException('invalid_source');
        $out[$key]=declaration_spans($raw);
    }catch(Throwable $e){$out[$key]=['state'=>'tokenization_unresolved'];}
}
echo json_encode((object)$out,JSON_THROW_ON_ERROR);
"""


def declaration_token_delta(old_raw: bytes, new_raw: bytes, old: dict, new: dict,
                            impact: dict, tokenizer: str) -> dict:
    paths = sorted({path for row in impact["capabilities"].values()
                    for path in row["declaration_candidate_paths"]})
    inputs = {}
    for side, raw, info in (("baseline", old_raw, old), ("candidate", new_raw, new)):
        prefix = info["main_entry"].rsplit("/", 1)[0] + "/" if "/" in info["main_entry"] else ""
        with zipfile.ZipFile(io.BytesIO(raw)) as archive:
            for path in paths:
                member = prefix + path.removeprefix("plugin/")
                if path.startswith("plugin/") and member in info["package_manifest"]:
                    inputs[side+":"+path] = base64.b64encode(archive.read(member)).decode("ascii")
    if sum(map(len, inputs.values())) > 32 * 1024 * 1024:
        raise ValueError("declaration token analysis exceeds bounded source input")
    command = ["php", "-r", PHP_DECLARATION_TOKENS] if tokenizer == "local" else [
        "docker", "run", "--rm", "--network", "none", "--pull=never", "-i",
        "php:8.3-cli", "php", "-r", PHP_DECLARATION_TOKENS]
    result = json.loads(subprocess.check_output(command, input=json.dumps(inputs).encode(), timeout=90))
    files = {}
    for path in paths:
        a, b = (result.get(side+":"+path, {}) for side in ("baseline", "candidate"))
        if a.get("state") != "tokenized" or b.get("state") != "tokenized":
            files[path] = {"state": "tokenization_or_file_unresolved"}
            continue
        ad, bd = a["declarations"], b["declarations"]
        shared = ad.keys() & bd.keys()
        ambiguous = sorted(name for name in ad.keys() | bd.keys()
                           if len(ad.get(name, [])) > 1 or len(bd.get(name, [])) > 1)
        comparable = shared - set(ambiguous)
        files[path] = {
            "state": "tokenized",
            "file_tokens_identical": a["file_token_sha256"] == b["file_token_sha256"],
            "changed_declarations": sorted(name for name in comparable if ad[name] != bd[name]),
            "unchanged_declarations": sorted(name for name in comparable if ad[name] == bd[name]),
            "added_declarations": sorted(bd.keys() - ad.keys() - set(ambiguous)),
            "removed_declarations": sorted(ad.keys() - bd.keys() - set(ambiguous)),
            "ambiguous_declarations": ambiguous,
        }
    return {"contract": "mad4b.provider-declaration-token-delta.v1", "files": files,
            "scope": "named_class_function_keyword_through_body_including_methods_unqualified",
            "ignores": ["whitespace", "ordinary_comments"],
            "declaration_prefix_and_external_dependencies_not_verified": True,
            "runtime_equivalence_verified": False, "certification_reuse_authorized": False,
            "authorizing": False}


PHP_REFERENCE_TOKENS = r"""
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$wanted=array_fill_keys($input['names'],true);
$out=[];
foreach($input['files'] as $key=>$encoded){
    try{
        $raw=base64_decode($encoded,true);
        if($raw===false)throw new RuntimeException('invalid_source');
        $tokens=array_values(array_filter(token_get_all($raw,TOKEN_PARSE),
            static fn($v)=>!is_array($v)||!in_array($v[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)));
        $hits=[];$qualified=[];$hooks=[];
        foreach($tokens as $i=>$token){
            if(!is_array($token)||$token[0]!==T_STRING||
               !in_array(strtolower($token[1]),['add_action','add_filter'],true))continue;
            $hook=$tokens[$i+2]??null;
            if(($tokens[$i+1]??null)!=='('||!is_array($hook)||$hook[0]!==T_CONSTANT_ENCAPSED_STRING||
               ($tokens[$i+3]??null)!==',')continue;
            $j=$i+4;$opener=$tokens[$j]??null;
            if(is_array($opener)&&$opener[0]===T_ARRAY&&($tokens[$j+1]??null)==='('){$j++;$close=')';}
            elseif($opener==='[')$close=']';
            else continue;
            $receiver=$tokens[$j+1]??null;$method=$tokens[$j+3]??null;
            if(!is_array($receiver)||$receiver[0]!==T_VARIABLE||$receiver[1]!=='$this'||
               ($tokens[$j+2]??null)!==','||!is_array($method)||$method[0]!==T_CONSTANT_ENCAPSED_STRING||
               ($tokens[$j+4]??null)!==$close)continue;
            $name=strtolower(substr($method[1],1,-1));
            if(!isset($wanted[$name]))continue;
            $hooks[$name][]=['registration'=>strtolower($token[1]),'hook_literal'=>substr($hook[1],1,-1),
                'receiver'=>'$this','line'=>$token[2]];
        }
        foreach($tokens as $i=>$token){
            if(!is_array($token))continue;
            $kind=$token[0];$value=$token[1];
            if(in_array($kind,[T_STRING,T_NAME_QUALIFIED,T_NAME_FULLY_QUALIFIED,T_NAME_RELATIVE],true)){
                $name=strtolower(substr(strrchr('\\'.$value,'\\'),1));
                if(!isset($wanted[$name]))continue;
                $prev=$tokens[$i-1]??null;$next=$tokens[$i+1]??null;
                $prior=is_array($prev)?$prev[0]:null;
                $before=$tokens[$i-2]??null;
                if(in_array($prior,[T_CLASS,T_FUNCTION,T_INTERFACE,T_TRAIT,T_ENUM],true)||
                    ((is_array($prev)?$prev[1]:$prev)==='&'&&is_array($before)&&$before[0]===T_FUNCTION))
                    $type='declaration';
                elseif($next==='(')$type=in_array($prior,[T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON],true)?'member_call_candidate':'call_or_construction_candidate';
                else $type='identifier_reference_candidate';
            }elseif($kind===T_CONSTANT_ENCAPSED_STRING){
                $name=strtolower(substr($value,1,-1));
                if(!isset($wanted[$name]))continue;
                $type='literal_reference_candidate';
            }else continue;
            $hits[$name][$type]=($hits[$name][$type]??0)+1;
            if($kind===T_NAME_FULLY_QUALIFIED&&$type!=='declaration'){
                $fq=strtolower(ltrim($value,'\\'));
                $qualified[$name][$fq]=($qualified[$name][$fq]??0)+1;
            }
        }
        $out[$key]=['state'=>'tokenized','hits'=>$hits,'qualified_references'=>$qualified,'self_hook_candidates'=>$hooks];
    }catch(Throwable $e){$out[$key]=['state'=>'unresolved'];}
}
echo json_encode((object)$out,JSON_THROW_ON_ERROR);
"""


def consumer_reference_delta(old_raw: bytes, new_raw: bytes, old: dict, new: dict,
                             declaration_delta: dict, tokenizer: str) -> dict:
    """Reverse reference candidates, not proof of call targets or complete dependencies."""
    origins = {}
    for path, row in declaration_delta["files"].items():
        for field in ("changed_declarations", "added_declarations", "removed_declarations"):
            for symbol in row.get(field, []):
                origins.setdefault(symbol.split(":", 1)[1], set()).add((path, symbol))
    names = sorted(origins)
    if len(names) > 200:
        raise ValueError("consumer reference symbol limit")
    command = ["php", "-r", PHP_REFERENCE_TOKENS] if tokenizer == "local" else [
        "docker", "run", "--rm", "--network", "none", "--pull=never", "-i",
        "php:8.3-cli", "php", "-r", PHP_REFERENCE_TOKENS]
    observations = {}
    contexts = {}
    scanned = {}; prefiltered = {}; unresolved = []
    if names:
        pattern = re.compile(rb"(?<![a-zA-Z0-9_])(?:" + b"|".join(re.escape(n.encode()) for n in names)
                             + rb")(?![a-zA-Z0-9_])", re.I)
        for side, raw, info in (("baseline", old_raw, old), ("candidate", new_raw, new)):
            prefix = info["main_entry"].rsplit("/", 1)[0] + "/" if "/" in info["main_entry"] else ""
            files = {}; scanned[side] = 0; prefiltered[side] = 0; size = 0
            with zipfile.ZipFile(io.BytesIO(raw)) as archive:
                for member in archive.infolist():
                    if not member.filename.startswith(prefix) or not member.filename.lower().endswith(".php"):
                        continue
                    scanned[side] += 1
                    data = archive.read(member)
                    if not pattern.search(data): continue
                    prefiltered[side] += 1
                    path = "plugin/" + member.filename[len(prefix):]
                    encoded = base64.b64encode(data).decode("ascii")
                    size += len(encoded)
                    if size > 48 * 1024 * 1024:
                        raise ValueError("consumer reference input limit")
                    files[path] = encoded
            result = json.loads(subprocess.check_output(command, input=json.dumps(
                {"names": names, "files": files}).encode(), timeout=120))
            for path in files:
                row = result.get(path, {})
                if row.get("state") != "tokenized":
                    unresolved.append({"side": side, "path": path}); continue
                for name, kinds in (row.get("hits") or {}).items():
                    if name not in origins: continue
                    counts = {k:v for k,v in kinds.items() if k != "declaration"}
                    if counts:
                        observations.setdefault((name,path), {})[side] = counts
                        qualified = (row.get("qualified_references") or {}).get(name, {})
                        hooks = (row.get("self_hook_candidates") or {}).get(name, [])
                        contexts.setdefault((name,path), {})[side] = {
                            "fully_qualified_reference_counts": qualified,
                            "literal_self_hook_registrations": hooks,
                            "same_file_changed_method_candidate": bool(hooks) and
                                (path, "function:"+name) in origins[name],
                        }
    edges = []
    for (name,path), sides in sorted(observations.items()):
        edges.append({"identifier":name,"consumer_path":path,
                      "declaration_candidates":[{"path":p,"symbol":s} for p,s in sorted(origins[name])],
                      "baseline_reference_counts":sides.get("baseline",{}),
                      "candidate_reference_counts":sides.get("candidate",{}),
                      "reference_context":contexts.get((name,path),{}),
                      "receiver_or_namespace_resolved":False})
    return {"contract":"mad4b.provider-consumer-reference-delta.v1",
            "symbol_count":len(names),"php_files_scanned":scanned,"prefiltered_files":prefiltered,
            "edges":edges,"edge_count":len(edges),"unresolved":unresolved,
            "qualified_reference_edge_count":sum(any(c["fully_qualified_reference_counts"] for c in e["reference_context"].values()) for e in edges),
            "same_file_self_hook_candidate_count":sum(any(c["same_file_changed_method_candidate"] for c in e["reference_context"].values()) for e in edges),
            "hook_registration_candidates_are_not_runtime_dispatch_proof":True,
            "direct_reference_candidates_only":True,"dynamic_callbacks_and_transitive_dependencies_verified":False,
            "complete_dependency_graph":False,"certification_reuse_authorized":False,"authorizing":False}


def installed_content_identity(candidate: dict) -> dict:
    """Canonical regular-file contents; excludes archive metadata and empty directories."""
    main = candidate["main_entry"]
    prefix = main.rsplit("/", 1)[0] + "/" if "/" in main else ""
    rows = {}
    for name, evidence in candidate["package_manifest"].items():
        if name.endswith("/"): continue
        if not name.startswith(prefix): return {}
        relative = name[len(prefix):]
        mode = (evidence[3] >> 16) & 0o170000
        if (evidence[2] == 3 and mode not in (0, 0o100000)) or any(c in relative for c in "\t\r\n"):
            return {}
        rows[relative] = evidence[:2]
    encoded = "".join(f"{path}\t{value[0]}\t{value[1]}\n"
                      for path, value in sorted(rows.items(), key=lambda item: item[0].encode("utf-8"))).encode("utf-8")
    return {"candidate_content_sha256": sha256(encoded), "candidate_file_count": len(rows)}


def semantic_review_hint(report: dict, candidate: dict, catalog_sha256: str) -> dict:
    main = candidate["main_entry"]
    return {"provider_id": report["provider"],
            "baseline_archive_sha256": report["baseline"]["archive_sha256"],
            "candidate_archive_sha256": report["candidate"]["archive_sha256"],
            "candidate_version": candidate["version"],
            "candidate_main_sha256": candidate["package_manifest"][main][0],
            "capability_catalog_sha256": catalog_sha256,
            "capabilities": [{"capability_id": key, "state": row["state"]}
                             for key, row in sorted(report["capability_semantic_impact"]["capabilities"].items())],
            **installed_content_identity(candidate)}


def set_delta(old: list[str], new: list[str]) -> dict:
    a, b = set(old), set(new)
    return {"added": sorted(b - a), "removed": sorted(a - b)}


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--provider", required=True, choices=sorted(PLUGIN_ENTRIES))
    parser.add_argument("--archive-path", required=True)
    parser.add_argument("--baseline-sha256", required=True)
    parser.add_argument("--expected-current-version", required=True)
    parser.add_argument("--output", required=True, type=pathlib.Path)
    parser.add_argument("--symbol-tokenizer", choices=["local", "docker"], help="Optional static PHP declaration-token comparison")
    args = parser.parse_args()

    provider_contract = CONTRACT["providers"][args.provider]
    if provider_contract.get("archive_sha256") != args.baseline_sha256:
        raise SystemExit("requested baseline SHA does not match governed provider contract")
    governed_paths = sorted(provider_contract.get("critical_files", {}))
    if not governed_paths:
        raise SystemExit("governed critical-file set is empty")

    current_path = ROOT / args.archive_path
    current_raw = current_path.read_bytes()
    baseline_commit, baseline_raw = find_baseline(args.archive_path, args.baseline_sha256)

    old = inspect_archive(baseline_raw, args.provider, governed_paths)
    new = inspect_archive(current_raw, args.provider, governed_paths)
    if old["version"] != provider_contract.get("version"):
        raise SystemExit(f"baseline version mismatch: {old['version']}")
    if new["version"] != args.expected_current_version:
        raise SystemExit(f"candidate version mismatch: {new['version']}")
    if old["missing"] or new["missing"]:
        raise SystemExit(f"critical manifest incomplete old={old['missing']} new={new['missing']}")

    changed = []
    unchanged = []
    for relative in governed_paths:
        old_file = old["files"][relative]
        new_file = new["files"][relative]
        if old_file["sha256"] == new_file["sha256"]:
            unchanged.append(relative)
            continue
        old_symbols = symbols(old_file["raw"])
        new_symbols = symbols(new_file["raw"])
        changed.append({
            "path": relative,
            "old_sha256": old_file["sha256"],
            "new_sha256": new_file["sha256"],
            "old_bytes": old_file["bytes"],
            "new_bytes": new_file["bytes"],
            "line_delta": new_symbols["lines"] - old_symbols["lines"],
            "functions": set_delta(old_symbols["functions"], new_symbols["functions"]),
            "classes": set_delta(old_symbols["classes"], new_symbols["classes"]),
            "hooks": set_delta(old_symbols["hooks"], new_symbols["hooks"]),
            "rest_routes": set_delta(old_symbols["rest_routes"], new_symbols["rest_routes"]),
            "risk_marker_delta": {
                key: new_symbols["risk_marker_counts"][key] - old_symbols["risk_marker_counts"][key]
                for key in sorted(RISK_MARKERS)
                if new_symbols["risk_marker_counts"][key] != old_symbols["risk_marker_counts"][key]
            },
        })

    content_delta = compare_package_manifests(
        plugin_content_manifest(old["package_manifest"], old["main_entry"]),
        plugin_content_manifest(new["package_manifest"], new["main_entry"]),
    )
    catalog = json.loads((CONTROL / "config/provider-capability-contracts.json").read_text(encoding="utf-8"))
    out = {
        "contract": "mad4b.premium-provider-semantic-delta.v1",
        "non_authorizing": True,
        "provider": args.provider,
        "baseline": {
            "version": old["version"],
            "archive_sha256": sha256(baseline_raw),
            "source_commit": baseline_commit,
        },
        "candidate": {
            "version": new["version"],
            "archive_sha256": sha256(current_raw),
            "source_commit": run("git", "rev-parse", "HEAD").decode().strip(),
        },
        "package_delta": compare_package_manifests(old["package_manifest"], new["package_manifest"]),
        "plugin_content_delta": content_delta,
        "capability_semantic_impact": capability_delta(
            args.provider, baseline_raw, current_raw, old, new, content_delta, catalog
        ),
        "critical_file_count": len(governed_paths),
        "changed_critical_file_count": len(changed),
        "unchanged_critical_file_count": len(unchanged),
        "changed_critical_files": changed,
        "unchanged_critical_files": unchanged,
        "semantic_review_required": True,
        "promotion_authorized": False,
        "source_code_included": False,
    }

    if args.symbol_tokenizer:
        try:
            out["declaration_token_delta"] = declaration_token_delta(
                baseline_raw, current_raw, old, new, out["capability_semantic_impact"], args.symbol_tokenizer
            )
        except (OSError, subprocess.SubprocessError, ValueError, KeyError, TypeError):
            out["declaration_token_delta"] = {
                "state": "tokenizer_unavailable_or_invalid", "authorizing": False,
                "runtime_equivalence_verified": False, "certification_reuse_authorized": False,
            }

    if args.symbol_tokenizer and "files" in out.get("declaration_token_delta", {}):
        try:
            out["consumer_reference_delta"] = consumer_reference_delta(
                baseline_raw, current_raw, old, new, out["declaration_token_delta"], args.symbol_tokenizer
            )
        except (OSError, subprocess.SubprocessError, ValueError, KeyError, TypeError):
            out["consumer_reference_delta"] = {
                "state": "consumer_analysis_unavailable_or_invalid", "authorizing": False,
                "complete_dependency_graph": False, "certification_reuse_authorized": False,
            }

    out["semantic_review_hint"] = semantic_review_hint(
        out, new, sha256((CONTROL / "config/provider-capability-contracts.json").read_bytes())
    )
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(out, indent=2, sort_keys=True) + "\n", encoding="utf-8")
    print(
        f"{args.provider}: baseline={old['version']} candidate={new['version']} "
        f"changed={len(changed)} unchanged={len(unchanged)} baseline_commit={baseline_commit}"
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())
