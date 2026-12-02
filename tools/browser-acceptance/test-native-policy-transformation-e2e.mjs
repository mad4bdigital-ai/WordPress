import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile} from 'node:fs/promises';
import {collectListingResults,compareListingResult,compareListingIdentity,compareListingNativePage,compareListingSelectors} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const {chromium}=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url)('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_SERVICE_MANIFEST,'utf8'));
const url=new URL(seed.url);assert.equal(url.origin,'https://fixture.example.test');
const browser=await chromium.launch({headless:true});
try{
 for(const mode of ['clean','fault-before','fault-after','native-scope','native-scope-fault']){
  const ctx=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false});
  await ctx.routeWebSocket('**/*',s=>s.close());
  await ctx.route('**/*',route=>{const r=route.request();return new URL(r.url()).origin===url.origin&&['GET','HEAD'].includes(r.method())?route.continue():route.abort();});
  const page=await ctx.newPage();url.searchParams.set('fixture_policy_transform',mode);
  assert.equal((await page.goto(url.href,{waitUntil:'domcontentloaded'})).status(),200);
  const row=(await page.evaluate(collectListingResults)).groups[0];
  assert.equal(row.query_id,seed.query);
  assert.equal(compareListingResult(row),'passed');assert.equal(compareListingIdentity(row),'passed');
  const receipt=await page.locator('.jet-listing-grid__items').evaluate(n=>({
    state:n.getAttribute('data-mad4b-query-policy-state'),kind:n.getAttribute('data-mad4b-query-policy-kind'),
    input:n.getAttribute('data-mad4b-query-policy-input'),output:n.getAttribute('data-mad4b-query-policy-output'),removed:n.getAttribute('data-mad4b-query-policy-removed'),
    ids:[...n.querySelectorAll(':scope > .jet-listing-grid__item')].map(x=>Number(x.getAttribute('data-post-id')))}));
  const scope=await page.locator('.jet-listing-grid__items').evaluate(n=>({
    state:n.getAttribute('data-mad4b-query-wp-scope-state'),kind:n.getAttribute('data-mad4b-query-wp-scope-kind'),
    allowed:n.getAttribute('data-mad4b-query-wp-scope-allowed'),returned:n.getAttribute('data-mad4b-query-wp-scope-returned'),outside:n.getAttribute('data-mad4b-query-wp-scope-outside')}));
  console.log(JSON.stringify({mode,receipt,scope,delta:row.semantic?.delta,selectors:compareListingSelectors(row),nativePage:compareListingNativePage(row)}));
  if(mode==='native-scope'){
   assert.deepEqual(scope,{state:'owner_scope_match',kind:'service_post_type_scope',allowed:'1',returned:'1',outside:'0'});
   assert.deepEqual(receipt.ids,[seed.posts.properties]);assert.equal(compareListingSelectors(row),'passed');
   await ctx.close();continue;
  }
  if(mode==='native-scope-fault'){
   assert.equal(scope.state,null);assert.deepEqual(receipt.ids,[seed.posts.transportations]);assert.equal(compareListingSelectors(row),'failed');
   await ctx.close();continue;
  }
  if(mode==='clean'){
   assert.equal(receipt.state,'owner_policy_match');assert.equal(receipt.kind,'service_channel_visibility');
   assert.equal(receipt.input,'2');assert.equal(receipt.output,'1');assert.equal(receipt.removed,'1');
   assert.deepEqual(receipt.ids,[seed.posts.properties]);
   assert.equal(compareListingNativePage(row),'unknown');assert.equal(compareListingSelectors(row),'passed');
  }else{
   assert.equal(receipt.state,null);
   if(mode==='fault-after')assert.equal(compareListingSelectors(row),'failed');
  }
  await ctx.close();
 }
}finally{await browser.close();}
