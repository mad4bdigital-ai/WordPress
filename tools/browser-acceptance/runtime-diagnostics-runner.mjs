import { observeRuntime } from './runtime-diagnostics.mjs';
import { connectWithFallback,loadProviderContracts } from './providers.mjs';
import { originHostname } from './network-policy.mjs';
function trustedOriginSet(endpoint, declared=[]) {
 const origins=new Set([new URL(endpoint).origin]);
 if(!Array.isArray(declared))throw Error('trusted_origins_invalid');
 for(const value of declared){
  const u=new URL(value);
  if(u.origin!==value||u.port||u.protocol!=='https:'||u.username||u.password)throw Error('trusted_origins_invalid');
  originHostname(value);origins.add(value);
 }
 return origins;
}
export async function deliverObservations({packet, endpoint, authorization, recheck, trustedOrigins=[], fetchImpl=fetch, signal}) {
 const u=new URL(endpoint);
 const origins=trustedOriginSet(endpoint,trustedOrigins);
 // Never submit an empty or malformed observation packet as successful evidence.
 if(!packet||!Array.isArray(packet.checks)||packet.checks.length===0||packet.checks.some(x=>!x||typeof x.page!=='string'||!x.page))throw Error('diagnostic_delivery_packet_invalid');
 let pages;
 try{pages=packet.checks.map(x=>new URL(x.page));}catch{throw Error('diagnostic_delivery_packet_invalid');}
 if(u.protocol!=='https:'||u.username||u.password||u.search||u.hash||!u.pathname.endsWith('/wp-json/mad4b-content-readiness/v1/browser-observations')||pages.some(x=>!origins.has(x.origin)||x.protocol!=='https:'||x.search||x.hash||x.username||x.password)||!authorization)throw Error('diagnostic_delivery_scope_invalid');
 if(pages.some(x=>x.href!==pages[0].href))throw Error("diagnostic_delivery_mixed_pages");
 if(recheck?.page!==undefined&&recheck.page!==pages[0].href)throw Error("diagnostic_delivery_recheck_page_mismatch");
 signal?.throwIfAborted();
 const response=await fetchImpl(u.href,{method:'POST',redirect:'error',headers:{Authorization:authorization,'Content-Type':'application/json'},body:JSON.stringify({contract:packet.contract,captured_at:packet.captured_at,checks:packet.checks,...(packet.elementor_evidence?{elementor_evidence:packet.elementor_evidence}:{}),...(packet.elementor_document_observation?{elementor_document_observation:packet.elementor_document_observation}:{}),...(packet.component_instances?{component_instances:packet.component_instances}:{}),...(packet.ajax_lifecycle?{ajax_lifecycle:packet.ajax_lifecycle}:{}),...(recheck?{recheck}: {})}),signal:signal?AbortSignal.any([signal,AbortSignal.timeout(30000)]):AbortSignal.timeout(30000)});
 if(!response.ok)throw Error('diagnostic_delivery_http_'+response.status);
 const receipt=await response.json();if(receipt.readback_verified!==true||receipt.ledger_reconciled!==true)throw Error('diagnostic_delivery_unverified');if(packet.component_instances&&receipt.component_observation_readback!==true)throw Error('component_observation_delivery_unverified');if(packet.ajax_lifecycle&&receipt.ajax_observation_readback!==true)throw Error('ajax_observation_delivery_unverified');return receipt;
}
export async function runDiagnostics({chromium,sourceUrl,targetUrl,viewport,provider='auto',env=process.env,probeInteractions=false,endpoint,authorization,recheck,readPostGrant,trustedOrigins=[],observe=observeRuntime,connect=connectWithFallback,fetchImpl=fetch,signal,publicationOracle}){
 if(publicationOracle&&(endpoint||sourceUrl||probeInteractions||readPostGrant))throw Error('publication_diagnostic_local_report_only');
 for(const url of [sourceUrl,targetUrl].filter(Boolean))originHostname(url);
 if(readPostGrant&&readPostGrant.page!==targetUrl)throw Error('diagnostic_post_grant_target_mismatch');
 const scan=async(url,expected={})=>{let connection,closing;
 const close=()=>connection?(closing??=Promise.resolve().then(()=>connection.release())):Promise.resolve();
 const abort=()=>{close().catch(()=>{});};
 try{
  signal?.throwIfAborted();
  if(provider==='local'){const browser=await chromium.launch();connection={browser,release:()=>browser.close()};}else connection=(await connect({chromium,env,origin:new URL(url).origin,requested:provider})).connection;
  signal?.addEventListener('abort',abort,{once:true});
  signal?.throwIfAborted();
  const packet=await observe({browser:connection.browser,url,viewport,env,probeInteractions,readPostGrant:expected.readPostGrant,...expected});
  signal?.throwIfAborted();return packet;
 }finally{signal?.removeEventListener('abort',abort);await close();}};
 const source=sourceUrl?await scan(sourceUrl):null;
 const target=await scan(targetUrl,{publicationOracle,readPostGrant,expectedCarousels:source?.carousel_contract||[],expectedLayout:source?.layout_contract||[],expectedLayerStack:source?.page_layer_stack_contract||null,expectedInteractions:source?.interaction_contract||[]});
 const receipt=endpoint?await deliverObservations({packet:target,endpoint,authorization,recheck,trustedOrigins,fetchImpl,signal}):null;
 return {source,target,receipt};
}

