'use strict';

const assert = require('node:assert/strict');
const {EventEmitter} = require('node:events');
const {buildImagePlan, deferImages, inspectFold} = require('../tools/fold-image-diagnostic');

const url = name => 'https://example.test/uploads/' + name;
const hero = url('hero.webp');
const below = url('below.webp');
const previouslyVisible = url('previously-visible.webp');
const protectedInCandidate = url('protected-in-candidate.webp');
const unknown = url('unknown.webp');
const font = url('headline.woff2');
const preload = url('preloaded.webp');
const native = {
 lcpUrl: hero,
 positions: [[below, 'below'], [previouslyVisible, 'protected'], [font, 'below'],
  [protectedInCandidate, 'below'], [preload, 'below'], [hero, 'below']],
};
const candidate = {
 lcpUrl: hero,
 lcpEndMs: 8180.3,
 positions: [[below, 'below'], [previouslyVisible, 'below'], [unknown, 'below'], [font, 'below'],
  [protectedInCandidate, 'protected'], [preload, 'below'], [hero, 'below']],
 overlap: [below, previouslyVisible, protectedInCandidate, unknown, font, preload, hero].map(image => ({
  url: image, initiator: image === preload ? 'link' : 'css', encodedBytes: 100,
 })),
};
const kinds = new Map(candidate.overlap.map(row => [row.url, row.url === font ? 'font' : 'image']));
assert.deepEqual(buildImagePlan(native, candidate, kinds), {hero, images: [below], fallbackMs: 8181});
assert.equal(buildImagePlan(native, {...candidate, lcpUrl: url('other.webp')}, kinds), null);
assert.equal(buildImagePlan(native, candidate, new Map()), null);

async function checkRouting(releaseFromViewport=false) {
 const page = new EventEmitter();
 page.exposeBinding = async (name, listener) => {
  assert.equal(name, '__mad4bReleaseFoldImages');
  page.releaseFromViewport = listener;
 };
 page.addInitScript = async callback => assert.equal(typeof callback, 'function');
 page.route = async (matches, handler) => {
  assert(matches(new URL(below)));
  assert(!matches(new URL(hero)));
  page.handle = handler;
 };
 const metrics = await deferImages(page, {hero, images: [below]});
 const requests = [];
 const route = type => ({
  request: () => ({resourceType: () => type}),
  continue: () => { requests.push(type); },
 });
 const imageRequest = page.handle(route('image'));
 await page.handle(route('font'));
 assert.deepEqual(requests, ['font']);
 page.emit('requestfinished', {url: () => url('other.webp')});
 assert.deepEqual(requests, ['font']);
 if (releaseFromViewport) page.releaseFromViewport();
 else page.emit('requestfinished', {url: () => hero});
 await imageRequest;
 assert.deepEqual(requests, ['font', 'image']);
 assert(metrics.maxWaitMs < 4500);
}

async function checkBrowser() {
 if (process.env.MAD4B_FOLD_CHROMIUM_FIXTURE !== '1') return;
 const {chromium} = require('playwright');
 const browser = await chromium.launch({args: ['--no-sandbox', '--disable-dev-shm-usage']});
 try {
  const page = await browser.newPage({viewport: {width: 768, height: 900}});
  await page.route('**/*', route => route.abort());
  await page.setContent(`<style>
   h1 { background-image: url('${hero}'); font-family: Arial; }
   .shared { background-image: url('${url('shared.webp')}'); height:30px }
   footer { margin-top:1550px; background-image: url('${url('footer.webp')}'); height:200px }
   footer::before { content:''; background-image:url('${url('pseudo.webp')}'); }
   aside { display:none; background-image:url('${url('hidden.webp')}'); }
  </style><h1>Visible headline</h1><div class="shared"></div><div class="visible-mixed" style="height:15px"></div><aside></aside>
  <footer><div class="shared"></div>Footer
   <div class="jet-listing-grid__item" style="visibility:hidden">
    <style>
     .owned-card {background-image:url('${url('owned.webp')}');height:80px}
     .mixed-card, .visible-mixed {background-image:url('${url('mixed.webp')}')}
     .owned-card {background-image:none!important}
    </style>
    <div class="owned-card mixed-card"></div>
   </div>
  </footer>`, {waitUntil:'domcontentloaded'});
  const audit = await page.evaluate(inspectFold);
  const regions = Object.fromEntries(audit.positions);
  assert.equal(regions[hero], 'protected');
  assert.equal(regions[url('shared.webp')], 'protected');
  assert.equal(regions[url('hidden.webp')], 'protected');
  assert.equal(regions[url('pseudo.webp')], 'protected');
  assert.equal(regions[url('footer.webp')], 'below');
  assert.equal(regions[url('owned.webp')], 'below');
  assert.equal(regions[url('mixed.webp')], 'protected');
  const headline = audit.text.find(row => row.content === 'Visible headline');
  assert(headline?.font.includes('Arial') && headline.ready === true);
  assert(!audit.text.some(row => row.content === 'Footer'));
  console.log('PASS Chromium viewpoint classification and visible typography');
 } finally {
  await browser.close();
 }
}

checkRouting().then(()=>checkRouting(true)).then(checkBrowser).then(()=>console.log('PASS fold images protect visible assets, unclassified assets, and fonts'))
 .catch(error=>{console.error(error);process.exitCode=1});
