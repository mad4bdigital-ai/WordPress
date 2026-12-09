import assert from 'node:assert/strict';
import {diagnosticAccumulator,resourceComponent} from './runtime-diagnostics.mjs';
const a=diagnosticAccumulator('https://example.com/','viewport-427x952');a.add('devtools','FutureIssue','widget');a.add('devtools','FutureIssue','widget');a.add('devtools','FutureIssue','widget','passed');assert.equal(a.packet().checks.length,1);assert.equal(a.packet().checks[0].occurrences,2);assert.equal(a.packet().checks[0].status,'failed');assert.equal(resourceComponent('https://example.com/wp-content/plugins/jet-engine/a.js?secret=abc'),'plugins:jet-engine');assert(!resourceComponent('https://example.com/file?secret=abc').includes('abc'));console.log('PASS runtime diagnostics normalization and deduplication');

import {compareCarouselContract} from './runtime-diagnostics.mjs';
const expected=[{id:'one',enabled:true,delay:5000},{id:'two',enabled:false,delay:3000}];
assert.deepEqual(compareCarouselContract(expected,[{id:'one',enabled:false,delay:3000},{id:'two',enabled:false,delay:3000}]).map(x=>x.status),['failed','passed']);
assert.deepEqual(compareCarouselContract(expected,[{id:'one',enabled:true,delay:3000}]).map(x=>x.status),['passed','failed']);
assert.deepEqual(compareCarouselContract(expected,[]),[]);
console.log('PASS carousel expected configuration parity and missing evidence');

import {compareLayoutContract} from './runtime-diagnostics.mjs';
const baseline=[{id:'a',visible:true,gap:16,overlap:false},{id:'b',visible:false}];
assert.deepEqual(compareLayoutContract(baseline,[{id:'a',visible:true,gap:100,overlap:true},{id:'b',visible:true}]).map(x=>x.status),['passed','failed','failed','failed']);
assert.deepEqual(compareLayoutContract(baseline,[]),[]);
assert.deepEqual(compareLayoutContract(baseline,[{id:'a',visible:true,gap:20,overlap:false}]).map(x=>x.status),['passed','passed','passed']);
console.log('PASS source-backed layout comparison, missing and intended differences');

import {comparePageLayerStack} from './runtime-diagnostics.mjs';
const layer=(key,role,position,z,context=['page-root'])=>({key,role,position,z_index:z,context_path:context,bounds:{left:0,top:0,right:200,bottom:100}});
const stack=(layers,relations)=>({contract:'mad4b.page-layer-stack.v1',complete:true,page_key:'page:tour-single',language:'es-ES',viewport:{width:400,height:900},layers,relations});
const before=stack([layer('header','header','sticky','20'),layer('contents','sticky_navigation','sticky','30'),layer('content','content','relative','auto'),layer('booking','booking','sticky','40')],[{front:'header',back:'content'},{front:'contents',back:'content'},{front:'booking',back:'content'}]);
const changedNumbers=stack([layer('header','header','sticky','9000'),layer('contents','sticky_navigation','sticky','99999'),layer('content','content','relative','auto'),layer('booking','booking','sticky','12000')],before.relations);
assert.deepEqual(comparePageLayerStack(before,changedNumbers),[],'large local z-index values are allowed when page-wide stacking relationships remain intact');

const wrongLocale={...changedNumbers,language:'en'};
assert(comparePageLayerStack(before,wrongLocale).some(x=>x.status==='unknown'),'different WPML language cannot reuse a layer baseline');
const wrongViewport={...changedNumbers,viewport:{width:1440,height:900}};
assert(comparePageLayerStack(before,wrongViewport).some(x=>x.status==='unknown'),'different viewport cannot reuse a layer baseline');
const roleChanged=stack(changedNumbers.layers.map(x=>x.key==='header'?{...x,role:'content'}:x),before.relations);
assert(comparePageLayerStack(before,roleChanged).some(x=>x.kind==='page_stacking_context_changed'&&x.status==='failed'),'semantic priority owner role cannot silently change');

const inverted=stack(changedNumbers.layers,[{front:'content',back:'contents'},{front:'header',back:'content'},{front:'booking',back:'content'}]);
assert.deepEqual(comparePageLayerStack(before,inverted),[{component:'contents',kind:'page_layer_order_regression',status:'failed'}],'sticky layer inversion against page content is detected');
const newContext=stack(changedNumbers.layers.map(x=>x.key==='contents'?{...x,context_path:['page-root','transformed-parent']}:x),before.relations);
assert(comparePageLayerStack(before,newContext).some(x=>x.kind==='page_stacking_context_changed'&&x.status==='failed'),'stacking context ancestry change is detected');
const incomplete={...before,complete:false};
assert(comparePageLayerStack(incomplete,changedNumbers).some(x=>x.status==='unknown'),'incomplete full-page baseline cannot certify stacking');
const missingOwner=stack(changedNumbers.layers.filter(x=>x.key!=='booking'),before.relations.filter(x=>x.front!=='booking'&&x.back!=='booking'));
assert(comparePageLayerStack(before,missingOwner).some(x=>x.component==='booking'&&x.kind==='page_layer_owner_missing'),'page-wide sticky/header/booking owners cannot disappear silently');

const newOverlay={...changedNumbers,layers:[...changedNumbers.layers,layer('new-floating','fixed','fixed','2147480000')],relations:[...changedNumbers.relations,{front:'new-floating',back:'booking'}]};
assert.deepEqual(comparePageLayerStack(before,newOverlay),[{component:'new-floating',kind:'new_layer_occludes_priority_owner',status:'failed'}],'new floating layer cannot cover the existing booking owner by default');

const newStickyContent={...changedNumbers,layers:[...changedNumbers.layers,layer('new-sticky','sticky','sticky','99999')],relations:[...changedNumbers.relations,{front:'new-sticky',back:'content'}]};
assert.deepEqual(comparePageLayerStack(before,newStickyContent),[],'an intentional sticky layer may overlay ordinary page content');
const newModal={...changedNumbers,layers:[...changedNumbers.layers,layer('new-modal','modal','fixed','2147480000')],relations:[...changedNumbers.relations,{front:'new-modal',back:'booking'},{front:'new-modal',back:'contents'}]};
assert.deepEqual(comparePageLayerStack(before,newModal),[],'a page modal may own the top layer above existing page and sticky controls');

const unresolved=stack(changedNumbers.layers,changedNumbers.relations.filter(x=>x.front!=='contents'));
assert(comparePageLayerStack(before,unresolved).some(x=>x.kind==='page_layer_order_unresolved'&&x.status==='unknown'),'overlapping pair without an observable hit-test owner remains unknown');
assert(comparePageLayerStack(null,changedNumbers)[0].status==='unknown','missing full-page baseline never certifies the page');
console.log('PASS full-page layer stack: sticky priority, stacking-context ancestry, relative order and incomplete-scope holds');


import {compareInteractionContract} from './runtime-diagnostics.mjs';
assert.deepEqual(compareInteractionContract([{id:'a',kind:'tab',status:'passed'},{id:'b',kind:'accordion',status:'failed'}],[{id:'a',kind:'tab',status:'failed'},{id:'b',kind:'accordion',status:'passed'}]),[{component:'a',kind:'tab_runtime_regression',status:'failed'}]);
assert.deepEqual(compareInteractionContract([{id:'a',kind:'tab',status:'passed'}],[{id:'a',kind:'tab',status:'unknown'}]),[{component:'a',kind:'tab_runtime_regression',status:'unknown'}]);
console.log('PASS source-backed interaction regression and uncertain evidence');
import {runDiagnostics,deliverObservations} from './runtime-diagnostics-runner.mjs';
let released=0,observed=0,posted=0;
const packet={contract:'mad4b.browser-observation.v1',captured_at:new Date().toISOString(),checks:[{page:'https://target.example/'}]};
const endpoint='https://target.example/wp-json/mad4b-content-readiness/v1/browser-observations';
const result=await runDiagnostics({sourceUrl:'https://source.example/',targetUrl:'https://target.example/',endpoint,authorization:'test',connect:async()=>({connection:{browser:{},release:async()=>{released++;}}}),observe:async options=>{observed++;if(observed===1)return {carousel_contract:[{id:'a',enabled:true}],page_layer_stack_contract:stack([layer('head','header','sticky','30')],[])};assert.equal(options.expectedCarousels[0].id,'a');assert.equal(options.expectedLayerStack.contract,'mad4b.page-layer-stack.v1');return packet;},fetchImpl:async(url,options)=>{posted++;assert.equal(url,endpoint);assert.equal(options.redirect,'error');return {ok:true,json:async()=>({readback_verified:true,ledger_reconciled:true})};}});
assert.equal(released,2);assert.equal(posted,1);assert(result.receipt.ledger_reconciled);
await assert.rejects(deliverObservations({packet,endpoint:'https://other.example/wp-json/mad4b-content-readiness/v1/browser-observations',authorization:'test'}),/scope_invalid/);
await assert.rejects(deliverObservations({packet,endpoint,authorization:'test',fetchImpl:async()=>({ok:true,json:async()=>({readback_verified:true})})}),/unverified/);
console.log('PASS provider-neutral runner, separate sessions, scoped delivery and verified receipt');
import {consumeRechecks} from './runtime-diagnostics-runner.mjs';
const q=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async()=>({ok:true,json:async()=>({contract:'mad4b.browser-recheck-queue.v1',requests:{a:{reason:'public_content_changed',page:'https://target.example/page/',generation:'new'},b:{reason:'template_changed'},c:{reason:'public_content_changed',page:'https://foreign.example/'}}})}),run:async o=>{assert.equal(o.recheck.generation,'new');return {receipt:{recheck_acknowledged:true}};}});assert.deepEqual(q.map(x=>x.status),['completed','pending_scope_discovery','retry_required']);console.log('PASS queue consumption, scope preservation and retry');
const impactRuns=[];
const iq=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?{pages:['https://target.example/old/','https://target.example/new/','https://foreign.example/'],complete:false}:{contract:'mad4b.browser-recheck-queue.v1',requests:{t:{reason:'template_changed',object_id:12,generation:'g',observed_pages:{old:{page:'https://target.example/old/'}}}}}}),run:async o=>{impactRuns.push(o.targetUrl);assert.equal(o.recheck.page,o.targetUrl);return {receipt:{recheck_acknowledged:true}};}});
assert.deepEqual(impactRuns,[]);assert.equal(iq[0].status,'retry_required');console.log('PASS impact candidate consumption and incomplete scope preservation');

const pagedRuns=[];let reads=0;
const pq=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>{
 if(url.includes('browser-impact')){reads++;const cursor=new URL(url).searchParams.get('cursor');return cursor==='0'?{pages:['https://target.example/one/'],scope_digest:'stable',complete:true,next_cursor:1}:{pages:['https://target.example/two/'],scope_digest:'stable',complete:true,next_cursor:null};}
 return {contract:'mad4b.browser-recheck-queue.v1',requests:{t:{reason:'template_changed',object_id:44,generation:'g'}}};
}}),run:async o=>{pagedRuns.push(o.targetUrl);return {receipt:{recheck_acknowledged:true}};}});
assert.equal(reads,2);assert.deepEqual(pagedRuns,['https://target.example/one/','https://target.example/two/']);assert.equal(pq[0].scope_complete,true);assert.equal(pq[0].status,'coverage_submitted');
console.log('PASS paginated impact inventory and all-page submission');

const closed=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?{pages:['https://target.example/'],scope_digest:'one',complete:true,next_cursor:null}:{contract:'mad4b.browser-recheck-queue.v1',requests:{t:{reason:'template_changed',object_id:7,generation:'fresh'}}}}),run:async()=>({receipt:{recheck_acknowledged:true,recheck_closed:true}})});
assert.equal(closed[0].status,'completed');console.log('PASS server-confirmed recheck closure');

