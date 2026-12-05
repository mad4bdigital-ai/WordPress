// Passive navigation-response evidence. Never fetch or replay a page.
import {createHash} from 'node:crypto';
const CONTRACT='mad4b.raw-html-observation.v1';
const MAX_BYTES=4*1024*1024;
export async function captureNavigationHTML(response,expectedURL){
 try{
  if(!response?.ok()||response.url()!==expectedURL||
     response.request().method()!=='GET'||response.request().resourceType()!=='document'||
     response.request().redirectedFrom()||response.fromServiceWorker())return null;
  const headers=await response.allHeaders();
  const type=headers['content-type']||'';
  if(!/^text\/html(?:\s*;|$)/i.test(type)||
     !/;\s*charset\s*=\s*["']?utf-8["']?(?:\s*;|\s*$)/i.test(type))return null;
  const length=headers['content-length'];
  if(length!==undefined&&(!/^\d+$/.test(length)||Number(length)>MAX_BYTES))return null;
  const body=await response.body();
  if(!body?.length||body.length>MAX_BYTES)return null;
  const html=new TextDecoder('utf-8',{fatal:true}).decode(body);
  return {html,url:expectedURL,bytes:body.length,sha256:createHash('sha256').update(body).digest('hex')};
 }catch{return null;}
}
// Browser-serializable. Template contents are inert and are never inserted
// into the live document. Only typed marker identities leave the page.
export function projectSourceAndDOM({html,maxNodes=2000,maxKeys=1000}){
 const project=root=>{
  const rows=new Map();let malformed=0,scanned=0,emitted=0,truncated=false;
  const positive=value=>typeof value==='string'&&/^[1-9][0-9]*$/.test(value)&&Number.isSafeInteger(Number(value));
  const selector='.elementor[data-elementor-id],.elementor-element[data-id],[data-smart-filter][data-filter-id],.jet-listing-grid__items[data-mad4b-query-result-id]';
  for(const el of root.querySelectorAll(selector)){
   if(++scanned>maxNodes){truncated=true;break;}
   if(el.closest('noscript,template'))continue;
   const keys=[];
   if(el.matches('.elementor[data-elementor-id]')){
    const id=el.getAttribute('data-elementor-id');
    if(positive(id)){
     keys.push('document:'+id);
     if((el.classList?.length??0)>128)truncated=true;
     for(const cls of Array.from(el.classList??[]).slice(0,128)){
      if(!cls.startsWith('elementor-location-'))continue;
      const location=cls.slice('elementor-location-'.length);
      if(/^[a-zA-Z0-9_-]{1,80}$/.test(location))keys.push('location:'+id+':'+location);else malformed++;
     }
    }else malformed++;
   }
   if(el.matches('.elementor-element[data-id]')){
    const id=el.getAttribute('data-id');
    const doc=el.closest('[data-elementor-id]')?.getAttribute('data-elementor-id');
    if(positive(doc)&&/^[a-zA-Z0-9_-]{1,100}$/.test(id||'')){
     keys.push('component:'+doc+':'+id);
     const key=el.getAttribute('data-mad4b-component-key');
     const revision=el.getAttribute('data-mad4b-definition-digest');
     const markerDoc=el.getAttribute('data-mad4b-document-id');
     // Exact native render identity, including the ancestor-sensitive
     // definition revision. Missing markers remain ordinary observations.
     if(key!==null||revision!==null||markerDoc!==null){
      if(markerDoc===doc&&/^[a-f0-9]{64}$/.test(key||'')&&/^[a-f0-9]{64}$/.test(revision||''))
       keys.push('binding:'+doc+':'+id+':'+key+':'+revision);
      else malformed++;
     }
    }else malformed++;
   }
   if(el.matches('[data-smart-filter][data-filter-id]')){
    const id=el.getAttribute('data-filter-id');
    if(positive(id)){
     keys.push('filter:'+id);
     const provider=el.getAttribute('data-content-provider'),query=el.getAttribute('data-query-id');
     // Author-defined routing tokens, never selected filter values.
     if(/^[a-zA-Z0-9_-]{1,80}$/.test(provider||'')&&/^[a-zA-Z0-9_-]{1,80}$/.test(query||''))
      keys.push('filter_binding:'+id+':'+provider+':'+query);
    }else if(id!=='0')malformed++;
   }
   if(el.matches('.jet-listing-grid__items[data-mad4b-query-result-id]')){
    const id=el.getAttribute('data-mad4b-query-result-id');
    if(positive(id)&&id===el.getAttribute('data-query-id'))keys.push('query:'+id);else malformed++;
   }
   for(const key of keys){
    if(++emitted>8000){truncated=true;break;}
    if(!rows.has(key)&&rows.size>=maxKeys){truncated=true;break;}
    rows.set(key,(rows.get(key)||0)+1);
   }
   if(truncated)break;
  }
  return {complete:!truncated&&!malformed,malformed,truncated,rows:[...rows].sort(([a],[b])=>a<b?-1:a>b?1:0).map(([key,count])=>({key,count}))};
 };
 const receipt=root=>{
  const nodes=root.querySelectorAll('#mad4b-elementor-location-evidence');
  if(!nodes.length)return {state:'absent'};
  if(nodes.length!==1||nodes[0].tagName!=='SCRIPT'||nodes[0].getAttribute('type')!=='application/json')return {state:'invalid'};
  const text=nodes[0].textContent;
  if(typeof text!=='string'||text.length>65536)return {state:'invalid'};
  try{
   const r=JSON.parse(text);
   if(r?.contract!=='mad4b.elementor-location-evidence.v1'||typeof r.rendered_at!=='string'||
      !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+]00:00)$/.test(r.rendered_at)||
      !Number.isFinite(Date.parse(r.rendered_at))||!r.locations||typeof r.locations!=='object'||Array.isArray(r.locations))return {state:'invalid'};
   const entries=Object.entries(r.locations);
   if(!entries.length||entries.length>100)return {state:'invalid'};
   const locations=Object.create(null);
   const ids=x=>Array.isArray(x)&&x.length<=250&&x.every(v=>Number.isSafeInteger(v)&&v>0)&&new Set(x).size===x.length;
   for(const [key,row] of entries.sort(([a],[b])=>a<b?-1:a>b?1:0)){
    if(!/^[a-zA-Z0-9_-]{1,80}$/.test(key)||!ids(row?.expected)||!ids(row?.printed)||
       typeof row.complete!=='boolean'||typeof row.selection_complete!=='boolean'||(row.complete&&!row.selection_complete))return {state:'invalid'};
    locations[key]={expected:[...row.expected].sort((a,b)=>a-b),printed:[...row.printed].sort((a,b)=>a-b),complete:row.complete,selection_complete:row.selection_complete};
   }
   return {state:'present',evidence:{contract:r.contract,rendered_at:r.rendered_at,locations}};
  }catch{return {state:'invalid'};}
 };
 const decisions=root=>{
  const nodes=root.querySelectorAll('#mad4b-component-render-decisions');
  if(!nodes.length)return {state:'absent'};
  if(nodes.length!==1||nodes[0].tagName!=='SCRIPT'||nodes[0].getAttribute('type')!=='application/json')return {state:'invalid'};
  try{
   const text=nodes[0].textContent;
   if(typeof text!=='string'||text.length>300000)return {state:'invalid'};
   const x=JSON.parse(text);
   if(x?.contract!=='mad4b.native-component-render-decisions.v1'||typeof x.complete!=='boolean'||
      typeof x.rendered_at!=='string'||!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+]00:00)$/.test(x.rendered_at)||
      !Array.isArray(x.rows)||!x.rows.length||x.rows.length>500)return {state:'invalid'};
   const rows=[];
   for(const r of x.rows){
    if(r.attempt!==rows.length+1||!(r.parent_attempt===null||Number.isInteger(r.parent_attempt)&&r.parent_attempt>0&&r.parent_attempt<r.attempt)||
       !Number.isSafeInteger(r.document_id)||r.document_id<1||!/^[a-zA-Z0-9_-]{1,100}$/.test(r.element_id||'')||
       !/^[a-f0-9]{64}$/.test(r.component_key||'')||!/^[a-f0-9]{64}$/.test(r.definition_digest||'')||
       !['allow','deny','unknown'].includes(r.decision)||typeof r.completed!=='boolean'||typeof r.lineage_complete!=='boolean'||
       (!r.completed&&r.decision!=='unknown')||
       (r.input_gate!==undefined&&!['allow','deny','unknown'].includes(r.input_gate))||
       (r.guard!==undefined&&!['unknown','shared_false_guard_present','shared_false_guard_absent'].includes(r.guard))||
       (r.condition_calls!==undefined&&(!Number.isInteger(r.condition_calls)||r.condition_calls<0||r.condition_calls>100))||
       (r.condition_observation_truncated!==undefined&&typeof r.condition_observation_truncated!=='boolean')||
       (r.field_output!==undefined&&!['not_observed','empty_suppressed','fallback_selected','primary_selected','unresolved'].includes(r.field_output))||
       (r.field_observations!==undefined&&(!Number.isInteger(r.field_observations)||r.field_observations<0||r.field_observations>2)))return {state:'invalid'};
    rows.push({attempt:r.attempt,parent_attempt:r.parent_attempt,document_id:r.document_id,element_id:r.element_id,
      component_key:r.component_key,definition_digest:r.definition_digest,decision:r.decision,completed:r.completed,lineage_complete:r.lineage_complete,input_gate:r.input_gate??'unknown',guard:r.guard??'unknown',condition_calls:r.condition_calls??0,condition_observation_truncated:r.condition_observation_truncated??false,field_output:r.field_output??'not_observed',field_observations:r.field_observations??0});
   }
   return {state:'present',evidence:{contract:x.contract,rendered_at:x.rendered_at,complete:x.complete,rows}};
  }catch{return {state:'invalid'};}
 };
 const runtimeTrace=root=>{
  const nodes=root.querySelectorAll('#mad4b-elementor-runtime-trace');
  if(!nodes.length)return {state:'absent'};
  if(nodes.length!==1||nodes[0].tagName!=='SCRIPT'||nodes[0].getAttribute('type')!=='application/json')return {state:'invalid'};
  try{
   const text=nodes[0].textContent;
   if(typeof text!=='string'||text.length>131072)return {state:'invalid'};
   const r=JSON.parse(text);
   if(r?.contract!=='mad4b.elementor-runtime-document-trace.v1'||
      !/^[a-f0-9]{64}$/.test(r.request_id_sha256||'')||
      !/^[a-f0-9]{64}$/.test(r.route_sha256||'')||
      typeof r.trace_complete!=='boolean'||typeof r.overflow!=='boolean'||
      !Array.isArray(r.events)||r.events.length>200||
      !Array.isArray(r.unclosed_sequences)||r.unclosed_sequences.length>200||
      !Array.isArray(r.rendered_documents)||r.rendered_documents.length>200||
      r.stack_depth<0||r.stack_depth>32||typeof r.php_callsite_verified!=='boolean'||
      typeof r.dom_correlation_verified!=='boolean'||typeof r.coverage_complete!=='boolean'||
      typeof r.absence_proven!=='boolean'||typeof r.authorizing!=='boolean')return {state:'invalid'};
   const seen=new Set();
   for(const e of r.events){
    if(!Number.isSafeInteger(e.sequence)||e.sequence<1||seen.has(e.sequence)||
       !Number.isSafeInteger(e.document_id)||e.document_id<1||
       !(e.parent_sequence===null||Number.isSafeInteger(e.parent_sequence)&&e.parent_sequence>0&&e.parent_sequence<e.sequence)||
       !(e.parent_document_id===null||Number.isSafeInteger(e.parent_document_id)&&e.parent_document_id>0)||
       !Number.isInteger(e.depth)||e.depth<0||e.depth>31||
       !['root_document_render','nested_document_render'].includes(e.invocation_kind)||
       !['pending','incomplete_unclosed_nested_document','builder_content_pipeline_completed'].includes(e.state)||
       typeof e.builder_content_pipeline_completed!=='boolean'||
       typeof e.php_callsite!=='string'||e.php_callsite!=='not_exposed_by_native_hook'||
       typeof e.dom_match!=='string'||e.dom_match!=='not_observed'||
       e.builder_content_pipeline_completed!==(e.state==='builder_content_pipeline_completed'))return {state:'invalid'};
    seen.add(e.sequence);
   }
   return {state:'present',evidence:r};
  }catch{return {state:'invalid'};}
 };
 const alignRuntimeTrace=(source,dom)=>{
  if(source.state==='absent'&&dom.state==='absent')return {status:'not_observed',receipt_bound:false,trace_complete:false};
  if(source.state!=='present'||dom.state!=='present')return {status:'missing_or_invalid_copy',receipt_bound:false,trace_complete:false};
  const bound=JSON.stringify(source.evidence)===JSON.stringify(dom.evidence);
  return {status:bound?(source.evidence.trace_complete?'request_bound_complete':'request_bound_incomplete'):'source_dom_mismatch',
   receipt_bound:bound,trace_complete:bound&&source.evidence.trace_complete===true,
   event_count:source.evidence.event_count};
 };
 const freshness=root=>{
  const nodes=root.querySelectorAll('#mad4b-origin-response-freshness');
  if(!nodes.length)return {state:'absent'};
  if(nodes.length!==1||nodes[0].tagName!=='SCRIPT'||nodes[0].getAttribute('type')!=='application/json')return {state:'invalid'};
  try{
   const text=nodes[0].textContent;
   if(typeof text!=='string'||text.length>1024)return {state:'invalid'};
   const r=JSON.parse(text);
   if(r?.contract!=='mad4b.origin-response-freshness.v1'||!/^[a-f0-9]{64}$/.test(r.path_digest||'')||
      !Number.isSafeInteger(r.request_started_ms)||!Number.isSafeInteger(r.rendered_ms)||
      r.request_started_ms<1||r.rendered_ms<r.request_started_ms||r.rendered_ms-r.request_started_ms>300000)return {state:'invalid'};
   return {state:'present',evidence:{contract:r.contract,path_digest:r.path_digest,request_started_ms:r.request_started_ms,rendered_ms:r.rendered_ms}};
  }catch{return {state:'invalid'};}
 };
 const template=document.createElement('template');
 template.innerHTML=html;
 const runtime_trace_source=runtimeTrace(template.content),runtime_trace_dom=runtimeTrace(document);
 return {source:project(template.content),dom:project(document),native_source:receipt(template.content),native_dom:receipt(document),decision_source:decisions(template.content),decision_dom:decisions(document),freshness_source:freshness(template.content),freshness_dom:freshness(document),runtime_trace_source,runtime_trace_dom,runtime_trace_alignment:alignRuntimeTrace(runtime_trace_source,runtime_trace_dom)};
}
export function compareSourceMarkers(source,dom){
 const s=new Map(source.rows.map(x=>[x.key,x.count])),d=new Map(dom.rows.map(x=>[x.key,x.count]));
 let shared=0,source_only=0,dom_only=0,count_changed=0;
 for(const [key,count] of s){
  if(!d.has(key))source_only++;
  else if(d.get(key)!==count)count_changed++;
  else shared++;
 }
 for(const key of d.keys())if(!s.has(key))dom_only++;
 return {shared,source_only,dom_only,count_changed};
}
// The native hook is an observation of selection/printing, not a replay
// of Theme Builder conditions. DOM changes alone never establish a defect.
export function alignNativeLocations(source,dom,native_source,native_dom){
 const result={status:'unknown',receipt_bound:false,locations:[],certifies_conditions:false};
 const groups=part=>{
  const map=new Map();
  for(const {key,count} of part.rows){
   const m=/^location:([1-9][0-9]*):([a-zA-Z0-9_-]{1,80})$/.exec(key);
   if(!m)continue;
   const rows=map.get(m[2])||[];
   rows.push({id:Number(m[1]),count});map.set(m[2],rows);
  }return map;
 };
 const s=groups(source),d=groups(dom);
 if(native_source.state==='absent'&&native_dom.state==='absent'&&!s.size&&!d.size){
  result.status=source.complete&&dom.complete?'not_applicable':'unknown';return result;
 }
 if(native_source.state!=='present'||native_dom.state!=='present'||
    JSON.stringify(native_source.evidence)!==JSON.stringify(native_dom.evidence))return result;
 result.receipt_bound=true;
 const rows=native_source.evidence.locations;
 const keys=[...new Set([...Object.keys(rows),...s.keys(),...d.keys()])].sort();
 if(keys.length>100)return result;
 const equal=(a,b)=>a.length===b.length&&a.every((v,i)=>v===b[i]);
 const ids=xs=>xs.map(x=>x.id).sort((a,b)=>a-b);
 for(const location of keys){
  const row=Object.hasOwn(rows,location)?rows[location]:null;
  const sr=s.get(location)||[],dr=d.get(location)||[];
  let state='UNRESOLVED';
  if(source.complete&&dom.complete&&row?.complete&&row.selection_complete){
   if(!equal(row.expected,row.printed))state='NATIVE_PRINT_DIFFERS';
   else if(!equal(row.printed,ids(sr))||sr.some(x=>x.count!==1))state='SOURCE_MARKER_DIFFERS';
   else if(!equal(row.printed,ids(dr))||dr.some(x=>x.count!==1))state='DOM_TRANSITION';
   else state=row.expected.length?'CONSISTENT':'NATIVE_EMPTY';
  }
  result.locations.push({location,state});
 }
 result.status=result.locations.some(x=>['NATIVE_PRINT_DIFFERS','SOURCE_MARKER_DIFFERS'].includes(x.state))?'failed':
  result.locations.every(x=>['CONSISTENT','NATIVE_EMPTY'].includes(x.state))?'passed':'unknown';
 return result;
}
export async function observeRawHTML(page,capture){
 const base={contract:CONTRACT,available:false,complete:false,absence_proven:false,certifies_behavior:false};
 if(!capture)return base;
 if(typeof page.url==='function'&&page.url()!==capture.url)return base;
 try{
  const {source,dom,native_source,native_dom,decision_source,decision_dom,freshness_source,freshness_dom,runtime_trace_source,runtime_trace_dom,runtime_trace_alignment}=await page.evaluate(projectSourceAndDOM,{html:capture.html});
  if(typeof page.url==='function'&&page.url()!==capture.url)return base;
  return {...base,available:true,complete:source.complete&&dom.complete,
   response_sha256:capture.sha256,response_bytes:capture.bytes,source,dom,
   comparison:compareSourceMarkers(source,dom),native_source,native_dom,decision_source,decision_dom,freshness_source,freshness_dom,runtime_trace_source,runtime_trace_dom,runtime_trace_alignment,location_alignment:alignNativeLocations(source,dom,native_source,native_dom)};
 }catch{return base;}
}
