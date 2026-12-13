#!/usr/bin/env python3
"""Version exactly one authenticated WPML public route in the native cache.

No wildcard, query, guessed URL or remote request is accepted. This is
required before capturing a new page (fresh market/CSS headers), and after
publishing its independent page certificate (fresh Ready:1 public HTML).
"""
import secrets,fcntl,hashlib,http.client,importlib.util,json,os,pathlib,re,socket,stat,subprocess,sys,tempfile
from pathlib import Path
ROOT=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location("public_queue",ROOT/"public-route-queue.py")
queue=importlib.util.module_from_spec(spec);spec.loader.exec_module(queue)
publisher_spec=importlib.util.spec_from_file_location('route_certificate',ROOT/'public-route-certificate.py')
publisher=importlib.util.module_from_spec(publisher_spec);publisher_spec.loader.exec_module(publisher)
import importlib.util
config_spec=importlib.util.spec_from_file_location("renderer_site_config",Path(__file__).resolve().parent/"renderer-site-config.py")
site_config=importlib.util.module_from_spec(config_spec);config_spec.loader.exec_module(site_config)
owner_spec=importlib.util.spec_from_file_location("renderer_owner",ROOT/"renderer-owner-observation.py")
renderer_owner=importlib.util.module_from_spec(owner_spec);owner_spec.loader.exec_module(renderer_owner)
SITE_CONFIG=site_config.load_config()
ROOTS={k:(str(v[2]),v[0]) for k,v in SITE_CONFIG.items()}
def sha(file):
    return hashlib.sha256(file.read_bytes()).hexdigest()
def validate(site,root,catalog,route,mode,measured=None,*,runtime_file=None):
    if site not in ROOTS or str(root)!=ROOTS[site][0] or root.is_symlink():
        raise ValueError("untrusted-company-root")
    host=ROOTS[site][1]
    trusted=queue.safe_catalog(catalog,site)
    if route not in trusted or route["type"] not in queue.TYPES:
        raise ValueError("untrusted-or-unqualified-public-route")
    path=route["path"]
    if path in ("/","/"+route["language"]+"/") or len(path)>350:
        raise ValueError("home-or-out-of-scope-route")
    if mode not in ("before_capture","after_promotion"):
        raise ValueError("invalid-cache-release-phase")
    if mode=="before_capture":return path
    if not isinstance(measured,dict):
        raise ValueError("missing-post-publication-measured-market")
    cur=measured.get("currency")
    market=measured.get("market_country")
    if (not isinstance(cur,str) or not re.fullmatch(r"[A-Z]{3}|NONE",cur)
        or not isinstance(market,str) or not re.fullmatch(r"static|base|[A-Z]{2}",market)):
        raise ValueError("market-or-currency-proof-invalid")
    cache_key=hashlib.sha256((host+"|"+route["language"]+"|"+path
                              +"|"+market+"|"+cur).encode()).hexdigest()
    cert=root/"mad4b-public-critical-css-v1/certs"/(cache_key+".json")
    if cert.is_symlink() or not cert.is_file() or cert.stat().st_size>8192:
        raise ValueError("certificate-not-published")
    proof=json.loads(cert.read_text())
    name="422-mad4b-public-critical-css-runtime.php"
    runtime_file=Path(runtime_file) if runtime_file is not None else root/"mu-plugins"/name
    if (runtime_file not in [root/(prefix+name) for prefix in renderer_owner.PREFIXES.values()]
        or runtime_file.resolve()!=runtime_file or not runtime_file.is_file()):
        raise ValueError("untrusted-public-runtime-file")
    if (proof.get("contract")!="mad4b.public-critical-css.route-certificate.v1"
        or proof.get("status")!="certified"
        or proof.get("host")!=host
        or proof.get("path")!=path
        or proof.get("language")!=route["language"]
        or proof.get("type")!=route["type"]
        or proof.get("object_id")!=route["id"]
        or proof.get("market_country")!=market
        or proof.get("currency")!=cur
        or proof.get("dependencies",{}).get("route_generation")!=route["revision"]
        or proof.get("css_epoch")!=measured.get("css_epoch")
        or proof.get("runtime_sha")!=measured.get("runtime_sha")
        or proof.get("runtime_sha")!=sha(runtime_file)
        or proof.get("critical_cap_px")!=767
        or proof.get("evidence",{}).get("decision")!="passed_evidence"):
        raise ValueError("published-route-certificate-revision-or-market-drift")
    binding=publisher.route_graph_binding(measured,route)
    if binding is not None or 'route_graph_revision' in proof or 'route_graph_post_release' in measured:
        observed=measured.get('route_graph_post_release')
        if (binding is None or proof.get('route_graph_revision')!=binding
            or observed!=measured.get('route_graph_after')):
            raise ValueError('published-route-graph-revision-drift')
    css_name=proof.get("css_file")
    critical_name=proof.get("critical_file")
    if (not isinstance(css_name,str) or not re.fullmatch(r"[a-f0-9]{32}[.]css",css_name)
        or not isinstance(critical_name,str) or not re.fullmatch(r"[a-f0-9]{64}[.]css",critical_name)):
        raise ValueError("certificate-CSS-identity-invalid")
    source=root/"litespeed/css"/css_name
    if source.is_symlink() or not source.is_file():
        source=root/"litespeed/.mad4b-asset-retention/css"/css_name
    asset=root/"mad4b-public-critical-css-v1/assets"/critical_name
    for f,key in [(source,"css_sha"),(asset,"critical_sha")]:
        if f.is_symlink() or not f.is_file() or sha(f)!=proof.get(key):
            raise ValueError("published-CSS-file-drift")
    return path
