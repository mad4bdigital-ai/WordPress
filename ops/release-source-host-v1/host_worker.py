#!/usr/bin/env python3
"""Authorized host worker. Reads admin source requests; reconciles, then optionally signs.

No untrusted request can select the execution command, repository or site root.
Every signed receipt is still nonauthorizing and expires in at most 15 minutes.
"""
from __future__ import annotations
import argparse
import base64
import datetime as dt
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import stat
import tempfile
import time

import source_preflight as pre

HOST_CONFIG=Path('/opt/mad4b-company-provisioning/config/release-source-host-config.json')
ROOT=Path('/opt/mad4b-company-provisioning')
PRIVATE=ROOT/'secrets/release-source-preflight-rsa3072-private.pem'
CONTAINERS={
    'toursdev':'php-wkgtkzta35wkkgouwt6ruljc',
    'wayfa':'php-guxhp9y6vgh7oouuw8plxrlr',
}
ARTIFACT_REL='wp-content/mu-plugins/mad4b-source-preflight'

class WorkerBlocked(Exception):
    pass

def run(argv,timeout=90):
    result=subprocess.run(argv,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout,check=False)
    if result.returncode:
        raise WorkerBlocked('command_failed:'+argv[0]+':'+str(result.returncode))
    return result.stdout

def request_for(container):
    php=("$r=get_option('mad4b_release_source_request_v1',array());"
         "$p=class_exists('MAD4B_SCP_Site_Profile')?MAD4B_SCP_Site_Profile::status():array();"
         "echo 'REQUEST='.wp_json_encode(array('request'=>$r,'site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),"
         "'profile_digest'=>MAD4B_SCP_Site_Profile::profile_digest(),'origin'=>untrailingslashit(home_url()),"
         "'enrolled'=>MAD4B_SCP_Site_Profile::origin_enrolled(),'profile_environment'=>MAD4B_SCP_Site_Profile::current_environment()),JSON_UNESCAPED_SLASHES).chr(10);")
    out=run(['docker','exec',container,'wp','eval',php,'--allow-root'],timeout=35).decode()
    lines=[line[len('REQUEST='):] for line in out.splitlines() if line.startswith('REQUEST=')]
    if len(lines)!=1:raise WorkerBlocked('wp_source_request_unavailable')
    data=json.loads(lines[0]);req=data.get('request')
    if not isinstance(req,dict) or req.get('contract')!='mad4b.release-source-request.v1':
        return None
    if data.get('enrolled') is not True or data.get('site_uuid')!=req.get('site_uuid') or data.get('profile_digest')!=req.get('profile_digest'):
        raise WorkerBlocked('source_request_site_identity_mismatch')
    if req.get('authorizing') is not False or not isinstance(req.get('requested_at'),int):
        raise WorkerBlocked('source_request_contract_mismatch')
    if req['requested_at']>int(time.time())+40:
        raise WorkerBlocked('source_request_from_future')
    kind=req.get('type');ref=req.get('reference')
    if kind not in pre.SOURCE_KINDS or not isinstance(ref,str):
        raise WorkerBlocked('unknown_source_request')
    if kind == 'local_integration':
        pre.local_reference(ref)
    elif kind == 'github_candidate':
        pre.branch_name(ref)
    elif ref!='':
        raise WorkerBlocked('unexpected_source_reference')
    return data

def publish(container,base,data,name):
    tmpdir=Path(tempfile.mkdtemp(prefix='mad4b-preflight-publish-'))
    try:
        f=tmpdir/name
        f.write_bytes(pre.canonical(data))
        f.chmod(0o600)
        run(['docker','exec','-u','root',container,'mkdir','-p','/var/www/html/'+ARTIFACT_REL],timeout=12)
        run(['docker','cp',str(f),container+':/var/www/html/'+ARTIFACT_REL+'/'+name+'.new'],timeout=16)
        run(['docker','exec','-u','root',container,'chmod','0644','/var/www/html/'+ARTIFACT_REL+'/'+name+'.new'],timeout=12)
        run(['docker','exec','-u','root',container,'mv','-f','/var/www/html/'+ARTIFACT_REL+'/'+name+'.new',
             '/var/www/html/'+ARTIFACT_REL+'/'+name],timeout=12)
    finally:
        for p in tmpdir.iterdir():p.unlink()
        tmpdir.rmdir()

def remove_attestation(container):
    run(['docker','exec','-u','root',container,'rm','-f','/var/www/html/'+ARTIFACT_REL+'/attestation.json'],timeout=12)

