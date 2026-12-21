#!/usr/bin/env python3
"""Detect changed WordPress plugins and require a monotonically increased numeric version."""
import argparse
import json
import re
import subprocess
from pathlib import Path
from release_source_qualification import qualify_git_paths

VERSION = re.compile(r"(?im)^\s*\*\s*Version:\s*((?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*))\s*$")
RAW_VERSION = re.compile(r"(?im)^\s*\*\s*Version:\s*(\S+)\s*$")
HISTORICAL = re.compile(r"^((?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*))(?:-[A-Za-z0-9][A-Za-z0-9.-]*)?$")
ROOT = Path("wp-content/plugins")
def git(*args):
    return subprocess.check_output(["git", *args], text=True).strip()
def files_at(ref, prefix):
    return git("ls-tree", "-r", "--name-only", ref, "--", prefix).splitlines()
def version_from(text):
    m = VERSION.search(text)
    return m.group(1) if m else None
def historical_parts(value):
    match = HISTORICAL.fullmatch(value or "")
    return tuple(map(int, match.group(1).split("."))) if match else None
def version(ref, directory):
    candidates = [p for p in files_at(ref, directory) if p.endswith(".php") and p.count("/") == 3]
    candidates.sort(key=lambda p: (Path(p).stem != Path(directory).name, p))
    for path in candidates:
        try:
            source = git("show", f"{ref}:{path}")
        except subprocess.CalledProcessError:
            continue
        if not re.search(r"(?im)^\s*\*?\s*Plugin Name:", source):
            continue
        match = RAW_VERSION.search(source)
        return (match.group(1) if match else None), path
    return None, None
def changed_plugins(base, head):
    paths = git("diff", "--name-only", "--diff-filter=ACDMRT", base, head, "--", str(ROOT)).splitlines()
    return sorted({p.split("/")[2] for p in paths if len(p.split("/")) >= 4 and not p.endswith(".zip")})
SOURCE_REGISTRY = "wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json"

def legacy_compatibility(base, head, slug):
    """Classify existing non-release sources; never retire a source in this gate.

    Both immutable revisions must carry the same previously registered legacy
    record and an active distinct replacement. Compatibility CI remains mandatory.
    """
    try:
        records = []
        for ref in (base, head):
            raw = json.loads(git("show", f"{ref}:{SOURCE_REGISTRY}"))
            if raw.get("contract") != "mad4b.cross-plugin-sources.v1":
                return None
            rows = raw["sources"]
            by_id = {row["id"]: row for row in rows}
            if len(by_id) != len(rows):
                return None
            matches = [row for row in rows if row.get("plugin_subdirectory") == str(ROOT / slug)]
            if len(matches) != 1:
                return None
            row = matches[0]
            replacement = by_id.get(row.get("replacement_source_id"))
            if (row.get("review_state") != "legacy_retirement_pending"
                or row.get("candidate_state") != "REVIEW_ONLY_SOURCE_PINNED"
                or any(row.get(k) for k in ("source_commit_sha", "artifact_sha256", "artifact_version", "production_promotion_attestation"))
                or not replacement or replacement["id"] == row["id"]
                or replacement.get("plugin_subdirectory") == row["plugin_subdirectory"]
                or replacement.get("review_state") not in ("source_reviewed_artifact_pending", "source_reviewed_artifact_certified")):
                return None
            records.append(row)
        if records[0] != records[1]:
            return None
        return {"slug": slug, "replacement_source_id": records[0]["replacement_source_id"],
                "state": "legacy_compatibility_only", "package_eligible": False}
    except (KeyError, TypeError, ValueError, subprocess.CalledProcessError):
        return None

