import assert from 'node:assert/strict';
import {watchRepairQueue,repairWorkerPolicy} from './runtime-diagnostics-worker.mjs';
import {consumeRechecks} from './runtime-diagnostics-runner.mjs';

const endpoint='https://target.example/wp-json/mad4b-content-readiness/v1/browser-observations';
const authorization='fixture-only';
const controller=new AbortController();
assert.deepEqual(repairWorkerPolicy({}),{pollSeconds:30,maxBackoffSeconds:300,maxRepairContexts:2});
assert.throws(()=>repairWorkerPolicy({MAD4B_DIAGNOSTIC_POLL_SECONDS:'0'}),/policy_invalid/);
assert.throws(()=>repairWorkerPolicy({MAD4B_DIAGNOSTIC_MAX_REPAIR_CONTEXTS:'99999'}),/policy_invalid/);
await assert.rejects(()=>watchRepairQueue({signal:controller.signal,provider:'auto',endpoint,authorization,env:{}}),/explicit_provider/);
await assert.rejects(()=>watchRepairQueue({signal:controller.signal,provider:'steel',endpoint,authorization,env:{}}),/managed_watch_not_enabled/);
await assert.rejects(()=>watchRepairQueue({signal:controller.signal,provider:'steel',endpoint,authorization,env:{MAD4B_DIAGNOSTIC_ALLOW_MANAGED_WATCH:'1'}}),/provider_unconfigured/);

const delays=[],reports=[];let cycles=0;
const result=await watchRepairQueue({signal:controller.signal,provider:'local',endpoint,authorization,env:{},
 consume:async opts=>{
  assert.equal(opts.onlyNativeRepairs,true);assert.equal(opts.maxRepairContexts,2);assert.equal(opts.signal,controller.signal);
  cycles++;
  if(cycles===1)return [];
  if(cycles===2)throw Error('private-transport-error');
  if(cycles===3)return [{key:'hidden-key',status:'completed',completed:1}];
  return [{status:'pending_origin_acknowledgment'}];
 },
 report:row=>reports.push(row),
 wait:async(ms)=>{delays.push(ms);if(delays.length===4)controller.abort();}
});
assert.deepEqual(delays,[60000,120000,30000,60000]);
assert.deepEqual(result,{state:'stopped',certifies_behavior:false});
assert.equal(reports[1].retry,true);assert.equal(reports[2].completed,1);
assert(!JSON.stringify(reports).includes('private-transport-error'));assert(!JSON.stringify(reports).includes('hidden-key'));
console.log('PASS autonomous worker policy, backoff, bounded cycles, sanitized reporting and graceful stop');

const view={width:1280,height:900},plan={contract:'mad4b.browser-context-coverage.v1',complete:true,digest:'a'.repeat(64),viewports:[view]};
const scope='b'.repeat(64),token='c'.repeat(64),page='https://target.example/repair/';
const repair={reason:'native_index_repaired',object_id:0,generation:'repair-auto',origin_pending:false,origin_acknowledged_ms:Date.now()-60000,origin_path_count:1};
const protocol={contract:'mad4b.browser-recheck-queue.v1',repair_dispatch_contract:'mad4b.repair-dispatch-cursor.v1',repair_lease_contract:'mad4b.repair-dispatch-lease.v1',repair_heartbeat_contract:'mad4b.repair-dispatch-lease.v1',viewport_plan:plan};
let probed=0,closed=false;const events=[];
const stop=new AbortController();
const fetchImpl=async(url,opts)=>{
 if(url.includes('browser-repair-dispatch')){
  events.push('claim');const p=JSON.parse(opts.body);assert.equal(p.generation,repair.generation);const now=Math.floor(Date.now()/1000);
  return {ok:true,json:async()=>({contract:protocol.repair_dispatch_contract,persisted:true,certifies_behavior:false,cursor:{revision:1,scope_digest:scope,viewport_digest:plan.digest,page_index:0,viewport_index:0},lease:{contract:protocol.repair_lease_contract,token,server_now:now,expires_at:now+60,heartbeat_seconds:20}})};
 }
 if(url.includes('browser-impact'))return {ok:true,json:async()=>({pages:[page],total:1,complete:true,next_cursor:null,scope_digest:scope,viewport_plan:plan})};
 if(url.includes('browser-rechecks'))return {ok:true,json:async()=>({...protocol,requests:{unrelated:{reason:'template_changed',generation:'other',object_id:10},...(!closed?{repair}: {})}})};
 throw Error('unexpected request');
};
await watchRepairQueue({signal:stop.signal,provider:'local',endpoint,authorization,env:{},fetchImpl,
 run:async opts=>{events.push('probe');probed++;assert.equal(opts.targetUrl,page);assert.equal(opts.recheck.dispatch_token,token);assert(!opts.signal.aborted);closed=true;return {receipt:{recheck_acknowledged:true,recheck_closed:true}};},
 report:row=>events.push(row.completed?'closed':'idle'),
 wait:async()=>{if(closed&&events.at(-1)==='idle')stop.abort();}
});
assert.deepEqual(events,['claim','probe','closed','idle']);assert.equal(probed,1);
await assert.rejects(()=>consumeRechecks({endpoint,authorization,onlyNativeRepairs:true,fetchImpl:async()=>({ok:true,json:async()=>({contract:protocol.contract,requests:{repair}})})}),/protocol_unavailable/);
console.log('PASS autonomous consumption uses existing exact repair lease, ignores unrelated work, and observes durable closure');

const publicationStop=new AbortController(),publicationReports=[];let publicationCalls=0;
await assert.rejects(()=>watchRepairQueue({signal:publicationStop.signal,provider:'local',endpoint,authorization,env:{MAD4B_DFSB_PUBLICATION_WATCH:'1'}}),/publication_watch_local_site_required/);
await watchRepairQueue({signal:publicationStop.signal,provider:'local',endpoint,authorization,
 env:{MAD4B_DFSB_PUBLICATION_WATCH:'1',MAD4B_DFSB_WP_PATH:'/fixture/wordpress'},
 consume:async()=>{throw Error('repair unavailable');},
 publication:async({env,signal})=>{assert.equal(env.MAD4B_DFSB_WP_PATH,'/fixture/wordpress');assert.equal(signal,publicationStop.signal);publicationCalls++;return {state:'stored',token:'private'};},
 report:row=>publicationReports.push(row),wait:async()=>publicationStop.abort()
});
assert.equal(publicationCalls,1);
assert(publicationReports.some(x=>x.contract==='dfsb.publication-worker-cycle.v1'&&x.state==='stored'&&x.certifies_publication===false));
assert(!JSON.stringify(publicationReports).includes('private'));
console.log('PASS publication cycles share the existing local worker and remain independent of repair failures');
