'use strict';
const assert=require('node:assert/strict');
const m=require('../tools/diagnostic-network-policy.js');
const origin='https://fixture.invalid',path='/public/';
const request=(url,method='GET',type='image',nav=false)=>({url:()=>url,method:()=>method,resourceType:()=>type,isNavigationRequest:()=>nav});
for(const host of ['https://staging.fixture.invalid','https://fixture.invalid','https://development.fixture.invalid','https://local.fixture.invalid']){
  assert(m.safeDiagnosticRequest(request(host+path,'GET','document',true),host,path));
  assert(m.safeDiagnosticRequest(request(host+'/wp-content/test.css?ver=1','GET','stylesheet'),host,path));
  assert(m.safeDiagnosticRequest(request(host+'/wp-content/font.woff2','HEAD','font'),host,path));
  for(const method of ['POST','PUT','PATCH','DELETE','OPTIONS'])assert(!m.safeDiagnosticRequest(request(host+path,method),host,path));
  for(const url of ['/checkout/','/wp-json/orders','/wp-admin/admin-ajax.php','/wp-login.php','/%63art/','/?add-to-cart=5','/?wc-ajax=checkout','/?action=delete','/?_wpnonce=123']){
    assert(!m.safeDiagnosticRequest(request(host+url),host,path),url);
  }
  assert(!m.safeDiagnosticRequest(request(host+'/other/','GET','document',true),host,path));
  assert(!m.safeDiagnosticRequest(request(host+path+'?foo=1','GET','document',true),host,path));
  assert(!m.safeDiagnosticRequest(request(host+'/public-api','GET','fetch'),host,path));
}
async function testGuestIsolation(){
  const endpoint='/wp-content/plugins/litespeed-cache/guest.vary.php';
  const fixture=(site,changes={})=>{
    const frame={url:()=>site+path,parentFrame:()=>null};
    return {...request(site+endpoint,'POST','fetch'),postData:()=>null,redirectedFrom:()=>null,
      frame:()=>frame,...changes};
  };
  const never=()=>{throw Error('ORIGIN_REQUEST_FORBIDDEN')};
  let response;
  const route=req=>({request:()=>req,continue:never,fetch:never,fulfill:async options=>{response=options;}});
  assert.equal(await m.createGuestIsolation(origin,path).respond(route(fixture(origin))),false);
  process.env.MAD4B_FROZEN_SOURCE_GUEST_FIXTURE='1';
  for(const site of ['https://staging.fixture.invalid','https://fixture.invalid','https://development.fixture.invalid','https://local.fixture.invalid']){
    const isolated=m.createGuestIsolation(site,path),req=fixture(site);
    assert(m.blocked(req,site,path));
    assert(!m.safeDiagnosticRequest(request(site+endpoint,'GET','script'),site,path));
    for(const changes of [
      {url:()=>site+endpoint+'?x=1'}, {url:()=>site+endpoint+'/'}, {url:()=>site+'/checkout/'},
      {url:()=>origin+'/other'}, {url:()=>site.replace('https:','http:')+endpoint},
      {method:()=>'GET'},{resourceType:()=>'xhr'},{postData:()=>'{}'},
      {redirectedFrom:()=>({})},{isNavigationRequest:()=>true},
      {frame:()=>({url:()=>site+'/other/',parentFrame:()=>null})},
      {frame:()=>({url:()=>site+path,parentFrame:()=>({})})}]){
      response=undefined;assert.equal(await isolated.respond(route(fixture(site,changes))),false);
      assert.equal(response,undefined);
    }
    assert.equal(await isolated.respond(route(req)),true);
    assert.deepEqual(JSON.parse(response.body),{reload:'no'});
    assert(!Object.keys(response.headers).some(k=>k.toLowerCase()==='set-cookie'));
    assert.equal(await isolated.respond(route(req)),false);
    assert.deepEqual(isolated.evidence(),{contract:'mad4b.guest-negotiation-isolation.v1',
      mode:'local_fixture_only',fixture_responses:1,fixture_origin_requests:0,
      live_negotiation_verified:false,publication_authorized:false});
    // Reproduce the observed promise-chain behavior without a browser or network.
    await assert.rejects(Promise.reject(new TypeError('fixture network blocked')).then(r=>r.json()).then(r=>r.reload),TypeError);
    assert.equal(await Promise.resolve({json:async()=>JSON.parse(response.body)}).then(r=>r.json()).then(r=>r.reload),'no');
  }
  delete process.env.MAD4B_FROZEN_SOURCE_GUEST_FIXTURE;
  console.log('PASS frozen guest fixture isolation, zero outgoing POSTs, strict route identity and promise-chain regression');
}
async function main(){
  process.env.MAD4B_DIAGNOSTIC_PUBLIC_ONLY='1';
  assert.deepEqual(m.diagnosticOptions(),{serviceWorkers:'block'});
  assert(m.blocked(request(origin+path,'POST'),origin,path));
  await assert.rejects(m.guardSockets({}),/GUARD_UNAVAILABLE/);
  let closed=false;
  await m.guardSockets({routeWebSocket:async (glob,callback)=>{assert.equal(glob,'**/*');callback({close:()=>{closed=true}})}});
  assert(closed);
  await testGuestIsolation();
  delete process.env.MAD4B_DIAGNOSTIC_PUBLIC_ONLY;
  assert.deepEqual(m.diagnosticOptions(),{});
  assert(!m.blocked(request(origin+path,'POST'),origin,path));
  console.log('PASS four environments, anonymous request and websocket policy');
}
main().catch(e=>{console.error(e);process.exitCode=1});

const {createObservation}=require('../tools/capture-failure-observation.js');
{
 const o=createObservation(),denied=request(origin+'/checkout/style.css','GET','stylesheet');
 o.blocked(denied);o.failed(denied);
 o.failed(request(origin+'/wp-content/a.css','GET','stylesheet'));
 o.response({request:()=>request(origin+'/wp-content/b.css','GET','stylesheet'),status:()=>404});
 o.blocked(request(origin+'/wp-admin/admin-ajax.php','POST','xhr'));
 o.pageError({name:'TypeError',message:'private https://fixture.invalid/?secret=private'});
 o.pageError({name:'private-name',message:'private'});
 const row=o.summary(390,500);
 assert.deepEqual(row.codes,['CAPTURE_DOCUMENT_HTTP_NOT_200','CAPTURE_CSS_POLICY_BLOCKED',
  'CAPTURE_CSS_TRANSPORT_FAILED','CAPTURE_CSS_HTTP_FAILED','CAPTURE_PAGE_JS_ERROR']);
 assert.equal(row.blocked_types.xhr,1);
 assert.equal(row.css_policy_blocked,1);
 assert.equal(row.css_transport_failed,1);
 assert.equal(row.error_names.TypeError,1);
 assert.equal(row.error_names.other,1);
 assert(!JSON.stringify(row).includes('private'));
 assert.deepEqual(createObservation().summary(390,200).codes,[]);
 console.log('PASS redacted capture failure attribution without relaxing admission');
}
