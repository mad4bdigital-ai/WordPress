import assert from 'node:assert/strict';
import {diagnosticAccumulator,resourceComponent} from './runtime-diagnostics.mjs';
const a=diagnosticAccumulator('https://example.com/','viewport-427x952');a.add('devtools','FutureIssue','widget');a.add('devtools','FutureIssue','widget');a.add('devtools','FutureIssue','widget','passed');assert.equal(a.packet().checks.length,1);assert.equal(a.packet().checks[0].occurrences,2);assert.equal(a.packet().checks[0].status,'failed');assert.equal(resourceComponent('https://example.com/wp-content/plugins/jet-engine/a.js?secret=abc'),'plugins:jet-engine');assert(!resourceComponent('https://example.com/file?secret=abc').includes('abc'));console.log('PASS runtime diagnostics normalization and deduplication');

import {compareCarouselContract} from './runtime-diagnostics.mjs';
const expected=[{id:'one',enabled:true,delay:5000},{id:'two',enabled:false,delay:3000}];
assert.deepEqual(compareCarouselContract(expected,[{id:'one',enabled:false,delay:3000},{id:'two',enabled:false,delay:3000}]).map(x=>x.status),['failed','passed']);
assert.deepEqual(compareCarouselContract(expected,[{id:'one',enabled:true,delay:3000}]).map(x=>x.status),['passed','failed']);
assert.deepEqual(compareCarouselContract(expected,[]),[]);
console.log('PASS carousel expected configuration parity and missing evidence');
