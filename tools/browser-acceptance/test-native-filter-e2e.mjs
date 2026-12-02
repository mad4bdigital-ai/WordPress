/** Real-provider fixture acceptance. Not an authorization to probe live sites. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile,writeFile} from 'node:fs/promises';
import {installFilterEventObserver,collectFilterEvents,filterGenerationStatus,filterCoverageStatus,filterSemanticCoverageStatus,filterPolicyCoverageStatus,filterEventStatus,filterDomStatus,filterListingStatus} from './filter-event-observation.mjs';
import {collectListingResults,compareListingResult,compareListingIdentity,compareListingPagination,compareListingSelectors,compareListingNativePage,compareListingPolicy} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_SEED_MANIFEST,'utf8'));
assert.equal(seed.posts.length,5);
const origin='https://fixture.example.test',url=origin+'/p1-native-listing/';
const policy=process.env.MAD4B_FIXTURE_FILTER_POLICY==='1';
const browser=await chromium.launch({headless:true});
try{
 const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,viewport:{width:1200,height:900},...(policy?{extraHTTPHeaders:{'X-MAD4B-Isolated-Filter-Policy':'observe'}}:{})});
 await context.routeWebSocket('**/*',s=>s.close());
 const requests=[],responses=[],errors=[];
 await context.route('**/*',async route=>{
  const r=route.request(),u=new URL(r.url());
  if(u.origin!==origin)return route.abort('blockedbyclient');
  if(['GET','HEAD'].includes(r.method()))return route.continue();
  const fields=new URLSearchParams(r.postData()??'');
  if(r.method()==='POST'&&r.resourceType()==='xhr'&&u.pathname==='/wp-admin/admin-ajax.php'&&
     fields.getAll('action').length===1&&fields.get('action')==='jet_smart_filters'&&
     fields.getAll('provider').length===1&&fields.get('provider')==='jet-engine/p1-listing'){
   requests.push(Number(fields.get('paged')??1));return route.continue();
  }
  return route.abort('blockedbyclient');
 });
 await context.addInitScript(installFilterEventObserver);
 const page=await context.newPage();
 page.on('pageerror',e=>errors.push(e.name));
 page.on('response',r=>{if(r.request().method()==='POST')responses.push(r.status());});
 const response=await page.goto(url,{waitUntil:'domcontentloaded'});
 assert.equal(response.status(),200);
 await page.waitForFunction(()=>window.__mad4bFilterEventObserver?.().initialized);
 async function snapshot(label,count,pages,cycles,coverage){
  const result=await page.evaluate(collectListingResults);
  const events=await page.evaluate(collectFilterEvents);
  assert.equal(result.groups.length,1);
  const group=result.groups[0];
  assert.equal(group.query_id,seed.query);
  assert.equal(group.result_count,count);
  assert.deepEqual(group.page_context.item_pages,pages);
  assert(group.page_context.batches.every(b=>b.identity_mismatch_count===0&&b.identity_qualified_count===b.result_count&&b.loop_count===b.result_count));
  const ids=await page.locator('.jet-listing-grid__items > .jet-listing-grid__item').evaluateAll(nodes=>nodes.map(n=>Number(n.getAttribute('data-post-id'))));
  assert.deepEqual(ids,seed.posts.slice(0,count));
  assert.equal(events.completed,cycles);
  assert.equal(filterGenerationStatus(events),cycles?'passed':'not_observed');
  assert.equal(filterCoverageStatus(events),coverage);
  if(policy)assert.equal(filterPolicyCoverageStatus(events),cycles?(count===0?'not_applicable':coverage):'not_observed');
  console.log(JSON.stringify({label,count,pages,completed:cycles,generation:filterGenerationStatus(events),coverage}));
  return group;
 }
 async function waitCycle(n){await page.waitForFunction(n=>{const e=window.__mad4bFilterEventObserver?.();return e?.completed===n&&!e.pending;},n);}
 const initial=await snapshot('initial',2,[1],0,'not_observed');
 assert.equal(compareListingResult(initial),'passed');assert.equal(compareListingIdentity(initial),'passed');
 await page.locator('input.jet-search-filter__input').fill('Alpha');
 await page.locator('.jet-search-filter__submit').click();await waitCycle(1);
 await snapshot('filter-replace',2,[1],1,'unknown');
 const more=page.getByText('More fixture results',{exact:true});
 await more.click();await waitCycle(2);await snapshot('append-2',4,[1,2],2,'unknown');
 await more.click();await waitCycle(3);await snapshot('append-3',5,[1,2,3],3,'passed');
 assert.deepEqual(requests,[1,2,3]);assert.deepEqual(responses,[200,200,200]);assert.deepEqual(errors,[]);
 async function saveEvidence(path){
 if(!path)return;
 const events=await page.evaluate(collectFilterEvents),listing=await page.evaluate(collectListingResults);
  const checks=[];
  const add=(channel,kind,component,status)=>checks.push({page:url,device:'viewport-1200x900',channel,kind,component,status});
  add('observer','page_probe_complete','page','passed');
  add('filter','native_filter_event_sequence','page',filterEventStatus(events));
  add('filter','native_filter_dom_transition','page',filterDomStatus(events));
  add('filter','native_filter_listing_binding','page',filterListingStatus(events));
  add('filter','native_filter_generation_binding','page',filterGenerationStatus(events));
  add('filter','native_filter_page_coverage','page',filterCoverageStatus(events));
  const policyStatus=filterPolicyCoverageStatus(events);
  if(!['not_observed','not_applicable'].includes(policyStatus))add('filter','native_filter_policy_coverage','page',policyStatus);
  const semantic=filterSemanticCoverageStatus(events);
  if(!['not_observed','not_applicable'].includes(semantic))add('filter','native_filter_semantic_coverage','page',semantic);
  for(const row of listing.groups){
   const key='query:'+row.query_id+':grid:'+row.ordinal;
   add('listing','native_listing_loop_count_parity',key,compareListingResult(row));
   add('listing','native_listing_result_identity_parity',key,compareListingIdentity(row));
   add('listing','native_listing_pagination_parity',key,compareListingPagination(row,false));
   for(const keyName of ['post_scope','term_scope','transformation']){
    const status=compareListingPolicy(row,keyName);
    if(status!=='not_observed')add('listing','native_listing_policy_'+keyName,key,status);
   }
   for(const [kind,status] of [['native_listing_selector_integrity',compareListingSelectors(row)],['native_listing_page_delta',compareListingNativePage(row)]]){
    if(status!=='not_observed')add('listing',kind,key,status);
   }
  }
  // Evidence scope is deliberately limited to filter/listing; no claim of
  // complete component inventory or full presentation certification.
  const packet={captured_at:new Date().toISOString(),checks,component_instances:{
   contract:'mad4b.presentation-component-observation.v1',complete:false,total:0,instances:[],
   context:{viewport:{width:1200,height:900},language:'en-US',phase:'post_interaction_observation'},
   filter_events:events,listing_results:{...listing,settled:true,initial:false,lazy:{pending:0,complete:true}}
  }};
  await writeFile(path,JSON.stringify(packet));
 }

 assert.equal(filterSemanticCoverageStatus(await page.evaluate(collectFilterEvents)),'passed');
 await saveEvidence(process.env.MAD4B_FIXTURE_EVIDENCE_FILE);
 const capturedSecond=Math.floor(Date.now()/1000);
 // A late change to an earlier batch's semantic binding or identity invalidates coverage.
 const lastItem=page.locator('.jet-listing-grid__items > .jet-listing-grid__item').last();
 await lastItem.evaluate(n=>n.setAttribute('data-mad4b-listing-semantic-bound','0'));
 if(policy)assert.equal(filterPolicyCoverageStatus(await page.evaluate(collectFilterEvents)),'unknown');
 assert.equal(filterSemanticCoverageStatus(await page.evaluate(collectFilterEvents)),'unknown');
 await lastItem.evaluate(n=>n.setAttribute('data-mad4b-listing-semantic-bound','1'));
 assert.equal(filterSemanticCoverageStatus(await page.evaluate(collectFilterEvents)),'passed');
 await lastItem.evaluate(n=>n.setAttribute('data-mad4b-listing-identity-kind','term'));
 assert.equal(filterSemanticCoverageStatus(await page.evaluate(collectFilterEvents)),'unknown');
 await lastItem.evaluate(n=>n.setAttribute('data-mad4b-listing-identity-kind','post'));
 assert.equal(filterSemanticCoverageStatus(await page.evaluate(collectFilterEvents)),'passed');
 // Observer must invalidate a later DOM removal without changing native code.
 await page.locator('.jet-listing-grid__items > .jet-listing-grid__item').last().evaluate(n=>n.remove());
 assert.equal(filterCoverageStatus(await page.evaluate(collectFilterEvents)),'unknown');
 assert.equal(filterSemanticCoverageStatus(await page.evaluate(collectFilterEvents)),'unknown');
 await page.locator('input.jet-search-filter__input').fill('NoMatchingFixture999');
 await page.locator('.jet-search-filter__submit').click();await waitCycle(4);
 const empty=await snapshot('empty',0,[],4,'passed');
 assert.equal(empty.empty_marker,true);assert.equal(empty.query_count,0);
 assert.deepEqual((await page.evaluate(collectFilterEvents)).coverage.groups,[{state:'empty',pages:0,observed_pages:0}]);
 assert.equal(await more.isVisible(),false);
 assert.equal(filterSemanticCoverageStatus(await page.evaluate(collectFilterEvents)),'not_applicable');
 // The storage contract rejects contradictory observations within the same second.
 if(process.env.MAD4B_FIXTURE_EVIDENCE_FILE&&process.env.MAD4B_FIXTURE_EMPTY_EVIDENCE_FILE){
  const until=(capturedSecond+1)*1000-Date.now();if(until>0)await new Promise(resolve=>setTimeout(resolve,until+10));
 }
 await saveEvidence(process.env.MAD4B_FIXTURE_EMPTY_EVIDENCE_FILE);
 await page.locator('input.jet-search-filter__input').fill('');
 await page.locator('.jet-search-filter__submit').click();await waitCycle(5);
 await snapshot('reset',2,[1],5,'unknown');
 await more.click();await waitCycle(6);await snapshot('reset-append-2',4,[1,2],6,'unknown');
 await more.click();await waitCycle(7);await snapshot('reset-append-3',5,[1,2,3],7,'passed');
 assert.deepEqual(requests,[1,2,3,1,1,2,3]);assert.deepEqual(responses,Array(7).fill(200));assert.deepEqual(errors,[]);
 console.log('NATIVE_FILTER_E2E: PASS initial, replacement, append, generation, final short page, exact public IDs, mutation, empty and reset');
}finally{await browser.close();}
