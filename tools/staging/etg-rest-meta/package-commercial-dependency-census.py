#!/usr/bin/env python3
"""Read-only transitive lexical census. Candidates are not runtime authority."""
import argparse
import collections
import json
from pathlib import Path
import re
import subprocess

def main():
    ap=argparse.ArgumentParser(description=__doc__)
    ap.add_argument('--repo',type=Path,default=Path('.'))
    ap.add_argument('--output',type=Path,required=True)
    args=ap.parse_args()
    root=args.repo.resolve()
    files=subprocess.check_output(['git','-C',str(root),'ls-files','-z','wp-content/mu-plugins','wp-content/plugins']).decode().split('\0')
    sources={}
    owners=collections.defaultdict(set)
    symbol=re.compile(r'\bMAD4B_[A-Za-z0-9_]+\b')
    definition=re.compile(r'\b(?:class|interface|trait|enum)\s+(MAD4B_[A-Za-z0-9_]+)\b',re.I)
    for name in files:
        p=Path(name)
        if p.suffix!='.php' or any(x in p.parts for x in ('tests','test','vendor','node_modules')):continue
        if not (root/p).is_file():continue
        data=(root/p).read_text(errors='replace')
        declared=set(definition.findall(data))
        if not declared:continue
        sources[name]=(declared,set(symbol.findall(data))-declared)
        for cls in declared:owners[cls].add(name)
    prefix='wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/'
    seeds=sorted(name for name in sources if name.startswith(prefix) or name in ('wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/rate-planner.php','wp-content/plugins/mad4b-commerce/modules/commerce/370-mad4b-pricing-workbench.php','wp-content/plugins/mad4b-platform/modules/operations/company-adaptive-policy-v1.php'))
    if not seeds:raise SystemExit('NO_SEED_OWNERS')
    queue=collections.deque(seeds)
    visited=set()
    graph={}
    referenced=set()
    unknown=set()
    while queue:
        name=queue.popleft()
        if name in visited:continue
        visited.add(name)
        declared,refs=sources[name]
        known=refs&owners.keys()
        graph[name]={'owners':sorted(declared),'class_refs':sorted(known)}
        referenced.update(known)
        unknown.update(refs-owners.keys())
        for cls in known:
            for candidate in owners[cls]-visited:
                queue.append(candidate)
    direct=set().union(*(set(graph[n]['class_refs']) for n in seeds))
    report={'contract':'mad4b.package-commercial.lexical-census.v1','source_commit':subprocess.check_output(['git','-C',str(root),'rev-parse','HEAD'],text=True).strip(),'seed_files':seeds,'files_scanned':len(sources),'reachable_source_files':len(visited),'direct_class_refs':sorted(direct),'transitive_class_refs':sorted(referenced),'class_candidates':{cls:sorted(owners[cls]) for cls in sorted(referenced)},'unknown_tokens_may_be_constants_or_dynamic_classes':sorted(unknown),'graph':graph,'authorizing':False,'runtime_certified':False}
    args.output.write_text(json.dumps(report,indent=2)+'\n')
    print(json.dumps({'files_scanned':len(sources),'seed_files':len(seeds),'reachable_source_files':len(visited),'direct_class_refs':len(direct),'transitive_class_refs':len(referenced),'ambiguous_class_candidates':sum(len(owners[c])>1 for c in referenced),'unresolved_tokens':len(unknown)}))
if __name__=='__main__':
    main()