const newReasons=['taxonomy_changed','taxonomy_relationship_changed','public_status_changed','template_status_changed','query_definition_changed','listing_definition_changed','smart_filter_definition_changed'];
const seenReasons=[];
const reasonResults=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?{pages:['https://target.example/'],total:1,scope_digest:'fixed',complete:true,next_cursor:null}:{contract:'mad4b.browser-recheck-queue.v1',requests:Object.fromEntries(newReasons.map(reason=>[reason,{reason,generation:'g',object_id:0}]))}}),run:async o=>{seenReasons.push(o.recheck.key);return {receipt:{recheck_acknowledged:true,recheck_closed:true}};}});
assert.deepEqual(seenReasons,newReasons);assert(reasonResults.every(x=>x.status==='completed'));
console.log('PASS newly introduced WordPress recheck reasons');
const prioritized=[];
const priorityResult=await consumeRechecks({endpoint,authorization:'test',
 fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?
 {pages:['https://target.example/a/','https://target.example/b/','https://target.example/c/'],total:3,scope_digest:'priority-fixture',complete:false,next_cursor:null}:
 {contract:'mad4b.browser-recheck-queue.v1',requests:{p:{reason:'query_definition_changed',object_id:0,generation:'g',priority_pages:['https://target.example/c/','https://foreign.example/','https://target.example/missing/','https://target.example/c/']}}}}),
 run:async o=>{prioritized.push(o.targetUrl);return {receipt:{recheck_acknowledged:true}};}});
assert.deepEqual(prioritized,['https://target.example/c/','https://target.example/a/','https://target.example/b/']);
assert.equal(priorityResult[0].status,'pending_scope_discovery');
assert.equal(priorityResult[0].completed,3);
console.log('PASS priority hints reorder only existing inventory pages and preserve incomplete scope');

const retried=[];
const retryResult=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?{pages:['https://target.example/one/','https://target.example/two/'],total:2,scope_digest:'fixed',complete:true,next_cursor:null}:{contract:'mad4b.browser-recheck-queue.v1',requests:{r:{reason:'template_changed',generation:'g',scope_digest:'fixed',observed_pages:{one:{page:'https://target.example/one/'},two:{page:'https://target.example/two/'}}}}}}),run:async o=>{retried.push(o.targetUrl);return {receipt:{recheck_acknowledged:true,recheck_closed:true}};}});
assert.deepEqual(retried,['https://target.example/two/']);assert.equal(retryResult[0].status,'completed');
console.log('PASS server closure retry for fully observed scope');

for(const inventory of [
 {pages:['https://target.example/one/'],total:2,scope_digest:'d',complete:true,next_cursor:null},
 {pages:['https://target.example/one/','https://target.example/one/'],total:2,scope_digest:'d',complete:true,next_cursor:null},
]){
 let probed=0;
 const bad=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?inventory:{contract:'mad4b.browser-recheck-queue.v1',requests:{t:{reason:'template_changed',generation:'g'}}}}),run:async()=>{probed++;return {receipt:{recheck_acknowledged:true}};}});
 assert.equal(bad[0].status,'retry_required');assert.equal(probed,0);
}
console.log('PASS reject incomplete and duplicate impact inventories');

let missingDigestProbes=0;
const missingDigest=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?{pages:['https://target.example/'],total:1,complete:true,next_cursor:null}:{contract:'mad4b.browser-recheck-queue.v1',requests:{t:{reason:'template_changed',generation:'g'}}}}),run:async()=>{missingDigestProbes++;return {receipt:{recheck_acknowledged:true}};}});
assert.equal(missingDigest[0].status,'retry_required');assert.equal(missingDigestProbes,0);
console.log('PASS reject complete impact inventory without scope digest');

for(const invalid of [
 {pages:['https://target.example/'],total:1,scope_digest:'d',complete:true,blockers:['elementor_display_conditions_not_verified'],next_cursor:null},
 {pages:['https://target.example/'],total:1,scope_digest:'d',complete:true,inventory_complete:false,next_cursor:null},
]){
 let probes=0;
 const result=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?invalid:{contract:'mad4b.browser-recheck-queue.v1',requests:{t:{reason:'template_changed',generation:'g'}}}}),run:async()=>{probes++;return {receipt:{recheck_acknowledged:true}};}});
 assert.equal(result[0].status,'retry_required');assert.equal(probes,0);
}
console.log('PASS reject false complete impact scopes with unresolved blockers');

// Page-specific queue entries must obey the same origin and URL hygiene as impact pages.
for(const unsafe of ['https://target.example/page/?preview=1','https://target.example/page/#fragment','https://foreign.example/page/','http://target.example/page/']){
 let probes=0;
 const result=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async()=>({ok:true,json:async()=>({contract:'mad4b.browser-recheck-queue.v1',requests:{unsafe:{reason:'public_content_changed',page:unsafe,generation:'g'}}})}),run:async()=>{probes++;return {receipt:{recheck_acknowledged:true}};}});
 assert.equal(result[0].status,'retry_required');assert.equal(probes,0);
}
console.log('PASS reject unsafe page-specific recheck URLs');

for(const invalid of [{checks:[]},{checks:[{}]},{checks:[null]},{checks:'invalid'},{}]){
 await assert.rejects(deliverObservations({packet:invalid,endpoint,authorization:'test'}),/diagnostic_delivery_packet_invalid/);
}
console.log('PASS reject empty and malformed observation delivery packets');

for(const page of ['https://target.example/page/?preview=1','https://target.example/page/#section','https://target.example:bad/page/','not-a-url']){
 await assert.rejects(deliverObservations({packet:{...packet,checks:[{page}]},endpoint,authorization:'test'}),/diagnostic_delivery_(scope|packet)_invalid/);
}
console.log('PASS reject unsafe or malformed observation page URLs');
await assert.rejects(deliverObservations({packet:{...packet,checks:[{page:'https://target.example/a/'},{page:'https://target.example/b/'}]},endpoint,authorization:'test'}),/diagnostic_delivery_mixed_pages/);
await assert.rejects(deliverObservations({packet,recheck:{key:'k',generation:'g',page:'https://target.example/other/'},endpoint,authorization:'test'}),/diagnostic_delivery_recheck_page_mismatch/);
console.log('PASS reject mixed-page observations and mismatched recheck receipts');

let gapProbes=0;
const gap=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?{pages:['https://target.example/one/'],total:4,scope_digest:'gap',complete:true,next_cursor:3}:{contract:'mad4b.browser-recheck-queue.v1',requests:{gap:{reason:'template_changed',generation:'g'}}}}),run:async()=>{gapProbes++;return {receipt:{recheck_acknowledged:true}};}});
assert.equal(gap[0].status,'retry_required');assert.equal(gapProbes,0);
console.log('PASS reject impact cursor gaps without probing');

for(const invalid of [
 {pages:[],total:2,scope_digest:'d',complete:true,next_cursor:1},
 {pages:['https://target.example/one/'],total:2,scope_digest:'d',complete:true,next_cursor:2},
 {pages:Array.from({length:251},(_,i)=>`https://target.example/${i}/`),total:251,scope_digest:'d',complete:true,next_cursor:null},
]){
 let probes=0;
 const result=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?invalid:{contract:'mad4b.browser-recheck-queue.v1',requests:{t:{reason:'template_changed',generation:'g'}}}}),run:async()=>{probes++;return {receipt:{recheck_acknowledged:true}};}});
 assert.equal(result[0].status,'retry_required');assert.equal(probes,0);
}
console.log('PASS reject empty continuation and oversized impact pages');

let preflightProbes=0;
const preflight=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?{pages:['https://target.example/good/','https://foreign.example/bad/'],total:2,scope_digest:'preflight',complete:false,next_cursor:null}:{contract:'mad4b.browser-recheck-queue.v1',requests:{t:{reason:'template_changed',generation:'g'}}}}),run:async()=>{preflightProbes++;return {receipt:{recheck_acknowledged:true}};}});
assert.equal(preflight[0].status,'retry_required');assert.equal(preflightProbes,0);
console.log('PASS preflight all impact URLs before submitting any receipts');

let emptyScopeProbes=0;
const emptyScope=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?{pages:[],total:0,scope_digest:'empty',complete:true,next_cursor:null}:{contract:'mad4b.browser-recheck-queue.v1',requests:{t:{reason:'template_changed',generation:'g'}}}}),run:async()=>{emptyScopeProbes++;return {receipt:{recheck_acknowledged:true}};}});
assert.equal(emptyScope[0].status,'retry_required');assert.equal(emptyScopeProbes,0);
console.log('PASS reject empty complete impact scope without browser evidence');

// Multi-domain authority comes from the authenticated site inventory, not observed URLs.
const translated='https://es.example/tour/';
const trusted=['https://target.example','https://es.example'];
const translatedPacket={...packet,checks:[{page:translated}]};
let deliveries=0;
await deliverObservations({packet:translatedPacket,endpoint,authorization:'test',trustedOrigins:trusted,fetchImpl:async (url,opts)=>{
 assert.equal(url,endpoint);assert.equal(opts.headers.Authorization,'test');assert.equal(opts.redirect,'error');deliveries++;
 return {ok:true,json:async()=>({readback_verified:true,ledger_reconciled:true})};
}});
assert.equal(deliveries,1);
await assert.rejects(deliverObservations({packet:translatedPacket,endpoint,authorization:'test'}),/scope_invalid/);
for(const origin of ['https://127.0.0.1','https://es.example:8443','https://es.example/path','http://es.example']){
 await assert.rejects(deliverObservations({packet:translatedPacket,endpoint,authorization:'test',trustedOrigins:[origin]}));
}
for(const drift of [false,true]){
 const seen=[];
 const result=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?
 {pages:[translated],total:1,complete:true,scope_digest:'multilingual',next_cursor:null,trusted_origins:drift?['https://target.example']:trusted}:
 {contract:'mad4b.browser-recheck-queue.v1',trusted_origins:trusted,requests:{t:{reason:'template_changed',generation:'g'}}}}),
 run:async o=>{seen.push(o.targetUrl);assert.deepEqual(o.trustedOrigins,trusted);assert.equal(o.endpoint,endpoint);return {receipt:{recheck_acknowledged:true,recheck_closed:true}};}});
 assert.equal(result[0].status,drift?'retry_required':'completed');assert.deepEqual(seen,drift?[]:[translated]);
}
console.log('PASS WPML multi-domain delivery, authenticated origin inventory and drift rejection');

import {compareElementorLocations} from './runtime-diagnostics.mjs';
const nativeEvidence={contract:'mad4b.elementor-location-evidence.v1',locations:{header:{expected:[10],printed:[10],complete:true},footer:{expected:[20,21],printed:[20,21],complete:true}}};
assert.deepEqual(compareElementorLocations(nativeEvidence,{header:[10],footer:[21,20]}).map(x=>x.status),['passed','passed']);
assert.deepEqual(compareElementorLocations(nativeEvidence,{header:[11],footer:[20]}).map(x=>x.status),['failed','failed']);
assert.deepEqual(compareElementorLocations(nativeEvidence,{header:[10,10],footer:[20,21,22]}).map(x=>x.status),['unknown','failed']);
assert.equal(compareElementorLocations({contract:nativeEvidence.contract,locations:{header:{expected:[10],printed:[],complete:false}}},{header:[10]})[0].status,'unknown');
assert.deepEqual(compareElementorLocations(null,{}),[]);
console.log('PASS native Elementor selected, printed and DOM template parity');

const boundEvidence={contract:'mad4b.elementor-location-evidence.v1',rendered_at:new Date().toISOString(),locations:{header:{expected:[10],printed:[10],complete:true}}};
const boundResult=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?{pages:['https://target.example/'],total:1,complete:false,scope_digest:'bound',next_cursor:null}:{contract:'mad4b.browser-recheck-queue.v1',requests:{t:{reason:'template_changed',generation:'g'}}}}),run:async o=>{
 assert.equal(o.recheck.scope_digest,'bound');assert.equal(o.recheck.generation,'g');
 const receipt=await deliverObservations({packet:{...packet,elementor_evidence:boundEvidence},endpoint,authorization:'test',recheck:o.recheck,fetchImpl:async(url,opts)=>{
 const body=JSON.parse(opts.body);assert.deepEqual(body.elementor_evidence,boundEvidence);assert.equal(body.recheck.scope_digest,'bound');
 return {ok:true,json:async()=>({readback_verified:true,ledger_reconciled:true,recheck_acknowledged:true})};
 }});
 return {receipt};
}});
assert.equal(boundResult[0].status,'pending_scope_discovery');
console.log('PASS Elementor evidence transport and generation-bound scope digest');

const emptyNative={contract:nativeEvidence.contract,locations:{header:{expected:[],printed:[],complete:true}}};
assert.equal(compareElementorLocations(emptyNative,{})[0].status,'passed');
assert.equal(compareElementorLocations(emptyNative,{header:[10]})[0].status,'failed');
assert.equal(compareElementorLocations({...emptyNative,locations:{header:{expected:[],printed:[],complete:false}}},{})[0].status,'unknown');
assert.deepEqual(compareElementorLocations(emptyNative,{footer:[20]}).map(x=>x.status),['passed','unknown']);
console.log('PASS native invoked empty location, unexpected visibility and unobserved location');