def rotate(root,path):
    endpoint=root/".mad4b-purge/origin.sock"
    if endpoint.is_symlink() or not endpoint.exists() or not stat.S_ISSOCK(endpoint.stat().st_mode):
        raise ValueError("native-origin-generation-socket-unavailable")
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as client:
        client.settimeout(9)
        client.connect(str(endpoint))
        client.sendall(json.dumps([path],separators=(",",":")).encode()+b"\n")
        line=client.makefile("rb").readline(4096)
    reply=json.loads(line)
    if (reply.get("status")!="ok" or reply.get("paths")!=1
        or reply.get("versioned")!=1):
        raise ValueError("selective-cache-generation-not-acknowledged")
    return reply
def native_call(php,host,path,action,expected=None,revision=None):
    """Use the installed WordPress owner, not a second provider selector."""
    if not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9_.-]*',php):
        raise ValueError('invalid-wordpress-runtime')
    url='https://'+host+path
    code=(
        '$g="MAD4B_Page_Dependency_Cache";$c="MAD4B_Cache_Lifecycle_V1";'
        '$url='+json.dumps(url)+';'
        'if((string)wp_parse_url(home_url("/"),PHP_URL_HOST)!=='+json.dumps(host)+''
        '||!is_callable([$g,"origin_provider_status"])){echo "{}";return;}'
        '$out=$g::origin_provider_status();'
        'if($out["selected"]==="native_litespeed_web"){'
        'if(!is_callable([$c,"read_route_ledger"])||!$c::safe_url($url)){echo "{}";return;}'
        '$rows=$c::read_route_ledger();if(!is_array($rows)){echo "{}";return;}'
        '$key=$c::key($url);$old=$rows[$key]??null;'
        +('if(($out["available"]["native_litespeed_web"]??false)!==true){echo wp_json_encode($out);return;}'
          'if(!is_callable([$c,"queue_renderer_origin"])){echo "{}";return;}'
          '$intent=$c::queue_renderer_origin($url,'+json.dumps(expected)+','+json.dumps(revision)+');'
          '$out["intent_state"]=$intent["state"];'
          '$out["queued"]=in_array($intent["state"],["QUEUED","REPLAYED"],true);'
          '$old=$intent["route"];' if action=='queue' else '')
        +'$out["route"]=$old;}echo wp_json_encode($out,JSON_UNESCAPED_SLASHES);')
    result=subprocess.run(['docker','exec',php,'wp','--allow-root','eval',code],
                          check=True,capture_output=True,text=True,timeout=12)
    reply=json.loads(result.stdout)
    if not isinstance(reply,dict) or reply.get('contract')!='mad4b.cache.origin-provider-selection.v1':
        raise ValueError('native-origin-provider-unavailable')
    return reply

def public_observation(host,path,*,delivery=False):
    # The existing private-context query reaches the web owner even on HIT.
    # It is only a delivery stimulus, never public content evidence.
    target=path+'?_mad4b_cache_delivery=1' if delivery else path
    conn=http.client.HTTPSConnection(host,timeout=8)
    try:
        conn.request('GET',target,headers={'User-Agent':'MAD4B-Renderer-Readback/1.0','Accept':'text/html','Accept-Encoding':'identity'})
        response=conn.getresponse()
        result={'status':response.status,
                'litespeed':response.getheader('X-LiteSpeed-Cache','').lower().strip(),
                'cf_cache':response.getheader('CF-Cache-Status','').lower().strip(),
                'age':response.getheader('Age','0').strip(),
                'content_type':response.getheader('Content-Type','').lower(),
                'content_revision':response.getheader('X-MAD4B-Content-Revision','').strip()}
        if not delivery:
            body=response.read(6000001)
            if not 0<len(body)<=6000000:raise ValueError('native-public-html-size-unconfirmed')
            result['body_sha256']=hashlib.sha256(body).hexdigest()
        return result
    finally:
        conn.close()

