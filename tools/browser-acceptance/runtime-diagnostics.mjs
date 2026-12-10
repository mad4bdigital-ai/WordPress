// Separate active diagnostic mode; never produces acceptance certification.
import { createHash } from 'node:crypto';
import { requestBoundaryDecision } from './network-policy.mjs';
import {createDiagnosticPostPolicy,forwardDiagnosticPost} from './diagnostic-post-policy.mjs';
import { ajaxLifecycle } from './ajax-lifecycle.mjs';
import {validatePublicationOracle,observePublicationVisibility} from './publication-visibility.mjs';
import {captureNavigationHTML,observeRawHTML} from './raw-html-observation.mjs';
import {installHierarchyObserver,collectHierarchyState,hierarchyStatus,hierarchyResponseStatus,hierarchyParentStatus} from './filter-hierarchy-observation.mjs';
import {collectFilterProviderState,filterProviderStatus} from './filter-provider-observation.mjs';
import {collectFilterIndexerState,filterIndexerStatus,collectFilterIndexerRules,filterIndexerEffectStatus} from './filter-indexer-observation.mjs';
import {installFilterEventObserver,collectFilterEvents,filterEventStatus,filterDomStatus,filterListingStatus,filterGenerationStatus,filterCoverageStatus, filterSemanticCoverageStatus,filterPolicyCoverageStatus} from './filter-event-observation.mjs';
import { collectListingResults, compareListingResult, compareListingIdentity, collectLazyListingState, compareListingPagination, compareListingFragments, compareListingSelectors, compareListingNativePage, compareListingPolicy, compareListingFragmentSemantics } from './listing-result-observation.mjs';
import {installDirectListingTransportObserver,collectDirectListingTransport,directListingTransportStatus,directListingCoverageStatus,directListingPolicyCoverageStatus} from './direct-listing-transport-observation.mjs';
const digest=s=>createHash('sha256').update(String(s)).digest('hex').slice(0,24);
const token=s=>String(s||'unknown').replace(/[^a-zA-Z0-9_.:-]/g,'_').slice(0,100)||'unknown';
export function diagnosticAccumulator(page,device){
 const rows=new Map();
 return {add(channel,kind,component='page',status='failed'){
  const row={page,device,component:token(component),channel:token(channel),kind:token(kind),status};
  const key=JSON.stringify([row.component,row.channel,row.kind]);const old=rows.get(key);
  if(old?.status==='failed'&&status!=='failed')return;
  if(rows.size>=500&&!old)return;
  rows.set(key,{...row,occurrences:(old?.occurrences||0)+1});
 },packet(){return {contract:'mad4b.browser-observation.v1',captured_at:new Date().toISOString(),checks:[...rows.values()]};}};
}
export function resourceComponent(raw){try{const u=new URL(raw);const m=u.pathname.match(/\/wp-content\/(plugins|themes|mu-plugins)\/([^/]+)/);return m?token(m[1]+':'+m[2]):'resource:'+digest(u.origin+u.pathname);}catch{return 'page';}}
export function compareCarouselContract(expected,actual){
 const result=[];for(const x of expected){const y=actual.find(v=>v.id===x.id);if(!y||typeof x.enabled!=='boolean'||typeof y.enabled!=='boolean')continue;
 result.push({component:x.id,kind:'carousel_autoplay_drift',status:x.enabled===y.enabled?'passed':'failed'});
 if(x.enabled&&y.enabled&&x.delay>0&&y.delay>0)result.push({component:x.id,kind:'carousel_delay_drift',status:x.delay===y.delay?'passed':'failed'});
 }return result;
}
// Geometry is a candidate unless the source establishes the intended layout.
export function compareLayoutContract(expected,actual){
 const result=[];for(const x of expected){const y=actual.find(v=>v.id===x.id);if(!y||x.ambiguous||y.ambiguous)continue;
 if(typeof x.visible==='boolean'&&typeof y.visible==='boolean')result.push({component:x.id,kind:'responsive_visibility_drift',status:x.visible===y.visible?'passed':'failed'});
 if(!x.visible||!y.visible)continue;
 if(Number.isFinite(x.gap)&&Number.isFinite(y.gap))result.push({component:x.id,kind:'excessive_layout_gap',status:y.gap>x.gap+32&&y.gap>Math.max(64,x.gap*1.5)?'failed':'passed'});
 if(typeof x.overlap==='boolean'&&typeof y.overlap==='boolean'&&!x.overlap)result.push({component:x.id,kind:'layout_overlap',status:y.overlap?'failed':'passed'});
 }return result;
}
export function comparePageLayerStack(expected,actual){
 const unknown=[{component:'page',kind:'page_layer_stack_baseline_missing',status:'unknown'}];
 const valid=x=>x&&x.contract==='mad4b.page-layer-stack.v1'&&x.complete===true&&typeof x.page_key==='string'&&Array.isArray(x.layers)&&Array.isArray(x.relations);
 if(!valid(expected)||!valid(actual)||expected.page_key!==actual.page_key||expected.language!==actual.language||!expected.language||expected.viewport?.width!==actual.viewport?.width||expected.viewport?.height!==actual.viewport?.height)return unknown;
 const result=[],before=new Map(),after=new Map();
 for(const row of expected.layers){if(!row||typeof row.key!=='string'||before.has(row.key))return unknown;before.set(row.key,row);}
 for(const row of actual.layers){if(!row||typeof row.key!=='string'||after.has(row.key))return unknown;after.set(row.key,row);}
 const protectedRoles=new Set(['header','navigation','booking','dialog','modal','sticky_navigation','sticky','fixed']);
 for(const [key,row] of before){const next=after.get(key);if(!next){if(protectedRoles.has(row.role))result.push({component:key,kind:'page_layer_owner_missing',status:'failed'});continue;}
  if(row.position!==next.position||row.role!==next.role||JSON.stringify(row.context_path)!==JSON.stringify(next.context_path))result.push({component:key,kind:'page_stacking_context_changed',status:'failed'});
 }
 const relKey=x=>x.front+'|'+x.back,current=new Map(actual.relations.map(x=>[relKey(x),x]));
 const currentLayers=new Map(actual.layers.map(x=>[x.key,x]));
 const intersects=(a,b)=>a&&b&&a.left<b.right-8&&a.right>b.left+8&&a.top<b.bottom-8&&a.bottom>b.top+8;
 for(const relation of expected.relations){const k=relKey(relation);if(current.has(k))continue;const reverse=relation.back+'|'+relation.front;if(current.has(reverse)){result.push({component:relation.front,kind:'page_layer_order_regression',status:'failed'});continue;}if(intersects(currentLayers.get(relation.front)?.bounds,currentLayers.get(relation.back)?.bounds))result.push({component:relation.front,kind:'page_layer_order_unresolved',status:'unknown'});}
 for(const relation of actual.relations){if(!after.has(relation.front)||!before.has(relation.back)||before.has(relation.front))continue;const protectedOwner=before.get(relation.back);if(!protectedRoles.has(protectedOwner.role))continue;const newRole=after.get(relation.front).role,oldRole=protectedOwner.role;const intentionalHigher=(['dialog','modal'].includes(newRole)&&!['dialog','modal'].includes(oldRole))||(newRole==='booking'&&['sticky_navigation','sticky','fixed','content'].includes(oldRole))||(['header','navigation'].includes(newRole)&&['sticky_navigation','sticky','fixed','content'].includes(oldRole))||(['sticky_navigation','sticky'].includes(newRole)&&oldRole==='content');if(!intentionalHigher)result.push({component:relation.front,kind:'new_layer_occludes_priority_owner',status:'failed'});}
 const dedup=new Map();for(const row of result)dedup.set([row.component,row.kind].join('|'),row);
 return [...dedup.values()].sort((a,b)=>a.component.localeCompare(b.component)||a.kind.localeCompare(b.kind));
}
// Capture page-wide stacking, not a detached template's local z-index values.
export function collectPageLayerStack(maxLayers=600){
 const clean=s=>String(s||'').replace(/[^a-zA-Z0-9_-]/g,'_').slice(0,80);
 const createsContext=(e,cs)=>cs.position==='fixed'||cs.position==='sticky'||(cs.zIndex!=='auto'&&(['absolute','relative'].includes(cs.position)||['flex','grid'].includes(getComputedStyle(e.parentElement||e).display)))||Number(cs.opacity)<1||cs.transform!=='none'||cs.filter!=='none'||cs.perspective!=='none'||cs.isolation==='isolate'||cs.mixBlendMode!=='normal'||/(paint|layout|strict|content)/.test(cs.contain)||cs.willChange.split(',').some(x=>['transform','opacity','filter','perspective'].includes(x.trim()));
 const identityCache=new WeakMap(),identityCounts=new Map(),identity=(e,i)=>{if(identityCache.has(e))return identityCache.get(e);const doc=e.closest('[data-elementor-id]')?.getAttribute('data-elementor-id');const id=e.getAttribute('data-id');let key;if(doc&&id){const post=e.closest('.jet-listing-grid__item')?.getAttribute('data-post-id');const objectId=typeof post==='string'&&/^[1-9][0-9]{0,14}$/.test(post)?post:'page';const base=[doc,id,objectId].join(':');const ordinal=(identityCounts.get(base)||0)+1;identityCounts.set(base,ordinal);key='elementor:'+clean(doc)+':'+clean(id)+':'+objectId+':'+ordinal;}else if(e.id)key='id:'+clean(e.id)+':'+i;else{const role=e.getAttribute('role')||e.tagName.toLowerCase(),classes=[...e.classList].sort().slice(0,3).map(clean).join('.');key='landmark:'+clean(role+'-'+classes)+':'+i;}identityCache.set(e,key);return key;};
 const roleOf=(e,cs)=>{if(e.matches('[role=dialog],[aria-modal=true],dialog,.elementor-popup-modal,.dialog-widget'))return e.matches('dialog,[role=dialog],[aria-modal=true]')?'dialog':'modal';if(e.matches('header,[role=banner],.elementor-location-header'))return 'header';if(e.matches('nav,[role=navigation],.elementor-location-nav'))return 'navigation';if(e.matches('[id*=booking i],[class*=booking i],[data-booking]'))return 'booking';if(cs.position==='sticky'&&e.matches('[class*=nav i],[class*=menu i],[class*=toc i],[role=navigation],[data-sticky]'))return 'sticky_navigation';if(cs.position==='sticky')return 'sticky';if(cs.position==='fixed')return 'fixed';return 'content';};
 const all=[...document.querySelectorAll('body *')],rows=[],elToKey=new Map(),contextMemo=new WeakMap(),ordinal=new WeakMap();
 all.forEach((e,i)=>ordinal.set(e,i));
 const pool=all.filter(e=>{const cs=getComputedStyle(e);return e.matches('.elementor-element[data-id],header,nav,main,article,[role=banner],[role=navigation],[role=main],[role=dialog],[aria-modal=true],dialog,.site-content,.elementor-location-header,.elementor-location-footer,.elementor-location-single,.elementor-location-archive,.elementor-popup-modal,.dialog-widget,.elementor-sticky,[data-sticky],form,[data-booking]')||cs.position==='sticky'||cs.position==='fixed'||createsContext(e,cs);});
 const candidates=pool.slice(0,Math.max(1,Math.min(1000,maxLayers)));
 const contextPath=e=>{const path=[];let p=e.parentElement;while(p){const cs=getComputedStyle(p);if(createsContext(p,cs)){if(!contextMemo.has(p))contextMemo.set(p,identity(p,ordinal.get(p)||0));path.unshift(contextMemo.get(p));}p=p.parentElement;}return ['page-root',...path];};
 candidates.forEach((e,i)=>{const cs=getComputedStyle(e),r=e.getBoundingClientRect();const key=identity(e,i);if(elToKey.has(e))return;elToKey.set(e,key);const zi=cs.zIndex==='auto'?'auto':String(Number.parseInt(cs.zIndex,10));rows.push({key,role:roleOf(e,cs),position:cs.position,z_index:zi,context_path:contextPath(e),sticky_top:cs.position==='sticky'?cs.top:'',visible:!!(r.width&&r.height&&cs.display!=='none'&&cs.visibility!=='hidden'),bounds:{left:Math.round(r.left+scrollX),top:Math.round(r.top+scrollY),right:Math.round(r.right+scrollX),bottom:Math.round(r.bottom+scrollY)}});});
 const relations=[];for(let i=0;i<candidates.length&&relations.length<1200;i++){const a=candidates[i],ak=elToKey.get(a);if(!ak)continue;const ar=a.getBoundingClientRect();for(let j=i+1;j<candidates.length&&relations.length<1200;j++){const b=candidates[j],bk=elToKey.get(b);if(!bk||a.contains(b)||b.contains(a))continue;const br=b.getBoundingClientRect(),left=Math.max(ar.left,br.left),right=Math.min(ar.right,br.right),top=Math.max(ar.top,br.top),bottom=Math.min(ar.bottom,br.bottom);if(right-left<8||bottom-top<8)continue;const hit=document.elementFromPoint((left+right)/2,(top+bottom)/2);if(!hit)continue;const aFront=a===hit||a.contains(hit),bFront=b===hit||b.contains(hit);if(aFront!==bFront)relations.push({front:aFront?ak:bk,back:aFront?bk:ak});}}
 const renderedDocuments=[],renderedDocumentSet=new Set();let renderedDocumentsComplete=true;for(const node of document.querySelectorAll('[data-elementor-id]')){const raw=node.getAttribute('data-elementor-id')||'';if(!/^[1-9][0-9]{0,14}$/.test(raw)){renderedDocumentsComplete=false;continue;}const id=Number(raw);if(!Number.isSafeInteger(id)||id<1){renderedDocumentsComplete=false;continue;}renderedDocumentSet.add(id);}renderedDocuments.push(...[...renderedDocumentSet].sort((a,b)=>a-b));return {contract:'mad4b.page-layer-stack.v1',complete:pool.length<=maxLayers&&rows.length===pool.length,total_layers:Math.min(pool.length,10000),page_key:location.pathname,language:document.documentElement.lang||'',viewport:{width:innerWidth,height:innerHeight},rendered_documents:renderedDocuments,rendered_documents_complete:renderedDocumentsComplete,layers:rows,relations};
}

