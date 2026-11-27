#!/usr/bin/env python3
"""Discover and verify every enrolled provider without loading execution hooks."""
from pathlib import Path
import importlib.util
import json

source=Path(__file__).resolve().parents[1]/'registry.py'
installed=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
spec=importlib.util.spec_from_file_location('mad4b_source_registry_compat',source)
module=importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


def check(condition, reason):
    if not condition:
        raise AssertionError(reason)


def review(root):
    # Registry validates protected source bytes, dependency hashes and schemas.
    # Do not import a handler, load a provider hook, inspect stored jobs, or
    # invoke any admission/execution interface.
    r=module.Registry(root)
    index=module.checked_json(root/'index.json',root)
    summary=r.summary()
    names=summary['enrolled_operations']
    check(bool(names) and len(names)==len(index['providers']), 'ENROLLED_INVENTORY_INCOMPLETE')
    check(names==sorted(r.manifests), 'ENROLLED_SUMMARY_DRIFT')
    for flag in ('grant_issued','job_issued','execution_performed','central_313_receipt_issued'):
        check(summary.get(flag) is False, 'READBACK_NOT_NONAUTHORIZING:'+flag)
    for name in names:
        p=r.resolve(name)
        cmd=p['command']
        check(p['operation_id']==name and cmd['bound_operation_id']==name,
              'OPERATION_BINDING_DRIFT:'+name)
        schema=r.evidence_definition(name)
        check(schema['schema_id']==p['evidence_schema'] and
              r.evidence_fields(name)==schema['fields'], 'EVIDENCE_SCHEMA_DRIFT:'+name)
        digests=[]
        for plan in ('a'*64,'b'*64):
            if cmd['format']==module.DATABASE_FORMAT:
                ref=r.database_reference(name,plan)
                check(ref=={'format':cmd['format'],'operation_id':name,'plan_sha256':plan},
                      'DATABASE_REFERENCE_DRIFT:'+name)
                check(p.get('execution_enabled') is False,'DATABASE_REFERENCE_ENABLED:'+name)
                try:
                    r.command_argv(name,plan)
                except module.RegistryDenied:
                    pass
                else:
                    raise AssertionError('DATABASE_REFERENCE_AS_ARGV:'+name)
                expected=module.sha(module.canonical(ref))
            else:
                argv=[*cmd['prefix'],cmd['flag']+plan]
                check(r.command_argv(name,plan)==argv,'COMMAND_REFERENCE_DRIFT:'+name)
                expected=module.sha(json.dumps(argv,separators=(',',':'),ensure_ascii=False).encode())
            digest=r.command_sha256(name,plan)
            check(digest==expected,'COMMAND_DIGEST_DRIFT:'+name)
            digests.append(digest)
        check(digests[0]!=digests[1],'PLAN_BINDING_COLLISION:'+name)
        try:
            r.command_sha256(name,'invalid-plan-hash')
        except module.RegistryDenied:
            pass
        else:
            raise AssertionError('INVALID_PLAN_ACCEPTED:'+name)
        print('PASS original_pinned_provider',name,'v',p['version'],cmd['format'],
              'evidence_fields',len(schema['fields']))
    check(len(r.independent_verifier_public_key)==32,'ORIGINAL313_PIN_MISSING')
    check(r.host_resource_312_public_key and
          r.host_resource_312_public_key!=r.independent_verifier_public_key,
          'HOST312_PIN_NOT_INDEPENDENT')
    if any(r.resolve(n)['command']['format']==module.HOST_ANCHOR_FORMAT for n in names):
        check(r.host_anchor_312_public_key and
              r.host_anchor_312_public_key not in (r.host_resource_312_public_key,
                                                   r.independent_verifier_public_key),
              'HOST_ANCHOR312_PIN_NOT_INDEPENDENT')
        print('PASS separate_host_anchor312_signer_pin_preserved')
    print('PASS separate_host312_signer_pin_preserved')
    print('PASS original_independent_verifier_pin_preserved')
    print('REGISTRY_ENROLLED_READBACK=PASSED providers='+str(len(names))+
          ' no_grant_no_job_no_write')


if __name__=='__main__':
    review(installed)
