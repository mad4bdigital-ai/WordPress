/** Actual hierarchical taxonomy, numeric range and separate listing providers. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile} from 'node:fs/promises';
import {installFilterEventObserver,collectFilterEvents,filterGenerationStatus,filterCoverageStatus,filterListingStatus} from './filter-event-observation.mjs';
import {collectListingResults} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_COMPOSITE_MANIFEST,'utf8'));
assert.equal(seed.posts.length,5);assert.notEqual(seed.primary_query,seed.secondary_query);
const origin='https://fixture.example.test',url=origin+'/p1-composite-filters/';
const browser=await chromium.launch({headless:true});
try{
 const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,viewport:{width:1200,height:900}});
 await context.routeWebSocket('**/*',s=>s.close());
 const requests=[],responses=[],errors=[];
 let holdSecondary=false,secondaryReceived,releaseSecondary;
 const received=new Promise(r=>secondaryReceived=r),held=new Promise(r=>releaseSecondary=r);
 await context.route('**/*',async route=>{
  const r=route.request(),u=new URL(r.url());
  if(u.origin!==origin)return route.abort();
  if(['GET','HEAD'].includes(r.method()))return route.continue();
  const f=new URLSearchParams(r.postData()??'');
  if(r.method()==='POST'&&r.resourceType()==='xhr'&&u.pathname==='/wp-admin/admin-ajax.php'&&
     f.getAll('action').length===1&&f.get('action')==='jet_smart_filters'&&f.getAll('provider').length===1&&
     ['jet-engine/p1-primary','jet-engine/p1-secondary'].includes(f.get('provider'))){
   requests.push({provider:f.get('provider'),page:Number(f.get('paged')??1),keys:[...f.keys()].filter(k=>k.startsWith('query['))});
   if(holdSecondary&&f.get('provider')==='jet-engine/p1-secondary'){
    holdSecondary=false;
    const response=await route.fetch({maxRedirects:0});
    secondaryReceived(response.status());
    await held;
    return route.fulfill({response});
   }
   return route.continue();
  }
  return route.abort();
 });
 await context.addInitScript(installFilterEventObserver);
 const page=await context.newPage();
 page.on('pageerror',e=>errors.push(e.name));
 page.on('response',r=>{if(r.request().method()==='POST')responses.push(r.status());});
 assert.equal((await page.goto(url,{waitUntil:'domcontentloaded'})).status(),200);
 await page.waitForFunction(()=>window.__mad4bFilterEventObserver?.().initialized);
 const reversed=[...seed.posts].reverse();
 const tax=page.locator('label:has(input.jet-checkboxes-list__input[aria-label="Fixture Parent"])');
 const more=page.getByText('More primary results',{exact:true});
 const predicate=()=>page.locator('#p1-primary .jet-listing-grid__items').evaluate(n=>({
  state:n.getAttribute('data-mad4b-query-selector-state'),families:(n.getAttribute('data-mad4b-query-selector-families')??'').split(','),
  checked:Number(n.getAttribute('data-mad4b-query-selector-checked')),mismatches:Number(n.getAttribute('data-mad4b-query-selector-mismatches'))
 }));
 async function checkPredicate(count,families){
  const p=await predicate();assert.equal(p.state,'selectors_match');assert.equal(p.checked,count);assert.equal(p.mismatches,0);
  for(const f of families)assert(p.families.includes(f));
 }
 const min=page.locator('input.jet-range__inputs__min'),max=page.locator('input.jet-range__inputs__max');
 const search=page.locator('input.jet-search-filter__input'),submit=page.locator('.jet-search-filter__submit');
 async function waitCycle(n){await page.waitForFunction(n=>{const e=window.__mad4bFilterEventObserver?.();return e?.completed===n&&!e.pending;},n);}
 async function snapshot(label,primary,secondary,cycles,coverage){
  const actual=await page.locator('.jet-listing-grid__items').evaluateAll(nodes=>nodes.map(n=>({
   query:Number(n.getAttribute('data-query-id')),ids:[...n.querySelectorAll(':scope > .jet-listing-grid__item')].map(x=>Number(x.getAttribute('data-post-id')))
  })));
  assert.deepEqual(actual,[{query:seed.primary_query,ids:primary},{query:seed.secondary_query,ids:secondary}]);
  const observation=await page.evaluate(collectListingResults);
  assert.equal(observation.groups.length,2);
  for(const g of observation.groups){
   assert.equal(g.query_id,g.marker_query_id);
   assert(g.page_context.batches.every(b=>b.identity_mismatch_count===0&&b.identity_qualified_count===b.result_count&&b.loop_count===b.result_count));
  }
  const e=await page.evaluate(collectFilterEvents);
  assert.equal(e.completed,cycles);
  assert.equal(filterGenerationStatus(e),cycles?'passed':'not_observed');
  assert.equal(filterListingStatus(e),cycles?'passed':'not_observed');
  assert.equal(filterCoverageStatus(e),coverage);
  console.log(JSON.stringify({label,primary:primary.length,secondary:secondary.length,cycles,coverage}));
  return e;
 }
 await snapshot('initial',seed.posts.slice(0,2),reversed,0,'not_observed');
 await tax.click();await waitCycle(1);
 await snapshot('parent-inherits-child',seed.posts.slice(0,2),reversed,1,'unknown');
 await checkPredicate(2,['tax_query']);
 await more.click();await waitCycle(2);
 await snapshot('parent-append',seed.posts.slice(0,3),reversed,2,'passed');
 await min.fill('20');await min.press('Tab');await waitCycle(3);
 await snapshot('taxonomy-and-minimum',seed.posts.slice(1,3),reversed,3,'passed');
 await checkPredicate(2,['tax_query','meta_query']);
 await max.fill('30');await max.press('Tab');await waitCycle(4);
 await snapshot('taxonomy-and-bounded-range',seed.posts.slice(1,3),reversed,4,'passed');
 await checkPredicate(2,['tax_query','meta_query']);
 await search.fill('NoMatchingFixture999');await submit.click();await waitCycle(5);
 const final=await snapshot('independent-provider-empty',seed.posts.slice(1,3),[],5,'passed');
 assert.deepEqual(final.coverage.groups,[{state:'covered',pages:1,observed_pages:1},{state:'empty',pages:0,observed_pages:0}]);
 assert.deepEqual(requests.map(r=>[r.provider,r.page]),[
  ['jet-engine/p1-primary',1],['jet-engine/p1-primary',2],['jet-engine/p1-primary',1],['jet-engine/p1-primary',1],['jet-engine/p1-secondary',1]
 ]);
 assert(requests[0].keys.includes('query[_tax_query_category]'));
 for(const r of requests.slice(2,4)){
  assert(r.keys.includes('query[_tax_query_category]'));assert(r.keys.includes('query[_meta_query_fixture_cost|range]'));
 }
 assert.deepEqual(requests[4].keys,['query[__s_query|search]']);
 assert.deepEqual(responses,Array(5).fill(200));assert.deepEqual(errors,[]);
 // Hold an actual secondary response while changing the primary range.
 // Separate provider regions must settle independently despite overlap.
 holdSecondary=true;
 await search.fill('');await submit.click();
 try{
  const status=await Promise.race([received,new Promise((_,reject)=>setTimeout(()=>reject(Error('secondary response timeout')),10000))]);
  assert.equal(status,200);
  await min.fill('30');await min.press('Tab');
  await page.waitForFunction(()=>{const e=window.__mad4bFilterEventObserver?.();return e?.completed===6&&e.pending===1;});
  const pending=await page.evaluate(collectFilterEvents);
  assert.equal(pending.ambiguous,0);assert.equal(filterGenerationStatus(pending),'unknown');
  assert.deepEqual(await page.locator('#p1-primary .jet-listing-grid__item').evaluateAll(nodes=>nodes.map(n=>Number(n.getAttribute('data-post-id')))),seed.posts.slice(2,3));
 }finally{releaseSecondary();}
 await waitCycle(7);
 const concurrent=await snapshot('concurrent-provider-isolation',seed.posts.slice(2,3),reversed,7,'passed');
 assert.equal(concurrent.cancelled,0);assert.equal(concurrent.ambiguous,0);
 assert.deepEqual(requests.slice(5).map(r=>r.provider),['jet-engine/p1-secondary','jet-engine/p1-primary']);
 assert.deepEqual(responses,Array(7).fill(200));assert.deepEqual(errors,[]);
 console.log('NATIVE_COMPOSITE_FILTER_E2E: PASS parent inheritance, append, numeric intersection, concurrent provider isolation, empty scope and exact result IDs');
}finally{await browser.close();}
