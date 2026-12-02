import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile,writeFile} from 'node:fs/promises';
import {collectListingResults,compareListingResult,compareListingIdentity,compareListingNativePage,compareListingSelectors,compareListingPolicy,compareListingPagination} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const {chromium}=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url)('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_SERVICE_MANIFEST,'utf8'));
const url=new URL(seed.url);assert.equal(url.origin,'https://fixture.example.test');
const browser=await chromium.launch({headless:true});
try{
 for(const mode of ['clean','fault-before','fault-after','native-scope','native-scope-fault']){
  const ctx=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,...(mode==='native-scope'?{extraHTTPHeaders:{'X-MAD4B-Isolated-Policy-Fixture':mode}}:{})});
  await ctx.routeWebSocket('**/*',s=>s.close());
  await ctx.route('**/*',route=>{const r=route.request();return new URL(r.url()).origin===url.origin&&['GET','HEAD'].includes(r.method())?route.continue():route.abort();});
  const page=await ctx.newPage();if(mode==='native-scope')url.searchParams.delete('fixture_policy_transform');else url.searchParams.set('fixture_policy_transform',mode);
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
  const expectedPolicy=['clean','native-scope'].includes(mode)?'passed':'not_observed';
  assert.equal(compareListingPolicy(row,'transformation'),expectedPolicy);
  assert.equal(compareListingPolicy(row,'post_scope'),mode==='native-scope'?'passed':'not_observed');
  if(mode==='native-scope'&&process.env.MAD4B_FIXTURE_POLICY_EVIDENCE_FILE){
   const checks=[],key='query:'+row.query_id+':grid:'+row.ordinal;
   const add=(channel,kind,component,status)=>checks.push({page:url.href,device:'viewport-1280x720',channel,kind,component,status});
   add('observer','page_probe_complete','page','passed');
   for(const [kind,status] of [
    ['native_listing_loop_count_parity',compareListingResult(row)],
    ['native_listing_result_identity_parity',compareListingIdentity(row)],
    ['native_listing_selector_integrity',compareListingSelectors(row)],
    ['native_listing_page_delta',compareListingNativePage(row)],
    ['native_listing_pagination_parity',compareListingPagination(row)],
    ['native_listing_policy_post_scope',compareListingPolicy(row,'post_scope')],
    ['native_listing_policy_transformation',compareListingPolicy(row,'transformation')]
   ])if(!['not_observed','not_applicable'].includes(status))add('listing',kind,key,status);
   const listing=await page.evaluate(collectListingResults);
   await writeFile(process.env.MAD4B_FIXTURE_POLICY_EVIDENCE_FILE,JSON.stringify({captured_at:new Date().toISOString(),checks,component_instances:{
    contract:'mad4b.presentation-component-observation.v1',complete:false,total:0,instances:[],
    context:{viewport:{width:1280,height:720},language:'en-US',phase:'initial_observation'},
    listing_results:{...listing,settled:true,initial:true,lazy:{pending:0,complete:true}}
   }}));
  }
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
