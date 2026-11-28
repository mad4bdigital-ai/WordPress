#!/usr/bin/env python3
"""Read-only catalogue projection of the installed first-party registry."""
import json
import hashlib
import importlib.util
import collections
import re
import stat
import os
from pathlib import Path
import sys
import subprocess
import tempfile
import time

ROOT = Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
OUTPUT = Path('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/runtime/native-ability-authority/native-host-catalog.json')
CONTRACT = 'mad4b.native-host-catalog-observation.v1'
WORKER = ROOT.parents[1] / 'claimed-job-worker.py'
CANDIDATES = ROOT.parent / 'reviewed-resource-candidates'

def manifest_digest(m):
    return hashlib.sha256(json.dumps(m, sort_keys=True, ensure_ascii=False,
        separators=(',', ':')).encode()).hexdigest()

def worker_coverage(registry, digests):
    # Exact current worker index, not a capability or authorization verdict.
    if not isinstance(digests,dict):
        raise ValueError('worker index shape')
    counts=collections.Counter()
    for key,value in digests.items():
        if (not isinstance(key,str) or not re.fullmatch('[a-f0-9]{64}',key)
            or not isinstance(value,str) or not value.startswith('dynamic:')
            or value[8:] not in registry.manifests):
            raise ValueError('worker index identity')
        counts[value[8:]]+=1
    return dict(counts)

def observe_worker(registry):
    # Invoke only the original discovery method. Never call main, claim,
    # preclaim, signer, finalizer or execution methods.
    def snapshot(path):
        info=path.lstat()
        if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022:
            raise ValueError('untrusted observer source')
        return hashlib.sha256(path.read_bytes()).hexdigest()
    try:
        index_path=ROOT/'index.json'
        before=(snapshot(index_path),snapshot(WORKER))
        spec=importlib.util.spec_from_file_location('mad4b_catalog_original_worker',WORKER)
        if spec is None or spec.loader is None:raise ValueError('worker unavailable')
        worker=importlib.util.module_from_spec(spec);spec.loader.exec_module(worker)
        loaded=worker.dynamic_provider_registry()
        if loaded is None:raise ValueError('registry unavailable')
        current,_,_=loaded
        if {k:manifest_digest(v) for k,v in current.manifests.items()}!={k:manifest_digest(v) for k,v in registry.manifests.items()}:
            raise ValueError('registry mismatch')
        counts=worker_coverage(registry,worker.dynamic_operation_digests())
        if before!=(snapshot(index_path),snapshot(WORKER)):
            raise ValueError('worker or index changed')
        return counts
    except (OSError,ValueError,TypeError,AttributeError,ImportError,RuntimeError,KeyError):
        return None


CENTRAL_STATES=frozenset(('profile_not_registered','profile_contract_mismatch',
                          'provider_readback_not_admitted','provider_readback_admitted'))

def central_coverage(registry, rows):
    if not isinstance(rows,dict) or set(rows)!=set(registry.manifests):
        raise ValueError('central observation operation set mismatch')
    if any(not isinstance(v,str) or v not in CENTRAL_STATES for v in rows.values()):
        raise ValueError('central observation state invalid')
    return rows

