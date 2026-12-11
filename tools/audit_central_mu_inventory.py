#!/usr/bin/env python3
"""Read-only, exact-scope MU inventory for a WordPress wp-content directory."""
import argparse
import hashlib
import json
import re
from collections import Counter, defaultdict
from pathlib import Path

REQUIRE = re.compile(r"(?:require|include)(?:_once)?\s*\(?\s*(?:WP_PLUGIN_DIR|WPMU_PLUGIN_DIR|__DIR__)", re.I)
HOOK = re.compile(r"\b(?:add_action|add_filter|register_activation_hook|register_rest_route)\s*\(")
SYMBOL = re.compile(r"\b(?:class|interface|trait|function)\s+([A-Za-z_][A-Za-z_0-9]*)\s*(?:\(|\{)?")

# A plugin-list filter may suppress the native owner before WordPress loads it.
# Literal matches are evidence for review, not proof of a complete dependency graph.
PLUGIN_LIST_FILTER = re.compile(
    r"""['"]((?:pre_)?option_active_plugins|(?:pre_)?site_option_active_sitewide_plugins|(?:pre_)?option_active_sitewide_plugins)['"]"""
)
PLUGIN_ENTRYPOINT = re.compile(r"""['"]([A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*\.php)['"]""")

def bootstrap_filter_evidence(source: str) -> dict:
    hooks = sorted(set(PLUGIN_LIST_FILTER.findall(source)))
    return {
        'plugin_list_filters': hooks,
        'plugin_entrypoint_literals': sorted(set(PLUGIN_ENTRYPOINT.findall(source))) if hooks else [],
        'dependency_closure_verified': False,
        'pruning_recommended': False,
        'normal_bootstrap_fallback': bool(hooks),
    }

def discover_consumers(root: Path, names: set[str]) -> dict[str, list[str]]:
    """Read each native PHP source once; skip backups and tests for ownership claims."""
    result = defaultdict(list)
    plugin_root = root / 'plugins'
    if not plugin_root.is_dir():
        return {}
    for plugin in sorted(plugin_root.iterdir()):
        if not plugin.is_dir() or plugin.name.startswith('.'):
            continue
        for path in plugin.rglob('*.php'):
            if 'tests' in path.parts or 'vendor' in path.parts:
                continue
            try:
                source = path.read_text(encoding='utf-8', errors='replace')
            except OSError:
                continue
            for name in names:
                if name in source and len(result[name]) < 20:
                    result[name].append(str(path.relative_to(root)))
    return dict(result)

def audit(root: Path, protected: str) -> dict:
    mu = root / 'mu-plugins'
    if not mu.is_dir():
        raise ValueError('mu-plugins directory missing')
    rows = []
    for file in sorted(mu.glob('*.php')):
        if not file.is_file() or file.is_symlink():
            continue
        raw = file.read_bytes()
        source = raw.decode('utf-8', 'replace')
        hooks = len(HOOK.findall(source))
        includes = len(REQUIRE.findall(source))
        bootstrap = bootstrap_filter_evidence(source)
        if file.name == protected:
            status = 'protected_early_mu'
        elif hooks or includes:
            status = 'requires_runtime_and_consumer_qualification'
        else:
            status = 'requires_source_and_consumer_qualification'
        rows.append({
            'name': file.name, 'bytes': len(raw), 'sha256': hashlib.sha256(raw).hexdigest(),
            'hooks': hooks, 'dynamic_load_sites': includes,
            'bootstrap_filter_evidence': bootstrap,
            'declared_symbols': sorted(set(SYMBOL.findall(source)))[:80],
            'status': status, 'deletion_authorized': False,
        })
    consumers = discover_consumers(root, {r['name'] for r in rows})
    for row in rows:
        row['native_source_references'] = consumers.get(row['name'], [])
        row['native_owner_verified'] = False
    return {'schema': 'mad4b-central-mu-exact-inventory.v1', 'scope': 'central-staging',
            'protected': protected, 'total': len(rows),
            'summary': dict(sorted(Counter(row['status'] for row in rows).items())),
            'bootstrap_filter_candidates': [row['name'] for row in rows if row['bootstrap_filter_evidence']['plugin_list_filters']],
            'deletion_authorized': False, 'files': rows}

def main():
    p = argparse.ArgumentParser()
    p.add_argument('--wp-content', type=Path, required=True)
    p.add_argument('--output', type=Path, required=True)
    p.add_argument('--expected-count', type=int, default=398)
    p.add_argument('--protected', default='003-mad4b-lifecycle-access.php')
    args = p.parse_args()
    result = audit(args.wp_content, args.protected)
    if result['total'] != args.expected_count:
        raise SystemExit(f"scope mismatch: expected {args.expected_count}, got {result['total']}")
    if not any(x['name'] == args.protected for x in result['files']):
        raise SystemExit('protected early MU missing')
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(result, indent=2, ensure_ascii=False) + '\n')
    print(json.dumps({'total': result['total'], 'summary': result['summary'], 'output': str(args.output)}))

if __name__ == '__main__':
    main()
