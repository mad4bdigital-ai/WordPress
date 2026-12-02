/** Delayed real native response and superseding user interaction, isolated fixture only. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {installFilterEventObserver,collectFilterEvents,filterGenerationStatus,filterCoverageStatus,filterEventStatus} from './filter-event-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const origin='https://fixture.example.test',browser=await chromium.launch({headless:true});
let release=()=>{};
try{
 const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false});
 await context.routeWebSocket('**/*',s=>s.close());
 let seen=0,received,firstServed=false,aborted=0;
 const held=new Promise(r=>release=r),first=new Promise(r=>received=r);
 await context.route('**/*',async route=>{
  const r=route.request(),u=new URL(r.url());
  if(u.origin!==origin)return route.abort();
  if(['GET','HEAD'].includes(r.method()))return route.continue();
  const f=new URLSearchParams(r.postData()??'');
  if(r.method()!=='POST'||r.resourceType()!=='xhr'||u.pathname!=='/wp-admin/admin-ajax.php'||
     f.getAll('action').length!==1||f.get('action')!=='jet_smart_filters'||
     f.getAll('provider').length!==1||f.get('provider')!=='jet-engine/p1-listing')return route.abort();
  if(++seen===1){
   const response=await route.fetch({maxRedirects:0});
   const json=await response.json();
   firstServed=response.status()===200&&json.pagination?.found_posts===0;
   received();
   await held;
   // The original browser request is now cancelled. Delivering its delayed
   // response cannot establish a second DOM update.
   try{await route.fulfill({response});}catch{}
   return;
  }
  return route.continue();
 });
 await context.addInitScript(installFilterEventObserver);
 const page=await context.newPage();
 page.on('requestfailed',r=>{if(r.method()==='POST'&&r.failure()?.errorText==='net::ERR_ABORTED')aborted++;});
 await page.goto(origin+'/p1-native-listing/');
 await page.waitForFunction(()=>window.__mad4bFilterEventObserver?.().initialized);
 const input=page.locator('input.jet-search-filter__input'),submit=page.locator('.jet-search-filter__submit');
 await input.fill('NoMatchingFixture999');await submit.click();
 await Promise.race([first,new Promise((_,r)=>setTimeout(()=>r(Error('first response timeout')),10000))]);
 assert(firstServed);
 await input.fill('Alpha');await submit.click();
 await page.waitForFunction(()=>{const e=window.__mad4bFilterEventObserver?.();return e?.completed===1&&e.pending===0;});
 release();
 await page.waitForTimeout(500);
 const events=await page.evaluate(collectFilterEvents);
 assert.equal(seen,2);assert.equal(aborted,1);assert.equal(events.cancelled,1);
 assert.equal(events.completed,1);assert.equal(events.events,4);assert.equal(events.pending,0);
 assert.equal(events.ambiguous,0);assert.equal(events.generation.stale,0);
 assert.equal(filterEventStatus(events),'passed');assert.equal(filterGenerationStatus(events),'passed');
 assert.equal(filterCoverageStatus(events),'unknown');
 assert.equal(await page.locator('.jet-listing-grid__items > .jet-listing-grid__item').count(),2);
 console.log('NATIVE_FILTER_CANCELLATION_E2E: PASS real delayed zero response, native abort, newer response ownership, no pending lifecycle');
}finally{release();await browser.close();}
