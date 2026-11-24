#!/usr/bin/env python3
"""Offline reconciliation worklist. Never changes admission or deploys files."""
import argparse, collections, hashlib, json, pathlib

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

def main():
    p=argparse.ArgumentParser();p.add_argument('--receipt',type=pathlib.Path,required=True);p.add_argument('--history',type=pathlib.Path,required=True);p.add_argument('--peer-inventory',type=pathlib.Path,required=True);p.add_argument('--output',type=pathlib.Path,required=True);a=p.parse_args();report=build(*(json.loads(f.read_text()) for f in (a.receipt,a.history,a.peer_inventory)));a.output.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps({k:v for k,v in report.items() if k!='rows'}))
if __name__=='__main__':main()
