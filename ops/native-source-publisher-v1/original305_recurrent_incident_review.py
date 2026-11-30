"""Distinguish a later Original305 HOLD from an archived exact incident.
Read-only evidence, never an incident closure or authority.
"""
import json
from pathlib import Path
import original305_incident_signed_review_v2 as review
import original305_hold_triage_v2 as triage

ARCHIVE=Path('/opt/mad4b-company-provisioning/reports/original305-incident-reconcile-20261118')

def classify(context,observation,receipt,archived_bytes):
    prior=receipt.get('evidence',{})
    old=review.digest(archived_bytes)
    current=context.get('legacy_hold_sha256')
    if (receipt.get('contract')!='mad4b.original305.manually-reviewed-signed-readiness-hold.v1'
        or receipt.get('state')!='ORIGINAL305_AMBIGUOUS_READINESS_INCIDENT_ARCHIVED'
        or receipt.get('original_hold_archived') is not True or prior.get('hold_sha256')!=old
        or receipt.get('original305_grants_created')!=0
        or receipt.get('production_content_mutated') is not False):
        raise ValueError('ARCHIVED_INCIDENT_EVIDENCE_INVALID')
    if (context.get('current_registry_provenance_verified') is not True
        or context.get('historical_transition_documented') is not True
        or context.get('roles_verified')!=['original305','original312','original313']
        or not isinstance(current,str) or not review.HEX64.fullmatch(current)
        or observation.get('legacy_hold_sha256')!=current
        or observation.get('legacy_hold_present') is not True):
        raise ValueError('CURRENT_INCIDENT_EVIDENCE_UNVERIFIED')
    for obj,keys in ((context,('historical_transition_signature_verified','incident_closed','host_release_authorized')),
                     (observation,('hold_cleared','signer_invoked','wordpress_changed','host_release_authorized'))):
        if any(obj.get(k) is not False for k in keys):
            raise ValueError('NONAUTHORIZING_OBSERVATION_REQUIRED')
    return {'contract':'mad4b.original305.recurrent-incident-review.v1',
            'state':'DISTINCT_RECURRENT_HOLD' if old!=current else 'ARCHIVED_PREIMAGE_REAPPEARED',
            'current_hold_sha256':current,'prior_archived_hold_sha256':old,
            'current_registry_sha256':context['registry_sha256'],
            'prior_receipt_applies_to_current_hold':False,
            'wordpress_readback_state':observation.get('wordpress_readback_state'),
            'timer_enabled':observation.get('timer_state')=='enabled',
            'signed_readiness_admitted':observation.get('signed_readiness_admitted') is True,
            'historical_transition_signature_verified':False,
            'exact_failed_attempt_nonce_available':False,
            'next_action':'ORIGINAL_FIRSTPARTY_EXACT_INCIDENT_REVIEW',
            'incident_closed':False,'automatic_retry_allowed':False,
            'host_release_authorized':False,'mutation_performed':False}

def observe():
    before=review.root_read(review.HOLD,mode_private=True,max_bytes=4096)
    context=review.current_incident_context()
    observed=triage.check()
    receipt=json.loads(review.root_read(ARCHIVE/'reconciliation-receipt.json',mode_private=True))
    sha=receipt.get('evidence',{}).get('hold_sha256')
    if not isinstance(sha,str) or not review.HEX64.fullmatch(sha):
        raise ValueError('ARCHIVE_DIGEST_INVALID')
    archived=review.root_read(ARCHIVE/('original305-readiness-ambiguous-write-HOLD-'+sha+'.json'),
                              mode_private=True,max_bytes=4096)
    if (review.root_read(review.HOLD,mode_private=True,max_bytes=4096)!=before
        or review.digest(before)!=context.get('legacy_hold_sha256')
        or review.digest(review.root_read(review.INDEX))!=context.get('registry_sha256')):
        raise ValueError('INCIDENT_CHANGED_DURING_REVIEW')
    return classify(context,observed,receipt,archived)

if __name__=='__main__':
    print(json.dumps(observe(),sort_keys=True))
