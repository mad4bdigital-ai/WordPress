'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const quoteJs = fs.readFileSync(
  path.join(root, 'legacy-mu-tree/shared-product-core/assets/presentation-fluent-quote-v1.js'),
  'utf8'
);
const projPhp = fs.readFileSync(
  path.join(root, 'modules/compat/local-presentation-fluent-projection-v1.php'),
  'utf8'
);
const unifiedJs = fs.readFileSync(
  path.join(root, 'modules/presentation/assets/unified-date-v0.4.8.js'),
  'utf8'
);

assert.match(projPhp, /'sourceContextEndpoint'\s*=>\s*rest_url\('shared-product\/v1\/tour-form-source-context'\)/);
assert.match(unifiedJs, /mad4b-rate-query-results-updated/);
assert.match(quoteJs, /function readLiveRateQueryState\(/);
assert.match(quoteJs, /function resolveAllowedRateIds\(/);
assert.match(quoteJs, /mad4b-rate-query-results-updated/);
assert.match(quoteJs, /no_matching_rates/);

const start = quoteJs.indexOf(' function readLiveRateQueryState(){');
const end = quoteJs.indexOf(' // Server source context is date-scoped and nonfinancial.', start);
assert.ok(start > 0 && end > start, 'Helper slice not found');

let mockRegion = null;
const ctx = {
  rateCardSelector: '#tour_rates_accordion, #tour_rates',
  asRateId: v => (/^[1-9][0-9]{0,11}$/.test(String(v ?? '')) ? Number(v) : null),
  document: { querySelector: () => mockRegion },
};
const api = vm.runInNewContext(
  quoteJs.slice(start, end) + '\n({readLiveRateQueryState, resolveAllowedRateIds})',
  ctx
);

// Case 1: Explicit 0-result / "No data was found" in #tour_rates_accordion
mockRegion = {
  textContent: 'No data was found',
  querySelectorAll: () => [],
  querySelector: sel => (sel.includes('jet-listing-not-found') ? {} : null),
};
let q = api.readLiveRateQueryState();
assert.deepEqual(JSON.parse(JSON.stringify(q)), { present: true, hydrated: true, noData: true, ids: [] });
let allowed = api.resolveAllowedRateIds({ sourceContext: null }, 'existing_rates', q);
assert.equal(allowed.size, 0, '0-result query must allow zero rates');

// Case 2: Filtered subset [60901] out of static [60900, 60901]
mockRegion = {
  textContent: 'Gold',
  querySelectorAll: () => [{ dataset: { rateActions: '60901' } }],
  querySelector: () => null,
};
q = api.readLiveRateQueryState();
assert.deepEqual(JSON.parse(JSON.stringify(q)), { present: true, hydrated: true, noData: false, ids: [60901] });
allowed = api.resolveAllowedRateIds(
  { sourceContext: { source: 'rate', eligible_rate_ids: [60900, 60901] } },
  'existing_rates',
  q
);
assert.deepEqual([...allowed], ['60901'], 'Intersection must restrict to live query result');

// Case 3: Unhydrated lazy placeholder must not be misread as 0 results
mockRegion = {
  textContent: '',
  querySelectorAll: () => [],
  querySelector: sel => (sel.includes('jet-listing-grid--lazy-load') ? {} : null),
};
q = api.readLiveRateQueryState();
assert.deepEqual(JSON.parse(JSON.stringify(q)), { present: true, hydrated: false, noData: false, ids: null });
allowed = api.resolveAllowedRateIds({ sourceContext: null }, 'existing_rates', q);
assert.equal(allowed, null, 'Unhydrated lazy placeholder falls back cleanly');

console.log('PASS_FORM6_QUERY_RATE_SYNC=4');
