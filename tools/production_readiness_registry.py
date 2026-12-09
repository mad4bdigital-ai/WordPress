#!/usr/bin/env python3
"""Detect new MAD4B capability surface and enforce reviewed, non-authorizing CI coverage.

No WordPress/Production connection, write, approval, shell or privileged action.
Compares immutable Git base against exact HEAD, not an untrusted cached snapshot.
"""
from __future__ import annotations

import argparse
import csv
from readiness_csv import safe_writer
from reviewed_version_equivalence import (PATH as VERSION_ONLY_PATH,
    reviewed_version_equivalence, version_only_forward, self_test as version_equivalence_self_test)
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
GOV = "governance/production-readiness"
PLUGIN = "wp-content/plugins/mad4b-site-control-plane/"
CONFIG = PLUGIN + "config/"
COVERAGE = GOV + "/capability-coverage.json"
CONTROLS = GOV + "/controls.json"
SHA = re.compile(r"^[a-f0-9]{40}$")
CAP = re.compile(r"['\"](mad4b/[a-z0-9][a-z0-9._/-]{1,120})['\"]")
# Literal PHP prefixes concatenated to a runtime Ability name are not
# complete registered WordPress Abilities. Keep all other static names.
PHP_ABILITY_PREFIX = re.compile(
    r"""(?P<q>['"])(?P<id>mad4b/[a-z0-9][a-z0-9._/-]{1,120})(?P=q)\s*\."""
)
PHP_DECLARATION = re.compile(
    r"wp_register_ability\s*\(|(?:self|static)::register\s*\(|"
    r"\$this->add\s*\(|register_abilities\s*\(|ability_definitions\s*\(", re.I
)
CAP_CATALOGS = {
    "operation": CONFIG + "operation-registry.json",
    "adapter": CONFIG + "adapter-support-catalog.json",
    "overlay": CONFIG + "wordpress-domain-catalog.json",
    "gap": CONFIG + "functional-gap-policy.json",
    "workstream": CONFIG + "feature-007-workstream-certification.json",
}
PRIORITIES = {"P0", "P1"}
# Immutable minimum review perimeter independent of mutable source policy.
REQUIRED_SOURCE_ROOT = "wp-content/plugins/mad4b-site-control-plane/"
REQUIRED_EXTENSIONS = frozenset((".php", ".js", ".css", ".json"))
REQUIRED_SUBTREES = frozenset(("includes/", "assets/", "config/"))
ALLOWED_EXCLUSIONS = frozenset(("tests/", "docs/", "languages/"))
REST_ROUTE = re.compile(r"""register_rest_route\s*\(\s*['"]([a-z0-9._/-]+)['"]\s*,\s*['"]([^'"]+)['"]""", re.I)
# A REST namespace may be declared in a local PHP variable before use.
# It is not a WordPress Ability simply because the same class also registers
# an unrelated Ability. Resolve only exact single literal assignments; do not
# evaluate PHP expressions, constants or dynamic provider-generated routes.
REST_LITERAL_ASSIGNMENT = re.compile(
    r"""(?<![\w$])\$(?P<var>[a-zA-Z_]\w*)[ \t]*=[ \t]*(?P<q>['"])(?P<value>[^'"]+)(?P=q)[ \t]*;"""
)
REST_VARIABLE_ROUTE = re.compile(
    r"""register_rest_route\s*\(\s*\$(?P<namespace>[a-zA-Z_]\w*)\s*,\s*"""
    r"""\$(?P<base>[a-zA-Z_]\w*)\s*(?:\.\s*(?P<q>['"])(?P<suffix>/[a-z0-9_/-]+)(?P=q))?\s*,""",
    re.I,
)
HOOK_FIRST_ARG = re.compile(
    r"""add_(?:action|filter)\s*\(\s*(?P<q>['"])(?P<hook>mad4b/[a-z0-9._/-]+)(?P=q)""",
    re.I,
)
AJAX_ROUTE = re.compile(r"""add_action\s*\(\s*['"](wp_ajax_(?:nopriv_)?[a-z0-9_-]+)['"]""", re.I)
CRON_CALL = re.compile(r"wp_schedule_(?P<single>single_)?event\s*\(", re.I)
CRON_CONST = re.compile(
    r"""\bconst\s+(?P<name>[A-Z][A-Z0-9_]*)\s*=\s*(?P<q>['"])(?P<value>[a-z0-9_-]+)(?P=q)\s*;""",
    re.I,
)


def git(*args, checked=True):
    p = subprocess.run(["git", *args], cwd=ROOT, stdout=subprocess.PIPE,
                       stderr=subprocess.PIPE, check=False)
    if checked and p.returncode:
        raise ValueError("Git evidence unavailable: " + " ".join(args[:3]) +
                         ": " + p.stderr.decode(errors="replace")[:400])
    return p


def git_text(commit, path):
    assert SHA.fullmatch(commit)
    if not path.startswith((PLUGIN, GOV + "/")):
        raise ValueError("Out-of-scope Git source")
    p = git("show", commit + ":" + path, checked=False)
    if p.returncode:
        # For an added file, absence at baseline is normal.
        if b"exists on disk" in p.stderr or b"does not exist" in p.stderr or b"fatal: path" in p.stderr:
            return None
        raise ValueError("Unresolved git evidence for " + path)
    return p.stdout.decode("utf-8")


def json_file(commit, path):
    raw = git_text(commit, path)
    return json.loads(raw) if raw is not None else None


def ensure(ok, msg):
    if not ok:
        raise ValueError(msg)


def identifier(kind, value):
    return kind + ":" + str(value)


def catalog_snapshot(ref):
    result = {}
    for kind, path in CAP_CATALOGS.items():
        j = json_file(ref, path)
        if j is None:
            continue
        if kind == "operation":
            values = [x["id"] for x in j.get("operations", [])]
        elif kind == "adapter":
            values = [x["id"] for x in j.get("families", [])]
            priority = [x["id"] for x in j.get("priority_external", [])]
            ensure(len(priority) == len(set(priority)), "Duplicate priority external adapter")
            # A priority provider may intentionally be the same adapter family.
            # Count it once; this is not a source integrity violation.
            values.extend(x for x in priority if x not in values)
        elif kind == "overlay":
            values = [x["provider_id"] for x in j.get("overlays", [])]
        elif kind == "gap":
            values = list(j.get("families", {}))
        else:
            values = [x["id"] for x in j.get("workstreams", [])]
        ensure(len(values) == len(set(values)), "Duplicate capability in " + path)
        for val in values:
            k = identifier(kind, val)
            ensure(k not in result, "Duplicated capability " + k)
            result[k] = path
    return result


def changed_paths(base, head):
    out = git("diff", "--name-status", "--no-renames", base, head, "--").stdout.decode()
    rows = []
    for line in out.splitlines():
        cells = line.split("\t")
        ensure(len(cells) == 2 and cells[0] in {"A", "M", "D", "T"},
               "Ambiguous rename or modification evidence " + line)
        rows.append((cells[0], cells[1]))
    return rows


def rest_variable_surfaces(src):
    """Prove local REST declarations from unambiguous literal PHP bindings.

    Only a literal variable namespace and literal path/suffix can be safely
    mapped. Unknown expressions must never silently be treated as known URLs.
    This read-only inventory grants no REST permission.
    """
    assignments = {}
    for row in REST_LITERAL_ASSIGNMENT.finditer(src):
        assignments.setdefault(row.group("var"), []).append((row.group("value"),
                                                               row.start("value"), row.end("value")))
    # If the variable was reassigned, its runtime value is uncertain.
    singular = {name: values[0] for name, values in assignments.items()
                if len(values) == 1}
    detected, aliases = set(), set()
    for row in REST_VARIABLE_ROUTE.finditer(src):
        namespace, base = row.group("namespace"), row.group("base")
        if namespace not in singular or base not in singular:
            continue
        ns, start, end = singular[namespace]
        path = singular[base][0] + (row.group("suffix") or "")
        if (re.fullmatch(r"[a-z0-9._/-]+", ns, re.I) and
                re.fullmatch(r"/[a-z0-9._/-]+", path, re.I)):
            detected.add(identifier("rest", ns + "/" + path.lstrip("/")))
            aliases.add((namespace, start, end))
    return detected, aliases



def split_php_call_argument_spans(src, start):
    """Parse top-level PHP arguments and their exact source ranges.

    This shared parser treats nested function/array arguments as opaque.
    Incomplete syntax has no provable arguments.
    """
    spans, segment, depth, quote, escaped = [], start, 0, None, False
    for pos in range(start, len(src)):
        char = src[pos]
        if quote is not None:
            if escaped:
                escaped = False
            elif char == "\\":
                escaped = True
            elif char == quote:
                quote = None
            continue
        if char in ("'", '"'):
            quote = char
        elif char in "([":
            depth += 1
        elif char in ")]":
            if depth == 0:
                if char != ")":
                    return []
                spans.append((src[segment:pos].strip(), segment, pos))
                return spans
            depth -= 1
        elif char == "," and depth == 0:
            spans.append((src[segment:pos].strip(), segment, pos))
            segment = pos + 1
    return []


