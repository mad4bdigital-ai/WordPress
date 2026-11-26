"""Source-only, pinned evidence hook; not a claim or execution route."""
from pathlib import Path
import sys
import registry

def receipt_only_evidence(index: registry.Registry, candidate: dict,
                          plan: dict) -> dict:
    """Verify a *new* signed recovery grant, then independently reread history.

    This operation NEVER re-applies code, never sends WordPress commands,
    cannot create a 305/312 grant, and cannot certify an Original 313 receipt.
    Only the enclosing Original 306 signed Claim + fresh Original 312 authority
    can reach this function. All referenced source is First-party SHA pinned.
    """
    operation='company.code.release.receipt.reconcile'
    registry.require(candidate['operation_id']==operation and
                     candidate['plan_sha256']==plan['plan_sha256'],
                     'RECOVERY_ORIGINAL_306_OPERATION_NOT_MATCHED')
    manifest=index.resolve(operation)
    registry.require(candidate.get('original_312_verified') is True and
                     candidate.get('state')=='ELIGIBLE_ORIGINAL_312_NOT_EXECUTED' and
                     candidate.get('execution_authorized') is False,
                     'RECOVERY_CURRENT_312_REVIEW_REQUIRED')
    deps={row['path']:row['sha256'] for row in manifest.get('dependencies',[])}
    source=index.root/'receipt-reconcile-v1/signed_recovery_admission.py'
    digest=deps.get('receipt-reconcile-v1/signed_recovery_admission.py')
    registry.require(isinstance(digest,str) and
                     registry.sha(registry.protected_file(
                         source,index.root,maximum=2_000_000))==digest,
                     'RECOVERY_FRESH_SIGNED_GRANT_VERIFIER_UNPINNED')
    for name in ('recovery_plan.py','historical_audit.py'):
        rel='receipt-reconcile-v1/'+name
        registry.require(registry.sha(registry.protected_file(index.root/rel,index.root,
                         maximum=2_000_000))==deps.get(rel),'RECOVERY_DEPENDENCY_DRIFT')
    root=str(source.parent)
    if root not in sys.path:sys.path.insert(0,root)
    for name in ('recovery_plan','historical_audit','signed_recovery_admission','host_handler','independent_readback'):
        if name in sys.modules:
            registry.require(Path(getattr(sys.modules[name],'__file__',''))==source.parent/(name+'.py'),
                             'RECOVERY_MODULE_ORIGIN_CONFLICT')
    import recovery_plan, signed_recovery_admission
    registry.require(Path(recovery_plan.__file__)==source.parent/'recovery_plan.py'
                     and Path(signed_recovery_admission.__file__)==source,
                     'RECOVERY_ADMISSION_IMPORTED_FROM_UNKNOWN_SOURCE')
    receipt=signed_recovery_admission.root_preclaim(
        plan,candidate['job_id'],candidate['command_sha256'])
    registry.require(receipt.get('state')=='CURRENT_SIGNED_RECEIPT_ONLY_GRANT_VERIFIED'
                     and receipt.get('new_grant_signed_by_existing_broker') is True
                     and receipt.get('original_313_certified') is False
                     and receipt.get('production_mutation_allowed') is False,
                     'RECOVERY_CURRENT_BROKER_AUTHORITY_NOT_VERIFIED')
    # The full original historical receipt, its signatures, current Git
    # postimage and the independent evidence source are verified again.
    handler=index.root/manifest['handler']['path']
    verifier=index.root/manifest['verifier']['path']
    registry.require(registry.sha(registry.protected_file(
                    handler,index.root,maximum=2_000_000))==manifest['handler']['sha256']
                     and registry.sha(registry.protected_file(
                    verifier,index.root,maximum=2_000_000))==manifest['verifier']['sha256'],
                     'RECOVERY_READBACK_HANDLERS_CHANGED')
    import host_handler, independent_readback
    registry.require(Path(host_handler.__file__)==handler and
                     Path(independent_readback.__file__)==verifier,
                     'RECOVERY_HOST_VERIFIER_NOT_PINNED')
    observation=host_handler.readback(plan)
    independently=independent_readback.verify(plan,observation)
    registry.require(independently.get('result_status')==
                     'RECEIPT_ONLY_POSTIMAGE_VERIFIED_PENDING_ORIGINAL_313'
                     and independently.get('original_313_certified') is False
                     and independently.get('no_production_mutation') is True
                     and observation.get('job_replayed') is False
                     and observation.get('new_recovery_grant_verified') is False,
                     'RECOVERY_READBACK_CANNOT_CERTIFY_OR_REPLAY')
    return {'contract':'mad4b.original306.receipt-only-evidence.v1',
            'state':'RECEIPT_ONLY_POSTIMAGE_VERIFIED_PENDING_ORIGINAL_313',
            'job_id':candidate['job_id'],
            'original_job_id':plan['original_job_id'],
            'plan_sha256':plan['plan_sha256'],
            'readback_sha256':observation['readback_sha256'],
            'original_313_certified':False,'production_mutation':False,
            'job_replayed':False,'authorizing':False,'reservation_created':False}
