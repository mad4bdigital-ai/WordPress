"""Anonymous asset diagnostic browser. Same request policy for every scope."""
from contextlib import contextmanager
import re
from urllib.parse import parse_qsl, unquote, urlsplit
from registered_asset_scope import canonical_origin

POLICY='mad4b.asset-public-diagnostic-network.v1'
PRIVATE={'cart','checkout','booking','account','my-account','payment','order-pay','order-received','wp-admin','wp-json','wp-login.php','xmlrpc.php'}
MUTATING_KEYS={'action','add-to-cart','remove_item','wc-ajax','rest_route','_wpnonce','logout','delete'}
ASSET_TYPES={'stylesheet','script','image','font','media'}

def allowed_request(url,method,resource_type,navigation,site,path):
    try:
        if method not in ('GET','HEAD'):return False
        u=urlsplit(url)
        if u.scheme!='https' or not u.hostname or u.username or u.password or u.port is not None:return False
        decoded=unquote(u.path).lower()
        if '%' in decoded or chr(92) in decoded or ';' in decoded or '..' in decoded.split('/'):return False
        if any(x in PRIVATE for x in decoded.split('/')):return False
        if any(k.lower() in MUTATING_KEYS for k,_ in parse_qsl(u.query,keep_blank_values=True)):return False
        if navigation:
            return 'https://'+u.hostname==canonical_origin(site) and u.path==path and not u.query
        return resource_type in ASSET_TYPES
    except (TypeError,ValueError,AttributeError):
        return False

PAGE_ERROR_CONTRACT='mad4b.asset-page-error-diagnostics.v1'
MAX_ERROR_DETAILS=16
ERROR_NAMES={'Error','ReferenceError','TypeError','SyntaxError','RangeError',
             'URIError','EvalError','AggregateError','DOMException','AbortError'}
DEPENDENCY_NAMES={'jQuery','$','elementorFrontend','elementorProFrontend',
                  'JetEngine','JetSmartFilters','Swiper','wp','React','ReactDOM',
                  'grecaptcha','google','LITESPEED','LSCache'}
STACK_FRAME=re.compile(r'https://[^\s()<>"]{1,1024}:(\d{1,9}):(\d{1,9})\)?$')
PUBLIC_JS_PATH=re.compile(r'/(?:wp-content/(?:plugins|themes|mu-plugins|litespeed/js)/|wp-includes/js/)[A-Za-z0-9_./~-]{1,240}\.(?:js|mjs)$')
BLOCK_TYPES=ASSET_TYPES|{'document','xhr','fetch','websocket','other','manifest','eventsource','texttrack'}

def error_detail(error,site,path,generation):
    # Untrusted error text: emit fixed categories and bounded public coordinates.
    name=getattr(error,'name',None)
    name=name if isinstance(name,str) and name in ERROR_NAMES else 'UnknownError'
    msg=getattr(error,'message','')
    msg=msg[:2048] if isinstance(msg,str) else ''
    category='UNCLASSIFIED'
    dependency=None
    if re.search(r'\bis not defined\b',msg):
        category='UNDEFINED_REFERENCE'
        match=re.fullmatch(r'(?:Uncaught (?:ReferenceError: )?)?([A-Za-z_$][A-Za-z0-9_$]*) is not defined',msg.strip())
        if match and match.group(1) in DEPENDENCY_NAMES:dependency=match.group(1)
    elif re.search(r'\bis not a function\b',msg):category='NOT_A_FUNCTION'
    elif re.search(r'Cannot (?:read|set) propert(?:y|ies) of (?:undefined|null)',msg):category='NULL_OR_UNDEFINED_PROPERTY'
    elif re.search(r'Failed to fetch|NetworkError|Load failed',msg,re.I):category='NETWORK_OR_FETCH_ERROR'
    elif name=='SyntaxError':category='SYNTAX_ERROR'
    elif name=='AbortError':category='ABORT_ERROR'
    stack=getattr(error,'stack','')
    frames=[]
    if isinstance(stack,str):
        for row in stack[:16384].splitlines():
            if not row.lstrip().startswith('at '):continue
            match=STACK_FRAME.search(row)
            if not match:continue
            try:
                u=urlsplit(match.group(0).removesuffix(')').rsplit(':',2)[0])
                if u.scheme!='https' or not u.hostname or u.username or u.password or u.port is not None:continue
                if 'https://'+u.hostname!=site:kind='external_frame';source=None
                elif u.path==path:kind='document_inline';source=None
                elif PUBLIC_JS_PATH.fullmatch(u.path) and '..' not in u.path.split('/') and '//' not in u.path:
                    kind='first_party_script';source=u.path
                else:kind='unresolved_first_party_frame';source=None
                frames.append({'kind':kind,'script_path':source,'line':int(match.group(1)),'column':int(match.group(2))})
            except (ValueError,TypeError):continue
            if len(frames)>=4:break
    return {'name':name,'category':category,'dependency_hint':dependency,
            'document_generation':generation,'frames':frames}

