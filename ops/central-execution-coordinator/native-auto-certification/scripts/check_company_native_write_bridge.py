#!/usr/bin/env python3
"""Read-only live Original 305/312/313 -> Company Manager native write bridge.

Reuses the existing Central WP-CLI and Original worker. Never dispatches a Job,
signs a 312 heartbeat, writes a tenant, or invents a native 313 receipt.
"""
from __future__ import annotations
import datetime as dt
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile

PROJECT=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(PROJECT/"src"))
sys.path.insert(0,"/opt/mad4b-company-transport")
from reconcile.company_native_write_bridge import evaluate, WRITE_INTENTS

ROOT=Path("/opt/mad4b-company-provisioning/reports")
REGISTRY=Path("/opt/mad4b-company-transport/native-operator-v1/target-runtime-bindings.v1.json")
FULL_WPCLI=ROOT/"company-full-wpcli-policy-guard-current.json"
OUTPUT=ROOT/"company-native-original-provider-bridge-current.json"
ALLOWED=re.compile(r"^[a-z][a-z0-9-]{2,47}$")
ENV=re.compile(r"^(?:production|staging)$")


def read_json(path):
    if path.is_symlink() or not path.is_file():
        raise RuntimeError("NATIVE_SOURCE_READBACK_MISSING")
    return json.loads(path.read_text())


def site_report_path(company):
    # Legacy seed path is an evidence source, not a new native operator.
    return ROOT/"company-seed"/("wayfa-full-wpcli-readiness.json" if company=="wayfatours"
                                 else f"{company}-full-wpcli-readiness.json")


def scope_readiness(company,environment,site_uuid,now):
    # Missing legacy lineage is a per-scope negative result, not a fleet error.
    # Never synthesize positive enrollment, reuse another environment or skip
    # the original signed/preflight checks for an enrolled scope.
    path=site_report_path(company)
    if not path.exists() and not path.is_symlink():return {},None,'SCOPE_ENROLLMENT_EVIDENCE_MISSING'
    readiness=read_json(path)
    if not isinstance(readiness,dict):raise RuntimeError('ORIGINAL_ACCESS_REPORT_INVALID')
    if (readiness.get('company')!=company or readiness.get('environment')!=environment or readiness.get('target_uuid')!=site_uuid):
        return {},None,'SCOPE_ENROLLMENT_EVIDENCE_IDENTITY_MISMATCH'
    try:
        stamp=dt.datetime.fromisoformat(readiness['observed_utc']);age=(now-stamp).total_seconds()
    except (KeyError,TypeError,ValueError) as err:
        raise RuntimeError('ORIGINAL_ACCESS_REPORT_TIMESTAMP_MISSING') from err
    if age< -20 or age>1500:readiness=dict(readiness,access_active=False)
    return readiness,round(age,1),'SCOPE_ENROLLMENT_EVIDENCE_PRESENT'

def atomic_save(row):
    OUTPUT.parent.mkdir(parents=True,exist_ok=True)
    fd,tmp=tempfile.mkstemp(prefix=".native-original-bridge-",dir=OUTPUT.parent)
    try:
        with os.fdopen(fd,"w") as stream:
            os.fchmod(stream.fileno(),0o600)
            json.dump(row,stream,sort_keys=True,ensure_ascii=False,indent=2)
            stream.write("\n")
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(tmp,OUTPUT)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)


