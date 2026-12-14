'use strict';
// Remote diagnostics use the same constrained anonymous request policy on
// every enrolled environment. This is a browser guard, not a publication grant.
const GUEST_VARY='/wp-content/plugins/litespeed-cache/guest.vary.php';
function safeDiagnosticRequest(request, origin, pathname) {
  try {
    if (!['GET','HEAD'].includes(request.method())) return false;
    const u=new URL(request.url());
    if (!['https:','http:'].includes(u.protocol) || u.username || u.password) return false;
    const decoded=decodeURIComponent(u.pathname).toLowerCase();
    if (decoded===GUEST_VARY) return false;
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
// Frozen-document CSS diagnostics do not perform live guest negotiation.
// Only the exact observed, bodyless main-frame request may be fulfilled
// locally. Every other request still goes through the original guard.
function createGuestIsolation(origin,pathname) {
  const enabled=process.env.MAD4B_DIAGNOSTIC_PUBLIC_ONLY==='1' &&
    process.env.MAD4B_FROZEN_SOURCE_GUEST_FIXTURE==='1';
  const frames=new WeakSet();
  let count=0;
  return {
    async respond(route) {
      if (!enabled) return false;
      const req=route.request();
      let frame;
      try {
        if (req.method()!=='POST' || req.resourceType()!=='fetch' ||
            req.isNavigationRequest() || req.url()!==origin+GUEST_VARY ||
            req.postData()!==null || req.redirectedFrom()!==null ||
            new URL(origin).protocol!=='https:') return false;
        frame=req.frame();
        if (frame.parentFrame()!==null || frame.url()!==origin+pathname ||
            frames.has(frame)) return false;
      } catch (_) { return false; }
      // Never call continue/fetch, never set cookies, never contact the origin.
      // "reload:no" is a synthetic fixture, NOT the provider's actual verdict.
      frames.add(frame);
      await route.fulfill({status:200,contentType:'application/json',
        headers:{'cache-control':'no-store'},body:'{"reload":"no"}'});
      count++;
      return true;
    },
    evidence() {
      return {contract:'mad4b.guest-negotiation-isolation.v1',
        mode:enabled?'local_fixture_only':'disabled',fixture_responses:count,
        fixture_origin_requests:0,live_negotiation_verified:false,
        publication_authorized:false};
    }
  };
}
module.exports={safeDiagnosticRequest,diagnosticOptions,guardSockets,blocked,createGuestIsolation};
