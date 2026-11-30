#!/usr/bin/env python3
"""Non-authorizing dependency review. Existing schedulers and original gates remain owners."""
import hashlib,json,time
from fractions import Fraction

def maintenance_order(rows,now,periods,starvation=1800):
    # Only the original scheduler may dispatch. No approval state can change
    # eligibility of independent maintenance or authorize an Original job.
    eligible=[(k,v) for k,v in rows.items() if now>=v['due'] and now>=v.get('retry_after',0) and not v.get('pending')]
    def key(item):
        k,v=item;late=now-v['due'];period=periods.get(k,900)
        return (0,-late,k) if late>=starvation else (1,-Fraction(late,period),v['due'],k)
    return [k for k,_ in sorted(eligible,key=key)]

def next_release_action(nodes, transition, identity):
    """One advisory action for the central release; original admission remains authoritative."""
    by_id={n['id']:n for n in nodes}
    order=('original305','local_source','source_guards','release')
    for key in order:
        n=by_id[key]
        if n['state']=='observed_ready':continue
        reason=n['blockers'][0] if n['blockers'] else 'EXACT_EVIDENCE_REQUIRED'
        documented=(key=='original305' and reason=='ORIGINAL_REGISTRY_CHANGED_HOLD'
            and transition.get('state')=='DOCUMENTED_REGISTRY_TRANSITION_AWAITING_INDEPENDENT_REVIEW'
            and transition.get('authorization_conferred') is False
            and transition.get('registry_sha256')==identity.get('registry_sha256')
            and transition.get('hold_sha256')==identity.get('hold_sha256'))
        if documented:action='ORIGINAL_FIRSTPARTY_HOLD_INCIDENT_REVIEW';owner='original_incident_authority'
        elif key=='original305':action='REVIEW_CURRENT_ORIGINAL305_EVIDENCE';owner='original_incident_authority'
        elif key=='local_source':action='REVIEW_SELECTED_LOCAL_CANDIDATE';owner='technical_operator'
        elif key=='source_guards':action='REVIEW_EXACT_ORIGINAL_SOURCE';owner='original_source_authority'
        else:action='OBTAIN_EXACT_INDEPENDENT_RELEASE_CERTIFICATE_AND_INTENT';owner='original_release_authority'
        return {'node':key,'action':action,'owner':owner,'observed_blockers':n['blockers'],
                'later_nodes':list(order[order.index(key)+1:]),'automatic_dispatch':False,'authorization_conferred':False}
    return {'node':None,'action':'OBSERVE_EXISTING_ORIGINAL_EXECUTOR','owner':'original_executor','later_nodes':[], 'automatic_dispatch':False,'authorization_conferred':False}