def split_php_call_arguments(src, start):
    """Retain original Cron scanner API using shared source boundaries."""
    return [value for value, _, _ in split_php_call_argument_spans(src, start)]


AUDIT_EVENT_CALL = re.compile(
    r"(?:\b(?:self|static)::audited_registry_result|"
    r"\bMAD4B_SCP_Audit::record)\s*\(", re.I
)


def mask_audit_event_literals(src):
    """Only mask the proven event arg of a known audit writer.

    WordPress Ability registration anywhere else in the same PHP source
    stays visible. Ambiguous nested calls or dynamic strings remain unmasked.
    """
    masks = []
    for call in AUDIT_EVENT_CALL.finditer(src):
        spans = split_php_call_argument_spans(src, call.end())
        index = 1 if "audited_registry_result" in call.group(0) else 0
        if len(spans) <= index:
            continue
        literal, start, end = spans[index]
        if re.fullmatch(r"""['"]mad4b/[a-z0-9][a-z0-9._/-]{1,120}['"]""", literal):
            masks.append((start,end))
    for start, end in reversed(masks):
        src = src[:start] + "'__audit_event_only__'" + src[end:]
    return src


def cron_event_candidates(src):
    """Inventory actual hook argument, not recurrence, for WordPress Cron."""
    constants = {}
    for entry in CRON_CONST.finditer(src):
        constants.setdefault(entry.group("name"), set()).add(entry.group("value"))
    rows = set()
    for call in CRON_CALL.finditer(src):
        args = split_php_call_arguments(src, call.end())
        hook_index = 1 if call.group("single") else 2
        if len(args) <= hook_index:
            continue
        expression = args[hook_index]
        literal = re.fullmatch(r"""['"]([a-z0-9_-]+)['"]""", expression, re.I)
        if literal:
            rows.add(identifier("cron", literal.group(1)))
            continue
        const = re.fullmatch(r"(?:self|static)::([A-Z][A-Z0-9_]*)", expression)
        if const and len(constants.get(const.group(1), set())) == 1:
            rows.add(identifier("cron", next(iter(constants[const.group(1)]))))
    return rows


def php_capabilities(ref, path):
    src = git_text(ref, path)
    if not src or not PHP_DECLARATION.search(src):
        return set()
    # Conservative static surface, not an authoritative WordPress Ability
    # census. A REST namespace literal is not an Ability. This covers direct
    # REST route strings and single-variable local REST declarations, while
    # preserving genuine Ability literals in the same source file.
    def mask_rest_namespace(match):
        start = match.start(1) - match.start()
        end = match.end(1) - match.start()
        whole = match.group(0)
        return whole[:start] + "__rest_namespace__" + whole[end:]

    ability_source = REST_ROUTE.sub(mask_rest_namespace,
                                    mask_audit_event_literals(src))
    # WordPress event/filter hooks are not wp_register_ability registrations.
    # Mask only the first argument in add_action/add_filter, not same-named
    # Ability literals which may still appear elsewhere in this source.
    ability_source = HOOK_FIRST_ARG.sub(
        lambda match: match.group(0).replace(match.group("hook"), "__event_hook__", 1),
        ability_source,
    )
    # The literal fragment in "prefix" . suffix cannot be approved as an
    # independently registered Ability. Preserve real static names nearby.
    ability_source = PHP_ABILITY_PREFIX.sub(
        lambda m: m.group(0).replace(m.group("id"), "__dynamic_ability_prefix__", 1),
        ability_source,
    )
    _, aliases = rest_variable_surfaces(src)
    for name, start, end in sorted(aliases, key=lambda x: x[1], reverse=True):
        # Do not suppress if the same PHP variable is directly used as an
        # Ability registration argument. In that case its role is ambiguous
        # and must remain a source-review candidate.
        if re.search(r"wp_register_ability\s*\(\s*\$" + re.escape(name) + r"\b",
                     src, re.I):
            continue
        # Direct REST matching above never alters this assignment's offset
        # for simple source with no static REST calls ahead of the binding.
        # Mask the specific assignment using matched text rather than offsets
        # into a modified string when source contains both declarations.
        token = src[start:end]
        assignment = re.compile(
            r"(?P<pre>\$" + re.escape(name) +
            r"[ \t]*=[ \t]*['\"])" + re.escape(token) +
            r"(?P<post>['\"][ \t]*;)"
        )
        ability_source = assignment.sub(
            lambda m: m.group("pre") + "__rest_namespace__" + m.group("post"),
            ability_source, count=1,
        )
    return {identifier("ability", m) for m in CAP.findall(ability_source)}


def registered_surfaces(ref, path):
    """Conservative REST, AJAX and Cron candidate surfaces; no runtime proof."""
    src = git_text(ref, path)
    if not src:
        return set()
    rows = {identifier("rest", ns + "/" + route.lstrip("/"))
            for ns, route in REST_ROUTE.findall(src)}
    variables, _ = rest_variable_surfaces(src)
    rows.update(variables)
    rows.update(identifier("ajax", x) for x in AJAX_ROUTE.findall(src))
    rows.update(cron_event_candidates(src))
    return rows


def registered_constant_map_owner(src, const_name):
    """Recognize an existing literal-keyed Ability map, not a catalog ref.

    This matches the first-party definitions -> foreach -> WordPress
    registration contract with no operation-name hardcoding.
    """
    if not re.search(r"\bfunction\s+register_abilities\s*\(", src):
        return False
    if len(re.findall(r"\$definitions\s*=\s*(?:array\s*\(|\[)", src)) != 1:
        return False
    return all((
        re.search(r"(?:self|static)::" + re.escape(const_name) + r"\s*=>", src),
        re.search(r"foreach\s*\(\s*\$definitions\s+as\s+"
                  r"\$ability\s*=>\s*\$definition\s*\)", src),
        re.search(r"wp_register_ability\s*\(\s*\$ability\s*,", src),
    ))


def registered_first_party_add_owner(ref, path, src, ability_name):
    """Prove that an exact first-party $this->add() is a real WP Ability.

    Neither a catalog string nor an orphan trait is sufficient: the canonical
    facade must contain the WordPress registration sink and bind the method.
    This is structural source evidence, never execution/grant authority.
    """
    facade_path = PLUGIN + "includes/class-mad4b-scp-abilities.php"
    trait_path = PLUGIN + "includes/trait-mad4b-scp-abilities-registration.php"
    if path not in (facade_path, trait_path):
        return False
    facade = src if path == facade_path else git_text(ref, facade_path)
    if (not facade or "final class MAD4B_SCP_Abilities {" not in facade
            or "private function add( $name, $label, $category" not in facade
            or not re.search(r"wp_register_ability\s*\(\s*\$name\s*,\s*\$args\s*\)", facade)):
        return False
    if path == facade_path:
        # Before extraction: registration and the add() sink share this class.
        start, end = "\tpublic function register_abilities() {", "\n\tprivate function add("
        if start not in facade or end not in facade:
            return False
        body = facade.split(start, 1)[1].split(end, 1)[0]
    else:
        # After extraction: require exact facade loader, trait use and wrapper.
        if ("require_once __DIR__ . '/trait-mad4b-scp-abilities-registration.php';" not in facade
                or "use MAD4B_SCP_Abilities_Registration_Trait;" not in facade
                or not re.search(r"public function register_abilities\s*\(\s*\)\s*\{\s*\$this->register_source_abilities\s*\(\s*\)\s*;", facade)
                or "trait MAD4B_SCP_Abilities_Registration_Trait {" not in src
                or "private function register_source_abilities() {" not in src
                or "do_action( 'mad4b_scp_abilities_registered', $this );" not in src):
            return False
        body = src.split("private function register_source_abilities() {", 1)[1]
    return bool(re.search(r"\$this->add\s*\(\s*['\"]" +
                          re.escape(ability_name) + r"['\"]\s*,", body))


# A deliberately bounded lexical proof for the first-party static
# registrar -> private helper -> WordPress registration pattern. Unknown
# PHP syntax stays a conservative source candidate, never a grant.
PHP_OWNER_TOKEN = re.compile(
    r"""//[^\n]*|/\*[\s\S]*?\*/|\#[^\n]*|'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|\$[A-Za-z_]\w*|[A-Za-z_]\w*|::|=>|[^\s]"""
)