// Server-owned viewport samples; an absent plan is legacy protocol only.
export function normalizeViewportPlan(plan){
 if(plan===undefined)return null;
 if(!plan||plan.contract!=='mad4b.browser-context-coverage.v1'||typeof plan.complete!=='boolean'||!Array.isArray(plan.viewports))throw Error('viewport_plan_invalid');
 if(!plan.complete)return {complete:false,digest:null,viewports:[]};
 if(typeof plan.digest!=='string'||!/^[a-f0-9]{64}$/.test(plan.digest)||!plan.viewports.length)throw Error('viewport_plan_invalid');
 const seen=new Set();
 for(const view of plan.viewports){
  if(!view||!Number.isSafeInteger(view.width)||!Number.isSafeInteger(view.height)||view.width<1||view.height<1||view.width>16384||view.height>16384)throw Error('viewport_plan_invalid');
  const device=viewportDevice(view);if(seen.has(device))throw Error('viewport_plan_duplicate');seen.add(device);
 }
 return {complete:true,digest:plan.digest,viewports:plan.viewports.map(({width,height})=>({width,height}))};
}
const viewportDevice=view=>'viewport-'+view.width+'x'+view.height;
const contextKey=(page,device)=>JSON.stringify([page,device]);
function completedContexts(item,digest,plan){
 if(item.scope_digest!==digest)return new Set();
 const requested=Date.parse(item.requested_at);
 const barrier=item.reason==='native_index_repaired'?item.origin_acknowledged_ms:null;
 return new Set(Object.values(item.observed_contexts||{}).filter(row=>{
  const at=Date.parse(row?.captured_at);
  return row?.status==='passed'&&row.viewport_digest===plan.digest&&Number.isFinite(at)&&
   at>=Date.now()-21600000&&at<=Date.now()+300000&&(!Number.isFinite(requested)||at>=requested)&&
   (barrier===null||(Number.isSafeInteger(barrier)&&at>=barrier));
 }).map(row=>contextKey(row.page,row.device)));
}
// A persisted failed receipt is still incomplete. Give never-probed
// contexts priority, then retry the oldest known failure. This prevents
// an early failing page from monopolizing a bounded recovery cycle.
function* repairContextOrder(pages,plan,item,digest,done,repeatClosure){
 const attempted=new Map();
 if(item.scope_digest===digest){
  for(const row of Object.values(item.observed_contexts||{})){
   const at=Date.parse(row?.captured_at);
   if(row?.status==='failed'&&row.viewport_digest===plan.digest&&
      Number.isFinite(at)&&at>=item.origin_acknowledged_ms&&at<=Date.now()+300000)
    attempted.set(contextKey(row.page,row.device),at);
  }
 }
 const retries=[],ordered=[...pages],width=plan.viewports.length,total=ordered.length*width;
 const cursor=item.dispatch_cursor;
 const start=cursor?.scope_digest===digest&&cursor.viewport_digest===plan.digest&&
  Number.isSafeInteger(cursor.page_index)&&cursor.page_index>=0&&cursor.page_index<ordered.length&&
  Number.isSafeInteger(cursor.viewport_index)&&cursor.viewport_index>=0&&cursor.viewport_index<width
  ?(cursor.page_index*width+cursor.viewport_index+1)%total:0;
 for(let n=0;n<total;n++){
  const offset=(start+n)%total,page=ordered[Math.floor(offset/width)],view=plan.viewports[offset%width];
  const key=contextKey(page,viewportDevice(view));
  if(done.has(key))continue;
  if(attempted.has(key))retries.push({page,view,at:attempted.get(key)});
  else yield {page,view};
 }
 retries.sort((a,b)=>a.at-b.at);
 for(const row of retries)yield row;
 if(repeatClosure)yield {page:[...pages].at(-1),view:plan.viewports.at(-1)};
}
// Use server-relative durations and monotonic elapsed time, not client wall clock.
// A lost renewal or elapsed deadline fences subsequent evidence delivery.
export function startRepairHeartbeat({lease,binding,renew,startedAt=performance.now(),clock=()=>performance.now(),schedule=setTimeout,cancel=clearTimeout}){
 const controller=new AbortController();
 let stopped=false,tick=null,expiry=null,inflight=null;
 const fail=()=>{cancel(tick);cancel(expiry);controller.abort(Error('repair_lease_lost'));};
 const arm=(receipt,sent)=>{
  const ttl=(receipt.expires_at-receipt.server_now)*1000;
  const interval=receipt.heartbeat_seconds*1000;
  if(!Number.isSafeInteger(receipt.server_now)||!Number.isSafeInteger(receipt.expires_at)||
     !Number.isSafeInteger(receipt.heartbeat_seconds)||ttl<60000||ttl>900000||
     interval<10000||interval>=ttl/2)throw Error('repair_lease_duration_invalid');
  const remaining=sent+ttl-clock();
  if(remaining<=0)throw Error('repair_lease_expired');
  cancel(tick);cancel(expiry);expiry=schedule(fail,remaining);
  tick=schedule(()=>{
   const sentAt=clock();
   inflight=(async()=>{
    try{
     const next=await renew(binding,controller.signal);
     if(stopped||controller.signal.aborted)return;
     if(next?.contract!=='mad4b.repair-dispatch-lease.v1'||next.renewed!==true||
        next.certifies_behavior!==false||next.revision!==binding.dispatch_revision)throw Error('repair_lease_renew_unverified');
     arm(next,sentAt);
    }catch{if(!stopped)fail();}
   })();
  },Math.max(0,Math.min(interval,remaining-1000)));
 };
 try{arm(lease,startedAt);}catch{fail();}
 return {signal:controller.signal,async stop(){stopped=true;cancel(tick);cancel(expiry);await inflight;}};
}
export async function consumeRechecks({endpoint,authorization,run=runDiagnostics,fetchImpl=fetch,...options}){
 if(options.readPostGrant)throw Error('diagnostic_post_grant_single_scan_only');
 const u=new URL(endpoint);if(u.protocol!=='https:'||u.username||u.password||u.search||u.hash||!u.pathname.endsWith('/wp-json/mad4b-content-readiness/v1/browser-observations')||!authorization)throw Error('queue_endpoint_invalid');
 const signal=options.signal;signal?.throwIfAborted();
 const requestSignal=()=>signal?AbortSignal.any([signal,AbortSignal.timeout(30000)]):AbortSignal.timeout(30000);
 const queueUrl=new URL(u.href);queueUrl.pathname=queueUrl.pathname.replace(/browser-observations$/,'browser-rechecks');
 const res=await fetchImpl(queueUrl.href,{headers:{Authorization:authorization},redirect:'error',signal:requestSignal()});if(!res.ok)throw Error('queue_read_failed');const queue=await res.json();if(queue.contract!=='mad4b.browser-recheck-queue.v1')throw Error('queue_contract_invalid');
 if(options.onlyNativeRepairs&&(queue.repair_dispatch_contract!=='mad4b.repair-dispatch-cursor.v1'||
  queue.repair_lease_contract!=='mad4b.repair-dispatch-lease.v1'||queue.repair_heartbeat_contract!=='mad4b.repair-dispatch-lease.v1'))
  throw Error('autonomous_repair_protocol_unavailable');
 const origins=trustedOriginSet(endpoint,queue.trusted_origins??[]);
 const trustedOrigins=[...origins];const queuePlan=normalizeViewportPlan(queue.viewport_plan);
 // Reuse the provider contract's execution budget. A queue can span
 // thousands of native contexts; each worker invocation is resumable.
 const maximum=loadProviderContracts().run_budget.max_browser_sessions;
 const configured=options.maxRepairContexts??maximum;
 if(!Number.isSafeInteger(configured)||configured<1||configured>maximum)throw Error('repair_context_budget_invalid');
 let repairAttempts=0;
 const results=[];for(const [key,item] of Object.entries(queue.requests||{})){
  const repaired=item.reason==='native_index_repaired';
  if(signal?.aborted)break;
  if(options.onlyNativeRepairs&&!repaired)continue;
  // The native repair worker owns invalidation. Do not start browser
  // sessions while its durable origin phase is still pending.
  if(repaired&&(item.origin_pending!==false||!Number.isSafeInteger(item.origin_acknowledged_ms)||
      item.origin_acknowledged_ms<=0||item.origin_acknowledged_ms>Date.now()+300000||
      !Number.isSafeInteger(item.origin_path_count)||item.origin_path_count<1||
      !item.generation||item.object_id!==0)){
   results.push({key,status:'pending_origin_acknowledgment'});continue;
  }
  const leasedDispatch=repaired&&queue.repair_lease_contract==='mad4b.repair-dispatch-lease.v1';
  if(leasedDispatch&&Number.isSafeInteger(item.dispatch_lease?.expires_at)&&item.dispatch_lease.expires_at>Math.floor(Date.now()/1000)){
   results.push({key,status:'pending_worker_lease'});continue;
  }
  if(queuePlan&&!queuePlan.complete){results.push({key,status:'pending_viewport_inventory'});continue;}
  if(item.reason!=='public_content_changed'||!item.page){
   if(!['template_changed','template_status_changed','runtime_changed','sitewide_recheck','taxonomy_changed','taxonomy_relationship_changed','public_status_changed','query_definition_changed','listing_definition_changed','smart_filter_definition_changed','native_index_repaired'].includes(item.reason)||!item.generation){results.push({key,status:'pending_scope_discovery'});continue;}
   try{
    const impactUrl=new URL(u.href);impactUrl.pathname=impactUrl.pathname.replace(/browser-observations$/,'browser-impact');impactUrl.searchParams.set('object_id',String(item.object_id||0));
    const pages=new Set();let cursor=0,digest=null,scopeComplete=true,total=null,plan=queuePlan;
    for(;;){
     impactUrl.searchParams.set('cursor',String(cursor));impactUrl.searchParams.set('limit','250');
     const response=await fetchImpl(impactUrl.href,{headers:{Authorization:authorization},redirect:'error',signal:requestSignal()});
     if(!response.ok)throw Error('impact_read_failed');
     const impact=await response.json();if(impact.trusted_origins!==undefined){const current=trustedOriginSet(endpoint,impact.trusted_origins);if(current.size!==origins.size||[...current].some(x=>!origins.has(x)))throw Error('impact_origin_inventory_changed');}if(!Array.isArray(impact.pages))throw Error('impact_contract_invalid');
     const incoming=normalizeViewportPlan(impact.viewport_plan);
     if(cursor===0&&!queuePlan)plan=incoming;
     if(JSON.stringify(incoming)!==JSON.stringify(plan))throw Error('impact_viewport_plan_changed');
     if(plan&&!plan.complete)throw Error('impact_viewport_plan_incomplete');
     if(impact.pages.length>250)throw Error('impact_page_limit_exceeded');
     if(impact.next_cursor!=null&&impact.pages.length===0)throw Error('impact_empty_continuation');
     if(impact.total!==undefined){if(!Number.isSafeInteger(impact.total)||impact.total<0||(total!==null&&impact.total!==total))throw Error('impact_inventory_changed');total=impact.total;}
     if(digest!==null&&impact.scope_digest!==digest)throw Error('impact_inventory_changed');
     digest=impact.scope_digest??null;
     // A complete inventory must have a stable identity; otherwise previously
     // observed receipts cannot safely be reused across requests.
     if(impact.complete===true&&(!digest||typeof digest!=='string'))throw Error('impact_digest_missing');
     if(impact.complete===true&&Array.isArray(impact.blockers)&&impact.blockers.length)throw Error('impact_false_completeness');
     if(impact.inventory_complete===false&&impact.complete===true)throw Error('impact_false_completeness');
     scopeComplete=scopeComplete&&impact.complete===true;
     // Cursor pages must be disjoint and the final inventory must match its
     // declared size; otherwise a drifting or duplicated inventory is unsafe.
     for(const raw of impact.pages){
      if(typeof raw!=='string'||pages.has(raw))throw Error('impact_inventory_duplicate_or_invalid');
      pages.add(raw);
     }
     if(total!==null&&pages.size>total)throw Error('impact_inventory_overflow');
     if(impact.next_cursor===null||impact.next_cursor===undefined){
      if(total!==null&&pages.size!==total)throw Error('impact_inventory_incomplete');
      if(total!==null&&cursor+impact.pages.length!==total)throw Error('impact_terminal_cursor_gap');
      break;
     }
     if(!Number.isSafeInteger(impact.next_cursor)||impact.next_cursor<=cursor||(total!==null&&impact.next_cursor>=total))throw Error('impact_cursor_invalid');
     // The server's cursor is an absolute offset, not an arbitrary continuation token.
     // Reject skipped ranges before any page can be marked as verified.
     if(impact.next_cursor!==cursor+impact.pages.length)throw Error('impact_cursor_gap');
     cursor=impact.next_cursor;
    }
    // An empty complete inventory cannot produce a browser completion receipt.
    // Keep it pending instead of reporting that all affected pages were checked.
    if(scopeComplete&&pages.size===0)throw Error('impact_complete_scope_empty');
    // Validate the complete discovered URL set before probing any page.
    // A malformed or foreign route must not cause partial receipt submission.
    for(const raw of pages){
     let page;
     try{page=new URL(raw);}catch{throw Error('impact_page_scope_invalid');}
     if(page.href!==raw||!origins.has(page.origin)||page.protocol!=='https:'||page.search||page.hash||page.username||page.password)throw Error('impact_page_scope_invalid');
    }
    // Repair closure requires the native viewport inventory and fresh
    // raw response evidence on every receipt; never downgrade to legacy.
    if(repaired&&!plan){results.push({key,status:'pending_viewport_inventory'});continue;}
    if(repaired&&(typeof digest!=='string'||!/^[a-f0-9]{64}$/.test(digest)))throw Error('repair_scope_digest_invalid');
    if(plan){
     const done=completedContexts(item,digest,plan);let completed=0,failed=0,closed=false,budgetDeferred=false;
     const required=pages.size*plan.viewports.length;
     const allDone=[...pages].every(page=>plan.viewports.every(view=>done.has(contextKey(page,viewportDevice(view)))));
     const lastPage=[...pages].at(-1),lastView=plan.viewports.at(-1);
     const durableDispatch=repaired&&queue.repair_dispatch_contract==='mad4b.repair-dispatch-cursor.v1';
     const dispatchUrl=new URL(u.href);dispatchUrl.pathname=dispatchUrl.pathname.replace(/browser-observations$/,'browser-repair-dispatch');
     let revision=item.dispatch_cursor?.revision??0;
     const renewUrl=new URL(dispatchUrl.href);renewUrl.pathname=renewUrl.pathname.replace(/browser-repair-dispatch$/,'browser-repair-renew');
     const releaseUrl=new URL(dispatchUrl.href);releaseUrl.pathname=releaseUrl.pathname.replace(/browser-repair-dispatch$/,'browser-repair-release');

     const pageIndices=new Map([...pages].map((page,index)=>[page,index]));
     const contexts=repaired?repairContextOrder(pages,plan,item,digest,done,scopeComplete&&allDone):
      (function*(){for(const page of pages)for(const view of plan.viewports)yield {page,view};})();
     for(const {page:raw,view} of contexts){
      if(signal?.aborted)break;
      if(done.has(contextKey(raw,viewportDevice(view)))&&!(scopeComplete&&allDone&&raw===lastPage&&view===lastView))continue;
      if(repaired){
       if(repairAttempts>=configured){budgetDeferred=true;break;}
       repairAttempts++;
      }
      let leaseBinding=null,heartbeat=null;
      if(leasedDispatch&&!durableDispatch){failed++;break;}
      if(durableDispatch){
       try{
        if(!Number.isSafeInteger(revision)||revision<0)throw Error('dispatch_revision_invalid');
        const page_index=pageIndices.get(raw),viewport_index=plan.viewports.indexOf(view);
        const payload={key,generation:item.generation,scope_digest:digest,viewport_digest:plan.digest,page:raw,viewport:view,page_index,expected_revision:revision};
        const dispatchStarted=performance.now();
        const response=await fetchImpl(dispatchUrl.href,{method:'POST',headers:{Authorization:authorization,'Content-Type':'application/json'},redirect:'error',body:JSON.stringify(payload),signal:AbortSignal.timeout(30000)});
        if(!response.ok)throw Error('dispatch_http_failed');
        const ack=await response.json(),cursor=ack.cursor;
        if(ack.contract!=='mad4b.repair-dispatch-cursor.v1'||ack.persisted!==true||ack.certifies_behavior!==false||
         cursor?.revision!==revision+1||cursor.scope_digest!==digest||cursor.viewport_digest!==plan.digest||
         cursor.page_index!==page_index||cursor.viewport_index!==viewport_index)throw Error('dispatch_readback_unverified');
        revision=cursor.revision;
        if(leasedDispatch){
         const lease=ack.lease;
         if(lease?.contract!=='mad4b.repair-dispatch-lease.v1'||!/^[a-f0-9]{64}$/.test(lease.token||'')||
          !Number.isSafeInteger(lease.expires_at)||(queue.repair_heartbeat_contract!=='mad4b.repair-dispatch-lease.v1'&&lease.expires_at<=Math.floor(Date.now()/1000)))throw Error('repair_lease_unverified');
         leaseBinding={generation:item.generation,dispatch_revision:revision,dispatch_token:lease.token};
         if(queue.repair_heartbeat_contract==='mad4b.repair-dispatch-lease.v1'){
          heartbeat=startRepairHeartbeat({lease,binding:leaseBinding,startedAt:dispatchStarted,renew:async(binding,signal)=>{
           const response=await fetchImpl(renewUrl.href,{method:'POST',headers:{Authorization:authorization,'Content-Type':'application/json'},redirect:'error',body:JSON.stringify(binding),signal:AbortSignal.any([signal,AbortSignal.timeout(30000)])});
           if(!response.ok)throw Error('repair_lease_renew_http');return response.json();
          }});
         }
        }
       }catch{failed++;break;}
      }
      try{
       heartbeat?.signal.throwIfAborted();
       const result=await run({...options,signal:heartbeat&&signal?AbortSignal.any([heartbeat.signal,signal]):heartbeat?.signal??signal,sourceUrl:undefined,targetUrl:raw,viewport:view,probeInteractions:false,endpoint,authorization,trustedOrigins,
        recheck:{key,generation:item.generation,page:raw,scope_digest:digest,viewport:view,viewport_digest:plan.digest,...(leaseBinding||{})},fetchImpl});
       if(result.receipt?.recheck_acknowledged===true){completed++;if(result.receipt.recheck_closed===true)closed=true;}else failed++;
      }catch{failed++;}
      finally{
       await heartbeat?.stop();
       if(leaseBinding&&!closed){
        try{
         const released=await fetchImpl(releaseUrl.href,{method:'POST',headers:{Authorization:authorization,'Content-Type':'application/json'},redirect:'error',body:JSON.stringify(leaseBinding),signal:AbortSignal.timeout(30000)});
         if(!released.ok)throw Error('repair_lease_release_failed');
         const receipt=await released.json();
         if(receipt.contract!=='mad4b.repair-dispatch-lease.v1'||receipt.released!==true||receipt.certifies_behavior!==false)throw Error('repair_lease_release_unverified');
        }catch{failed++;break;}
       }
      }
      if(closed&&leasedDispatch)break;
     }
     results.push({key,status:failed?'retry_required':closed?'completed':budgetDeferred?'pending_execution_budget':scopeComplete?'coverage_submitted':'pending_scope_discovery',completed,failed,required_contexts:required,previously_observed:done.size,scope_complete:scopeComplete,...(repaired?{budget_deferred:budgetDeferred,context_attempts:repairAttempts}: {})});
     continue;
    }
    const done=new Set(digest===item.scope_digest?Object.values(item.observed_pages||{}).map(x=>x.page):[]);let completed=0,failed=0,closed=false;
    // Re-probe one previously acknowledged page only when every current page
    // is already covered, so the server can confirm closure after a lost receipt.
    // Priorities are hints, never a new route or a reduced coverage scope.
    const priority=Array.isArray(item.priority_pages)?item.priority_pages.filter(page=>typeof page==='string'&&pages.has(page)):[];
    const orderedPages=[...new Set([...priority,...pages])];
    const lastPage=orderedPages.at(-1);
    const retryClosure=scopeComplete&&pages.size>0&&[...pages].every(page=>done.has(page));
    for(const raw of orderedPages){if(done.has(raw)&&!(retryClosure&&raw===lastPage))continue;try{const page=new URL(raw);if(!origins.has(page.origin)||page.search||page.hash||page.username||page.password)throw Error('queue_page_scope_invalid');const result=await run({...options,sourceUrl:undefined,targetUrl:page.href,endpoint,authorization,trustedOrigins,recheck:{key,generation:item.generation,page:page.href,scope_digest:digest},fetchImpl});if(result.receipt?.recheck_acknowledged===true){completed++;if(result.receipt?.recheck_closed===true)closed=true;}else failed++;}catch{failed++;}}
    results.push({key,status:failed?'retry_required':closed?'completed':scopeComplete?'coverage_submitted':'pending_scope_discovery',completed,failed,previously_observed:done.size,scope_complete:scopeComplete});
   }catch{results.push({key,status:'retry_required'});}continue;
  }
  if(queuePlan){
   try{
    const page=new URL(item.page);
    if(!origins.has(page.origin)||page.protocol!=='https:'||page.search||page.hash||page.username||page.password||typeof item.page_scope_digest!=='string')throw Error('queue_page_scope_invalid');
    const done=completedContexts(item,item.page_scope_digest,queuePlan);let completed=0,failed=0,closed=false;
    const allDone=queuePlan.viewports.every(view=>done.has(contextKey(page.href,viewportDevice(view))));
    for(const view of queuePlan.viewports){
     if(done.has(contextKey(page.href,viewportDevice(view)))&&!(allDone&&view===queuePlan.viewports.at(-1)))continue;
     try{
      const result=await run({...options,sourceUrl:undefined,targetUrl:page.href,viewport:view,probeInteractions:false,endpoint,authorization,trustedOrigins,
       recheck:{key,generation:item.generation,page:page.href,scope_digest:item.page_scope_digest,viewport:view,viewport_digest:queuePlan.digest},fetchImpl});
      if(result.receipt?.recheck_acknowledged===true){completed++;if(result.receipt.recheck_closed===true)closed=true;}else failed++;
     }catch{failed++;}
    }
    results.push({key,status:failed?'retry_required':closed?'completed':'coverage_submitted',completed,failed,required_contexts:queuePlan.viewports.length});
   }catch{results.push({key,status:'retry_required'});}
   continue;
  }
  try{const page=new URL(item.page);if(!origins.has(page.origin)||page.protocol!=='https:'||page.search||page.hash||page.username||page.password)throw Error('queue_page_scope_invalid');const result=await run({...options,sourceUrl:undefined,targetUrl:page.href,endpoint,authorization,trustedOrigins,recheck:{key,generation:item.generation},fetchImpl});results.push({key,status:result.receipt?.recheck_acknowledged===true?'completed':'pending'});}catch{results.push({key,status:'retry_required'});}
 }return results;
}