# Only literal, conventional release declarations in the main entrypoint
# and explicitly labeled release metadata. Do not rewrite dependency
# versions, asset hashes, build identities, historical notes or manifests.
ENTRY_RELEASE = re.compile(r"""(?m)^[ \t]*(?:(?:if[ \t]*\([ \t]*![ \t]*defined\([ \t]*['"](?P<guard>[A-Z][A-Z0-9_]*_VERSION)['"][ \t]*\)[ \t]*\)[ \t]*)?define\([ \t]*['"](?P<symbol>[A-Z][A-Z0-9_]*_VERSION)['"][ \t]*,[ \t]*['"](?P<literal>[^'"]+)['"][ \t]*\)|(?:public[ \t]+)?const[ \t]+(?P<class_symbol>VERSION)[ \t]*=[ \t]*['"](?P<class_literal>[^'"]+)['"])[ \t]*;""")
BUILD_RELEASE = re.compile(r"(?m)^release=([^\r\n]+)$")
README_RELEASE = re.compile(r"(?m)^(?:Current plugin version: \*\*([^*\r\n]+)\*\*\.|The current numeric source candidate `([^`\r\n]+)`)")

def release_declarations(source, pattern):
    """Identify literal declarations and their exact value spans."""
    result = {}
    for m in pattern.finditer(source):
        if pattern is ENTRY_RELEASE:
            name = m.group("symbol") or m.group("class_symbol")
            if m.group("guard") and m.group("guard") != name:
                raise ValueError("release guard does not match declaration: "+name)
            group = "literal" if m.group("symbol") else "class_literal"
        else:
            name = "release"
            group = next(i for i in range(1,len(m.groups())+1) if m.group(i) is not None)
        if name in result:
            raise ValueError("ambiguous release declaration: "+name)
        result[name] = (m.group(group), m.span(group))
    return result

def synchronize_release_text(before, after, old, current, target, pattern):
    """Reuse exact previously version-bound literals, not equal-looking guesses.

    A new entrypoint can bind literals equal to its current header. Existing
    entrypoints bind only declarations observed equal to the base header.
    Explicit build/readme release labels are intrinsically version-bound.
    """
    previous = release_declarations(before or "",pattern)
    observed = release_declarations(after,pattern)
    edits = []
    for name,(value,span) in observed.items():
        bound = (pattern is not ENTRY_RELEASE or
                 (name in previous and previous[name][0] == old) or
                 (name not in previous and value == current))
        if bound and value != target:
            edits.append((span,target))
    for (start,end),value in sorted(edits,reverse=True):
        after = after[:start]+value+after[end:]
    return after

def release_file_plan(base, head, slug, old, current, target, main, read_current=None):
    """Return only actual edits; all inputs are exact revision paths."""
    prefix = str(ROOT / slug)
    paths = set(files_at(head,prefix))
    old_paths = set(files_at(base,prefix))
    read_current = read_current or (lambda path: git("show",f"{head}:{path}"))
    candidates = [(main,ENTRY_RELEASE)]
    for name,pattern in (("MAD4B-RUNTIME-BUILD.txt",BUILD_RELEASE),
                         ("README.md",README_RELEASE),("readme.md",README_RELEASE)):
        path = prefix+"/"+name
        if path in paths:
            candidates.append((path,pattern))
    changes = []
    for path,pattern in candidates:
        raw = read_current(path)
        before = git("show",f"{base}:{path}") if path in old_paths else ""
        revised = synchronize_release_text(before,raw,old,current,target,pattern)
        if pattern is ENTRY_RELEASE:
            revised,count = re.subn(r"(?m)^(\s*\*\s*Version:[ \t]*)\S+",lambda m:m.group(1)+target,revised,count=1)
            if count != 1:
                raise ValueError("missing version header: "+slug)
        if revised != raw:
            changes.append((path,revised))
    return changes

