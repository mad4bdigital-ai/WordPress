"""Read-only ordered CSS source observation over enrolled SSH or local WP-CLI.

No live publication, provider purge, certificate, local WordPress alias or
scheduler activation. The caller supplies the independently observed public
catalog and exact site binding. The source snapshot is memory-only.
"""
import argparse
import base64
import http.client
import importlib.util
import json
import re
import shlex
import subprocess
import sys
import time
from pathlib import Path
from urllib.parse import urlsplit

HERE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('ordered_source',HERE/'public-css-dependency-manifest.py')
ordered=importlib.util.module_from_spec(spec);spec.loader.exec_module(ordered)

# Fixed stage labels, no commands, provider output, URLs or credentials.
SOURCE_PHASES=frozenset({
    'identity_initial','catalog_initial','https_html','css_batch_first',
    'css_batch_second','catalog_recheck','identity_recheck','snapshot_prepare',
})

class SourcePhaseTimeout(TimeoutError):
    def __init__(self,phase,elapsed_ms):
        if phase not in SOURCE_PHASES or type(elapsed_ms) is not int or not 0<=elapsed_ms<=1_100_000:
            raise ValueError('SOURCE_PHASE_TELEMETRY_INVALID')
        super().__init__('SOURCE_PHASE_TIMEOUT')
        self.phase=phase
        self.elapsed_ms=elapsed_ms

