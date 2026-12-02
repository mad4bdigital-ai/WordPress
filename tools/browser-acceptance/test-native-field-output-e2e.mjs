import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {captureNavigationHTML,observeRawHTML} from './raw-html-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const origin='https://fixture.example.test',url=origin+'/native-field-fixture/';
const browser=await chromium.launch({headless:true});
try{
 const ctx=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1280,height:900},serviceWorkers:'block'});
 await ctx.routeWebSocket('**/*',s=>s.close());
 await ctx.route('**/*',async r=>new URL(r.request().url()).origin===origin&&['GET','HEAD'].includes(r.request().method())?r.continue():r.abort());
 const page=await ctx.newPage();
 const response=await page.goto(url,{waitUntil:'domcontentloaded'});
 const observation=await observeRawHTML(page,await captureNavigationHTML(response,url));
 const rows=observation.decision_source?.evidence?.rows??[];
 const fields=await page.evaluate(()=>Object.fromEntries(['ab22221','ab22222','ab22223','ab22224'].map(id=>{
 const e=document.querySelector('[data-id="'+id+'"] .jet-listing-dynamic-field__content');return [id,{present:!!e,synthetic_text:e?.textContent?.trim()??null}];
 })));
 assert.equal(response.status(),200);
 assert(observation.available&&observation.complete);
 assert.equal(observation.decision_source.state,'present');
 assert.deepEqual(observation.decision_source,observation.decision_dom);
 const expected=[['ab22221','primary_selected','allow','0'],['ab22222','fallback_selected','allow','Fixture fallback'],
 ['ab22223','empty_suppressed','deny',null],['ab22224','primary_selected','allow','Fixture primary']];
 for(const [id,output,decision,value] of expected){
  const matches=rows.filter(r=>r.element_id===id);
  assert.equal(matches.length,1);
  assert.equal(matches[0].field_output,output);
  assert.equal(matches[0].field_observations,1);
  assert.equal(matches[0].decision,decision);
  assert.deepEqual(fields[id],{present:value!==null,synthetic_text:value});
 }
 console.log(JSON.stringify({status:response.status(),source:observation.decision_source?.state,receipt_equal:JSON.stringify(observation.decision_source)===JSON.stringify(observation.decision_dom),rows:rows.map(({element_id,field_output,field_observations,decision})=>({element_id,field_output,field_observations,decision})),fields}));
}finally{await browser.close();}
