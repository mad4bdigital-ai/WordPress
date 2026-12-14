#!/usr/bin/env python3
"""Candidate replacement for the existing asset-staging service, not activation.

An explicit root-private scope list is required. The existing observer owns
its scheduler and global browser lock itself; do not nest the old coordinator.
No route is admitted, no legacy evidence is reused, no certificate is issued.
"""
import argparse,json,os,stat
from pathlib import Path
from asset_observation_dispatch import ROOT,dispatch,read_state,review
from environment_target import catalogue
from registered_asset_scope import scope_environment

CONFIG=ROOT/'service-scopes.json'
CONTRACT='mad4b.asset-observation-service-scopes.v1'

def read_config(path=CONFIG):
    if path.parent.resolve()!=path.parent:raise ValueError('ASSET_SERVICE_CONFIG_PARENT_ALIAS')
    st=path.parent.stat()
    if not stat.S_ISDIR(st.st_mode) or st.st_uid!=0 or stat.S_IMODE(st.st_mode)!=0o700:
        raise ValueError('ASSET_SERVICE_CONFIG_PARENT_NOT_PRIVATE')
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC)
    with os.fdopen(fd,'rb') as f:
        st=os.fstat(f.fileno())
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077 or not 0<st.st_size<=65536:
            raise ValueError('ASSET_SERVICE_CONFIG_NOT_PRIVATE')
        raw=f.read(65537);after=os.fstat(f.fileno())
        if len(raw)!=st.st_size or (st.st_size,st.st_mtime_ns)!=(after.st_size,after.st_mtime_ns):
            raise ValueError('ASSET_SERVICE_CONFIG_DRIFT')
    return parse_config(json.loads(raw))

def parse_config(doc):
    if not isinstance(doc,dict) or set(doc)!={'contract','scopes','limit'} or doc['contract']!=CONTRACT:
        raise ValueError('ASSET_SERVICE_CONFIG_CONTRACT')
    scopes=doc['scopes'];limit=doc['limit']
    if not isinstance(scopes,list) or not 1<=len(scopes)<=128 or type(limit) is not int or not 1<=limit<=4:
        raise ValueError('ASSET_SERVICE_CONFIG_BUDGET')
    for scope in scopes:scope_environment(scope)
    if len(scopes)!=len(set(scopes)):raise ValueError('ASSET_SERVICE_SCOPE_DUPLICATE')
    return scopes,limit

def execute(config,apply=False):
    scopes,limit=config
    if not apply:return review(catalogue(),scopes,read_state(ROOT))
    return dispatch(scopes,limit,service_cycle=True)

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--dispatch',action='store_true');a=p.parse_args()
    result=execute(read_config(),apply=a.dispatch)
    if a.dispatch and result.get('state') in ('deferred_shared_slot','deferred_resource_budget'):
        # Preserve the existing coordinator's precise no-child marker and
        # exit status so the parent can bind it to the systemd invocation.
        reason='LOCK' if result['state']=='deferred_shared_slot' else 'CPU'
        print('MAD4B_BROWSER_QA_DEFERRED_'+reason+' job=asset-staging')
        raise SystemExit(75)
    print(json.dumps(result,sort_keys=True))
    if a.dispatch and result.get('state')=='hold_uncertain_dispatch':raise SystemExit(1)

if __name__=='__main__':main()