def observe_central(registry):
    # Use the exact installed provider API and original central runtime.
    # This does not verify a job grant or substitute for the Host doctor.
    try:
        from central_wpcli_runtime import central_wp
    except ImportError:
        sys.path.insert(0,'/opt/mad4b-company-transport')
        try:
            from central_wpcli_runtime import central_wp
        except ImportError:
            return None
    rows={k:{'scope':m.get('target_scope'),'format':m.get('command',{}).get('format')}
          for k,m in registry.manifests.items()}
    if any(not re.fullmatch('[a-z][a-z0-9_.-]{2,79}',k) for k in rows):
        return None
    import base64
    payload=base64.b64encode(json.dumps(rows,sort_keys=True).encode()).decode()
    code = """if(home_url()!=='https://tours.dev.mad4b.com'||wp_get_environment_type()!=='staging')WP_CLI::error('central scope required');
if(!class_exists('MAD4B_Original_Native_Operation_Providers_V1'))WP_CLI::error('original provider registry unavailable');
$rows=json_decode(base64_decode('PAYLOAD'),true);$out=[];
foreach($rows as $op=>$r){
 $p=MAD4B_Original_Native_Operation_Providers_V1::profile($op);
 if(!is_array($p)){$out[$op]='profile_not_registered';continue;}
 if(($p['authority_family']??null)!=='original_305'||$r['scope']===null||$r['format']===null||
    ($p['target_scope']??null)!==$r['scope']||($p['command_format']??null)!==$r['format']){
     $out[$op]='profile_contract_mismatch';continue;
 }
 $out[$op]=MAD4B_Original_Native_Operation_Providers_V1::legacy_admitted($op,$r['scope'],$r['format'])
   ?'provider_readback_admitted':'provider_readback_not_admitted';
}
echo wp_json_encode((object)$out);""".replace('PAYLOAD',payload)
    try:
        before=(ROOT/'index.json').read_bytes()
        proc=subprocess.run(central_wp()+['eval',code],capture_output=True,text=True,timeout=40,check=True)
        if before!=(ROOT/'index.json').read_bytes():return None
        return central_coverage(registry,json.loads(proc.stdout))
    except (OSError,ValueError,TypeError,RuntimeError,subprocess.SubprocessError):
        return None


def trust_pin_observation(registry):
    # Public-pin presence only, not possession or signed-job admission.
    roles={'host_source_312':'host_resource_312_public_key',
           'host_anchor_312':'host_anchor_312_public_key',
           'database_312':'database_312_public_key',
           'independent_313':'independent_verifier_public_key'}
    return {role:('unknown' if not hasattr(registry,attr) else
                  'public_pin_present' if isinstance(getattr(registry,attr),bytes)
                  and len(getattr(registry,attr))==32 else 'public_pin_absent')
            for role,attr in roles.items()}

FINALIZER_STATES=frozenset(('not_enrolled_in_wpcli_finalizer','schema_mismatch',
                           'enrolled_not_ready','setup_ready','not_observed'))

def finalizer_coverage(registry, rows):
    if not isinstance(rows,dict) or set(rows)!=set(registry.manifests):
        raise ValueError('finalizer observation operation set mismatch')
    if any(not isinstance(v,str) or v not in FINALIZER_STATES for v in rows.values()):
        raise ValueError('finalizer observation state invalid')
    return rows

def observe_finalizer(registry):
    try:
        sys.path.insert(0,'/opt/mad4b-company-transport')
        from central_wpcli_runtime import central_wp
        import base64
        rows={k:{'format':m.get('command',{}).get('format'),'schema':m.get('evidence_schema')}
              for k,m in registry.manifests.items()}
        payload=base64.b64encode(json.dumps(rows,sort_keys=True).encode()).decode()
        code="""if(home_url()!=='https://tours.dev.mad4b.com'||wp_get_environment_type()!=='staging')WP_CLI::error('central scope required');
$rows=json_decode(base64_decode('PAYLOAD'),true);$out=[];
$c='MAD4B_Dynamic_WP_313_Readback_V1';
foreach($rows as $op=>$r){
 $out[$op]='not_observed';
 if($r['format']!=='wpcli.argv.json.v1'||!is_callable([$c,'operation_enrolled'])||
    !is_callable([$c,'operation_operational_ready'])||!is_callable([$c,'enrolled_schema_id']))continue;
 if(!$c::operation_enrolled($op)){$out[$op]='not_enrolled_in_wpcli_finalizer';continue;}
 if($c::enrolled_schema_id($op)!==$r['schema']){$out[$op]='schema_mismatch';continue;}
 $out[$op]=$c::operation_operational_ready($op)?'setup_ready':'enrolled_not_ready';
}
echo wp_json_encode((object)$out);""".replace('PAYLOAD',payload)
        before=(ROOT/'index.json').read_bytes()
        proc=subprocess.run(central_wp()+['eval',code],capture_output=True,text=True,timeout=40,check=True)
        if before!=(ROOT/'index.json').read_bytes():return None
        return finalizer_coverage(registry,json.loads(proc.stdout))
    except (OSError,ValueError,TypeError,RuntimeError,ImportError,subprocess.SubprocessError):
        return None


