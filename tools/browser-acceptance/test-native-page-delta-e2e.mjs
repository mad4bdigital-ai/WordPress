/** Observe page-local transformations without replaying the query. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile,writeFile} from 'node:fs/promises';
import {collectListingResults,compareListingResult,compareListingIdentity,compareListingSelectors,compareListingNativePage,compareListingPagination} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_SEED_MANIFEST,'utf8'));
const origin='https://fixture.example.test';
const browser=await chromium.launch({headless:true});
try{
 const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false});
 await context.routeWebSocket('**/*',s=>s.close());
 await context.route('**/*',route=>{
  const r=route.request();return new URL(r.url()).origin===origin&&['GET','HEAD'].includes(r.method())?route.continue():route.abort();
 });
 const page=await context.newPage(),errors=[];
 page.on('pageerror',e=>errors.push(e.name));
 for(const [mode,ids,state,missing,extra] of [
  ['',seed.posts.slice(0,2),'exact_sequence',0,0],
  ['missing',seed.posts.slice(0,1),'membership_differs',1,0],
  ['replacement',[seed.posts[0],seed.posts[2]],'membership_differs',1,1],
  ['reorder',seed.posts.slice(0,2).reverse(),'order_differs',0,0],
  ['loop',seed.posts.slice(0,2).reverse(),'exact_sequence',0,0]
 ]){
  const url=new URL('/p1-native-listing/',origin);if(mode)url.searchParams.set('fixture_page_delta',mode);
  assert.equal((await page.goto(url.href,{waitUntil:'domcontentloaded'})).status(),200);
  const row=(await page.evaluate(collectListingResults)).groups[0];
  assert.equal(row.query_id,seed.query);assert.equal(compareListingResult(row),'passed');assert.equal(compareListingIdentity(row),'passed');
  const marker=await page.locator('.jet-listing-grid__items').evaluate(n=>({
   state:n.getAttribute('data-mad4b-query-native-page-state'),
   missing:Number(n.getAttribute('data-mad4b-query-native-page-missing')),
   extra:Number(n.getAttribute('data-mad4b-query-native-page-extra')),
   ids:[...n.querySelectorAll(':scope > .jet-listing-grid__item')].map(x=>Number(x.getAttribute('data-post-id')))
  }));
  assert.deepEqual(marker,{state,missing,extra,ids});
  assert.equal(compareListingSelectors(row),mode==='loop'?'unknown':'passed');
  assert.equal(compareListingNativePage(row),mode?'unknown':'passed');
  if(!mode&&process.env.MAD4B_FIXTURE_SEMANTIC_EVIDENCE_FILE){
   const listing=await page.evaluate(collectListingResults);
   const checks=[];
   const add=(channel,kind,component,status)=>checks.push({page:url.href,device:'viewport-1280x720',channel,kind,component,status});
   add('observer','page_probe_complete','page','passed');
   const key='query:'+row.query_id+':grid:'+row.ordinal;
   add('listing','native_listing_loop_count_parity',key,compareListingResult(row));
   add('listing','native_listing_result_identity_parity',key,compareListingIdentity(row));
   add('listing','native_listing_selector_integrity',key,compareListingSelectors(row));
   add('listing','native_listing_page_delta',key,compareListingNativePage(row));
   add('listing','native_listing_pagination_parity',key,compareListingPagination(row));
   await writeFile(process.env.MAD4B_FIXTURE_SEMANTIC_EVIDENCE_FILE,JSON.stringify({captured_at:new Date().toISOString(),checks,component_instances:{
    contract:'mad4b.presentation-component-observation.v1',complete:false,total:0,instances:[],
    context:{viewport:{width:1280,height:720},language:'en-US',phase:'initial_observation'},
    listing_results:{...listing,settled:true,initial:true,lazy:{pending:0,complete:true}}
   }}));
  }
  console.log(JSON.stringify({mode:mode||'baseline',state,missing,extra,count:'passed',identity:'passed'}));
 }
 assert.deepEqual(errors,[]);
 console.log('NATIVE_PAGE_DELTA_E2E: PASS exact, omitted, substituted, reordered and later loop transformation');
}finally{await browser.close();}
