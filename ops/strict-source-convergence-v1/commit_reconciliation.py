"""Read-only reconciliation of archived local development history."""
import argparse
from collections import Counter, defaultdict
import json
from pathlib import Path
import subprocess

def git(repo, *args):
    return subprocess.check_output(['git','-C',str(repo),*args], timeout=60)

def oid(repo, ref):
    return git(repo,'rev-parse','--verify',ref+'^{commit}').decode().strip()

def tree(repo, ref):
    result = {}
    for entry in git(repo,'ls-tree','-rz',ref).split(b'\0'):
        if entry:
            meta,path = entry.split(b'\t',1)
            mode,kind,blob = meta.decode().split()
            result[path.decode('utf-8','surrogateescape')] = (mode,kind,blob)
    return result

def evidence_only(path):
    return path.startswith(('review/','ops/local-source-mcp-reconciliation-20261124/')) or '/snapshot/' in path

def identity(value):
    return dict(zip(('mode','kind','oid'),value)) if value else None

def changed_paths(repo, parent, commit):
    return [x.decode('utf-8','surrogateescape') for x in
            git(repo,'diff-tree','-r','--no-renames','--no-commit-id','--name-only','-z',parent,commit).split(b'\0') if x]

def inspect(repo, base_ref, archive_ref, target_ref):
    base,source,target = [oid(repo,r) for r in (base_ref,archive_ref,target_ref)]
    git(repo,'merge-base','--is-ancestor',base,source)
    initial,legacy,current = [tree(repo,r) for r in (base,source,target)]
    reverse = defaultdict(list)
    for path,entry in current.items():
        if not evidence_only(path): reverse[entry].append(path)
    paths = {}
    for path in sorted(initial.keys() | legacy.keys()):
        old,wanted,actual = initial.get(path),legacy.get(path),current.get(path)
        if old == wanted: continue
        alternatives = sorted(p for p in reverse.get(wanted,[]) if p != path)
        if actual == wanted:
            state = 'EXACT_DELETION' if wanted is None else 'EXACT_EVIDENCE_PATH' if evidence_only(path) else 'EXACT_ACTIVE_PATH'
        elif alternatives and not evidence_only(path):
            state = 'MOVED_EXACT_REVIEW_REQUIRED'
        elif actual == old:
            state = 'RECOVER_REQUIRED'
        else:
            state = 'CONFLICT_REVIEW_REQUIRED'
        paths[path] = {'state':state,'base':identity(old),'legacy':identity(wanted),'target':identity(actual),
                       'exact_alternatives':alternatives,'last_legacy_commit':None}
    rows=[]
    history=git(repo,'rev-list','--reverse','--topo-order','--parents',base+'..'+source).decode().splitlines()
    for line in history:
        commit,*parents=line.split()
        changes=changed_paths(repo,parents[0],commit) if parents else []
        endpoint=tree(repo,commit)
        details=[]
        for path in changes:
            value=endpoint.get(path)
            final=legacy.get(path)
            actual=current.get(path)
            final_state=paths.get(path,{}).get('state','NO_NET_LEGACY_DELTA')
            if path in paths:paths[path]['last_legacy_commit']=commit
            details.append({'path':path,'commit_entry':identity(value),'target_entry':identity(actual),
                            'legacy_final_entry':identity(final),'matches_target':value==actual,
                            'changed_again_in_legacy':value!=final,'final_state':final_state})
        states={p['final_state'] for p in details}
        if len(parents)!=1 or not details: state='HISTORY_REVIEW_REQUIRED'
        elif 'RECOVER_REQUIRED' in states: state='RECOVER_REQUIRED'
        elif 'CONFLICT_REVIEW_REQUIRED' in states: state='CONFLICT'
        elif 'MOVED_EXACT_REVIEW_REQUIRED' in states: state='MOVED_REVIEW_REQUIRED'
        elif all(p['matches_target'] for p in details): state='EXACT_ENDPOINT'
        else: state='LEGACY_SUCCESSOR_REVIEW_REQUIRED'
        rows.append({'commit':commit,'parents':parents,'subject':git(repo,'show','-s','--format=%s',commit).decode('utf-8','replace').strip(),
                     'state':state,'semantic_disposition':None,'paths':details})
    # Ref movement invalidates the observation, not the immutable comparison.
    if any(oid(repo,ref)!=expected for ref,expected in ((base_ref,base),(archive_ref,source),(target_ref,target))):
        raise RuntimeError('source_or_target_ref_moved_retry')
    return {'contract':'mad4b.commit-reconciliation-observation.v1','base':base,'archive_head':source,
            'target_head':target,'archive_ref':archive_ref,'target_ref':target_ref,
            'commit_count':len(rows),'net_path_count':len(paths),
            'commit_states':dict(Counter(r['state'] for r in rows)),
            'path_states':dict(Counter(r['state'] for r in paths.values())),
            'commits':rows,'net_paths':paths,'semantic_review_complete':False,
            'authorizing':False,'retirement_authorized':False}

DISPOSITIONS = {'INTEGRATED','FUNCTIONALLY_EQUIVALENT','SUPERSEDED','RETIRED','RECOVER_REQUIRED','CONFLICT'}