def registered_static_delegate_owner(src, ability_name):
    if "<<<" in src:
        return False  # heredoc/nowdoc needs a full PHP parser
    tokens = [m.group() for m in PHP_OWNER_TOKEN.finditer(src)
              if not m.group().startswith(("//", "/*", "#"))]
    # One class in this bounded proof prevents accidental cross-class linking.
    if tokens.count("class") != 1 or "trait" in tokens or "interface" in tokens:
        return False
    def matching(start, opening, closing):
        depth = 0
        for i in range(start, len(tokens)):
            depth += (tokens[i] == opening) - (tokens[i] == closing)
            if depth == 0:
                return i
        return None
    methods = {}
    for i in range(2, len(tokens)-3):
        if tokens[i] != "function" or tokens[i-1] != "static" or tokens[i-2] not in ("public", "private"):
            continue
        name = tokens[i+1]
        if tokens[i+2] != "(" or name in methods:
            return False
        end = matching(i+2, "(", ")")
        if end is None or end+1 >= len(tokens):
            return False
        if tokens[end+1] != "{":
            continue
        last = matching(end+1, "{", "}")
        if last is None:
            return False
        methods[name] = (tokens[i-2], tokens[i+3:end], tokens[end+2:last])
    registrar = methods.get("register_abilities")
    if not registrar or registrar[0] != "public":
        return False
    def contains(haystack, needle):
        return any(haystack[i:i+len(needle)] == needle
                   for i in range(len(haystack)-len(needle)+1))
    for name, (visibility, params, body) in methods.items():
        if visibility != "private" or not params or not re.fullmatch(r"\$[A-Za-z_]\w*", params[0]):
            continue
        param = params[0]
        # Narrow dataflow: the same first parameter must flow unchanged into
        # the first WP registration argument; reject writes or aliasing.
        if not contains(body, ["wp_register_ability", "(", param, ","]):
            continue
        uses = [i for i, v in enumerate(body) if v == param]
        if any(body[max(0,i-1):i] != ["("] or
               body[i-2:i-1] not in (["wp_register_ability"], ["wp_has_ability"])
               for i in uses):
            continue
        for literal in ("'" + ability_name + "'", '"' + ability_name + '"'):
            if contains(registrar[2], ["self", "::", name, "(", literal, ","]):
                return True
    return False


def registered_ability_owner(ref, ability):
    """Prove a distinct registered Ability still exists elsewhere in Git.

    A string mention or catalog pointer alone is insufficient: require a
    registration call that uses either the exact literal or a local immutable
    class constant. This suppresses only *false retirements*, not genuinely
    removed registrations, changed-source behavior review or permissions.
    """
    if not ability.startswith("ability:mad4b/"):
        return None
    identifier_value = ability[len("ability:"):]
    owners = set()
    hits = git("grep", "-l", "-F", "-e", identifier_value,
               ref, "--", PLUGIN + "includes/", checked=False)
    if hits.returncode not in (0, 1):
        raise ValueError("Ambiguous Git ability registration inventory")
    for entry in hits.stdout.decode().splitlines():
        _, separator, path = entry.partition(":")
        if not separator or not path.endswith(".php"):
            continue
        src = git_text(ref, path)
        if not src:
            continue
        if (registered_first_party_add_owner(ref, path, src, identifier_value)
                or registered_static_delegate_owner(src, identifier_value)):
            owners.add(path)
        if re.search(r"wp_register_ability\s*\(\s*['\"]" +
                     re.escape(identifier_value) + r"['\"]", src):
            owners.add(path)
        for const_name in re.findall(
                r"\bconst\s+([A-Z][A-Z0-9_]*)\s*=\s*['\"]" +
                re.escape(identifier_value) + r"['\"]\s*;", src):
            if re.search(r"wp_register_ability\s*\(\s*(?:self|static)::" +
                         re.escape(const_name) + r"\b", src):
                owners.add(path)
            # The first-party Adapter Base delegates literal/constant
            # registrations through $this->add_ability(...), ultimately
            # calling wp_register_ability($name). Only recognize a constant
            # passed as the FIRST argument in an actual register_abilities()
            # owner, never a catalog, metadata pointer or generic mention.
            if (re.search(r"\bfunction\s+register_abilities\s*\(", src)
                    and re.search(r"\$this->add_ability\s*\(\s*(?:self|static)::" +
                                  re.escape(const_name) + r"\b", src)):
                owners.add(path)
            if registered_constant_map_owner(src, const_name):
                owners.add(path)
    return next(iter(owners)) if len(owners) == 1 else None


def is_reviewed_runtime_path(path, coverage):
    cfg = coverage["code_change_rules"]
    root = REQUIRED_SOURCE_ROOT
    if not path.startswith(root):
        return False
    rel = path[len(root):]
    if any(rel.startswith(x) for x in cfg["excluded_subtrees"]):
        return False
    if not any(rel.endswith(x) for x in cfg["covered_extensions"]):
        return False
    return (any(rel.startswith(x) for x in cfg["included_subtrees"])
            or (cfg.get("root_php") and "/" not in rel and rel.endswith(".php")))


def current_blob_sha(commit, path):
    ensure(SHA.fullmatch(commit), "Invalid exact source commit")
    sha = git("rev-parse", commit + ":" + path).stdout.decode().strip()
    ensure(SHA.fullmatch(sha), "Invalid source blob for " + path)
    ensure(git("cat-file", "-t", sha).stdout.decode().strip() == "blob",
           "Reviewed object is not a Git blob: " + path)
    return sha


def new_source_ids(base, head, changed, preserve_reviewed=frozenset()):
    old = catalog_snapshot(base)
    new = catalog_snapshot(head)
    added = {k: new[k] for k in new.keys() - old.keys()}
    removed = {k: old[k] for k in old.keys() - new.keys()}
    for status, path in changed:
        if not path.startswith(PLUGIN) or not path.endswith(".php") or "/tests/" in path:
            continue
        before = php_capabilities(base, path)
        after = php_capabilities(head, path)
        for cap in after - before:
            added.setdefault(cap, path)
        for cap in before - after:
            removed.setdefault(cap, path)
        old_routes, new_routes = registered_surfaces(base, path), registered_surfaces(head, path)
        for route in new_routes - old_routes:
            added.setdefault(route, path)
        for route in old_routes - new_routes:
            removed.setdefault(route, path)
        # Independently detectable new service, even without a literal
        # Ability identifier. No implicit capability on renames: renames are
        # represented as D+A and therefore require a reviewed migration.
        if status == "A" and ("/includes/" in path or path.count("/") == PLUGIN.count("/")):
            added["service:" + path] = path
        if status == "D" and ("/includes/" in path or path.count("/") == PLUGIN.count("/")):
            removed["service:" + path] = path
        # Asset changes need their own UX regression, not authorization.
    for status, path in changed:
        if path.startswith(PLUGIN + "assets/") and path.endswith((".js", ".css")):
            if status == "A":
                added["admin_asset:" + path] = path
            if status == "D":
                removed["admin_asset:" + path] = path
    # A string reference disappearing from one changed file is not
    # decommissioning if a separate WordPress Ability owner still registers
    # it in both exact source trees. Retain the recorded source diff for
    # independent behavior review; do not rewrite historical lifecycle data.
    for cap in list(removed):
        if (cap.startswith("ability:") and
                registered_ability_owner(base, cap) and
                registered_ability_owner(head, cap)):
            removed.pop(cap)
    for cap in list(added):
        # Preserve same-PR CI-only source reviews that already carry explicit
        # tests and controls. An older registered owner can explain why a
        # reference is NOT new, but cannot silently erase a reviewed
        # capability entry or its independent test obligation.
        if cap.startswith("ability:") and cap not in preserve_reviewed:
            owner = registered_ability_owner(base, cap)
            if owner and owner != added[cap] and owner == registered_ability_owner(head, cap):
                added.pop(cap)
    return old, new, added, removed


def classify(path, cap, coverage):
    # Match the relative feature name, never the global wp-content/plugins prefix.
    relative = path[len(REQUIRED_SOURCE_ROOT):] if path.startswith(REQUIRED_SOURCE_ROOT) else path
    # Both a changed source path and a new service ID can be expressed as
    # repository-absolute paths. Strip the global wp-content/ prefix in BOTH
    # cases; otherwise every changed PHP file spuriously matches the "content"
    # domain and a correct risk review is rejected as unrelated.
    cap_name = cap[len("service:" + REQUIRED_SOURCE_ROOT):] if cap.startswith("service:" + REQUIRED_SOURCE_ROOT) else (
        cap[len(REQUIRED_SOURCE_ROOT):] if cap.startswith(REQUIRED_SOURCE_ROOT) else cap
    )
    text = (relative + " " + cap_name).lower()
    rules = coverage["domain_rules"]
    # A pre-existing read-only Selected HEAD planning pointer appears in the
    # provider test router. It does not register a new provider execution
    # ability. Retain BOTH its historical recovery/rollout controls and the
    # newly mapped provider/execute controls; never downgrade P0 or grant.
    if (cap == "ability:mad4b/control-plane-selected-head-plan"
            and relative.endswith("class-mad4b-scp-control-plane-test-router.php")):
        mapped = next((r for r in rules if r["id"] != "platform"
                       and re.search(r["pattern"], text)), None)
        if mapped is None:
            mapped = next(r for r in rules if r["id"] == "platform")
        historical = {"UPDATES-01", "CROSSPLUGIN-01", "RECOVERY-01", "ROLLOUT-01",
                      "GOVERNANCE-01", "SECURITY-01"}
        # Classification is conservative: add mapped provider controls without
        # discarding the original reviewed source's control family.
        controls = historical | set(mapped["controls"])
        return {"id": "selected_head_readonly_provider_boundary", "risk": "P0",
                "controls": sorted(controls)}
    # Identity administration remains P0 even when the generic admin route
    # would otherwise be assigned P1. Retain both control families.
    if re.search(r"(?:^|[\\s/_-])(?:users?|staff|teams?|roles?|privileges?|permissions?|credentials?)(?:$|[\\s/_-])", text):
        authority = next(r for r in rules if r["id"] == "authority")
        admin = next(r for r in rules if r["id"] == "admin")
        return {"id": "tenant_identity", "risk": "P0",
                "controls": sorted(set(authority["controls"]) | set(admin["controls"]))}
    for rule in rules:
        if rule["id"] != "platform" and re.search(rule["pattern"], text):
            return rule
    return next(r for r in rules if r["id"] == "platform")


