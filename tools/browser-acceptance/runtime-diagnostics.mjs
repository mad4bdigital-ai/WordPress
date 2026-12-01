// Separate active diagnostic mode; never produces acceptance certification.
import { createHash } from 'node:crypto';
import { requestBoundaryDecision } from './network-policy.mjs';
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
export async function observeRuntime({browser,url,expectedCarousels=[],viewport={width:427,height:952},env=process.env,settleMs=6000}){
 const target=new URL(url);if(target.protocol!=='https:'||target.username||target.password||target.search||target.hash||/\/(wp-admin|wp-json|wp-login\.php|xmlrpc\.php|wp-cron\.php)(\/|$)/i.test(target.pathname))throw Error('runtime_target_invalid');
 const out=diagnosticAccumulator(target.href,`viewport-${viewport.width}x${viewport.height}`);
 const context=await browser.newContext({viewport,javaScriptEnabled:true,serviceWorkers:'block',acceptDownloads:false,permissions:[]});
 const blocked=new Set();
 try{
  if(typeof context.routeWebSocket!=='function')throw Error('runtime_websocket_boundary_unavailable');
  await context.routeWebSocket('**/*',s=>s.close());
  await context.route('**/*',async route=>{const r=route.request();const decision=requestBoundaryDecision({url:r.url(),resourceType:r.resourceType(),method:r.method(),origin:target.origin,env});let allow=decision.allow&&['GET','HEAD'].includes(r.method());if(r.resourceType()==='document')allow=allow&&r.url()===target.href&&r.frame().parentFrame()===null; if(!allow){blocked.add(r);return route.abort('blockedbyclient');}return route.continue();});
  const page=await context.newPage();
  page.on('pageerror',e=>out.add('javascript','pageerror','error:'+digest(e.name||'Error')));
  page.on('console',m=>{if(['error','warning'].includes(m.type()))out.add('console',m.type(),resourceComponent(m.location()?.url));});
  page.on('response',r=>{if(r.status()>=400)out.add('network','http'+r.status(),resourceComponent(r.url()));});
  page.on('requestfailed',r=>{if(!blocked.has(r))out.add('network','request_failed',resourceComponent(r.url()));});
  try{const cdp=await context.newCDPSession(page);await cdp.send('Audits.enable');cdp.on('Audits.issueAdded',({issue})=>{const detail=Object.values(issue.details||{})[0]||{};out.add('devtools',issue.code,resourceComponent(detail.sourceCodeLocation?.url||detail.url));});}catch{out.add('observer','devtools_unavailable','page','unknown');}
  const response=await page.goto(target.href,{waitUntil:'domcontentloaded',timeout:30000});if(page.url()!==target.href||!response?.ok())return out.packet();
  const carouselSnapshot=()=>page.evaluate(()=>Array.from(document.querySelectorAll('.swiper,.swiper-container,.jet-listing-grid__items')).filter(e=>e.swiper&&e.getBoundingClientRect().height>0).map(e=>{const s=e.swiper;return {id:e.closest('[data-id]')?.getAttribute('data-id')||'',index:s.realIndex,enabled:s.params?.autoplay?.enabled===true,running:s.autoplay?.running===true,paused:s.autoplay?.paused===true,delay:Number(s.params?.autoplay?.delay||0),slides:s.slides?.length||0,locked:!!s.isLocked,loop:!!s.params?.loop,end:!!s.isEnd,stop:!!s.params?.autoplay?.stopOnLastSlide};}).filter(x=>x.id));
  await page.waitForTimeout(1500);
  const before=await carouselSnapshot();
  const wait=Math.max(1000,Math.min(15000,Math.max(settleMs,...before.map(x=>x.enabled?x.delay+1200:0))));
  await page.waitForTimeout(wait);
  const after=await carouselSnapshot();
  for(const check of compareCarouselContract(expectedCarousels,after))out.add('widget',check.kind,check.component,check.status);
  for(const x of before){const y=after.find(v=>v.id===x.id);if(!y||!x.enabled||x.slides<2||x.locked||x.paused||y.paused||x.stop&&x.end||x.delay+1000>wait)continue;out.add('widget','carousel_runtime_stalled',x.id,x.index!==y.index?'passed':!y.running?'failed':'unknown');}

  const checks=await page.evaluate(()=>{const result=[];const visible=e=>e.getClientRects().length>0&&getComputedStyle(e).visibility==='visible';const component=e=>e.closest('[data-id]')?.getAttribute('data-id')||e.tagName.toLowerCase();for(const e of document.querySelectorAll('input:not([type=hidden]),textarea,select'))if(visible(e))result.push({kind:'form_identity_missing',component:component(e),status:e.id||e.name?'passed':'failed'});for(const e of document.querySelectorAll('img[loading=lazy]'))if(visible(e))result.push({kind:'lazy_image_dimensions_missing',component:component(e),status:e.hasAttribute('width')&&e.hasAttribute('height')?'passed':'failed'});return result.slice(0,500);});
  for(const check of checks)out.add('dom',check.kind,check.component,check.status);
  return {...out.packet(),carousel_contract:after.map(({id,enabled,delay})=>({id,enabled,delay}))};
 }finally{await context.close();}
}
