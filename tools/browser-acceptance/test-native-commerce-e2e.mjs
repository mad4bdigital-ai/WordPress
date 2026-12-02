/** Synthetic products, real WooCommerce/WPML/WCML and native currency switch. */
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile} from 'node:fs/promises';
if(process.env.MAD4B_ISOLATED_NATIVE_FIXTURE!=='1')throw Error('isolated_fixture_required');
const require=createRequire(process.env.MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE||import.meta.url);
const {chromium}=require('playwright');
const seed=JSON.parse(await readFile(process.env.MAD4B_FIXTURE_COMMERCE_MANIFEST,'utf8'));
const origin='https://fixture.example.test';
const browser=await chromium.launch({headless:true});
try{
 const digests=new Set();
 const languages=process.env.MAD4B_FIXTURE_LANGUAGE?[process.env.MAD4B_FIXTURE_LANGUAGE]:['en','es'];
 for(const lang of languages){
  assert(['en','es'].includes(lang));
  const context=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,viewport:{width:1200,height:900}});
  await context.routeWebSocket('**/*',s=>s.close());
  await context.route('**/*',route=>{
   const r=route.request(),u=new URL(r.url());
   if(u.origin!==origin)return route.abort();
   if(['GET','HEAD'].includes(r.method()))return ['image','font','media'].includes(r.resourceType())?route.abort():route.continue();
   const f=new URLSearchParams(r.postData()??'');
   if(r.method()==='POST'&&r.resourceType()==='fetch'&&u.pathname==='/wp-admin/admin-ajax.php'&&f.getAll('action').length===1&&f.get('action')==='wcml_switch_currency'&&Object.hasOwn(seed.prices,f.get('currency')))return route.continue();
   return route.abort();
  });
  const page=await context.newPage(),url=seed.urls[lang];
  assert.equal(new URL(url).origin,origin);
  page.setDefaultTimeout(8000);
  await page.goto(url,{waitUntil:'domcontentloaded'});
  for(const [currency,price] of Object.entries(seed.prices)){
   const switched=await page.evaluate(async ({currency,lang})=>{
    const r=await fetch('/wp-admin/admin-ajax.php',{method:'POST',body:new URLSearchParams({action:'wcml_switch_currency',currency,force_switch:'1',params:'lang='+lang})});
    return {status:r.status,success:(await r.json()).success};
   },{currency,lang});
   assert.deepEqual(switched,{status:200,success:true});
   const res=await page.goto(url,{waitUntil:'domcontentloaded'});
   assert.equal(res.status(),200);
   const state=JSON.parse(Buffer.from(res.headers()['x-fixture-commerce'],'base64').toString());
   console.log(JSON.stringify({lang,currency,actual:state.currency,provider:state.native_currency,price:state.price,translated:state.translated_id,id:state.id}));
   assert.equal(state.language,lang);assert.equal(state.default_language,'en');
   assert.equal(state.currency,currency);assert.equal(state.native_currency,currency);
   assert.equal(Number(state.price),price);
   assert.equal(state.id,seed.products[lang]);assert.equal(Number(state.translated_id),state.id);
   assert(!digests.has(state.digest));digests.add(state.digest);
   const visible=await page.locator('.wp-block-woocommerce-product-price').first().innerText();
   assert.equal(Number(visible.replace(/[^0-9.,]/g,'').replace(/,/g,'')),price);
  }
  await context.close();
 }
 assert.equal(digests.size,languages.length*4);
 console.log('NATIVE_COMMERCE_E2E: PASS '+digests.size+' language/currency contexts');
}finally{await browser.close();}