def restore_version_metadata(before, after, old, new, pattern, *, entry=False):
    """Prove the exact value substitutions on existing release declarations.

    No whitespace, comments, dependencies, PHP tokens or arbitrary matching
    version strings are normalized. Header and literal syntax stay unchanged.
    """
    try:
        prior = release_declarations(before, pattern)
        current = release_declarations(after, pattern)
        if set(prior) != set(current):
            return None
        if not entry and (not prior or any(value != old for value, _ in prior.values())):
            return None
        edits = []
        for name, (value, _) in prior.items():
            actual, span = current[name]
            if value == old:
                if entry and actual == old:
                    continue
                if actual != new:
                    return None
                edits.append((span, old))
            elif actual != value:
                return None
        if entry:
            header = re.compile(r"(?m)^[ \t]*\*[ \t]*Version:[ \t]*([^ \t\r\n]+)[ \t]*\r?$")
            old_headers, new_headers = list(header.finditer(before)), list(header.finditer(after))
            if (len(old_headers) != 1 or len(new_headers) != 1
                    or old_headers[0].group(1) != old or new_headers[0].group(1) != new):
                return None
            edits.append((new_headers[0].span(1), old))
        for (start, end), value in sorted(edits, reverse=True):
            after = after[:start] + value + after[end:]
        return after
    except (TypeError, ValueError):
        return None


def version_metadata_equivalence(before, after, old, new, pattern, *, entry=False):
    return restore_version_metadata(before, after, old, new, pattern, entry=entry) == before


# Conventional root-level human documentation only. WordPress readme.txt,
# config, executable examples, templates, added files and mode changes are
# deliberately not included. Changed document text remains subject to review.
DOCUMENTATION_NAMES = {"README.md", "readme.md", "CHANGELOG.md", "CHANGES.md", "HISTORY.md"}

def documentation_delta(before, after, old, new, pattern=None):
    if "\x00" in before or "\x00" in after or not after.strip():
        return False
    if pattern is not None:
        try:
            a, b = release_declarations(before, pattern), release_declarations(after, pattern)
            if set(a) != set(b):
                return False
            if any(value != old or b[name][0] != new for name, (value, _) in a.items()):
                return False
        except ValueError:
            return False
    return True


def php_comment_fingerprint(source):
    """Observe only lexical comment changes; never execute the input PHP.

    Preserve docblocks, leading header comments, whitespace, token bytes and
    line numbers. Even a matching digest is a diagnostic, not permission to
    inherit source review: comments may be consumed by external tooling.
    """
    if len(source.encode("utf-8")) > 2 * 1024 * 1024:
        return None
    script = r'''
$tokens = token_get_all(stream_get_contents(STDIN), TOKEN_PARSE);
$seen = false;
foreach ($tokens as &$t) {
    if (!is_array($t)) { $seen = true; continue; }
    if ($t[0] === T_COMMENT && $seen) {
        $t[1] = preg_replace('/[^\r\n]/', '', $t[1]);
    } elseif (!in_array($t[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
        $seen = true;
    }
}
unset($t);
echo hash('sha256', json_encode($tokens, JSON_THROW_ON_ERROR));
'''
    try:
        result = subprocess.run(["php", "-r", script], input=source, text=True,
                                capture_output=True, check=True, timeout=15)
        value = result.stdout.strip()
        return value if re.fullmatch(r"[a-f0-9]{64}", value) else None
    except (OSError, subprocess.SubprocessError, UnicodeError):
        return None


def php_comments_only(before, after):
    if before == after:
        return False
    a = php_comment_fingerprint(before)
    return a is not None and a == php_comment_fingerprint(after)


def owned_release_symbols(slug):
    """Known package identity declarations, not dependency or asset versions.

    Canonical slug naming works for new plugins. Existing public bootstrap
    aliases are compatibility names, not per-release approval records.
    """
    aliases = {
        "mad4b-site-control-plane": {"MAD4B_SCP_VERSION"},
        "dynamic-filter-seo-bridge": {"DFSB_VERSION"},
        "accommodation-booking-core": {"ABK_CORE_VERSION"},
    }
    return {slug.upper().replace("-", "_") + "_VERSION", "VERSION"} | aliases.get(slug, set())


