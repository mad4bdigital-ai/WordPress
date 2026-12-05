"""Read-only architecture review of one immutable Git revision."""
import argparse
import json
import sys
import subprocess
from pathlib import Path
from architecture_inventory import inventory, search_runtime_definition_candidates, merge_focused_inventory, legacy_asset_inventory
from architecture_runtime_review import normalize_runtime_stacks, normalize_runtime_effects, reconcile_runtime_effect_candidates, reconcile_runtime_policies, correlate_legacy_runtime, review_unmatched_legacy_paths, review_declared_transition_observations, review_transition_package_evidence
from architecture_graph import build_graph
from architecture_configuration_review import review_configuration
from architecture_impact import analyze, review_ajax_effects
from architecture_ownership import resolve, plan_reconciliation, group_ownership_candidates, review_semantic_ownership, review_resource_ownership, review_legacy_file_retirement
from plugin_portability_review import inspect, CATALOG


def recover_unmatched_sources(repo,commit,correlation):
    """Read immutable tracked path metadata and original transition declarations."""
    import re
    if not isinstance(commit,str) or not re.fullmatch(r'[0-9a-f]{40}',commit):raise ValueError('EXACT_SOURCE_COMMIT_REQUIRED')
    def git(*args):return subprocess.check_output(['git','-C',str(repo),*args],timeout=30)
    tracked=set()
    for record in git('ls-tree','-r','-z',commit).split(b'\0'):
        if not record:continue
        metadata,path=record.split(b'\t',1)
        if metadata.split()[0] in (b'100644',b'100755'):tracked.add(path.decode('utf-8','surrogateescape'))
    def read(path):return json.loads(git('show',commit+':'+path))
    declarations=[]
    ordered='wp-content/plugins/mad4b-platform/config/ordered-mu-map-contract.json'
    if ordered in tracked:
        for old,new in read(ordered)['ordered_entries']:
            if old.endswith('.php') and new.endswith('.php'):
                declarations.append({'legacy_path':'wp-content/mu-plugins/'+old,'replacement':'wp-content/plugins/'+new,'declaration':ordered})
    for path in sorted(p for p in tracked if re.fullmatch(r'wp-content/plugins/[^/]+/mad4b-portability\.json',p)):
        for item in read(path).get('company_specific_legacy_mu_replacements',[]):
            declarations.append({'legacy_path':'wp-content/mu-plugins/'+item['legacy_file'],
                'replacement':path.rsplit('/',1)[0]+'/'+item['replacement'],'declaration':path})
    return review_unmatched_legacy_paths(correlation,commit,tracked,declarations)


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
    return {'contract':'mad4b.architecture.review.v1','source_commit':commit,'inventory':source,'graph':graph,'ownership':ownership,'impact':impact,'reconciliation':plan_reconciliation(graph,ownership),'grouped_ownership':group_ownership_candidates(graph,ownership),'semantic_ownership':review_semantic_ownership(graph,ownership),'resource_ownership':review_resource_ownership(graph,ownership),'legacy_file_retirement':review_legacy_file_retirement(graph,ownership),'legacy_asset_inventory':legacy_asset_inventory(repo,commit),'claims_provenance':claims.get('provenance'),'claims_supplied':bool(claims_path),'verdict':'REVIEW_REQUIRED','transfer_authorized':False}

