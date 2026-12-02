/** Only isolated synthetic providers; reviewed fixture payloads are recorded
 * in memory during a separate reference run, never from the production page. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile} from 'node:fs/promises';
import {qualifyDiagnosticOperations} from './diagnostic-operation-qualification.mjs';
import {createDiagnosticPostPolicy,diagnosticPostDigest,forwardDiagnosticPost} from './diagnostic-post-policy.mjs';
import {installDirectListingTransportObserver,collectDirectListingTransport,directListingTransportStatus} from './direct-listing-transport-observation.mjs';
import {installFilterEventObserver,collectFilterEvents,filterGenerationStatus} from './filter-event-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const {chromium}=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url)('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_DIRECT_MANIFEST,'utf8'));
const origin='https://fixture.example.test',browser=await chromium.launch({headless:true});
try{
 for(const kind of ['jetengine_listing_load_more','jetsmartfilters_render']){
  const direct=kind==='jetengine_listing_load_more';
  const url=direct?seed.direct_url:origin+'/p1-native-listing/';
  assert.equal(new URL(url).origin,origin);
  const operations=[];
  const inventory=process.env.MAD4B_FIXTURE_AJAX_INVENTORY?JSON.parse(await readFile(process.env.MAD4B_FIXTURE_AJAX_INVENTORY,'utf8')):null;
  for(const phase of ['reference','reviewed']){
   const ctx=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,viewport:{width:1200,height:900}});
   await ctx.routeWebSocket('**/*',s=>s.close());
   await ctx.addInitScript(installDirectListingTransportObserver);
   await ctx.addInitScript(installFilterEventObserver);
   let grant=phase==='reviewed'?{contract:'mad4b.diagnostic-read-post.v1',page:url,expires_at:Date.now()+60000,operations}:undefined;
   if(grant&&inventory){
    const hook='wp_ajax_nopriv_'+(direct?'jet_engine_ajax':'jet_smart_filters');
    const dispatchObservations=direct&&process.env.MAD4B_FIXTURE_DISPATCH_RECEIPT?[JSON.parse(await readFile(process.env.MAD4B_FIXTURE_DISPATCH_RECEIPT,'utf8'))]:[];
    const row=inventory.operations.find(r=>r.hook===hook)??dispatchObservations[0]?.operation;
    const review={contract:'mad4b.diagnostic-operation-review.v1',page:url,expires_at:grant.expires_at,review_digest:operations[0].review_digest,
     operations:operations.map(op=>({...op,callback_digest:row?.callback_digest??'0'.repeat(64),read_only_reviewed:true}))};
    const qualified=qualifyDiagnosticOperations({page:url,inventory,review,dispatchObservations});
    if(direct&&!row){
     assert.equal(qualified.grant,null);assert.equal(qualified.decisions[0].state,'REGISTRATION_NOT_OBSERVED');
     console.log('NATIVE_QUALIFICATION: conditional JetEngine registration not inferred');
    }else{
     assert(qualified.complete);grant=qualified.grant;
     if(direct&&dispatchObservations.length)assert.equal(qualified.decisions[0].state,'CONDITIONAL_REVIEW_MATCHED');
     console.log('NATIVE_QUALIFICATION: actual callback inventory matches isolated review '+kind);
    }
   }
   const policy=createDiagnosticPostPolicy({target:url,grant});
   const page=await ctx.newPage(),admitted=[],denied=[];
   await ctx.route('**/*',async route=>{
    const r=route.request(),u=new URL(r.url()),body=r.postData()??'';
    if(u.origin!==origin)return route.abort();
    if(['GET','HEAD'].includes(r.method()))return route.continue();
    const f=new URLSearchParams(body);
    const one=(k,v)=>f.getAll(k).length===1&&f.get(k)===v;
    if(phase==='reference'){
     // Existing isolated native fixture contract. Not a production grant issuer.
     const exact=r.method()==='POST'&&r.resourceType()==='xhr'&&r.frame()===page.mainFrame()&&
       (direct?(u.href===url||u.href===url+'?nocache=1')&&one('action','jet_engine_ajax')&&one('handler','listing_load_more')&&
        one('page_settings[page]','2')&&one('query[custom_query_id]',String(seed.query))&&
        one('page_settings[queried_id]',seed.direct_page+'|WP_Post')&&one('page_settings[element_id]','ab11112'):
        u.pathname==='/wp-admin/admin-ajax.php'&&one('action','jet_smart_filters')&&one('provider','jet-engine/p1-listing'));
     if(!exact)return route.abort();
     operations.push({kind,url:u.href,body_sha256:diagnosticPostDigest(body),review_digest:diagnosticPostDigest('isolated reviewed native fixture '+kind),uses:1});
     return route.continue();
    }
    const decision=policy.admit({url:u.href,method:r.method(),resourceType:r.resourceType(),mainFrame:r.frame()===page.mainFrame(),
     body,headers:await r.allHeaders(),redirected:!!r.redirectedFrom()});
    if(!decision.allow){denied.push(decision.reason);return route.abort('blockedbyclient');}
    admitted.push(decision.kind);return forwardDiagnosticPost(route);
   });
   assert.equal((await page.goto(url,{waitUntil:'load'})).status(),200);
   if(direct){
    await page.waitForFunction(()=>window.__mad4bDirectListingTransport?.().attached&&window.JetEngine?.initDone);
    await page.getByText('More native results',{exact:true}).click();
    await page.waitForFunction(()=>window.__mad4bDirectListingTransport?.().verified===1,undefined,{timeout:10000});
    assert.equal(directListingTransportStatus(await page.evaluate(collectDirectListingTransport)),'passed');
    assert.equal(await page.locator('.jet-listing-grid__items > .jet-listing-grid__item').count(),4);
   }else{
    await page.waitForFunction(()=>window.__mad4bFilterEventObserver?.().initialized);
    await page.locator('input.jet-search-filter__input').fill('Alpha');
    await page.locator('.jet-search-filter__submit').click();
    await page.waitForFunction(()=>window.__mad4bFilterEventObserver?.().completed===1,undefined,{timeout:10000});
    assert.equal(filterGenerationStatus(await page.evaluate(collectFilterEvents)),'passed');
   }
   if(phase==='reference')assert.equal(operations.length,1);
   else{
    assert.deepEqual(admitted,[kind]);
    // An unrelated write-shaped POST is blocked locally and never sent.
    await page.evaluate(async()=>{try{await window.jQuery.ajax({url:'/wp-admin/admin-ajax.php',type:'POST',data:{action:'fixture_unreviewed_write'}});}catch{}});
    assert(denied.includes('post_scope_not_granted'));
    console.log('NATIVE_DIAGNOSTIC_POST: PASS '+kind+' exact reviewed request and denied unknown action');
   }
   await ctx.close();
  }
 }
}finally{await browser.close();}
