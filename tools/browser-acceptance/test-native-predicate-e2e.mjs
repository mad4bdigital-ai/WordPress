/** Native filter negative cases with correct count, public type and inclusion. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile} from 'node:fs/promises';
import {installFilterEventObserver,collectFilterEvents} from './filter-event-observation.mjs';
import {collectListingResults,compareListingIdentity,compareListingResult,compareListingSelectors,compareListingNativePage} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_COMPOSITE_MANIFEST,'utf8'));
const origin='https://fixture.example.test',browser=await chromium.launch({headless:true});
try{
 for(const fault of ['taxonomy','meta']){
  const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false});
  await context.routeWebSocket('**/*',s=>s.close());
  let inject=fault==='taxonomy';
  await context.route('**/*',route=>{
   const r=route.request(),u=new URL(r.url());
   if(u.origin!==origin)return route.abort();
   if(['GET','HEAD'].includes(r.method()))return route.continue();
   const f=new URLSearchParams(r.postData()??'');
   if(r.method()!=='POST'||r.resourceType()!=='xhr'||u.pathname!=='/wp-admin/admin-ajax.php'||
      f.getAll('action').length!==1||f.get('action')!=='jet_smart_filters'||
      f.getAll('provider').length!==1||f.get('provider')!=='jet-engine/p1-primary')return route.abort();
   if(inject)u.searchParams.set('fixture_predicate_fault',fault);
   return route.continue({url:u.href});
  });
  await context.addInitScript(installFilterEventObserver);
  const page=await context.newPage();
  await page.goto(origin+'/p1-composite-filters/',{waitUntil:'domcontentloaded'});
  await page.waitForFunction(()=>window.__mad4bFilterEventObserver?.().initialized);
  const waitCycle=n=>page.waitForFunction(n=>{const e=window.__mad4bFilterEventObserver?.();return e?.completed===n&&!e.pending;},n);
  await page.locator('label:has(input.jet-checkboxes-list__input[aria-label="Fixture Parent"])').click();
  await waitCycle(1);
  if(fault==='meta'){
   inject=true;
   await page.locator('input.jet-range__inputs__min').fill('20');
   await page.locator('input.jet-range__inputs__min').press('Tab');
   await waitCycle(2);
  }
  const obs=await page.evaluate(collectListingResults);
  assert.equal(obs.groups[0].query_id,seed.primary_query);
  assert.equal(compareListingResult(obs.groups[0]),'passed');
  assert.equal(compareListingIdentity(obs.groups[0]),'passed');
  assert.equal(compareListingSelectors(obs.groups[0]),'failed');
  assert.equal(compareListingNativePage(obs.groups[0]),'unknown');
  const p=await page.locator('#p1-primary .jet-listing-grid__items').evaluate(n=>({
   state:n.getAttribute('data-mad4b-query-selector-state'),families:(n.getAttribute('data-mad4b-query-selector-families')??'').split(','),
   checked:Number(n.getAttribute('data-mad4b-query-selector-checked')),mismatches:Number(n.getAttribute('data-mad4b-query-selector-mismatches')),
   ids:[...n.querySelectorAll(':scope > .jet-listing-grid__item')].map(x=>Number(x.getAttribute('data-post-id')))
  }));
  assert.equal(p.state,'selector_mismatch');assert.equal(p.checked,2);assert.equal(p.mismatches,1);
  assert(p.families.includes('tax_query'));
  if(fault==='meta')assert(p.families.includes('meta_query'));
  assert.deepEqual(p.ids,fault==='taxonomy'?[seed.posts[3],seed.posts[1]]:[seed.posts[0],seed.posts[2]]);
  console.log(JSON.stringify({fault,count:'passed',identity:'passed',selectors:p.state,checked:p.checked,mismatches:p.mismatches}));
  await context.close();
 }
 console.log('NATIVE_PREDICATE_E2E: PASS hierarchical taxonomy and numeric-range violations');
}finally{await browser.close();}