def historical_control_growth(base, head, capability, path, record, prior, prior_controls, current_controls):
    """Recognize already-established growth, not new control expansion.

    Preserve the original review and all current regression obligations.
    Only a reference to the same independently registered historical owner
    can reuse this evidence; changed control definitions or a new owner
    must go through the normal growth review.
    """
    if not prior or prior.get("needs_new_control") is not True:
        return False
    additions = record.get("new_control_ids", [])
    if not additions or additions != prior.get("new_control_ids"):
        return False
    if not all(i in prior_controls and prior_controls[i] == current_controls.get(i)
               for i in additions):
        return False
    owner = registered_ability_owner(base, capability)
    return bool(owner and owner != path and owner == registered_ability_owner(head, capability))


def same_pr_regression_coverage(tests, changed_set):
    """Keep historical tests; require one changed, real regression in this PR."""
    if not isinstance(tests, list) or not tests:
        return False
    if not all(isinstance(test, str)
               and (test.startswith(PLUGIN + "tests/") or test.startswith("tests/"))
               and (ROOT / test).is_file() for test in tests):
        return False
    return any(test in changed_set for test in tests)


def validate_coverage(coverage, controls, base, head, changed, added, removed):
    ensure(coverage.get("contract") == "mad4b.readiness-capability-coverage.v1",
           "Invalid coverage contract")
    ensure(coverage.get("authorizing") is False and
           coverage.get("production_promotion_from_ci") is False,
           "Coverage CI cannot authorize Production")
    guards = coverage["guarantees"]
    required_guards = (
        "new_capability_requires_reviewed_coverage",
        "new_capability_requires_new_test_evidence",
        "retired_capability_requires_traceable_supersession",
        "unknown_change_kind_fails_closed",
        "new_capabilities_do_not_self_authorize",
        "past_controls_remain_immutable_by_default",
        "existing_behavior_changes_require_reviewed_test_evidence",
        "new_capability_control_growth_decision_required",
        "registered_interface_additions_require_coverage",
        "control_metadata_history_is_sha_bound",
        "policy_scope_protected_against_reduction",
        "impact_rules_cannot_shadow_existing_rules",
        "regression_tests_must_execute_in_ci",
    )
    ensure(all(guards.get(k) is True for k in required_guards),
           "Required coverage guards missing or disabled")
    ensure(len(coverage.get("domain_rules", [])) >= 8, "Impact mapping incomplete")
    growth = coverage.get("capability_growth_policy", {})
    ensure(growth.get("contract") == "mad4b.readiness-control-growth.v1"
           and all(growth.get(k) is True for k in (
               "require_explicit_new_control_decision",
               "require_review_rationale_for_reuse",
               "require_new_control_ids_for_expansion",
               "preserve_existing_control_ids"))
           and growth.get("automated_approval") is False,
           "Explicit checklist growth policy missing")
    code_rules = coverage.get("code_change_rules", {})
    ensure(code_rules.get("contract") == "mad4b.readiness-reviewed-changes.v1"
           and code_rules.get("authorizing") is False
           and code_rules.get("production_authorized") is False
           and code_rules.get("require_current_git_blob") is True
           and code_rules.get("require_same_pr_regression_test") is True
           and code_rules.get("require_executed_regression_test") is True,
           "Exact source-change review gate disabled")
    ensure(code_rules.get("runtime_root") == REQUIRED_SOURCE_ROOT
           and code_rules.get("root_php") is True
           and set(code_rules.get("covered_extensions", [])) >= REQUIRED_EXTENSIONS
           and set(code_rules.get("included_subtrees", [])) >= REQUIRED_SUBTREES
           and set(code_rules.get("excluded_subtrees", [])) <= ALLOWED_EXCLUSIONS,
           "Protected runtime coverage scope changed or weakened")
    ctl_ids = {c["id"] for c in controls["controls"]}
    old_controls = json_file(base, CONTROLS)
    ensure(old_controls is not None, "Missing reviewed base controls")
    old_control_ids = {x["id"] for x in old_controls["controls"]}
    new_control_ids = ctl_ids - old_control_ids
    disappeared = old_control_ids - ctl_ids
    ensure(not disappeared, "A historical control was deleted: " + repr(sorted(disappeared)))
    ensure(len(ctl_ids) >= 170, "Baseline controls removed")
    prior_control_rows = {x["id"]: x for x in old_controls["controls"]}
    for entry in controls["controls"]:
        old_row = prior_control_rows.get(entry["id"])
        if old_row and old_row.get("priority") == "P0":
            ensure(entry.get("priority") == "P0",
                   "A historical P0 control must not be silently downgraded: " +
                   entry["id"])
        if "lifecycle" not in entry:
            continue
        ensure(entry["lifecycle"] in {"active", "deprecated", "superseded"},
               "Bad control lifecycle " + entry["id"])
        if entry["lifecycle"] == "superseded":
            alt = entry.get("superseded_by")
            ensure(alt in ctl_ids and alt != entry["id"],
                   "Superseded control must name valid replacement: " + entry["id"])
    rules = coverage["domain_rules"]
    ensure(len({x["id"] for x in rules}) == len(rules), "Impact rule collision")
    for rule in rules:
        ensure(rule.get("risk") in PRIORITIES, "Unknown mapped priority")
        ensure(rule.get("controls") and set(rule["controls"]) <= ctl_ids,
               "Impact rule references absent controls")
        re.compile(rule["pattern"])
    # Deterministic invariant tests run against every proposed policy change,
    # not only during the test suite. New broad patterns cannot shadow existing
    # security, MCP, data, Admin, or update categories unnoticed.
    category_probes = (
        ("includes/class-mad4b-scp-admin-options.php", "admin"),
        ("includes/class-mad4b-scp-database-schema.php", "data"),
        ("includes/class-mad4b-scp-mcp-hybrid.php", "mcp"),
        ("includes/class-mad4b-scp-authentication.php", "authority"),
        ("includes/class-mad4b-scp-plugin-rollback.php", "update"),
        ("assets/js/admin-ui.js", "admin"),
    )
    for relative, expected in category_probes:
        actual = classify(REQUIRED_SOURCE_ROOT + relative,
                          REQUIRED_SOURCE_ROOT + relative, coverage)["id"]
        ensure(actual == expected,
               "Impact classification contract drift: " + relative +
               " expected " + expected + " got " + actual)
    reviews = coverage.get("reviewed_capabilities", [])
    # Reviews are a persistent versioned registry. A previously reviewed
    # capability remains in Git after its introduction PR is merged.
    previous = json_file(base, COVERAGE) or {
        "reviewed_capabilities": [], "lifecycle": [], "domain_rules": []
    }
    previously_reviewed = {x.get("id") for x in previous.get("reviewed_capabilities", [])}
    ids = [x.get("id") for x in reviews]
    ensure(previously_reviewed <= set(ids),
           "Previously reviewed capability history must not be deleted")
    old_review_rows = {x["id"]: x for x in previous.get("reviewed_capabilities", [])}
    current_review_rows = {x["id"]: x for x in reviews}
    for old_id, old_entry in old_review_rows.items():
        newer = current_review_rows[old_id]
        ensure(set(old_entry.get("control_ids", [])) <= set(newer.get("control_ids", []))
               and set(old_entry.get("regression_tests", [])) <=
               set(newer.get("regression_tests", [])),
               "Historical capability review coverage cannot shrink: " + old_id)
    previous_retired = {x.get("id") for x in previous.get("lifecycle", [])}
    ensure(previous_retired <= {x.get("id") for x in coverage.get("lifecycle", [])},
           "A historical decommission or supersession receipt was removed")
    old_retired_rows = {x["id"]: x for x in previous.get("lifecycle", [])}
    new_retired_rows = {x["id"]: x for x in coverage.get("lifecycle", [])}
    ensure(all(new_retired_rows.get(k) == v for k, v in old_retired_rows.items()),
           "Historical decommission evidence cannot be silently changed")
    old_rules = {x["id"]: x for x in previous.get("domain_rules", [])}
    new_rules = {x["id"]: x for x in coverage.get("domain_rules", [])}
    migrations = coverage.get("policy_migrations", [])
    previous_migrations = previous.get("policy_migrations", [])
    migration_by_id = {x.get("id") : x for x in migrations}
    ensure(len(migration_by_id) == len(migrations),
           "Duplicate policy migration identity")
    ensure(all(migration_by_id.get(x["id"]) == x for x in previous_migrations),
           "Historical policy migration records cannot change")
    for rule_id, prior_rule in old_rules.items():
        current_rule = new_rules.get(rule_id)
        ensure(current_rule is not None, "Historical impact-mapping rule removed")
        if prior_rule == current_rule:
            continue
        previous_digest = hashlib.sha256(
            json.dumps(prior_rule, sort_keys=True, separators=(",", ":")).encode()
        ).hexdigest()
        current_digest = hashlib.sha256(
            json.dumps(current_rule, sort_keys=True, separators=(",", ":")).encode()
        ).hexdigest()
        match = [x for x in migrations if x.get("rule_id") == rule_id
                 and x.get("from_sha256") == previous_digest
                 and x.get("to_sha256") == current_digest]
        ensure(len(match) == 1,
               "Historical impact-mapping rules require exact reviewed migration")
        migration = match[0]
        ensure(migration.get("status") == "reviewed_for_ci_only"
               and migration.get("production_authorized") is False
               and migration.get("live_evidence_required") is True
               and migration.get("owner_role")
               and len(migration.get("review_rationale", "")) >= 40,
               "Policy migration review must not grant Production authority")
        ensure(set(prior_rule.get("controls", [])) <= set(current_rule.get("controls", []))
               and (prior_rule.get("risk") != "P0" or current_rule.get("risk") == "P0"),
               "Policy migration cannot downgrade historical P0 or remove linked controls")
        tests = migration.get("regression_tests", [])
        changed_test_files = {name for _, name in changed}
        ensure(isinstance(tests, list) and len(tests) > 0
               and all(test in changed_test_files and
                       (test.startswith("tests/") or test.startswith(PLUGIN + "tests/"))
                       and (ROOT / test).is_file() for test in tests),
               "Policy migration requires new regression tests in current PR")
    ensure(len(ids) == len(set(ids)), "Duplicate capability coverage IDs")
    changed_set = {p for _, p in changed}
    failures = []
    accepted = []
    for capability, path in sorted(added.items()):
        rule = classify(path, capability, coverage)
        rec = next((x for x in reviews if x.get("id") == capability), None)
        if (capability.startswith("ability:") and rec is not None
                and rec == old_review_rows.get(capability)):
            owner = registered_ability_owner(base, capability)
            if owner and owner != path and owner == registered_ability_owner(head, capability):
                owner_rule = classify(owner, capability, coverage)
                rule = {**rule, "controls": sorted(set(rule["controls"]) | set(owner_rule["controls"])),
                        "risk": "P0" if "P0" in (rule["risk"], owner_rule["risk"]) else rule["risk"]}
        missing = []
        if rec is None:
            missing = ["reviewed_coverage_missing"]
        else:
            ensure(rec.get("status") == "reviewed_for_ci_only" and
                   rec.get("production_authorized") is False and
                   rec.get("live_evidence_required") is True,
                   "Untrusted capability review status: " + capability)
            ensure(rec.get("owner_role") and len(rec.get("review_rationale", "")) >= 24,
                   "Incomplete reviewer rationale: " + capability)
            ctl = rec.get("control_ids", [])
            tests = rec.get("regression_tests", [])
            ensure(isinstance(ctl, list) and len(ctl) >= 2 and
                   len(set(ctl)) == len(ctl) and set(ctl) <= ctl_ids,
                   "Insufficient / unknown control coverage: " + capability)
            if not (set(ctl) & set(rule["controls"])):
                missing.append("review_controls_do_not_cover_mapped_impact")
            needs_new = rec.get("needs_new_control")
            ensure(type(needs_new) is bool,
                   "New capability requires explicit checklist growth decision: " + capability)
            if needs_new:
                additions = set(rec.get("new_control_ids", []))
                historical_growth = historical_control_growth(
                    base, head, capability, path, rec, old_review_rows.get(capability),
                    prior_control_rows, {x["id"]: x for x in controls["controls"]})
                ensure(additions and additions <= set(ctl) and
                       (additions <= new_control_ids or historical_growth),
                       "New checklist controls must be added and mapped in same PR: " + capability)
            else:
                ensure(len(rec.get("coverage_reuse_rationale", "")) >= 24,
                       "Reused checklist coverage requires rationale: " + capability)
            ensure(isinstance(tests, list) and tests,
                   "A newly introduced capability must provide regression tests")
            # Persistent capability reviews retain their original tests. A
            # current-PR source change needs at least one NEW executable
            # regression, not the impossible demand that every historical
            # reviewed test was also edited in this PR. All retained paths
            # must still resolve to real repository-owned regression files.
            if not same_pr_regression_coverage(tests, changed_set):
                missing.append("same_pr_capability_regression_missing")
            if not missing:
                accepted.append(capability)
        if missing:
            failures.append({"id": capability, "source": path,
                             "risk": rule["risk"], "controls": rule["controls"],
                             "reasons": missing})
    lifecycle = coverage.get("lifecycle", [])
    lifecycle_ids = [x.get("id") for x in lifecycle]
    ensure(len(lifecycle_ids) == len(set(lifecycle_ids)), "Duplicate lifecycle entries")
    for removed_cap, path in sorted(removed.items()):
        event = next((x for x in lifecycle if x.get("id") == removed_cap), None)
        if event is None:
            failures.append({"id": removed_cap, "source": path, "risk": "P0",
                             "reasons": ["decommission_or_supersession_review_missing"]})
            continue
        ensure(event.get("state") in {"deprecated", "superseded"} and
               len(event.get("rationale", "")) >= 24 and
               event.get("production_authorized") is False,
               "Retirement must be reviewed and nonauthorizing: " + removed_cap)
        if event["state"] == "superseded":
            ensure(event.get("replacement") and event["replacement"] != removed_cap,
                   "Superseded capability missing replacement " + removed_cap)
    for x in reviews:
        ensure(x.get("id") in added or x.get("id") in previously_reviewed,
               "Coverage can only introduce an ID with new code evidence: " +
               str(x.get("id")))
        ensure(x.get("status") == "reviewed_for_ci_only" and
               x.get("production_authorized") is False and
               x.get("live_evidence_required") is True,
               "Historical coverage cannot grant runtime authority: " + str(x.get("id")))
        ensure(isinstance(x.get("control_ids"), list) and
               len(set(x["control_ids"])) == len(x["control_ids"]) and
               set(x["control_ids"]) <= ctl_ids,
               "Historical review must retain valid control IDs: " + str(x.get("id")))
    # A changed existing runtime/config path is a changed behavior candidate
    # even if no newly registered Ability or public endpoint can be seen.
    records = coverage.get("reviewed_changes", [])
    old_records = previous.get("reviewed_changes", [])
    keys = [(x.get("path"), x.get("source_blob_sha")) for x in records]
    ensure(len(keys) == len(set(keys)), "Duplicate exact-source review")
    old_map = {(x["path"], x["source_blob_sha"]): x for x in old_records}
    new_map = {(x.get("path"), x.get("source_blob_sha")): x for x in records}
    ensure(set(old_map) <= set(new_map), "Reviewed source history must be preserved")
    ensure(all(new_map.get(k) == v for k, v in old_map.items()),
           "Reviewed historical code evidence cannot be rewritten")
    for rec in records:
        ensure(rec.get("status") == "reviewed_for_ci_only"
               and rec.get("production_authorized") is False
               and rec.get("live_evidence_required") is True
               and rec.get("owner_role")
               and len(rec.get("review_rationale", "")) >= 24,
               "Invalid nonauthorizing code review record")
        linked, tests = rec.get("control_ids", []), rec.get("regression_tests", [])
        ensure(isinstance(linked, list) and len(linked) >= 2
               and len(set(linked)) == len(linked) and set(linked) <= ctl_ids
               and isinstance(tests, list) and len(tests) > 0,
               "Code review requires mapped controls and tests")
        ensure(isinstance(rec.get("path"), str)
               and (is_reviewed_runtime_path(rec["path"], coverage)
                    or (rec["path"].startswith(REQUIRED_SOURCE_ROOT + "tests/")
                        and rec["path"].endswith((".php", ".py"))
                        and ".." not in rec["path"].split("/")))
               and SHA.fullmatch(str(rec.get("source_blob_sha", ""))),
               "Invalid reviewed Git blob identity or source scope")
    reviewed_behavior = []
    for status, path in changed:
        if status not in {"A", "M", "T"} or not is_reviewed_runtime_path(path, coverage):
            continue
        identity = (path, current_blob_sha(head, path))
        rec = new_map.get(identity)
        inherited = False
        if rec is None and status == "M" and path == VERSION_ONLY_PATH:
            # Compare immutable blobs, including file mode, before inheriting
            # a nonauthorizing review from the unchanged historical ledger.
            before_tree = git("ls-tree", base, "--", path).stdout
            after_tree = git("ls-tree", head, "--", path).stdout
            before = git("show", base + ":" + path).stdout
            after = git("show", head + ":" + path).stdout
            if (before_tree.startswith(b"100644 blob ") and after_tree.startswith(b"100644 blob ")
                    and version_only_forward(before, after)):
                proof = reviewed_version_equivalence(path, after, old_records)
                if proof is not None:
                    rec = proof[0]
                    inherited = True
        if rec is None:
            rule = classify(path, path, coverage)
            failures.append({"id": "behavior:" + path, "source": path,
                             "risk": rule["risk"], "controls": rule["controls"],
                             "reasons": ["exact_source_change_review_missing"]})
            continue
        rule = classify(path, path, coverage)
        behavior_missing = []
        if not (set(rec["control_ids"]) & set(rule["controls"])):
            behavior_missing.append("review_controls_do_not_cover_mapped_impact")
        if inherited and not all(
                review_test_path(test) and (ROOT / test).is_file()
                for test in rec["regression_tests"]):
            behavior_missing.append("inherited_regression_missing")
        if not inherited and identity not in old_map and not all(
                isinstance(test, str)
                and (test.startswith("tests/") or test.startswith(PLUGIN + "tests/"))
                and test in changed_set and (ROOT / test).is_file()
                for test in rec["regression_tests"]):
            behavior_missing.append("same_pr_behavior_regression_missing")
        if behavior_missing:
            failures.append({"id": "behavior:" + path, "source": path,
                             "risk": rule["risk"], "controls": rule["controls"],
                             "reasons": behavior_missing})
        else:
            item = {"path": path, "git_blob": identity[1],
                    "control_ids": rec["control_ids"]}
            if inherited:
                item.update({"review_source_blob": rec["source_blob_sha"],
                             "review_reuse": "byte_exact_numeric_version_only"})
            reviewed_behavior.append(item)
    return failures, accepted, reviewed_behavior


