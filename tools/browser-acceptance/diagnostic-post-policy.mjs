import {createHash} from 'node:crypto';
import {requestBoundaryDecision} from './network-policy.mjs';

// Out-of-page authority: an operator/reviewed provider inventory supplies an
// exact request digest, not an action-name allowlist inferred from HTML.
// Native signatures and provider names alone do not prove read-only behavior.
const hash=body=>createHash('sha256').update(body,'utf8').digest('hex');
export const diagnosticPostDigest=hash;
function httpsUrl(raw,allowNativeNoCache=false){
 const u=new URL(raw);
 if(u.protocol!=='https:'||u.username||u.password||u.hash||(u.search&&!(allowNativeNoCache&&u.search==='?nocache=1'))||u.href!==raw)throw Error('diagnostic_post_url_invalid');
 return u;
}
export function createDiagnosticPostPolicy({target,grant,env={},now=()=>Date.now()}){
 const page=httpsUrl(target);
 if(grant===undefined||grant===null)return {admit:()=>({allow:false,reason:'post_not_granted'})};
 if(grant.contract!=='mad4b.diagnostic-read-post.v1'||grant.page!==page.href||
    !Array.isArray(grant.operations)||!grant.operations.length||grant.operations.length>250||
    !Number.isSafeInteger(grant.expires_at)||grant.expires_at<=now()||grant.expires_at>now()+3600000)
  throw Error('diagnostic_post_grant_invalid');
 const entries=new Map();
 for(const op of grant.operations){
  if(!op||!['jetengine_listing_load_more','jetsmartfilters_render'].includes(op.kind)||
     !/^[a-f0-9]{64}$/.test(op.body_sha256??'')||!/^[a-f0-9]{64}$/.test(op.review_digest??'')||
     !Number.isSafeInteger(op.uses)||op.uses<1||op.uses>10)throw Error('diagnostic_post_operation_invalid');
  const u=httpsUrl(op.url,op.kind==='jetengine_listing_load_more');
  if(u.origin!==page.origin||!(u.pathname===page.pathname||u.pathname.endsWith('/wp-admin/admin-ajax.php'))||
    (op.kind==='jetsmartfilters_render'&&!u.pathname.endsWith('/wp-admin/admin-ajax.php')))throw Error('diagnostic_post_operation_scope');
  const key=u.href+'|'+op.body_sha256;
  if(entries.has(key))throw Error('diagnostic_post_duplicate');
  entries.set(key,{kind:op.kind,left:op.uses});
 }
 return {admit({url,method,resourceType,mainFrame,body,headers={},redirected=false}){
  const deny=reason=>({allow:false,reason});
  if(now()>=grant.expires_at)return deny('post_grant_expired');
  if(method!=='POST'||resourceType!=='xhr'||!mainFrame||redirected)return deny('post_request_context');
  if(!requestBoundaryDecision({url,method,resourceType,origin:page.origin,env}).allow)return deny('post_network_boundary');
  if(typeof body!=='string'||!body.length||Buffer.byteLength(body)>65536||/[^\x21-\x7e]/.test(body)||/%(?![0-9a-fA-F]{2})/.test(body))return deny('post_body_invalid');
  const h=Object.fromEntries(Object.entries(headers).map(([k,v])=>[k.toLowerCase(),String(v)]));
  if(h.authorization||h['proxy-authorization']||h['x-wp-nonce']||
     /(?:^|;\s*)wordpress_(?:logged_in_|sec_|[a-f0-9]{32}=)/i.test(h.cookie??'')||
     !/^application\/x-www-form-urlencoded(?:\s*;\s*charset=utf-8)?$/i.test(h['content-type']??''))
   return deny('post_credentials_or_encoding');
  const entry=entries.get(url+'|'+hash(body));
  if(!entry||!entry.left)return deny('post_scope_not_granted');
  const f=new URLSearchParams(body);
  const one=k=>f.getAll(k).length===1?f.get(k):null;
  // Defense in depth: no PHP action aliases, scalar/array collisions or
  // method override fields. Exact body digest also binds all nested inputs.
  for(const k of f.keys())if(!/^[a-zA-Z0-9_-]+(?:\[[a-zA-Z0-9_|-]*\])*$/.test(k)||
    /^(?:_method|method|rest_route|action\[|handler\[|provider\[)/i.test(k))return deny('post_field_invalid');
  const valid=entry.kind==='jetengine_listing_load_more'?
   one('action')==='jet_engine_ajax'&&one('handler')==='listing_load_more'&&
    /^[1-9][0-9]{0,6}$/.test(one('page_settings[page]')??'')&&Number(one('page_settings[page]'))>=2&&
    one('isEditMode')==='false'&&!!one('query[signature]')&&!!one('widget_settings[_jet_engine_settings_signature]'):
   one('action')==='jet_smart_filters'&&/^jet-engine\/[a-zA-Z0-9_-]{1,100}$/.test(one('provider')??'')&&!f.has('handler');
  if(!valid)return deny('post_native_operation_invalid');
  entry.left--;
  return {allow:true,reason:'reviewed_read_operation',kind:entry.kind};
 }};
}
// Never follow a POST redirect (Playwright route handlers may not intercept
// every redirected hop). Return the original response only when nonredirect.
export async function forwardDiagnosticPost(route){
 try{
  const response=await route.fetch({maxRedirects:0,maxRetries:0});
  if(response.status()>=300&&response.status()<400)return route.abort('blockedbyclient');
  return await route.fulfill({response});
 }catch{return route.abort('failed');}
}
