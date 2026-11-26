"""Project historical incident coverage using the existing Original V3 chain.
The current incident context is independently observed, never approved here.
"""
import json
import sys
from pathlib import Path
from original305_incident_signed_review_v2 import (
    current_incident_context,root_read,HOLD,INDEX,INDEX_PIN,digest)

def observe():
    source=Path(__file__).resolve().parents[1]
    old=list(sys.path)
    try:
        sys.path[:0]=[str(source/'native-v3-registrar'),str(source/'central-execution-coordinator')]
        import root_intake as registrar
        from registry_provenance_coverage import coverage
        from registry_provenance import load_transitions
        journal=registrar.STORE.parent/'registry-provenance-transitions'
        def snapshot():
            return (root_read(HOLD,mode_private=True,max_bytes=4096),
                    registrar.root_blob(INDEX),registrar.root_blob(registrar.CENSUS),
                    registrar.root_blob(registrar.POLICY),load_transitions(journal))
        before=snapshot()
        pins=registrar.firstparty_pins()
        context=current_incident_context()
        result=coverage(before[2],before[1],before[3],pins,before[4],INDEX_PIN)
        if (snapshot()!=before or context.get('legacy_hold_sha256')!=digest(before[0])
            or context.get('registry_sha256')!=result['current_index_sha256']
            or context.get('current_registry_provenance_verified') is not True
            or context.get('incident_closed') is not False
            or context.get('host_release_authorized') is not False):
            raise ValueError('INCIDENT_PROVENANCE_CONTEXT_CHANGED_OR_UNVERIFIED')
        return {**result,'hold_sha256':digest(before[0]),
                'historical_transition_documented':context['historical_transition_documented'],
                'historical_transition_signature_verified':result['historical_index_covered'] and
                    result['historical_revision']<result['verified_transition_count'],
                'review_request_issued':False,'automatic_retry_allowed':False,
                'host_release_authorized':False,
                'next_action':'ORIGINAL_INDEPENDENT_INCIDENT_REVIEW' if result['historical_index_covered']
                    else 'INDEPENDENT_REVIEW_OF_PRE_GENESIS_EVIDENCE_REQUIRED'}
    finally:
        sys.path[:]=old
if __name__=='__main__':
    print(json.dumps(observe(),sort_keys=True))
