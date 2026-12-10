import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {observePublicationVisibility} from './publication-visibility.mjs';
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const url='https://fixture.example.test/tours/jsf/jet-engine:archive/tax/destinations:cairo/';
const oracle={contract:'dfsb.browser-publication-oracle.v1',url,signature:'tours|en|destinations=cairo',language:'en',content_digest:'a'.repeat(64),heading:'Cairo tours',segments:['Local history and culture'],authorizing:false};
const browser=await chromium.launch({headless:true});
try{
 for(const width of [1280,400]){
  const ctx=await browser.newContext({viewport:{width,height:900},serviceWorkers:'block'});
  await ctx.route('**/*',r=>r.request().url()===url?r.fulfill({status:200,contentType:'text/html',body:'<!doctype html><html lang="en"><style>@media(max-width:600px){.intro{display:none}}</style><div class="elementor-widget"><h1>Cairo tours</h1></div><div class="elementor-widget intro"><p>Local history and culture</p></div><div class="elementor-widget" style="opacity:0">Local history and culture</div></html>'}):r.abort());
  const p=await ctx.newPage();await p.goto(url);
  const result=await observePublicationVisibility(p,oracle,url);
  assert.equal(result.status,width===1280?'passed':'failed');
  assert.equal(result.certifies_publication,false);
  console.log(JSON.stringify({width,status:result.status,matched:result.segments_matched}));
  await ctx.close();
 }
}finally{await browser.close();}
