import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {captureNavigationHTML,observeRawHTML} from './raw-html-observation.mjs';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const origin='https://fixture.example.test',url=origin+'/native-field-fixture/';
const browser=await chromium.launch({headless:true});
async function visit(){
 const ctx=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block'});
 try{
  await ctx.routeWebSocket('**/*',s=>s.close());
  await ctx.route('**/*',async r=>new URL(r.request().url()).origin===origin&&['GET','HEAD'].includes(r.request().method())?r.continue():r.abort());
  const page=await ctx.newPage();
  const response=await page.goto(url,{waitUntil:'domcontentloaded'});
  const capture=await captureNavigationHTML(response,url);
  const data=await observeRawHTML(page,capture);
  assert.equal(response.status(),200);assert(data.available&&data.complete);
  assert.equal(data.freshness_source.state,'present');
  assert.deepEqual(data.freshness_source,data.freshness_dom);
  return {cache:await response.headerValue('x-fixture-cache'),sha:data.response_sha256,
    started:data.freshness_source.evidence.request_started_ms,rendered:data.freshness_source.evidence.rendered_ms};
 }finally{await ctx.close();}
}
try{
 const initial=await visit();
 assert.equal(initial.cache,'MISS');
 const barrier=Date.now();
 const cached=await visit();
 assert.equal(cached.cache,'HIT');
 assert.equal(cached.sha,initial.sha);
 assert(cached.started<=barrier,'cached request started before barrier');
 // Wait only for the disposable fixture cache TTL; no live purge is claimed.
 await new Promise(r=>setTimeout(r,5000));
 const fresh=await visit();
 assert.equal(fresh.cache,'EXPIRED');
 assert(fresh.started>barrier&&fresh.sha!==initial.sha);
 console.log(JSON.stringify({state:'PASS',initial:initial.cache,cached:cached.cache,fresh:fresh.cache,
  stale_source_detected:true,fresh_source_detected:true,actual_origin_purge_tested:false}));
}finally{await browser.close();}
