import assert from 'node:assert/strict';
import {createDiagnosticPostPolicy,diagnosticPostDigest,forwardDiagnosticPost} from './diagnostic-post-policy.mjs';
const page='https://example.com/destination/',ajax='https://example.com/wp-admin/admin-ajax.php';
const direct='action=jet_engine_ajax&handler=listing_load_more&page_settings%5Bpage%5D=2&isEditMode=false&query%5Bsignature%5D=test&widget_settings%5B_jet_engine_settings_signature%5D=test';
const filter='action=jet_smart_filters&provider=jet-engine%2Ffixture&query%5B__s_query%7Csearch%5D=alpha';
let time=1000;
const op=(kind,url,body)=>({kind,url,body_sha256:diagnosticPostDigest(body),review_digest:'a'.repeat(64),uses:1});
const grant={contract:'mad4b.diagnostic-read-post.v1',page,expires_at:2000,operations:[op('jetengine_listing_load_more',page,direct),op('jetsmartfilters_render',ajax,filter)]};
const make=(g=grant)=>createDiagnosticPostPolicy({target:page,grant:g,now:()=>time});
const req={url:page,method:'POST',resourceType:'xhr',mainFrame:true,body:direct,headers:{'content-type':'application/x-www-form-urlencoded; charset=UTF-8'}};
assert.equal(createDiagnosticPostPolicy({target:page}).admit(req).allow,false);
const p=make();
for(const patch of [
 {url:'https://evil.example/destination/'},{url:page+'?foo=1'},{mainFrame:false},{redirected:true},{resourceType:'fetch'},{method:'GET'},
 {headers:{...req.headers,authorization:'Basic fixture'}},{headers:{...req.headers,cookie:'wordpress_logged_in_fake=fixture'}},
 {headers:{...req.headers,'x-wp-nonce':'fixture'}},{headers:{'content-type':'application/json'}},
 {body:direct+'&action=delete'},{body:direct.replace('=2','=3')},{body:direct+'&foo=bar'},{body:'action=delete_post'},
 {body:'x'.repeat(65537)}
])assert.equal(p.admit({...req,...patch}).allow,false);
assert.equal(p.admit(req).allow,true);
assert.equal(p.admit(req).allow,false);
assert.equal(p.admit({...req,url:ajax,body:filter}).allow,true);
time=2000;assert.equal(p.admit(req).allow,false);assert.throws(()=>make());time=1000;
for(const body of [direct+'&action%5Bx%5D=delete',direct+'&_method=DELETE',direct+'&action=jet_engine_ajax',direct.replace('listing_load_more','get_listing'),direct.replace('isEditMode=false','isEditMode=true')]){
 const g={...grant,operations:[op('jetengine_listing_load_more',page,body)]};
 assert.equal(make(g).admit({...req,body}).allow,false);
}
const noCache=page+'?nocache=1';
const scoped=make({...grant,operations:[op('jetengine_listing_load_more',noCache,direct)]});
assert.equal(scoped.admit(req).allow,false);
assert.equal(scoped.admit({...req,url:noCache}).allow,true);
assert.throws(()=>make({...grant,operations:[op('jetengine_listing_load_more',page+'?rest_route=bad',direct)]}));
assert.throws(()=>make({...grant,page:'https://example.com/other/'}));
assert.throws(()=>make({...grant,operations:[op('jetsmartfilters_render','https://evil.example/wp-admin/admin-ajax.php',filter)]}));
let forwarded=0,aborted=0;
for(const status of [200,302,307,308]){
 await forwardDiagnosticPost({fetch:async opts=>{assert.deepEqual(opts,{maxRedirects:0,maxRetries:0});return {status:()=>status};},abort:()=>aborted++,fulfill:()=>forwarded++});
}
assert.equal(forwarded,1);assert.equal(aborted,3);
console.log('DIAGNOSTIC_POST_POLICY: PASS default denial, exact body, origin, frame, credentials, expiry, budget, native actions and redirect denial');