import {collectComponentInstances} from './runtime-diagnostics.mjs';
const fake=(attrs={},parentElement=null,css={},rect={width:100,height:20})=>({
 parentElement,attrs,css:{display:'block',visibility:'visible',opacity:'1',...css},rect,
 getAttribute(k){return this.attrs[k]??null;},
 getBoundingClientRect(){return this.rect;},
 closest(selector){for(let e=this;e;e=e.parentElement){
  if(selector==='[data-elementor-id]'&&e.attrs['data-elementor-id'])return e;
  if(selector==='.jet-listing-grid__item'&&e.attrs['data-post-id'])return e;
  if(selector==='[aria-hidden="true"],[inert]'&&e.attrs['aria-hidden']==='true')return e;
 }return null;}
});
const doc=fake({'data-elementor-id':'101'});
const listing1=fake({'data-post-id':'5'},doc),listing2=fake({'data-post-id':'6'},doc,{display:'none'});
const repeated=[fake({'data-id':'same'},listing1),fake({'data-id':'same'},listing1),fake({'data-id':'same'},listing2),fake({'data-id':'contents'},doc,{display:'contents'},{width:0,height:0})];
globalThis.document={querySelectorAll:()=>repeated};globalThis.getComputedStyle=e=>e.css;
try{
 const all=collectComponentInstances();
 assert.equal(all.complete,true);assert.equal(all.total,4);
 assert.deepEqual(all.instances.map(x=>[x.object_id,x.instance_ordinal,x.visible]),[[5,1,true],[5,2,true],[6,1,false],[null,1,null]]);
 const marker={'data-mad4b-component-key':'a'.repeat(64),'data-mad4b-definition-digest':'b'.repeat(64),'data-mad4b-document-id':'101'};
 Object.assign(repeated[0].attrs,marker);
 assert.deepEqual(collectComponentInstances().instances[0].native_binding,{component_key:'a'.repeat(64),definition_digest:'b'.repeat(64)});
 repeated[0].attrs['data-mad4b-document-id']='102';
 assert.equal(collectComponentInstances().instances[0].native_binding,null);
 assert.equal(collectComponentInstances(2).complete,false);
 repeated.push(fake({'data-id':'unbound'}));
 assert.equal(collectComponentInstances().complete,false);
}finally{delete globalThis.document;delete globalThis.getComputedStyle;}
console.log('PASS repeated component instances, inherited hiding, uncertain geometry and bounded coverage');

const instancesPacket={...packet,component_instances:{contract:'mad4b.presentation-component-observation.v1',complete:false,total:2,instances:[],context:{language:'es',viewport:{width:400,height:900},phase:'initial_observation'}}};
await assert.rejects(deliverObservations({packet:instancesPacket,endpoint,authorization:'test',fetchImpl:async()=>({ok:true,json:async()=>({readback_verified:true,ledger_reconciled:true})})}),/component_observation_delivery_unverified/);
await deliverObservations({packet:instancesPacket,endpoint,authorization:'test',fetchImpl:async(url,opts)=>{
 assert.deepEqual(JSON.parse(opts.body).component_instances,instancesPacket.component_instances);
 return {ok:true,json:async()=>({readback_verified:true,ledger_reconciled:true,component_observation_readback:true})};
}});
console.log('PASS component observation transport and explicit readback acknowledgement');

import {normalizeViewportPlan} from './runtime-diagnostics-runner.mjs';
const matrixPlan={contract:'mad4b.browser-context-coverage.v1',complete:true,digest:'a'.repeat(64),viewports:[{width:700,height:900},{width:701,height:900}]};
assert.equal(normalizeViewportPlan(matrixPlan).viewports.length,2);
assert.throws(()=>normalizeViewportPlan({...matrixPlan,viewports:[matrixPlan.viewports[0],matrixPlan.viewports[0]]}),/duplicate/);
const matrixPage='https://target.example/';
const matrixScope='b'.repeat(64);
const matrixReceipt={page:matrixPage,device:'viewport-700x900',status:'passed',viewport_digest:matrixPlan.digest,captured_at:new Date().toISOString()};
for(const reason of ['public_content_changed','template_changed']){
 const attempted=[];
 const job={reason,generation:'g',page:matrixPage,page_scope_digest:matrixScope,scope_digest:matrixScope,observed_contexts:{one:matrixReceipt}};
 const result=await consumeRechecks({endpoint,authorization:'test',fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?
  {pages:[matrixPage],total:1,complete:true,scope_digest:matrixScope,next_cursor:null,viewport_plan:matrixPlan}:
  {contract:'mad4b.browser-recheck-queue.v1',viewport_plan:matrixPlan,requests:{job}}}),
  run:async opts=>{attempted.push(opts.viewport.width);assert.equal(opts.recheck.viewport_digest,matrixPlan.digest);assert.equal(opts.recheck.scope_digest,matrixScope);return {receipt:{recheck_acknowledged:true,recheck_closed:true}};}});
 assert.deepEqual(attempted,[701]);
 assert.equal(result[0].status,'completed');
}
console.log('PASS dynamic viewport queue matrix, exact receipts and legacy-independent progress');

import {ajaxLifecycle} from './ajax-lifecycle.mjs';
const tracker=ajaxLifecycle('https://target.example');
const req=(type='xhr',origin='https://target.example')=>({resourceType:()=>type,url:()=>origin+'/data?private=secret'});
const ok=req(),error=req('fetch'),blocked=req(),other=req('xhr','https://other.example'),asset=req('image');
assert.equal(tracker.snapshot().state,'not_observed');
tracker.start(other);tracker.start(asset);assert.equal(tracker.snapshot().observed,0);
tracker.start(ok);tracker.start(ok);assert.equal(tracker.snapshot().pending,1);
tracker.response(ok,200);tracker.end(ok);assert.equal(tracker.snapshot().state,'network_complete');
tracker.start(blocked);tracker.blocked(blocked);tracker.end(blocked,true);assert.equal(tracker.snapshot().state,'unresolved');
tracker.start(error);tracker.response(error,500);tracker.end(error);assert.equal(tracker.snapshot().state,'failed');
assert.deepEqual(tracker.snapshot(),{observed:3,completed:1,failed:1,blocked:1,pending:0,state:'failed'});
assert(!JSON.stringify(tracker.snapshot()).includes('secret'));
assert.equal(compareInteractionContract([{id:'a',kind:'tab',status:'passed'}],[])[0].status,'unknown');
assert.equal(compareInteractionContract([{id:'a',kind:'tab',status:'passed'}],[{id:'a',kind:'tab',status:'passed'},{id:'a',kind:'tab',status:'passed'}])[0].status,'unknown');
console.log('PASS passive AJAX lifecycle, blocked vs failed, missing and ambiguous interaction evidence');

const ajaxPacket={...packet,ajax_lifecycle:{observed:3,completed:1,failed:1,blocked:1,pending:0,state:'failed'}};
await assert.rejects(deliverObservations({packet:ajaxPacket,endpoint,authorization:'test',fetchImpl:async()=>({ok:true,json:async()=>({readback_verified:true,ledger_reconciled:true})})}),/ajax_observation_delivery_unverified/);
await deliverObservations({packet:ajaxPacket,endpoint,authorization:'test',fetchImpl:async(url,opts)=>{
 assert.deepEqual(JSON.parse(opts.body).ajax_lifecycle,ajaxPacket.ajax_lifecycle);
 return {ok:true,json:async()=>({readback_verified:true,ledger_reconciled:true,ajax_observation_readback:true})};
}});
console.log('PASS AJAX count-only evidence transport and explicit readback');

import {collectListingResults,compareListingResult,compareListingIdentity,collectLazyListingState,compareListingPagination,compareListingFragments,compareListingSelectors,compareListingNativePage,compareListingPolicy} from './listing-result-observation.mjs';
const item=(kind,count,clone=false,identity={})=>({
 getAttribute(k){return {'data-mad4b-listing-item-kind':kind,'data-mad4b-listing-loop-count':count,...identity}[k]??null;},
 classList:{contains(k){return k==='jet-listing-grid__item';}},
 matches(){return clone;}
});
const listingGrid=(attrs,children=[],empty=false,clone=false)=>({
 children,getAttribute(k){return attrs[k]??null;},closest(){return clone?this:null;},
 classList:{contains(k){return k==='jet-listing-not-found'&&empty;}}
});
const markers={'data-query-id':'17','data-mad4b-query-result-id':'17','data-mad4b-query-result-count':'5'};
const grids=[
 listingGrid(markers,[item('result','2'),item('static','2'),item('result','2'),item('result','2',true)]),
 listingGrid({...markers,'data-mad4b-query-result-count':'0'},[],true),
 listingGrid(markers,[item('result','2')]),
 listingGrid(markers,[item('result','2'),item(null,null)]),
 listingGrid(markers,[item('result','2'),item('result','3')]),
 listingGrid(markers,[item('result','2')],false,true),
 listingGrid({'data-query-id':'17'},[]),
 listingGrid({...markers,'data-query-id':'18'},[item('result','1')]),
 listingGrid({},[])
];
globalThis.document={querySelectorAll:()=>grids};
try{
 const observed=collectListingResults();
 assert.equal(observed.complete,true);
 assert.deepEqual(observed.groups.map(x=>compareListingResult(x)),['passed','passed','failed','unknown','unknown','unknown','unknown']);
 assert.deepEqual([observed.groups[0].query_count,observed.groups[0].loop_count,observed.groups[0].result_count,observed.groups[0].static_count],[5,2,2,1]);
 assert.equal(compareListingResult(observed.groups[0],false),'unknown');
 assert.equal(collectListingResults(1).complete,false);
}finally{delete globalThis.document;}
console.log('PASS native listing loop count, static injections, carousel clones, nested grid independence, empty and unresolved evidence');

const postItem=(position,expected,actual,sourceMatch='1')=>item('result','2',false,{
 'data-mad4b-listing-result-position':String(position),'data-mad4b-listing-expected-object':String(expected),'data-mad4b-listing-identity-kind':'post',
 'data-post-id':String(actual),'data-mad4b-listing-source-match':sourceMatch
});
globalThis.document={querySelectorAll:()=>[
 listingGrid(markers,[postItem(1,11,11),item('static','2'),postItem(2,22,22)]),
 listingGrid(markers,[postItem(1,11,11),postItem(2,22,11)]),
 listingGrid(markers,[postItem(2,22,22),postItem(1,11,11)]),
 listingGrid(markers,[postItem(1,11,11),postItem(2,22,22,'0')]),
 listingGrid(markers,[postItem(1,11,11),item('result','2')])
]};
try{
 const groups=collectListingResults().groups;
 assert.deepEqual(groups.map(x=>compareListingResult(x)),Array(5).fill('passed'));
 assert.deepEqual(groups.map(x=>compareListingIdentity(x)),['passed','failed','failed','failed','unknown']);
 assert.equal(compareListingIdentity(groups[0],false),'unknown');
 assert(!JSON.stringify(groups).includes('data-post-id'));
}finally{delete globalThis.document;}
console.log('PASS published post identity, order, substitutions, static exclusion and incomplete evidence');

const pageMarkers={...markers,'data-page':'2','data-pages':'4','data-mad4b-listing-render-page':'2'};
const pageItem=(page)=>item('result','2',false,{'data-mad4b-listing-item-page':String(page)});
globalThis.document={querySelectorAll:()=>[
 listingGrid(pageMarkers,[pageItem(2),pageItem(2)]),
 listingGrid(pageMarkers,[pageItem(1),pageItem(2)]),
 listingGrid(pageMarkers,[pageItem(2),item('result','2')]),
 listingGrid({...pageMarkers,'data-page':'3'},[pageItem(2),pageItem(2)]),
 listingGrid({...pageMarkers,'data-pages':'1'},[pageItem(2),pageItem(2)]),
 listingGrid(pageMarkers,[pageItem(2)]),
 listingGrid({...pageMarkers,'data-mad4b-query-result-count':'0'},[],true)
]};
try{
 const rows=collectListingResults().groups;
 assert.deepEqual(rows.map(x=>compareListingResult(x)),['passed','unknown','unknown','unknown','unknown','failed','passed']);
 assert.deepEqual(rows[1].page_context.item_pages,[1,2]);
}finally{delete globalThis.document;}
console.log('PASS single-page parity, mixed pages, missing markers, stale page, bounds and empty results');
const semanticAttrs={...pageMarkers,'data-mad4b-query-result-count':'2','data-mad4b-query-selector-state':'selectors_match',
 'data-mad4b-query-selector-families':'post_type,tax_query','data-mad4b-query-selector-checked':'2','data-mad4b-query-selector-mismatches':'0',
 'data-mad4b-query-native-page-state':'exact_sequence','data-mad4b-query-native-page-missing':'0','data-mad4b-query-native-page-extra':'0'};