def attest(report,site,request,site_data,config,key):
    # Historical pins are comparison-only; never sign or promote them.
    if request.get('type')=='local_integration' and '@' in request.get('reference',''):
        return None
    status=report.get('preflight',{})
    source=report.get('source',{})
    if not update_target_matches(request,source.get('immutable_git_sha')):
        return None
    target=report.get('targets',{}).get(site,{})
    digest_status=source.get('package_manifest',{})
    if status.get('reconciliation_complete') is not True or status.get('status')!='READY_FOR_CERTIFICATION_REVIEW':
        return None
    if not source.get('immutable_snapshot') or not re.fullmatch(r'[0-9a-f]{40}',source.get('immutable_git_sha','')):
        return None
    if digest_status.get('self_digest_valid') is not True or digest_status.get('missing_or_mismatched')!=0 or digest_status.get('source_commit_matches_pin') is not True:
        return None
    if target.get('reconciliation',{}).get('preflight_conflict_free') is not True:
        return None
    # Double-check mutable inputs immediately before issuing a short-lived proof.
    selected,files,_=pre.source_identity(request['type'],request['reference'],Path(config['repo']),json.loads((Path(__file__).parent/'policy.json').read_text()),Path(config['toursdev']))
    if selected.get('immutable_git_sha')!=source['immutable_git_sha'] or pre.inventory_digest(files)!=source['inventory_sha256']:
        raise WorkerBlocked('source_changed_before_host_attestation')
    target_files=pre.inventory_live(Path(config[site]),json.loads((Path(__file__).parent/'policy.json').read_text()))
    if pre.inventory_digest(target_files)!=target.get('site_inventory_sha256'):
        raise WorkerBlocked('target_changed_before_host_attestation')
    issued=int(time.time())
    payload={
        'contract':'mad4b.host-source-preflight.v1',
        'source_kind':request['type'], 'source_reference':request['reference'],
        'source_sha':source['immutable_git_sha'],
        'site_uuid':site_data['site_uuid'],'profile_digest':site_data['profile_digest'],
        'origin':site_data['origin'],
        'target_inventory_sha256':target['site_inventory_sha256'],
        'reconciliation_plan_sha256':target['reconciliation']['reconciliation_plan_sha256'],
        'reconciliation_ready':True,'source_manifest_ready':True,
        'issued_at':issued,'expires_at':issued+600,
        'authorizing':False,'mutation_performed':False,
    }
    body=pre.canonical(payload)
    with tempfile.TemporaryDirectory(prefix='mad4b-source-sign-') as td:
        raw=Path(td)/'payload';sig=Path(td)/'signature';raw.write_bytes(body)
        run(['openssl','dgst','-sha256','-sign',str(key),'-out',str(sig),str(raw)],timeout=12)
        signature=sig.read_bytes()
    return {'contract':'mad4b.host-source-preflight-signature.v1',
            'payload_b64':base64.b64encode(body).decode('ascii'),
            'signature_b64':base64.b64encode(signature).decode('ascii')}

BRANCH_CATALOG_LIMIT=1000
BRANCH_CATALOG_DIR='/run/mad4b-source-discovery'

def branch_catalog(config, now=None):
    """Bounded observational list from the configured local repository only."""
    raw=pre.command(['git','-C',str(Path(config['repo'])),'for-each-ref',
                     '--sort=refname','--format=%(refname:strip=2)%09%(objectname)%09%(objecttype)','refs/heads'])
    if len(raw)>256*1024:raise WorkerBlocked('branch_catalog_budget_exceeded')
    rows=[]
    for line in raw.decode('utf-8').splitlines():
        parts=line.split('\t')
        if len(parts)!=3:raise WorkerBlocked('branch_catalog_row_invalid')
        ref,sha,kind=parts
        if kind!='commit' or not pre.SHA.fullmatch(sha):continue
        if not pre.REV.fullmatch(ref) or '..' in ref or '//' in ref or '@{' in ref or ref.endswith(('/', '.', '.lock')):continue
        rows.append({'reference':ref,'head':sha})
    if len(rows)>BRANCH_CATALOG_LIMIT:raise WorkerBlocked('branch_catalog_limit_exceeded')
    if len({x['reference'] for x in rows})!=len(rows):raise WorkerBlocked('branch_catalog_duplicate_ref')
    return {'contract':'mad4b.local-source-branch-catalog.v1','observed_at':int(time.time()) if now is None else now,
            'branches':rows,'observation_only':True,'authorizing':False}

