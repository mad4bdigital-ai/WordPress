import {createDiagnosticPostPolicy,diagnosticPostDigest} from './diagnostic-post-policy.mjs';

// Discovery is generic; execution remains limited to reviewed native adapters.
// The caller must authenticate the review and runtime inventory out of page.
const adapters=Object.freeze({
 jetengine_listing_load_more:'jet_engine_ajax',
 jetsmartfilters_render:'jet_smart_filters'
});
const digest=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
function exactOrigin(raw){
 const u=new URL(raw);
 if(u.protocol!=='https:'||u.username||u.password||u.search||u.hash)throw Error('diagnostic_inventory_origin');
 return u.origin;
}
function callbackDigest(row){
 if(row.resolved!==true||!Array.isArray(row.callbacks)||!row.callbacks.length||row.callbacks.length>100)return null;
 const normalized=[];
 for(const c of row.callbacks){
  if(!Number.isSafeInteger(c.priority)||typeof c.symbol!=='string'||!/^[A-Za-z0-9_\\:]+$/.test(c.symbol)||
    typeof c.path!=='string'||!c.path||c.path.startsWith('/')||!/^[-A-Za-z0-9_./]+$/.test(c.path)||c.path.split('/').includes('..')||
    !digest(c.sha256)||!Number.isSafeInteger(c.line)||c.line<1||!Number.isSafeInteger(c.accepted_args)||c.accepted_args<0)return null;
  normalized.push({priority:c.priority,symbol:c.symbol,path:c.path,sha256:c.sha256,line:c.line,accepted_args:c.accepted_args});
 }
 const actual=diagnosticPostDigest(JSON.stringify(normalized));
 return actual===row.callback_digest?actual:null;
}
export function qualifyDiagnosticOperations({page,inventory,review,dispatchObservations=[],now=Date.now()}){
 if(inventory?.contract!=='mad4b.ajax-operation-observation.v1'||inventory.authorizing!==false||inventory.read_only_certified!==false||
   inventory.lane!=='read_only_wp_cli'||inventory.complete!==true||!Array.isArray(inventory.operations)||inventory.operations.length>1000||
   !Number.isSafeInteger(inventory.observed_epoch)||inventory.observed_epoch*1000>now+5000||now-inventory.observed_epoch*1000>300000||
   exactOrigin(inventory.site_url)!==exactOrigin(page))throw Error('diagnostic_inventory_invalid_or_stale');
 if(review?.contract!=='mad4b.diagnostic-operation-review.v1'||review.page!==page||
   !digest(review.review_digest)||!Number.isSafeInteger(review.expires_at)||review.expires_at<=now||review.expires_at>now+3600000||
   !Array.isArray(review.operations)||!review.operations.length||review.operations.length>250)
  throw Error('diagnostic_review_invalid');
 const hooks=new Map();
 for(const r of inventory.operations){
  if(!r||typeof r.action!=='string'||!/^[A-Za-z0-9_-]{1,150}$/.test(r.action)||typeof r.anonymous!=='boolean'||
    r.hook!==(r.anonymous?'wp_ajax_nopriv_':'wp_ajax_')+r.action||hooks.has(r.hook)||
    r.read_only_certified!==false||r.authorizing!==false)throw Error('diagnostic_inventory_row_invalid');
  hooks.set(r.hook,r);
 }
 // Conditional registrations need a trusted, exact prior dispatch observation.
 // Neither the browser nor this function runs a request to obtain one.
 if(!Array.isArray(dispatchObservations)||dispatchObservations.length>250)throw Error('diagnostic_dispatch_inventory_invalid');
 const dispatch=new Map();
 for(const d of dispatchObservations){
  const r=d?.operation;
  if(d?.contract!=='mad4b.ajax-dispatch-observation.v1'||d.lane!=='native_pre_dispatch'||
   d.authorizing!==false||d.read_only_certified!==false||!Number.isSafeInteger(d.observed_epoch)||
   d.observed_epoch*1000>now+5000||now-d.observed_epoch*1000>300000||
   exactOrigin(d.site_url)!==exactOrigin(page)||exactOrigin(d.url.replace(/\?nocache=1$/,''))!==exactOrigin(page)||
   !digest(d.body_sha256)||!r||r.anonymous!==true||typeof r.action!=='string'||!/^[A-Za-z0-9_-]{1,150}$/.test(r.action)||
   r.hook!=='wp_ajax_nopriv_'+r.action||r.authorizing!==false||r.read_only_certified!==false)throw Error('diagnostic_dispatch_observation_invalid');
  const key=JSON.stringify([r.hook,d.url,d.body_sha256]);
  if(dispatch.has(key))throw Error('diagnostic_dispatch_duplicate');
  dispatch.set(key,r);
 }
 const operations=[],decisions=[];
 for(const op of review.operations){
  if(!op||!Object.hasOwn(adapters,op.kind)||op.read_only_reviewed!==true||!digest(op.callback_digest)||
    !digest(op.body_sha256)||typeof op.url!=='string'||!Number.isSafeInteger(op.uses)||op.uses<1||op.uses>10)
   throw Error('diagnostic_review_operation_invalid');
  const hook='wp_ajax_nopriv_'+adapters[op.kind],registered=hooks.get(hook);
  const observed=dispatch.get(JSON.stringify([hook,op.url,op.body_sha256]));
  const row=registered??observed;
  let state;
  if(!row)state='REGISTRATION_NOT_OBSERVED';
  else if(callbackDigest(row)===null||(observed&&callbackDigest(observed)===null))state='CALLBACK_UNRESOLVED';
  else if(row.callback_digest!==op.callback_digest||(observed&&observed.callback_digest!==row.callback_digest))state='CALLBACK_SOURCE_DRIFT';
  else{
   state=registered?'REVIEW_MATCHED':'CONDITIONAL_REVIEW_MATCHED';
   operations.push({kind:op.kind,url:op.url,body_sha256:op.body_sha256,review_digest:review.review_digest,uses:op.uses});
  }
  decisions.push({kind:op.kind,state});
 }
 // Atomic per scan: never silently issue a partial grant for a changed plan.
 const complete=operations.length===review.operations.length;
 const grant=complete?{contract:'mad4b.diagnostic-read-post.v1',page,expires_at:review.expires_at,operations}:null;
 if(grant)createDiagnosticPostPolicy({target:page,grant,now:()=>now});
 return {contract:'mad4b.diagnostic-operation-qualification.v1',complete,decisions,grant,
  certifies_read_only:false,review_authority_verified:false};
}