class DiagnosticBrowser:
    """Adapter for existing observer.new_page; owns and closes its contexts."""
    def __init__(self,browser,site,path):
        self.browser=browser;self.site=canonical_origin(site);self.path=path
        self.contexts=[];self.blocked_requests=0
        self.blocked_by_type={};self.page_error_count=0;self.page_errors=[];self.detail_failures=0
    def new_page(self,**options):
        options={**options,'service_workers':'block'}
        # Do not import persisted storage, credentials or request overrides.
        if set(options)&{'storage_state','http_credentials','extra_http_headers','proxy'}:
            raise ValueError('DIAGNOSTIC_CREDENTIALS_FORBIDDEN')
        ctx=self.browser.new_context(**options)
        self.contexts.append(ctx)
        if not callable(getattr(ctx,'route_web_socket',None)):
            raise ValueError('DIAGNOSTIC_WEBSOCKET_GUARD_UNAVAILABLE')
        generation=0
        async_blocks={}
        def route_request(route):
            req=route.request
            if not allowed_request(req.url,req.method,req.resource_type,req.is_navigation_request(),self.site,self.path):
                self.blocked_requests+=1
                kind=req.resource_type if req.resource_type in BLOCK_TYPES else 'other'
                self.blocked_by_type[kind]=self.blocked_by_type.get(kind,0)+1
                if kind in ('fetch','xhr'):
                    try:
                        u=urlsplit(req.url)
                        origin_class=('same_origin' if u.scheme=='https' and u.hostname
                                      and 'https://'+u.hostname==self.site and u.port is None
                                      and not u.username and not u.password else 'other_origin')
                    except (ValueError,TypeError,AttributeError):
                        origin_class='unknown_origin'
                    key=kind+'_'+origin_class
                    async_blocks[key]=async_blocks.get(key,0)+1
                route.abort('blockedbyclient')
                return
            route.continue_()
        ctx.route('**/*',route_request)
        ctx.route_web_socket('**/*',lambda socket:socket.close())
        page=ctx.new_page()
        def navigation(frame):
            nonlocal generation
            if frame==page.main_frame:
                generation+=1
                async_blocks.clear()
        def page_error(error):
            self.page_error_count+=1
            if len(self.page_errors)>=MAX_ERROR_DETAILS:return
            try:
                detail=error_detail(error,self.site,self.path,generation)
                if detail['category']=='NETWORK_OR_FETCH_ERROR':
                    detail['prior_context_async_blocks']=dict(async_blocks)
                    detail['async_block_correlation_scope']='same_context_since_main_navigation_not_causality'
                self.page_errors.append(detail)
            except Exception:self.detail_failures+=1
        page.on('framenavigated',navigation)
        page.on('pageerror',page_error)
        return page
    def page_error_evidence(self):
        return {'contract':PAGE_ERROR_CONTRACT,'count':self.page_error_count,
                'details':list(self.page_errors),'omitted_count':self.page_error_count-len(self.page_errors),
                'detail_failures':self.detail_failures,'blocked_request_types':dict(self.blocked_by_type),
                'scope':'observed_error_stack_not_verified_root_cause'}
    def evidence(self):
        return {'contract':POLICY,'blocked_requests':self.blocked_requests,
                'publication_authorized':False,'ajax_parity_verified':False}
    def close(self):
        for ctx in reversed(self.contexts):ctx.close()
        self.contexts=[]

@contextmanager
def public_browser(browser,site,path):
    adapter=DiagnosticBrowser(browser,site,path)
    try:yield adapter
    finally:adapter.close()
