"""Read-only architecture review of one immutable Git revision."""
import argparse
import json
import sys
import subprocess
from pathlib import Path
from architecture_inventory import inventory
from architecture_graph import build_graph
from architecture_impact import analyze, review_ajax_effects
from architecture_ownership import resolve, plan_reconciliation, group_ownership_candidates
from plugin_portability_review import inspect, CATALOG


def bind_claims(document, commit, path):
    if not isinstance(document,dict) or not isinstance(document.get('claims'),list):
        raise ValueError('INVALID_OWNERSHIP_CONTRACT')
    if 'source_commit' in document and document['source_commit'] != commit:
        raise ValueError('SOURCE_COMMIT_MISMATCH')
    for claim in document['claims']:
        if not isinstance(claim,dict) or any(not isinstance(claim.get(k),str) or not claim[k].strip() for k in ('resource','owner_placement')):
            raise ValueError('INVALID_OWNERSHIP_CLAIM')
    return {**document,'source_commit':commit,'provenance':{'kind':'GIT_TRACKED_CONTRACT','path':path,'source_commit':commit}}


def review(repo, commit, claims_path=None, cache_dir=None, progress=None):
    source=inventory(repo,commit,cache_dir=cache_dir,progress=progress)
    portability=inspect(repo,commit)
    def read(path):
        return json.loads(subprocess.check_output(['git','-C',str(repo),'show',commit+':'+path],timeout=30))
    catalog=read(CATALOG)
    graph=build_graph(source,catalog,portability)
    claims={'source_commit':commit,'claims':[]}
    if claims_path:
        claims=bind_claims(read(claims_path),commit,claims_path)
    ownership=resolve(graph,claims)
    impact=analyze(graph)
    return {'contract':'mad4b.architecture.review.v1','source_commit':commit,'inventory':source,'graph':graph,'ownership':ownership,'impact':impact,'reconciliation':plan_reconciliation(graph,ownership),'grouped_ownership':group_ownership_candidates(graph,ownership),'claims_provenance':claims.get('provenance'),'claims_supplied':bool(claims_path),'verdict':'REVIEW_REQUIRED','transfer_authorized':False}

def focused_review(repo, commit, symbols, cache_dir=None):
    """Discover exact source candidates on demand; never infer runtime ownership.
    Uses the canonical lexical extractor and shared immutable blob cache.
    """
    import re
    if not re.fullmatch(r'[0-9a-f]{40}',commit):
        raise ValueError('EXACT_COMMIT_REQUIRED')
    if not symbols or any(not isinstance(s,str) or not re.fullmatch(r'[A-Za-z_][A-Za-z0-9_]*',s) for s in symbols):
        raise ValueError('INVALID_FOCUS_SYMBOL')
    paths=set();matches={}
    for symbol in sorted(set(symbols)):
        p=subprocess.run(['git','-C',str(repo),'grep','-l','-z','-F','-e',symbol,commit,'--','wp-content/plugins','wp-content/mu-plugins'],capture_output=True,timeout=60)
        if p.returncode not in (0,1):raise RuntimeError('FOCUSED_DISCOVERY_FAILED')
        prefix=commit+':'
        hits=[]
        for item in p.stdout.decode().split('\0'):
            if not item:continue
            if not item.startswith(prefix):raise ValueError('FOCUSED_DISCOVERY_SCOPE')
            path=item[len(prefix):]
            if path.lower().endswith('.php'):hits.append(path)
        matches[symbol]=sorted(set(hits));paths.update(hits)
    if not paths:
        return {'contract':'mad4b.architecture.focused-review.v1','source_commit':commit,'matches':matches,
                'state':'NO_SOURCE_CANDIDATES','repository_coverage_complete':False,'transfer_authorized':False}
    source=inventory(repo,commit,cache_dir=cache_dir,paths=sorted(paths))
    catalog=json.loads(subprocess.check_output(['git','-C',str(repo),'show',commit+':'+CATALOG],timeout=30))
    graph=build_graph(source,catalog)
    hooks=sorted({r['hook'] for r in graph.get('ajax_operation_candidates',[]) if r['hook'] in symbols})
    effect_review=review_ajax_effects(graph,hooks) if hooks else None
    ownership=resolve(graph,{'source_commit':commit,'claims':[]})
    return {'contract':'mad4b.architecture.focused-review.v1','source_commit':commit,
            'matches':matches,'state':'PARTIAL_EVIDENCE' if source['gaps'] else 'FOCUSED_EVIDENCE',
            'inventory':source,'graph':graph,'ajax_effect_review':effect_review,'ownership':ownership,'reconciliation':plan_reconciliation(graph,ownership),'grouped_ownership':group_ownership_candidates(graph,ownership),
            'repository_coverage_complete':False,'runtime_certified':False,'transfer_authorized':False}

if __name__=='__main__':
    p=argparse.ArgumentParser(); p.add_argument('--repo',required=True,type=Path); p.add_argument('--commit',required=True); p.add_argument('--claims-path'); p.add_argument('--output',required=True,type=Path); p.add_argument('--cache-dir',type=Path)
    p.add_argument('--focus-symbol',action='append')
    args=p.parse_args()
    if args.focus_symbol:
        if args.claims_path:raise ValueError('FOCUSED_OWNERSHIP_CLAIMS_UNSUPPORTED')
        result=focused_review(args.repo,args.commit,args.focus_symbol,args.cache_dir)
        args.output.write_text(json.dumps(result,ensure_ascii=True))
        print(json.dumps({'source_commit':args.commit,'state':result['state'],'matches':result['matches'],'files':len(result.get('inventory',{}).get('files',[])),'cache_hits':result.get('inventory',{}).get('persistent_cache_hits',0),'repository_coverage_complete':False}))
        raise SystemExit(bool(result.get('inventory',{}).get('gaps')))
    result=review(args.repo,args.commit,args.claims_path,args.cache_dir,lambda event: print(json.dumps(event),file=sys.stderr,flush=True))
    args.output.write_text(json.dumps(result,ensure_ascii=True))
    print(json.dumps({'source_commit':args.commit,'files':len(result['inventory']['files']),'gaps':len(result['inventory']['gaps']),'nodes':len(result['graph']['nodes']),'edges':len(result['graph']['edges']),'ownership_findings':len(result['ownership']['findings']),'verdict':result['verdict']}))
    raise SystemExit(bool(result['inventory']['gaps']))