def publish_private_observation(container, data, name):
    if name not in ('branches.json','incremental-review.json','component-review.json','release-versions.json'):raise WorkerBlocked('private_observation_name_invalid')
    # Keep internal branch names outside the HTTP document root. The existing
    # authenticated PHP presentation reads this bounded root-owned file.
    with tempfile.TemporaryDirectory(prefix='mad4b-branch-catalog-') as td:
        f=Path(td)/name; f.write_bytes(pre.canonical(data)); f.chmod(0o600)
        directory=BRANCH_CATALOG_DIR
        run(['docker','exec','-u','root',container,'install','-d','-m','0750','-o','0','-g','33',directory],timeout=12)
        # Root-only parent; never accept a caller-supplied destination.
        actual=run(['docker','exec','-u','root',container,'stat','-c','%F:%u:%g:%a',directory],timeout=12).decode().strip()
        if actual!='directory:0:33:750':raise WorkerBlocked('branch_catalog_directory_untrusted')
        dest=directory+'/'+name; tmp=dest+'.'+Path(td).name
        run(['docker','cp',str(f),container+':'+tmp],timeout=16)
        try:
            run(['docker','exec','-u','root',container,'chown','0:33',tmp],timeout=12)
            run(['docker','exec','-u','root',container,'chmod','0640',tmp],timeout=12)
            run(['docker','exec','-u','root',container,'mv','-fT',tmp,dest],timeout=12)
        finally:
            run(['docker','exec','-u','root',container,'rm','-f',tmp],timeout=12)

def publish_branch_catalog(container,data):
    publish_private_observation(container,data,'branches.json')

def incremental_observation(site,config,request,request_sha,head):
    from persistent_source_review import observe
    policy=json.loads((Path(__file__).parent/'policy.json').read_text())
    result=observe(config,policy,request['reference'],head,site)
    result['request_sha']=request_sha
    return result

def reconciliation_progress(report, site, previous, records, request_sha):
    """Compare exact observed deltas; unchanged does not mean reviewed or approved."""
    try:
        if previous.get('request_sha') != request_sha or previous.get('site') != site:
            return None
        name=previous['report_file']
        if not isinstance(name,str) or not re.fullmatch(r'[A-Za-z0-9_-]+[.]json',name):
            return None
        path=records/name
        fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
        with os.fdopen(fd,'rb') as f:
            st=os.fstat(f.fileno())
            if not stat.S_ISREG(st.st_mode) or st.st_uid!=os.geteuid() or st.st_mode&0o022 or st.st_size>16*1024*1024:
                return None
            raw=f.read(16*1024*1024+1)
        if len(raw)>16*1024*1024 or pre.digest(raw)!=previous['report_sha256']:
            return None
        old=json.loads(raw)
        if old.get('contract')!=report.get('contract') or old.get('policy_sha256')!=report.get('policy_sha256'):
            return None
        if any(old['source'].get(k)!=report['source'].get(k) for k in ('type','repository','reference')) or old['source'].get('immutable_git_sha')!=previous.get('source_sha'):
            return None
        def actions(doc):
            r=doc['targets'][site]['reconciliation']; rows=r['reconciliation_actions']
            if not isinstance(rows,list) or len(rows)>12000 or len(rows)!=r['reconciliation_delta_count'] or pre.digest(pre.canonical(rows))!=r['reconciliation_plan_sha256']:
                raise ValueError('invalid reconciliation rows')
            indexed={x['path']:x for x in rows}
            if len(indexed)!=len(rows):raise ValueError('duplicate path')
            return indexed
        before,after=actions(old),actions(report)
        common=before.keys()&after.keys(); same=sum(before[k]==after[k] for k in common)
        return {'unchanged':same,'changed':len(common)-same,'new':len(after.keys()-before.keys()),
                'no_longer_different':len(before.keys()-after.keys()),'previous_total':len(before),
                'previous_plan_sha256':old['targets'][site]['reconciliation']['reconciliation_plan_sha256'],
                'review_only':True,'authorizing':False}
    except (OSError,ValueError,KeyError,TypeError,AttributeError):
        return None


