#!/usr/bin/env python3
"""Normalize existing Original service observations, without dispatch or WP bootstrap."""
import json, os, stat, subprocess, sys, time
from datetime import datetime
from pathlib import Path
sys.path.insert(0,'/opt/mad4b-company-transport')
from diagnostic_execution_contract import envelope
R=Path('/opt/mad4b-company-provisioning/reports')

def report(name,contract):
    p=R/name; fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW)
    with os.fdopen(fd,'rb') as f:
        st=os.fstat(f.fileno())
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022 or st.st_size>1024*1024:raise ValueError('UNTRUSTED_ORIGINAL_REPORT')
        d=json.load(f)
    if d.get('contract')!=contract:raise ValueError('ORIGINAL_REPORT_CONTRACT_MISMATCH')
    return d

def age(d,now):
    return max(0,int(now-datetime.fromisoformat(d['observed_utc']).timestamp()))

def original305(now):
    unit='mad4b-original305-observer.service'
    p=subprocess.run(['journalctl','-b','-u',unit,'-n','60','-o','json','--no-pager'],capture_output=True,text=True,timeout=10,check=True)
    for line in reversed(p.stdout.splitlines()):
        x=json.loads(line)
        if x.get('_SYSTEMD_UNIT')!=unit:continue
        try:d=json.loads(x['MESSAGE'])
        except (KeyError,TypeError,ValueError):continue
        if d.get('state')!='ORIGINAL305_OBSERVER_PUBLISHED':continue
        elapsed=max(0,int(now-d['observation_epoch'])); fresh=elapsed<=900
        state=d['readiness_state']; ready=state=='SIGNED_HOST_READINESS_ACCEPTED' and fresh
        e=envelope(operation='original305_incident_observation',target='tours-central:staging',environment='staging',transport='original_host_observer',phase='incident_review',state=state,checks={'observation_fresh':fresh,'signed_readiness_observed':ready},blockers=([state] if not ready else [])+(['OBSERVATION_STALE'] if not fresh else []));e['evidence_age_seconds']=elapsed;return e
    raise ValueError('ORIGINAL305_OBSERVATION_UNAVAILABLE')

def guards(d,now):
    if d.get('read_only') is not True or d.get('source_release_apply_executed_by_observer') is not False:raise ValueError('GUARD_OBSERVATION_INVALID')
    elapsed=age(d,now);out=[]
    for row in d['guards']:
        fresh=elapsed<=3600;match=row['state']=='PASS_ALREADY_CURRENT' and row['safe_observe_only'] is True
        e=envelope(operation=row['guard'].removesuffix('.py'),target='tours-central:staging',environment='staging',transport='original_release_guard',phase='source_parity',state=row['state'],checks={'observation_fresh':fresh,'source_matches_pinned_reference':match},blockers=([row.get('reason') or row['state']] if not match else [])+(['OBSERVATION_STALE'] if not fresh else []));e['evidence_age_seconds']=elapsed;out.append(e)
    return out

def lifecycle(d,now):
    if d.get('historic_313_never_grants_new_write') is not True:raise ValueError('LIFECYCLE_CONTRACT_INVALID')
    elapsed=age(d,now);out=[]
    for row in d['scopes']:
        for operation,v in row['operations'].items():
            # Report is an observation, not a lease: never infer present authority from its age.
            fresh=elapsed<=300;ready=v['current_312_ready'] is True;historic=v['historic_original_313_verified'] is True
            blockers=[]
            if not fresh:blockers.append('OBSERVATION_STALE')
            if not ready:blockers.append(row['cycle'].get('reason') or 'ORIGINAL312_NOT_READY')
            if not historic:blockers.append(v.get('historic_313_status') or 'ORIGINAL313_HISTORY_UNVERIFIED')
            e=envelope(operation=operation,target=row['company_code']+':'+row['environment'],environment=row['environment'],transport='original_registry_lifecycle',phase='scope_observation',state=v['preflight_state'],checks={'observation_fresh':fresh,'original312_ready_at_observation':ready,'historic_original313_verified':historic},blockers=blockers);e['evidence_age_seconds']=elapsed;out.append(e)
    return out

def continuity(d,now):
    target=d['scope'];elapsed=age(d,now);fresh=elapsed<=3600;ok=d['status']=='PASS';e=envelope(operation='original328_continuity',target=target,environment=target.rsplit(':',1)[-1],transport='original_continuity_observer',phase='lifecycle',state=d['status'],checks={'observation_fresh':fresh,'continuity_match_observed':ok,'independent313_certified_at_observation':d['independent_313_certified'] is True},blockers=([d.get('error') or d['status']] if not ok else [])+(['OBSERVATION_STALE'] if not fresh else []));e['evidence_age_seconds']=elapsed;return e

def run(now=None):
    now=time.time() if now is None else now
    entries=[];errors=[]
    readers=[('original305',lambda:[original305(now)]),('original_guards',lambda:guards(report('original-source-guard-matrix-current.json','mad4b.original-guard-source-matrix.v1'),now)),('original312_313',lambda:lifecycle(report('original312-313-company-lifecycle-current.json','mad4b.original312-313.registry-lifecycle-coverage.v1'),now)),('original328',lambda:[continuity(report('original-328-continuity-current.json','mad4b.original-328-327-continuity.v1'),now)])]
    for name,fn in readers:
        try:entries.extend(fn())
        except (OSError,ValueError,KeyError,TypeError,subprocess.SubprocessError) as exc:errors.append({'source':name,'state':'UNAVAILABLE','error_type':type(exc).__name__})
    from registry_transition_observation import observe
    return {'registry_transition':observe(),'contract':'mad4b.original-execution-observations.v1','observed_epoch':int(now),'observations':entries,'unavailable_sources':errors,'new_wpcli_processes':0,'observation_only':True,'write_authorized':False,'independent_receipt_issued':False}
if __name__=='__main__':print(json.dumps(run(),indent=2))
