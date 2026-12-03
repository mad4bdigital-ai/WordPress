#!/usr/bin/env python3
"""Detect new site-bound literals in reusable WordPress source; no network."""
import argparse
from collections import Counter
import json
from pathlib import PurePosixPath
import re
import subprocess
import sys

ROOTS = ('wp-content/plugins/', 'wp-content/mu-plugins/', 'wp-content/themes/')
EXTENSIONS = {'.php', '.css', '.js', '.mjs', '.ts', '.tsx', '.jsx', '.scss', '.json', '.html', '.yml', '.yaml'}
NON_RUNTIME = {'tests', 'test', 'fixtures', 'vendor', 'node_modules', 'docs', '__pycache__'}
# Legacy wire keys are intentionally not treated as brand display names.
RULES = {
    'ELEMENTOR_CUSTOM_GLOBAL_TOKEN': re.compile(r'--e-global-(?:color|typography)-[0-9a-f]{6,12}\b', re.I),
    'ELEMENTOR_LOCAL_KIT_SELECTOR': re.compile(r'\.elementor-kit-[1-9]\d*\b', re.I),
    'ELEMENTOR_LOCAL_DOCUMENT_SELECTOR': re.compile(r'\.elementor-(?:post-)?[1-9]\d{2,}\b', re.I),
    'ELEMENTOR_LOCAL_WIDGET_SELECTOR': re.compile(r'\.elementor-element-[0-9a-f]{6,12}\b', re.I),
    'LOCAL_BRAND_OR_TEMPLATE_ID': re.compile(r"""(?:\b(?:brand[\s_-]*kit|elementor[\s_-]*(?:kit|template|document)|active[\s_-]*kit|(?:header|footer)[\s_-]*template)(?:[\s_-]*id)?\s*['"]?\s*(?:=>|[:=]|\s)\s*['"]?[1-9]\d{2,}\b|\b(?:get_builder_content_for_display|get_builder_content)\(\s*[1-9]\d{2,}\b|\[elementor-template\s+id\s*=\s*['"]?[1-9]\d{2,}\b)""", re.I),
    'TENANT_DOMAIN': re.compile(r'\b(?:[a-z0-9-]+\.)*(?:wayfatours\.com|allroyalegypt\.com|egypttourgates\.com|wovacation\.com|tours\.dev\.mad4b\.com)\b', re.I),
    'TENANT_DISPLAY_NAME': re.compile(r'\b(?:Wayfa\s*Tours|All\s+Royal\s+Egypt|Egypt\s+Tour\s+Gates|Wo\s+Vacation)\b', re.I),
    'TENANT_ORIGIN_LITERAL': re.compile(r"""(?:\b(?:tenant|company|brand|site)[_-](?:url|origin|domain|homepage)\s*['"]?\s*(?:=>|[:=])\s*['"]https?://[a-z0-9.-]+)""", re.I),
}

def runtime_path(path):
    p = PurePosixPath(path)
    return path.startswith(ROOTS) and p.suffix.lower() in EXTENSIONS and not (set(p.parts) & NON_RUNTIME)

def scan(text):
    hits = []
    for name, regex in RULES.items():
        for m in regex.finditer(text):
            # Normalize only the matched literal, never its location or multiplicity.
            literal = re.sub(r'\s+', ' ', m.group()).casefold()
            hits.append((name, literal, text.count('\n', 0, m.start()) + 1))
    return sorted(hits, key=lambda x: x[2])

def regression(before, after):
    old = Counter((r, v) for r, v, _ in scan(before))
    out = []
    for rule, value, line in scan(after):
        if old[rule, value]:
            old[rule, value] -= 1
        else:
            out.append({'rule': rule, 'literal': value, 'line': line})
    return out

def git(*args):
    return subprocess.check_output(['git', *args])

def read(ref, path):
    p = subprocess.run(['git', 'show', ref + ':' + path], capture_output=True)
    if p.returncode:
        raise RuntimeError('GIT_BLOB_READ_FAILED:' + ref + ':' + path)
    return p.stdout.decode('utf-8', errors='replace')

def evaluate(base, head):
    for ref in (base, head):
        git('rev-parse', '--verify', ref+'^{commit}')
    # No rename exemption: moving a site-specific literal to another runtime owner
    # is a new exposure. Existing debt is not silently approved.
    raw = git('diff', '--name-status', '-z', '--no-renames', base, head, '--', *ROOTS).decode('utf-8')
    tokens = raw.split('\0')
    if tokens[-1] != '': raise RuntimeError('INCOMPLETE_GIT_DIFF')
    violations, debt = [], []
    scanned = 0
    for i in range(0, len(tokens)-1, 2):
        status, path = tokens[i:i+2]
        if not runtime_path(path) or status == 'D': continue
        if status not in ('A', 'M', 'T'): raise RuntimeError('UNSUPPORTED_DIFF_STATUS:'+status)
        old = '' if status == 'A' else read(base, path)
        new = read(head, path)
        scanned += 1
        delta = regression(old, new)
        violations.extend({'path':path, **x} for x in delta)
        if scan(new):
            debt.append({'path':path,'total':len(scan(new)),'new':len(delta)})
    return {'contract':'mad4b.brand-portability-regression.v1','base':git('rev-parse',base).decode().strip(),'head':git('rev-parse',head).decode().strip(),'scanned_changed_runtime_files':scanned,'violations':violations,'existing_debt_in_changed_files':debt,'full_repository_certified':False}

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--base',required=True);p.add_argument('--head',required=True)
    p.add_argument('--report',required=True)
    a=p.parse_args(); r=evaluate(a.base,a.head)
    with open(a.report,'w',encoding='utf-8') as f:json.dump(r,f,indent=2)
    for x in r['violations']:
        print(f"{x['path']}:{x['line']}: {x['rule']}: {x['literal']}")
    print(f"BRAND_PORTABILITY: {len(r['violations'])} new findings; {r['scanned_changed_runtime_files']} changed runtime files")
    return int(bool(r['violations']))
if __name__=='__main__':sys.exit(main())