def component_observation(report,site,request_sha,head,now):
    from incremental_source_review import component
    from collections import Counter
    if report['source'].get('immutable_git_sha') != head:
        raise WorkerBlocked('component_report_head_mismatch')
    r=report['targets'][site]['reconciliation']
    actions=r['reconciliation_actions']
    if len(actions)!=r['reconciliation_delta_count']:
        raise WorkerBlocked('component_report_count_mismatch')
    counts=dict(sorted(Counter(component(row['path']) for row in actions).items()))
    return {'contract':'mad4b.source-component-review.v1','commit':head,
            'request_sha':request_sha,'observed_at':now,
            'components':counts,'total':len(actions),
            'reconciliation_plan_sha256':r['reconciliation_plan_sha256'],
            'observation_only':True,'authorizing':False}

def observe_local_source(request, config):
    """Read the actual selected ref. No signing, selection change or deployment."""
    if request['type'] != 'local_integration':
        return None
    return pre.resolve_local_reference(Path(config['repo']),request['reference'])[0]

def qualification_event(request_sha, head, candidate):
    """Stable exact-selection handoff; never dispatch from this observer."""
    if not isinstance(head,str) or not pre.SHA.fullmatch(head):
        raise WorkerBlocked('qualification_event_source_invalid')
    archive=None
    if (candidate.get('state')=='VERIFIED_UNSIGNED_BUILD'
            and candidate.get('source_commit')==head
            and isinstance(candidate.get('archive_sha256'),str)
            and re.fullmatch('[a-f0-9]{64}',candidate['archive_sha256'])):
        archive=candidate['archive_sha256']
    identity={'request_sha':request_sha,'source_commit':head,'archive_sha256':archive}
    return {'contract':'mad4b.selected-source-qualification-event.v1',
            **identity,'event_key':pre.digest(pre.canonical(identity)),
            'state':'EXACT_PACKAGE_QUALIFICATION_REQUIRED' if archive else 'WAITING_EXACT_PACKAGE',
            'trigger':'selected_source_or_exact_artifact_change',
            'original_evidence_engine':'mad4b_standalone_evidence',
            'execution_dispatched':False,'mandatory_gate_reuse_authorized':False,
            'release_certified':False,'observation_only':True,'authorizing':False}


def release_version_observation(config, request_sha, head, now):
    # Immutable source headers, not version constants from the live worktree.
    if not isinstance(head,str) or not pre.SHA.fullmatch(head):
        raise WorkerBlocked('release_version_commit_invalid')
    repo=Path(config['repo'])
    versions={}
    for component,path in {
        'control_plane':'wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php',
        'company_manager':'wp-content/plugins/mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php',
    }.items():
        try:
            data=pre.command(['git','-C',str(repo),'show',head+':'+path],timeout=10)
            matches=re.findall(rb'(?mi)^\s*\*?\s*Version:\s*([^\r\n]+)',data[:8192])
            if len(matches)==1 and re.fullmatch(rb'[0-9A-Za-z._+-]{1,80}',matches[0].strip()):
                versions[component]=matches[0].strip().decode('ascii')
        except (pre.Blocked,OSError,ValueError,subprocess.SubprocessError):
            pass
    candidate={'state':'NO_VERIFIED_BUILD_FOR_SELECTED_COMMIT'}
    # Reuse the unified original artifact reader. Never trust a build filename,
    # discover arbitrary archives, or convert this observation into admission.
    try:
        router=ROOT/'bin/mad4b-release-router'
        meta=router.lstat()
        if not stat.S_ISREG(meta.st_mode) or meta.st_uid!=0 or meta.st_mode&0o022:
            raise WorkerBlocked('release_router_untrusted')
        row=json.loads(run([str(router),'artifact-review','--source','local-git','--commit',head],timeout=15))
        if (row.get('contract')=='mad4b.selected-release-artifact-review.v1'
            and row.get('state')=='VERIFIED_UNSIGNED_BUILD'
            and row.get('selected_commit')==head and row.get('observation_only') is True
            and all(row.get(k) is False for k in ('release_certified','write_authorized','eligible_to_install_on_site'))
            and re.fullmatch('[a-f0-9]{64}',str(row.get('artifact_sha256','')))
            and 'control_plane' in versions):
            candidate={'state':'VERIFIED_UNSIGNED_BUILD','version':versions['control_plane'],
                       'source_commit':head,'archive_sha256':row['artifact_sha256']}
            identity=row.get('package_identity')
            if (isinstance(identity,dict)
                and identity.get('contract')=='mad4b.local-package-identity-observation.v1'
                and identity.get('source_commit_sha')==head
                and identity.get('version')==candidate['version']
                and identity.get('archive_sha256')==candidate['archive_sha256']
                and identity.get('observation_only') is True
                and identity.get('authorizing') is False
                and identity.get('release_certified') is False
                and type(identity.get('size_bytes')) is int and 0<identity['size_bytes']<=24*1024*1024
                and type(identity.get('source_blob_matches')) is int and identity['source_blob_matches']>0
                and all(isinstance(identity.get(k),str) and re.fullmatch('[a-f0-9]{64}',identity[k])
                        for k in ('build_fingerprint','package_manifest_digest'))):
                keys=('contract','source_commit_sha','version','archive_sha256','size_bytes',
                      'source_blob_matches','build_fingerprint','package_manifest_digest',
                      'observation_only','authorizing','release_certified')
                candidate['package_identity']={k:identity[k] for k in keys}
    except (WorkerBlocked,OSError,ValueError,AttributeError,subprocess.SubprocessError):
        pass
    return {'contract':'mad4b.release-version-observation.v1','request_sha':request_sha,
            'source_commit':head,'observed_at':now,'source_versions':versions,'candidate':candidate,
            'qualification_event':qualification_event(request_sha,head,candidate),
            'observation_only':True,'authorizing':False}

