import assert from 'node:assert/strict';
import {diagnosticAccumulator,resourceComponent} from './runtime-diagnostics.mjs';
const a=diagnosticAccumulator('https://example.com/','viewport-427x952');a.add('devtools','FutureIssue','widget');a.add('devtools','FutureIssue','widget');a.add('devtools','FutureIssue','widget','passed');assert.equal(a.packet().checks.length,1);assert.equal(a.packet().checks[0].occurrences,2);assert.equal(a.packet().checks[0].status,'failed');assert.equal(resourceComponent('https://example.com/wp-content/plugins/jet-engine/a.js?secret=abc'),'plugins:jet-engine');assert(!resourceComponent('https://example.com/file?secret=abc').includes('abc'));console.log('PASS runtime diagnostics normalization and deduplication');

import {compareCarouselContract} from './runtime-diagnostics.mjs';
const expected=[{id:'one',enabled:true,delay:5000},{id:'two',enabled:false,delay:3000}];
assert.deepEqual(compareCarouselContract(expected,[{id:'one',enabled:false,delay:3000},{id:'two',enabled:false,delay:3000}]).map(x=>x.status),['failed','passed']);
assert.deepEqual(compareCarouselContract(expected,[{id:'one',enabled:true,delay:3000}]).map(x=>x.status),['passed','failed']);
assert.deepEqual(compareCarouselContract(expected,[]),[]);
console.log('PASS carousel expected configuration parity and missing evidence');

import {compareLayoutContract} from './runtime-diagnostics.mjs';
const baseline=[{id:'a',visible:true,gap:16,overlap:false},{id:'b',visible:false}];
assert.deepEqual(compareLayoutContract(baseline,[{id:'a',visible:true,gap:100,overlap:true},{id:'b',visible:true}]).map(x=>x.status),['passed','failed','failed','failed']);
assert.deepEqual(compareLayoutContract(baseline,[]),[]);
assert.deepEqual(compareLayoutContract(baseline,[{id:'a',visible:true,gap:20,overlap:false}]).map(x=>x.status),['passed','passed','passed']);
console.log('PASS source-backed layout comparison, missing and intended differences');

import {compareInteractionContract} from './runtime-diagnostics.mjs';
assert.deepEqual(compareInteractionContract([{id:'a',kind:'tab',status:'passed'},{id:'b',kind:'accordion',status:'failed'}],[{id:'a',kind:'tab',status:'failed'},{id:'b',kind:'accordion',status:'passed'}]),[{component:'a',kind:'tab_runtime_regression',status:'failed'}]);
assert.deepEqual(compareInteractionContract([{id:'a',kind:'tab',status:'passed'}],[{id:'a',kind:'tab',status:'unknown'}]),[]);
console.log('PASS source-backed interaction regression and uncertain evidence');
