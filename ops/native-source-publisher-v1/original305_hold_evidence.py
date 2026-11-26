"""Versioned, non-authorizing HOLD evidence reader for original supervisor V1/V7/V8.
A marker is an observation, not an authenticated attempt or approval.
"""
import json
import re
from original305_incident_signed_review_v2 import root_read,digest,HOLD,INDEX
import original305_hold_triage_v2 as triage

PREFIX='mad4b.original305-enrolled-readiness-supervisor.v'
LEGACY={'contract','state','reason_code','automatic_retry_allowed'}
V8=LEGACY|{'attempt_started_epoch','observed_epoch','issuer_sha256',
           'registry_sha256','detail_code','exact_attempt_nonce_available'}
HASH=re.compile('[a-f0-9]{64}')
CODE=re.compile('[A-Z][A-Z0-9_]{3,119}')

def unique(pairs):
    out={}
    for k,v in pairs:
        if k in out:raise ValueError('DUPLICATE_HOLD_FIELD')
        out[k]=v
    return out

def describe(raw,current_registry_sha256):
    if not isinstance(raw,bytes) or not 0<len(raw)<=4096:
        raise ValueError('HOLD_BYTES_INVALID')
    if not isinstance(current_registry_sha256,str) or not HASH.fullmatch(current_registry_sha256):
        raise ValueError('CURRENT_REGISTRY_DIGEST_INVALID')
    doc=json.loads(raw,object_pairs_hook=unique)
    if not isinstance(doc,dict) or doc.get('contract') not in tuple(PREFIX+v for v in ('1','7','8')):
        raise ValueError('UNKNOWN_HOLD_CONTRACT')
    version=int(doc['contract'].rsplit('v',1)[1])
    if (set(doc)!=(V8 if version==8 else LEGACY)
        or doc['state']!='AMBIGUOUS_SIGNED_WRITE_HOLD'
        or doc['automatic_retry_allowed'] is not False
        or not isinstance(doc['reason_code'],str) or not CODE.fullmatch(doc['reason_code'])):
        raise ValueError('HOLD_FIELDS_INVALID')
    evidence=None
    if version==8:
        if (any(type(doc[k]) is not int or doc[k]<=0 for k in ('attempt_started_epoch','observed_epoch'))
            or any(not isinstance(doc[k],str) or not HASH.fullmatch(doc[k]) for k in ('issuer_sha256','registry_sha256'))
            or not isinstance(doc['detail_code'],str) or not CODE.fullmatch(doc['detail_code'])
            or doc['exact_attempt_nonce_available'] is not False):
            raise ValueError('V8_ATTEMPT_EVIDENCE_INVALID')
        evidence={k:doc[k] for k in ('attempt_started_epoch','observed_epoch','issuer_sha256','registry_sha256','detail_code')}
        evidence.update(clock_order_consistent=doc['observed_epoch']>=doc['attempt_started_epoch'],
                        recorded_registry_matches_current=doc['registry_sha256']==current_registry_sha256,
                        recorded_issuer_independently_verified=False)
    return {'contract':'mad4b.original305.hold-evidence-observation.v1',
            'state':'ATTEMPT_EVIDENCE_RECORDED' if evidence else 'LEGACY_HOLD_WITHOUT_ATTEMPT_EVIDENCE',
            'marker_version':version,'hold_sha256':digest(raw),'reason_code':doc['reason_code'],
            'current_registry_sha256':current_registry_sha256,'attempt_evidence':evidence,
            'exact_failed_attempt_nonce_available':False,'attempt_signature_verified':False,
            'incident_closed':False,'automatic_retry_allowed':False,
            'host_release_authorized':False,'mutation_performed':False}

def observe():
    before=root_read(HOLD,mode_private=True,max_bytes=4096)
    index=root_read(INDEX)
    result=describe(before,digest(index))
    observed=triage.check()
    if (observed.get('legacy_hold_present') is not True
        or observed.get('legacy_hold_sha256')!=result['hold_sha256']
        or any(observed.get(k) is not False for k in
               ('signer_invoked','wordpress_changed','hold_cleared','host_release_authorized'))
        or root_read(HOLD,mode_private=True,max_bytes=4096)!=before
        or root_read(INDEX)!=index):
        raise ValueError('HOLD_EVIDENCE_CHANGED_OR_UNVERIFIED')
    return {**result,'wordpress_readback_state':observed.get('wordpress_readback_state'),
            'signed_readiness_admitted':observed.get('signed_readiness_admitted') is True}

if __name__=='__main__':
    print(json.dumps(observe(),sort_keys=True))
