"""Observe original local runtime network metadata; no route or TLS exemption."""
import json
import subprocess
import time
import re
import hashlib
import ipaddress
from compare import digest
import live_inventory as live
from database_backup_target import original_operator
from database_schema_capture import target_key,available_read
from database_native_declarations import _collect_fixed
from database_connection_coverage import validate
from database_wordpress_endpoint import verify_selected_endpoint
from database_tls_host_scope import scope_review

HEX=re.compile(r'[a-f0-9]{64}')

def inspect(kind,identifier,template):
    if kind not in ('container','network') or not HEX.fullmatch(identifier):
        raise ValueError('EXACT_DOCKER_METADATA_SCOPE_REQUIRED')
    result=subprocess.run(['/usr/bin/docker',kind,'inspect','--format',template,identifier],
                          capture_output=True,text=True,timeout=10,check=False)
    if result.returncode or len(result.stdout)>65536:
        raise ValueError('DOCKER_METADATA_UNAVAILABLE')
    return json.loads(result.stdout)

def snapshot(target):
    app=target['target_container_id']; db=target['database_container_id']
    if app==db:raise ValueError('DISTINCT_RUNTIME_CONTAINERS_REQUIRED')
    def container(identifier):
        networks=inspect('container',identifier,'{{json .NetworkSettings.Networks}}')
        mode=inspect('container',identifier,'{{json .HostConfig.NetworkMode}}')
        if not isinstance(networks,dict) or not isinstance(mode,str):
            raise ValueError('DOCKER_NETWORK_METADATA_INVALID')
        ids={row.get('NetworkID') for row in networks.values() if isinstance(row,dict)}
        if len(ids)!=len(networks) or not all(isinstance(n,str) and HEX.fullmatch(n) for n in ids):
            raise ValueError('DOCKER_NETWORK_IDENTITY_INVALID')
        addresses={}
        for row in networks.values():
            addresses[row['NetworkID']]={}
            for family,field,cls in [('ipv4','IPAddress',ipaddress.IPv4Address),('ipv6','GlobalIPv6Address',ipaddress.IPv6Address)]:
                address=row.get(field)
                if address:
                    ip=cls(address)
                    addresses[row['NetworkID']][family]=hashlib.sha256(ip.packed.hex().encode('ascii')).hexdigest()
        return sorted(ids),mode,addresses
    a,am,aa=container(app);b,bm,ba=container(db)
    ports=inspect('container',db,'{{json .NetworkSettings.Ports}}')
    if ports is not None and not isinstance(ports,dict):
        raise ValueError('DOCKER_PORT_METADATA_INVALID')
    shared=[]
    for n in sorted(set(a)&set(b)):
        driver=inspect('network',n,'{{json .Driver}}')
        internal=inspect('network',n,'{{json .Internal}}')
        scope=inspect('network',n,'{{json .Scope}}')
        if not isinstance(driver,str) or type(internal) is not bool or not isinstance(scope,str):
            raise ValueError('DOCKER_NETWORK_METADATA_INVALID')
        shared.append({'network_sha256':digest(n),'driver':driver,'internal':internal,'scope':scope,
                       'app_ipv4_sha256':aa.get(n,{}).get('ipv4'),'database_ipv4_sha256':ba.get(n,{}).get('ipv4'),
                       'app_ipv6_sha256':aa.get(n,{}).get('ipv6'),'database_ipv6_sha256':ba.get(n,{}).get('ipv6')})
    return {'app_network_count':len(a),'database_network_count':len(b),
            'app_host_network':am=='host','database_host_network':bm=='host',
            'database_published_port_count':sum(bool(v) for v in (ports or {}).values()),
            'shared_networks':shared}

