'use strict';
// Remote diagnostics use the same constrained anonymous request policy on
// every enrolled environment. This is a browser guard, not a publication grant.
function safeDiagnosticRequest(request, origin, pathname) {
  try {
    if (!['GET','HEAD'].includes(request.method())) return false;
    const u=new URL(request.url());
    if (!['https:','http:'].includes(u.protocol) || u.username || u.password) return false;
    const decoded=decodeURIComponent(u.pathname).toLowerCase();
    if (decoded.split('/').some(x=>['cart','checkout','my-account','wp-admin','wp-json','order-pay','wp-login.php','xmlrpc.php'].includes(x))) return false;
    if ([...u.searchParams.keys()].some(x=>['action','add-to-cart','remove_item','wc-ajax','rest_route','_wpnonce'].includes(x.toLowerCase()))) return false;
    if (request.isNavigationRequest()) return u.origin===origin && u.pathname===pathname && !u.search;
    return ['stylesheet','script','image','font','media'].includes(request.resourceType());
  } catch (_) { return false; }
}
function diagnosticOptions() {
  return process.env.MAD4B_DIAGNOSTIC_PUBLIC_ONLY==='1' ? {serviceWorkers:'block'} : {};
}
async function guardSockets(context) {
  if (process.env.MAD4B_DIAGNOSTIC_PUBLIC_ONLY!=='1') return;
  if (typeof context.routeWebSocket!=='function') throw Error('DIAGNOSTIC_WEBSOCKET_GUARD_UNAVAILABLE');
  await context.routeWebSocket('**/*',socket=>socket.close());
}
function blocked(request,origin,pathname) {
  return process.env.MAD4B_DIAGNOSTIC_PUBLIC_ONLY==='1' && !safeDiagnosticRequest(request,origin,pathname);
}
module.exports={safeDiagnosticRequest,diagnosticOptions,guardSockets,blocked};
