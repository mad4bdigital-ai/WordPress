import { observeRuntime } from './runtime-diagnostics.mjs';
import { connectWithFallback } from './providers.mjs';
import { originHostname } from './network-policy.mjs';
export async function deliverObservations({packet, endpoint, authorization, fetchImpl=fetch}) {
 const u=new URL(endpoint);const pages=packet.checks.map(x=>new URL(x.page));
 if(u.protocol!=='https:'||u.username||u.password||u.search||u.hash||!u.pathname.endsWith('/wp-json/mad4b-content-readiness/v1/browser-observations')||pages.some(x=>x.origin!==u.origin)||!authorization)throw Error('diagnostic_delivery_scope_invalid');
 const response=await fetchImpl(u.href,{method:'POST',redirect:'error',headers:{Authorization:authorization,'Content-Type':'application/json'},body:JSON.stringify({contract:packet.contract,captured_at:packet.captured_at,checks:packet.checks}),signal:AbortSignal.timeout(30000)});
 if(!response.ok)throw Error('diagnostic_delivery_http_'+response.status);
 const receipt=await response.json();if(receipt.readback_verified!==true||receipt.ledger_reconciled!==true)throw Error('diagnostic_delivery_unverified');return receipt;
}
export async function runDiagnostics({chromium,sourceUrl,targetUrl,viewport,provider='auto',env=process.env,probeInteractions=false,endpoint,authorization,observe=observeRuntime,connect=connectWithFallback,fetchImpl=fetch}){
 for(const url of [sourceUrl,targetUrl].filter(Boolean))originHostname(url);
 const scan=async(url,expected={})=>{let connection;
 try{if(provider==='local'){const browser=await chromium.launch();connection={browser,release:()=>browser.close()};}else connection=(await connect({chromium,env,origin:new URL(url).origin,requested:provider})).connection;
 return await observe({browser:connection.browser,url,viewport,env,probeInteractions,...expected});}finally{if(connection)await connection.release();}};
 const source=sourceUrl?await scan(sourceUrl):null;
 const target=await scan(targetUrl,{expectedCarousels:source?.carousel_contract||[],expectedLayout:source?.layout_contract||[],expectedInteractions:source?.interaction_contract||[]});
 const receipt=endpoint?await deliverObservations({packet:target,endpoint,authorization,fetchImpl}):null;
 return {source,target,receipt};
}
