"""Shared observational execution envelope; never an execution ticket or grant."""
from __future__ import annotations
CONTRACT='mad4b.execution-observation.v1'

def envelope(*,operation,target,environment,transport,phase,state,checks,blockers=()):
    if environment not in ('staging','production'):raise ValueError('INVALID_OBSERVATION_ENVIRONMENT')
    if not all(isinstance(v,str) and v for v in (operation,target,transport,phase,state)):raise ValueError('INVALID_OBSERVATION_IDENTITY')
    if not isinstance(checks,dict) or not all(isinstance(k,str) and type(v) is bool for k,v in checks.items()):raise ValueError('INVALID_OBSERVATION_CHECKS')
    if not isinstance(blockers,(tuple,list)) or not all(isinstance(v,str) and v for v in blockers):raise ValueError('INVALID_OBSERVATION_BLOCKERS')
    return {'contract':CONTRACT,'operation':operation,'scope':{'target':target,'environment':environment},'transport':transport,'phase':phase,'native_state':state,'checks':dict(checks),'blockers':list(blockers),'observation_only':True,'execution_authorization_conferred':False,'write_authorization_conferred':False,'independent_receipt_issued':False}

def mcp_inspect(result):
    target=result['target'];environment=target.rsplit(':',1)[-1]
    checks={k:result[k] for k in ('initialize_pass','tools_list_pass','read_tool_pass') if k in result}
    failure=result.get('diagnostic_failure') or {}; reason=result.get('read_tool_error') or failure.get('code')
    return envelope(operation='mcp_inspect_readonly',target=target,environment=environment,transport=result['transport'],phase=failure.get('phase') or ('read_tool' if 'read_tool_pass' in checks else 'tools_list'),state=result['state'],checks=checks,blockers=[reason] if reason else ([result['state']] if not all(checks.values()) else []))

def release_review(result):
    native=result['original_router'];plan=native.get('plan') or {};observed=native['state']=='observed';checks={'candidate_selection_matches':result['selection_matches'],'source_integrity_passed':observed and plan.get('source_integrity_passed') is True,'release_certified':observed and plan.get('release_certified') is True,'eligible_to_install_on_site':observed and plan.get('eligible_to_install_on_site') is True}
    blockers=plan.get('blockers',[]) if observed else [native.get('code','original_router_observation_failed')]
    # Add review blockers without rewriting the original router's own result.
    guard=result.get('original_guard_transition_review')
    if isinstance(guard,dict):
        checks['original_guard_no_transition_required']=guard.get('state')=='NO_TRANSITION_REQUIRED'
        if not checks['original_guard_no_transition_required']:
            blockers=list(blockers)+['original_guard_review:'+str(guard.get('state','OBSERVATION_UNAVAILABLE'))]
    resources=result.get('unified_resource_review')
    if isinstance(resources,dict):
        checks['complete_resource_reconciliation_verified']=resources.get('complete_reconciliation_verified') is True
        if not checks['complete_resource_reconciliation_verified']:
            blockers=list(blockers)+['unified_resource_reconciliation_incomplete']
    return envelope(operation='local_release_review',target=result['site']+':staging',environment='staging',transport='host_pinned_local_git',phase='source_review',state=native['state'],checks=checks,blockers=blockers)
