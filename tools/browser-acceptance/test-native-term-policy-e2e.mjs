/** Real native term policy rendering on an isolated fixture. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile,writeFile} from 'node:fs/promises';
import {collectListingResults,compareListingResult,compareListingIdentity,compareListingPolicy,compareListingPagination} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const {chromium}=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url)('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_TERM_MANIFEST,'utf8'));
const url=new URL(seed.url);
assert.equal(url.origin,'https://fixture.example.test');assert.equal(url.pathname,'/p1-native-term-policy/');
const browser=await chromium.launch({headless:true});
try{
 for(const mode of ['normal','outside','provider','loop']){
  const ctx=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,viewport:{width:1280,height:720},extraHTTPHeaders:{'X-MAD4B-Isolated-Term-Policy':mode}});
  await ctx.routeWebSocket('**/*',s=>s.close());
  await ctx.route('**/*',route=>{const r=route.request();return new URL(r.url()).origin===url.origin&&['GET','HEAD'].includes(r.method())?route.continue():route.abort();});
  const page=await ctx.newPage();
  assert.equal((await page.goto(url.href,{waitUntil:'domcontentloaded'})).status(),200);
  const listing=await page.evaluate(collectListingResults),row=listing.groups[0];
  const items=await page.locator('.jet-listing-grid__items > .jet-listing-grid__item').evaluateAll(ns=>ns.map(n=>({id:Number(n.getAttribute('data-post-id')),kind:n.getAttribute('data-mad4b-listing-identity-kind'),bound:n.getAttribute('data-mad4b-listing-term-policy-bound')})));
  const verdict=compareListingPolicy(row,'term_scope');
  console.log(JSON.stringify({mode,items,verdict,row}));
  assert.equal(listing.groups.length,1);assert.equal(row.query_id,seed.query);
  assert.equal(compareListingResult(row),'passed');assert.equal(compareListingIdentity(row),'passed');
  const expected=mode==='outside'?[seed.terms.a,seed.terms.disabled]:['provider','loop'].includes(mode)?[seed.terms.b,seed.terms.a]:[seed.terms.a,seed.terms.b];
  assert.deepEqual(items.map(x=>x.id),expected);
  assert(items.every(x=>x.kind==='term'));
  assert.equal(verdict,mode==='normal'?'passed':mode==='outside'?'failed':mode==='provider'?'not_observed':'unknown');
  if(['normal','outside'].includes(mode))assert(items.every(x=>x.bound==='1'));
  else assert(items.every(x=>x.bound===null));
  if(mode==='normal'&&process.env.MAD4B_FIXTURE_TERM_EVIDENCE_FILE){
   const checks=[],component='query:'+row.query_id+':grid:'+row.ordinal;
   const add=(channel,kind,component,status)=>checks.push({page:url.href,device:'viewport-1280x720',channel,kind,component,status});
   add('observer','page_probe_complete','page','passed');
   for(const [kind,status] of [['native_listing_loop_count_parity',compareListingResult(row)],['native_listing_result_identity_parity',compareListingIdentity(row)],['native_listing_pagination_parity',compareListingPagination(row)],['native_listing_policy_term_scope',verdict]])
    if(!['not_observed','not_applicable'].includes(status))add('listing',kind,component,status);
   await writeFile(process.env.MAD4B_FIXTURE_TERM_EVIDENCE_FILE,JSON.stringify({captured_at:new Date().toISOString(),checks,component_instances:{
    contract:'mad4b.presentation-component-observation.v1',complete:false,total:0,instances:[],context:{viewport:{width:1280,height:720},language:'en-US',phase:'initial_observation'},
    listing_results:{...listing,settled:true,initial:true,lazy:{pending:0,complete:true}}
   }}));
  }
  await ctx.close();
 }
 console.log('NATIVE_TERM_POLICY_E2E: PASS native eligibility and typed DOM evidence');
}finally{await browser.close();}