RECOVERY_OPERATION='company.code.release.receipt.reconcile'
RECOVERY_STATES=frozenset(('status_api_unavailable','setup_not_ready','setup_ready'))

def observe_receipt_recovery(registry):
    # The receipt-only finalizer is independent of the general WPCLI proof API.
    if RECOVERY_OPERATION not in registry.manifests:
        return None
    try:
        sys.path.insert(0,'/opt/mad4b-company-transport')
        from central_wpcli_runtime import central_wp
        code="""if(home_url()!=='https://tours.dev.mad4b.com'||wp_get_environment_type()!=='staging')WP_CLI::error('central scope required');
$c='MAD4B_Original_313_Receipt_Recovery_Finalizer_V1';
if(!is_callable([$c,'status'])){echo wp_json_encode(['available'=>false]);return;}
$r=$c::status();
echo wp_json_encode(array_intersect_key($r,array_flip(['contract','operation_id','operational_ready','independent_readback_ready','append_only_certificate_ready','original_313_certified','original_313_receipt_issued','production_mutation'])));"""
        before=(ROOT/'index.json').read_bytes()
        proc=subprocess.run(central_wp()+['eval',code],capture_output=True,text=True,timeout=40,check=True)
        if before!=(ROOT/'index.json').read_bytes():return None
        return recovery_state(json.loads(proc.stdout))
    except (OSError,ValueError,TypeError,RuntimeError,ImportError,subprocess.SubprocessError):
        return None

def recovery_state(row):
    if row=={'available':False}:return 'status_api_unavailable'
    flags=('operational_ready','independent_readback_ready','append_only_certificate_ready')
    if (not isinstance(row,dict) or row.get('contract')!='mad4b.original313.receipt-only-central-finalizer.v1'
        or row.get('operation_id')!=RECOVERY_OPERATION
        or any(type(row.get(k)) is not bool for k in flags)
        or any(row.get(k) is not False for k in ('original_313_certified','original_313_receipt_issued','production_mutation'))):
        raise ValueError('receipt-only status contract mismatch')
    return 'setup_ready' if all(row[k] for k in flags) else 'setup_not_ready'


def candidate_observation(registry, candidates):
    """Project explicitly supplied reviewed descriptors, never enroll them."""
    if not isinstance(candidates,list) or len(candidates)>128:
        raise ValueError('resource candidate inventory invalid')
    seen=set()
    rows=[]
    for candidate in candidates:
        qualified=registry.qualify_resource_candidate(candidate)
        op=qualified['operation_id']
        if op in seen or qualified['provider_enrolled'] is not False or qualified['execution_authorized'] is not False:
            raise ValueError('resource candidate observation invalid')
        seen.add(op)
        rows.append({'operation_id':op,'resource_kind':candidate['resource_kind'],
            'target_scope':candidate['target_scope'],'plan_contract':candidate['plan_contract'],
            'candidate_sha256':qualified['candidate_sha256'],'qualification_state':qualified['state'],
            'registration_state':'DISCOVERED','execution_enabled':False,
            'certified':False,'execution_ready':False,'authorizing':False})
    return sorted(rows,key=lambda row:row['operation_id'])


def _review_directory(path):
    if not path.is_absolute():
        raise ValueError('candidate source must be absolute')
    for part in (path,*path.parents):
        st=part.lstat()
        if not stat.S_ISDIR(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022:
            raise ValueError('candidate source directory not protected')


def _review_file(path, maximum):
    # Do not follow symlinks or interpret source code.
    with os.fdopen(os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK),'rb') as stream:
        st=os.fstat(stream.fileno())
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022 or st.st_nlink!=1 or not 0<st.st_size<=maximum:
            raise ValueError('candidate review file not protected')
        data=stream.read(maximum+1)
        end=os.fstat(stream.fileno())
        if len(data)!=st.st_size or (st.st_dev,st.st_ino,st.st_size,st.st_mtime_ns,st.st_ctime_ns)!=(end.st_dev,end.st_ino,end.st_size,end.st_mtime_ns,end.st_ctime_ns):
            raise ValueError('candidate review file changed')
        return data