def source_phase(phase,fn,*args,**kwargs):
    if phase not in SOURCE_PHASES:raise ValueError('SOURCE_PHASE_TELEMETRY_INVALID')
    started=time.monotonic_ns()
    try:return fn(*args,**kwargs)
    except (TimeoutError,subprocess.TimeoutExpired):
        elapsed=min(1_100_000,max(0,(time.monotonic_ns()-started)//1_000_000))
        raise SourcePhaseTimeout(phase,elapsed) from None

def require(condition,reason):
    if not condition:raise ValueError(reason)

def scope_matches(scope,environment):
    return (isinstance(scope,str) and
            re.fullmatch('[a-z0-9][a-z0-9-]*:(?:staging|production|development|local)',scope) is not None
            and scope.rsplit(':',1)[1]==environment)

def observe(binding,catalog,route,html,fetch_batch,*,origin_status):
    require(binding.get('identity_verified') is True and
            binding.get('wordpress_root_verified') is True and
            binding.get('mutation_performed') is False,'REMOTE_IDENTITY_UNVERIFIED')
    target=binding.get('binding',{})
    origin=target.get('origin','');host=urlsplit(origin).hostname
    require(scope_matches(target.get('scope'),target.get('environment')) and origin=='https://'+str(host)
            and target.get('site_uuid') and target.get('scope'),'REMOTE_REGISTERED_SCOPE_REQUIRED')
    require(catalog.get('contract')=='mad4b.public-critical-css.routes.v1'
            and catalog.get('host')==host and route in catalog.get('routes',[])
            and route.get('language') in catalog.get('wpml_languages',[])
            and type(route.get('id')) is int and route['id']>=0
            and type(route.get('revision')) is int and route['revision']>=0,
            'REMOTE_CATALOG_ROUTE_MISMATCH')
    path=route.get('path','')
    require(isinstance(path,str) and re.fullmatch(r'/[A-Za-z0-9/_%.-]{0,345}',path)
            and '..' not in path and '//' not in path and not re.search(r'%2f|%5c',path,re.I)
            and not set(path.lower().split('/'))&{'cart','checkout','my-account','wp-admin','wp-json','order-pay'},
            'REMOTE_PRIVATE_OR_INVALID_ROUTE')
    requests=ordered.stylesheet_requests(html,host)
    paths=list(dict.fromkeys(row['path'] for row in requests))
    # Read the exact first-party paths, twice, through the same identity-bound
    # transport. A changing CSS source may not inherit a previous snapshot.
    def read():
        rows=fetch_batch(paths)
        require(isinstance(rows,dict) and set(rows)==set(paths),'REMOTE_CSS_BATCH_INCOMPLETE')
        require(all(isinstance(v,bytes) and 1<=len(v)<=ordered.MAX_ASSET for v in rows.values())
                and sum(map(len,rows.values()))<=ordered.MAX_TOTAL,'REMOTE_CSS_BATCH_SIZE_INVALID')
        return rows
    first=read();second=read()
    require(first==second,'REMOTE_CSS_SOURCE_CHANGED')
    manifest=ordered.inspect_from_reader(html,host,first.__getitem__)
    return {'contract':'mad4b.renderer.remote-source-observation.v1','scope':target['scope'],
            'origin':origin,'site_uuid':target['site_uuid'],'route':route,
            'manifest':manifest,'origin_status':origin_status,
            'source_bytes_stable':True,'origin_freshness_verified':False,
            'performance_certified':False,'publication_authorized':False,
            'mutation_performed':False}

# The external transport executes this bounded read-only program with the
# exact registered WordPress root and JSON path list as data, never shell.
REMOTE_READ=r"""
import base64,json,re,sys
from pathlib import Path
root=Path(sys.argv[1])
assert root.is_absolute() and root.resolve()==root and (root/'wp-load.php').is_file()
paths=json.load(sys.stdin)
assert isinstance(paths,list) and 1<=len(paths)<=256 and len(set(paths))==len(paths)
out={};total=0
for path in paths:
 assert isinstance(path,str) and re.fullmatch(r'/(?:wp-content|wp-includes)/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+[.]css',path)
 base=root/path.split('/')[1]
 f=(root/path.lstrip('/')).resolve(strict=True)
 assert base.resolve(strict=True)==base and f.is_relative_to(base) and f.is_file()
 size=f.stat().st_size
 assert 1<=size<=6291456
 total+=size
 assert total<=25165824
 with f.open('rb') as stream:raw=stream.read(6291457)
 assert len(raw)==size
 out[path]=base64.b64encode(raw).decode('ascii')
print(json.dumps(out,separators=(',',':')))
"""

def decode_batch(raw):
    require(isinstance(raw,bytes) and len(raw)<=35_000_000,'REMOTE_CSS_WIRE_SIZE_INVALID')
    def pairs(items):
        out={}
        for key,value in items:
            require(key not in out,'REMOTE_CSS_DUPLICATE_PATH')
            out[key]=value
        return out
    doc=json.loads(raw,object_pairs_hook=pairs)
    require(isinstance(doc,dict),'REMOTE_CSS_WIRE_INVALID')
    return {key:base64.b64decode(value,validate=True) for key,value in doc.items()}


def load_local_adapter():
    spec=importlib.util.spec_from_file_location('renderer_local_source',HERE/'renderer-local-source.py')
    mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
    return mod

def registered_identity(scope):
    from environment_target import catalogue
    from wpml_census import census
    record=catalogue().get(scope)
    require(record is not None and record.transport_ready and record.target==scope
            and scope_matches(scope,record.environment),'REMOTE_REGISTERED_SCOPE_REQUIRED')
    if record.transport=='central_execution_adapter':
        result=load_local_adapter().identity(record,census)
    else:
        from release_runtime_compatibility import run
        result=run(scope)
    binding=result.get('binding',{})
    require(binding.get('scope')==scope and binding.get('environment')==record.environment
            and binding.get('site_uuid')==record.site_uuid and binding.get('origin')==record.origin
            and binding.get('transport')==record.transport
            and (not record.root or binding.get('root')==record.root)
            and catalogue().get(scope)==record,'REGISTERED_SOURCE_BINDING_CHANGED')
    return result

def observe_registered_scope(scope,path,*,snapshot=None):
    """Use the existing independent identity + read-only SSH/WP-CLI lanes."""
    require(isinstance(path,str) and re.fullmatch(r'/[A-Za-z0-9/_%.-]{0,345}',path)
            and '..' not in path and '//' not in path and not re.search(r'%2f|%5c',path,re.I)
            and not set(path.lower().split('/'))&{'cart','checkout','my-account','wp-admin','wp-json','order-pay'},
            'REMOTE_PRIVATE_OR_INVALID_ROUTE')
    runtime=Path('/opt/mad4b-company-transport/reconciliation-runtime-v1')
    require(runtime.is_dir() and runtime.resolve()==runtime,'REMOTE_RUNTIME_UNAVAILABLE')
    if str(runtime) not in sys.path:sys.path.insert(0,str(runtime))
    from environment_target import catalogue
    from wpml_census import ROOT,load,census
    record=catalogue().get(scope)
    identity=source_phase('identity_initial',registered_identity,scope);binding=identity['binding']
    require(identity.get('identity_verified') is True and identity.get('wordpress_root_verified') is True
            and binding.get('scope')==scope and scope_matches(scope,binding.get('environment'))
            and identity.get('mutation_performed') is False,
            'REMOTE_REGISTERED_SCOPE_REQUIRED')
    host=urlsplit(binding['origin']).hostname
    code='$path='+json.dumps(path)+';'+r"""
$c=MAD4B_Public_Critical_CSS_Coverage_V1::catalog();
$c['routes']=array_values(array_filter($c['routes'],static fn($r)=>($r['path']??null)===$path));
echo 'P:'.wp_json_encode(['site'=>home_url('/'),'root'=>realpath(ABSPATH),
 'content_root'=>realpath(WP_CONTENT_DIR),'catalog'=>$c]);
"""
    def read_catalog():
        data=census(scope,code,'P:')
        cat=data['catalog']
        require(data['root']==binding['root'] and data['content_root']==binding['root']+'/wp-content'
                and len(cat.get('routes',[]))==1,'REMOTE_ROUTE_OR_ROOT_NOT_UNIQUE')
        return cat
    cat=source_phase('catalog_initial',read_catalog);route=cat['routes'][0]
    def read_html():
        conn=http.client.HTTPSConnection(host,timeout=25)
        try:
            conn.request('GET',path,headers={'User-Agent':'MAD4B-Renderer-Readback/1.0',
                       'Accept':'text/html','Accept-Encoding':'identity'})
            response=conn.getresponse()
            require(response.status==200 and response.getheader('Content-Type','').lower().startswith('text/html'),
                    'REMOTE_PUBLIC_HTML_UNAVAILABLE')
            raw=response.read(ordered.MAX_HTML+1)
            require(0<len(raw)<=ordered.MAX_HTML,'REMOTE_HTML_SIZE_INVALID')
            origin_status={'status':response.status,'cache':response.getheader('X-LiteSpeed-Cache'),
                           'cache_control':response.getheader('Cache-Control')}
        finally:conn.close()
        return raw.decode('utf-8'),origin_status
    html,origin_status=source_phase('https_html',read_html)
    # Actual rendered object identity, independent of URL and catalog identity.
    spec=importlib.util.spec_from_file_location('remote_route_identity',HERE/'public-route-certificate.py')
    publisher=importlib.util.module_from_spec(spec);spec.loader.exec_module(publisher)
    publisher.verify_queried_object(route,html)
    captured={}
    if binding.get('provider')=='local-wpcli':
        local=load_local_adapter()
        def read(paths):
            return local.read_batch(record,binding,paths,census)
    else:
        require(binding.get('provider')=='external-ssh','ORDERED_SOURCE_PROVIDER_UNKNOWN')
        remote=load(ROOT/'registry-remote-v1/registry_remote.py')
        base,ssh_host,_,_=remote.ssh_base(binding['transport'])
        def read(paths):
            proc=subprocess.run(base+[ssh_host,shlex.join(['python3','-c',REMOTE_READ,binding['root']])],
                input=json.dumps(paths).encode(),capture_output=True,timeout=45,check=True)
            return decode_batch(proc.stdout)
    batch_count=0
    def fetch(paths):
        nonlocal batch_count
        batch_count+=1
        require(batch_count<=2,'REMOTE_CSS_BATCH_COUNT_INVALID')
        rows=source_phase('css_batch_first' if batch_count==1 else 'css_batch_second',read,paths)
        captured.clear();captured.update(rows)
        return rows
    result=observe(identity,cat,route,html,fetch,origin_status=origin_status)
    require(source_phase('catalog_recheck',read_catalog)==cat,'REMOTE_CATALOG_CHANGED')
    again=source_phase('identity_recheck',registered_identity,scope)
    require(again.get('binding')==binding and again.get('identity_verified') is True
            and again.get('wordpress_root_verified') is True,'REMOTE_IDENTITY_CHANGED')
    require(catalogue().get(scope)==record,'REGISTERED_SOURCE_BINDING_CHANGED')
    result['source_provider']=binding['provider']
    result['catalog_stable']=True
    result['rendered_object_verified']=True
    if snapshot is not None:source_phase('snapshot_prepare',snapshot,result,html,captured)
    return result

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--scope',required=True);p.add_argument('--path',required=True)
    a=p.parse_args()
    print(json.dumps(observe_registered_scope(a.scope,a.path),sort_keys=True))

if __name__=='__main__':main()