def changed_release_symbols(before, after):
    prior = release_declarations(before, ENTRY_RELEASE)
    current = release_declarations(after, ENTRY_RELEASE)
    if set(prior) != set(current):
        raise ValueError("release declaration inventory changed")
    return {name for name, (value, _) in prior.items() if current[name][0] != value}


def plugin_change_impact(base, head, slug, old, new, main, *, repo=None):
    """Classify an exact whole-plugin Git delta, not a release or install permit.

    Only pre-existing numeric version fields in the same regular-file tree
    can be classified as release declarations. All other changes remain
    subject to ordinary source review. No test or certification is skipped.
    """
    result = {"classification": "SOURCE_REVIEW_REQUIRED", "authorizing": False,
              "production_authorized": False, "review_inheritance_candidate": False,
              "tests_required": True, "metadata_paths": []}
    if (not main or not re.fullmatch(r"[a-z0-9][a-z0-9-]*", slug)
            or not old or not new or not version_from(" * Version: " + old)
            or not version_from(" * Version: " + new)
            or historical_parts(new) <= historical_parts(old)):
        return result
    prefix = str(ROOT / slug) + "/"
    if not main.startswith(prefix) or "/" in main[len(prefix):]:
        return result
    def read_git(*args):
        return subprocess.check_output(["git", *args], cwd=repo)
    try:
        # Raw, NUL-delimited diff preserves modes, path identities and every
        # addition/deletion; no rename or type-change equivalence is inferred.
        raw = read_git("diff", "--raw", "-z", "--no-renames",
                       base, head, "--", prefix)
        parts = raw.split(b"\0")
        if not raw or parts[-1] != b"" or len(parts) % 2 != 1:
            return result
        allowed = {main: ENTRY_RELEASE, prefix + "MAD4B-RUNTIME-BUILD.txt": BUILD_RELEASE,
                   prefix + "README.md": README_RELEASE, prefix + "readme.md": README_RELEASE}
        changed = []
        documents = []
        comments = []
        symbols = set()
        for index in range(0, len(parts) - 1, 2):
            fields = parts[index].decode("ascii").split()
            path = parts[index + 1].decode("utf-8")
            if (len(fields) != 5 or fields[0] != ":100644" or fields[1] != "100644"
                    or fields[4] != "M" or path in changed):
                return result
            before = read_git("show", base + ":" + path).decode("utf-8")
            after = read_git("show", head + ":" + path).decode("utf-8")
            pattern = allowed.get(path)
            relative = path[len(prefix):]
            restored = (restore_version_metadata(before, after, old, new, pattern, entry=path == main)
                        if pattern is not None else None)
            if restored != before:
                if relative in DOCUMENTATION_NAMES and documentation_delta(before, after, old, new, pattern):
                    documents.append(path)
                elif path.endswith(".php") and php_comments_only(before, restored if path == main and restored is not None else after):
                    comments.append(path)
                else:
                    return result
            if path == main:
                symbols = changed_release_symbols(before, after)
                prior_fields = release_declarations(before, ENTRY_RELEASE)
                if any(name in owned_release_symbols(slug) and value == old and name not in symbols
                       for name, (value, _) in prior_fields.items()):
                    return result
            changed.append(path)
        if main not in changed:
            return result
        # Check synchronization even for unchanged labeled metadata files.
        # An unchanged old version label is not an equivalent current release.
        existing = set(read_git("ls-tree", "-r", "--name-only", head, "--", prefix).decode("utf-8").splitlines())
        for path, pattern in allowed.items():
            if path == main or path not in existing:
                continue
            current = read_git("show", head + ":" + path).decode("utf-8")
            if any(value != new for value, _ in release_declarations(current, pattern).values()):
                return result
        # Keep the diagnostic version-only class for auto-version tooling,
        # but only package-owned identity declarations may inherit a review.
        # Asset revisions and coincidentally equal dependency versions are
        # not evidence of source equivalence for review purposes.
        unowned = symbols - owned_release_symbols(slug)
        classification = ("VERSION_AND_PHP_COMMENTS_ONLY" if comments else
                          "VERSION_AND_DOCUMENTATION_ONLY" if documents else
                          "VERSION_DECLARATIONS_ONLY")
        result.update(classification=classification,
                      review_inheritance_candidate=not unowned and not comments,
                      metadata_paths=sorted(set(changed)-set(documents)-set(comments)),
                      documentation_paths=sorted(documents),
                      documentation_review_required=bool(documents),
                      php_comment_paths=sorted(comments),
                      changed_version_symbols=sorted(symbols),
                      unowned_version_symbols=sorted(unowned))
    except (OSError, UnicodeError, ValueError, subprocess.CalledProcessError):
        pass
    return result