def current_behavior_regressions(coverage, reviewed_behavior):
    """Use the exact current Git blob, never superseded historical reviews.

    An append-only review history can contain several versions of the same
    source path. Retain ALL records for audit integrity but execute the suite
    attached to the blob actually in this PR. The independent runtime gates
    still apply and the current mapping remains fail-closed if absent.
    """
    records = coverage.get("reviewed_changes", [])
    tests = set()
    for item in reviewed_behavior:
        matches = [x for x in records
                   if (x.get("path"), x.get("source_blob_sha")) ==
                   (item["path"], item.get("review_source_blob", item["git_blob"]))]
        ensure(len(matches) == 1, "Exact current source lacks one reviewed regression mapping: " + item["path"])
        names = matches[0].get("regression_tests", [])
        ensure(isinstance(names, list) and bool(names),
               "Missing current source regression tests: " + item["path"])
        tests.update(names)
    return tests


def impact_rows(changed, coverage, added, removed):
    rows = []
    for status, path in changed:
        if not path.startswith(PLUGIN) and not path.startswith((
                GOV + "/", ".github/workflows/", "tools/")):
            continue
        rule = classify(path, path, coverage)
        rows.append({
            "path": path,
            "change": status,
            "area": rule["id"],
            "risk": rule["risk"],
            "suggested_controls": rule["controls"],
            "introduced": sorted(k for k, v in added.items() if v == path),
            "removed": sorted(k for k, v in removed.items() if v == path),
        })
    return rows


