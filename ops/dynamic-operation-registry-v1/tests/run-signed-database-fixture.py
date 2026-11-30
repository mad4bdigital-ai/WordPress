#!/usr/bin/env python3
"""Fixed synthetic acceptance only: real isolated backup, replayed test authority.

No caller arguments, live registry, WordPress site or production signing key.
"""
import base64,importlib.util,json,math,os,sys,tempfile
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parent))
import test_database_admission as fixture
import registry as r
import database_admission as a
import database_independent_evidence as e
import database_finalization_review as finalization
from compare import digest
from database_transactional_backup_plan import plan
from database_transactional_readiness import review
from database_restore_scope_review import split_fixture
from database_independent_restore_review import parse
from database_fixture_fence_timing import split_timing
from database_historical_backup import inspect_artifact

LAB=Path(__file__).resolve().parents[2]/'company-reconcile/resource-inventory-v1/tests/run-database-backup-fixture.py'

def signed_fixture(directory):
    spec=importlib.util.spec_from_file_location('backup_lab',LAB)
    lab=importlib.util.module_from_spec(spec);spec.loader.exec_module(lab)
    result=lab.run_fixture(directory,timed=True)
    timing=json.loads((directory/'fence-timing.json').read_text())
    cleaned,events=split_timing((directory/'capture.log').read_bytes(),timing['capture_runtime_seconds'])
    cap,source=split_fixture(cleaned)
    res,restored=split_fixture((directory/'restore.log').read_bytes())
    parsed=parse(cap,True);parse(res,False)
    artifact_path=directory/lab.ARTIFACT
    artifact=inspect_artifact(artifact_path)
    f=fixture.NativeDatabaseAdmission();f.setUp()
    try:
        f.pin()
        f.t['database_container_id']=result['capture_container_id']
        # A fixed synthetic schema projection is not a live WP census.
        rows={}
        for name,row in source.items():
            rows[name]={'table':{'TABLE_TYPE':'BASE TABLE','ENGINE':'InnoDB','fixture_schema_sha256':row['schema_sha256']},
                        'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'constraints':[],
                        'keys':[{'reference_scope':'same_site_prefix','reference_table':'parent'}] if name=='child' else []}
        before={'contract':'mad4b.database.structural-census.v1',**f.i,'enrolled':True,'read_only':True,
                'authorizing':False,'complete_schema_verified':False,'tables':rows}
        after=json.loads(json.dumps(before))
        reviewed=plan(f.i,f.t,review(f.i,before),sorted(rows),20)
        wp=f.endpoint()
        f.plan=a.execution_plan(reviewed,f.t,wordpress=wp)
        f.job.update(plan_sha256=f.plan['plan_sha256'],command_sha256=f.idx.command_sha256(r.BACKUP_OPERATION,f.plan['plan_sha256']),
                     target_sha256=reviewed['target_sha256'],instance_key=reviewed['instance_key'])
        # The fixture authority timeline is replayed, not a real pre-capture admission.
        start=1000
        end=start+math.ceil(timing['capture_runtime_seconds'])
        observed=end+math.ceil(timing['restore_runtime_seconds'])
        claim=a.claimed(f.idx,f.plan,f.job,f.pending,f.t,wordpress=wp,now=start)
        def sign(body,key,contract):
            return {**body,'signature':base64.b64encode(key.sign((contract+'\n').encode()+r.canonical(body))).decode()}
        body={k:v for k,v in claim.items() if k not in ('contract','state','original_312_verified','execution_authorized')}
        body.update(contract=a.PROOF,issuer='mad4b-original312-native-database',issued_epoch=990,expires_epoch=1200)
        p312=sign(body,f.signer,a.PROOF)
        manifest_hash=digest(source)
        receipt={'contract':'mad4b.database.transactional-capture-evidence.v1','target':f.i,
                 'before_sha256':digest(before),'after_sha256':digest(after),'tables':sorted(rows),
                 'single_transaction_declared':True,'dump_exit_code':0,'artifact_sha256':artifact['artifact_sha256'],
                 'artifact_bytes':artifact['compressed_bytes'],'authorizing':False,'plan_sha256':digest(reviewed),
                 'instance_key':reviewed['instance_key'],'table_manifest_sha256':manifest_hash}
        for row in events:row.update(plan_sha256=digest(reviewed),instance_key=reviewed['instance_key'])
        events[2].update(capture_receipt_sha256=digest(receipt),artifact_sha256=artifact['artifact_sha256'])
        record={'contract':'mad4b.database.declared-restore-record.v1','plan_sha256':digest(reviewed),
                'capture_receipt_sha256':digest(receipt),'artifact_sha256':artifact['artifact_sha256'],
                'source_instance_id':result['capture_container_id'],'restore_instance_id':result['restore_container_id'],
                'table_manifest_sha256':manifest_hash,'authorizing':False}
        args=(f.idx,f.plan,f.job,f.pending,f.t,wp,p312)
        obs=dict(capture_started=start,capture_finished=end,restore_observed=observed,before=before,after=after,
                 receipt=receipt,artifact_path=artifact_path,events=events,source=source,restored=restored,record=record)
        body=e.binding(*args,**obs);body.update(issued_epoch=observed+1,expires_epoch=observed+100)
        p313=sign(body,f.fx.fx.verifier_key,e.CONTRACT)
        verified=e.verify(*args,p313,now=observed+2,**obs)
        if (body['row_count']!=result['row_count'] or body['table_count']!=result['table_count']
            or not verified['original313_signature_verified']):
            raise ValueError('SIGNED_FIXTURE_EVIDENCE_MISMATCH')
        handoff=finalization.prepare(*args,p313,now=observed+2,**obs)
        pending={'contract':finalization.SNAPSHOT,**{k:handoff[k] for k in
                 ('job_id','operation','job_type','target_scope','command_format')},
                 'pending_handoff_sha256':handoff['handoff_sha256'],'finished_handoff_sha256':None}
        review_pending=finalization.review_projection(handoff,pending)
        pending['finished_handoff_sha256']=handoff['handoff_sha256']
        review_finished=finalization.review_projection(handoff,pending)
        if (review_pending['state']!='MATCHED_PENDING_REQUIRES_ORIGINAL_FINALIZER'
            or review_finished['state']!='MATCHED_FINISH_REQUIRES_ORIGINAL_READBACK'
            or review_finished['original_313_certified'] is not False):
            raise ValueError('FIXTURE_FINALIZATION_REVIEW_MISMATCH')
        report={'contract':'mad4b.database.signed-isolated-fixture-acceptance.v1','state':'PASS',
                'synthetic_only':True,'ephemeral_fixture_keys_only':True,'authority_timeline_replayed':True,
                'wordpress_endpoint_and_schema_projection_synthetic':True,
                'measured_fence_seconds':events[-1]['elapsed_seconds'],
                'capture_runtime_seconds':timing['capture_runtime_seconds'],
                'restore_runtime_seconds':timing['restore_runtime_seconds'],
                'row_count':body['row_count'],'table_count':body['table_count'],
                'artifact_sha256':body['artifact_sha256'],'distinct_fixture_instances':record['source_instance_id']!=record['restore_instance_id'],
                'fixture_312_signature_verified':verified['original312_signature_verified'],
                'fixture_313_signature_verified':verified['original313_signature_verified'],
                'fixture_finalization_handoff_sha256':handoff['handoff_sha256'],
                'synthetic_central_pending_comparison':review_pending['state'],
                'synthetic_central_finished_comparison':review_finished['state'],
                'original_313_certified':False,'central_receipt_created':False,
                'live_provider_enrolled':False,'execution_authorized':False,'live_restore_verified':False}
        with (directory/'signed-result.json').open('x') as out:
            json.dump(report,out,sort_keys=True,indent=2)
        return report
    finally:f.doCleanups()

if __name__=='__main__':
    if len(sys.argv)!=1:raise SystemExit('No caller-controlled arguments accepted')
    os.umask(0o077)
    directory=Path(tempfile.mkdtemp(prefix='mad4b-signed-fixture-',dir='/var/tmp'))
    print('FIXTURE_REPORT='+str(directory),flush=True)
    print(json.dumps(signed_fixture(directory),sort_keys=True))
