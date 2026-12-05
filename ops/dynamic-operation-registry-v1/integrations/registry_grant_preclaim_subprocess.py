#!/usr/bin/env python3
"""Validate an exact signed Original 312 release grant in a fresh fenced process.

Read-only admission; never reserves, claims or executes the original Job.
"""
import contextlib
import importlib.util
import json
from pathlib import Path
import re
import sys

BASE=Path(__file__).resolve().parent
HEX32=re.compile(r'^[a-f0-9]{32}$')
HEX64=re.compile(r'^[a-f0-9]{64}$')

def verify(root,lock_path,plan_store,release_plans,release_grants,job,command_sha):
    if not isinstance(job,str) or not HEX32.fullmatch(job) or not isinstance(command_sha,str) or not HEX64.fullmatch(command_sha):
        return False
    spec=importlib.util.spec_from_file_location('_grant_fence_policy',BASE/'registry_fence_policy.py')
    policy=importlib.util.module_from_spec(spec);spec.loader.exec_module(policy)
    policy.assert_enrolled_lock(lock_path)
    spec=importlib.util.spec_from_file_location('_grant_pinned_session',BASE/'registry_pinned_import.py')
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    with module.fenced_session(root,lock_path) as (session,provider):
        index,_,_=provider
        # The provider's module graph is already pinned to one root inode.
        from worker_adapter import indexed_plans
        with contextlib.redirect_stdout(sys.stderr):
            rows=session.run_checked(indexed_plans,index,plan_store)
            entry=rows.get(command_sha)
            if not isinstance(entry,dict) or entry.get('operation')!='company.code.release':return False
            plan=entry.get('plan')
            if not isinstance(plan,dict) or not HEX64.fullmatch(str(plan.get('plan_sha256',''))):return False
            m=session.run_checked(index.resolve,'company.code.release')
            if m.get('version',0)<3 or not isinstance(m.get('dependencies'),list) or len(m['dependencies'])<3:return False
            company_root=index.root/'company-code-release-v1'
            if str(company_root) not in sys.path:sys.path.insert(0,str(company_root))
            import company_code_release as release
            import original_313_host_handler as host_handler
            if (Path(getattr(release,'__file__',''))!=company_root/'company_code_release.py'
                or Path(getattr(host_handler,'__file__',''))!=company_root/'original_313_host_handler.py'):
                return False
            pinned=Path(release_plans)/(plan['plan_sha256']+'.json')
            if host_handler.trusted_load(pinned)!=plan:return False
            policy_config=release.trusted_config(release.POLICY_PATH)
            release.confirm_plan(plan,policy_config,expect_preimage=True)
            release.assert_runtime_binding(plan,policy_config)
            grant=host_handler.trusted_load(Path(release_grants)/(job+'.json'))
            if grant.get('original_job_id')!=job:return False
            release.verify_grant(plan,policy_config,grant,'apply')
            session.verify_active()
            return True

if __name__=='__main__':
    if len(sys.argv)!=8:raise SystemExit('USAGE: root lock plan_store release_plans release_grants job sha')
    with contextlib.redirect_stdout(sys.stderr):
        approved=verify(*[Path(arg) for arg in sys.argv[1:6]],sys.argv[6],sys.argv[7])
    print(json.dumps({'approved':approved},sort_keys=True))