def review_source_tree(ref, *paths):
    """Only regular, immutable Git blobs; no filesystem or symlink discovery."""
    result = {}
    raw = git("ls-tree", "-r", "-z", ref, "--", *paths).stdout.decode()
    for entry in filter(None, raw.split(chr(0))):
        meta, path = entry.split("\t", 1)
        mode, kind, blob = meta.split()
        if mode in ("100644", "100755") and kind == "blob" and SHA.fullmatch(blob):
            result[path] = blob
    return result


def review_test_path(path):
    return (path.startswith(("tests/", PLUGIN + "tests/"))
            and path.endswith((".php", ".py"))
            and ".." not in path.split("/"))


def review_literal_test_candidates(head, path, tests):
    """A basename mention is a search lead, not a regression proof."""
    if not tests:
        return set()
    result = set()
    # Bound argv size independently of the size of the PR.
    for offset in range(0, len(tests), 100):
        chunk = tests[offset:offset+100]
        found = git("grep", "-l", "-z", "-F", "-e", Path(path).name,
                    head, "--", *chunk, checked=False)
        ensure(found.returncode in (0, 1), "Regression reference discovery failed")
        prefix = head + ":"
        for entry in filter(None, found.stdout.decode().split(chr(0))):
            ensure(entry.startswith(prefix) and entry[len(prefix):] in chunk,
                   "Unbound regression search result")
            result.add(entry[len(prefix):])
    return result


def incremental_source_review(base, head, coverage, changed, failures, behavior):
    """Prepare a deterministic review queue, never a reviewed_changes entry."""
    before = review_source_tree(base, PLUGIN, "tests/")
    after = review_source_tree(head, PLUGIN, "tests/")
    changed_tests = sorted(p for p in after if review_test_path(p) and before.get(p) != after[p])
    current_paths = {p for status, p in changed if status in ("A", "M", "T")
                     and is_reviewed_runtime_path(p, coverage)}
    accepted = {(x["path"], x["git_blob"]) for x in behavior}
    historical = {}
    for record in coverage.get("reviewed_changes", []):
        historical.setdefault(record["path"], []).append(record)
    gaps = {x["source"]: x for x in failures if x["id"].startswith("behavior:")}
    rows = []
    for path in sorted(current_paths):
        blob = after.get(path)
        ensure(blob is not None, "Current review source is not a regular Git blob: " + path)
        if (path, blob) in accepted:
            continue
        ensure(path in gaps, "Missing exact source review outcome: " + path)
        prior = historical.get(path, [])
        base_review = [r for r in prior if r["source_blob_sha"] == before.get(path)]
        candidates = {}
        for record in prior:
            kind = ("BASE_REVIEW_REGRESSION" if record in base_review else
                    "HISTORICAL_REVIEW_REGRESSION")
            for test in record["regression_tests"]:
                if review_test_path(test) and test in after:
                    candidates.setdefault(test, set()).add(kind)
        for test in review_literal_test_candidates(head, path, changed_tests):
            candidates.setdefault(test, set()).add("CHANGED_TEST_SOURCE_REFERENCE")
        ranked = sorted(candidates, key=lambda t: (
            t not in changed_tests, "BASE_REVIEW_REGRESSION" not in candidates[t], t))
        rows.append({
            "path": path, "base_blob": before.get(path), "head_blob": blob,
            "change": "NEW_SOURCE" if path not in before else "CHANGED_SOURCE",
            "risk": gaps[path]["risk"], "mapped_controls": gaps[path]["controls"],
            "gap_reasons": gaps[path]["reasons"],
            "prior_review_blobs": sorted({r["source_blob_sha"] for r in prior}),
            "base_review_present": bool(base_review),
            "candidate_count": len(ranked),
            "candidate_list_truncated": len(ranked) > 100,
            "test_candidates": [{"path": t, "head_blob": after[t],
                                 "changed_in_pr": t in changed_tests,
                                 "reasons": sorted(candidates[t]),
                                 "executed": False, "reviewed": False}
                                for t in ranked[:100]],
            "state": "REVIEW_REQUIRED", "authorizing": False,
        })
    return {"contract": "mad4b.incremental-source-review-plan.v1",
            "base_sha": base, "exact_head_sha": head, "authorizing": False,
            "production_authorized": False, "review_records_created": 0,
            "reviewed_source_reused": len(accepted), "pending_source_count": len(rows),
            "changed_test_count": len(changed_tests), "items": rows,
            "dependency_coverage_complete": False,
            "candidate_evidence_is_not_review": True}


def attach_architecture_review_candidates(plan, graph):
    """Reuse the existing Architecture Intelligence dependency analyzer.
    An optional graph is advisory only, even when its revision matches.
    """
    ensure(isinstance(graph, dict) and graph.get("contract") == "mad4b.architecture.evidence-graph.v1"
           and graph.get("source_commit") == plan["exact_head_sha"]
           and graph.get("transfer_authorized") is False,
           "Architecture graph not bound to exact review HEAD")
    engine = str(ROOT / "ops/company-code-release-v1")
    sys.path.insert(0, engine)
    try:
        from architecture_impact import analyze
        nodes = {n["id"] for n in graph["nodes"]}
        requested = {"source_file:" + x["path"] for x in plan["items"]}
        impact = analyze(graph, requested & nodes)
    finally:
        sys.path.remove(engine)
    plan["architecture_candidates"] = {
        "source_commit": graph["source_commit"],
        "requested_root_count": len(requested),
        "matched_root_count": len(requested & nodes),
        "missing_roots": sorted(requested - nodes),
        "declared_impacted": impact["impacted"],
        "lexical_candidate_impacted": impact["candidate_impacted"],
        "coverage_complete": False, "authorizing": False,
    }
    return plan


