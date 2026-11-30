#!/usr/bin/env python3
"""Read-only review front door for the existing local release router."""
import argparse,json,re,subprocess,sys
from pathlib import Path
from diagnostic_execution_contract import release_review as execution_observation
from release_impact_review import review
from unified_source_inventory import run as source_inventory, source_observation
from release_snapshot_review import check as snapshot_review
from guard_baseline_review import safe_observe as guard_baseline_review, lifecycle_observe, original_guard_transition_observe, ORIGINAL_TRANSITION_CONTRACT, canonical, digest, PROPOSED_OPERATION, trusted_control
BASE=Path('/opt/mad4b/operations/execution-preflight')
ROUTER=Path('/opt/mad4b-company-provisioning/bin/mad4b-release-router')
HISTORICAL_INDEX=Path('/opt/mad4b-company-provisioning/local-git/selected-unified-control-plane-candidate.json')
SITES=('are','etg')

def original_plan(site):
    if site not in SITES: raise ValueError('invalid_staging_target')
    try:
        p=subprocess.run([str(ROUTER),'plan','--site',site,'--source','local-git'],capture_output=True,text=True,timeout=45)
        if p.returncode:
            reason=p.stderr.strip().removeprefix('BLOCKED: ')
            return {'state':'blocked','code':reason if re.fullmatch('[a-z0-9_]{1,100}',reason) else 'original_router_failed','exit_code':p.returncode}
        return {'state':'observed','plan':json.loads(p.stdout)}
    except (OSError,ValueError,subprocess.TimeoutExpired):
        return {'state':'unavailable','code':'original_router_observation_failed'}

def combine(site,head,selected,router,impact):
    plan=router.get('plan') or {};verified=router.get('state')=='observed' and plan.get('selected_source_sha')==selected and plan.get('source_integrity_passed') is True
    return {'contract':'mad4b.release-review-plan.v1','site':site,'current_head':head,'selected_head':selected,'development_head_matches':head==selected,'selection_matches':verified,'original_router':router,'impact_review':impact,'review_only':True,'authorizing':False,'mutation_performed':False,'next_action':'follow_original_router_plan_and_independent_approval' if verified else 'original_candidate_selection_review'}

def attach_original_guard_review(result, observation):
    """One review front door; do not change the original router's verdict."""
    valid=False
    if isinstance(observation,dict):
        body=dict(observation);sha=body.pop('review_sha256',None)
        valid=(observation.get('contract')==ORIGINAL_TRANSITION_CONTRACT
               and isinstance(sha,str) and sha==digest(canonical(body))
               and observation.get('review_only') is True
               and all(observation.get(k) is False for k in ('independent_transition_signature_verified',
                   'authorizing','baseline_changed','release_approved','mutation_performed'))
               and observation.get('state') in ('NO_TRANSITION_REQUIRED','AWAITING_INDEPENDENT_TRANSITION_REVIEW',
                   'BLOCKED_TRANSITION_OPERATION_NOT_ADVERTISED','BLOCKED_ORIGINAL_CATALOG_UNAVAILABLE'))
    if not valid:
        result['original_guard_transition_review']={'state':'OBSERVATION_UNAVAILABLE','review_only':True,'authorizing':False}
        result['original_guard_review_handoff']=None
        return result
    result['original_guard_transition_review']=observation
    if observation['state']=='NO_TRANSITION_REQUIRED':
        result['original_guard_review_handoff']=None
        return result
    request={'contract':'mad4b.release-guard-review-handoff.v1','proposed_operation':PROPOSED_OPERATION,
             'review_sha256':observation['review_sha256'],'current_head':result['current_head'],
             'selected_head':result['selected_head'],'state':observation['state'],
             'original_catalog_advertised':observation.get('transition_operation_advertised') is True,
             'review_only':True,'operation_registered':False,'request_submitted':False,
             'independent_signature_verified':False,'authorizing':False,'release_approved':False,
             'mutation_performed':False}
    result['original_guard_review_handoff']={**request,'handoff_sha256':digest(canonical(request))}
    return result