def reuse_previous(previous, request_sha, head, now, force=False):
    if force or previous.get('request_sha')!=request_sha:
        return False
    if head is not None and previous.get('source_sha')!=head:
        return False
    age=now-int(previous.get('processed_at',0))
    return 0<=age<(500 if previous.get('signed') else 1800)

def update_target_matches(request, head):
    if request.get('purpose')!='local_technical_review':
        return True
    target=request.get('target_commit')
    return (request.get('type')=='local_integration' and '@' not in request.get('reference','')
            and isinstance(target,str) and pre.SHA.fullmatch(target) is not None
            and target==head)

def source_observation(request, request_sha, head, previous, now):
    current=(update_target_matches(request,head) and previous.get('request_sha')==request_sha
             and previous.get('source_sha')==head
             and previous.get('status') in ('NEEDS_RECONCILIATION','NEEDS_PACKAGE_PROVENANCE','READY_FOR_CERTIFICATION_REVIEW')
             and 0<=now-int(previous.get('processed_at',0))<=1800)
    return {'contract':'mad4b.host-source-observation.v1','request_sha':request_sha,
            'source_kind':request['type'],'source_reference':request['reference'],
            'current_head':head,'report_current':current,'observed_at':now,
            'observation_only':True,'authorizing':False}

def process(site, config, force=False):
    container=CONTAINERS[site]
    try:
        state=request_for(container)
    except WorkerBlocked as exc:
        if str(exc)!='command_failed:docker:75':
            raise
        # The existing periodic invocation will re-observe the real request.
        # Do not overwrite a prior receipt or remove its attestation here.
        return {'site':site,'state':'DEFERRED','reason':'central_source_reader_busy',
                'signed':False,'authorizing':False}
    except subprocess.TimeoutExpired:
        # A timed-out request is not a verified current selection.
        return {'site':site,'state':'DEFERRED','reason':'central_source_reader_timeout',
                'signed':False,'authorizing':False}
    if state is None:
        return {'site':site,'state':'UNSELECTED','signed':False}
    request=state['request'];request_sha=pre.digest(pre.canonical(request))

    records=Path(config['reports_dir'])
    records.mkdir(parents=True,exist_ok=True,mode=0o700)
    marker=records/('last-'+site+'.json')
    previous=json.loads(marker.read_text()) if marker.exists() else {}
    now=int(time.time())
    head=observe_local_source(request,config)
    if head is not None:
        publish(container,config,source_observation(request,request_sha,head,previous,now),'source-observation.json')
    # Current selection is the critical observation. Optional branch
    # discovery must not consume the first available publication window.
    try:
        publish_branch_catalog(container,branch_catalog(config))
    except (WorkerBlocked,pre.Blocked,OSError,ValueError,subprocess.SubprocessError):
        pass
    if not update_target_matches(request,head):
        return {'site':site,'state':('UPDATE_TARGET_CHANGED_NEW_REQUEST_REQUIRED' if head is not None
                                     else 'AWAITING_CURRENT_SOURCE_OBSERVATION'),
                'signed':False,'authorizing':False}
    if head is not None:
        try:
            publish_private_observation(container,release_version_observation(config,request_sha,head,now),'release-versions.json')
        except (WorkerBlocked,pre.Blocked,OSError,ValueError,subprocess.SubprocessError):
            pass  # Independent display evidence; never gate the original preflight.

        try:
            data=incremental_observation(site,config,request,request_sha,head)
            publish_private_observation(container,data,'incremental-review.json')
        except (WorkerBlocked,pre.Blocked,OSError,ValueError,subprocess.SubprocessError):
            pass  # Advisory failure never changes original preflight.

    if reuse_previous(previous,request_sha,head,now,force):
        return {'site':site,'state':'UNCHANGED','last_preflight':previous.get('status'),
                'signed':bool(previous.get('signed'))}
    remove_attestation(container)
    cmd=['python3',str(Path(__file__).parent/'source_preflight.py'),
         '--source',request['type'],'--target',site]
    if request['reference']:cmd.extend(['--ref',request['reference']])
    output=run(cmd,timeout=110).decode()
    summary=json.loads(output.strip().splitlines()[-1])
    if summary.get('status')=='BLOCKED':
        info={'site':site,'request_sha':request_sha,'status':'BLOCKED','reason':summary.get('reason','preflight_blocked'),
              'processed_at':now,'signed':False,'authorizing':False}
    else:
        report_path=Path(summary['receipt'])
        if report_path.parent.resolve()!=records.resolve() or report_path.is_symlink():
            raise WorkerBlocked('preflight_report_untrusted')
        report=json.loads(report_path.read_text())
        if report.get('source',{}).get('type')!=request['type'] or report.get('source',{}).get('reference') not in (request['reference'],'live_snapshot','master'):
            raise WorkerBlocked('preflight_report_source_mismatch')
        if head is not None:
            try:
                data=component_observation(report,site,request_sha,head,int(time.time()))
                progress=reconciliation_progress(report,site,previous,records,request_sha)
                if progress is not None:data['progress']=progress
                publish_private_observation(container,data,'component-review.json')
            except (WorkerBlocked,pre.Blocked,OSError,ValueError,KeyError,TypeError,subprocess.SubprocessError):
                pass  # Display-only; no impact on original signing.
        signed=attest(report,site,request,state,config,PRIVATE)
        if signed is not None:publish(container,config,signed,'attestation.json')
        info={'site':site,'request_sha':request_sha,'status':report['preflight']['status'],
              'source_sha':report['source'].get('immutable_git_sha'),
              'reconciliation_plan_sha256':report['targets'][site]['reconciliation']['reconciliation_plan_sha256'],
              'conflicts':report['targets'][site]['reconciliation']['reconciliation_delta_count'],
              'report_sha256':pre.digest(report_path.read_bytes()),'report_file':report_path.name,
              'processed_at':now,'signed':signed is not None,'authorizing':False,
              'source_identity_verified':True}
    marker.write_bytes(pre.canonical(info));marker.chmod(0o600)
    publish(container,config,info,'status.json')
    if head is not None:
        current_head=observe_local_source(request,config)
        publish(container,config,source_observation(request,request_sha,current_head,info,int(time.time())),'source-observation.json')
    return {'site':site,'state':info['status'],'signed':info['signed'],'conflicts':info.get('conflicts')}