def attach_review_records(repo, observation, records):
    """Project recorded decisions; never infer functional proof from a label."""
    if not isinstance(records,dict) or records.get('contract')!='mad4b.commit-reconciliation-review.v1':
        raise ValueError('invalid_review_contract')
    if records.get('archive_head')!=observation['archive_head']:
        raise ValueError('review_archive_head_mismatch')
    decisions=records.get('decisions')
    if not isinstance(decisions,dict):raise ValueError('invalid_review_decisions')
    known={row['commit']:row for row in observation['commits']}
    if set(decisions)-set(known):raise ValueError('unknown_review_commit')
    target=tree(repo,observation['target_head'])
    for sha,record in decisions.items():
        row=known[sha]
        if not isinstance(record,dict) or record.get('disposition') not in DISPOSITIONS:
            raise ValueError('invalid_review_disposition:'+sha)
        if not isinstance(record.get('rationale'),str) or not record['rationale'].strip():
            raise ValueError('missing_review_rationale:'+sha)
        bindings=record.get('target_paths')
        evidence=record.get('evidence_paths')
        if not isinstance(bindings,dict) or not isinstance(evidence,dict) or not evidence:
            raise ValueError('missing_review_bindings:'+sha)
        if not {p['path'] for p in row['paths']}<=set(bindings):
            raise ValueError('incomplete_review_path_coverage:'+sha)
        if any(bindings[k]!=evidence[k] for k in set(bindings)&set(evidence)):
            raise ValueError('conflicting_review_binding:'+sha)
        if any(v is None for v in evidence.values()):
            raise ValueError('missing_evidence_blob:'+sha)
        if any(identity(target.get(path))!=expected for path,expected in (bindings|evidence).items()):
            row['review_record_state']='STALE_TARGET_BINDING'
            continue
        # Review artifacts are assertions, not automatically verified test execution.
        row['review_record_state']='RECORDED_BOUND_REVIEW'
        row['semantic_disposition']=record['disposition']
        row['review_rationale']=record['rationale']
        row['review_evidence_paths']=sorted(evidence)
    # Evidence-only endpoint preservation is a separate observation, not a
    # semantic review record. Never infer execution or deployment from it.
    for row in known.values():
        row['evidence_preservation_state'] = (
            'EXACT_REVIEW_ARTIFACTS_PRESERVED' if row['paths']
            and all(evidence_only(p['path']) and p['matches_target']
                    and p['commit_entry'] is not None for p in row['paths'])
            else 'NOT_EVIDENCE_ONLY_EXACT')
    observation['evidence_preservation_states']=dict(Counter(row['evidence_preservation_state'] for row in known.values()))
    observation['review_record_states']=dict(Counter(row.get('review_record_state','UNREVIEWED') for row in known.values()))
    observation['semantic_queue']=semantic_queue(observation)
    return observation

def semantic_queue(observation):
    """Group open work by shared non-evidence paths. Never assign a disposition."""
    closed={'INTEGRATED','FUNCTIONALLY_EQUIVALENT','SUPERSEDED','RETIRED'}
    def resolved(row):
        return row.get('review_record_state')=='RECORDED_BOUND_REVIEW' and row.get('semantic_disposition') in closed
    pending=[row for row in observation['commits'] if not resolved(row)
             and row.get('evidence_preservation_state')!='EXACT_REVIEW_ARTIFACTS_PRESERVED']
    by_path=defaultdict(set)
    open_rows={row['commit']:row for row in pending}
    for row in pending:
        for p in row['paths']:
            if not evidence_only(p['path']):by_path[p['path']].add(row['commit'])
    groups=[]
    unseen=set(open_rows)
    while unseen:
        stack=[min(unseen)];members=set();paths=set()
        while stack:
            sha=stack.pop()
            if sha in members:continue
            members.add(sha);unseen.discard(sha)
            for p in open_rows[sha]['paths']:
                path=p['path'];paths.add(path)
                stack.extend(by_path.get(path,set())-members)
        groups.append({'commits':sorted(members),'paths':sorted(paths),
                       'conflicting_paths':sorted(k for k in paths if observation['net_paths'].get(k,{}).get('state')=='CONFLICT_REVIEW_REQUIRED'),
                       'stale_review_count':sum(open_rows[k].get('review_record_state')=='STALE_TARGET_BINDING' for k in members)})
    conflict_paths={k for k,v in observation['net_paths'].items() if v['state']=='CONFLICT_REVIEW_REQUIRED'}
    reviewed_paths={p['path'] for row in observation['commits'] if resolved(row) for p in row['paths']}
    # A divergence is covered only if all touching commits are resolved,
    # not merely if one of several historical changes was reviewed.
    unresolved_paths={p['path'] for row in observation['commits'] if not resolved(row) for p in row['paths']}
    covered=conflict_paths & reviewed_paths - unresolved_paths
    return {'groups':sorted(groups,key=lambda g:(-len(g['commits']),g['commits'])),
            'pending_commit_count':len(pending),
            'record_covered_divergences':sorted(covered),
            'unresolved_divergences':sorted(conflict_paths-covered),
            'authorizing':False,'retirement_authorized':False}

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('--repo',required=True)
    parser.add_argument('--policy',default=str(Path(__file__).with_name('repository-policy.json')))
    parser.add_argument('--reviews',help='Optional explicit review records bound to target file identities')
    args=parser.parse_args()
    policy=json.loads(Path(args.policy).read_text())
    common=git(args.repo,'rev-parse','--path-format=absolute','--git-common-dir').decode().strip()
    if Path(common).resolve(strict=True)!=Path(policy['canonical_git_common_dir']).resolve(strict=True):
        raise RuntimeError('noncanonical_repository')
    migration=policy['legacy_reconciliation']
    result=inspect(args.repo,migration['base_commit'],migration['archive_main_ref'],policy['integration_ref'])
    if args.reviews:result=attach_review_records(args.repo,result,json.loads(Path(args.reviews).read_text()))
    print(json.dumps(result,indent=2,ensure_ascii=True))

if __name__=='__main__':
    main()
