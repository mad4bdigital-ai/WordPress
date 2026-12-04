'use strict';

// Executed in the browser after the complete stylesheet is applied.
function inspectFold() {
 const positions = new Map();
 const text = [];
 const height = window.innerHeight;

 function record(url, region) {
  if (!url) return;
  try {
   const parsed = new URL(url, document.baseURI);
   if (!['http:', 'https:'].includes(parsed.protocol)) return;
   parsed.hash = '';
   const previous = positions.get(parsed.href);
   positions.set(parsed.href, previous && previous !== region ? 'protected' : region);
  } catch {}
 }

 function inspectStyle(style, region) {
  for (const value of [style.backgroundImage, style.content, style.borderImageSource,
   style.listStyleImage, style.maskImage]) {
   for (const match of (value || '').matchAll(/url\(\s*(?:"([^"]+)"|'([^']+)'|([^)\s]+))\s*\)/g)) {
    record(match[1] || match[2] || match[3], region);
   }
  }
 }

 const protectedContainers = new WeakSet();
 for (const element of document.querySelectorAll('*')) {
  const style = getComputedStyle(element);
  if (['fixed', 'sticky'].includes(style.position) || protectedContainers.has(element.parentElement)) {
   protectedContainers.add(element);
  }
  const box = element.getBoundingClientRect();
  const visible = box.width > 0 && box.height > 0 && style.visibility === 'visible' && style.opacity !== '0';
  const region = visible && box.top >= height && !protectedContainers.has(element) ? 'below' : 'protected';
  inspectStyle(style, region);
  for (const pseudo of ['::before', '::after']) {
   // A positioned pseudo-element can paint outside the box of its host.
   inspectStyle(getComputedStyle(element, pseudo), 'protected');
  }
  if (element.tagName === 'IMG') record(element.currentSrc, region);
  // Posters and explicit preloads retain their original loading priority.
  if (element.tagName === 'VIDEO') record(element.poster, 'protected');
  if (element.tagName === 'LINK' && element.relList.contains('preload')) {
   record(element.href, 'protected');
   for (const source of (element.imageSrcset || '').split(',')) {
    record(source.trim().split(/\s+/)[0], 'protected');
   }
  }
  if (text.length >= 64 || !visible || box.top >= height || box.bottom <= 0) continue;
  for (const child of element.childNodes) {
   if (child.nodeType !== Node.TEXT_NODE || !child.textContent.trim()) continue;
   const range = document.createRange();
   range.selectNodeContents(child);
   const line = range.getBoundingClientRect();
   if (line.top >= height || line.bottom <= 0 || line.width <= 0 || line.height <= 0) continue;
   const content = child.textContent.trim().replace(/\s+/g, ' ');
   const font = [style.fontStyle, style.fontWeight, style.fontSize, style.fontFamily].join(' ');
   let ready = null;
   try { ready = document.fonts.check(font, content); } catch {}
   text.push({content, font, fontStretch: style.fontStretch, lineHeight: style.lineHeight, ready, box: [line.x, line.y, line.width, line.height].map(Math.round)});
   if (text.length >= 64) break;
  }
 }
 const lcpUrl = window.__qa?.lcpAsset || '';
 const lcpResource = lcpUrl ? performance.getEntriesByName(lcpUrl, 'resource').at(-1) : null;
 const overlap = lcpResource ? performance.getEntriesByType('resource').filter(entry =>
  entry.name !== lcpUrl && entry.startTime < lcpResource.responseEnd &&
  entry.responseEnd > lcpResource.startTime
 ).map(entry => ({url: entry.name, initiator: entry.initiatorType, encodedBytes: entry.encodedBodySize || 0})) : [];
 return {positions: [...positions], text, lcpUrl, overlap};
}

function buildImagePlan(native, candidate, requestKinds) {
 if (!native?.lcpUrl || native.lcpUrl !== candidate?.lcpUrl) return null;
 const nativePositions = new Map(native.positions);
 const candidatePositions = new Map(candidate.positions);
 const images = new Set();
 for (const {url, initiator, encodedBytes} of candidate.overlap) {
  if (url !== candidate.lcpUrl && initiator === 'css' && encodedBytes > 0 &&
      requestKinds.get(url) === 'image' && nativePositions.get(url) === 'below' &&
      candidatePositions.get(url) === 'below') images.add(url);
 }
 return images.size ? {hero: candidate.lcpUrl, images: [...images]} : null;
}

async function deferImages(page, plan) {
 const metrics = {waited: 0, release: {}, maxWaitMs: 0};
 if (!plan) return metrics;
 const urls = new Set(plan.images);
 let release;
 const ready = new Promise(resolve => { release = resolve; });
 page.on('requestfinished', request => { if (request.url() === plan.hero) release('hero_finished'); });
 page.on('requestfailed', request => { if (request.url() === plan.hero) release('hero_failed'); });
 await page.route(url => urls.has(url.href), async route => {
  if (route.request().resourceType() !== 'image') return route.continue();
  const start = Date.now();
  let timer;
  const reason = await Promise.race([ready, new Promise(resolve => {
   timer = setTimeout(() => resolve('timeout'), 4500);
  })]);
  clearTimeout(timer);
  const waited = Date.now() - start;
  if (waited > 10) {
   metrics.waited++;
   metrics.release[reason] = (metrics.release[reason] || 0) + 1;
   metrics.maxWaitMs = Math.max(metrics.maxWaitMs, waited);
  }
  await route.continue();
 });
 return metrics;
}

function summarize(audit, requestKinds) {
 const groups = new Map();
 for (const row of audit.overlap) {
  const type = requestKinds.get(row.url) || row.initiator || 'unknown';
  const group = groups.get(type) || {requests: 0, encodedBytes: 0};
  group.requests++;
  group.encodedBytes += row.encodedBytes;
  groups.set(type, group);
 }
 return {overlap: Object.fromEntries(groups), textFragments: audit.text.length,
  readyFonts: audit.text.filter(row => row.ready === true).length};
}

module.exports = {inspectFold, buildImagePlan, deferImages, summarize};