const semanticItem=(position,id,bound='1')=>item('result','2',false,{
 'data-mad4b-listing-item-page':'2','data-mad4b-listing-result-position':String(position),'data-mad4b-listing-expected-object':String(id),
 'data-mad4b-listing-identity-kind':'post','data-post-id':String(id),'data-mad4b-listing-source-match':'1','data-mad4b-listing-semantic-bound':bound
});
const semanticItems=[semanticItem(1,11),semanticItem(2,22)];
globalThis.document={querySelectorAll:()=>[
 listingGrid(semanticAttrs,semanticItems),
 listingGrid({...semanticAttrs,'data-mad4b-query-selector-state':'selector_mismatch','data-mad4b-query-selector-mismatches':'1'},semanticItems),
 listingGrid({...semanticAttrs,'data-mad4b-query-native-page-state':'order_differs'},semanticItems),
 listingGrid({...semanticAttrs,'data-mad4b-query-selector-families':'private_field'},semanticItems),
 listingGrid(semanticAttrs,[semanticItem(1,11),semanticItem(2,22,'0')]),
 listingGrid({...semanticAttrs,'data-mad4b-query-native-page-state':'membership_differs','data-mad4b-query-native-page-extra':'1'},semanticItems),
 listingGrid(pageMarkers,semanticItems)
]};
try{
 const rows=collectListingResults().groups;
 assert.deepEqual(rows.map(r=>compareListingSelectors(r)),['passed','failed','passed','unknown','unknown','passed','not_observed']);
 assert.deepEqual(rows.map(r=>compareListingNativePage(r)),['passed','passed','unknown','passed','unknown','unknown','not_observed']);
 assert.equal(compareListingSelectors(rows[0],false),'unknown');
 assert(!JSON.stringify(rows).includes('private_field'));
}finally{delete globalThis.document;}
console.log('PASS semantic marker validation, exact loop binding, independent deltas and privacy');


const batchItem=(page,position,id,count='2')=>item('result',count,false,{
 'data-mad4b-listing-item-page':String(page),'data-mad4b-listing-result-position':String(position),
 'data-mad4b-listing-expected-object':String(id),'data-mad4b-listing-identity-kind':'post',
 'data-post-id':String(id),'data-mad4b-listing-source-match':'1'
});
globalThis.document={querySelectorAll:()=>[
 listingGrid(pageMarkers,[batchItem(1,1,11),batchItem(1,2,22),batchItem(2,1,33),batchItem(2,2,44)]),
 listingGrid(pageMarkers,[batchItem(1,1,11),batchItem(1,2,22),batchItem(2,1,33,'1')]),
 listingGrid(pageMarkers,[batchItem(1,1,11),batchItem(1,2,22,'3'),batchItem(2,2,33)])
]};
try{
 const rows=collectListingResults().groups;
 assert.deepEqual(rows.map(x=>compareListingResult(x)),['unknown','unknown','unknown']);
 assert.deepEqual(rows[0].page_context.batches.map(b=>[b.page,b.result_count,b.identity_qualified_count,b.identity_mismatch_count]),[[1,2,2,0],[2,2,2,0]]);
 assert.equal(rows[1].page_context.batches[1].loop_count,1);
 assert.equal(rows[2].page_context.batches[0].conflicting_loop_counts,true);
 assert.equal(rows[2].page_context.batches[1].identity_mismatch_count,1);
 assert(!JSON.stringify(rows[0].page_context.batches).includes('expected-object'));
}finally{delete globalThis.document;}
console.log('PASS per-page batch diagnostics, last-page size, local ordinal reset and conflicting counts');

const pagedMarkers={...markers,'data-mad4b-native-page':'2','data-mad4b-native-pages':'5','data-page':'2','data-pages':'5'};
globalThis.document={querySelectorAll:selector=>selector.includes('lazy-load')?[listingGrid({}),listingGrid({},[],false,true)]:[
 listingGrid(pagedMarkers,[postItem(1,11,11),postItem(2,22,22)]),
 listingGrid({...pagedMarkers,'data-page':'3'}),
 listingGrid({...pagedMarkers,'data-mad4b-native-page':'6'}),
 listingGrid(markers),
 listingGrid({...markers,'data-mad4b-query-result-count':'0'},[],true)
]};
try{
 const groups=collectListingResults().groups;
 assert.deepEqual(groups.map(x=>compareListingPagination(x)),['passed','failed','unknown','unknown','not_applicable']);
 assert.equal(compareListingPagination(groups[0],false),'unknown');
 assert.deepEqual(collectLazyListingState(),{pending:1,complete:true});
 assert.deepEqual(collectLazyListingState(0),{pending:0,complete:false});
}finally{delete globalThis.document;}
console.log('PASS native pagination markers, initial context and lazy pending inventory');

