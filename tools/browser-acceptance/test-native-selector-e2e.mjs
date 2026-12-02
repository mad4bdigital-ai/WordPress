/** Compare native selector evidence with ordinary identity/count parity. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile} from 'node:fs/promises';
import {collectListingResults,compareListingIdentity,compareListingResult} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_COMMERCE_QUERY_MANIFEST,'utf8'));
const url=new URL(seed.query_urls.en);
assert.equal(url.origin,'https://fixture.example.test');
const browser=await chromium.launch({headless:true});
try{
 const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false});
 await context.routeWebSocket('**/*',s=>s.close());
 await context.route('**/*',route=>{
  const r=route.request();
  return new URL(r.url()).origin===url.origin&&['GET','HEAD'].includes(r.method())?route.continue():route.abort();
 });
 const page=await context.newPage();
 for(const fault of [false,true]){
  const target=new URL(url);
  if(fault)target.searchParams.set('fixture_selector_fault','1');
  assert.equal((await page.goto(target.href,{waitUntil:'domcontentloaded'})).status(),200);
  const observation=await page.evaluate(collectListingResults);
  assert.equal(observation.groups.length,1);
  const row=observation.groups[0];
  assert.equal(row.query_id,seed.query);
  assert.equal(compareListingResult(row),'passed');
  assert.equal(compareListingIdentity(row),'passed');
  const receipt=await page.locator('.jet-listing-grid__items').evaluate(n=>({
   state:n.getAttribute('data-mad4b-query-selector-state'),checked:Number(n.getAttribute('data-mad4b-query-selector-checked')),
   mismatches:Number(n.getAttribute('data-mad4b-query-selector-mismatches')),
   ids:[...n.querySelectorAll(':scope > .jet-listing-grid__item')].map(x=>Number(x.getAttribute('data-post-id')))
  }));
  assert.deepEqual(receipt,{state:fault?'selector_mismatch':'selectors_match',checked:1,mismatches:fault?1:0,ids:[fault?seed.query_pages.en:seed.products.en]});
  console.log(JSON.stringify({fault,count:'passed',identity:'passed',selectors:receipt.state,mismatches:receipt.mismatches}));
 }
 console.log('NATIVE_SELECTOR_E2E: PASS same count and identity do not certify explicit query selectors');
}finally{await browser.close();}
