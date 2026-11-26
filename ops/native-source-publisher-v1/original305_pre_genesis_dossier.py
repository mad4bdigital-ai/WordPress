"""Exact historical review dossier, not an approval or a recovery executor."""
import json
import sys
from pathlib import Path
from original305_incident_signed_review_v2 import canonical,digest,root_read,HOLD,INDEX,INDEX_PIN
from original305_hold_evidence import describe
from original305_registry_coverage import observe as coverage

def manifests(index):
    if index.get('installed_by_first_party') is not True:
        raise ValueError('HISTORICAL_INDEX_NOT_FIRSTPARTY')
    out={}
    for row in index['providers']:
        name=row['manifest'];path=Path(name)
        if (path.is_absolute() or '..' in path.parts or name in out
            or set(row)!={'manifest','sha256'}
            or len(row['sha256'])!=64 or any(c not in '0123456789abcdef' for c in row['sha256'])):
            raise ValueError('HISTORICAL_MANIFEST_REFERENCE_INVALID')
        out[name]=row['sha256']
    return out

def compare(old,mid,current):
    a,b,c=map(manifests,(old,mid,current))
    for field in ('contract','host_resource_312_public_key_b64','independent_verifier_public_key_b64'):
        if not old.get(field) or not old[field]==mid.get(field)==current.get(field):
            raise ValueError('HISTORICAL_ROLE_OR_CONTRACT_CHANGED')
    if not all(b.get(k)==v and c.get(k)==v for k,v in a.items()):
        raise ValueError('HISTORICAL_ORIGINAL_PROVIDER_CHANGED')
    return {'original_provider_count':len(a),'intermediate_provider_count':len(b),
            'current_provider_count':len(c),
            'original_manifests_preserved':True,
            'added_in_intermediate':sorted(b.keys()-a.keys()),
            'added_after_intermediate':sorted(c.keys()-b.keys()),
            'removed_after_intermediate':sorted(b.keys()-c.keys()),
            'changed_after_intermediate':sorted(k for k in b.keys()&c.keys() if b[k]!=c[k]),
            'recorded_role_pins_unchanged':True}

def assemble(raw_hold,raw_index,history,old,mid,cov,manifest_hashes):
    current=json.loads(raw_index);hold=digest(raw_hold);index=digest(raw_index)
    old_doc=json.loads(old);mid_doc=json.loads(mid);hist=json.loads(history)
    if (cov.get('current_registry_provenance_verified') is not True
        or cov.get('historical_index_covered') is not False
        or cov.get('historical_transition_documented') is not True
        or cov.get('historical_transition_signature_verified') is not False
        or cov.get('authorization_conferred') is not False
        or cov.get('hold_sha256')!=hold or cov.get('current_index_sha256')!=index
        or cov.get('historical_index_sha256')!=digest(old) or digest(old)!=INDEX_PIN
        or hist.get('contract')!='mad4b.original305.registry-transition-incident-evidence.v1'
        or hist.get('hold_sha256')!=hold or hist.get('authorizing') is not False
        or hist.get('release_authorized') is not False
        or hist.get('original_v8_index',{}).get('sha256')!=digest(old)
        or hist.get('v85_index',{}).get('sha256')!=digest(mid)
        or hist.get('v87_index',{}).get('sha256')!=index):
        raise ValueError('EXACT_PRE_GENESIS_EVIDENCE_REQUIRED')
    if manifests(current)!=manifest_hashes:
        raise ValueError('CURRENT_MANIFEST_READBACK_MISMATCH')
    marker=describe(raw_hold,index)
    result={'contract':'mad4b.original305.pre-genesis-review-dossier.v1',
            'state':'EVIDENCE_ASSEMBLED_NEEDS_ORIGINAL_INDEPENDENT_REVIEW',
            'hold_sha256':hold,'marker_version':marker['marker_version'],
            'reason_code':marker['reason_code'],'historical_index_sha256':digest(old),
            'intermediate_index_sha256':digest(mid),'current_index_sha256':index,
            'historical_report_sha256':digest(history),
            'provenance_coverage_sha256':digest(canonical(cov)),
            'manifest_comparison':compare(old_doc,mid_doc,current),
            'historical_transition_signature_verified':False,
            'exact_failed_attempt_nonce_available':False,
            'review_request_issued':False,'incident_closed':False,
            'automatic_retry_allowed':False,'host_release_authorized':False,
            'mutation_performed':False}
    return {**result,'dossier_sha256':digest(canonical(result))}

def observe():
    source=Path(__file__).resolve().parents[1]
    sys.path.insert(0,str(source/'central-execution-coordinator'))
    import registry_transition_observation as h
    def snapshot():
        return (root_read(HOLD,mode_private=True,max_bytes=4096),root_read(INDEX),
                root_read(h.D/'ORIGINAL305-REGISTRY-TRANSITION-REVIEW-20261124.json'),
                root_read(h.BASE),root_read(h.MID))
    before=snapshot()
    cov=coverage()
    expected=manifests(json.loads(before[1]))
    def current_hashes():
        return {k:digest(root_read(h.E/k,max_bytes=250000)) for k in expected}
    actual=current_hashes()
    result=assemble(*before,cov,actual)
    if snapshot()!=before or current_hashes()!=actual:
        raise ValueError('PRE_GENESIS_EVIDENCE_CHANGED_DURING_READ')
    return result

if __name__=='__main__':
    print(json.dumps(observe(),sort_keys=True))
