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