def focused_callable_review_candidates(plan, *, max_files=160, max_rounds=4, max_patterns=500, cache_dir=None):
    """Reuse exact Git inventories; report candidate calls separately from admission."""
    base, head = plan["base_sha"], plan["exact_head_sha"]
    paths = [row["path"] for row in plan["items"] if row["path"].endswith(".php")]
    if not paths:
        return {"contract": "mad4b.architecture.callable-test-candidates.v1",
                "base_sha": base, "exact_head_sha": head, "items": [],
                "test_files_examined": 0, "test_extraction_gaps": [], "source_extraction_gaps": [],
                "authorizing": False, "behavior_coverage_verified": False}
    tests = sorted({t["path"] for row in plan["items"] for t in row["test_candidates"]
                    if t["path"].endswith(".php") and review_test_path(t["path"])})
    engine = str(ROOT / "ops/company-code-release-v1")
    sys.path.insert(0, engine)
    try:
        from architecture_inventory import (inventory, callable_delta, callable_test_candidates,
                                            transitive_test_candidates, expand_callable_dependencies)
        import tempfile
        from contextlib import nullcontext
        with (tempfile.TemporaryDirectory(prefix="mad4b-callable-inventory-") if cache_dir is None else nullcontext(cache_dir)) as cache:
            runtime = inventory(ROOT, head, paths=paths, cache_dir=cache)
            before = inventory(ROOT, base, paths=paths, cache_dir=cache)
            delta = callable_delta(before, runtime)
            test_inventory = (inventory(ROOT, head, paths=tests, test_scope=True, cache_dir=cache) if tests else
                              {"contract": "mad4b.architecture.source-inventory.v1", "source_role": "TEST_CANDIDATE",
                               "source_commit": head, "files": [], "gaps": []})
            candidates = callable_test_candidates(delta, test_inventory)
            runtime, expansion = expand_callable_dependencies(ROOT, runtime, candidates, cache_dir=cache,
                                                               max_files=max(max_files, len(paths)), max_rounds=max_rounds,
                                                               max_patterns=max_patterns)
            report = transitive_test_candidates(candidates, runtime, cache_dir=cache)
            report["dependency_expansion"] = expansion
            report["inventory_cache"] = {
                "persistent_enabled": cache_dir is not None,
                "runtime_blob_hits": runtime["persistent_cache_hits"],
                "base_blob_hits": before["persistent_cache_hits"],
                "test_blob_hits": test_inventory.get("persistent_cache_hits", 0),
                "runtime_extraction_requests": runtime["worker_stats"]["php_worker_requests"],
                "base_extraction_requests": before["worker_stats"]["php_worker_requests"],
                "test_extraction_requests": test_inventory.get("worker_stats", {}).get("php_worker_requests", 0),
                "authorizing": False,
            }
    finally:
        sys.path.remove(engine)
    report["scope"] = "SOURCE_REVIEW_PLAN_PHP_CANDIDATES"
    report["test_inventory_complete"] = False
    return report


def evaluate(base, head, architecture_graph=None):
    ensure(SHA.fullmatch(base or "") and SHA.fullmatch(head or ""),
           "Exact base and head commit SHAs are required")
    ensure(git("rev-parse", "HEAD").stdout.decode().strip() == head,
           "Working tree must be exact requested HEAD")
    ensure(git("merge-base", "--is-ancestor", base, head, checked=False).returncode == 0,
           "Reviewed PR base is not ancestor of exact HEAD")
    changed = changed_paths(base, head)
    controls = json.loads((ROOT / CONTROLS).read_text(encoding="utf-8"))
    coverage = json.loads((ROOT / COVERAGE).read_text(encoding="utf-8"))
    reviewed_ids = frozenset(
        row["id"] for row in coverage.get("reviewed_capabilities", [])
        if isinstance(row, dict) and isinstance(row.get("id"), str)
    )
    old, current, added, removed = new_source_ids(
        base, head, changed, preserve_reviewed=reviewed_ids)
    failures, reviewed, behavior = validate_coverage(
        coverage, controls, base, head, changed, added, removed)
    impact = impact_rows(changed, coverage, added, removed)
    source_review_plan = incremental_source_review(base, head, coverage, changed, failures, behavior)
    if architecture_graph is not None:
        attach_architecture_review_candidates(source_review_plan, architecture_graph)
    return {
        "contract": "mad4b.dynamic-readiness-capability-impact.v1",
        "source_base_sha": base, "exact_head_sha": head,
        "authorizing": False, "production_authorized": False,
        "production_ready": False, "mutation_performed": False,
        "static_discovery_is_not_live_proof": True,
        "decision": "PASS_COVERAGE_ONLY" if not failures else "FAIL_UNCOVERED_CHANGES",
        "catalog_baseline_count": len(old),
        "catalog_current_count": len(current),
        "introduced": [{"id": k, "source": v} for k, v in sorted(added.items())],
        "retired": [{"id": k, "source": v} for k, v in sorted(removed.items())],
        "reviewed_for_ci_only": reviewed,
        "reviewed_behavior_changes": behavior,
        "required_regression_tests": sorted(current_behavior_regressions(
            coverage, behavior) | {
            test
            for record in coverage.get("reviewed_capabilities", [])
            if record["id"] in reviewed
            for test in record.get("regression_tests", [])
        } | {
            test
            for record in coverage.get("policy_migrations", [])
            for test in record.get("regression_tests", [])
            if test in {name for _, name in changed}
        }),
        "suggested_checklist_growth": [
            {"id": capability, "source": path,
             "existing_controls": classify(path, capability, coverage)["controls"],
             "explicit_growth_decision_required": True}
            for capability, path in sorted(added.items())
        ],
        "coverage_gaps": failures,
        "incremental_source_review": source_review_plan,
        "impact": impact,
        "counts": {"changed_paths": len(changed), "catalog_growth": len(current) - len(old),
                   "new_capabilities": len(added), "removed_capabilities": len(removed),
                   "coverage_gaps": len(failures),
                   "impacted_files": len(impact),
                   "reviewed_behavior_changes": len(behavior)},
        "coverage_gap_reasons": {
            reason: sum(reason in gap["reasons"] for gap in failures)
            for reason in sorted({reason for gap in failures for reason in gap["reasons"]})
        },
    }


def control_digest(row):
    """Content-addressed definition identity, not proof of runtime execution."""
    return hashlib.sha256(json.dumps(row, ensure_ascii=False, sort_keys=True,
                         separators=(",", ":")).encode("utf-8")).hexdigest()


def control_delta(previous, current):
    """Diff historical Control definitions without promoting evidence state."""
    prior = {x["id"]: x for x in (previous or {}).get("controls", [])}
    result = []
    for row in current["controls"]:
        old = prior.get(row["id"])
        old_sha = control_digest(old) if old is not None else None
        new_sha = control_digest(row)
        state = ("NEW" if old is None else
                 "UNCHANGED" if old_sha == new_sha else "REVISED")
        result.append({"id": row["id"], "state": state,
                       "base_definition_sha256": old_sha,
                       "head_definition_sha256": new_sha,
                       "authorizing": False, "live_evidence_status": "UNVERIFIED"})
    return result