def qualify_python_sources(base, head, slugs):
    """Qualify exact changed Python blobs without executing project code."""
    if not slugs:
        return qualify_git_paths(Path.cwd(), head, [])
    changed = git("diff", "--name-only", "--diff-filter=ACMRT", base, head,
                  "--", *(str(ROOT / slug) for slug in slugs)).splitlines()
    return qualify_git_paths(Path.cwd(), head, changed)

def assess(base, head):
    rows, failures, legacy = [], [], []
    slugs = changed_plugins(base, head)
    source_qualification = qualify_python_sources(base, head, slugs)
    if source_qualification.get("state") != "PASS":
        failures.append("changed plugin Python source qualification: " + source_qualification.get("reason", "not passed"))
    for slug in slugs:
        directory = str(ROOT / slug)
        old, _ = version(base, directory)
        new, main = version(head, directory)
        ls = subprocess.run(["git", "ls-tree", "-r", "--name-only", head, "--", directory],
                            capture_output=True, text=True, check=False)
        if ls.returncode == 0 and not ls.stdout.strip():
            continue
        compatibility = legacy_compatibility(base, head, slug)
        if compatibility:
            if not old or old != new or not main:
                failures.append(f"{slug}: legacy compatibility source must preserve its historical version")
            legacy.append({**compatibility, "historical_version": old})
            continue
        if not new or not version_from(" * Version: " + new):
            failures.append(f"{slug}: missing numeric plugin header")
        elif old and (historical_parts(old) is None or historical_parts(new) <= historical_parts(old)):
            failures.append(f"{slug}: version must increase ({old} -> {new})")
        rows.append({"slug": slug, "previous": old, "version": new, "main_file": main,
                     "change_impact": plugin_change_impact(base, head, slug, old, new, main)})
    return {"schema_version": 1, "base": base, "head": head, "plugins": rows,
            "legacy_compatibility": legacy, "source_qualification": source_qualification,
            "failures": failures, "passed": not failures}
def main():
    p = argparse.ArgumentParser()
    p.add_argument("--base", required=True)
    p.add_argument("--head", required=True)
    p.add_argument("--output", required=True)
    a = p.parse_args()
    result = assess(a.base, a.head)
    for row in result["plugins"]:
        if not row["main_file"] or not version_from(" * Version: " + (row["version"] or "")):
            continue
        try:
            changes = release_file_plan(a.base,a.head,row["slug"],row["previous"],
                                        row["version"],row["version"],row["main_file"])
            result["failures"].extend(f"{row['slug']}: release metadata out of sync: {path}"
                                      for path,_ in changes)
        except ValueError as exc:
            result["failures"].append(f"{row['slug']}: {exc}")
    result["passed"] = not result["failures"]
    Path(a.output).write_text(json.dumps(result, indent=2) + "\n")
    print(json.dumps(result, indent=2))
    return 0 if result["passed"] else 1
if __name__ == "__main__":
    raise SystemExit(main())
