import assert from 'node:assert/strict';
import {captureNavigationHTML,projectSourceAndDOM,compareSourceMarkers,observeRawHTML,alignNativeLocations} from './raw-html-observation.mjs';
const url='https://fixture.example.test/';
let reads=0;
const response={
 ok:()=>true,url:()=>url,fromServiceWorker:()=>false,
 request:()=>({method:()=> 'GET',resourceType:()=> 'document',redirectedFrom:()=>null}),
 allHeaders:async()=>({'content-type':'text/html; charset=UTF-8'}),
 body:async()=>{reads++;return Buffer.from('<html><body>private fixture text</body></html>');}
};
const captured=await captureNavigationHTML(response,url);
assert(captured.sha256.length===64&&reads===1);
assert.equal(await captureNavigationHTML({...response,url:()=>url+'other'},url),null);
assert.equal(await captureNavigationHTML({...response,allHeaders:async()=>({'content-type':'application/json'})},url),null);
assert.equal(await captureNavigationHTML({...response,allHeaders:async()=>({'content-type':'text/html; charset=UTF-8','content-length':'99999999'})},url),null);
assert.equal(reads,1,'rejected response not read');
assert.equal(await captureNavigationHTML({...response,body:async()=>Buffer.from([0xff])},url),null);
const node=(kind,attrs,doc=null)=>({
 matches:s=>s===kind, getAttribute:k=>attrs[k]??null,
 closest:s=>s==='[data-elementor-id]'&&doc?{getAttribute:()=>doc}:null
});
const docKind='.elementor[data-elementor-id]',compKind='.elementor-element[data-id]',filterKind='[data-smart-filter][data-filter-id]',queryKind='.jet-listing-grid__items[data-mad4b-query-result-id]';
const doc=node(docKind,{'data-elementor-id':'12'});
const comp=node(compKind,{'data-id':'heading'},'12');
const filter=node(filterKind,{'data-filter-id':'42'});
const query=node(queryKind,{'data-mad4b-query-result-id':'17','data-query-id':'17'});
let inserted=false;
globalThis.document={
 querySelectorAll:()=>[doc,comp,comp,query],
 createElement:tag=>{assert.equal(tag,'template');return {
  set innerHTML(v){assert(v.includes('private fixture text'));},
  content:{querySelectorAll:()=>[doc,comp,filter,query]},
  append(){inserted=true;}
 };}
};
try{
 const result=await observeRawHTML({evaluate:async(fn,args)=>fn(args)},captured);
 assert(result.complete&&result.available&&!inserted);
 assert.deepEqual(result.comparison,{shared:2,source_only:1,dom_only:0,count_changed:1});
 assert(!JSON.stringify(result).includes('private fixture text'));
 assert(!result.absence_proven&&!result.certifies_behavior);
 const bounded=projectSourceAndDOM({html:captured.html,maxNodes:1});
 assert(bounded.source.truncated&&!bounded.source.complete);
 const mismatch=node(queryKind,{'data-mad4b-query-result-id':'17','data-query-id':'18'});
 document.querySelectorAll=()=>[mismatch];
 assert.equal(projectSourceAndDOM({html:captured.html}).dom.malformed,1);
}finally{delete globalThis.document;}
assert.equal((await observeRawHTML({},null)).available,false);
console.log('RAW_HTML_OBSERVATION: PASS exact response, bounded capture, typed marker deltas, privacy, incomplete evidence');

const location=(id,n=1)=>({key:'location:'+id+':header',count:n});
const part=(rows=[],complete=true)=>({rows,complete});
const marker=(expected,printed=expected,complete=true)=>({state:'present',evidence:{contract:'mad4b.elementor-location-evidence.v1',rendered_at:'2026-12-02T03:00:00+00:00',locations:{header:{expected,printed,complete,selection_complete:complete}}}});
const check=(source,dom,receipt,live=receipt)=>alignNativeLocations(source,dom,receipt,live);
assert.equal(check(part([location(12)]),part([location(12)]),marker([12])).locations[0].state,'CONSISTENT');
assert.equal(check(part(),part(),marker([])).locations[0].state,'NATIVE_EMPTY');
assert.equal(check(part(),part(),marker([12],[])).locations[0].state,'NATIVE_PRINT_DIFFERS');
assert.equal(check(part(),part(),marker([12])).locations[0].state,'SOURCE_MARKER_DIFFERS');
assert.equal(check(part([location(12)]),part(),marker([12])).locations[0].state,'DOM_TRANSITION');
assert.equal(check(part([location(12)]),part([location(12,2)]),marker([12])).status,'unknown');
assert.equal(check(part([location(12)]),part([location(12)]),marker([12]),marker([13])).receipt_bound,false);
assert.equal(check(part(),part(),marker([],[],false)).status,'unknown');
assert.equal(check(part([],false),part(),marker([])).status,'unknown');
assert.equal(check(part(),part(),{state:'absent'}).status,'not_applicable');
assert.equal(check(part([location(12)]),part(),{state:'absent'}).status,'unknown');
// Exact inert source marker extraction, unknown fields stripped.
const receiptNode={tagName:'SCRIPT',getAttribute:k=>k==='type'?'application/json':null,textContent:JSON.stringify({...marker([12]).evidence,private:'must-not-export'})};
const wrapper={...doc,classList:['elementor','elementor-location-header']};
globalThis.document={
 querySelectorAll:sel=>sel==='#mad4b-elementor-location-evidence'?[receiptNode]:sel.startsWith('#')?[]:[wrapper],
 createElement:()=>({set innerHTML(v){},content:{querySelectorAll:sel=>sel==='#mad4b-elementor-location-evidence'?[receiptNode]:sel.startsWith('#')?[]:[wrapper]}})
};
try{
 const observed=await observeRawHTML({evaluate:async(fn,args)=>fn(args)},captured);
 assert(observed.location_alignment.receipt_bound&&observed.location_alignment.status==='passed');
 assert(!JSON.stringify(observed).includes('must-not-export'));
}finally{delete globalThis.document;}
console.log('NATIVE_LOCATION_SOURCE_DOM: PASS 12 cases, empty selection, missing source, client transition, marker binding and privacy');
const marked=node(compKind,{'data-id':'heading','data-mad4b-document-id':'12',
 'data-mad4b-component-key':'a'.repeat(64),'data-mad4b-definition-digest':'b'.repeat(64)},'12');