def emit(report, out):
    target = Path(out)
    target.mkdir(parents=True, exist_ok=True)
    (target / "capability-impact.json").write_text(
        json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    if "incremental_source_review" in report:
        (target / "incremental-source-review-plan.json").write_text(
            json.dumps(report["incremental_source_review"], ensure_ascii=False, indent=2) + "\n",
            encoding="utf-8")
    # Independent, bounded review queue. This is NOT permission, trust,
    # evidence sufficiency or an automatically approved operation registry.
    (target / "capability-coverage-gaps.json").write_text(
        json.dumps({
            "contract": "mad4b.readiness-uncovered-changes.v1",
            "exact_head_sha": report["exact_head_sha"],
            "base_sha": report["source_base_sha"],
            "decision": report["decision"],
            "authorizing": False,
            "production_authorized": False,
            "independent_owner_approval_present": False,
            "uncovered_count": len(report["coverage_gaps"]),
            "reason_counts": report["coverage_gap_reasons"],
            "items": report["coverage_gaps"],
        }, ensure_ascii=False, indent=2) + "\n",
        encoding="utf-8")
    with (target / "capability-impact.csv").open("w", newline="", encoding="utf-8-sig") as fh:
        w = safe_writer(fh)
        w.writerow(("Path", "Change", "Area", "Risk", "Suggested control IDs",
                    "New capability IDs", "Removed capability IDs"))
        for x in report["impact"]:
            w.writerow((x["path"], x["change"], x["area"], x["risk"],
                        ", ".join(x["suggested_controls"]),
                        ", ".join(x["introduced"]), ", ".join(x["removed"])))
    # All control statuses are projected for the exact HEAD. They are never
    # self-certified; CI coverage is distinct from signed live acceptance.
    current_controls = json.loads((ROOT / CONTROLS).read_text(encoding="utf-8"))
    previous_controls = json_file(report["source_base_sha"], CONTROLS)
    previous_ids = {x["id"] for x in (previous_controls or {}).get("controls", [])}
    revisions = control_delta(previous_controls, current_controls)
    revisions_by_id = {r["id"]: r for r in revisions}
    uncovered_controls = {
        control for gap in report["coverage_gaps"]
        for control in gap.get("controls", [])
    }
    impacted_controls = {
        control for row in report["impact"]
        for control in row.get("suggested_controls", [])
    }
    control_rows = [{
        "id": row["id"], "domain": row["domain"], "priority": row["priority"],
        "source_base_sha": report["source_base_sha"],
        "exact_head_sha": report["exact_head_sha"],
        "introduced_in_diff": row["id"] not in previous_ids,
        "definition_change": revisions_by_id[row["id"]]["state"],
        "base_definition_sha256": revisions_by_id[row["id"]]["base_definition_sha256"],
        "head_definition_sha256": revisions_by_id[row["id"]]["head_definition_sha256"],
        "source_change_impact": row["id"] in impacted_controls,
        "ci_coverage_status": (
            "BLOCKED_BY_UNCOVERED_CHANGE" if row["id"] in uncovered_controls
            else "NO_UNCOVERED_CHANGE_DETECTED"
        ),
        "live_evidence_status": "UNVERIFIED",
        "production_authorized": False,
    } for row in current_controls["controls"]]
    control_record = {
        "contract": "mad4b.readiness-control-head-history.v1",
        "base_sha": report["source_base_sha"],
        "exact_head_sha": report["exact_head_sha"],
        "authorizing": False,
        "all_live_evidence_unverified": True,
        "controls": control_rows,
    }
    (target / "control-history.json").write_text(
        json.dumps(control_record, ensure_ascii=False, indent=2) + "\n",
        encoding="utf-8")
    with (target / "control-history.csv").open(
            "w", newline="", encoding="utf-8-sig") as fh:
        writer = safe_writer(fh)
        writer.writerow(("Control ID", "Domain", "Priority", "Exact HEAD",
                         "New in diff", "Source impacted", "Coverage check",
                         "Live evidence", "Production authorized"))
        for row in control_rows:
            writer.writerow((
                row["id"], row["domain"], row["priority"],
                row["exact_head_sha"],
                "YES" if row["introduced_in_diff"] else "NO",
                "YES" if row["source_change_impact"] else "NO",
                row["ci_coverage_status"], "UNVERIFIED", "NO",
            ))
    state_counts = {
        status: sum(r["state"] == status for r in revisions)
        for status in ("NEW", "REVISED", "UNCHANGED")
    }
    delta = {
        "contract": "mad4b.readiness-control-delta.v1",
        "base_sha": report["source_base_sha"],
        "exact_head_sha": report["exact_head_sha"],
        "authorizing": False,
        "production_authorized": False,
        "counts": state_counts,
        "revisions": revisions,
    }
    (target / "control-delta.json").write_text(
        json.dumps(delta, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    with (target / "control-delta.csv").open("w", newline="",
                                                encoding="utf-8-sig") as fh:
        writer = safe_writer(fh)
        writer.writerow(("Control ID", "Definition delta", "Base SHA256",
                         "Head SHA256", "Site evidence", "Production authorization"))
        for item in revisions:
            writer.writerow((item["id"], item["state"],
                             item["base_definition_sha256"] or "",
                             item["head_definition_sha256"], "UNVERIFIED", "NO"))
    report["counts"]["controls_new"] = state_counts["NEW"]
    report["counts"]["controls_revised"] = state_counts["REVISED"]
    report["counts"]["controls_unchanged"] = state_counts["UNCHANGED"]
    # Exact-head append-only logical event: immutable GitHub Actions artifact
    # tied to head+run ID. This never changes repository source or approvals.
    event = {key: report[key] for key in (
        "source_base_sha", "exact_head_sha", "decision", "counts",
        "introduced", "retired", "coverage_gaps", "authorizing",
        "production_authorized")}
    event.update({"contract": "mad4b.readiness-history-event.v1",
                  "github_run_id": os.environ.get("GITHUB_RUN_ID"),
                  "retention_note": "Run-scoped artifact; durable source history remains in Git.",
                  "control_history_count": len(control_rows),
                  "control_delta": state_counts,
                  "new_control_ids": sorted(x["id"] for x in control_rows
                                            if x["introduced_in_diff"])})
    (target / "capability-history-event.json").write_text(
        json.dumps(event, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    lines = ["## Dynamic Readiness Coverage", "",
             "**{}** — review gate only; not Production authorization.".format(report["decision"]),
             "", "| Measure | Count |", "| --- | ---: |"]
    for k, v in report["counts"].items():
        lines.append("| {} | {} |".format(k, v))
    if "incremental_source_review" in report:
        plan = report["incremental_source_review"]
        lines += ["", "### Incremental source review plan",
                  "- Exact reviewed sources reused: " + str(plan["reviewed_source_reused"]),
                  "- Sources requiring review: " + str(plan["pending_source_count"]),
                  "- Pending sources with candidate tests: " + str(sum(bool(row["test_candidates"]) for row in plan["items"])),
                  "- Candidate tests are not executed or approved by this plan.",
                  "- See incremental-source-review-plan.json for Git blob identities and candidate provenance."]
    if report["coverage_gaps"]:
        lines += ["", "### Gap reasons (full exact-head inventory in artifact)", ""]
        for reason, amount in sorted(report["coverage_gap_reasons"].items()):
            lines.append("- {}: {}".format(reason, amount))
    if report["coverage_gaps"]:
        lines += ["", "### Uncovered capability / lifecycle changes", ""]
        for g in report["coverage_gaps"]:
            lines.append("- {}: {} ({})".format(
                g["id"], ", ".join(g["reasons"]), g["source"]))
    else:
        lines += ["", "No newly introduced uncovered capabilities detected.",
                  "Existing capabilities are NOT automatically certified."]
    lines += ["", "Per-control history and impact CSV are SHA-bound and remain non-authorizing.", ""]
    path = target / "capability-impact.md"
    path.write_text("\n".join(lines), encoding="utf-8")
    return path


def self_test():
    cfg = {"domain_rules": [
        {"id": "authority", "pattern": "oauth|security", "risk": "P0",
         "controls": ["SECURITY-01", "OAUTH-01"]},
        {"id": "platform", "pattern": ".*", "risk": "P0",
         "controls": ["PLATFORM-01"]}]}
    assert classify("includes/oauth.php", "ability:mad4b/auth", cfg)["id"] == "authority"
    assert classify("other.php", "service:x", cfg)["id"] == "platform"
    assert len(CAP.findall("self::register('mad4b/read-one', array())")) == 1
    assert PHP_DECLARATION.search("wp_register_ability ('mad4b/example')")
    assert not PHP_DECLARATION.search("echo 'mad4b/foo'")
    for source in ("<?php $this->add('mad4b/example', 'Title')",
                   "<?php self::register( 'mad4b/example', 'Title')"):
        assert PHP_DECLARATION.search(source)
    assert not SHA.fullmatch("incorrect")
    historical = {"reviewed_changes": [
        {"path": "includes/mcp.php", "source_blob_sha": "a" * 40,
         "regression_tests": ["tests/old-integration-only.php"]},
        {"path": "includes/mcp.php", "source_blob_sha": "b" * 40,
         "regression_tests": ["tests/new-tested-source.py"]},
    ]}
    assert current_behavior_regressions(historical, [
        {"path": "includes/mcp.php", "git_blob": "b" * 40}
    ]) == {"tests/new-tested-source.py"}
    try:
        current_behavior_regressions(historical, [
            {"path": "includes/mcp.php", "git_blob": "c" * 40}
        ])
    except ValueError:
        pass
    else:
        raise AssertionError("Missing current source regression mapping accepted")
    sample = {"controls": [{"id": "GOVERNANCE-01", "priority": "P0"}]}
    assert control_delta(sample, sample)[0]["state"] == "UNCHANGED"
    assert control_delta(sample, {"controls": [
        {"id": "GOVERNANCE-01", "priority": "P0", "acceptance": "changed"}]
    })[0]["state"] == "REVISED"
    assert control_delta(None, sample)[0]["state"] == "NEW"
    version_equivalence_self_test()
    print("DYNAMIC_READINESS_COVERAGE_SELF_TEST: PASS")


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("command", choices=["evaluate", "self-test"])
    parser.add_argument("--base-sha", default=os.environ.get("BASE_SHA", ""))
    parser.add_argument("--head-sha", default=os.environ.get("HEAD_SHA", ""))
    parser.add_argument("--out", default="artifacts/production-readiness")
    parser.add_argument("--architecture-graph", help="Optional exact-head architecture graph (candidate evidence only)")
    parser.add_argument("--callable-candidates", action="store_true", help="Emit focused PHP callable/test candidate evidence")
    parser.add_argument("--callable-max-files", type=int, default=160)
    parser.add_argument("--callable-max-rounds", type=int, default=4)
    parser.add_argument("--callable-max-patterns", type=int, default=500)
    parser.add_argument("--callable-cache-dir", help="Optional persistent non-authorizing source and dependency cache")
    args = parser.parse_args()
    if args.command == "self-test":
        self_test()
        return 0
    try:
        graph = None
        if args.architecture_graph:
            graph_path = Path(args.architecture_graph)
            ensure(graph_path.stat().st_size <= 64 * 1024 * 1024, "Architecture graph exceeds input budget")
            graph = json.loads(graph_path.read_text(encoding="utf-8"))
        result = evaluate(args.base_sha, args.head_sha, graph)
        p = emit(result, args.out)
        if args.callable_candidates:
            ensure(1 <= args.callable_max_files <= 5000, "Invalid callable source budget")
            candidate_report = focused_callable_review_candidates(
                result["incremental_source_review"], max_files=args.callable_max_files,
                max_rounds=args.callable_max_rounds, max_patterns=args.callable_max_patterns,
                cache_dir=args.callable_cache_dir)
            (Path(args.out) / "callable-review-candidates.json").write_text(
                json.dumps(candidate_report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        print("DYNAMIC_READINESS_REPORT:", p)
        print("DYNAMIC_READINESS_RESULT:", result["decision"])
        return 0 if not result["coverage_gaps"] else 1
    except (ValueError, KeyError, TypeError, OSError) as exc:
        print("DYNAMIC_READINESS_FAIL_CLOSED:", str(exc), file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
