"""Select candidate database transport from observed evidence, never grant it."""
import re
from compare import digest

HEX=re.compile(r'[a-f0-9]{64}')

def review(identity,scope,profile,network=None):
    key=identity['company']+':'+identity['environment']
    if (identity['environment'] not in ('staging','production')
        or scope.get('contract')!='mad4b.database.tls-host-scope-review.v1'
        or scope.get('target')!=key or scope.get('identity_sha256')!=digest(identity)
        or scope.get('authorizing') is not False or scope.get('mutation_performed') is not False
        or profile.get('target')!=key or profile.get('authorizing') is not False
        or profile.get('mutation_performed') is not False):
        raise ValueError('TRANSPORT_REVIEW_SCOPE_INVALID')
    state='CONNECTION_PROFILE_REQUIRED'
    blockers=[]
    candidate=None
    matched=False
    if not scope.get('host_scope_identity_matched'):
        state='EXACT_HOST_SCOPE_REQUIRED'
        blockers.append('host_scope_identity_missing')
    elif profile.get('state')!='CONNECTION_PROFILE_OBSERVED':
        blockers.append('admitted_connection_reader_required')
    else:
        endpoint=profile.get('endpoint_sha256')
        if not isinstance(endpoint,str) or not HEX.fullmatch(endpoint):
            raise ValueError('TRANSPORT_ENDPOINT_INVALID')
        observed=profile.get('observed_transport')
        configured=profile.get('configured_transport')
        tls=profile.get('tls_negotiated')
        if type(tls) is not bool:raise ValueError('TRANSPORT_TLS_OBSERVATION_INVALID')
        if network is not None and network.get('state')=='SHARED_LOCAL_BRIDGE_OBSERVED':
            if (network.get('contract')!='mad4b.database.network-boundary-observation.v1'
                or network.get('target')!=key or network.get('endpoint_sha256')!=endpoint
                or network.get('authorizing') is not False or network.get('mutation_performed') is not False
                or network.get('tls_negotiated') is not tls):
                raise ValueError('TRANSPORT_NETWORK_EVIDENCE_MISMATCH')
            matched=(network.get('native_endpoint_matched') is True
                and network.get('shared_local_bridge') is True
                and type(network.get('database_published_port_count')) is int
                and network['database_published_port_count']==0
                and network.get('established_tcp_peer_matched') is True)
        if observed=='unix_socket' and configured in ('explicit_local_unix_socket','implicit_localhost') and not tls:
            candidate='native_unix_socket'
            state='SOCKET_SESSION_REVIEW_REQUIRED'
        elif observed=='tcp' and tls:
            candidate='verified_tls'
            state='TLS_TRUST_ENROLLMENT_REQUIRED'
            blockers.append('original_ca_and_peer_binding_required')
            if profile.get('tls_version') not in ('TLSv1.2','TLSv1.3'):
                blockers.append('modern_tls_required')
        elif observed=='tcp' and configured in ('loopback_tcp_ipv4','loopback_tcp_ipv6'):
            candidate='native_loopback_tcp'
            state='LOOPBACK_SESSION_REVIEW_REQUIRED'
            blockers.append('exact_local_session_binding_required')
        elif observed=='tcp' and matched:
            candidate='native_container_bridge'
            state='BRIDGE_POLICY_REVIEW_REQUIRED'
            blockers.append('original_plaintext_network_policy_required')
        elif observed=='tcp':
            candidate='verified_tls'
            state='NETWORK_TLS_OR_ISOLATION_EVIDENCE_REQUIRED'
            blockers.append('network_isolation_or_verified_tls_required')
        else:
            state='TRANSPORT_CLASSIFICATION_REQUIRED'
            blockers.append('native_transport_unresolved')
        if profile.get('client_flags_present') is True:
            blockers.append('native_client_flags_review_required')
        blockers.append('dedicated_session_and_transaction_qualification_required')
    return {'contract':'mad4b.database.transport-policy-review.v1','target':key,
        'identity_sha256':digest(identity),'scope_review_sha256':digest(scope),
        'connection_observation_sha256':digest(profile),
        'network_observation_sha256':digest(network) if network is not None else None,
        'state':state,'candidate_transport':candidate,'blockers':blockers,
        'declared_bridge_evidence_matched':matched,
        'original_transport_policy_verified':False,'fresh_runtime_binding_verified':False,
        'plaintext_policy_approved':False,'operational_transaction_ready':False,
        'authorizing':False,'mutation_performed':False}

def fleet(registry,scopes,profiles,networks):
    return {key:review(identity,scopes[key],profiles[key],networks.get(key))
            for key,identity in sorted(registry.items()) if key in scopes and key in profiles}
