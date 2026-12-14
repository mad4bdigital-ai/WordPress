#!/usr/bin/env python3
"""Verify actual loaded function owners against the reviewed source tree.

The original discovery/admission gate remains exact-byte based. A migrated
native module is eligible only if it actually owns all observed functions
and the reviewed source bytes match; stale or missing copies never pass.
"""
import hashlib,json,re,sys
from pathlib import Path

FUNCTIONS={
 'lazy': {'mad4b_secondary_grid_lazy_ajax_parity_proven','mad4b_secondary_grid_lazy_parent_condition_proven'},
 'governor': {'mad4b_render_query_generation_for_id','mad4b_render_query_market_identity','mad4b_render_query_sensitive_semantics'},
}
PATHS={
 'lazy': {'wp-content/mu-plugins/mad4b-secondary-listing-lazy.php',
          'wp-content/plugins/mad4b-platform/modules/presentation/secondary-listing-lazy.php'},
 'governor': {'wp-content/mu-plugins/mad4b-render-query-governor.php',
              'wp-content/plugins/mad4b-cache-lifecycle/includes/render-governor/mad4b-render-query-governor.php'},
}

def verify(observation,source,live,mount,*,origin,environment):
    if (not isinstance(observation,dict) or observation.get('contract')!='mad4b.native-lazy.runtime-owner-observation.v1'
        or observation.get('root')!='/var/www/html'
        or observation.get('origin')!=origin or observation.get('environment')!=environment
        or observation.get('publication_authorized') is not False
        or observation.get('mutation_performed') is not False):
        raise ValueError('RUNTIME_OWNER_IDENTITY_UNVERIFIED')
    if live.resolve()!=live or source.resolve()!=source or mount!=str(live):
        raise ValueError('RUNTIME_OWNER_MOUNT_UNVERIFIED')
    owners=observation.get('owners')
    if not isinstance(owners,dict) or set(owners)!=set(FUNCTIONS):
        raise ValueError('RUNTIME_OWNER_GROUPS_UNVERIFIED')
    verified={}
    for group,names in FUNCTIONS.items():
        rows=owners[group]
        if not isinstance(rows,dict) or set(rows)!=names:
            raise ValueError('RUNTIME_OWNER_FUNCTIONS_UNVERIFIED')
        identities=set()
        for row in rows.values():
            if not isinstance(row,dict) or set(row)!={'path','sha256'}:
                raise ValueError('RUNTIME_OWNER_ROW_INVALID')
            path,digest=row['path'],row['sha256']
            if not isinstance(path,str) or path not in PATHS[group] or not isinstance(digest,str) or not re.fullmatch('[a-f0-9]{64}',digest):
                raise ValueError('RUNTIME_OWNER_PATH_UNVERIFIED')
            identities.add((path,digest))
        if len(identities)!=1:raise ValueError('RUNTIME_OWNER_SPLIT')
        path,digest=identities.pop()
        for root,label in ((source,'REVIEWED_SOURCE'),(live,'LIVE_MOUNT')):
            p=root/path
            if p.resolve()!=p or not p.is_file():
                raise ValueError(label+'_OWNER_MISSING:'+group)
            if hashlib.sha256(p.read_bytes()).hexdigest()!=digest:
                raise ValueError(label+'_OWNER_DIGEST_MISMATCH:'+group)
        verified[group]={'path':path,'sha256':digest}
    return {'contract':'mad4b.native-lazy.runtime-owner-review.v1','state':'verified',
            'owners':verified,'publication_authorized':False,'mutation_performed':False}

def main():
    if len(sys.argv)!=6:raise SystemExit('usage: source live mount origin environment')
    try:
        observation=json.load(sys.stdin)
        result=verify(observation,Path(sys.argv[1]),Path(sys.argv[2]),sys.argv[3],
                      origin=sys.argv[4],environment=sys.argv[5])
    except (OSError,ValueError,TypeError,AttributeError) as exc:
        # Only fixed locally generated reasons; never echo JSON or provider errors.
        reason='RUNTIME_OWNER_VERIFICATION_FAILED'
        allowed={'RUNTIME_OWNER_IDENTITY_UNVERIFIED','RUNTIME_OWNER_MOUNT_UNVERIFIED',
                 'RUNTIME_OWNER_GROUPS_UNVERIFIED','RUNTIME_OWNER_FUNCTIONS_UNVERIFIED',
                 'RUNTIME_OWNER_ROW_INVALID','RUNTIME_OWNER_PATH_UNVERIFIED','RUNTIME_OWNER_SPLIT'}
        allowed.update(prefix+'_'+kind+':'+group for prefix in ('REVIEWED_SOURCE','LIVE_MOUNT')
                       for kind in ('OWNER_MISSING','OWNER_DIGEST_MISMATCH') for group in FUNCTIONS)
        if isinstance(exc,ValueError) and str(exc) in allowed:reason=str(exc)
        print('HOLD: '+reason,file=sys.stderr)
        raise SystemExit(8)
    print(json.dumps(result,sort_keys=True))

if __name__=='__main__':main()