def original_readback(company,environment):
    from central_wpcli_runtime import central_wp
    quoted_company=json.dumps(company)
    quoted_env=json.dumps(environment)
    php=(
        f"$company={quoted_company};$env={quoted_env};"
        "$output=['central_origin'=>home_url(),'preflights'=>[],'certificates'=>[],'entitlements'=>[]];"
        "$manager=MAD4B_Company_Operation_Admission_V1::manager_id();"
        "$owner=MAD4B_Manager_Auto_Write_V1::enrolled_owner();"
        "foreach(['content.write','strategy.write','operations.write','commerce.write'] as $op){"
        "$output['preflights'][$op]=MAD4B_Company_Native_Write_Executor_V1::preflight_status($company,$env,$op);"
        "$output['certificates'][$op]=MAD4B_Company_Native_Write_Executor_V1::certified_status($company,$env,$op);"
        "$en=$manager!=='' && $owner>0 ? MAD4B_Manager_Auto_Write_V1::entitlement($manager,$company,$op,$owner) : [];"
        "$output['entitlements'][$op]=['assignment_authorized'=>($en['assignment_authorized']??false)===true,"
        "'manager_membership_active'=>($en['manager_membership_active']??false)===true,"
        "'company_binding_verified'=>($en['company_binding_verified']??false)===true,"
        "'execution_target_site_uuid'=>$en['execution_target_site_uuid']??null,"
        "'execution_target_environment'=>$en['execution_target_environment']??null];"
        "}echo wp_json_encode($output,JSON_UNESCAPED_SLASHES);"
    )
    p=subprocess.run(central_wp()+["eval",php],capture_output=True,text=True,
                     timeout=90,check=False)
    if p.returncode:
        raise RuntimeError("CENTRAL_ORIGINAL_WPCLI_READBACK_DENIED")
    try:
        output=json.loads(p.stdout.strip().splitlines()[-1])
    except (ValueError,IndexError) as err:
        raise RuntimeError("CENTRAL_ORIGINAL_WPCLI_CONTRACT_INVALID") from err
    if output.get("central_origin")!="https://tours.dev.mad4b.com":
        raise RuntimeError("NOT_ORIGINAL_CENTRAL_STAGING")
    return output


def run():
    if os.geteuid()!=0:
        raise RuntimeError("HOST_READ_ONLY_ROOT_REQUIRED")
    registry=read_json(REGISTRY)
    if registry.get("contract")!="mad4b.company-native-target-runtime-bindings.v1":
        raise RuntimeError("UNTRUSTED_NATIVE_ORIGINAL_TARGET_REGISTRY")
    guard=read_json(FULL_WPCLI)
    if guard.get("contract")!="mad4b.reconcile.full-wpcli-policy-guard.v1":
        raise RuntimeError("ORIGINAL_FULL_WPCLI_GUARD_MISSING")
    checks=guard.get("checks") or {}
    if checks.get("policy_invariants_pass") is not True:
        raise RuntimeError("ORIGINAL_WPCLI_POLICY_REGRESSION")
    now=dt.datetime.now(dt.timezone.utc)
    results={}
    for key,site in (registry.get("targets") or {}).items():
        company,sep,env=key.partition(":")
        if not sep or not ALLOWED.fullmatch(company) or not ENV.fullmatch(env):
            raise RuntimeError("INVALID_ORIGINAL_SITE_REGISTRY_ENTRY")
        uuid=site.get("site_uuid")
        origin=site.get("canonical_origin")
        if not isinstance(uuid,str) or not isinstance(origin,str):
            raise RuntimeError("UNBOUND_ORIGINAL_TARGET")
        observed=original_readback(company,env)
        readiness,age,lineage_state=scope_readiness(company,env,uuid,now)
        result=evaluate(
            company=company,environment=env,site_uuid=uuid,canonical_origin=origin,
            exact_preflights=observed["preflights"],original_transport=readiness,
            original_worker=checks,original_313=observed["certificates"],
            manager_entitlements=observed["entitlements"],
        )
        result["source_report_age_seconds"]=age
        result["enrollment_evidence_state"]=lineage_state
        if lineage_state!='SCOPE_ENROLLMENT_EVIDENCE_PRESENT':
            for scope in result['scopes'].values():
                scope['blockers'].append(lineage_state)
        results[key]=result
    output={
        "contract":"mad4b.company-native-original-provider-bridge-observation.v1",
        "observed_utc":now.isoformat(),
        "original_executor_reused":True,
        "target_count":len(results),
        "targets":results,
        "jobs_submitted":False,"new_authority_minted":False,
        "production_mutated":False,
    }
    atomic_save(output)
    return output


if __name__=="__main__":
    try:
        data=run()
        print(json.dumps({
            "contract":data["contract"],"target_count":data["target_count"],
            "states":{k:{i:v["state"] for i,v in x["scopes"].items()}
                      for k,x in data["targets"].items()},
            "jobs_submitted":False,"production_mutated":False,
            "report":str(OUTPUT),
        },sort_keys=True))
    except (OSError,ValueError,TypeError,RuntimeError,subprocess.TimeoutExpired) as err:
        msg=str(err)
        if not re.fullmatch("[A-Z][A-Z0-9_]{3,95}",msg):
            msg="ORIGINAL_PROVIDER_READBACK_NOT_CONFIRMED"
        print(json.dumps({"state":"READBACK_NOT_ACCEPTED","reason":msg,
                          "jobs_submitted":False,"production_mutated":False}))
        sys.exit(2)