def _dependency_patterns(graph, effect_review):
    """Use only structured unresolved symbols and emitted hooks as search hints."""
    import re
    patterns=set()
    def definition(kind,name):
        if re.fullmatch(r'[A-Za-z_][A-Za-z0-9_]*',name):
            patterns.add(kind+r'[[:space:]]+&?[[:space:]]*'+name+r'([^A-Za-z0-9_]|$)')
    for row in effect_review['callable_review']:
        for gap in row['gaps']:
            target=gap.get('target')
            if isinstance(target,str) and gap['reason'] in ('UNRESOLVED_CALLABLE','PARENT_CHAIN_UNRESOLVED','TRAIT_COMPOSITION_UNRESOLVED'):
                if '::' in target:
                    owner,method=target.rsplit('::',1)
                    definition('(class|trait|interface|enum)',owner.split(chr(92))[-1])
                    definition('function',method)
                else:definition('function',target.split(chr(92))[-1])
            hook=gap.get('hook')
            if isinstance(hook,str) and re.fullmatch(r'[A-Za-z0-9_./:-]{1,180}',hook):
                patterns.add("['\"]"+re.escape(hook)+"['\"]")
        visited_symbols={v['symbol'] for v in row['visited']}
        visited={v['symbol'].rsplit('::',1)[0] for v in row['visited'] if '::' in v['symbol']}
        for site in graph.get('callable_sites',[]):
            if site['call_kind']=='OBJECT_TYPE' and site.get('caller') in visited_symbols and site.get('literal'):
                name=site['literal'].split(chr(92))[-1]
                definition('(class|trait|interface|enum)',name)
                if re.fullmatch(r'[A-Za-z_][A-Za-z0-9_]*',name):
                    patterns.add('implements[[:space:]]+[^{};]*'+name+r'([^A-Za-z0-9_]|$)')
            if site['call_kind'] in ('CLASS_PARENT','CLASS_TRAIT','CLASS_INTERFACE') and site.get('class') in visited and site.get('literal'):
                definition('(class|trait|interface|enum)',site['literal'].split(chr(92))[-1])
    return sorted(patterns)


def expand_ajax_dependencies(repo, commit, source, catalog, hooks, cache_dir=None, *, max_rounds=4, max_files=500, observed_targets=()):
    """Incremental immutable-source review; bounded discovery is not coverage."""
    if type(max_rounds) is not int or not 0<=max_rounds<=20 or type(max_files) is not int or not 1<=max_files<=5000:
        raise ValueError('INVALID_DEPENDENCY_EXPANSION_LIMIT')
    requested=set(source.get('requested_paths',[f['path'] for f in source['files']]))
    initial=len(requested); rounds=[]; searched=set(); truncated=False
    if initial>max_files:raise ValueError('INITIAL_DEPENDENCY_SCOPE_EXCEEDS_BUDGET')
    graph=build_graph(source,catalog)
    effects=review_ajax_effects(graph,hooks,observed_targets=observed_targets)
    for round_no in range(1,max_rounds+1):
        patterns=[p for p in _dependency_patterns(graph,effects) if p not in searched]
        if not patterns:break
        if len(patterns)>500:
            patterns=patterns[:500];truncated=True
        searched.update(patterns)
        hits=search_runtime_definition_candidates(repo,commit,patterns)
        pending=sorted(hits-requested); remaining=max(0,max_files-len(requested))
        if len(pending)>remaining:truncated=True
        selected=pending[:remaining]
        rounds.append({'round':round_no,'patterns':len(patterns),'candidate_files':len(pending),'added_files':len(selected)})
        if not selected:break
        extra=inventory(repo,commit,cache_dir=cache_dir,paths=selected)
        requested.update(selected)
        source=merge_focused_inventory(source,extra)
        graph=build_graph(source,catalog)
        effects=review_ajax_effects(graph,hooks,observed_targets=observed_targets)
        if len(requested)>=max_files:break
    remaining_patterns=len(set(_dependency_patterns(graph,effects))-searched)
    if remaining_patterns:truncated=True
    return source,graph,effects,{'initial_files':initial,'requested_files':len(requested),'rounds':rounds,
        'remaining_search_patterns':remaining_patterns,'truncated':truncated,'coverage_complete':False,'authorizing':False}


