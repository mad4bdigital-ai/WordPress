"""Read-only coverage of TLS endpoint binding in original company/host scope.
A proposed metadata field is not an enrolled trust policy. No connections or grants.
"""
import json
import re
from compare import digest
from database_endpoint_review import validate_wp
import live_inventory as live

HASH = re.compile(r'[a-f0-9]{64}')
BINDING_FIELDS = ('native_host_sha256', 'endpoint_sha256', 'ca_sha256')

def scope_review(registry, policy, key, wp=None, tls=None, *, local_bindings=None):
    identity = registry.get(key)
    if (not isinstance(identity, dict) or
        key != identity.get('company', '') + ':' + identity.get('environment', '') or
        identity.get('environment') not in ('staging', 'production') or
        not identity.get('site_uuid') or not identity.get('origin')):
        raise ValueError('EXACT_REGISTERED_ENVIRONMENT_REQUIRED')
    if (policy.get('contract') != 'mad4b.native-vps-operator.v1' or
        policy.get('revoked') is not False or not isinstance(policy.get('scopes'), dict)):
        raise ValueError('ORIGINAL_HOST_POLICY_REQUIRED')
    scope = policy['scopes'].get(key)
    pairs = (('site_uuid','site_uuid'), ('canonical_origin','origin'))
    exact = False
    identity_source = None
    state = 'HOST_SCOPE_MISSING_OR_MISMATCHED'
    local = (local_bindings or {}).get(key)
    if isinstance(scope, dict):
        conflict = any(k in scope and scope[k] != identity[v] for k,v in pairs)
        if not conflict and all(scope.get(k) == identity[v] for k,v in pairs):
            exact = True
            identity_source = 'original_host_scope'
        elif not conflict and live.reader_selection(identity,scope,local) == 'ORIGINAL_LOCAL_WPCLI_READ':
            # A local identity binding is the existing native reader's source;
            # it supplements absent fields, never overrides conflicting fields.
            exact = True
            identity_source = 'original_local_runtime_binding'
        elif not conflict:
            state = 'HOST_SCOPE_IDENTITY_INCOMPLETE'
    declared = False
    matched = False
    if exact:
        # Candidate field name for a future reviewed host-policy extension.
        # Its presence never proves original signer enrollment.
        binding = scope.get('database_tls_binding')
        state = 'ORIGINAL_SCOPE_CA_BINDING_NOT_DECLARED'
        if binding is not None:
            if (not isinstance(binding, dict) or set(binding) != set(BINDING_FIELDS)
                or not all(isinstance(v,str) and HASH.fullmatch(v) for v in binding.values())):
                raise ValueError('DATABASE_TLS_SCOPE_BINDING_INVALID')
            declared = True
            state = 'DECLARED_CA_BINDING_NEEDS_ENDPOINT_OBSERVATION'
            if wp is not None and tls is not None:
                validate_wp(wp,identity)
                if (tls.get('contract') != 'mad4b.original313.database-tls-endpoint-review.v1'
                    or tls.get('state') != 'DECLARED_ENDPOINT_AND_TLS_OBSERVED'
                    or tls.get('declared_binding_matched') is not True
                    or tls.get('authorizing') is not False
                    or tls.get('mutation_performed') is not False
                    or tls.get('original_trust_enrollment_verified') is not False):
                    raise ValueError('DATABASE_TLS_OBSERVATION_INVALID')
                # The endpoint review must expose the host digest as well as
                # the CA/endpoint digests, or the evidence is incomplete.
                matched = all(tls.get(k)==binding[k] for k in BINDING_FIELDS) and wp['endpoint_sha256']==binding['endpoint_sha256']
                state = 'DECLARED_SCOPE_BINDINGS_MATCH' if matched else 'DECLARED_SCOPE_BINDINGS_MISMATCH'
    return {'contract':'mad4b.database.tls-host-scope-review.v1','target':key,
        'identity_sha256':digest(identity),'host_policy_sha256':digest(policy),
        'state':state,'host_scope_identity_matched':exact,
        'identity_source':identity_source,
        'host_scope_direct_identity_matched':identity_source=='original_host_scope',
        'local_runtime_identity_matched':identity_source=='original_local_runtime_binding',
        'ca_binding_declared':declared,'declared_observations_matched':matched,
        'original_ca_enrollment_verified':False,'operational_transaction_ready':False,
        'authorizing':False,'mutation_performed':False}

def coverage(registry,policy,*,local_bindings=None):
    return {k:scope_review(registry,policy,k,local_bindings=local_bindings) for k,v in sorted(registry.items())
            if v.get('environment') in ('staging','production') and v.get('site_uuid') and v.get('origin')}

if __name__=='__main__':
    m,policy=live.host_reader()
    registry=live.registered_environments()
    bindings=live.local_bindings(m)
    print(json.dumps(coverage(registry,policy,local_bindings=bindings),indent=2))
