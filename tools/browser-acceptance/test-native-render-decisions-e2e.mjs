import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {captureNavigationHTML,observeRawHTML} from './raw-html-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const origin='https://fixture.example.test',url=origin+'/native-render-fixture/';
const browser=await chromium.launch({headless:true});
try{
 for(const width of [1280,400]){
  const ctx=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width,height:900},serviceWorkers:'block'});
  await ctx.routeWebSocket('**/*',s=>s.close());
  await ctx.route('**/*',async r=>new URL(r.request().url()).origin===origin&&['GET','HEAD'].includes(r.request().method())?r.continue():r.abort());
  const p=await ctx.newPage();
  const response=await p.goto(url,{waitUntil:'domcontentloaded'});
  const capture=await captureNavigationHTML(response,url);
  await p.waitForTimeout(600);
  const observation=await observeRawHTML(p,capture);
  const visibility=await p.evaluate(()=>Object.fromEntries(['ab11112','ab11113','ab11114'].map(id=>{
   const el=document.querySelector('[data-id="'+id+'"]');
   return [id,{present:!!el,visible:!!el&&el.getBoundingClientRect().width>0&&el.getBoundingClientRect().height>0&&getComputedStyle(el).visibility==='visible'}];
  })));
  const rows=observation.decision_source?.evidence?.rows??[];
  assert.equal(response.status(),200);
  assert(observation.available&&observation.complete);
  assert.equal(observation.decision_source.state,'present');
  assert.deepEqual(observation.decision_source,observation.decision_dom);
  assert.deepEqual(visibility.ab11112,{present:true,visible:true});
  assert.deepEqual(visibility.ab11113,{present:false,visible:false});
  assert.deepEqual(visibility.ab11114,{present:true,visible:width===1280});
  const gate=rows.find(r=>r.element_id==='ab11113');
  assert(gate&&gate.input_gate==='allow'&&gate.decision==='deny'&&gate.condition_calls===1&&gate.guard==='shared_false_guard_present');
  assert.equal(gate.lineage_complete,false,'detached native gate must not invent parent');
  assert(observation.source.rows.some(r=>r.key.startsWith('binding:')&&r.key.includes(':ab11114:')));
  assert(!observation.source.rows.some(r=>r.key.startsWith('binding:')&&r.key.includes(':ab11113:')));
  console.log(JSON.stringify({width,http:response.status(),available:observation.available,complete:observation.complete,
    receipt:observation.decision_source?.state,receipt_matches:JSON.stringify(observation.decision_source)===JSON.stringify(observation.decision_dom),
    decision_complete:observation.decision_source?.evidence?.complete,rows:rows.map(({element_id,decision,input_gate,condition_calls,guard})=>({element_id,decision,input_gate,condition_calls,guard})),visibility,
    source_markers:observation.source?.rows.filter(x=>x.key.startsWith('binding:')).length}));
  await ctx.close();
 }
}finally{await browser.close();}