def prepare_resource_evidence_observation(review,registry,development_head):
    """Prepare a historical resource summary for review, not live publication.

    Use the original unified review projector. Registry identity must match
    the complete current fleet; no target selection or operation admission.
    """
    if not isinstance(development_head,str) or not re.fullmatch('[a-f0-9]{40}',development_head):
        raise ValueError('exact development head required')
    # Source-tree dependency, never loaded from a request-supplied path.
    directory=Path(__file__).resolve().parent.parent/'company-reconcile/resource-inventory-v1'
    sys.path.insert(0,str(directory))
    try:
        from unified_resource_review import evidence_summary
        summary=evidence_summary(review)
    finally:
        sys.path.remove(str(directory))
    expected={x['environment_key']:x['target'] for x in summary['environments']}
    if not isinstance(registry,dict) or registry!=expected:
        raise ValueError('resource evidence fleet identity mismatch')
    result={'contract':'mad4b.host-resource-evidence-observation.v1',
        'state':'HISTORICAL_REVIEW_PREPARED','prepared_at':int(time.time()),
        'development_head':development_head,'evidence_source_commit':summary['source_commit'],
        'source_generation_matches':development_head==summary['source_commit'],
        'registry_sha256':manifest_digest(registry),'summary':summary,
        'authorizing':False,'execution_performed':False,'published':False,
        'fresh_live_observation':False}
    if len(json.dumps(result,ensure_ascii=False).encode())>131072:
        raise ValueError('resource evidence projection capacity')
    return result

def resource_evidence_event(review,registry,development_head,previous=None):
    """Plan refresh from a completed review; exact repeats retain preparation time.

    No scheduler, source deployment, file publication or execution admission.
    Only the original validated summary may supply a candidate observation.
    """
    prepared=prepare_resource_evidence_observation(review,registry,development_head)
    keys=set(prepared)-{'prepared_at'}
    exact=(isinstance(previous,dict) and set(previous)==set(prepared)
        and type(previous.get('prepared_at')) is int
        and 0<previous['prepared_at']<=prepared['prepared_at']
        and all(previous[k]==prepared[k] for k in keys))
    return {'contract':'mad4b.resource-evidence-refresh-review.v1',
        'state':'EXACT_OBSERVATION_ALREADY_PREPARED' if exact else 'NEW_OBSERVATION_PREPARED',
        'observation':previous if exact else prepared,
        'published':False,'scheduler_invoked':False,'authorizing':False,
        'execution_performed':False}

def _candidate_context_matches(candidate,plan):
    if candidate['resource_kind']=='database_backup':
        return plan.get('target_sha256')==candidate['context_sha256']
    if candidate['operation_id']=='company.code.release.scope.review':
        return (plan.get('contract')=='mad4b.company-code-release.scope-review.v1'
                and plan.get('policy_sha256')==candidate['context_sha256']
                and plan.get('state') in ('OWNER_POLICY_REVIEW_REQUIRED','ALREADY_IN_SCOPE')
                and plan.get('read_only') is True
                and all(plan.get(k) is False for k in ('authorizing','policy_changed','release_authorized')))
    if candidate['operation_id']=='guard.baseline.transition':
        body=dict(plan); declared=body.pop('review_sha256',None)
        return (declared==candidate['context_sha256']==manifest_digest(body)
                and plan.get('review_only') is True
                and plan.get('state') in ('BLOCKED_TRANSITION_OPERATION_NOT_ADVERTISED',
                    'AWAITING_INDEPENDENT_TRANSITION_REVIEW','BLOCKED_ORIGINAL_CATALOG_UNAVAILABLE')
                and all(plan.get(k) is False for k in ('independent_transition_signature_verified',
                    'authorizing','baseline_changed','release_approved','mutation_performed')))
    return True


