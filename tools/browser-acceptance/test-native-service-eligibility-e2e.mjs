/** Test the native platform policy on a deliberately unfiltered synthetic listing. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile} from 'node:fs/promises';
import {collectListingResults,compareListingResult,compareListingIdentity} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_SERVICE_MANIFEST,'utf8'));
const mode=process.env.MAD4B_FIXTURE_SERVICE_MODE;
assert(['standalone_and_tour','tour_only','disabled'].includes(mode));
const url=new URL(seed.url);assert.equal(url.origin,'https://fixture.example.test');
const browser=await chromium.launch({headless:true});
try{
 const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false});
 await context.routeWebSocket('**/*',s=>s.close());
 await context.route('**/*',route=>{
  const r=route.request();return new URL(r.url()).origin===url.origin&&['GET','HEAD'].includes(r.method())?route.continue():route.abort();
 });
 const page=await context.newPage();assert.equal((await page.goto(url.href,{waitUntil:'domcontentloaded'})).status(),200);
 const row=(await page.evaluate(collectListingResults)).groups[0];
 assert.equal(row.query_id,seed.query);assert.equal(compareListingResult(row),'passed');assert.equal(compareListingIdentity(row),'passed');
 const receipt=await page.locator('.jet-listing-grid__items').evaluate(n=>({
  state:n.getAttribute('data-mad4b-query-selector-state'),families:n.getAttribute('data-mad4b-query-selector-families')?.split(','),
  checked:Number(n.getAttribute('data-mad4b-query-selector-checked')),mismatches:Number(n.getAttribute('data-mad4b-query-selector-mismatches')),
  ids:[...n.querySelectorAll(':scope > .jet-listing-grid__item')].map(x=>Number(x.getAttribute('data-post-id')))
 }));
 const allowed=mode==='standalone_and_tour';
 assert.deepEqual(receipt.ids,Object.values(seed.posts));
 assert.equal(receipt.state,allowed?'selectors_match':'selector_mismatch');
 assert(receipt.families.includes('service_eligibility'));
 assert.equal(receipt.checked,2);assert.equal(receipt.mismatches,allowed?0:1);
 console.log(JSON.stringify({mode,checked:receipt.checked,mismatches:receipt.mismatches,count:'passed',identity:'passed',state:receipt.state}));
}finally{await browser.close();}