def main():
    ap=argparse.ArgumentParser()
    ap.add_argument('--site',choices=['toursdev','wayfa','both'],default='both')
    ap.add_argument('--force',action='store_true')
    args=ap.parse_args()
    if os.geteuid()!=0:raise SystemExit('host_worker_requires_root')
    config=pre.load_host_config(HOST_CONFIG)
    if not PRIVATE.is_file() or PRIVATE.stat().st_uid!=0 or PRIVATE.stat().st_mode & 0o077:
        raise SystemExit('host_signing_key_is_not_root_private')
    result=[]
    for site in (['toursdev','wayfa'] if args.site=='both' else [args.site]):
        try:result.append(process(site,config,args.force))
        except Exception as exc:
            result.append({'site':site,'state':'BLOCKED','error':str(exc),'signed':False})
    print(json.dumps({'contract':'mad4b.host-source-preflight-worker.v1','results':result,
                      'release_mutation_performed':False,'source_code_written':False},sort_keys=True))
    if any(x.get('state') in ('BLOCKED','UPDATE_TARGET_CHANGED_NEW_REQUEST_REQUIRED') for x in result):return 2
    if any(x.get('state') in ('DEFERRED','AWAITING_CURRENT_SOURCE_OBSERVATION') for x in result):return 75
    return 0

if __name__=='__main__':raise SystemExit(main())