def reviewed_candidate_source(registry, directory=CANDIDATES):
    """Observe curated review bundles, not arbitrary report directories.
    The archived source digest binds the reviewed bytes, not installed execution.
    Invalid or missing candidate input never hides enrolled registry rows.
    """
    try:
        if not directory.exists() and not directory.is_symlink():
            return {'state':'UNAVAILABLE','rows':[]}
        _review_directory(directory)
        entries=sorted(directory.iterdir())
        if len(entries)>128:
            raise ValueError('candidate source capacity')
        candidates=[]
        observations=[]
        for entry in entries:
            if not re.fullmatch(r'[a-z][a-z0-9_.-]{2,79}',entry.name):
                raise ValueError('candidate bundle identity')
            _review_directory(entry)
            paths=[entry/'candidate-review.json',entry/'source-qualification.json',entry/'plan-review.json',entry/'planning-source.snapshot']
            data=[_review_file(f,n) for f,n in zip(paths,(65536,65536,1048576,2097152))]
            candidate,qualification,plan=(json.loads(raw) for raw in data[:3])
            if not all(isinstance(x,dict) for x in (candidate,qualification,plan)):
                raise ValueError('candidate bundle shape')
            if candidate.get('operation_id')!=entry.name or plan.get('contract')!=candidate.get('plan_contract'):
                raise ValueError('candidate bundle identity mismatch')
            if plan.get('authorizing') is not False or plan.get('mutation_performed') is not False:
                raise ValueError('candidate plan is not advisory')
            if candidate.get('payload_sha256')!=manifest_digest(plan) or candidate.get('source_sha256')!=hashlib.sha256(data[3]).hexdigest():
                raise ValueError('candidate bundle digest mismatch')
            if not _candidate_context_matches(candidate,plan):
                raise ValueError('candidate context mismatch')
            if registry.qualify_resource_candidate(candidate)!=qualification:
                raise ValueError('candidate qualification drift')
            candidates.append(candidate)
            observations.append((paths,data))
        # Recheck inventory and bytes before exposing the descriptive projection.
        if sorted(directory.iterdir())!=entries:
            raise ValueError('candidate source changed')
        for paths,data in observations:
            _review_directory(paths[0].parent)
            if any(_review_file(f,n)!=raw for f,n,raw in zip(paths,(65536,65536,1048576,2097152),data)):
                raise ValueError('candidate bundle changed')
        return {'state':'OBSERVED','rows':candidate_observation(registry,candidates)}
    except (OSError,ValueError,TypeError,KeyError,AttributeError):
        return {'state':'INVALID_OR_CHANGED','rows':[]}