def review(identity,target,profile,metadata,endpoint):
    key=target_key(target,identity)
    if (target.get('read_only') is not True or target.get('native_execution_performed') is not False
        or endpoint.get('native_schema_selection_verified') is not True
        or endpoint.get('endpoint_sha256')!=profile['endpoint_sha256']):
        raise ValueError('EXACT_NATIVE_ENDPOINT_NOT_VERIFIED')
    shared=metadata['shared_networks']
    local=any(n['driver']=='bridge' and n['scope']=='local' for n in shared)
    no_publish=metadata['database_published_port_count']==0
    candidate=local and no_publish and not metadata['app_host_network'] and not metadata['database_host_network']
    peer=profile.get('established_tcp_peer')
    family=peer.get('family') if isinstance(peer,dict) else None
    matched=[n for n in shared if family in ('ipv4','ipv6')
             and isinstance(peer.get('source_sha256'),str) and HEX.fullmatch(peer['source_sha256'])
             and isinstance(peer.get('peer_sha256'),str) and HEX.fullmatch(peer['peer_sha256'])
             and peer['source_sha256']==n.get('app_'+family+'_sha256')
             and peer['peer_sha256']==n.get('database_'+family+'_sha256')
             and n['driver']=='bridge' and n['scope']=='local']
    exact=len(matched)==1
    return {'contract':'mad4b.database.network-boundary-observation.v1',
      'target':identity['company']+':'+identity['environment'],
      'state':'SHARED_LOCAL_BRIDGE_OBSERVED' if candidate else 'NETWORK_BOUNDARY_REVIEW_REQUIRED',
      'native_target_sha256':digest(key),'endpoint_sha256':profile['endpoint_sha256'],
      'native_endpoint_matched':True,'shared_local_bridge':local,'shared_internal_network_count':sum(n['internal'] for n in shared),
      'database_published_port_count':metadata['database_published_port_count'],
      'app_network_count':metadata['app_network_count'],'database_network_count':metadata['database_network_count'],
      'network_metadata_sha256':digest(metadata),'tls_negotiated':profile['tls_negotiated'],
      'established_ipv4_peer_matched':exact and family=='ipv4',
      'established_ipv6_peer_matched':exact and family=='ipv6',
      'established_tcp_peer_matched':exact,
      'matched_network_internal':matched[0]['internal'] if exact else None,
      'actual_packet_route_verified':False,'network_isolation_verified':False,
      'plaintext_policy_approved':False,'operational_transaction_ready':False,
      'authorizing':False,'mutation_performed':False}

def collect(registry,policy,bindings,key,op):
    identity=registry[key];scope=policy['scopes'].get(key,{})
    if (not scope_review(registry,policy,key,local_bindings=bindings)['host_scope_identity_matched']
        or live.reader_selection(identity,scope,bindings.get(key)) not in ('CENTRAL_SOURCE','ORIGINAL_LOCAL_WPCLI_READ')
        or policy.get('allow_raw_sql') is not True or scope.get('allow_operator') is not True or scope.get('allow_sql') is not True):
        return {'target':key,'state':'LOCAL_NATIVE_NETWORK_READER_NOT_ADMITTED','authorizing':False,'mutation_performed':False}
    if op.authority()!=policy:raise ValueError('ORIGINAL_HOST_POLICY_CHANGED')
    target=op.scoped_sql_runtime(identity['company'],identity['environment'])
    target_key(target,identity)
    first=snapshot(target)
    doc=_collect_fixed(identity,policy,bindings[key],'database_connection_profile')
    profile=validate(doc,identity)
    profile['established_tcp_peer']=doc.get('established_tcp_peer')
    endpoint=verify_selected_endpoint(target,profile)
    after=op.scoped_sql_runtime(identity['company'],identity['environment'])
    if target_key(after,identity)!=target_key(target,identity) or snapshot(after)!=first or op.authority()!=policy:
        raise ValueError('LOCAL_NETWORK_SCOPE_CHANGED')
    return review(identity,target,profile,first,endpoint)

if __name__=='__main__':
    m,p=live.host_reader()
    deadline=time.monotonic()+35
    registry=available_read(live.registered_environments,deadline);bindings=live.local_bindings(m)
    op=original_operator();op.root_session()
    out={}
    for k in sorted(registry):
        try:out[k]=collect(registry,p,bindings,k,op)
        except Exception as e:out[k]={'target':k,'state':'NETWORK_OBSERVATION_FAILED','error_class':type(e).__name__,'authorizing':False,'mutation_performed':False}
    if available_read(live.registered_environments,time.monotonic()+15)!=registry or live.host_reader()[1]!=p or live.local_bindings(m)!=bindings:
        raise ValueError('ORIGINAL_SCOPE_CHANGED_DURING_OBSERVATION')
    print(json.dumps(out,indent=2))
