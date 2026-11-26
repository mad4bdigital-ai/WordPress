"""Read-only transport observations through existing admitted WordPress readers."""
import json
import re
from compare import digest
import live_inventory as live
from database_native_declarations import _collect_fixed,connection_profile_payload
from database_tls_host_scope import scope_review

TRANSPORTS={'explicit_local_unix_socket','implicit_localhost','loopback_tcp_ipv4',
 'loopback_tcp_ipv6','network_tcp_ipv4','network_tcp_ipv6','network_tcp_dns','unclassified'}
CA_NAMES={'DB_SSL_CA','MYSQL_SSL_CA','MYSQL_CLIENT_SSL_CA'}

def validate(doc,identity):
    if (not isinstance(doc,dict) or doc.get('contract')!='mad4b.database.connection-profile-observation.v1'
        or any(doc.get(k)!=identity[k] for k in ('site_uuid','origin','environment'))
        or doc.get('enrolled') is not True or doc.get('read_only') is not True
        or any(doc.get(k) is not False for k in ('authorizing','mutation_performed','ca_enrollment_verified','peer_identity_verified'))
        or not re.fullmatch('[a-f0-9]{64}',str(doc.get('endpoint_sha256','')))
        or doc.get('configured_transport') not in TRANSPORTS
        or doc.get('observed_transport') not in ('unix_socket','tcp','unknown')
        or any(type(doc.get(k)) is not bool for k in ('tls_negotiated','system_ca_file_available','client_flags_present'))
        or (doc.get('tls_version') not in ('TLSv1','TLSv1.1','TLSv1.2','TLSv1.3') if doc['tls_negotiated'] else doc.get('tls_version') is not None)
        or not isinstance(doc.get('ca_constant_names'),list)
        or any(not isinstance(k,str) or k not in CA_NAMES for k in doc['ca_constant_names'])):
        raise ValueError('DATABASE_CONNECTION_PROFILE_INVALID')
    return {k:doc[k] for k in ('configured_transport','observed_transport','tls_negotiated','tls_version',
        'ca_constant_names','system_ca_file_available','client_flags_present','endpoint_sha256')}

def collect(registry,policy,bindings,reader,key):
    identity=registry[key]
    scope=policy['scopes'].get(key)
    review=scope_review(registry,policy,key,local_bindings=bindings)
    out={'target':key,'state':'CONNECTION_PROFILE_NOT_OBSERVED','reader':None,
         'authorizing':False,'mutation_performed':False,'operational_transaction_ready':False}
    if not review['host_scope_identity_matched']:return out
    route=live.reader_selection(identity,scope,bindings.get(key))
    out['reader']=route
    if route in ('CENTRAL_SOURCE','ORIGINAL_LOCAL_WPCLI_READ'):
        doc=_collect_fixed(identity,policy,bindings.get(key),'database_connection_profile')
    elif route=='PINNED_STAGING_READ' and scope.get('allow_operator') is True:
        doc,_=reader.remote_wordpress_read(scope,identity['company'],identity['environment'],connection_profile_payload())
    else:return out
    out.update(validate(doc,identity),state='CONNECTION_PROFILE_OBSERVED',observation_sha256=digest(doc))
    return out

if __name__=='__main__':
    m,p=live.host_reader()
    registry=live.registered_environments()
    bindings=live.local_bindings(m)
    out={}
    for key in sorted(registry):
        try:out[key]=collect(registry,p,bindings,m,key)
        except Exception as e:
            out[key]={'target':key,'state':'CONNECTION_PROFILE_READ_FAILED','error_class':type(e).__name__,
                      'authorizing':False,'mutation_performed':False,'operational_transaction_ready':False}
    _,after=live.host_reader()
    if after!=p or live.registered_environments()!=registry or live.local_bindings(m)!=bindings:
        raise RuntimeError('ORIGINAL_SCOPE_CHANGED_DURING_OBSERVATION')
    print(json.dumps(out,indent=2))