export function compareInteractionContract(expected,actual){
 const result=[];for(const x of expected){const matches=actual.filter(v=>v.id===x.id&&v.kind===x.kind);if(x.status!=='passed')continue;const y=matches.length===1?matches[0]:null;result.push({component:x.id,kind:x.kind+'_runtime_regression',status:y&&['passed','failed'].includes(y.status)?y.status:'unknown'});}return result;
}
// Only explicit local UI relationships; never submit forms or click arbitrary links.
export async function observeLocalInteractions(page){
 const probes=await page.evaluate(()=>{const result=[];const ids=new Set();for(const e of document.querySelectorAll('[role=tab][aria-controls],button[aria-expanded][aria-controls],summary')){
  if(!e.getClientRects().length||e.closest('form')||e.matches(':disabled')||e.tagName==='BUTTON'&&e.type==='submit')continue;
  const owner=e.closest('[data-id]')?.getAttribute('data-id');if(!owner||!/^[a-zA-Z0-9_-]+$/.test(owner))continue;
  const controls=e.getAttribute('aria-controls');const kind=e.matches('summary')?'accordion':e.getAttribute('role')==='tab'?'tab':'disclosure';
  if(kind==='accordion'&&e.parentElement?.tagName!=='DETAILS')continue;
  if(kind!=='accordion'&&(!controls||!document.getElementById(controls)||!e.id||document.querySelectorAll('[id]').length===0))continue;
  if(kind==='tab'&&e.getAttribute('aria-selected')!=='false')continue;
  const key=owner+':'+kind;if(ids.has(key))continue;ids.add(key);result.push({id:key,kind,elementId:e.id,owner,controls});if(result.length>=12)break;
 }return result;});
 const results=[];for(const p of probes){let status='unknown';try{
 const locator=p.kind==='accordion'?page.locator(`[data-id="${p.owner}"] details > summary`):page.locator('[id='+JSON.stringify(p.elementId)+']');
 if(await locator.count()!==1){results.push({id:p.id,kind:p.kind,status});continue;}
 const read=()=>locator.evaluate(e=>{if(e.matches('summary'))return String(e.parentElement.open);const attr=e.getAttribute('role')==='tab'?'aria-selected':'aria-expanded';return e.getAttribute(attr);});
 const before=await read();if(!['true','false'].includes(before)){results.push({id:p.id,kind:p.kind,status});continue;}
 await locator.click({timeout:2000});
 // Wait for a native DOM state transition, not a fixed delay. Timeout alone
 // cannot distinguish a broken interaction from an unfinished one.
 const end=Date.now()+5000;
 while(Date.now()<end){
  const after=await read();
  if(after!==before&&['true','false'].includes(after)){status='passed';break;}
  await page.waitForTimeout(100);
 }
 }catch{/* blocked or detached is not conclusive */}results.push({id:p.id,kind:p.kind,status});}return results;
}
// Positive DOM evidence only. A missing wrapper does not establish that a
// template cannot render on this route (lazy, conditional and popup content).
export async function observeElementorDocuments(page){
 return page.evaluate(()=>{
  const documents=new Map();let malformed=0;
  for(const e of document.querySelectorAll('.elementor[data-elementor-id]')){
   const raw=e.getAttribute('data-elementor-id');
   const type=e.getAttribute('data-elementor-type')||'';
   const postType=e.getAttribute('data-elementor-post-type')||'';
   if(!/^[1-9][0-9]*$/.test(raw||'')||!Number.isSafeInteger(Number(raw))||
      !/^[a-zA-Z0-9_-]{0,80}$/.test(type)||!/^[a-zA-Z0-9_-]{0,80}$/.test(postType)){malformed++;continue;}
   const key=JSON.stringify([raw,type,postType]);
   const row=documents.get(key)||{id:Number(raw),type,post_type:postType,instances:0,visible_instances:0};
   row.instances++;
   const rect=e.getBoundingClientRect(),style=getComputedStyle(e);
   if(rect.width>0&&rect.height>0&&style.visibility==='visible'&&style.display!=='none')row.visible_instances++;
   documents.set(key,row);
  }
  const rows=[...documents.values()].sort((a,b)=>a.id-b.id||a.type.localeCompare(b.type)||a.post_type.localeCompare(b.post_type));
  const language=document.documentElement.lang||'';
  return {contract:'mad4b.elementor-dom-document-observation.v1',language:/^[a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{1,8}){0,5}$/.test(language)?language:'',documents:rows.slice(0,500),
   malformed_wrappers:malformed,truncated:rows.length>500,complete_route_scope:false,
   absence_proven:false,authorizing:false};
 });
}
// Compare native selection/queue and printed state with actual Elementor wrappers.
export function compareElementorLocations(evidence,actual){
 if(!evidence||evidence.contract!=='mad4b.elementor-location-evidence.v1'||!evidence.locations||typeof evidence.locations!=='object'||Array.isArray(evidence.locations))return [];
 const result=[];
 for(const [location,row] of Object.entries(evidence.locations)){
  if(!/^[a-zA-Z0-9_-]{1,80}$/.test(location))continue;
  const valid=x=>Array.isArray(x)&&x.every(id=>Number.isSafeInteger(id)&&id>0)&&new Set(x).size===x.length;
  const expected=row?.expected,printed=row?.printed,rendered=actual?.[location]??[];
  const status=row?.complete===true&&valid(expected)&&valid(printed)&&valid(rendered)?
   (expected.every(id=>printed.includes(id)&&rendered.includes(id))&&printed.every(id=>expected.includes(id))&&rendered.every(id=>expected.includes(id))?'passed':'failed'):'unknown';
  result.push({component:location,kind:'elementor_location_template_parity',status});
 }
 for(const location of Object.keys(actual??{})){
  if(/^[a-zA-Z0-9_-]{1,80}$/.test(location)&&!Object.hasOwn(evidence.locations,location))result.push({component:location,kind:'elementor_location_template_parity',status:'unknown'});
 }
 return result;
}
// Browser-only evidence: instance ordinals are observation-local, not cross-site identities.
export function collectComponentInstances(maxInstances=1000){
 const nodes=[...document.querySelectorAll('.elementor-element[data-id]')];
 const rows=[],ordinals=new Map(),ancestorHidden=new WeakMap();
 const hiddenByAncestor=e=>{
  const trail=[];let current=e,hidden=false;
  while(current){
   if(ancestorHidden.has(current)){hidden=ancestorHidden.get(current);break;}
   trail.push(current);const css=getComputedStyle(current);
   if(css.display==='none'||css.contentVisibility==='hidden'||Number(css.opacity)===0){hidden=true;break;}
   current=current.parentElement;
  }
  for(const item of trail)ancestorHidden.set(item,hidden);
  return hidden;
 };
 const positiveId=value=>typeof value==='string'&&/^[1-9][0-9]*$/.test(value)&&Number.isSafeInteger(Number(value))?Number(value):null;
 for(const e of nodes.slice(0,maxInstances)){
  const elementId=e.getAttribute('data-id');
  if(!/^[a-zA-Z0-9_-]{1,100}$/.test(elementId||''))continue;
  const documentId=positiveId(e.closest('[data-elementor-id]')?.getAttribute('data-elementor-id'));
  const listing=e.closest('.jet-listing-grid__item');
  const objectId=positiveId(listing?.getAttribute('data-post-id'));
  const base=JSON.stringify([documentId,elementId,objectId]);const ordinal=(ordinals.get(base)||0)+1;ordinals.set(base,ordinal);
  const css=getComputedStyle(e),rect=e.getBoundingClientRect();
  const hidden=hiddenByAncestor(e)||['hidden','collapse'].includes(css.visibility);
  const visible=hidden?false:rect.width>0&&rect.height>0?true:null;
  const key=e.getAttribute('data-mad4b-component-key'),revision=e.getAttribute('data-mad4b-definition-digest');
  const markerDocument=positiveId(e.getAttribute('data-mad4b-document-id'));
  const nativeBinding=documentId!==null&&(!listing||objectId!==null)&&markerDocument===documentId&&/^[a-f0-9]{64}$/.test(key||'')&&/^[a-f0-9]{64}$/.test(revision||'')?
   {component_key:key,definition_digest:revision}:null;
  rows.push({document_id:documentId,element_id:elementId,object_id:objectId,instance_ordinal:ordinal,
   native_binding:nativeBinding,
   identity_complete:documentId!==null&&(!listing||objectId!==null),rendered:true,visible,
   geometry:{width:Math.round(rect.width),height:Math.round(rect.height)},
   accessibility_hidden:e.closest('[aria-hidden="true"],[inert]')!==null});
 }
 return {contract:'mad4b.presentation-component-observation.v1',complete:rows.length===nodes.length&&rows.every(x=>x.identity_complete),total:nodes.length,instances:rows};
}
export async function observeRuntime({browser,url,expectedCarousels=[],expectedLayout=[],expectedInteractions=[],probeInteractions=false,expectedLayerStack=null,viewport={width:427,height:952},env=process.env,settleMs=6000,readPostGrant,publicationOracle}){
 const target=new URL(url);if(target.protocol!=='https:'||target.username||target.password||target.search||target.hash||/\/(wp-admin|wp-json|wp-login\.php|xmlrpc\.php|wp-cron\.php)(\/|$)/i.test(target.pathname))throw Error('runtime_target_invalid');
 if(publicationOracle){validatePublicationOracle(publicationOracle,target.href);if(probeInteractions||readPostGrant)throw Error('publication_diagnostic_passive_only');}
 const postPolicy=createDiagnosticPostPolicy({target:target.href,grant:readPostGrant,env});
 const out=diagnosticAccumulator(target.href,`viewport-${viewport.width}x${viewport.height}`);
 const context=await browser.newContext({viewport,javaScriptEnabled:true,serviceWorkers:'block',acceptDownloads:false,permissions:[]});
 const blocked=new Set();const ajax=ajaxLifecycle(target.origin);
 try{
  if(typeof context.routeWebSocket!=='function')throw Error('runtime_websocket_boundary_unavailable');
  await context.routeWebSocket('**/*',s=>s.close());
  await context.route('**/*',async route=>{const r=route.request();const decision=requestBoundaryDecision({url:r.url(),resourceType:r.resourceType(),method:r.method(),origin:target.origin,env});let allow=decision.allow&&['GET','HEAD'].includes(r.method());if(r.resourceType()==='document')allow=allow&&r.url()===target.href&&r.frame().parentFrame()===null; if(!allow&&decision.allow&&r.method()==='POST'){
   let admission;try{admission=postPolicy.admit({url:r.url(),method:r.method(),resourceType:r.resourceType(),
    mainFrame:r.frame()===page.mainFrame(),body:r.postData(),headers:await r.allHeaders(),redirected:!!r.redirectedFrom()});}catch{}
   if(admission?.allow)return forwardDiagnosticPost(route);
  }
  if(!allow){blocked.add(r);ajax.blocked(r);return route.abort('blockedbyclient');}return route.continue();});
  await context.addInitScript(installFilterEventObserver);
  await context.addInitScript(installHierarchyObserver);
  await context.addInitScript(installDirectListingTransportObserver);
  const page=await context.newPage();
  page.on('pageerror',e=>out.add('javascript','pageerror','error:'+digest(e.name||'Error')));
  page.on('console',m=>{if(['error','warning'].includes(m.type()))out.add('console',m.type(),resourceComponent(m.location()?.url));});
  page.on('request',r=>ajax.start(r));
  page.on('requestfinished',r=>ajax.end(r));
  page.on('response',r=>{ajax.response(r.request(),r.status());if(r.status()>=400)out.add('network','http'+r.status(),resourceComponent(r.url()));});
  page.on('requestfailed',r=>{ajax.end(r,true);if(!blocked.has(r))out.add('network','request_failed',resourceComponent(r.url()));});
  try{const cdp=await context.newCDPSession(page);await cdp.send('Audits.enable');cdp.on('Audits.issueAdded',({issue})=>{const detail=Object.values(issue.details||{})[0]||{};out.add('devtools',issue.code,resourceComponent(detail.sourceCodeLocation?.url||detail.url));});}catch{out.add('observer','devtools_unavailable','page','unknown');}
  const response=await page.goto(target.href,{waitUntil:'domcontentloaded',timeout:30000});if(page.url()!==target.href||!response?.ok())return out.packet();
  const rawHTML=await captureNavigationHTML(response,target.href);
  const carouselSnapshot=()=>page.evaluate(()=>Array.from(document.querySelectorAll('.swiper,.swiper-container,.jet-listing-grid__items')).filter(e=>e.swiper&&e.getBoundingClientRect().height>0).map(e=>{const s=e.swiper;return {id:e.closest('[data-id]')?.getAttribute('data-id')||'',index:s.realIndex,enabled:s.params?.autoplay?.enabled===true,running:s.autoplay?.running===true,paused:s.autoplay?.paused===true,delay:Number(s.params?.autoplay?.delay||0),slides:s.slides?.length||0,locked:!!s.isLocked,loop:!!s.params?.loop,end:!!s.isEnd,stop:!!s.params?.autoplay?.stopOnLastSlide};}).filter(x=>x.id));
  await page.waitForTimeout(1500);
  const before=await carouselSnapshot();
  const wait=Math.max(1000,Math.min(15000,Math.max(settleMs,...before.map(x=>x.enabled?x.delay+1200:0))));
  await page.waitForTimeout(wait);
  const after=await carouselSnapshot();
  for(const check of compareCarouselContract(expectedCarousels,after))out.add('widget',check.kind,check.component,check.status);
  for(const x of before){const y=after.find(v=>v.id===x.id);if(!y||!x.enabled||x.slides<2||x.locked||x.paused||y.paused||x.stop&&x.end||x.delay+1000>wait)continue;out.add('widget','carousel_runtime_stalled',x.id,x.index!==y.index?'passed':!y.running?'failed':'unknown');}

  const layout=await page.evaluate(()=>{
    const nodes=[...document.querySelectorAll('.elementor-element[data-id]')];const counts=new Map();for(const e of nodes){const id=e.dataset.id;counts.set(id,(counts.get(id)||0)+1);}
    const visible=e=>{const r=e.getBoundingClientRect();return r.width>0&&r.height>0&&getComputedStyle(e).visibility==='visible';};
    const rows=[];for(const e of nodes){const id=e.dataset.id;if(counts.get(id)!==1)continue;const v=visible(e),r=e.getBoundingClientRect();const style=getComputedStyle(e);const row={id,visible:v};
      if(v&&style.display==='flex'&&style.flexDirection==='column'&&style.flexWrap==='nowrap'&&!e.closest('.swiper,.swiper-container,.jet-listing-grid__items')){
       const inner=e.querySelector(':scope > .e-con-inner')||e;const children=[...inner.children].filter(c=>c.matches('.elementor-element')&&visible(c)&&['static','relative'].includes(getComputedStyle(c).position));
       if(children.length>1){const rects=children.map(c=>c.getBoundingClientRect()).sort((a,b)=>a.top-b.top);row.gap=Math.round(Math.max(0,...rects.slice(1).map((b,i)=>b.top-rects[i].bottom)));row.overlap=rects.slice(1).some((b,i)=>{const a=rects[i];return a.bottom-b.top>8&&Math.min(a.right,b.right)-Math.max(a.left,b.left)>8;});}
      }rows.push(row);if(rows.length>=500)break;
    }return rows;
  });
  for(const check of compareLayoutContract(expectedLayout,layout))out.add('layout',check.kind,check.component,check.status);
  const checks=await page.evaluate(()=>{const result=[];const visible=e=>e.getClientRects().length>0&&getComputedStyle(e).visibility==='visible';const component=e=>e.closest('[data-id]')?.getAttribute('data-id')||e.tagName.toLowerCase();for(const e of document.querySelectorAll('input:not([type=hidden]),textarea,select'))if(visible(e))result.push({kind:'form_identity_missing',component:component(e),status:e.id||e.name?'passed':'failed'});for(const e of document.querySelectorAll('img[loading=lazy]'))if(visible(e))result.push({kind:'lazy_image_dimensions_missing',component:component(e),status:e.hasAttribute('width')&&e.hasAttribute('height')?'passed':'failed'});return result.slice(0,500);});
  for(const check of checks)out.add('dom',check.kind,check.component,check.status);
  const interactions=probeInteractions?await observeLocalInteractions(page):[];
  for(const check of compareInteractionContract(expectedInteractions,interactions))out.add('widget',check.kind,check.component,check.status);
  const pageLayerStack=await page.evaluate(collectPageLayerStack,600);
  const layerChecks=comparePageLayerStack(expectedLayerStack,pageLayerStack);
  for(const check of layerChecks)out.add('layout',check.kind,check.component,check.status);
  const componentInstances=await page.evaluate(collectComponentInstances,1000);
  componentInstances.page_layer_stack=pageLayerStack;
  const observedContext=await page.evaluate(()=>({language:document.documentElement.lang||null,viewport:{width:innerWidth,height:innerHeight}}));
  componentInstances.context={...observedContext,phase:probeInteractions?'post_interaction_observation':'initial_observation'};
  componentInstances.raw_html=await observeRawHTML(page,rawHTML);
  out.add('source','raw_navigation_evidence','page',componentInstances.raw_html.complete?'passed':'unknown');
  const templateEvidence=await page.evaluate(()=>{
    const marker=document.querySelectorAll('#mad4b-elementor-location-evidence');
    if(marker.length!==1)return null;
    try{
      const evidence=JSON.parse(marker[0].textContent);
      const actual=Object.create(null);
      for(const el of document.querySelectorAll('[data-elementor-id][class*="elementor-location-"]')){
        const id=Number(el.getAttribute('data-elementor-id'));
        for(const cls of el.classList){
          if(!cls.startsWith('elementor-location-'))continue;
          const location=cls.slice('elementor-location-'.length);
          (actual[location]??=[]).push(id);
        }
      }
      return {evidence,actual};
    }catch{return null;}
  });
  const alignment=componentInstances.raw_html.location_alignment;
  if(alignment&&alignment.status!=='not_applicable')out.add('source','native_location_source_dom_alignment','page',alignment.status);
  // Preserve the existing parity channel, but do not call a client-side
  // transition a native rendering defect.
  if(alignment?.receipt_bound){
   for(const row of alignment.locations){
    const status=['CONSISTENT','NATIVE_EMPTY'].includes(row.state)?'passed':
      ['NATIVE_PRINT_DIFFERS','SOURCE_MARKER_DIFFERS'].includes(row.state)?'failed':'unknown';
    out.add('elementor','elementor_location_template_parity',row.location,status);
   }
  }else if(templateEvidence)for(const check of compareElementorLocations(templateEvidence.evidence,templateEvidence.actual))
   out.add('elementor',check.kind,check.component,alignment?'unknown':check.status);
  const elementorDocuments=await observeElementorDocuments(page);

  const filterProviders=await page.evaluate(collectFilterProviderState,250);
  const filterStatus=filterProviderStatus(filterProviders);
  if(filterStatus!=='not_applicable')out.add('filter','native_filter_provider_readiness','page',filterStatus);
  componentInstances.filter_providers=filterProviders;
  const filterIndexer=await page.evaluate(collectFilterIndexerState,{});
  const indexerStatus=filterIndexerStatus(filterIndexer);
  if(indexerStatus!=='not_applicable')out.add('filter','native_indexed_counter_parity','page',indexerStatus);
  componentInstances.filter_indexer=filterIndexer;
  const indexerRules=await page.evaluate(collectFilterIndexerRules,{});
  const rulesStatus=filterIndexerStatus(indexerRules);
  if(rulesStatus!=='not_applicable')out.add('filter','native_indexed_rule_parity','page',rulesStatus);
  const effectStatus=filterIndexerEffectStatus(indexerRules);
  if(effectStatus!=='not_applicable')out.add('filter','native_indexed_rule_effect','page',effectStatus);
  componentInstances.filter_indexer_rules=indexerRules;
  const hierarchy=await page.evaluate(collectHierarchyState,250);
  const hierarchyVerdict=hierarchyStatus(hierarchy);
  if(hierarchyVerdict!=='not_applicable')out.add('filter','native_hierarchy_consistency','page',hierarchyVerdict);
  const hierarchyResponse=hierarchyResponseStatus(hierarchy);
  if(hierarchyResponse!=='not_observed')out.add('filter','native_hierarchy_response_parity','page',hierarchyResponse);
  const hierarchyParent=hierarchyParentStatus(hierarchy);
  if(hierarchyParent!=='not_observed')out.add('filter','native_hierarchy_parent_binding','page',hierarchyParent);
  componentInstances.filter_hierarchy=hierarchy;
  const filterEvents=await page.evaluate(collectFilterEvents);
  const eventStatus=filterEventStatus(filterEvents);
  if(eventStatus!=='not_observed')out.add('filter','native_filter_event_sequence','page',eventStatus);
  const domStatus=filterDomStatus(filterEvents);
  if(domStatus!=='not_observed')out.add('filter','native_filter_dom_transition','page',domStatus);
  const filterListing=filterListingStatus(filterEvents);
  if(!['not_observed','not_applicable'].includes(filterListing))out.add('filter','native_filter_listing_binding','page',filterListing);
  const generationStatus=filterGenerationStatus(filterEvents);
  if(generationStatus!=='not_observed')out.add('filter','native_filter_generation_binding','page',generationStatus);
  const coverageStatus=filterCoverageStatus(filterEvents);
  if(!['not_observed','not_applicable'].includes(coverageStatus))out.add('filter','native_filter_page_coverage','page',coverageStatus);
  const policyCoverage=filterPolicyCoverageStatus(filterEvents);
  if(!['not_observed','not_applicable'].includes(policyCoverage))out.add('filter','native_filter_policy_coverage','page',policyCoverage);
  const semanticCoverage=filterSemanticCoverageStatus(filterEvents);
  if(!['not_observed','not_applicable'].includes(semanticCoverage))out.add('filter','native_filter_semantic_coverage','page',semanticCoverage);
  componentInstances.filter_events=filterEvents;
  const listingResults=await page.evaluate(collectListingResults,250);
  const directTransport=await page.evaluate(collectDirectListingTransport);
  const directStatus=directListingTransportStatus(directTransport);
  const directPolicy=directListingPolicyCoverageStatus(directTransport);
  if(directPolicy!=='not_observed')out.add('listing','native_direct_policy_coverage','page',directPolicy);
  const directCoverage=directListingCoverageStatus(directTransport);
  if(directStatus!=='not_observed')out.add('listing','native_direct_transport_generation','page',directStatus);
  if(directCoverage!=='not_observed')out.add('listing','native_direct_transport_coverage','page',directCoverage);
  componentInstances.direct_listing_transport=directTransport;
  const lazy=await page.evaluate(collectLazyListingState,250);
  const ajaxState=ajax.snapshot();
  const settled=!probeInteractions&&!ajaxState.pending&&!ajaxState.blocked&&!ajaxState.failed&&filterStatus!=='unknown'&&eventStatus!=='unknown'&&domStatus!=='unknown'&&filterListing!=='unknown'&&['passed','not_observed'].includes(generationStatus)&&['passed','not_observed'].includes(directStatus);
  const initial=settled&&ajaxState.observed===0;
  if(lazy.pending||!lazy.complete)out.add('listing','native_listing_lazy_pending','page','unknown');
  if(!listingResults.complete)out.add('listing','listing_result_inventory_incomplete','page','unknown');
  for(const row of listingResults.groups){
   const status=compareListingResult(row,settled);
   out.add('listing','native_listing_loop_count_parity','query:'+String(row.query_id??'unknown')+':grid:'+row.ordinal,status);
   out.add('listing','native_listing_result_identity_parity','query:'+String(row.query_id??'unknown')+':grid:'+row.ordinal,compareListingIdentity(row,settled));
   for(const [kind,verdict] of [['native_listing_selector_integrity',compareListingSelectors(row,settled)],['native_listing_page_delta',compareListingNativePage(row,settled)]]){
    if(verdict!=='not_observed')out.add('listing',kind,'query:'+String(row.query_id??'unknown')+':grid:'+row.ordinal,verdict);
   }
   for(const key of ['post_scope','term_scope','transformation']){
    const verdict=compareListingPolicy(row,key,settled);
    if(verdict!=='not_observed')out.add('listing','native_listing_policy_'+key,'query:'+String(row.query_id??'unknown')+':grid:'+row.ordinal,verdict);
   }
   const fragmentSemantic=compareListingFragmentSemantics(row,settled);
   if(fragmentSemantic!=='not_observed')out.add('listing','native_listing_fragment_semantic_integrity','query:'+String(row.query_id??'unknown')+':grid:'+row.ordinal,fragmentSemantic);
   const fragment=compareListingFragments(row,settled);
   if(fragment!=='not_observed')out.add('listing','native_listing_fragment_integrity','query:'+String(row.query_id??'unknown')+':grid:'+row.ordinal,fragment);
   const pagination=compareListingPagination(row,initial);
   if(pagination!=='not_applicable')out.add('listing','native_listing_pagination_parity','query:'+String(row.query_id??'unknown')+':grid:'+row.ordinal,pagination);
  }
  componentInstances.listing_results={...listingResults,settled,initial,lazy};
  if(ajaxState.failed)out.add('ajax','ajax_network_failure','page','failed');
  else if(ajaxState.state==='network_complete')out.add('ajax','ajax_network_failure','page','passed');
  if(ajaxState.pending||ajaxState.blocked)out.add('ajax','ajax_lifecycle_unresolved','page','unknown');
  const publicationObservation=publicationOracle?await observePublicationVisibility(page,publicationOracle,target.href):null;
  out.add('observer','page_probe_complete','page','passed');
  return {...out.packet(),...(publicationObservation?{publication_observation:publicationObservation}:{}),component_instances:componentInstances,ajax_lifecycle:ajaxState,elementor_evidence:alignment?.receipt_bound?componentInstances.raw_html.native_source.evidence:templateEvidence?.evidence??null,elementor_document_observation:{...elementorDocuments,page:target.href,device:"viewport-"+viewport.width+"x"+viewport.height},interaction_contract:interactions,layout_contract:layout,page_layer_stack_contract:pageLayerStack,carousel_contract:after.map(({id,enabled,delay})=>({id,enabled,delay}))};
 }finally{await context.close();}
}
