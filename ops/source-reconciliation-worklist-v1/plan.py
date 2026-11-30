#!/usr/bin/env python3
"""Offline reconciliation worklist. Never changes admission or deploys files."""
import argparse, collections, hashlib, json, pathlib, re

def build(receipt, history, peer):
    source=receipt['source']; target=receipt['targets']['toursdev']; delta=target['reconciliation']['reconciliation_actions']; idx={r['path']:r for r in history['rows']}; rows=[]
    for row in delta:
        p=row['path']; live=row['target_sha256']; selected=row['selected_sha256']; other=peer.get(p); historical=idx.get(p,{})
        matches=historical.get('matches',[]) if historical.get('target_sha256')==live and live is not None else []
        if row['difference']=='not_installed_on_target': lane='review_new_source_component'
        elif row['difference']=='different_contents': lane='semantic_merge_preserve_successor'
        elif matches and live==other: lane='shared_source_recovery_review'
        elif matches: lane='site_overlay_provenance_review'
        else: lane='recover_untracked_source_provenance'
        rows.append({'path':p,'difference':row['difference'],'category':row['category'],'selected_sha256':selected,'target_sha256':live,'peer_sha256':other,'peer_relation':'same' if live is not None and live==other else ('absent' if other is None else 'different'),'historical_ref_matches':len(matches),'historical_example':matches[0] if matches else None,'lane':lane,'disposition':'OPEN','required_evidence':['exact_source_identity','dependency_review','behavioral_regression','target_scope_review']})
    if len({r['path'] for r in rows})!=len(rows):raise ValueError('duplicate reconciliation path')
    if len(rows)!=target['reconciliation']['reconciliation_delta_count']:raise ValueError('incomplete input')
    return {'contract':'mad4b.source-reconciliation-worklist.v1','source_sha':source['immutable_git_sha'],'target_inventory_sha256':target['site_inventory_sha256'],'original_reconciliation_plan_sha256':target['reconciliation']['reconciliation_plan_sha256'],'peer_inventory_sha256':hashlib.sha256(''.join(f'{p}\0{v}\n' for p,v in sorted(peer.items())).encode()).hexdigest(),'original_conflicts':len(rows),'open_conflicts':len(rows),'lane_counts':dict(collections.Counter(r['lane'] for r in rows)),'scope_counts':dict(collections.Counter(r['path'].split('/')[0] for r in rows)),'rows':rows,'authorizing':False,'certification_performed':False,'release_admission_changed':False,'deployment_performed':False}

def canonical_digest(value):
    return hashlib.sha256((json.dumps(value,sort_keys=True,ensure_ascii=False,separators=(',',':'))+'\n').encode()).hexdigest()

def build_fleet(receipt):
    """One review per exact delta; retain every original target obligation."""
    head=receipt.get('source',{}).get('immutable_git_sha')
    flags=receipt.get('preflight',{})
    if (receipt.get('contract')!='mad4b.release-source-reconciliation-preflight.v1'
        or not isinstance(head,str) or not re.fullmatch('[a-f0-9]{40}',head)
        or any(flags.get(k) is not False for k in ('automatic_deployment','automatic_merge','mutations_performed','grants_modified','eligible_for_release_approval'))):
        raise ValueError('original advisory receipt required')
    targets=receipt.get('targets')
    if not isinstance(targets,dict) or not targets:raise ValueError('target inventory required')
    groups={};bindings={};total=0
    for target,doc in sorted(targets.items()):
        review=doc['reconciliation'];rows=review['reconciliation_actions']
        if (len(rows)!=review['reconciliation_delta_count']
            or canonical_digest(rows)!=review['reconciliation_plan_sha256']
            or len({r['path'] for r in rows})!=len(rows)):
            raise ValueError('original delta integrity mismatch')
        bindings[target]={'inventory_sha256':doc['site_inventory_sha256'],'plan_sha256':review['reconciliation_plan_sha256'],'open_conflicts':len(rows)}
        total+=len(rows)
        for row in rows:
            if row.get('automatically_reconciled') is not False or row.get('default_action')!='PRESERVE_TARGET_AND_REVIEW':
                raise ValueError('original disposition changed')
            key=canonical_digest(row)
            group=groups.setdefault(key,{'delta':row,'targets':[],'disposition':'OPEN',
                'required_evidence':['exact_source_identity','dependency_review','behavioral_regression','target_scope_review']})
            if group['delta']!=row:raise ValueError('delta identity collision')
            group['targets'].append(target)
    rows=[{'review_key':k,**v} for k,v in sorted(groups.items())]
    assert sum(len(r['targets']) for r in rows)==total
    return {'contract':'mad4b.source-reconciliation-fleet-worklist.v1','source_sha':head,
        'target_bindings':bindings,'original_conflicts':total,'open_conflicts':total,
        'review_groups':len(rows),'shared_groups':sum(len(r['targets'])>1 for r in rows),
        'lane_counts':dict(collections.Counter(r['delta']['difference'] for r in rows)),
        'rows':rows,'authorizing':False,'certification_performed':False,
        'release_admission_changed':False,'deployment_performed':False}

def main():
    p=argparse.ArgumentParser();p.add_argument('--receipt',type=pathlib.Path,required=True);p.add_argument('--history',type=pathlib.Path);p.add_argument('--peer-inventory',type=pathlib.Path);p.add_argument('--fleet',action='store_true');p.add_argument('--storage-review',type=pathlib.Path);p.add_argument('--output',type=pathlib.Path,required=True);a=p.parse_args()
    if a.fleet:
        if a.history or a.peer_inventory:p.error('fleet mode uses original target-bound deltas only')
        raw=a.receipt.read_bytes();report=build_fleet(json.loads(raw))
        if a.storage_review:
            from storage_contract import attach
            attach(report,json.loads(a.storage_review.read_text()),hashlib.sha256(raw).hexdigest())
    else:
        if a.storage_review:p.error('storage review requires fleet mode')
        if not a.history or not a.peer_inventory:p.error('history and peer inventory required')
        report=build(*(json.loads(f.read_text()) for f in (a.receipt,a.history,a.peer_inventory)))
    a.output.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps({k:v for k,v in report.items() if k!='rows'}))
if __name__=='__main__':main()