def trigger_delivery(host,path):
    return public_observation(host,path,delivery=True)

def release(root,host,path,php,call=native_call,observe=public_observation,
            trigger=trigger_delivery,checkpoint=None,save=lambda _intent:None):
    status=call(php,host,path,'status')
    selected=status.get('selected')
    if status.get('available',{}).get(selected) is not True:
        raise ValueError('selected-origin-provider-unavailable')
    if selected=='path_generation':
        if checkpoint is not None:raise ValueError('native-litespeed-provider-changed-during-resume')
        return {**rotate(root,path),'provider':selected,'fresh_response_verified':False}
    if selected!='native_litespeed_web':
        raise ValueError('unsupported-origin-provider')
    url='https://'+host+path
    def row_for(reply):
        if reply.get('selected')!=selected or reply.get('available',{}).get(selected) is not True:
            raise ValueError('native-litespeed-provider-drift')
        row=reply.get('route') or {}
        if not isinstance(row,dict):raise ValueError('native-litespeed-invalid-ledger-row')
        return row
    def exact(row):
        return (row.get('url')==url and row.get('reason')=='page_dependency_origin'
                and isinstance(row.get('revision'),str) and re.fullmatch(r'[a-f0-9]{24}',row['revision']))
    row=row_for(status)
    active=('READY','ENTERED','UNCERTAIN')
    if isinstance(checkpoint,str):
        # A previously acknowledged v1 checkpoint is read-only on resume.
        if not exact(row) or row['revision']!=checkpoint:
            raise ValueError('native-litespeed-resume-revision-drift')
        revision=checkpoint
    else:
        if checkpoint is None:
            if row.get('delivery_state') in active:
                raise ValueError('native-litespeed-unowned-active-intent')
            expected=row.get('revision') if row else None
            if row and (not isinstance(expected,str) or not re.fullmatch(r'[a-f0-9]{24}',expected)):
                raise ValueError('native-litespeed-invalid-previous-revision')
            checkpoint={'revision':secrets.token_hex(12),'expected':expected,'accepted':False}
            save(checkpoint)
        revision=checkpoint['revision'];expected=checkpoint['expected']
        def matches(r):
            return (exact(r) and r['revision']==revision and
                    'renderer_expected_revision' in r and r['renderer_expected_revision']==expected)
        if not matches(row):
            if checkpoint['accepted']:
                raise ValueError('native-litespeed-resume-revision-drift')
            if (row.get('revision') if row else None)!=expected:
                raise ValueError('native-litespeed-concurrent-enqueue-conflict')
            queued=call(php,host,path,'queue',expected,revision)
            row=row_for(queued)
            if queued.get('intent_state')=='REVISION_CONFLICT':
                raise ValueError('native-litespeed-concurrent-enqueue-conflict')
            if not matches(row) or queued.get('queued') is not True:
                raise ValueError('native-litespeed-intent-not-confirmed')
        if not checkpoint['accepted']:
            checkpoint={**checkpoint,'accepted':True}
            save(checkpoint)
    if row.get('delivery_state')=='READY':
        trigger(host,path)
    elif row.get('delivery_state') not in ('ENTERED','HOOK_RETURNED'):
        raise ValueError('native-litespeed-delivery-uncertain-no-replay')
    # A READY request is first-delivery only; ENTERED is never reissued.
    # Read authoritative state again, even if an earlier HTTP response was a HIT.
    delivered=call(php,host,path,'status')
    current=row_for(delivered)
    if not exact(current) or current['revision']!=revision or current.get('delivery_state')!='HOOK_RETURNED':
        raise ValueError('native-litespeed-web-delivery-unconfirmed')
    fresh=observe(host,path)
    if (fresh.get('status')!=200 or fresh.get('litespeed')!='miss'
        or fresh.get('age')!='0' or fresh.get('cf_cache') not in ('','miss','dynamic','bypass')
        or not fresh.get('content_type','').startswith('text/html')
        or fresh.get('content_revision')!=revision
        or not re.fullmatch(r'[a-f0-9]{64}',str(fresh.get('body_sha256','')))):
        raise ValueError('native-litespeed-fresh-response-unconfirmed')
    final=call(php,host,path,'status')
    if row_for(final)!=current:
        raise ValueError('native-litespeed-release-revision-drift')
    return {'status':'ok','provider':selected,'paths':1,'revision':revision,
            'delivery_state':'HOOK_RETURNED','fresh_response_verified':False,
            'origin_miss_observed':True,'content_revision_verified':True,
            'http_observation':fresh,'certificate_verified':False}

