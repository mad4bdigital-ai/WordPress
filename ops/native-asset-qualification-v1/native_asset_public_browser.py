"""Anonymous asset diagnostic browser. Same request policy for every scope."""
from contextlib import contextmanager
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

class DiagnosticBrowser:
    """Adapter for existing observer.new_page; owns and closes its contexts."""
    def __init__(self,browser,site,path):
        self.browser=browser;self.site=canonical_origin(site);self.path=path
        self.contexts=[];self.blocked_requests=0
    def new_page(self,**options):
        options={**options,'service_workers':'block'}
        # Do not import persisted storage, credentials or request overrides.
        if set(options)&{'storage_state','http_credentials','extra_http_headers','proxy'}:
            raise ValueError('DIAGNOSTIC_CREDENTIALS_FORBIDDEN')
        ctx=self.browser.new_context(**options)
        self.contexts.append(ctx)
        if not callable(getattr(ctx,'route_web_socket',None)):
            raise ValueError('DIAGNOSTIC_WEBSOCKET_GUARD_UNAVAILABLE')
        def route_request(route):
            req=route.request
            if not allowed_request(req.url,req.method,req.resource_type,req.is_navigation_request(),self.site,self.path):
                self.blocked_requests+=1
                route.abort('blockedbyclient')
                return
            route.continue_()
        ctx.route('**/*',route_request)
        ctx.route_web_socket('**/*',lambda socket:socket.close())
        return ctx.new_page()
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