def evaluate(source,observations,optional):
    nodes=[]
    def node(key,phase,state,blockers=(),depends=()):
        nodes.append({'id':key,'phase':phase,'state':state,'blockers':sorted(set(blockers)),'depends_on':list(depends),'dispatch_allowed_by_review':False})
    rows=observations['observations'];missing={x['source'] for x in observations['unavailable_sources']}
    incident=[r for r in rows if r['phase']=='incident_review'];guards=[r for r in rows if r['phase']=='source_parity'];scopes=[r for r in rows if r['phase']=='scope_observation']
    good305=len(incident)==1 and incident[0]['checks'].get('signed_readiness_observed') is True and incident[0]['checks'].get('observation_fresh') is True and 'original305' not in missing
    node('original305','incident','observed_ready' if good305 else 'await_original_evidence', [b for r in incident for b in r['blockers']] or ([] if good305 else ['ORIGINAL305_EVIDENCE_UNAVAILABLE']))
    policy=source.get('release_checkout_policy','exact_development_checkout_v1')
    matches=(source.get('selected_checkout_verified') is True if policy=='locked_release_snapshot_v1' else policy=='exact_development_checkout_v1' and source['head_matches_candidate'] is True and source['git_clean'] is True) and source['external_remotes_present'] is False
    # A current source receipt is evidence for review, not a verified release checkout.
    # Do not promote the new selector into release readiness.
    if policy=='host_selected_ref_v1':
        matches=False
    source_reason=('SOURCE_PREFLIGHT_REFRESH_REQUIRED' if policy=='host_selected_ref_v1' and source.get('head_matches_candidate') is False
                   else 'EXACT_RELEASE_ARTIFACT_REVIEW_REQUIRED' if policy=='host_selected_ref_v1'
                   else 'LOCAL_SOURCE_SELECTION_REVIEW_REQUIRED')
    node('local_source','source','observed_ready' if matches else 'candidate_review_required', [] if matches else [source_reason])
    goodguards=len(guards)==8 and all(r['checks'].get('source_matches_pinned_reference') is True and r['checks'].get('observation_fresh') is True for r in guards) and 'original_guards' not in missing
    node('source_guards','source','observed_ready' if goodguards else 'independent_source_review_required',[b for r in guards for b in r['blockers']] or ([] if goodguards else ['GUARD_EVIDENCE_UNAVAILABLE']))
    for target in sorted({r['scope']['target'] for r in scopes}):
        group=[r for r in scopes if r['scope']['target']==target];fresh=len(group)==4 and all(r['checks'].get('observation_fresh') is True for r in group)
        ready=fresh and all(r['checks'].get('original312_ready_at_observation') is True for r in group)
        if fresh and target=='tours-central:staging' and all('CENTRAL_SELF_HOSTED_NATIVE_PRINCIPAL_SEPARATE_FROM_TENANT_305' in r['blockers'] for r in group):
            node('312:'+target,'scope','not_applicable_tenant_path',(),())
            node('313:'+target,'verification','separate_host_verification_required',['CENTRAL_HOST_PATH_REVIEW_REQUIRED'],())
            continue
        node('312:'+target,'scope','observed_ready' if ready else 'await_original_observation' if not fresh else 'scope_review_required',[b for r in group for b in r['blockers'] if b!='ORIGINAL_NATIVE_WRITE_NOT_CERTIFIED'],())
        # Historical receipt does not satisfy current release certification.
        node('313:'+target,'verification','independent_current_receipt_required',['CURRENT_EXACT_OPERATION_RECEIPT_REQUIRED'],('312:'+target,))
    if not scopes or 'original312_313' in missing:node('312_313_evidence','scope','await_original_observation',['ORIGINAL_LIFECYCLE_EVIDENCE_UNAVAILABLE'])
    node('release','release','await_original_authority',['INDEPENDENT_RELEASE_CERTIFICATE_AND_OWNER_INTENT_REQUIRED'],('original305','local_source','source_guards'))
    for key,row in sorted(optional['tasks'].items()):
        node('optional:'+key,'maintenance','running' if row['pending'] else 'due_existing_scheduler' if row['due_in_seconds']<=0 else 'scheduled', ['STARVATION_OBSERVED'] if row['starved'] else [])
    # Fingerprint only semantic review state, not timestamps or volatile counters.
    identity={k:source.get(k) for k in ('selected_candidate','selected_artifact_sha256','registry_sha256','hold_sha256','release_checkout_policy')}
    if policy!='locked_release_snapshot_v1':identity['development_head']=source.get('development_head')
    identity['references']=[(x['component'],x['live_sha256'],x['pinned_sha256']) for x in source.get('original_references',[])]
    transition=observations.get('registry_transition',{'state':'REGISTRY_TRANSITION_EVIDENCE_UNAVAILABLE','authorization_conferred':False})
    primary=next_release_action(nodes,transition,identity)
    stable=json.dumps({'nodes':nodes,'source_identity':identity,'primary_release_action':primary},sort_keys=True,separators=(',',':')).encode()
    # One action queue: permanent evidence gates are not transient retries.
    groups={}
    for n in nodes:
        if n['phase']=='maintenance' or n['state'] in ('observed_ready','not_applicable_tenant_path'):continue
        for reason in n['blockers']:
            groups.setdefault(reason,[]).append(n['id'])
    actions=[{'reason':k,'affected_nodes':v,'policy':'observe_existing_publisher' if k in ('OBSERVATION_STALE','ORIGINAL_LIFECYCLE_EVIDENCE_UNAVAILABLE','ORIGINAL305_EVIDENCE_UNAVAILABLE','GUARD_EVIDENCE_UNAVAILABLE') else 'await_new_exact_evidence','automatic_dispatch':False} for k,v in sorted(groups.items())]
    return {'contract':'mad4b.execution-dependency-review.v1','registry_transition_observation':transition,'primary_release_action':primary,'action_groups':actions,'dependency_fingerprint':hashlib.sha256(stable).hexdigest(),'nodes':nodes,'observation_only':True,'original_scheduler_unchanged':True,'new_wpcli_processes':0,'dispatch_attempted':False,'write_authorized':False}

def run(optional=None):
    from original_execution_observations import run as originals
    from unified_source_inventory import run as source_inventory
    # Advisory only: optional scheduler state is an independent input. No dispatch
    # and no invocation of the old scheduler from the integration checkout.
    result=evaluate(source_inventory(False),originals(),{'tasks':{}} if optional is None else optional)
    result['optional_scheduler_observation']='UNAVAILABLE' if optional is None else 'SUPPLIED_OBSERVATION'
    return result
if __name__=='__main__':print(json.dumps(run(),indent=2))