def attach_guard_behavior_review(result, evidence):
    """Attach a descriptive test receipt to its exact guard generation only.

    A receipt is self-reported review evidence, not an independent certificate.
    Do not change the original router verdict or infer authorization.
    """
    handoff=result.get('original_guard_review_handoff')
    state='EVIDENCE_NOT_SUPPLIED' if evidence is None else 'EVIDENCE_INVALID_OR_STALE'
    summary={'state':state,'review_only':True,'authorizing':False,
             'independent_certification_verified':False,'full_behavioral_coverage_verified':False}
    if isinstance(handoff,dict) and isinstance(evidence,dict):
        counts=evidence.get('test_counts'); artifacts=evidence.get('artifact_sha256')
        valid=(evidence.get('contract')=='mad4b.original-guard-behavioral-review-observation.v1'
            and evidence.get('source_transition_review_sha256')==handoff.get('review_sha256')
            and all(evidence.get(k) is False for k in ('independent_certification','authorizing',
                'baseline_changed','release_approved','runtime_modified'))
            and isinstance(counts,dict) and 0<len(counts)<=128
            and all(isinstance(k,str) and re.fullmatch('[a-z0-9_-]{1,80}',k) and type(v) is int and 0<v<=100000 for k,v in counts.items())
            and isinstance(artifacts,dict) and 0<len(artifacts)<=128
            and all(isinstance(k,str) and 0<len(k)<=240 and isinstance(v,str) and re.fullmatch('[a-f0-9]{64}',v) for k,v in artifacts.items()))
        if valid:
            summary.update(state='MATCHED_REPORTED_TEST_EVIDENCE',test_counts=dict(counts),
                evidence_sha256=digest(canonical(evidence)),artifact_digests_verified=False,
                source_transition_review_sha256=handoff['review_sha256'])
            request=dict(handoff);request.pop('handoff_sha256',None)
            request['behavior_review_evidence_sha256']=summary['evidence_sha256']
            result['original_guard_review_handoff']={**request,'handoff_sha256':digest(canonical(request))}
    result['original_guard_behavior_review']=summary
    return result

def run(site, guard_behavior_evidence=None):
    if site not in SITES: raise ValueError('invalid_staging_target')
    source=source_observation()
    head=source['development_head'];selected=source['selected_candidate']
    router=original_plan(site)
    index=json.loads(HISTORICAL_INDEX.read_text())
    try:
        old=Path(index['canonical_build_dir']); new=BASE/('local-checks-'+head[:7]); impact=review(old,new)
        if impact['previous_source']!=selected or impact['current_source']!=head: raise ValueError('review_source_mismatch')
        impact={'state':'verified_local_artifact_comparison','result':impact}
    except (OSError,ValueError,KeyError):
        impact={'state':'unavailable','code':'exact_candidate_comparison_unavailable'}
    result=combine(site,head,selected,router,impact)
    result['historical_release_candidate']=index['exact_local_commit_sha']
    result['source_selection_state']=source['source_selection_state']
    try:
        source=source_inventory(False)
        if source['development_head']!=head or source['selected_candidate']!=selected:raise ValueError('source_inventory_generation_mismatch')
        result['unified_source']={'state':'observed','selected_repository':source['selected_repository'],'selected_branch':source['selected_branch'],'source_selection_state':source['source_selection_state'],'development_head':head,'selected_candidate':selected,'release_checkout_policy':source['release_checkout_policy'],'selected_checkout_verified':source['selected_checkout_verified'],'registry_sha256':source['registry_sha256'],'hold_reason':source['hold_reason'],'reference_count':len(source['original_references']),'reference_verified_count':sum(x['reference_integrity'] for x in source['original_references']),'live_matches_count':sum(x['source_state']=='matches_pinned_reference' for x in source['original_references'])}
    except (OSError,ValueError,KeyError,subprocess.SubprocessError):
        result['unified_source']={'state':'unavailable','code':'source_inventory_not_verified'}
    try:
        result['release_snapshot_review']=snapshot_review()
    except (OSError,ValueError,KeyError,subprocess.SubprocessError):
        result['release_snapshot_review']={'state':'unavailable','release_authorized':False}
    # Fleet guard review is an independent observation, never a target grant.
    result['fleet_guard_baseline_review']=guard_baseline_review()
    result['fleet_guard_baseline_lifecycle']=lifecycle_observe(result['fleet_guard_baseline_review'],head,selected)
    try:
        guard_review=original_guard_transition_observe()
    except (OSError,ValueError,KeyError,TypeError,AttributeError,subprocess.SubprocessError):
        guard_review=None
    attach_original_guard_review(result,guard_review)
    attach_guard_behavior_review(result,guard_behavior_evidence)
    # Preserve existing target selection; use original company registry and readers.
    try:
        sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'company-reconcile/resource-inventory-v1'))
        import unified_resource_review as resources
        registry=resources.live.registered_environments()
        key={'are':'all-royal-egypt:staging','etg':'egypt-tour-gates:staging'}[site]
        observed=resources.observe_target(registry[key],registry)
        result['unified_resource_review']=resources.combine(head,registry,{key:observed})
    except (OSError,ValueError,KeyError,TypeError,RuntimeError,ImportError,subprocess.SubprocessError):
        result['unified_resource_review']={'state':'OBSERVATION_UNAVAILABLE','authorizing':False,'complete_reconciliation_verified':False}

    if source_observation()['development_head']!=head:raise ValueError('source_changed_during_review')
    result['execution_observation']=execution_observation(result)
    return result

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--site',required=True,choices=SITES)
    p.add_argument('--guard-behavior-evidence',type=Path,help='Optional root-controlled, absolute review receipt path; never a certificate')
    a=p.parse_args()
    evidence=None
    if a.guard_behavior_evidence is not None:
        try:
            raw=trusted_control(a.guard_behavior_evidence)
            if len(raw)>262144:raise ValueError('review_receipt_too_large')
            evidence=json.loads(raw)
        except (OSError,ValueError,TypeError):
            evidence={}
    print(json.dumps(run(a.site,evidence),indent=2))
