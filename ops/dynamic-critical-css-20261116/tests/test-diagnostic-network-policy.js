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
async function main(){
  process.env.MAD4B_DIAGNOSTIC_PUBLIC_ONLY='1';
  assert.deepEqual(m.diagnosticOptions(),{serviceWorkers:'block'});
  assert(m.blocked(request(origin+path,'POST'),origin,path));
  await assert.rejects(m.guardSockets({}),/GUARD_UNAVAILABLE/);
  let closed=false;
  await m.guardSockets({routeWebSocket:async (glob,callback)=>{assert.equal(glob,'**/*');callback({close:()=>{closed=true}})}});
  assert(closed);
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
