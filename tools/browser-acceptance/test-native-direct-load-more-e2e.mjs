/** Direct native JetEngine loading; fixture-only HTTP admission. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile,writeFile} from 'node:fs/promises';
import {collectListingResults,compareListingFragments,compareListingFragmentSemantics,compareListingResult,compareListingIdentity,compareListingSelectors,compareListingNativePage,compareListingPagination,compareListingPolicy} from './listing-result-observation.mjs';
import {installDirectListingTransportObserver,collectDirectListingTransport,directListingTransportStatus,directListingCoverageStatus,directListingPolicyCoverageStatus} from './direct-listing-transport-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const {chromium}=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url)('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_DIRECT_MANIFEST,'utf8'));
const url=new URL(seed.direct_url);
assert.equal(url.origin,'https://fixture.example.test');
assert.equal(url.pathname,'/p1-direct-load-more/');
const policy=process.env.MAD4B_FIXTURE_FILTER_POLICY==='1';
const browser=await chromium.launch({headless:true});
try{
 for(const mode of ['normal','predicate','stale']){
  const fault=mode==='predicate';let priorResponse=null;
  const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,...(policy?{extraHTTPHeaders:{'X-MAD4B-Isolated-Filter-Policy':'observe'}}:{})});
  await context.routeWebSocket('**/*',s=>s.close());
  const requests=[],errors=[];
  await context.route('**/*',async route=>{
   const r=route.request(),u=new URL(r.url());
   if(u.origin!==url.origin)return route.abort();
   if(['GET','HEAD'].includes(r.method()))return route.continue();
   const f=new URLSearchParams(r.postData()??'');
   const exactly=(key,value)=>f.getAll(key).length===1&&f.get(key)===String(value);
   if(r.method()!=='POST'||r.resourceType()!=='xhr'||u.pathname!==url.pathname||
    !exactly('action','jet_engine_ajax')||!exactly('handler','listing_load_more')||
    !exactly('query[custom_query_id]',seed.query)||!exactly('page_settings[queried_id]',seed.direct_page+'|WP_Post')||!exactly('page_settings[element_id]','ab11112')||
    !['2','3'].includes(f.get('page_settings[page]'))||f.getAll('page_settings[page]').length!==1)return route.abort();
   requests.push(Number(f.get('page_settings[page]')));
   if(fault&&requests.length===1)u.searchParams.set('fixture_direct_fault','1');
   if(mode==='stale'){
    // Fault injection only: replay the previous genuine native response
    // on the next request. The native client consumes a normal HTTP 200.
    if(requests.length===1){
     const response=await route.fetch({maxRedirects:0});priorResponse=await response.json();
     return route.fulfill({response,json:priorResponse});
    }
    return route.fulfill({status:200,json:priorResponse});
   }
   return route.continue({url:u.href});
  });
  await context.addInitScript(installDirectListingTransportObserver);
  const page=await context.newPage();page.setDefaultTimeout(12000);
  page.on('pageerror',e=>errors.push(e.name));
  assert.equal((await page.goto(url.href,{waitUntil:'domcontentloaded'})).status(),200);
  const items=page.locator('.jet-listing-grid__items > .jet-listing-grid__item');
  const fields=['data-mad4b-listing-fragment','data-mad4b-listing-item-page','data-mad4b-listing-item-query',
   'data-mad4b-listing-fragment-pages','data-mad4b-listing-semantic-bound','data-mad4b-fragment-query-count',
   'data-mad4b-fragment-selector-state','data-mad4b-fragment-selector-families','data-mad4b-fragment-selector-checked',
   'data-mad4b-fragment-selector-mismatches','data-mad4b-fragment-delta-state','data-mad4b-fragment-delta-missing',
   'data-mad4b-fragment-delta-extra','data-post-id','data-mad4b-listing-expected-object','data-mad4b-listing-identity-kind'];
  const read=()=>items.evaluateAll((ns,fs)=>ns.map(n=>fs.map(f=>n.getAttribute(f))),fields);
  let previous=await read();assert.equal(previous.length,2);
  for(const [pageNo,total] of [[2,4],[3,mode==='stale'?6:5]]){
   const pending=page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname===url.pathname);
   await page.getByText('More native results',{exact:true}).click();
   const res=await pending;assert.equal(res.status(),200);
   const body=await res.json();assert.equal(body.success,true);assert.equal(typeof body.data.html,'string');
   await page.waitForFunction(n=>document.querySelectorAll('.jet-listing-grid__items > .jet-listing-grid__item').length===n,total);
   const actual=await read();
   assert.deepEqual(actual.slice(0,previous.length),previous);
   const receipt=await page.evaluate(({html,fields})=>{
    const t=document.createElement('template');t.innerHTML=html;
    return [...t.content.querySelectorAll('.jet-listing-grid__item')].map(n=>fields.map(f=>n.getAttribute(f)));
   },{html:body.data.html,fields});
   assert.deepEqual(actual.slice(previous.length),receipt);
   previous=actual;
   const transport=await page.evaluate(collectDirectListingTransport);
   console.log('TRANSPORT',JSON.stringify(transport));
   if(mode==='stale'&&pageNo===3){
    assert.equal(transport.stale,1);assert.equal(transport.verified,1);assert.equal(transport.pending,0);
    assert.equal(directListingTransportStatus(transport),'failed');assert.equal(directListingCoverageStatus(transport),'failed');
    if(policy)assert.equal(directListingPolicyCoverageStatus(transport),'failed');
    console.log('DIRECT_STALE_SUCCESS: PASS HTTP 200 replay detected');continue;
   }
   assert.equal(directListingTransportStatus(transport),'passed');
   assert.equal(directListingCoverageStatus(transport),pageNo===3?'passed':'unknown');
   if(policy)assert.equal(directListingPolicyCoverageStatus(transport),pageNo===3&&!fault?'passed':'unknown');
   const row=(await page.evaluate(collectListingResults)).groups[0];
   assert.equal(compareListingFragments(row),'passed');
   assert.equal(compareListingFragmentSemantics(row),fault?'failed':'passed');
   const g=row.fragment_context.groups.at(-1);
   assert.equal(g.page,pageNo);assert.equal(g.semantic.bound_items,g.result_count);
   assert.equal(g.semantic.selector.mismatches,fault&&pageNo===2?1:0);
   console.log(JSON.stringify({fault,page:pageNo,results:g.result_count,structural:'passed',semantic:compareListingFragmentSemantics(row)}));
   if(mode==='normal'&&pageNo===3&&process.env.MAD4B_FIXTURE_DIRECT_EVIDENCE_FILE){
    const listing=await page.evaluate(collectListingResults),checks=[];
    const add=(channel,kind,component,status)=>checks.push({page:url.href,device:'viewport-1280x720',channel,kind,component,status});
    add('observer','page_probe_complete','page','passed');
    add('listing','native_direct_transport_generation','page',directListingTransportStatus(transport));
    add('listing','native_direct_transport_coverage','page',directListingCoverageStatus(transport));
    if(policy)add('listing','native_direct_policy_coverage','page',directListingPolicyCoverageStatus(transport));
    for(const r of listing.groups){
     const key='query:'+r.query_id+':grid:'+r.ordinal;
     for(const policyKey of ['post_scope','term_scope','transformation']){
      const status=compareListingPolicy(r,policyKey);
      if(status!=='not_observed')add('listing','native_listing_policy_'+policyKey,key,status);
     }
     for(const [kind,status] of [
      ['native_listing_loop_count_parity',compareListingResult(r)],
      ['native_listing_result_identity_parity',compareListingIdentity(r)],
      ['native_listing_pagination_parity',compareListingPagination(r,false)],
      ['native_listing_fragment_integrity',compareListingFragments(r)],
      ['native_listing_fragment_semantic_integrity',compareListingFragmentSemantics(r)],
      ['native_listing_selector_integrity',compareListingSelectors(r)],
      ['native_listing_page_delta',compareListingNativePage(r)]
     ])if(!['not_observed','not_applicable'].includes(status))add('listing',kind,key,status);
    }
    await writeFile(process.env.MAD4B_FIXTURE_DIRECT_EVIDENCE_FILE,JSON.stringify({captured_at:new Date().toISOString(),checks,component_instances:{
     contract:'mad4b.presentation-component-observation.v1',complete:false,total:0,instances:[],
     context:{viewport:{width:1280,height:720},language:'en-US',phase:'initial_observation'},
     direct_listing_transport:transport,listing_results:{...listing,settled:true,initial:false,lazy:{pending:0,complete:true}}
    }}));
   }
  }
  assert.deepEqual(requests,[2,3]);assert.deepEqual(errors,[]);
  if(mode==='normal'){
   const second=items.nth(2);
   await second.evaluate(n=>n.removeAttribute('data-mad4b-listing-semantic-bound'));
   if(policy)assert.equal(directListingPolicyCoverageStatus(await page.evaluate(collectDirectListingTransport)),'unknown');
   assert.equal(compareListingFragmentSemantics((await page.evaluate(collectListingResults)).groups[0]),'unknown');
   assert.equal(directListingTransportStatus(await page.evaluate(collectDirectListingTransport)),'unknown');
   await second.evaluate(n=>n.setAttribute('data-mad4b-listing-semantic-bound','1'));
   await second.evaluate(n=>n.setAttribute('data-mad4b-fragment-selector-mismatches','1'));
   assert.equal(compareListingFragmentSemantics((await page.evaluate(collectListingResults)).groups[0]),'unknown');
   assert.equal(directListingTransportStatus(await page.evaluate(collectDirectListingTransport)),'unknown');
  }
  await context.close();
 }
 console.log('DIRECT_NATIVE_LOAD_MORE_E2E: PASS actual response/DOM, local semantic fault and marker conflict');
}finally{await browser.close();}
