#!/usr/bin/env python3
"""Version exactly one authenticated WPML public route in the native cache.

No wildcard, query, guessed URL or remote request is accepted. This is
required before capturing a new page (fresh market/CSS headers), and after
publishing its independent page certificate (fresh Ready:1 public HTML).
"""
import hashlib,http.client,importlib.util,json,pathlib,re,socket,stat,subprocess,sys
from pathlib import Path
ROOT=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location("public_queue",ROOT/"public-route-queue.py")
queue=importlib.util.module_from_spec(spec);spec.loader.exec_module(queue)
publisher_spec=importlib.util.spec_from_file_location('route_certificate',ROOT/'public-route-certificate.py')
publisher=importlib.util.module_from_spec(publisher_spec);publisher_spec.loader.exec_module(publisher)
import importlib.util
config_spec=importlib.util.spec_from_file_location("renderer_site_config",Path(__file__).resolve().parent/"renderer-site-config.py")
site_config=importlib.util.module_from_spec(config_spec);config_spec.loader.exec_module(site_config)
SITE_CONFIG=site_config.load_config()
ROOTS={k:(str(v[2]),v[0]) for k,v in SITE_CONFIG.items()}
def sha(file):
    return hashlib.sha256(file.read_bytes()).hexdigest()
def validate(site,root,catalog,route,mode,measured=None):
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
        or proof.get("runtime_sha")!=sha(root/"mu-plugins/422-mad4b-public-critical-css-runtime.php")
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
def native_call(php,host,path,action):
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
        +('if(is_array($old)&&in_array($old["delivery_state"]??null,["READY","ENTERED","UNCERTAIN"],true))'
          '{$out["blocked"]=true;}else{'
          '$queued=$c::queue_urls([$url],"page_dependency_origin");'
          '$rows=$c::read_route_ledger();$new=is_array($rows)?($rows[$key]??null):null;'
          '$out["queued"]=$queued===[$url]&&is_array($new)&&($new["revision"]??null)!==($old["revision"]??null);'
          '$old=$new;}' if action=='queue' else '')
        +'$out["route"]=$old;}echo wp_json_encode($out,JSON_UNESCAPED_SLASHES);')
    result=subprocess.run(['docker','exec',php,'wp','--allow-root','eval',code],
                          check=True,capture_output=True,text=True,timeout=12)
    reply=json.loads(result.stdout)
    if not isinstance(reply,dict) or reply.get('contract')!='mad4b.cache.origin-provider-selection.v1':
        raise ValueError('native-origin-provider-unavailable')
    return reply

def public_observation(host,path):
    # Ordinary anonymous HTTPS GET: no cache bypass, cookies, or redirects.
    conn=http.client.HTTPSConnection(host,timeout=8)
    try:
        conn.request('GET',path,headers={'User-Agent':'MAD4B-Renderer-Readback/1.0','Accept':'text/html'})
        response=conn.getresponse()
        return {'status':response.status,
                'litespeed':response.getheader('X-LiteSpeed-Cache','').lower().strip(),
                'cf_cache':response.getheader('CF-Cache-Status','').lower().strip(),
                'age':response.getheader('Age','0').strip(),
                'content_type':response.getheader('Content-Type','').lower()}
    finally:
        conn.close()

def release(root,host,path,php,call=native_call,observe=public_observation):
    status=call(php,host,path,'status')
    selected=status.get('selected')
    if status.get('available',{}).get(selected) is not True:
        raise ValueError('selected-origin-provider-unavailable')
    if selected=='path_generation':
        return {**rotate(root,path),'provider':selected,'fresh_response_verified':False}
    if selected!='native_litespeed_web':
        raise ValueError('unsupported-origin-provider')
    queued=call(php,host,path,'queue')
    row=queued.get('route') or {}
    revision=row.get('revision','')
    if (queued.get('selected')!=selected or queued.get('available',{}).get(selected) is not True
        or queued.get('queued') is not True
        or not re.fullmatch(r'[a-f0-9]{24}',revision)
        or row.get('url')!='https://'+host+path
        or row.get('reason')!='page_dependency_origin'):
        raise ValueError('native-litespeed-intent-not-confirmed')
    # First response gives native web delivery a chance to run. Hook return
    # alone is not proof of delivery. Never re-enqueue within this attempt.
    observe(host,path)
    delivered=call(php,host,path,'status')
    current=delivered.get('route') or {}
    if (delivered.get('selected')!=selected or delivered.get('available',{}).get(selected) is not True
        or current.get('revision')!=revision
        or current.get('url')!=row['url'] or current.get('delivery_state')!='HOOK_RETURNED'):
        raise ValueError('native-litespeed-web-delivery-unconfirmed')
    fresh=observe(host,path)
    if (fresh.get('status')!=200 or fresh.get('litespeed')!='miss'
        or fresh.get('age')!='0' or fresh.get('cf_cache') not in ('','miss','dynamic','bypass')
        or not fresh.get('content_type','').startswith('text/html')):
        raise ValueError('native-litespeed-fresh-response-unconfirmed')
    final=call(php,host,path,'status')
    if (final.get('selected')!=selected or final.get('available',{}).get(selected) is not True
        or final.get('route')!=current):
        raise ValueError('native-litespeed-release-revision-drift')
    return {'status':'ok','provider':selected,'paths':1,'revision':revision,
            'delivery_state':'HOOK_RETURNED','fresh_response_verified':False,
            'origin_miss_observed':True,'http_observation':fresh,'certificate_verified':False}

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
    path=validate(site,target,cat,route,mode,measured)
    result=release(target,ROOTS[site][1],path,php)
    Path(receipt).write_text(json.dumps({
        "contract":"mad4b.public-ccss.route-cache-release.v1",
        "site":site,"mode":mode,"path":path,"result":result
    },sort_keys=True,indent=2)+"\n")
    print("PUBLIC_CCSS_SELECTIVE_CACHE_RELEASE",site,mode,path,result.get("status"))
if __name__=="__main__":
    try:main()
    except (OSError,ValueError,KeyError,TypeError,IndexError,json.JSONDecodeError,subprocess.SubprocessError,http.client.HTTPException) as e:
        print("HOLD_PUBLIC_CCSS_CACHE_RELEASE",str(e),file=sys.stderr);sys.exit(4)
