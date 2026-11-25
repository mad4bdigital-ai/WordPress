"""Fixed external identity diagnostic through Original v146, no generic execution."""
import importlib.util
import json
import os
import re
import stat
from pathlib import Path

V146=Path('/opt/mad4b-company-transport/host-authority-v146-external-sites-readonly/external_host_evidence.py')
def original():
    st=V146.lstat()
    if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077:
        raise ValueError('ORIGINAL_EXTERNAL_READER_UNTRUSTED')
    spec=importlib.util.spec_from_file_location('mad4b_original_v146_identity',V146)
    m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
    return m

def inspect_identity(target,site_uuid,source=None):
    if not re.fullmatch(r'[a-z][a-z0-9-]{2,47}:(staging|production)',target):
        raise ValueError('EXACT_COMPANY_ENVIRONMENT_REQUIRED')
    if not re.fullmatch(r'[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}',site_uuid):
        raise ValueError('EXACT_SITE_UUID_REQUIRED')
    if os.geteuid()!=0:raise ValueError('ROOT_OPERATOR_REQUIRED')
    m=source or original()
    sites=[s for s in m.SITES if s[0]+':'+s[1]==target and s[3]==site_uuid]
    if len(sites)!=1:raise ValueError('EXACT_ORIGINAL_SITE_NOT_REGISTERED')
    site=sites[0]
    v=m.load_v144()
    host_id=site[2]
    if host_id=='hosting-2':
        h=v.host2_fixed_probe(network=True)
        verified=all(h.get(k) is True for k in ('identity_pinned','ssh_authenticated','fixed_diagnostic_shell_verified'))
        host=v.HOSTING2
    else:
        reg=v.original_registry()
        h=reg.check_host(host_id,use_network=True)
        verified=all(h.get(k) is True for k in ('pinned_identity','ssh_authenticated','verified_shell_permission'))
        host=reg.HOSTS[host_id]
    if not verified:raise ValueError('ORIGINAL_PINNED_HOST_UNVERIFIED')
    central=m.central_registry()
    policy=json.loads(m.trusted(m.POLICY))
    if policy.get('contract')!='mad4b.native-vps-operator.v1':raise ValueError('ORIGINAL_POLICY_INVALID')
    result=m.validate(m.remote(host,site),central.get(target,{}),policy.get('scopes',{}).get(target,{}),site)
    if result.get('host_write_authorized') is not False or result.get('host_company_binding_readonly_verified') is not True:
        raise ValueError('ORIGINAL_READBACK_INVALID')
    return {'contract':'mad4b.host-cli-external-identity.v1','target':target,'site_uuid':site_uuid,
        'original_readback':result,'operation':'identity.read','write_authorized':False,'execution_authorized':False,
        'grants_issued':0,'mutation_performed':False}