def intent_checkpoint(receipt,identity):
    file=Path(str(receipt)+'.intent.json')
    prior=None
    if file.is_symlink():raise ValueError('unsafe-cache-release-checkpoint')
    if file.exists():
        if not file.is_file() or file.stat().st_size>8192 or file.stat().st_mode&0o022:
            raise ValueError('unsafe-cache-release-checkpoint')
        doc=json.loads(file.read_text())
        if not isinstance(doc,dict) or doc.get('identity')!=identity:
            raise ValueError('cache-release-checkpoint-identity-drift')
        if doc.get('contract')=='mad4b.renderer.cache-release-intent.v1':
            prior=doc.get('revision')
            if not isinstance(prior,str) or not re.fullmatch(r'[a-f0-9]{24}',prior):
                raise ValueError('cache-release-checkpoint-identity-drift')
        elif doc.get('contract')=='mad4b.renderer.cache-release-intent.v2':
            prior=doc.get('intent')
            if (not isinstance(prior,dict) or set(prior)!={'revision','expected','accepted'}
                or not re.fullmatch(r'[a-f0-9]{24}',str(prior['revision']))
                or (prior['expected'] is not None and not re.fullmatch(r'[a-f0-9]{24}',str(prior['expected'])))
                or prior['revision']==prior['expected'] or type(prior['accepted']) is not bool):
                raise ValueError('cache-release-checkpoint-identity-drift')
        else:raise ValueError('cache-release-checkpoint-identity-drift')
    def save(intent):
        doc={'contract':'mad4b.renderer.cache-release-intent.v2','identity':identity,'intent':intent}
        fd,temp=tempfile.mkstemp(prefix='.cache-release-',dir=file.parent)
        try:
            with os.fdopen(fd,'w') as out:
                json.dump(doc,out,sort_keys=True);out.flush();os.fsync(out.fileno())
            os.replace(temp,file)
            dfd=os.open(file.parent,os.O_DIRECTORY)
            try:os.fsync(dfd)
            finally:os.close(dfd)
        finally:
            if os.path.exists(temp):os.unlink(temp)
    return prior,save

def bound_runtime(site,root,php):
    config=SITE_CONFIG.get(site)
    if config is None or config[1]!=php or config[2]!=root or root.is_symlink():
        raise ValueError('untrusted-company-runtime')
    if ROOTS.get(site)!=(str(config[2]),config[0]):
        raise ValueError('company-runtime-root-host-drift')
    return config[1]

def main():
    if len(sys.argv)!=9:raise ValueError("usage: mode site wp-root catalog route measured-or-minus receipt php-runtime")
    mode,site,root,cat,route,state,receipt,php=sys.argv[1:]
    target=Path(root)
    php=bound_runtime(site,target,php)
    cat=queue.read(cat);route=queue.read(route)
    measured=None if state=="-" else queue.read(state)
    runtime_file=None
    if mode=="after_promotion":
        host,_,_,env=SITE_CONFIG[site]
        raw=subprocess.check_output(['docker','exec',php,'wp','--allow-root','eval',
            renderer_owner.RUNTIME_PHP],text=True,timeout=25)
        runtime_file=renderer_owner.loaded_local_file(target,
            '422-mad4b-public-critical-css-runtime.php',json.loads(raw),'https://'+host,env)
    path=validate(site,target,cat,route,mode,measured,runtime_file=runtime_file)
    identity={'site':site,'host':ROOTS[site][1],'path':path,'mode':mode,
              'route_key':route['route_key'],'route_revision':route['revision']}
    # Serialize callers sharing the same durable job/phase receipt.
    lockfd=os.open(str(receipt)+'.intent.lock',os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    try:
        fcntl.flock(lockfd,fcntl.LOCK_EX|fcntl.LOCK_NB)
        checkpoint,save=intent_checkpoint(receipt,identity)
        result=release(target,ROOTS[site][1],path,php,checkpoint=checkpoint,save=save)
        Path(receipt).write_text(json.dumps({
            "contract":"mad4b.public-ccss.route-cache-release.v1",
            "site":site,"mode":mode,"path":path,"result":result
        },sort_keys=True,indent=2)+"\n")
    finally:os.close(lockfd)
    print("PUBLIC_CCSS_SELECTIVE_CACHE_RELEASE",site,mode,path,result.get("status"))
if __name__=="__main__":
    try:main()
    except (OSError,ValueError,KeyError,TypeError,IndexError,json.JSONDecodeError,subprocess.SubprocessError,http.client.HTTPException) as e:
        print("HOLD_PUBLIC_CCSS_CACHE_RELEASE",str(e),file=sys.stderr);sys.exit(4)
