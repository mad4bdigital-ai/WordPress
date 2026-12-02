// Passive native JetEngine transport correlation. No request admission, no
// request replay, no response body or signed settings exported.
export function installDirectListingTransportObserver(){
 if(window.__mad4bDirectListingTransport)return;
 const fields=['data-post-id','data-mad4b-listing-item-kind','data-mad4b-listing-item-query',
  'data-mad4b-listing-item-page','data-mad4b-listing-loop-count','data-mad4b-listing-result-position',
  'data-mad4b-listing-expected-object','data-mad4b-listing-source-match','data-mad4b-listing-identity-kind',
  'data-mad4b-listing-fragment','data-mad4b-listing-fragment-pages','data-mad4b-listing-semantic-bound',
  'data-mad4b-fragment-query-count','data-mad4b-fragment-selector-state','data-mad4b-fragment-selector-families',
  'data-mad4b-fragment-selector-checked','data-mad4b-fragment-selector-mismatches','data-mad4b-fragment-delta-state',
  'data-mad4b-fragment-delta-missing','data-mad4b-fragment-delta-extra'];
 const policyFields=['wp-scope-state','wp-scope-kind','wp-scope-allowed','wp-scope-returned','wp-scope-outside',
  'policy-state','policy-kind','policy-stages','policy-input','policy-output','policy-removed'];
 fields.push(...policyFields.map(k=>'data-mad4b-fragment-'+k));
 let policyObserved=false;
 function policyBatch(nodes,grid,page){
  const results=nodes.filter(n=>n.getAttribute('data-mad4b-listing-item-kind')==='result');
  const count=results.length;
  const integer=(v,max)=>typeof v==='string'&&/^(0|[1-9][0-9]*)$/.test(v)&&Number(v)<=max?Number(v):null;
  const bound=results.filter((n,i)=>n.getAttribute('data-mad4b-listing-semantic-bound')==='1'&&
   n.getAttribute('data-mad4b-listing-identity-kind')==='post'&&n.getAttribute('data-mad4b-listing-source-match')==='1'&&
   n.getAttribute('data-mad4b-listing-result-position')===String(i+1)&&n.getAttribute('data-mad4b-listing-loop-count')===String(count)&&pos(n.getAttribute('data-post-id'))!==null&&
   n.getAttribute('data-post-id')===n.getAttribute('data-mad4b-listing-expected-object')).length;
  const read=k=>{
   const key='data-mad4b-'+(grid?'query-':'fragment-')+k;
   return grid?grid.getAttribute(key):results[0]?.getAttribute(key)??null;
  };
  const values=policyFields.map(read),out={};
  const conflict=!grid&&results.some(n=>n.getAttribute('data-mad4b-fragment-query-count')!==results[0]?.getAttribute('data-mad4b-fragment-query-count')||policyFields.some((k,i)=>n.getAttribute('data-mad4b-fragment-'+k)!==values[i]));
  const [state,k,allow,ret,ext,ps,pk,st,inp,outp,rem]=values;
  if(values.slice(0,5).some(x=>x!==null)){
   const allowed=integer(allow,10000),returned=integer(ret,1000),outside=integer(ext,1000);
   out.post_scope=!conflict&&['owner_scope_match','owner_scope_mismatch'].includes(state)&&k==='service_post_type_scope'&&allowed!==null&&returned!==null&&outside!==null&&outside<=returned&&(state!=='owner_scope_match'||outside===0)?{state,kind:k,allowed,returned,outside,bound_items:bound}:null;
  }
  if(values.slice(5).some(x=>x!==null)){
   const kinds=typeof pk==='string'?pk.split(','):[],stages=integer(st,2),input=integer(inp,1000),output=integer(outp,1000),removed=integer(rem,2000);
   out.transformation=!conflict&&['owner_policy_match','owner_policy_mismatch'].includes(ps)&&stages>0&&stages===kinds.length&&
    kinds.every(x=>['service_channel_visibility','recommendation_audience_visibility'].includes(x))&&new Set(kinds).size===kinds.length&&
    input!==null&&output!==null&&removed!==null&&(ps!=='owner_policy_match'||input-output===removed)?
    {state:ps,kinds,input,output,removed,bound_items:bound}:null;
  }
  if(Object.keys(out).length)policyObserved=true;
  const q=grid?grid.getAttribute('data-mad4b-query-result-count'):results[0]?.getAttribute('data-mad4b-fragment-query-count');
  return {page,result_count:count,query_count:integer(q,1000),policy_evidence:Object.keys(out).length?out:null};
 }
 const owners=new WeakMap(),scopes=new Map(),responses=new WeakMap();
 let attached=false,complete=true,sentCount=0,verified=0,stale=0,unresolved=0,pending=0,jq=null;
 const pos=v=>typeof v==='string'&&/^[1-9][0-9]{0,6}$/.test(v)?Number(v):null;
 const attrs=n=>fields.map(k=>n.getAttribute(k));
 const items=grid=>[...grid.children].filter(n=>n.classList.contains('jet-listing-grid__item'));
 const snap=grid=>{
  if(!grid?.isConnected||grid.children.length>1000)return null;
  const children=items(grid);
  return {grid,nav:grid.getAttribute('data-nav'),query:grid.getAttribute('data-query-id'),
   pages:pos(grid.getAttribute('data-mad4b-native-pages')),
   initial:grid.getAttribute('data-mad4b-listing-render-page'),policySignature:JSON.stringify([...policyFields,'result-count'].map(k=>grid.getAttribute('data-mad4b-query-'+k))),rows:children.map(n=>({node:n,attrs:attrs(n)}))};
 };
 const same=(a,b,prefix=false)=>!!a&&!!b&&a.grid===b.grid&&a.nav===b.nav&&a.query===b.query&&a.pages===b.pages&&a.initial===b.initial&&a.policySignature===b.policySignature&&
  (prefix?a.rows.length<=b.rows.length:a.rows.length===b.rows.length)&&
  a.rows.every((r,i)=>r.node===b.rows[i].node&&JSON.stringify(r.attrs)===JSON.stringify(b.rows[i].attrs));
 function request(settings){
  if(typeof settings?.data!=='string'||settings.data.length>65536)return null;
  const f=new URLSearchParams(settings.data);
  if(!f.getAll('action').includes('jet_engine_ajax')||!f.getAll('handler').includes('listing_load_more'))return null;
  const invalid={invalid:true};
  const one=k=>f.getAll(k).length===1?f.get(k):null;
  if(one('action')!=='jet_engine_ajax'||one('handler')!=='listing_load_more'||String(settings.type).toUpperCase()!=='POST')return invalid;
  const u=new URL(settings.url,location.href);
  if(u.origin!==location.origin||u.username||u.password||u.hash||!(u.pathname===location.pathname||/\/wp-admin\/admin-ajax\.php$/.test(u.pathname)))return invalid;
  const page=pos(one('page_settings[page]')),query=pos(one('query[query_id]')),element=one('page_settings[element_id]');
  const sig=one('query[signature]'),widgetSig=one('widget_settings[_jet_engine_settings_signature]');
  if(!page||page<2||!query||one('query[custom_query_id]')!==String(query)||
   one('widget_settings[custom_query_id]')!==String(query)||!element||!sig||!widgetSig)return invalid;
  // Match exact native navigation payload; signatures are identity hints, not
  // browser-side authorization or cryptographic validation.
  const candidates=[...document.querySelectorAll('.jet-listing-grid__items[data-nav]')];
  if(candidates.length>250)return invalid;
  const matched=candidates.filter(g=>{
   if(g.getAttribute('data-query-id')!==String(query)||g.closest('[data-id]')?.getAttribute('data-id')!==element)return false;
   try{
    const n=JSON.parse(g.getAttribute('data-nav'));
    if(n.query?.signature!==sig||n.widget_settings?._jet_engine_settings_signature!==widgetSig)return false;
    const native=new URLSearchParams(jq.param({query:n.query,widget_settings:n.widget_settings}));
    const sent=[...f].filter(([k])=>k.startsWith('query[')||k.startsWith('widget_settings['));
    // Compare every serialized native field, including duplicate order.
    return native.toString()===new URLSearchParams(sent).toString();
   }catch{return false;}
  });
  const css=f.getAll('addedPostCSS[]');
  if(css.length>1000||css.some(v=>!pos(v)))return invalid;
  for(const k of ['page_settings[page]','addedPostCSS[]'])f.delete(k);
  return {page,query,grid:matched.length===1?matched[0]:null,scope:u.origin+u.pathname+u.search+'|'+f.toString()};
 }
 function sent(_e,xhr,settings){
  try{
   const r=request(settings);if(!r)return;
   if(sentCount>=1000){complete=false;return;}
   sentCount++;
   pending++;
   const owner={...r,before:snap(r.grid),event:null,overlap:false};
   owners.set(xhr,owner);
   if(!r.grid)return;
   let s=scopes.get(r.grid);
   if(!s){
    if(scopes.size>=250){complete=false;return;}
    s={grid:r.grid,scope:r.scope,pending:0,last:1,pages:owner.before?.pages??null,snapshot:owner.before,tokens:new Set(),invalid:false,policyBatches:owner.before?[policyBatch(owner.before.rows.map(r=>r.node),r.grid,1)]:[]};
    scopes.set(r.grid,s);
    if(!owner.before||owner.before.initial!=='1'||!owner.before.pages||!owner.before.rows.length||
      owner.before.grid.getAttribute('data-mad4b-query-result-id')!==String(r.query)||
      owner.before.rows.some(x=>x.attrs[3]!=='1'||x.attrs[2]!==String(r.query)||x.attrs[9]!==null))s.invalid=true;
   }
   owner.state=s;
   if(s.pending||s.invalid||s.scope!==r.scope||!same(s.snapshot,owner.before)||r.page!==s.last+1||r.page>s.pages){
    owner.overlap=true;s.invalid=true;
   }
   s.pending++;
  }catch{complete=false;}
 }
 // Native callback supplies the exact response object after the append.
 // Keep object references weakly; no markup, values, IDs or tokens exported.
 function updated(_e,args,response){
  try{
   if(!response||typeof response!=='object')return;
   const grid=args?.container?.[0];
   const s=scopes.get(grid);
   if(!s||!s.pending)return;
   const old=responses.get(response);
   responses.set(response,old?{ambiguous:true}:{grid,snapshot:snap(grid)});
  }catch{complete=false;}
 }
 function finish(_e,xhr){
  const o=owners.get(xhr);if(!o)return;
  owners.delete(xhr);pending--;
  const s=o.state;
  if(s)s.pending--;
  const unknown=()=>{unresolved++;if(s)s.invalid=true;};
  const old=()=>{stale++;if(s)s.invalid=true;};
  try{
   if(!s||o.invalid||o.overlap||s.invalid||!o.before||s.pending||xhr.status<200||xhr.status>=300)return unknown();
   const response=xhr.responseJSON,event=responses.get(response);
   if(response&&typeof response==='object')responses.delete(response);
   if(!response||response.success!==true||typeof response.data?.html!=='string'||response.data.html.length>1048576||
     !event||event.ambiguous||event.grid!==o.grid)return unknown();
   const current=snap(o.grid);
   if(!same(event.snapshot,current)||!same(o.before,current,true))return unknown();
   const t=document.createElement('template');t.innerHTML=response.data.html;
   const nodes=[...t.content.children];
   if(!nodes.length||nodes.length>1000||nodes.some(n=>!n.classList.contains('jet-listing-grid__item')))return unknown();
   const rows=nodes.map(attrs),added=current.rows.slice(o.before.rows.length);
   if(rows.length!==added.length||rows.some((r,i)=>JSON.stringify(r)!==JSON.stringify(added[i].attrs)))return unknown();
   const token=rows[0][9];
   if(typeof token!=='string'||!/^[a-f0-9]{32}$/.test(token))return unknown();
   if(s.tokens.has(token)||rows.some(r=>pos(r[3])!==null&&pos(r[3])<o.page))return old();
   if(rows.some(r=>r[9]!==token||r[3]!==String(o.page)||r[2]!==String(o.query)||pos(r[10])!==s.pages))return unknown();
   s.tokens.add(token);s.last=o.page;s.snapshot=current;s.policyBatches.push(policyBatch(nodes,null,o.page));verified++;
  }catch{unknown();}
 }
 function attach(){
  if(attached||typeof window.jQuery!=='function')return;
  try{
   jq=window.jQuery;const target=jq(document);
   target.on('ajaxSend.mad4bDirectListing',sent);
   target.on('jet-engine/listing-grid/after-load-more.mad4bDirectListing',updated);
   target.on('ajaxComplete.mad4bDirectListing',finish);
   attached=true;
  }catch{complete=false;}
 }
 document.addEventListener('readystatechange',attach);
 document.addEventListener('DOMContentLoaded',attach,{once:true});
 attach();
 window.__mad4bDirectListingTransport=()=>{
  const groups=[...scopes.values()].map(s=>({pages:s.pages,verified_pages:s.last-1,
   state:s.invalid||s.pending||!same(s.snapshot,snap(s.grid))?'unknown':s.last===s.pages?'covered':'partial'}));
  let fragmentGroups=0;
  for(const grid of document.querySelectorAll('.jet-listing-grid__items')){
   if(grid.closest('.slick-cloned,.swiper-slide-duplicate'))continue;
   fragmentGroups+=new Set(items(grid).filter(n=>!n.matches('.slick-cloned,.swiper-slide-duplicate'))
    .map(n=>n.getAttribute('data-mad4b-listing-fragment')).filter(t=>t!==null)).size;
  }
  return {contract:'mad4b.direct-listing-transport.v1',attached:attached&&jq===window.jQuery,complete,fragment_groups:fragmentGroups,
   sent:sentCount,verified,stale,unresolved,pending,groups,policy_observed:policyObserved,policy_groups:[...scopes.values()].map((s,i)=>({batches:groups[i].state==='unknown'?null:s.policyBatches}))};
 };
}
export function collectDirectListingTransport(){
 return typeof window.__mad4bDirectListingTransport==='function'?window.__mad4bDirectListingTransport():
  {contract:'mad4b.direct-listing-transport.v1',attached:false,complete:false,fragment_groups:0,sent:0,verified:0,stale:0,unresolved:0,pending:0,groups:[]};
}
export function directListingTransportStatus(r){
 if(r.stale)return 'failed';
 if(!r.sent)return r.fragment_groups?'unknown':'not_observed';
 if(!r.complete||!r.attached||r.pending||r.unresolved||r.verified!==r.sent||!r.groups.length||
  r.groups.some(g=>g.state==='unknown')||r.fragment_groups!==r.verified||
  r.groups.reduce((sum,g)=>sum+g.verified_pages,0)!==r.verified)return 'unknown';
 return 'passed';
}
export function directListingCoverageStatus(r){
 const status=directListingTransportStatus(r);
 return status!=='passed'?status:r.groups.every(g=>g.state==='covered')?'passed':'unknown';
}

