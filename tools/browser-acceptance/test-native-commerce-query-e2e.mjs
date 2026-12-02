/** Native WCML currency switching followed by JetSmartFilters product query. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile} from 'node:fs/promises';
import {installFilterEventObserver,collectFilterEvents,filterGenerationStatus,filterCoverageStatus} from './filter-event-observation.mjs';
import {collectListingResults,compareListingIdentity,compareListingResult} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_COMMERCE_QUERY_MANIFEST,'utf8'));
const origin='https://fixture.example.test';
const browser=await chromium.launch({headless:true});
try{
 const languages=process.env.MAD4B_FIXTURE_LANGUAGE?[process.env.MAD4B_FIXTURE_LANGUAGE]:['en','es'];
 const currencies=process.env.MAD4B_FIXTURE_CURRENCY?[process.env.MAD4B_FIXTURE_CURRENCY]:Object.keys(seed.prices);
 for(const lang of languages){
  assert(['en','es'].includes(lang));assert.equal(new URL(seed.query_urls[lang]).origin,origin);
  const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,viewport:{width:1200,height:900}});
  await context.routeWebSocket('**/*',s=>s.close());
  await context.route('**/*',route=>{
   const r=route.request(),u=new URL(r.url());
   if(u.origin!==origin)return route.abort();
   if(['GET','HEAD'].includes(r.method()))return ['image','font','media'].includes(r.resourceType())?route.abort():route.continue();
   const f=new URLSearchParams(r.postData()??'');
   if(r.method()!=='POST'||u.pathname!=='/wp-admin/admin-ajax.php'||f.getAll('action').length!==1)return route.abort();
   if(f.get('action')==='wcml_switch_currency'&&r.resourceType()==='fetch'&&f.getAll('currency').length===1&&Object.hasOwn(seed.prices,f.get('currency')))return route.continue();
   if(f.get('action')==='jet_smart_filters'&&r.resourceType()==='xhr'&&f.getAll('provider').length===1&&f.get('provider')==='jet-engine/p1-commerce-query')return route.continue();
   return route.abort();
  });
  await context.addInitScript(installFilterEventObserver);
  const page=await context.newPage();
  page.setDefaultTimeout(12000);
  const url=seed.query_urls[lang];
  await page.goto(url,{waitUntil:'domcontentloaded'});
  for(const currency of currencies){
   assert(Object.hasOwn(seed.prices,currency));
   const switched=await page.evaluate(async ({currency,lang})=>{
    const r=await fetch('/wp-admin/admin-ajax.php',{method:'POST',body:new URLSearchParams({action:'wcml_switch_currency',currency,force_switch:'1',params:'lang='+lang})});
    return {status:r.status,success:(await r.json()).success};
   },{currency,lang});
   assert.deepEqual(switched,{status:200,success:true});
   assert.equal((await page.goto(url,{waitUntil:'domcontentloaded'})).status(),200);
   await page.waitForFunction(()=>window.__mad4bFilterEventObserver?.().initialized);
   const ids=()=>page.locator('.jet-listing-grid__items > .jet-listing-grid__item').evaluateAll(nodes=>nodes.map(n=>Number(n.getAttribute('data-post-id'))));
   assert.deepEqual(await ids(),[seed.products[lang]]);
   const selectors=()=>page.locator('.jet-listing-grid__items').evaluate(n=>[
    n.getAttribute('data-mad4b-query-selector-state'),n.getAttribute('data-mad4b-query-selector-checked'),n.getAttribute('data-mad4b-query-selector-mismatches')
   ]);
   assert.deepEqual(await selectors(),['selectors_match','1','0']);
   const res=page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname==='/wp-admin/admin-ajax.php'&&new URLSearchParams(r.request().postData()??'').get('action')==='jet_smart_filters');
   await page.locator('input.jet-search-filter__input').fill(lang==='en'?'Fixture':'Producto');
   await page.locator('.jet-search-filter__submit').click();
   const response=await res;
   assert.equal(response.status(),200);
   await page.waitForFunction(()=>{const e=window.__mad4bFilterEventObserver?.();return e?.completed===1&&!e.pending;});
   const native=JSON.parse(Buffer.from(response.headers()['x-fixture-ajax-context'],'base64').toString());
   assert.equal(native.language,lang);assert.equal(native.currency,currency);assert.equal(native.native_currency,currency);
   assert.equal(Number(native.price),seed.prices[currency]);
   assert.deepEqual(await ids(),[seed.products[lang]]);
   assert.deepEqual(await selectors(),['selectors_match','1','0']);
   const observation=await page.evaluate(collectListingResults),events=await page.evaluate(collectFilterEvents);
   assert.equal(observation.groups.length,1);assert.equal(observation.groups[0].query_id,seed.query);
   assert.equal(compareListingIdentity(observation.groups[0]),'passed');assert.equal(compareListingResult(observation.groups[0]),'passed');
   assert.equal(filterGenerationStatus(events),'passed');assert.equal(filterCoverageStatus(events),'passed');
   console.log(JSON.stringify({language:lang,currency,price:Number(native.price),product:seed.products[lang],generation:'passed',coverage:'passed'}));
  }
  await context.close();
 }
 console.log('NATIVE_COMMERCE_QUERY_E2E: PASS '+languages.length*currencies.length+' contexts');
}finally{await browser.close();}
