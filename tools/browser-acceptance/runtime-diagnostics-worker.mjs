// Autonomous consumption of the existing server-owned repair queue.
// This is not a scheduler of WordPress mutations or a release authority.
import {setTimeout as sleep} from 'node:timers/promises';
import {consumeRechecks} from './runtime-diagnostics-runner.mjs';
import {loadProviderContracts,configuredProviders} from './providers.mjs';

export function repairWorkerPolicy(env={}){
 const number=(key,fallback,min,max)=>{
  const raw=env[key];
  if(raw===undefined||raw==='')return fallback;
  if(!/^\d+$/.test(raw)||!Number.isSafeInteger(Number(raw))||Number(raw)<min||Number(raw)>max)throw Error('repair_worker_policy_invalid:'+key);
  return Number(raw);
 };
 const max=loadProviderContracts().run_budget.max_browser_sessions;
 const poll=number('MAD4B_DIAGNOSTIC_POLL_SECONDS',30,10,3600);
 return {pollSeconds:poll,maxBackoffSeconds:number('MAD4B_DIAGNOSTIC_MAX_BACKOFF_SECONDS',Math.max(300,poll),poll,86400),
  maxRepairContexts:number('MAD4B_DIAGNOSTIC_MAX_REPAIR_CONTEXTS',Math.min(2,max),1,max)};
}

export async function watchRepairQueue({signal,env=process.env,provider,consume=consumeRechecks,wait=(ms,s)=>sleep(ms,undefined,{signal:s}),report=()=>{},...options}={}){
 if(!signal||typeof signal.throwIfAborted!=='function')throw Error('repair_worker_signal_required');
 const policy=repairWorkerPolicy(env),contracts=loadProviderContracts();
 // A continuous worker must not silently fall back to another billable service.
 if(provider!=='local'&&!Object.hasOwn(contracts.providers,provider??''))throw Error('repair_worker_explicit_provider_required');
 if(provider!=='local'&&env.MAD4B_DIAGNOSTIC_ALLOW_MANAGED_WATCH!=='1')throw Error('repair_worker_managed_watch_not_enabled');
 if(options.readPostGrant)throw Error('diagnostic_post_grant_single_scan_only');
 if(provider!=='local'&&!configuredProviders(env,provider)[0]?.available)throw Error('repair_worker_provider_unconfigured');
 const endpoint=new URL(options.endpoint);
 if(endpoint.protocol!=='https:'||endpoint.username||endpoint.password||endpoint.search||endpoint.hash||
  !endpoint.pathname.endsWith('/wp-json/mad4b-content-readiness/v1/browser-observations')||
  typeof options.authorization!=='string'||!options.authorization.trim())throw Error('repair_worker_endpoint_invalid');
 let delay=policy.pollSeconds;
 while(!signal.aborted){
  let rows=[],failed=false;
  try{
   rows=await consume({...options,signal,env,provider,onlyNativeRepairs:true,maxRepairContexts:policy.maxRepairContexts});
   if(!Array.isArray(rows))throw Error('repair_worker_result_invalid');
  }catch{failed=true;}
  if(signal.aborted)break;
  const completed=rows.filter(x=>x.status==='completed').length;
  const progressed=rows.some(x=>x.completed>0||x.status==='completed');
  const retry=failed||rows.some(x=>x.status==='retry_required');
  // No raw evidence, URL, token or provider error payload is emitted.
  report({contract:'mad4b.repair-worker-cycle.v1',requests:rows.length,completed,progressed,retry,certifies_behavior:false});
  if(progressed&&!retry)delay=policy.pollSeconds;
  else delay=Math.min(policy.maxBackoffSeconds,Math.max(policy.pollSeconds,delay*2));
  try{await wait(delay*1000,signal);}catch(e){if(!signal.aborted)throw e;}
 }
 return {state:'stopped',certifies_behavior:false};
}
