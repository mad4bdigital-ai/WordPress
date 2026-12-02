"""Read-only architecture review of one immutable Git revision."""
import argparse
import json
import sys
import subprocess
from pathlib import Path
from architecture_inventory import inventory
from architecture_graph import build_graph
from architecture_impact import analyze
from architecture_ownership import resolve
from plugin_portability_review import inspect, CATALOG


def review(repo, commit, claims_path=None, cache_dir=None, progress=None):
    source=inventory(repo,commit,cache_dir=cache_dir,progress=progress)
    portability=inspect(repo,commit)
    def read(path):
        return json.loads(subprocess.check_output(['git','-C',str(repo),'show',commit+':'+path],timeout=30))
    catalog=read(CATALOG)
    graph=build_graph(source,catalog,portability)
    claims={'source_commit':commit,'claims':[]}
    if claims_path:
        claims=read(claims_path)
    ownership=resolve(graph,claims)
    impact=analyze(graph)
    return {'contract':'mad4b.architecture.review.v1','source_commit':commit,'inventory':source,'graph':graph,'ownership':ownership,'impact':impact,'claims_supplied':bool(claims_path),'verdict':'REVIEW_REQUIRED','transfer_authorized':False}

if __name__=='__main__':
    p=argparse.ArgumentParser(); p.add_argument('--repo',required=True,type=Path); p.add_argument('--commit',required=True); p.add_argument('--claims-path'); p.add_argument('--output',required=True,type=Path); p.add_argument('--cache-dir',type=Path)
    args=p.parse_args(); result=review(args.repo,args.commit,args.claims_path,args.cache_dir,lambda event: print(json.dumps(event),file=sys.stderr,flush=True))
    args.output.write_text(json.dumps(result,ensure_ascii=True))
    print(json.dumps({'source_commit':args.commit,'files':len(result['inventory']['files']),'gaps':len(result['inventory']['gaps']),'nodes':len(result['graph']['nodes']),'edges':len(result['graph']['edges']),'ownership_findings':len(result['ownership']['findings']),'verdict':result['verdict']}))
    raise SystemExit(bool(result['inventory']['gaps']))
