#!/usr/bin/env python3
"""Read-only MU dependency closure; does not infer native ownership from filename matches."""
import argparse
import hashlib
import json
import re
from pathlib import Path

INCLUDE = re.compile(r'\b(?:require|include)(?:_once)?\s*(?:\(\s*)?(?:__DIR__|dirname\s*\(\s*__FILE__\s*\))\s*\.\s*[\'\"](/[^\'\"]+)[\'\"]')

def inspect(root: Path):
    mu = root / 'mu-plugins'
    entries = []
    for path in sorted(mu.glob('*.php')):
        if not path.is_file() or path.is_symlink(): continue
        source = path.read_text(errors='replace')
        relative_deps = sorted(set(m.group(1) for m in INCLUDE.finditer(source)))
        deps = []
        for dep in relative_deps:
            candidate = (mu / dep.lstrip('/')).resolve()
            within = (mu / dep.lstrip('/')).is_relative_to(mu)
            deps.append({'relative': dep, 'within_mu_path': within, 'resolved_target': str(candidate.relative_to(root.resolve())) if candidate.is_relative_to(root.resolve()) else None, 'exists': candidate.is_file(), 'symlink_target': (mu / dep.lstrip('/')).is_symlink()})
        entries.append({'name': path.name, 'sha256': hashlib.sha256(path.read_bytes()).hexdigest(),
                        'local_dependencies': deps, 'is_early_loader': path.name.startswith(('00', '01')),
                        'has_top_level_hook_registration': bool(re.search(r'\badd_(?:action|filter)\s*\(', source)),
                        'requires_native_parity': path.name != '003-mad4b-lifecycle-access.php',
                        'approved_for_removal': False})
    return {'schema':'mad4b-central-mu-dependency-closure.v1','count':len(entries),
            'local_dependency_edges':sum(len(x['local_dependencies']) for x in entries),
            'missing_local_dependencies':[{'file':x['name'],'dependency':d['relative']} for x in entries for d in x['local_dependencies'] if not d['exists']],
            'files':entries}

if __name__ == '__main__':
    p=argparse.ArgumentParser();p.add_argument('--wp-content',type=Path,required=True);p.add_argument('--output',type=Path,required=True);p.add_argument('--expected-count',type=int,default=396)
    args=p.parse_args();report=inspect(args.wp_content)
    if report['count']!=args.expected_count: raise SystemExit('MU_COUNT_CHANGED')
    args.output.parent.mkdir(parents=True,exist_ok=True);args.output.write_text(json.dumps(report,indent=2)+'\n')
    print(json.dumps({k:v for k,v in report.items() if k!='files'}))