// Only verified generations with every observed page bound can pass.
export function directListingPolicyCoverageStatus(row){
 if(!row.policy_observed)return 'not_observed';
 const structural=directListingCoverageStatus(row);
 if(structural==='failed')return 'failed';
 if(structural!=='passed'||!Array.isArray(row.policy_groups)||row.policy_groups.length!==row.groups.length)return 'unknown';
 let uncertain=false,failed=false;
 for(const [i,g] of row.policy_groups.entries()){
  if(!Array.isArray(g.batches)||g.batches.length!==row.groups[i].verified_pages+1){uncertain=true;continue;}
  let previous=null;
  for(const [j,b] of g.batches.entries()){
   if(b.page!==j+1||b.result_count<1||b.query_count!==b.result_count||!b.policy_evidence){uncertain=true;continue;}
   const signature=JSON.stringify(Object.keys(b.policy_evidence).sort().map(k=>[k,b.policy_evidence[k]?.kind??b.policy_evidence[k]?.kinds??null]));
   if(previous!==null&&previous!==signature)uncertain=true;previous=signature;
   for(const [key,p] of Object.entries(b.policy_evidence)){
    if(!p||p.bound_items!==b.result_count||(key==='transformation'?p.output:p.returned)!==b.result_count){uncertain=true;continue;}
    if(p.state.endsWith('_mismatch'))failed=true;
   }
  }
 }
 return failed?'failed':uncertain?'unknown':'passed';
}