import {collectFilterProviderState,filterProviderStatus} from './filter-provider-observation.mjs';
const nativeGroup=(id,nodes,loading=false)=>({provider:'jet-engine',queryId:id,filters:[{}],isAjaxLoading:loading,getProvider:()=>({toArray:()=>nodes})});
globalThis.window={JetSmartFilters:{filterGroups:{
 'jet-engine/default':nativeGroup('default',[{isConnected:true}]),
 'jet-engine/pending':nativeGroup('pending',[],true),
 'jet-engine/missing':nativeGroup('missing',[{isConnected:false}]),
 'jet-engine/ambiguous':nativeGroup('ambiguous',[{isConnected:true},{isConnected:true}]),
 'wrong-key':nativeGroup('invalid',[])
}}};
globalThis.document={querySelector:()=>null};
try{
 const state=collectFilterProviderState();
 assert.deepEqual(state,{contract:'mad4b.filter-provider-observation.v1',available:true,complete:true,groups:5,ready:1,pending:1,missing:1,ambiguous:1,unresolved:1});
 assert.equal(filterProviderStatus(state),'unknown');
 assert.equal(collectFilterProviderState(1).complete,false);
 window.JetSmartFilters.filterGroups={'jet-engine/default':nativeGroup('default',[{isConnected:true}])};
 assert.equal(filterProviderStatus(collectFilterProviderState()),'passed');
 delete window.JetSmartFilters;
 assert.equal(filterProviderStatus(collectFilterProviderState()),'not_applicable');
 document.querySelector=()=>({});
 assert.equal(filterProviderStatus(collectFilterProviderState()),'unknown');
 assert(!JSON.stringify(state).includes('jet-engine'));
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS native filter provider readiness, pending, missing, ambiguous and bounded evidence');

import {installFilterEventObserver,collectFilterEvents,filterEventStatus,filterDomStatus,filterListingStatus,filterGenerationStatus,filterCoverageStatus} from './filter-event-observation.mjs';
function filterEventFixture(){
 const listeners=new Map(),channels=new Map();
 const group={provider:'jet-engine',queryId:'default'};
 const bus={subscribe:(name,cb)=>channels.set(name,cb)};
 globalThis.window={JetSmartFilters:{events:bus,filterGroups:{'jet-engine/default':group}}};
 globalThis.document={addEventListener:(name,cb)=>listeners.set(name,cb)};
 installFilterEventObserver();
 const emit=(name,queryId='default',options={},response={private:'not-exported'})=>channels.get('ajaxFilters/'+name)('jet-engine',queryId,response,options);
 const init=()=>{listeners.get('jet-smart-filters/before-init')();listeners.get('jet-smart-filters/inited')();};
 return {emit,init,group,bus};
}
try{
 let f=filterEventFixture();
 assert.equal(filterEventStatus(collectFilterEvents()),'unknown');
 f.init();
 assert.equal(filterEventStatus(collectFilterEvents()),'not_observed');
 f.emit('start-loading');
 assert.equal(collectFilterEvents().pending,1);
 assert.equal(filterEventStatus(collectFilterEvents()),'unknown');
 f.emit('updated');
 assert.equal(filterEventStatus(collectFilterEvents()),'unknown');
 f.emit('end-loading');
 assert.equal(filterEventStatus(collectFilterEvents()),'passed');
 assert.equal(collectFilterEvents().completed,1);
 assert(!JSON.stringify(collectFilterEvents()).includes('not-exported'));
 f.emit('start-loading');f.emit('end-loading');
 assert.equal(collectFilterEvents().without_update,1);
 assert.equal(filterEventStatus(collectFilterEvents()),'unknown');
 f=filterEventFixture();f.init();
 f.emit('start-loading');f.emit('start-loading');f.emit('updated');f.emit('end-loading');
 assert.equal(collectFilterEvents().pending,1);
 f.emit('updated');f.emit('end-loading');
 assert.equal(collectFilterEvents().ambiguous,1);
 assert.equal(filterEventStatus(collectFilterEvents()),'unknown');
 f=filterEventFixture();f.init();
 f.emit('start-loading');
 window.JetSmartFilters.filterGroups['jet-engine/default']={...f.group};
 f.emit('updated');f.emit('end-loading');
 assert.equal(collectFilterEvents().ambiguous,1);
 f=filterEventFixture();f.init();
 f.emit('updated');f.emit('end-loading');
 assert.equal(collectFilterEvents().orphan,2);
 assert.equal(filterEventStatus(collectFilterEvents()),'unknown');
 f=filterEventFixture();f.init();
 window.JetSmartFilters.events={subscribe(){}};
 assert.equal(collectFilterEvents().complete,false);
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS native filter event order, missing update, overlap, group replacement and missing subscription');

function domFilterFixture(){
 const f=filterEventFixture();
 let list={isConnected:true,children:[{},{}]};
 const provider={isConnected:true,matches:s=>s==='.native-list',get children(){return list.children;},contains:n=>n===provider};
 f.group.getProvider=()=>({toArray:()=>[provider]});
 f.group.providerSelectorData={list:'.native-list'};
 f.init();
 return {...f,replace:()=>{list={isConnected:true,children:[{},{}]};},provider};
}
try{
 let f=domFilterFixture();
 f.emit('start-loading');f.replace();f.emit('updated');f.emit('end-loading');
 assert.equal(collectFilterEvents().dom_changed,1);
 assert.equal(filterDomStatus(collectFilterEvents()),'passed');
 f=domFilterFixture();
 f.emit('start-loading');f.emit('updated');f.emit('end-loading');
 assert.equal(collectFilterEvents().dom_unchanged,1);
 assert.equal(filterDomStatus(collectFilterEvents()),'unknown');
 f=domFilterFixture();
 f.emit('start-loading');f.replace();f.emit('updated');f.replace();f.emit('end-loading');
 assert.equal(collectFilterEvents().dom_unresolved,1);
 f=domFilterFixture();
 window.JetSmartFilters.filterGroups['jet-engine/extra']={...f.group,queryId:'extra'};
 f.emit('start-loading');f.emit('start-loading','extra');f.replace();
 f.emit('updated');f.emit('end-loading');f.emit('updated','extra');f.emit('end-loading','extra');
 assert.equal(collectFilterEvents().completed,2);
 assert.equal(collectFilterEvents().dom_unresolved,2);
 assert.equal(filterDomStatus(collectFilterEvents()),'unknown');
 f=filterEventFixture();f.init();
 f.emit('start-loading');f.emit('updated');f.emit('end-loading');
 assert.equal(collectFilterEvents().dom_unresolved,1);
 assert.equal(filterDomStatus(collectFilterEvents()),'unknown');
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS native filter DOM replacement, unchanged results, later mutation and unbound provider');
function listingFilterFixture(){
 const f=filterEventFixture();
 const attrs={'data-query-id':'17','data-mad4b-query-result-id':'17','data-mad4b-listing-render-page':'1','data-mad4b-query-result-count':'2'};
 const make=(page,id,pos,query=17)=>({
  matches:s=>s==='.jet-listing-grid__item',
  getAttribute:k=>({'data-mad4b-listing-item-query':String(query),'data-mad4b-listing-item-page':String(page),'data-mad4b-listing-item-kind':'result','data-mad4b-listing-loop-count':'2','data-mad4b-listing-result-position':String(pos),'data-mad4b-listing-expected-object':String(id),'data-post-id':String(id),'data-mad4b-listing-source-match':'1'})[k]??null
 });
 const list={isConnected:true,children:[make(1,11,1),make(1,12,2)],matches:s=>s==='.jet-listing-grid__items'||s==='.jet-listing-not-found'&&attrs['data-mad4b-query-result-count']==='0',getAttribute:k=>attrs[k]??null,contains:n=>n===list};
 f.group.getProvider=()=>({toArray:()=>[list]});
 f.group.providerSelectorData={list:'.jet-listing-grid__items'};
 f.init();
 return {...f,list,make,attrs};
}
try{
 let f=listingFilterFixture();
 f.emit('start-loading');f.list.children.push(f.make(2,21,1),f.make(2,22,2));
 f.emit('updated','default',{append:true});f.emit('end-loading');
 assert.equal(collectFilterEvents().append_verified,1);
 assert.equal(filterListingStatus(collectFilterEvents()),'passed');
 f=listingFilterFixture();f.emit('start-loading');f.list.children.push(f.make(3,21,1),f.make(3,22,2));
 f.emit('updated','default',{append:true});f.emit('end-loading');
 assert.equal(collectFilterEvents().listing_unresolved,1);
 f=listingFilterFixture();f.emit('start-loading');f.list.children.push(f.make(2,21,1,99),f.make(2,22,2,99));
 f.emit('updated','default',{append:true});f.emit('end-loading');
 assert.equal(filterListingStatus(collectFilterEvents()),'unknown');
 f=listingFilterFixture();f.emit('start-loading');f.list.children=[f.make(1,21,1),f.make(1,22,2)];
 f.emit('updated','default',{});f.emit('end-loading');
 assert.equal(collectFilterEvents().replace_verified,1);
 f=listingFilterFixture();f.emit('start-loading');f.list.children=[f.make(1,21,1),f.make(1,22,2)];
 f.emit('updated','default',{append:true});f.emit('end-loading');
 assert.equal(collectFilterEvents().listing_unresolved,1);
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS native filter listing binding, append page continuity, foreign query and replacement');

import {collectFilterIndexerState,filterIndexerStatus,collectFilterIndexerRules,filterIndexerEffectStatus} from './filter-indexer-observation.mjs';
const indexInput=(value,shown,duplicates=false)=>({value,tagName:'INPUT',isConnected:true,
 closest:()=>({querySelectorAll:()=>duplicates?[{textContent:shown},{textContent:shown}]:[{textContent:shown}]})});
const indexOption=(value,shown)=>({value,tagName:'OPTION',isConnected:true,shown,
 getAttribute:k=>k==='value'?value:null});
const filter={provider:'jet-engine',queryId:'default'};
const group={filters:[filter],isAjaxLoading:false};
filter.indexer={filter,isCounter:true,rowSelector:'.jet-filter-row',counterSelector:'.jet-filters-counter',
 currentIndexerData:{a:2,b:'3'},$items:{toArray:()=>[indexInput('a','2'),indexInput('missing','0'),indexOption('b','Label (3)')]}};
globalThis.window={JetSmartFilters:{filterGroups:{'jet-engine/default':group}},
 JetSmartFilterSettings:{jetFiltersIndexedData:{'jet-engine/default':{a:99}}},
 jQuery:n=>({data:k=>({label:'Label','counter-prefix':'(','counter-suffix':')'})[k],text:()=>n.shown})};
globalThis.document={querySelector:()=>null};
try{
 let row=collectFilterIndexerState();
 assert.equal(row.matched,3);assert.equal(filterIndexerStatus(row),'passed');
 assert(!JSON.stringify(row).includes('Label'));
 filter.indexer.$items={toArray:()=>[indexInput('a','99')]};
 assert.equal(filterIndexerStatus(collectFilterIndexerState()),'failed');
 filter.indexer.$items={toArray:()=>[indexInput('a','2',true)]};
 assert.equal(filterIndexerStatus(collectFilterIndexerState()),'unknown');
 group.isAjaxLoading=true;
 assert.equal(collectFilterIndexerState().pending_filters,1);
 assert.equal(filterIndexerStatus(collectFilterIndexerState()),'unknown');
 group.isAjaxLoading=false;
 filter.indexer.$items={toArray:()=>[indexInput('a','2'),indexInput('b','3')]};
 assert.equal(collectFilterIndexerState({maxItems:1}).complete,false);
 filter.indexer.$items={toArray:()=>[indexInput('','0')]};
 assert.equal(collectFilterIndexerState().unresolved_filters,1);
 filter.indexer.isCounter=false;
 assert.equal(filterIndexerStatus(collectFilterIndexerState()),'not_applicable');
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS native applied index counts, zero, option labels, stale global index and ambiguous counters');

const fragMarkers={...pageMarkers,'data-page':'3','data-mad4b-listing-render-page':'1','data-mad4b-native-pages':'4'};
const frag=(page,pos,id,token,query='17',pages='4')=>item('result','1',false,{
 'data-mad4b-listing-item-page':String(page),'data-mad4b-listing-item-query':query,
 'data-mad4b-listing-fragment':token,'data-mad4b-listing-fragment-pages':pages,
 'data-mad4b-listing-result-position':String(pos),'data-mad4b-listing-expected-object':String(id),
 'data-mad4b-listing-identity-kind':'post','data-post-id':String(id),'data-mad4b-listing-source-match':'1'
});
const fa='a'.repeat(32),fb='b'.repeat(32),fc='c'.repeat(32);
const baseItem=batchItem(1,1,11,'1');
const fragmentRows=[
 [baseItem,frag(2,1,22,fa),frag(3,1,33,fb)],
 [baseItem,frag(2,1,22,fa),frag(2,1,23,fb)],
 [baseItem,frag(2,1,22,fa),frag(2,1,22,fa)],
 [baseItem,frag(3,1,33,fb),frag(2,1,22,fa)],
 [baseItem,frag(3,1,33,fb)],
 [baseItem,frag(2,1,22,fa,'999')],
 [baseItem,frag(2,1,22,'bad')],
 [baseItem,frag(2,1,22,fa),frag(3,1,33,fb),frag(2,1,22,fa)],
 [baseItem,frag(2,1,22,fa),frag(3,1,33,fb),batchItem(4,1,44,'1')],
 [baseItem,frag(2,1,22,fa,'17','5')],
 [baseItem]
];
globalThis.document={querySelectorAll:()=>fragmentRows.map(items=>listingGrid(fragMarkers,items))};
try{
 const rows=collectListingResults().groups;
 assert.deepEqual(rows.map(x=>compareListingFragments(x)),['passed','failed','failed','failed','unknown','failed','unknown','failed','unknown','unknown','not_observed']);
 assert.equal(compareListingFragments(rows[0],false),'unknown');
 assert(!JSON.stringify(rows).includes(fa));
 assert.equal(rows[7].fragment_context.groups[0].runs,2);
}finally{delete globalThis.document;}
console.log('PASS local fragment correlation, duplicate batches, replay, order, missing pages, foreign query, bounds and privacy');


const ruleNode=(value,{tag='INPUT',selected=false,nested=false,marked=false,wrapped=false,disabled=false}={})=>({
 value,tagName:tag,isConnected:true,selected,nested,marked,wrapped,disabled,
 hasAttribute:key=>key==='disabled'&&disabled
});
const ruleFilter={provider:'jet-engine',queryId:'default'};
const ruleGroup={filters:[ruleFilter],isAjaxLoading:false};
const ruleIndex={filter:ruleFilter,isCounter:false,indexerRule:'hide',rowSelector:'.jet-filter-row',
 currentIndexerData:{positive:3,zero:0,stringZero:'0'},
 isSelectedItem:n=>n.node.selected,hasNonEmptyNestedItems:n=>n.node.nested};
ruleFilter.indexer=ruleIndex;
const ruleJq=node=>({node,length:1,hasClass:()=>node.marked,closest:()=>ruleJq(node),
 parent:()=>({length:node.wrapped?1:0})});
globalThis.window={JetSmartFilters:{filterGroups:{'jet-engine/default':ruleGroup}},jQuery:ruleJq};
globalThis.document={querySelector:()=>null};
try{
 ruleIndex.$items={toArray:()=>[
 ruleNode('positive'),ruleNode('zero',{marked:true}),ruleNode('zero',{selected:true}),
 ruleNode('zero',{nested:true}),ruleNode('zero',{tag:'OPTION',marked:true,wrapped:true}),
 ruleNode('stringZero'),ruleNode('missing',{marked:true})
 ]};
 let result=collectFilterIndexerRules();
 assert.equal(result.matched,7);assert.equal(filterIndexerStatus(result),'passed');
 assert.equal(filterIndexerStatus(collectFilterIndexerState()),'not_applicable');
 ruleIndex.$items={toArray:()=>[ruleNode('zero',{nested:true,marked:true})]};
 assert.equal(filterIndexerStatus(collectFilterIndexerRules()),'failed');
 ruleIndex.indexerRule='disable';
 ruleIndex.$items={toArray:()=>[ruleNode('zero',{tag:'OPTION',marked:true,disabled:true}),ruleNode('zero',{tag:'OPTION',selected:true})]};
 assert.equal(filterIndexerStatus(collectFilterIndexerRules()),'passed');
 ruleIndex.$items={toArray:()=>[ruleNode('zero',{tag:'OPTION',marked:true})]};
 assert.equal(filterIndexerStatus(collectFilterIndexerRules()),'failed');
 ruleGroup.isAjaxLoading=true;
 assert.equal(filterIndexerStatus(collectFilterIndexerRules()),'unknown');
 ruleGroup.isAjaxLoading=false;
 ruleIndex.indexerRule='show';
 assert.equal(filterIndexerStatus(collectFilterIndexerRules()),'not_applicable');
 assert(!JSON.stringify(result).includes('stringZero'));
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS native indexer hide/disable, selected zero, nonempty descendants, option wrapper and disabled state');


const cssNode=(value,options={})=>{
 const node=ruleNode(value,options);
 node.style={display:'block',opacity:'1',visibility:'visible',pointerEvents:'auto',contentVisibility:'visible',...options.style};
 node.parentElement=options.parent??null;
 node.matches=s=>s===':disabled'?node.disabled:s==='span.jet-filter-row-hide'&&node.wrapped;
 node.closest=s=>s==='select'?options.select??null:s==='[inert]'&&options.inert?node:null;
 node.querySelectorAll=()=>options.controls??[];
 node.getClientRects=()=>options.rects===false?[]:[{}];
 return node;
};
const cssJq=node=>({0:node,node,length:1,hasClass:()=>node.marked,closest:()=>cssJq(node),
 parent:()=>({length:node.wrapped?1:0})});
globalThis.window={JetSmartFilters:{filterGroups:{'jet-engine/default':ruleGroup}},jQuery:cssJq};
globalThis.document={querySelector:()=>null};
globalThis.getComputedStyle=node=>node.style;
try{
 ruleGroup.isAjaxLoading=false;ruleIndex.indexerRule='hide';
 ruleIndex.$items={toArray:()=>[
 cssNode('positive'),cssNode('zero',{marked:true,style:{display:'none'}})
 ]};
 let observed=collectFilterIndexerRules();
 assert.equal(filterIndexerEffectStatus(observed),'passed');
 assert.deepEqual(observed.effects,{matched:2,mismatched:0,external:0,unresolved:0});
 ruleIndex.$items={toArray:()=>[cssNode('zero',{marked:true})]};
 observed=collectFilterIndexerRules();
 assert.equal(filterIndexerStatus(observed),'passed');
 assert.equal(filterIndexerEffectStatus(observed),'failed');
 ruleIndex.$items={toArray:()=>[cssNode('positive',{parent:cssNode('',{style:{display:'none'}})})]};
 observed=collectFilterIndexerRules();
 assert.equal(observed.effects.external,1);
 assert.equal(filterIndexerEffectStatus(observed),'unknown');
 ruleIndex.$items={toArray:()=>[cssNode('positive',{rects:false})]};
 assert.equal(collectFilterIndexerRules().effects.unresolved,1);
 ruleIndex.indexerRule='disable';
 ruleIndex.$items={toArray:()=>[cssNode('zero',{marked:true,style:{pointerEvents:'none'},controls:[cssNode('',{style:{pointerEvents:'none'}})]})]};
 assert.equal(filterIndexerEffectStatus(collectFilterIndexerRules()),'passed');
 ruleIndex.$items={toArray:()=>[cssNode('zero',{marked:true,style:{pointerEvents:'none'},controls:[cssNode('')]})]};
 assert.equal(filterIndexerEffectStatus(collectFilterIndexerRules()),'failed');
 ruleIndex.$items={toArray:()=>[cssNode('zero',{tag:'OPTION',marked:true,disabled:true})]};
 assert.equal(filterIndexerEffectStatus(collectFilterIndexerRules()),'passed');
 ruleIndex.indexerRule='hide';
 const wrapper=cssNode('',{wrapped:true,style:{display:'none'}});
 ruleIndex.$items={toArray:()=>[cssNode('zero',{tag:'OPTION',marked:true,wrapped:true,parent:wrapper})]};
 assert.equal(filterIndexerEffectStatus(collectFilterIndexerRules()),'passed');
 ruleIndex.$items={toArray:()=>[cssNode('positive',{tag:'OPTION',select:cssNode('')})]};
 assert.equal(filterIndexerEffectStatus(collectFilterIndexerRules()),'passed');
 ruleIndex.$items={toArray:()=>[cssNode('zero',{marked:false})]};
 observed=collectFilterIndexerRules();
 assert.equal(observed.effects.unresolved,1);
 assert.equal(filterIndexerEffectStatus(observed),'unknown');
}finally{delete globalThis.window;delete globalThis.document;delete globalThis.getComputedStyle;}
console.log('PASS indexer CSS suppression, pointer override, inherited visibility, select control and unresolved marker');

import {installHierarchyObserver,collectHierarchyState,hierarchyStatus,hierarchyResponseStatus,hierarchyParentStatus} from './filter-hierarchy-observation.mjs';
function hierarchyFixture(withTransport=false){
 const listeners=new Map(),channels=new Map(),bus={subscribe:(event,cb)=>channels.set(event,cb)};
 const nodes=[{tagName:'SELECT',isConnected:true,value:'parent'},{tagName:'SELECT',isConnected:true,value:''}];
 const instance={isHierarchy:true,filterId:42,filters:[]};
 instance.filters=nodes.map((node,depth)=>({isHierarchy:true,provider:'jet-engine',queryId:'default',depth,
  hierarchicalInstance:instance,dataValue:node.value,$filter:{hasClass:()=>false},$select:{toArray:()=>[node]}}));
 instance.lastFilter=instance.filters[1];
 globalThis.window={JetSmartFilters:{events:bus,filterGroups:{'jet-engine/default':{filters:instance.filters}}}};
 globalThis.document={addEventListener:(event,cb)=>listeners.set(event,cb),querySelector:()=>null};
 const transportEvents=new Map();
 if(withTransport){
  window.jQuery=()=>({on:(event,cb)=>transportEvents.set(event,cb)});
  for(const level of instance.filters){
   level.queryVar='destinations';
   Object.defineProperty(level,'data',{get(){return this.dataValue;}});
  }
 }
 installHierarchyObserver();listeners.get('jet-smart-filters/before-init')();listeners.get('jet-smart-filters/inited')();
 return {instance,nodes,update:(data={private:'not-exported'})=>channels.get('hierarchyFilters/updateLevels')(instance,data),
 end:()=>channels.get('hierarchyFilters/levelsUpdated')(42),
 send:(value='parent',status=200)=>{
  const callbacks=[],xhr={status,done(cb){callbacks.push(cb);return this;}};
  const data=new URLSearchParams({action:'jet_smart_filters_get_hierarchy_level',filter_id:'42',depth:'1',
    'values[0][tax]':'destinations','values[0][value]':value}).toString();
  transportEvents.get('ajaxSend.mad4bHierarchy')({},xhr,{data});
  return {finish:response=>{for(const cb of callbacks)cb(response,'success',xhr);}};
 }};
}
try{
 let h=hierarchyFixture();
 assert.equal(hierarchyStatus(collectHierarchyState()),'passed');
 h.update();assert.equal(hierarchyStatus(collectHierarchyState()),'unknown');
 h.end();assert.equal(hierarchyStatus(collectHierarchyState()),'passed');
 h.nodes[1].value='stale-child';
 assert.equal(hierarchyStatus(collectHierarchyState()),'failed');
 assert(!JSON.stringify(collectHierarchyState()).includes('stale-child'));
 h.instance.filters[1].$filter.hasClass=()=>true;
 assert.equal(hierarchyStatus(collectHierarchyState()),'unknown');
 h=hierarchyFixture();h.update();h.update();h.end();h.end();
 assert.equal(collectHierarchyState().events.ambiguous,1);
 assert.equal(hierarchyStatus(collectHierarchyState()),'unknown');
 h=hierarchyFixture();h.end();
 assert.equal(collectHierarchyState().events.orphan,1);
 h=hierarchyFixture();h.instance.filters[1].depth=0;
 assert.equal(collectHierarchyState().unresolved,1);
 h=hierarchyFixture();window.JetSmartFilters.filterGroups={};document.querySelector=()=>({});
 assert.equal(hierarchyStatus(collectHierarchyState()),'unknown');
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS native hierarchical registry, selected value drift, pending, ambiguous and orphan completion');


function hierarchyResponseFixture(){
 const h=hierarchyFixture();
 const option=value=>({value,hasAttribute:key=>key==='value'});
 const expected=[option(''),option('child-a'),option('child-b')];
 h.nodes[1].querySelectorAll=()=>expected;
 document.createElement=tag=>{
  assert.equal(tag,'template');
  return {content:{querySelectorAll:()=>[{querySelectorAll:()=>expected}]}};
 };
 return {...h,expected,option};
}
try{
 let h=hierarchyResponseFixture();
 assert.equal(hierarchyResponseStatus(collectHierarchyState()),'not_observed');
 h.update({level_1:'<select>fixture</select>'});
 assert.equal(hierarchyResponseStatus(collectHierarchyState()),'unknown');
 h.end();
 assert.equal(hierarchyResponseStatus(collectHierarchyState()),'passed');
 assert(!JSON.stringify(collectHierarchyState()).includes('child-a'));
 h=hierarchyResponseFixture();
 h.nodes[1].querySelectorAll=()=>[...h.expected].reverse();
 h.update({level_1:'<select>fixture</select>'});h.end();
 assert.equal(hierarchyResponseStatus(collectHierarchyState()),'failed');
 h=hierarchyResponseFixture();
 h.update({level_99:'<select>fixture</select>'});h.end();
 assert.equal(hierarchyResponseStatus(collectHierarchyState()),'unknown');
 h=hierarchyResponseFixture();
 h.update({level_0:'<select>fixture</select>'});h.end();
 assert.equal(hierarchyResponseStatus(collectHierarchyState()),'unknown');
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS native hierarchy response option parity, order, invalid depth, root-only and privacy');


try{
 let h=hierarchyFixture(true);
 const response={success:true,data:{level_1:'fixture'}};
 const first=h.send();first.finish(response);h.update(response.data);h.end();
 assert.equal(hierarchyParentStatus(collectHierarchyState()),'passed');
 assert(!JSON.stringify(collectHierarchyState()).includes('parent"'));
 h=hierarchyFixture(true);
 const stale=h.send();
 h.instance.filters[0].dataValue='new-parent';h.nodes[0].value='new-parent';
 h.send('new-parent');
 stale.finish(response);h.update(response.data);h.end();
 assert.equal(hierarchyParentStatus(collectHierarchyState()),'failed');
 h=hierarchyFixture(true);
 const request=h.send();request.finish(response);
 h.instance.filters[0].dataValue='new-parent';h.nodes[0].value='new-parent';
 h.update(response.data);h.end();
 assert.equal(hierarchyParentStatus(collectHierarchyState()),'failed');
 h=hierarchyFixture(true);
 h.send().finish(response);h.update({...response.data});h.end();
 assert.equal(hierarchyParentStatus(collectHierarchyState()),'unknown');
 h=hierarchyFixture(true);
 h.send('foreign-parent').finish(response);h.update(response.data);h.end();
 assert.equal(hierarchyParentStatus(collectHierarchyState()),'unknown');
 h=hierarchyFixture(true);
 h.send('parent',500).finish(response);h.update(response.data);h.end();
 assert.equal(hierarchyParentStatus(collectHierarchyState()),'unknown');
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS native hierarchy parent binding, stale generations, changed parent, foreign selection and response identity');

function generationFixture(){
 const f=filterEventFixture(),ajax=new Map();
 window.jQuery=()=>({on:(name,cb)=>ajax.set(name,cb)});
 f.init();
 const send=(response,route='action=jet_smart_filters&provider=jet-engine%2Fdefault',status=200)=>{
  const xhr={status,responseJSON:response};
  ajax.get('ajaxSend.mad4bPresentation')({},xhr,{data:route});
  return xhr;
 };
 const complete=xhr=>ajax.get('ajaxComplete.mad4bPresentation')({},xhr);
 const update=response=>{f.emit('updated','default',{},response);f.emit('end-loading');};
 return {...f,send,complete,update};
}
try{
 let f=generationFixture();
 const first={pagination:{page:1},content:'private-html'};
 f.emit('start-loading');f.complete(f.send(first));f.update({...first});
 assert.equal(filterGenerationStatus(collectFilterEvents()),'passed');
 f.emit('start-loading');f.send({pagination:{page:2}});f.update({...first});
 assert.equal(collectFilterEvents().generation.stale,1);
 assert.equal(filterGenerationStatus(collectFilterEvents()),'failed');
 assert(!JSON.stringify(collectFilterEvents()).includes('private-html'));
 f=generationFixture();f.emit('start-loading');
 const copied={pagination:{page:1}};f.complete(f.send(copied));f.update({pagination:{page:1}});
 assert.equal(filterGenerationStatus(collectFilterEvents()),'unknown');
 f=generationFixture();f.emit('start-loading');
 f.complete(f.send({content:'same'}));f.update({content:'same'});
 assert.equal(filterGenerationStatus(collectFilterEvents()),'unknown');
 f=generationFixture();f.emit('start-loading');f.complete(f.send(first,'action=jet_smart_filters&provider=jet-engine%2Fforeign'));f.update(first);
 assert.equal(filterGenerationStatus(collectFilterEvents()),'unknown');
 f=generationFixture();f.emit('start-loading');f.complete(f.send(first));f.complete(f.send(copied));f.update(copied);
 assert.equal(filterGenerationStatus(collectFilterEvents()),'unknown');
 f=generationFixture();f.emit('start-loading');f.complete(f.send(first,undefined,500));f.update(first);
 assert.equal(filterGenerationStatus(collectFilterEvents()),'unknown');
 f=generationFixture();f.emit('start-loading');f.complete(f.send(first));f.emit('start-loading');f.complete(f.send(copied));f.update(first);f.update(copied);
 assert.equal(filterGenerationStatus(collectFilterEvents()),'unknown');
 f=generationFixture();f.emit('start-loading');const old=f.send(first);
 f.emit('start-loading');old.status=0;old.statusText='abort';f.complete(old);
 f.complete(f.send(copied));f.update(copied);
 assert.equal(collectFilterEvents().cancelled,1);
 assert.equal(collectFilterEvents().pending,0);
 assert.equal(filterGenerationStatus(collectFilterEvents()),'passed');
 // An abort without a superseding start cannot settle the lifecycle.
 f=generationFixture();f.emit('start-loading');const single=f.send(first);
 single.status=0;single.statusText='abort';f.complete(single);
 assert.equal(collectFilterEvents().cancelled,0);
 assert.equal(filterGenerationStatus(collectFilterEvents()),'unknown');
 // A late success or failure cannot impersonate a native abort.
 f=generationFixture();f.emit('start-loading');const late=f.send(first);
 f.emit('start-loading');f.complete(late);f.complete(f.send(copied));f.update(copied);
 assert.equal(collectFilterEvents().cancelled,0);
 assert.equal(filterGenerationStatus(collectFilterEvents()),'unknown');
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS native transport generation identity, stale responses, ambiguous overlap, foreign route and privacy');

function coverageFixture(){
 const f=filterEventFixture(),ajax=new Map(),responseLists=new Map();
 const attrs={'data-query-id':'17','data-mad4b-query-result-id':'17','data-mad4b-listing-render-page':'1','data-mad4b-query-result-count':'2'};
 const make=(page,id,pos,token,pages)=>({
  matches:s=>s==='.jet-listing-grid__item',
  getAttribute:k=>({'data-mad4b-listing-item-query':'17','data-mad4b-listing-item-page':String(page),'data-mad4b-listing-item-kind':'result','data-mad4b-listing-loop-count':'2','data-mad4b-listing-result-position':String(pos),'data-mad4b-listing-expected-object':String(id),'data-post-id':String(id),'data-mad4b-listing-source-match':'1','data-mad4b-listing-filter-batch':token,'data-mad4b-listing-filter-pages':String(pages)})[k]??null
 });
 const list={isConnected:true,children:[make(1,1,1),make(1,2,2)],matches:s=>s==='.jet-listing-grid__items'||s==='.jet-listing-not-found'&&attrs['data-mad4b-query-result-count']==='0',getAttribute:k=>attrs[k]??null,contains:n=>n===list};
 f.group.getProvider=()=>({toArray:()=>[list]});f.group.providerSelectorData={list:'.jet-listing-grid__items'};
 window.jQuery=()=>({on:(name,cb)=>ajax.set(name,cb)});
 document.createElement=()=>({set innerHTML(html){this.content={querySelectorAll:()=>[responseLists.get(html)]};}});
 f.init();
 const step=(page,pages,token,append=false,scope='same',options={})=>{
  f.emit('start-loading');
  const items=options.empty?[]:[make(page,page*10+1,1,token,pages),make(page,page*10+2,2,token,pages)];
  const responseAttrs={'data-mad4b-listing-filter-batch':token,'data-mad4b-listing-render-page':String(page),'data-mad4b-listing-filter-pages':String(pages),'data-mad4b-query-result-id':'17','data-mad4b-query-result-count':options.empty?'0':'2'};
  const response={content:'inert-'+token,pagination:{page,max_num_pages:pages,found_posts:options.badTotal?1:options.empty?0:5}};
  responseLists.set(response.content,{children:items,matches:s=>s==='.jet-listing-not-found'&&options.empty&&!options.missingEmpty,getAttribute:k=>responseAttrs[k]??null});
  const xhr={status:200,responseJSON:response};
  ajax.get('ajaxSend.mad4bPresentation')({},xhr,{data:'action=jet_smart_filters&provider=jet-engine%2Fdefault&query%5B_tax_query_x%5D='+scope+'&props%5Bpage%5D='+String(page-1)+(page>1?'&paged='+page+Array.from({length:page},(_,i)=>'&props%5Bpages%5D%5B%5D='+String(i+1)).join(''):'')+(options.badHistory?'&props%5Bpages%5D%5B%5D=invalid':'')});
  ajax.get('ajaxComplete.mad4bPresentation')({},xhr);
  if(append)list.children.push(...(options.foreign?[make(page,91,1,'f'.repeat(32),pages),make(page,92,2,'f'.repeat(32),pages)]:options.changedItems?[make(page,91,1,token,pages),make(page,92,2,token,pages)]:items));
  else{list.children=items;Object.assign(attrs,responseAttrs);}
  f.emit('updated','default',{append}, {...response});f.emit('end-loading');
 };
 return {step,list,attrs};
}
try{
 let f=coverageFixture();
 f.step(1,3,fa);assert.equal(filterCoverageStatus(collectFilterEvents()),'unknown');
 assert.deepEqual(collectFilterEvents().coverage.groups,[{state:'partial',pages:3,observed_pages:1}]);
 f.step(2,3,fb,true);f.step(3,3,fc,true);
 assert.equal(filterCoverageStatus(collectFilterEvents()),'passed');
 assert.deepEqual(collectFilterEvents().coverage.groups,[{state:'covered',pages:3,observed_pages:3}]);
 assert(!JSON.stringify(collectFilterEvents()).includes(fa));
 f.list.children.pop();assert.equal(filterCoverageStatus(collectFilterEvents()),'unknown');
 f=coverageFixture();f.step(1,2,fa);f.step(2,2,fb,true,'same',{badHistory:true});
 assert.equal(filterCoverageStatus(collectFilterEvents()),'unknown');
 f=coverageFixture();f.step(1,2,fa);f.step(2,2,fb,true,'changed');
 assert.equal(collectFilterEvents().coverage.groups[0].state,'unknown');
 f=coverageFixture();f.step(1,2,fa);f.step(2,2,fb,true,'same',{foreign:true});
 assert.equal(filterCoverageStatus(collectFilterEvents()),'unknown');
 f=coverageFixture();f.step(1,2,fa);f.step(2,2,fb,true,'same',{changedItems:true});
 assert.equal(filterCoverageStatus(collectFilterEvents()),'unknown');
 f=coverageFixture();f.step(1,3,fa);f.step(3,3,fc,true);
 assert.equal(filterCoverageStatus(collectFilterEvents()),'unknown');
 f=coverageFixture();f.step(1,3,fa);f.step(2,4,fb,true);
 assert.equal(filterCoverageStatus(collectFilterEvents()),'unknown');
 f=coverageFixture();f.step(1,2,fa);f.step(2,2,fa,true);
 assert.equal(filterCoverageStatus(collectFilterEvents()),'unknown');
 f=coverageFixture();f.step(1,2,fa);f.step(2,2,fb,true,'changed');f.step(1,1,fc,false,'changed');
 assert.equal(filterCoverageStatus(collectFilterEvents()),'passed');
 f=coverageFixture();f.step(1,0,fa,false,'empty',{empty:true});
 assert.deepEqual(collectFilterEvents().coverage.groups,[{state:'empty',pages:0,observed_pages:0}]);
 assert.equal(filterCoverageStatus(collectFilterEvents()),'passed');
 f.step(1,2,fb,false,'reset');assert.equal(filterCoverageStatus(collectFilterEvents()),'unknown');
 f.step(2,2,fc,true,'reset');assert.equal(filterCoverageStatus(collectFilterEvents()),'passed');
 for(const options of [{empty:true,badTotal:true},{empty:true,missingEmpty:true}]){
  f=coverageFixture();f.step(1,0,fa,false,'empty',options);
  assert.equal(filterCoverageStatus(collectFilterEvents()),'unknown');
 }
}finally{delete globalThis.window;delete globalThis.document;}
console.log('PASS observed filter page coverage, scope change, receipt mismatch, missing pages, replay, reset and later DOM mutation');

// Native index repair dispatch must wait for exact origin acknowledgment,
// use server-owned viewport scope and never downgrade to legacy coverage.
{
 const page='https://target.example/native-repair/';
 const view={width:1280,height:900};
 const plan={contract:'mad4b.browser-context-coverage.v1',complete:true,digest:'a'.repeat(64),viewports:[view]};
 const barrier=Date.now()-2000;
 const base={reason:'native_index_repaired',object_id:0,generation:'repair-g',requested_at:new Date(barrier-10000).toISOString()};
 const ready={...base,origin_pending:false,origin_acknowledged_ms:barrier,origin_path_count:1};
 const repairScope='c'.repeat(64);
 let scans=0,impacts=0;
 const execute=(item,viewportPlan=plan)=>consumeRechecks({endpoint,authorization:'test',
  fetchImpl:async url=>({ok:true,json:async()=>{
   if(url.includes('browser-impact')){impacts++;return {pages:[page],total:1,complete:true,next_cursor:null,scope_digest:repairScope,...(viewportPlan?{viewport_plan:viewportPlan}:{})};}
   return {contract:'mad4b.browser-recheck-queue.v1',...(viewportPlan?{viewport_plan:viewportPlan}:{}),requests:{repair:item}};
  }}),
  run:async opts=>{
   scans++;assert.equal(opts.recheck.generation,'repair-g');assert.equal(opts.recheck.scope_digest,repairScope);
   assert.deepEqual(opts.recheck.viewport,view);assert.equal(opts.targetUrl,page);
   return {receipt:{recheck_acknowledged:true,recheck_closed:true}};
  }});
 assert.equal((await execute({...base,origin_pending:true}))[0].status,'pending_origin_acknowledgment');
 assert.equal((await execute({...base,origin_pending:false}))[0].status,'pending_origin_acknowledgment');
 assert.equal(scans,0);assert.equal(impacts,0);
 assert.equal((await execute(ready,null))[0].status,'pending_viewport_inventory');
 assert.equal(scans,0);
 assert.equal((await execute(ready))[0].status,'completed');
 assert.equal(scans,1);
 assert.equal((await execute({...ready,origin_path_count:0}))[0].status,'pending_origin_acknowledgment');
 const old={page,device:'viewport-1280x900',status:'passed',viewport_digest:plan.digest,captured_at:new Date(barrier-1).toISOString()};
 assert.equal((await execute({...ready,scope_digest:repairScope,observed_contexts:{old}}))[0].status,'completed');
 assert.equal(scans,2,'old progress cannot suppress fresh probe');
 console.log('PASS native repair queue waits for origin acknowledgment, requires native viewport plan and consumes exact repair generation');
}

// Bound an individual repair queue cycle using the existing provider contract.
{
 const pages=['https://target.example/a/','https://target.example/b/','https://target.example/c/'];
 const view={width:1280,height:900},plan={contract:'mad4b.browser-context-coverage.v1',complete:true,digest:'e'.repeat(64),viewports:[view]};
 const scope='f'.repeat(64),barrier=Date.now()-2000;
 const base={reason:'native_index_repaired',object_id:0,generation:'repair-budget',origin_pending:false,
  origin_acknowledged_ms:barrier,origin_path_count:3,requested_at:new Date(barrier-1000).toISOString(),scope_digest:scope};
 const seen=[],observations={};
 const cycle=()=>consumeRechecks({endpoint,authorization:'test',maxRepairContexts:2,
  fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?
   {pages,total:3,complete:true,next_cursor:null,scope_digest:scope,viewport_plan:plan}:
   {contract:'mad4b.browser-recheck-queue.v1',viewport_plan:plan,requests:{repair:{...base,observed_contexts:{...observations}}}}}),
  run:async opts=>{
   seen.push(opts.targetUrl);
   observations[opts.targetUrl]={page:opts.targetUrl,device:'viewport-1280x900',viewport_digest:plan.digest,captured_at:new Date().toISOString(),status:'passed'};
   return {receipt:{recheck_acknowledged:true,recheck_closed:Object.keys(observations).length===3}};
  }});
 const first=await cycle();
 assert.equal(first[0].status,'pending_execution_budget');
 assert.equal(first[0].required_contexts,3);assert.deepEqual(seen,pages.slice(0,2));
 const second=await cycle();
 assert.equal(second[0].status,'completed');assert.deepEqual(seen,pages);
 console.log('PASS bounded repair queue cycle, durable context progress and resume without repeated probes');
}

// Persisted failed observations must not starve uncovered contexts.
{
 const pages=['https://target.example/failed-first/','https://target.example/new/','https://target.example/failed-oldest/'];
 const view={width:1280,height:900},device='viewport-1280x900';
 const plan={contract:'mad4b.browser-context-coverage.v1',complete:true,digest:'d'.repeat(64),viewports:[view]};
 const scope='e'.repeat(64),barrier=Date.now()-60000;
 const base={reason:'native_index_repaired',object_id:0,generation:'repair-fair',origin_pending:false,origin_acknowledged_ms:barrier,origin_path_count:3,scope_digest:scope,requested_at:new Date(barrier-1000).toISOString()};
 const fail=(page,offset)=>({page,device,status:'failed',viewport_digest:plan.digest,captured_at:new Date(barrier+offset).toISOString()});
 const observations={first:fail(pages[0],10000),oldest:fail(pages[2],5000)};
 const seen=[];
 const result=await consumeRechecks({endpoint,authorization:'test',maxRepairContexts:2,
  fetchImpl:async url=>({ok:true,json:async()=>url.includes('browser-impact')?
   {pages,total:3,complete:true,next_cursor:null,scope_digest:scope,viewport_plan:plan}:
   {contract:'mad4b.browser-recheck-queue.v1',viewport_plan:plan,requests:{repair:{...base,observed_contexts:observations}}}}),
  run:async opts=>{seen.push(opts.targetUrl);return {receipt:{recheck_acknowledged:false,recheck_closed:false}};}});
 assert.deepEqual(seen,[pages[1],pages[2]]);
 assert.equal(result[0].status,'retry_required');
 assert.equal(result[0].budget_deferred,true);
 assert.equal(result[0].failed,2);
 console.log('PASS repair prioritizes unobserved contexts, oldest persisted failures and preserves incomplete closure');
}

// Transport failure with no observation still advances the scheduling cursor.
{
 const pages=['https://target.example/transport-fail/','https://target.example/next/'];
 const view={width:1280,height:900},plan={contract:'mad4b.browser-context-coverage.v1',complete:true,digest:'a'.repeat(64),viewports:[view]};
 const scope='b'.repeat(64),barrier=Date.now()-60000;
 const item={reason:'native_index_repaired',object_id:0,generation:'repair-transport',origin_pending:false,origin_acknowledged_ms:barrier,origin_path_count:2};
 const seen=[];let cursor,deny=false;
 const cycle=()=>consumeRechecks({endpoint,authorization:'test',maxRepairContexts:1,fetchImpl:async(url,opts)=>{
  if(url.includes('browser-repair-dispatch')){
   const p=JSON.parse(opts.body);assert.equal(p.expected_revision,cursor?.revision??0);
   if(deny)return {ok:true,json:async()=>({persisted:false})};
   cursor={revision:p.expected_revision+1,scope_digest:scope,viewport_digest:plan.digest,page_index:p.page_index,viewport_index:0};
   return {ok:true,json:async()=>({contract:'mad4b.repair-dispatch-cursor.v1',persisted:true,certifies_behavior:false,cursor})};
  }
  return {ok:true,json:async()=>url.includes('browser-impact')?{pages,total:2,complete:true,next_cursor:null,scope_digest:scope,viewport_plan:plan}:
   {contract:'mad4b.browser-recheck-queue.v1',repair_dispatch_contract:'mad4b.repair-dispatch-cursor.v1',viewport_plan:plan,requests:{repair:{...item,dispatch_cursor:cursor}}}};
 },run:async opts=>{seen.push(opts.targetUrl);throw Error('transport_failed');}});
 assert.equal((await cycle())[0].status,'retry_required');assert.equal(cursor.page_index,0);
 assert.equal((await cycle())[0].status,'retry_required');assert.equal(cursor.page_index,1);
 assert.deepEqual(seen,pages);
 deny=true;await cycle();assert.deepEqual(seen,pages,'no browser launch without persisted dispatch');
 console.log('PASS transport failure cursor rotation, exact persisted admission and no false coverage');
}

{
 const pages=['https://target.example/lease-a/','https://target.example/lease-b/'];
 const view={width:1280,height:900},plan={contract:'mad4b.browser-context-coverage.v1',complete:true,digest:'a'.repeat(64),viewports:[view]};
 const scope='b'.repeat(64),token='c'.repeat(64);
 const item={reason:'native_index_repaired',object_id:0,generation:'repair-lease',origin_pending:false,origin_acknowledged_ms:Date.now()-60000,origin_path_count:2};
 let lease={expires_at:Math.floor(Date.now()/1000)+900},cursor,releaseFails=false;
 const seen=[],released=[];
 const cycle=()=>consumeRechecks({endpoint,authorization:'test',maxRepairContexts:2,fetchImpl:async(url,opts)=>{
  if(url.includes('browser-repair-release')){
   const p=JSON.parse(opts.body);assert.equal(p.dispatch_token,token);assert.equal(p.dispatch_revision,cursor.revision);
   released.push(p.dispatch_revision);
   if(releaseFails)return {ok:false};
   lease=null;return {ok:true,json:async()=>({contract:'mad4b.repair-dispatch-lease.v1',released:true,certifies_behavior:false})};
  }
  if(url.includes('browser-repair-dispatch')){
   const p=JSON.parse(opts.body);assert.equal(lease,null);
   cursor={revision:p.expected_revision+1,scope_digest:scope,viewport_digest:plan.digest,page_index:p.page_index,viewport_index:0};
   lease={expires_at:Math.floor(Date.now()/1000)+900};
   return {ok:true,json:async()=>({contract:'mad4b.repair-dispatch-cursor.v1',persisted:true,certifies_behavior:false,cursor,lease:{contract:'mad4b.repair-dispatch-lease.v1',token,...lease}})};
  }
  return {ok:true,json:async()=>url.includes('browser-impact')?{pages,total:2,complete:true,next_cursor:null,scope_digest:scope,viewport_plan:plan}:
   {contract:'mad4b.browser-recheck-queue.v1',repair_dispatch_contract:'mad4b.repair-dispatch-cursor.v1',repair_lease_contract:'mad4b.repair-dispatch-lease.v1',viewport_plan:plan,requests:{repair:{...item,dispatch_cursor:cursor,dispatch_lease:lease}}}};
 },run:async opts=>{assert.equal(opts.recheck.dispatch_token,token);assert.equal(opts.recheck.dispatch_revision,cursor.revision);seen.push(opts.targetUrl);throw Error('probe_failed');}});
 assert.equal((await cycle())[0].status,'pending_worker_lease');assert.equal(seen.length,0);
 lease=null;assert.equal((await cycle())[0].status,'retry_required');assert.deepEqual(seen,pages);assert.deepEqual(released,[1,2]);
 releaseFails=true;await cycle();assert.equal(seen.length,3);
 assert.equal((await cycle())[0].status,'pending_worker_lease');assert.equal(seen.length,3);
 console.log('PASS distributed lease respects active worker, binds receipt, releases failures and stops on ambiguous release');
}

import {startRepairHeartbeat} from './runtime-diagnostics-runner.mjs';
{
 let now=0,id=0;const timers=new Map();
 const schedule=(fn,ms)=>{timers.set(++id,{fn,at:now+ms});return id;};
 const cancel=id=>timers.delete(id);
 async function advance(to){
  while(true){
   const next=[...timers].filter(([,x])=>x.at<=to).sort((a,b)=>a[1].at-b[1].at)[0];
   if(!next)break;timers.delete(next[0]);now=next[1].at;next[1].fn();await Promise.resolve();await Promise.resolve();
  }now=to;
 }
 const lease={server_now:1000,expires_at:1060,heartbeat_seconds:20};
 let allowed=true,renewals=0;
 const h=startRepairHeartbeat({lease,binding:{dispatch_revision:1},startedAt:0,clock:()=>now,schedule,cancel,
  renew:async()=>{renewals++;return {contract:'mad4b.repair-dispatch-lease.v1',renewed:allowed,certifies_behavior:false,revision:1,server_now:1020,expires_at:1080,heartbeat_seconds:20};}});
 await advance(20000);assert.equal(renewals,1);assert(!h.signal.aborted);
 allowed=false;await advance(40000);assert.equal(renewals,2);assert(h.signal.aborted);await h.stop();assert.equal(timers.size,0);
 console.log('PASS monotonic heartbeat renewal, rejected renewal abort and timer cleanup');
}
{
 const controller=new AbortController();let released=0,delivered=0;
 await assert.rejects(()=>runDiagnostics({targetUrl:'https://target.example/',endpoint,authorization:'test',signal:controller.signal,
  connect:async()=>({connection:{browser:{},release:async()=>{released++;}}}),
  observe:async()=>{controller.abort(Error('lease lost'));return packet;},
  fetchImpl:async()=>{delivered++;throw Error('must not deliver');}}),/lease lost/);
 assert.equal(released,1);assert.equal(delivered,0);
 console.log('PASS lost lease releases browser once and prevents observation delivery');
}

const scopeAttrs=(prefix,kind,state='owner_scope_match',outside='0')=>Object.fromEntries(Object.entries({state,kind,allowed:'2',returned:'2',outside}).map(([k,v])=>['data-mad4b-query-'+prefix+'-'+k,v]));
const policyAttrs=Object.fromEntries(Object.entries({state:'owner_policy_match',kind:'service_channel_visibility',stages:'1',input:'3',output:'2',removed:'1'}).map(([k,v])=>['data-mad4b-query-policy-'+k,v]));
const termItem=(pos,id,bound='1')=>item('result','2',false,{'data-mad4b-listing-item-page':'2','data-mad4b-listing-result-position':String(pos),'data-mad4b-listing-expected-object':String(id),'data-mad4b-listing-identity-kind':'term','data-post-id':String(id),'data-mad4b-listing-source-match':'1','data-mad4b-listing-term-policy-bound':bound});
const scopeBase={...pageMarkers,'data-mad4b-query-result-count':'2'};
const termAttrs={...scopeBase,...scopeAttrs('term-scope','home_destination_include')};
const postAttrs={...scopeBase,...scopeAttrs('wp-scope','service_post_type_scope'),...policyAttrs};
globalThis.document={querySelectorAll:()=>[
 listingGrid(postAttrs,semanticItems),
 listingGrid(termAttrs,[termItem(1,11),termItem(2,22)]),
 listingGrid(termAttrs,[termItem(1,11),termItem(2,22,'0')]),
 listingGrid({...termAttrs,...scopeAttrs('term-scope','home_destination_include','owner_scope_mismatch','1')},[termItem(1,11),termItem(2,22)]),
 listingGrid({...termAttrs,'data-mad4b-query-term-scope-outside':'1'},[termItem(1,11),termItem(2,22)]),
 listingGrid({...postAttrs,'data-mad4b-query-policy-removed':'2'},semanticItems),
 listingGrid(termAttrs,[termItem(2,22),termItem(1,11)]),
 listingGrid(termAttrs,semanticItems)
]};
try{
 const r=collectListingResults().groups;
 assert.equal(compareListingPolicy(r[0],'post_scope'),'passed');
 assert.equal(compareListingPolicy(r[0],'transformation'),'passed');
 assert.deepEqual([1,2,3,4,6,7].map(i=>compareListingPolicy(r[i],'term_scope')),['passed','unknown','failed','unknown','unknown','unknown']);
 assert.equal(compareListingPolicy(r[5],'transformation'),'unknown');
 assert.equal(compareListingPolicy(r[0],'post_scope',false),'unknown');
 assert.equal(compareListingPolicy(r[0],'term_scope'),'not_observed');
 assert.equal(compareListingPolicy({...r[1],page_context:{...r[1].page_context,item_pages:[1,2]}},'term_scope'),'unknown');
}finally{delete globalThis.document;}
console.log('PASS local policy evidence, typed bindings, mismatch, invalid counts, stale order and multi-page hold');

import {validatePublicationOracle,observePublicationVisibility} from './publication-visibility.mjs';
const pubUrl='https://example.com/tours/jsf/jet-engine:archive/tax/destinations:cairo/';
const oracle={contract:'dfsb.browser-publication-oracle.v1',url:pubUrl,signature:'tours|en|destinations=cairo',language:'en',content_digest:'a'.repeat(64),heading:'Cairo tours',segments:['Local history and culture'],authorizing:false};
assert.equal(validatePublicationOracle(oracle,pubUrl),oracle);
assert.throws(()=>validatePublicationOracle(oracle,'https://other.example/'));
assert.throws(()=>validatePublicationOracle({...oracle,authorizing:true},pubUrl));
const fakePage={url:()=>pubUrl,viewportSize:()=>({width:1280,height:900}),evaluate:async()=>({complete:true,heading_matches:true,segments_matched:1,language_matches:true})};
const pubResult=await observePublicationVisibility(fakePage,oracle,pubUrl);
assert.equal(pubResult.status,'passed');assert.equal(pubResult.certifies_publication,false);
fakePage.evaluate=async()=>({complete:true,heading_matches:true,segments_matched:0,language_matches:true});
assert.equal((await observePublicationVisibility(fakePage,oracle,pubUrl)).status,'failed');
console.log('PASS exact publication browser diagnostic contract; no publication authority');

import {runPublicationCycle} from './run-publication-browser-cycle.mjs';
const plan={state:'ready',token:'a'.repeat(32),oracle,viewports:[{width:1280,height:900},{width:400,height:900}]};
let submitted=0;
const cycle=await runPublicationCycle({plan:async()=>plan,observe:async({viewport})=>({...pubResult,viewport}),submit:async input=>{submitted++;assert.equal(input.token,plan.token);assert.equal(input.reports.length,2);return {state:'stored'};}});
assert.equal(cycle.state,'stored');assert.equal(submitted,1);
assert.equal((await runPublicationCycle({plan:async()=>plan,observe:async()=>null,submit:async()=>{throw Error('unexpected_submit');}})).state,'incomplete');
assert.equal((await runPublicationCycle({plan:async()=>({state:'empty'}),observe:async()=>{throw Error('unexpected_visit');},submit:async()=>{throw Error('unexpected_submit');}})).state,'empty');
console.log('PASS one-shot browser publication cycle; incomplete observations never submitted');
