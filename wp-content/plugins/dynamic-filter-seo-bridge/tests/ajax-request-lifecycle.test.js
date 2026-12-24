// Exercise the actual send function with deterministic transport and timers.
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname,'../assets/js/ajax-filter-state.js'),'utf8');
const send = source.slice(source.indexOf('    function invalidatePresentationRequest(key)'),source.indexOf('    function schedule(provider, queryId)'));
async function main() {
    const events=[], requests=[], timers=new Map(); let nextTimer=0, semantic=true;
    class Controller { constructor(){this.signal={aborted:false};} abort(){this.signal.aborted=true;} }
    const key='jet-engine/tours';
    const window={location:{pathname:'/tours/'},JetSmartFilters:{filterGroups:{[key]:{}}},setTimeout(fn){timers.set(++nextTimer,fn);return nextTimer;},clearTimeout(id){timers.delete(id);}};
    const c={window,URLSearchParams,AbortController:Controller,controllers:{},sequences:{},initialSemanticKeys:{},nativePending:{},prepared:{},requestPayloads:{},acceptedPayloads:{},timers:{},eventSeenKeys:{},userFilterGesture:true,cfg:{endpoint:'/dfsb'},requestTimeoutMs:8000,
        jsfRuntimeContract:()=>({ready:true}),groupKey:(p,q)=>p+'/'+q,effectiveCurrentQuery:()=>semantic?{s:'Cairo'}:{},queryHasSemanticFilters:q=>!!q.s,
        bindings:()=>({tokens:['title'],slots:[]}),baseArchivePath:p=>p,syncAutoBindings:()=>key,
        emitDFSBEvent:(name,detail)=>events.push({name,detail}),restoreInitial:()=>events.push({name:'reset'}),clearTransient:()=>events.push({name:'reset'}),
        blockFailClosed:reason=>events.push({name:'blocked',reason}),applyResponse:data=>events.push({name:'updated',data}),readHttpResponse:response=>response,
        fetch:(url,options)=>new Promise(resolve=>requests.push({resolve,options})),runtimeBlockedSignature:''};
    vm.createContext(c);vm.runInContext(send,c);
    const drain=async()=>{for(let i=0;i<14;i++)await Promise.resolve();};
    window.location.search='?mad4b_date_mode=fixed&mad4b_date_from=2026-12-20&unrelated=ignore';
    const dateBody=c.presentationPayload('jet-engine','tours',{s:'Cairo'},{tokens:['title'],slots:[]});
    assert.equal(JSON.parse(dateBody).request_path,'/tours/?mad4b_date_mode=fixed&mad4b_date_from=2026-12-20');
    window.location.search='?mad4b_date_mode=fixed&mad4b_date_from=2026-12-21';
    assert.notEqual(c.presentationPayload('jet-engine','tours',{s:'Cairo'},{tokens:['title'],slots:[]}),dateBody,'changed date invalidates exact prepared payload');
    c.cfg.taxonomyQueryVars=['tour_categories','destination'];
    window.location.search='?tour_categories=mixed&unrelated=ignore';
    assert.equal(JSON.parse(c.presentationPayload('jet-engine','tours',{}, {tokens:['title'],slots:[]})).request_path,'/tours/?tour_categories=mixed');
    const nativeBody=c.presentationPayload('jet-engine','tours',{}, {tokens:['title'],slots:[]});
    window.location.search='?tour_categories=single';
    assert.notEqual(c.presentationPayload('jet-engine','tours',{}, {tokens:['title'],slots:[]}),nativeBody);
    window.location.search='';
    const hydration={eventSeenKeys:{},prettyPathState:()=>({valid:true,group:key,query:{_tax_query_destinations:'egypt,saudi-arabia'}}),queryHasSemanticFilters:()=>true};
    vm.createContext(hydration);
    vm.runInContext(source.slice(source.indexOf('    function effectiveCurrentQuery'),source.indexOf('    // The historic value wins')),hydration);
    const nativeQuery={_tax_query_destinations:'egypt',s:'Cairo',tour_categories:'mixed'};
    assert.deepEqual(JSON.parse(JSON.stringify(hydration.effectiveCurrentQuery(key,{currentQuery:nativeQuery}))),{_tax_query_destinations:'egypt,saudi-arabia',s:'Cairo',tour_categories:'mixed'});
    hydration.eventSeenKeys[key]=true;
    assert.equal(hydration.effectiveCurrentQuery(key,{currentQuery:nativeQuery}),nativeQuery);

    c.send('jet-engine','tours');await drain();
    assert.equal(events[0].name,'dfsb/ajax-presentation-start');
    const firstTimer=timers.get(1);
    // Identical in-flight request body is deduplicated instead of aborting & re-sending.
    c.send('jet-engine','tours');await drain();
    assert.equal(requests.length,1);assert.equal(requests[0].options.signal.aborted,false);
    // Changed query aborts previous request and starts a new one.
    window.location.search='?mad4b_date_mode=fixed&mad4b_date_from=2026-12-22';
    c.send('jet-engine','tours');await drain();
    window.location.search='';
    assert.equal(requests.length,2);assert.equal(requests[0].options.signal.aborted,true);
    firstTimer();await drain();assert.equal(requests[1].options.signal.aborted,false,'old deadline must not abort newer request');
    requests[1].resolve({ok:true,data:{value:'new'}});await drain();
    assert.equal(events.filter(e=>e.name==='updated').length,1);
    c.AbortController=undefined;c.send('jet-engine','tours');await drain();semantic=false;c.send('jet-engine','tours');
    requests[2].resolve({ok:true,data:{value:'stale'}});await drain();
    assert.equal(events.filter(e=>e.name==='updated').length,1,'cleared filters invalidate outstanding request without abort support');
    semantic=true;c.fetch=()=>{throw new Error('transport');};c.send('jet-engine','tours');await drain();
    assert.equal(events.at(-1).reason,'transport_error');
    c.fetch=(url,options)=>new Promise(resolve=>requests.push({resolve,options}));
    c.schedule=(p,q)=>c.send(p,q);c.scheduleKey=()=>{};
    let before=events.filter(e=>e.name==='updated').length;
    c.nativeStart('jet-engine','tours');await drain();let req=requests.at(-1),count=requests.length;req.resolve({ok:true,data:{value:'prepared'}});await drain();
    assert.equal(events.filter(e=>e.name==='updated').length,before,'no early DOM apply');
    c.nativeUpdated('jet-engine','tours');c.nativeEnd('jet-engine','tours');await drain();assert.equal(requests.length,count,'reuse completed request');assert.equal(events.filter(e=>e.name==='updated').length,++before);
    c.nativeStart('jet-engine','tours');await drain();req=requests.at(-1);count=requests.length;c.nativeUpdated('jet-engine','tours');c.nativeEnd('jet-engine','tours');req.resolve({ok:true,data:{value:'inflight'}});await drain();assert.equal(requests.length,count);assert.equal(events.filter(e=>e.name==='updated').length,++before,'inflight reused');
    c.nativeStart('jet-engine','tours');await drain();req=requests.at(-1);count=requests.length;window.location.pathname='/changed/';c.nativeUpdated('jet-engine','tours');c.nativeEnd('jet-engine','tours');await drain();assert.equal(requests.length,count+1,'changed path refetch');req.resolve({ok:true,data:{value:'stale'}});await drain();assert.equal(events.filter(e=>e.name==='updated').length,before);requests.at(-1).resolve({ok:true,data:{value:'fresh'}});await drain();before++;
    c.nativeStart('jet-engine','tours');await drain();req=requests.at(-1);c.nativeEnd('jet-engine','tours');req.resolve({ok:true,data:{value:'failed native'}});await drain();assert.equal(events.filter(e=>e.name==='updated').length,before,'failed native cannot apply');
    c.nativeStart('jet-engine','tours');await drain();req=requests.at(-1);count=requests.length;c.nativeStart('jet-engine','tours');c.nativeUpdated('jet-engine','tours');c.nativeEnd('jet-engine','tours');c.nativeUpdated('jet-engine','tours');c.nativeEnd('jet-engine','tours');await drain();assert.equal(requests.length,count+1,'overlap falls back after native settlement');req.resolve({ok:true,data:{value:'overlap stale'}});await drain();assert.equal(events.filter(e=>e.name==='updated').length,before);
    requests.at(-1).resolve({ok:true,data:{value:'overlap settled'}});await drain();before++;
    c.nativeStart('jet-engine','tours');await drain();req=requests.at(-1);const nativeDeadline=timers.get(c.nativePending[key].deadline);nativeDeadline();await drain();req.resolve({ok:true,data:{value:'late native'}});await drain();assert.equal(events.filter(e=>e.name==='updated').length,before);assert.equal(c.nativePending[key],undefined);assert.equal(events.at(-1).detail.reason,'native_jsf_lifecycle_timeout');
    // Directly exercise the actual fail-closed retention policy. Exact payload
    // equality is required, and policy/HTTP rejection always clears content.
    const block = source.slice(source.indexOf('    function blockFailClosed('),source.indexOf('    function applyResponse('));
    const retained=[], cleared=[];
    const rc={acceptedPayloads:{[key]:'exact'},requestPayloads:{[key]:'exact'},nativePending:{},window,
        presentationPayload:()=> 'exact',effectiveCurrentQuery:()=>({s:'Cairo'}),bindings:()=>({tokens:['title'],slots:[]}),
        clearTransient:(reason,k)=>{cleared.push(reason);delete rc.acceptedPayloads[k];},emitDFSBEvent:(name,detail)=>retained.push(detail)};
    vm.createContext(rc);vm.runInContext(block,rc);
    rc.blockFailClosed('timeout',key);assert.equal(cleared.length,0);assert.equal(retained.at(-1).retained_same_state,true);
    rc.blockFailClosed('transport_error',key);assert.equal(cleared.length,0);
    rc.blockFailClosed('http_error',key,{http_status:403});assert.equal(cleared.length,1,'authorization error never retains');
    rc.acceptedPayloads[key]='old';rc.blockFailClosed('timeout',key);assert.equal(cleared.length,2,'changed payload clears');
    rc.acceptedPayloads[key]='exact';rc.presentationPayload=()=> 'different';rc.blockFailClosed('timeout',key);assert.equal(cleared.length,3,'current group state must still match');
    rc.presentationPayload=()=> 'exact';rc.acceptedPayloads[key]='exact';rc.nativePending[key]={updated:false};rc.blockFailClosed('timeout',key);assert.equal(cleared.length,4,'uncommitted native state clears');
    console.log('PASS: same-state transient retention, changed-state clearing and authorization denial');
    console.log('PASS: request start, cancellation, exact prepared reuse, in-flight reuse, changed path, native failure, overlap and bounded native lifecycle');
}
main().catch(err=>{console.error(err);process.exitCode=1;});