def focused_review(repo, commit, symbols, cache_dir=None, *, max_rounds=4, max_files=500, observed_targets=(), runtime_stacks=(), runtime_effects=()):
    """Discover exact source candidates on demand; never infer runtime ownership.
    Uses the canonical lexical extractor and shared immutable blob cache.
    """
    import re
    if not re.fullmatch(r'[0-9a-f]{40}',commit):
        raise ValueError('EXACT_COMMIT_REQUIRED')
    if not symbols or any(not isinstance(s,str) or not re.fullmatch(r'[A-Za-z_][A-Za-z0-9_]*',s) for s in symbols):
        raise ValueError('INVALID_FOCUS_SYMBOL')
    stack_roots,stack_review=normalize_runtime_stacks(runtime_stacks,symbols)
    if not isinstance(observed_targets,(list,tuple)):raise ValueError('INVALID_OBSERVED_CALLABLES')
    effect_roots,runtime_effect_review=normalize_runtime_effects(runtime_effects,symbols)
    observed_targets=[*observed_targets,*stack_roots,*effect_roots]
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
    if not isinstance(observed_targets,(list,tuple)) or len(observed_targets)>250:
        raise ValueError('INVALID_OBSERVED_CALLABLES')
    for receipt in observed_targets:
        if not isinstance(receipt,dict) or receipt.get('hook') not in symbols:
            raise ValueError('INVALID_OBSERVED_CALLABLE_SCOPE')
        path=receipt.get('path')
        if not isinstance(path,str) or not re.fullmatch(r'wp-content/(plugins|mu-plugins)/[A-Za-z0-9_./-]+\.php',path) or '..' in path.split('/'):
            raise ValueError('INVALID_OBSERVED_CALLABLE_PATH')
        paths.add(path)
    if not paths:
        return {'contract':'mad4b.architecture.focused-review.v1','source_commit':commit,'matches':matches,
                'state':'NO_SOURCE_CANDIDATES','repository_coverage_complete':False,'transfer_authorized':False}
    source=inventory(repo,commit,cache_dir=cache_dir,paths=sorted(paths))
    catalog=json.loads(subprocess.check_output(['git','-C',str(repo),'show',commit+':'+CATALOG],timeout=30))
    graph=build_graph(source,catalog)
    hooks=sorted({r['hook'] for r in graph.get('ajax_operation_candidates',[]) if r['hook'] in symbols}|{r['hook'] for r in observed_targets})
    effect_review=None;expansion=None
    if hooks:
        source,graph,effect_review,expansion=expand_ajax_dependencies(repo,commit,source,catalog,hooks,cache_dir,max_rounds=max_rounds,max_files=max_files,observed_targets=observed_targets)
    ownership=resolve(graph,{'source_commit':commit,'claims':[]})
    return {'contract':'mad4b.architecture.focused-review.v1','source_commit':commit,
            'matches':matches,'state':'PARTIAL_EVIDENCE' if source['gaps'] else 'FOCUSED_EVIDENCE',
            'inventory':source,'graph':graph,'ajax_effect_review':effect_review,'dependency_expansion':expansion,'runtime_stack_review':stack_review,'runtime_effect_review':reconcile_runtime_effect_candidates(effect_review,runtime_effect_review),'ownership':ownership,'reconciliation':plan_reconciliation(graph,ownership),'grouped_ownership':group_ownership_candidates(graph,ownership),'semantic_ownership':review_semantic_ownership(graph,ownership),'resource_ownership':review_resource_ownership(graph,ownership),'legacy_file_retirement':review_legacy_file_retirement(graph,ownership),
            'repository_coverage_complete':False,'runtime_certified':False,'transfer_authorized':False}

