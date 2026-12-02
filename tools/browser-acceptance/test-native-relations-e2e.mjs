/** Verify actual native relation query and adapter in WordPress frontend context. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile} from 'node:fs/promises';
import {collectListingResults,compareListingResult,compareListingIdentity} from './listing-result-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_RELATION_MANIFEST,'utf8'));
assert.equal(seed.children.length,2);
const origin='https://fixture.example.test';
const browser=await chromium.launch({headless:true});
try{
 const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false});
 await context.routeWebSocket('**/*',s=>s.close());
 await context.route('**/*',route=>{
  const r=route.request();
  return new URL(r.url()).origin===origin&&['GET','HEAD'].includes(r.method())?route.continue():route.abort();
 });
 const page=await context.newPage(),errors=[];
 page.on('pageerror',e=>errors.push(e.name));
 for(const [path,expected,state] of [['related',seed.children,'AVAILABLE'],['unrelated',[],'RELATION_EMPTY']]){
  const res=await page.goto(origin+'/p1-'+path+'/',{waitUntil:'domcontentloaded'});
  assert.equal(res.status(),200);
  assert.equal(res.headers()['x-fixture-relation-state'],state);
  assert.equal(Number(res.headers()['x-fixture-relation-count']),expected.length);
  const result=await page.evaluate(collectListingResults);
  assert.equal(result.groups.length,1);
  const row=result.groups[0];
  assert.equal(row.query_id,seed.query);assert.equal(row.result_count,expected.length);
  assert.equal(row.empty_marker,expected.length===0);
  assert.equal(compareListingResult(row),'passed');assert.equal(compareListingIdentity(row),'passed');
  const ids=await page.locator('.jet-listing-grid__items > .jet-listing-grid__item').evaluateAll(nodes=>nodes.map(n=>Number(n.getAttribute('data-post-id'))));
  assert.deepEqual(ids,expected);
  const selector=await page.locator('.jet-listing-grid__items').evaluate(n=>({
   state:n.getAttribute('data-mad4b-query-selector-state'),families:n.getAttribute('data-mad4b-query-selector-families'),
   checked:n.getAttribute('data-mad4b-query-selector-checked'),mismatches:n.getAttribute('data-mad4b-query-selector-mismatches')
  }));
  if(expected.length)assert.deepEqual(selector,{state:'selectors_match',families:'relation_query',checked:'2',mismatches:'0'});
  else assert.equal(selector.state,null);
  console.log(JSON.stringify({path,state,count:ids.length,query:row.query_id}));
 }
 const fault=await page.goto(origin+'/p1-related/?fixture_relation_fault=1',{waitUntil:'domcontentloaded'});
 assert.equal(fault.status(),200);
 const row=(await page.evaluate(collectListingResults)).groups[0];
 assert.equal(compareListingResult(row),'passed');assert.equal(compareListingIdentity(row),'passed');
 const bad=await page.locator('.jet-listing-grid__items').evaluate(n=>({
  state:n.getAttribute('data-mad4b-query-selector-state'),families:n.getAttribute('data-mad4b-query-selector-families'),
  checked:n.getAttribute('data-mad4b-query-selector-checked'),mismatches:n.getAttribute('data-mad4b-query-selector-mismatches')
 }));
 assert.deepEqual(bad,{state:'selector_mismatch',families:'relation_query',checked:'2',mismatches:'1'});
 console.log('NATIVE_RELATION_PREDICATE: PASS unrelated member detected despite same count and identity parity');
 assert.deepEqual(errors,[]);
 console.log('NATIVE_RELATIONS_E2E: PASS native relation readback, same query different current object, exact rendered IDs and legitimate empty relation');
}finally{await browser.close();}
