"""Read-only coverage of a historical index by the original verified chain.

An index not in the chain is not proven invalid or valid. Current genesis
does not retroactively certify older indexes. No trust pins are changed.
"""
import json
from registry_provenance import verify_chain,sha,is_sha,need,digest

def coverage(census_raw,index_raw,policy_raw,pins,records,historical_sha256):
    need(is_sha(historical_sha256),'HISTORICAL_REGISTRY_DIGEST_INVALID')
    verified=verify_chain(census_raw,index_raw,policy_raw,pins,records)
    genesis=json.loads(census_raw)['existing_firstparty_registry_sha256']
    path=[genesis]+[r['next_index_sha256'] for r in records]
    present=historical_sha256 in path
    start=path.index(historical_sha256) if present else None
    return {'contract':'mad4b.original-v3.registry-provenance-coverage.v1',
            'state':'HISTORICAL_INDEX_COVERED' if present else 'HISTORICAL_INDEX_OUTSIDE_VERIFIED_CHAIN',
            'genesis_index_sha256':genesis,'current_index_sha256':verified['index_sha256'],
            'historical_index_sha256':historical_sha256,
            'verified_transition_count':verified['revision'],
            'historical_revision':start,
            'historical_index_covered':present,
            'signed_transition_digests':[digest(r) for r in records[start:]] if present else [],
            'current_registry_provenance_verified':True,
            'authorization_conferred':False,'incident_closed':False,
            'mutation_performed':False}