def prepare_review_bundle(registry,directory,candidate,plan,planning_source):
    """Create a private, new review bundle for later governed publication.
    The destination is an isolated review directory, never the installed
    registry or its live candidate source. Existing bundles stay immutable.
    """
    _review_directory(directory)
    if directory.resolve()!=directory or directory==CANDIDATES or directory.is_relative_to(ROOT.parent):
        raise ValueError('live candidate publication requires release admission')
    qualification=registry.qualify_resource_candidate(candidate)
    if not isinstance(planning_source,bytes) or not 0<len(planning_source)<=2097152:
        raise ValueError('candidate source size')
    if (candidate['source_sha256']!=hashlib.sha256(planning_source).hexdigest()
        or candidate['payload_sha256']!=manifest_digest(plan)
        or plan.get('contract')!=candidate['plan_contract']
        or plan.get('authorizing') is not False or plan.get('mutation_performed') is not False):
        raise ValueError('candidate review mismatch')
    if not _candidate_context_matches(candidate,plan):
        raise ValueError('candidate context mismatch')
    op=qualification['operation_id']
    if not re.fullmatch(r'[a-z][a-z0-9_.-]{2,79}',op):
        raise ValueError('candidate operation identity')
    encode=lambda v:json.dumps(v,sort_keys=True,ensure_ascii=False,separators=(',',':')).encode()
    files={'candidate-review.json':encode(candidate),'source-qualification.json':encode(qualification),
        'plan-review.json':encode(plan),'planning-source.snapshot':planning_source}
    for name,maximum in (('candidate-review.json',65536),('source-qualification.json',65536),('plan-review.json',1048576)):
        if len(files[name])>maximum:raise ValueError('candidate review size')
    # Stage outside the inventory, then move a complete private bundle into
    # the isolated review directory. No existing nonempty bundle is replaced.
    import shutil
    dest=directory/op
    if dest.exists() or dest.is_symlink():raise FileExistsError('candidate review already exists')
    staging=Path(tempfile.mkdtemp(prefix='.candidate-review-',dir=directory.parent))
    try:
        for name,data in files.items():
            fd=os.open(staging/name,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
            with os.fdopen(fd,'wb') as stream:
                stream.write(data);stream.flush();os.fsync(stream.fileno())
        fd=os.open(staging,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
        try:os.fsync(fd)
        finally:os.close(fd)
        if dest.exists() or dest.is_symlink():raise FileExistsError('candidate review already exists')
        os.rename(staging,dest)
        for parent in (directory,directory.parent):
            fd=os.open(parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
            try:os.fsync(fd)
            finally:os.close(fd)
        return {'contract':'mad4b.native-resource-review-bundle.v1','operation_id':op,
            'candidate_sha256':qualification['candidate_sha256'],'state':'REVIEW_BUNDLE_PREPARED',
            'provider_enrolled':False,'published':False,'authorizing':False,'execution_performed':False}
    finally:
        if staging.exists():shutil.rmtree(staging)


def with_reviewed_candidates(record,registry,directory=CANDIDATES):
    result=dict(record)
    result.pop('resource_candidates',None)
    review=reviewed_candidate_source(registry,directory)
    result['candidate_source_state']=review['state']
    if review['state']=='OBSERVED':
        result['resource_candidates']=review['rows']
    return result


def observe(registry, worker_counts=None, central_states=None, finalizer_states=None, recovery=None, candidates=None):
    rows = [
        {'operation_id': name, 'provider': m['provider'], 'version': m['version'],
         'manifest_metadata': {
             'resource_kind': m.get('resource_kind'),
             'target_scope': m.get('target_scope'),
             'source_family': m.get('source_family'),
             'plan_contract': m.get('plan_contract'),
             'command_format': m.get('command', {}).get('format'),
             'execution_enabled': m.get('execution_enabled'),
             'manifest_sha256': manifest_digest(m),
         }}
        for name, m in sorted(registry.manifests.items())
    ]
    if worker_counts is not None:
        for row in rows:
            count=worker_counts.get(row['operation_id'],0)
            row['worker_index_observation']={'contract':'mad4b.native-worker-index-observation.v1',
                'manifest_sha256':row['manifest_metadata']['manifest_sha256'],
                'indexed_command_count':count,'authorizing':False}
    if central_states is not None:
        central_coverage(registry,central_states)
        for row in rows:
            row['central305_observation']={'contract':'mad4b.native-central305-observation.v1',
                'manifest_sha256':row['manifest_metadata']['manifest_sha256'],
                'state':central_states[row['operation_id']],'authorizing':False}
    if finalizer_states is not None:
        finalizer_coverage(registry,finalizer_states)
        for row in rows:
            row['wpcli313_observation']={'contract':'mad4b.native-wpcli313-observation.v1',
                'manifest_sha256':row['manifest_metadata']['manifest_sha256'],
                'state':finalizer_states[row['operation_id']],'authorizing':False}
    if recovery is not None:
        if recovery not in RECOVERY_STATES or RECOVERY_OPERATION not in registry.manifests:
            raise ValueError('receipt-only observation mismatch')
        for row in rows:
            if row['operation_id']==RECOVERY_OPERATION:
                row['receipt_recovery313_observation']={'contract':'mad4b.native-receipt-recovery313-observation.v1',
                    'manifest_sha256':row['manifest_metadata']['manifest_sha256'],
                    'state':recovery,'authorizing':False}
    result={'contract': CONTRACT, 'state': 'OBSERVED_FIRST_PARTY_REGISTRY',
            'observed_at': int(time.time()), 'count': len(rows), 'operations': rows,
            'public_trust_pin_observation':trust_pin_observation(registry),
            'authorizing': False, 'execution_performed': False}
    if candidates is not None:
        result['resource_candidates']=candidate_observation(registry,candidates)
    return result

def publish(record, destination=OUTPUT):
    if os.geteuid() != 0 or destination.parent.is_symlink() or not destination.parent.is_dir():
        raise RuntimeError('Trusted observation destination unavailable')
    fd, tmp = tempfile.mkstemp(prefix='.native-host-catalog-', dir=destination.parent)
    try:
        os.fchmod(fd, 0o640)
        os.fchown(fd, 0, 33)
        with os.fdopen(fd, 'w') as stream:
            json.dump(record, stream, sort_keys=True)
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(tmp, destination)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def context_observation():
    # The host runner reads only fixed central runtime metadata.
    # Never pass caller arguments, route callbacks or execution inputs.
    code = '''if(home_url()!=='https://tours.dev.mad4b.com'||wp_get_environment_type()!=='staging')WP_CLI::error('central scope required');
$c=MAD4B_SCP_Progressive_Operation_Discovery::federated_catalog(MAD4B_SCP_Progressive_Operation_Discovery::catalog());
$o=['wordpress_abilities_runtime'=>[],'rest_routes'=>[]];
foreach($c['operations'] as $r){$k=$r['capability_family']??'';if(isset($o[$k]))$o[$k][]=hash('sha256',$r['id']);}
foreach($o as &$v){$v=array_values(array_unique($v));sort($v,SORT_STRING);}unset($v);
echo wp_json_encode($o);'''
    record = {'contract':'mad4b.catalog-context-observation.v1','context':'wp_cli',
              'state':'SOURCE_UNAVAILABLE','observed_at':int(time.time()),
              'authorizing':False,'identities':{}}
    try:
        proc = subprocess.run(['/usr/bin/docker','exec','-u','www-data',
            'php-wkgtkzta35wkkgouwt6ruljc','/usr/local/bin/wp','--path=/var/www/html',
            '--skip-themes','eval',code], capture_output=True,text=True,timeout=45,check=True)
        ids = json.loads(proc.stdout)
        import re
        if set(ids)!= {'wordpress_abilities_runtime','rest_routes'}:
            raise ValueError('source shape')
        for values in ids.values():
            if not isinstance(values,list) or any(not isinstance(v,str) or not re.fullmatch('[0-9a-f]{64}',v) for v in values) or len(set(values))!=len(values):
                raise ValueError('identity shape')
        record.update(state='OBSERVED',identities=ids,observed_at=int(time.time()))
    except (OSError,ValueError,TypeError,subprocess.SubprocessError):
        pass
    publish(record, OUTPUT.with_name('wpcli-catalog-context.json'))
    return record['state']

def compare_site_receipts(rows, directory):
    summary = {}
    totals = {}
    fields = ('request_id','company_code','environment','site_uuid','operation','state','plan_sha256','result_contract','evidence_sha256')
    for row in rows:
        rid = row.get('request_id','')
        if not re.fullmatch(r'[a-f0-9-]{36}',str(rid)):
            raise ValueError('receipt identity invalid')
        scope = ':'.join(str(row.get(k,'')) for k in ('company_code','environment','operation'))
        if not re.fullmatch(r'[a-z0-9-]+:[a-z0-9_-]+:[a-z0-9_.-]+',scope):
            raise ValueError('receipt scope invalid')
        result = 'HOST_RECEIPT_UNAVAILABLE'
        path = directory / (rid+'.json')
        try:
            st = path.lstat()
            if not stat.S_ISREG(st.st_mode) or st.st_uid != 0 or st.st_mode & 0o022:
                raise ValueError('untrusted host receipt')
            host = json.loads(path.read_text())
            digest = hashlib.sha256(json.dumps(dict(request_id=host['request_id'],state=host['state'],
                contract=host['result_contract'],result=host['result']),sort_keys=True,ensure_ascii=False,separators=(',',':')).encode()).hexdigest()
            if host.get('contract')!='mad4b.company.site-operations.v1.host-receipt' or digest!=host.get('evidence_sha256'):
                result = 'HOST_RECEIPT_INTEGRITY_MISMATCH'
            elif ('plan_sha256' not in host and
                  row.get('original_313_certified') is False and
                  host.get('original_313_certified') is False and
                  isinstance(row.get('plan_sha256'), str) and
                  re.fullmatch(r'[a-f0-9]{64}', row['plan_sha256']) and
                  all(host.get(k)==row.get(k) for k in fields if k!='plan_sha256')):
                # Missing legacy plan binding remains incomplete evidence.
                result = 'LEGACY_HOST_PLAN_BINDING_MISSING'
            elif any(host.get(k)!=row.get(k) for k in fields):
                result = 'CENTRAL_HOST_RECEIPT_MISMATCH'
            elif row.get('original_313_certified') is not False or host.get('original_313_certified') is not False:
                result = 'RECEIPT_AUTHORITY_MISMATCH'
            else:
                result = 'MATCHED_HISTORICAL_RECEIPT'
        except (OSError,ValueError,KeyError,TypeError):
            pass
        totals[result]=totals.get(result,0)+1
        uuid=row.get('site_uuid','')
        if not re.fullmatch(r'[a-f0-9-]{36}',str(uuid)):
            raise ValueError('receipt site identity invalid')
        item=summary.setdefault(scope+':'+uuid,{'counts':{},'matched_states':{}})
        item['counts'][result]=item['counts'].get(result,0)+1
        if result=='MATCHED_HISTORICAL_RECEIPT':
            state=row['state']
            item['matched_states'][state]=item['matched_states'].get(state,0)+1
    return totals,summary

def site_receipt_observation():
    code = '''if(home_url()!=='https://tours.dev.mad4b.com'||wp_get_environment_type()!=='staging')WP_CLI::error('central scope required');
$r=get_option(MAD4B_Company_Site_Operations_V1::STORE,[]);
echo wp_json_encode(array_values(array_map(fn($v)=>array_intersect_key($v,array_flip(['request_id','company_code','environment','operation','state','site_uuid','plan_sha256','evidence_sha256','result_contract','original_313_certified'])), $r)));'''
    record={'contract':'mad4b.site-operation-receipt-observation.v1','state':'SOURCE_UNAVAILABLE',
        'observed_at':int(time.time()),'authorizing':False,'current_execution_proven':False,'scopes':{},'totals':{}}
    try:
        proc=subprocess.run(['/usr/bin/docker','exec','-u','www-data','php-wkgtkzta35wkkgouwt6ruljc',
            '/usr/local/bin/wp','--path=/var/www/html','--skip-themes','eval',code],
            capture_output=True,text=True,timeout=45,check=True)
        rows=json.loads(proc.stdout)
        if not isinstance(rows,list):raise ValueError('receipt inventory shape')
        totals, scopes=compare_site_receipts(rows,Path('/opt/mad4b-company-provisioning/reports/company-site-operations-20261108/receipts'))
        record.update(state='OBSERVED_HISTORICAL_RECEIPTS',totals=totals,scopes=scopes,observed_at=int(time.time()))
    except (OSError,ValueError,TypeError,KeyError,subprocess.SubprocessError):
        pass
    publish(record,OUTPUT.with_name('site-operation-receipts.json'))
    return record['state']

def main():
    sys.path.insert(0, str(ROOT))
    import registry
    try:
        current = registry.Registry(ROOT)
        record = observe(current, observe_worker(current), observe_central(current), observe_finalizer(current), observe_receipt_recovery(current))
        record = with_reviewed_candidates(record,current)
    except Exception:
        record = {'contract': CONTRACT, 'state': 'SOURCE_UNAVAILABLE',
                  'observed_at': int(time.time()), 'count': 0, 'operations': [],
                  'authorizing': False, 'execution_performed': False}
    publish(record)
    print(json.dumps({'state': record['state'], 'count': record['count'], 'catalog_context':context_observation(),'site_receipts':site_receipt_observation()}))

if __name__ == '__main__':
    main()
