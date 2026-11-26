"""Immutable review checkpoints for a schema plan; no task lease or dispatch."""
import argparse,json,os,stat
from pathlib import Path
from compare import digest
from database_schema_batch_progress import index
from database_historical_backup import read_receipt

CONTRACT='mad4b.database.schema-review-checkpoint.v1'

def checkpoint(plan,progress,previous=None):
    batches=index(plan)
    if (progress.get('contract')!='mad4b.database.schema-batch-progress-review.v1'
        or progress.get('plan_sha256')!=digest(plan) or progress.get('target')!=plan['target']
        or progress.get('authorizing') is not False or progress.get('mutation_performed') is not False):
        raise ValueError('EXACT_PROGRESS_PLAN_REQUIRED')
    rows={}
    for item in progress['batches']:
        k=item['batch_sha256']
        if k in rows or k not in batches or item['tables']!=batches[k]['tables']:
            raise ValueError('CHECKPOINT_BATCH_SCOPE_MISMATCH')
        state=item['state']; evidence=item['evidence']
        if (not isinstance(evidence,list) or
            state not in ('PENDING_CAPTURE','CAPTURE_EVIDENCE_CONSISTENT','MULTIPLE_CAPTURE_EVIDENCE_REVIEW')
            or (state=='PENDING_CAPTURE' and evidence)
            or (state=='CAPTURE_EVIDENCE_CONSISTENT' and len(evidence)!=1)
            or (state=='MULTIPLE_CAPTURE_EVIDENCE_REVIEW' and len(evidence)<2)):
            raise ValueError('CHECKPOINT_BATCH_STATE_INVALID')
        rows[k]={'state':state,'evidence_sha256':digest(evidence)}
    if set(rows)!=set(batches) or progress['pending_review']!=plan['pending_review']:
        raise ValueError('CHECKPOINT_COVERAGE_MISMATCH')
    prior_sha=None;revision=1
    if previous is not None:
        if (previous.get('contract')!=CONTRACT or previous.get('plan_sha256')!=digest(plan)
            or previous.get('target')!=plan['target'] or previous.get('authorizing') is not False
            or previous.get('mutation_performed') is not False or set(previous.get('batches',{}))!=set(rows)
            or type(previous.get('revision')) is not int or previous['revision']<1):
            raise ValueError('CHECKPOINT_LINEAGE_MISMATCH')
        prior_sha=digest(previous);revision=previous['revision']+1
        # A lost or conflicting historical observation is visible, not silently reused.
    changed=sorted(k for k in rows if previous is None or rows[k]!=previous['batches'][k])
    return {'contract':CONTRACT,'target':plan['target'],'plan_sha256':digest(plan),
            'progress_sha256':digest(progress),'revision':revision,'previous_sha256':prior_sha,
            'batches':rows,'changed_batches':changed,
            'pending_review_sha256':digest(plan['pending_review']),
            'current_schema_reverified':False,'restore_verified':False,
            'execution_resume_authorized':False,'worker_reserved':False,
            'authorizing':False,'mutation_performed':False}

def save(directory,record):
    st=directory.lstat()
    if (not stat.S_ISDIR(st.st_mode) or st.st_uid!=os.geteuid() or st.st_mode&0o077):
        raise ValueError('PRIVATE_CHECKPOINT_DIRECTORY_REQUIRED')
    key=digest(record)
    path=directory/(key+'.json')
    # Content-addressed immutable evidence; do not replace a prior checkpoint.
    payload=json.dumps(record,sort_keys=True,ensure_ascii=False,indent=2).encode()
    try:
        fd=os.open(path,os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW|os.O_WRONLY,0o600)
    except FileExistsError:
        if read_receipt(path)!=record:raise ValueError('CHECKPOINT_CONTENT_CONFLICT')
        return path
    with os.fdopen(fd,'wb') as f:
        f.write(payload);f.flush();os.fsync(f.fileno())
    dirfd=os.open(directory,os.O_DIRECTORY|os.O_RDONLY|os.O_NOFOLLOW)
    try:os.fsync(dirfd)
    finally:os.close(dirfd)
    if read_receipt(path)!=record:raise ValueError('CHECKPOINT_READBACK_MISMATCH')
    return path

def main():
    p=argparse.ArgumentParser()
    p.add_argument('--plan',type=Path,required=True);p.add_argument('--progress',type=Path,required=True)
    p.add_argument('--previous',type=Path);p.add_argument('--destination',type=Path,required=True)
    p.add_argument('--chunked',action='store_true');a=p.parse_args()
    if not a.destination.resolve().is_relative_to(Path('/opt/mad4b-company-provisioning/reports')):
        raise ValueError('PRIVATE_REPORT_ROOT_REQUIRED')
    from database_review_document import ROOT,read as read_document,write as write_document
    def input_record(path):
        record=read_receipt(path)
        return read_document(path) if record.get('contract')==ROOT else record
    r=checkpoint(input_record(a.plan),input_record(a.progress),input_record(a.previous) if a.previous else None)
    path=write_document(a.destination,r) if a.chunked else save(a.destination,r)
    print(json.dumps({'checkpoint_sha256':digest(r),'revision':r['revision'],'changed_batches':len(r['changed_batches']),
                      'path':str(path),'authorizing':False,'mutation_performed':False}))
if __name__=='__main__':main()