globalThis.document={
 querySelectorAll:sel=>sel.startsWith('#')?[]:[marked],
 createElement:()=>({set innerHTML(v){},content:{querySelectorAll:sel=>sel.startsWith('#')?[]:[marked]}})
};
try{
 const projected=projectSourceAndDOM({html:captured.html});
 const key='binding:12:heading:'+'a'.repeat(64)+':'+'b'.repeat(64);
 assert(projected.source.rows.some(x=>x.key===key&&x.count===1));
 assert(projected.dom.rows.some(x=>x.key===key&&x.count===1));
 const wrong=node(compKind,{'data-id':'heading','data-mad4b-document-id':'13',
 'data-mad4b-component-key':'a'.repeat(64),'data-mad4b-definition-digest':'b'.repeat(64)},'12');
 document.querySelectorAll=sel=>sel.startsWith('#')?[]:[wrong];
 assert(!projectSourceAndDOM({html:captured.html}).dom.complete);
}finally{delete globalThis.document;}
console.log('RAW_HTML_COMPONENT_BINDING: PASS exact definition markers and document identity');

const runtimeTraceEvidence={
 contract:'mad4b.elementor-runtime-document-trace.v1',
 request_id_sha256:'c'.repeat(64),route_sha256:'d'.repeat(64),language:'en',
 events:[{sequence:1,document_id:12,document_post_type:'page',template_type:null,
  parent_sequence:null,parent_document_id:null,depth:0,invocation_kind:'root_document_render',
  excerpt:false,language:'en',route_sha256:'d'.repeat(64),started_at:'2026-12-04T20:00:00Z',
  runtime_method:'elementor/frontend/before_get_builder_content',
  completion_hook:'elementor/frontend/get_builder_content',state:'builder_content_pipeline_completed',
  builder_content_pipeline_completed:true,dom_match:'not_observed',
  php_callsite:'not_exposed_by_native_hook',authorizing:false,with_css:false,completed_at:'2026-12-04T20:00:01Z'}],
 event_count:1,unclosed_sequences:[],stack_depth:0,overflow:false,trace_complete:true,
 rendered_documents:[12],php_callsite_verified:false,dom_correlation_verified:false,
 coverage_complete:false,absence_proven:false,authorizing:false
};
const traceNode={tagName:'SCRIPT',getAttribute:k=>k==='type'?'application/json':null,textContent:JSON.stringify(runtimeTraceEvidence)};
globalThis.document={
 querySelectorAll:sel=>sel==='#mad4b-elementor-runtime-trace'?[traceNode]:sel.startsWith('#')?[]:[marked],
 createElement:()=>({set innerHTML(v){},content:{querySelectorAll:sel=>sel==='#mad4b-elementor-runtime-trace'?[traceNode]:sel.startsWith('#')?[]:[marked]}})
};
try{
 const traced=projectSourceAndDOM({html:captured.html});
 assert.equal(traced.runtime_trace_alignment.status,'request_bound_complete');
 assert.equal(traced.runtime_trace_alignment.event_count,1);
 assert.equal(traced.runtime_trace_source.evidence.events[0].document_id,12);
 const withoutDOM={...globalThis.document,querySelectorAll:sel=>sel==='#mad4b-elementor-runtime-trace'?[]:sel.startsWith('#')?[]:[marked]};
 globalThis.document=withoutDOM;
 const partial=projectSourceAndDOM({html:captured.html});
 assert.equal(partial.runtime_trace_alignment.status,'missing_or_invalid_copy');
 assert.equal(partial.runtime_trace_alignment.receipt_bound,false);
 assert.equal(partial.runtime_trace_alignment.trace_complete,false);
}finally{delete globalThis.document;}
console.log('ELEMENTOR_RUNTIME_TRACE_DOM_BINDING: PASS source/DOM receipt binding and fail-closed mismatch');