if __name__=='__main__':
    p=argparse.ArgumentParser(); p.add_argument('--repo',required=True,type=Path); p.add_argument('--commit',required=True); p.add_argument('--claims-path'); p.add_argument('--output',required=True,type=Path); p.add_argument('--cache-dir',type=Path)
    p.add_argument('--focus-symbol',action='append'); p.add_argument('--dependency-rounds',type=int,default=4); p.add_argument('--dependency-files',type=int,default=500); p.add_argument('--observed-callables',type=Path); p.add_argument('--runtime-stacks',type=Path); p.add_argument('--runtime-effects',type=Path)
    p.add_argument('--legacy-runtime-observations',type=Path); p.add_argument('--transition-package-evidence',type=Path); p.add_argument('--runtime-policies',type=Path); p.add_argument('--configuration-snapshot',type=Path); p.add_argument('--configuration-identity',type=Path)
    args=p.parse_args()
    if args.transition_package_evidence and not args.legacy_runtime_observations:raise ValueError('LEGACY_RUNTIME_OBSERVATIONS_REQUIRED')
    if bool(args.configuration_snapshot)!=bool(args.configuration_identity) or (args.configuration_snapshot and args.focus_symbol):raise ValueError('FULL_CONFIGURATION_SNAPSHOT_AND_IDENTITY_REQUIRED')
    if (args.observed_callables or args.runtime_stacks or args.runtime_effects) and not args.focus_symbol:raise ValueError('OBSERVED_CALLABLES_REQUIRE_FOCUS')
    if args.focus_symbol:
        if args.claims_path:raise ValueError('FOCUSED_OWNERSHIP_CLAIMS_UNSUPPORTED')
        result=focused_review(args.repo,args.commit,args.focus_symbol,args.cache_dir,max_rounds=args.dependency_rounds,max_files=args.dependency_files,observed_targets=json.loads(args.observed_callables.read_text()) if args.observed_callables else (),runtime_stacks=json.loads(args.runtime_stacks.read_text()) if args.runtime_stacks else (),runtime_effects=json.loads(args.runtime_effects.read_text()) if args.runtime_effects else ())
        if args.runtime_policies:
            if 'graph' not in result:raise ValueError('POLICY_SOURCE_GRAPH_REQUIRED')
            result['runtime_policy_review']=reconcile_runtime_policies(result['graph'],json.loads(args.runtime_policies.read_text()))
        if args.legacy_runtime_observations:
            if 'legacy_file_retirement' not in result:raise ValueError('LEGACY_SOURCE_REVIEW_REQUIRED')
            result['legacy_runtime_correlation']=correlate_legacy_runtime(result['legacy_file_retirement'],json.loads(args.legacy_runtime_observations.read_text()))
            result['unmatched_legacy_source_review']=recover_unmatched_sources(args.repo,args.commit,result['legacy_runtime_correlation'])
            result['declared_transition_observation_review']=review_declared_transition_observations(result['unmatched_legacy_source_review'],json.loads(args.legacy_runtime_observations.read_text()))
            if args.transition_package_evidence:
                evidence=json.loads(args.transition_package_evidence.read_text())
                result['transition_package_evidence']=review_transition_package_evidence(result['declared_transition_observation_review'],evidence['inventories'],evidence['packages'])
        args.output.write_text(json.dumps(result,ensure_ascii=True))
        print(json.dumps({'source_commit':args.commit,'state':result['state'],'matches':result['matches'],'files':len(result.get('inventory',{}).get('files',[])),'cache_hits':result.get('inventory',{}).get('persistent_cache_hits',0),'repository_coverage_complete':False}))
        raise SystemExit(bool(result.get('inventory',{}).get('gaps')))
    result=review(args.repo,args.commit,args.claims_path,args.cache_dir,lambda event: print(json.dumps(event),file=sys.stderr,flush=True))
    if args.runtime_policies:
        result['runtime_policy_review']=reconcile_runtime_policies(result['graph'],json.loads(args.runtime_policies.read_text()))
    if args.legacy_runtime_observations:
        result['legacy_runtime_correlation']=correlate_legacy_runtime(result['legacy_file_retirement'],json.loads(args.legacy_runtime_observations.read_text()))
    if args.legacy_runtime_observations:
        result['unmatched_legacy_source_review']=recover_unmatched_sources(args.repo,args.commit,result['legacy_runtime_correlation'])
    if args.legacy_runtime_observations:
        result['declared_transition_observation_review']=review_declared_transition_observations(result['unmatched_legacy_source_review'],json.loads(args.legacy_runtime_observations.read_text()))
        if args.transition_package_evidence:
            evidence=json.loads(args.transition_package_evidence.read_text())
            result['transition_package_evidence']=review_transition_package_evidence(result['declared_transition_observation_review'],evidence['inventories'],evidence['packages'])
    if args.configuration_snapshot:
        result['configuration_ownership']=review_configuration(result['graph'],json.loads(args.configuration_snapshot.read_text()),json.loads(args.configuration_identity.read_text()))
    args.output.write_text(json.dumps(result,ensure_ascii=True))
    print(json.dumps({'source_commit':args.commit,'files':len(result['inventory']['files']),'gaps':len(result['inventory']['gaps']),'nodes':len(result['graph']['nodes']),'edges':len(result['graph']['edges']),'ownership_findings':len(result['ownership']['findings']),'verdict':result['verdict']}))
    raise SystemExit(bool(result['inventory']['gaps']))
