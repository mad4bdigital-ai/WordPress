'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../legacy-mu-tree/assets/mad4b-destination-first-root-expanded.js'), 'utf8');
const list = (...names) => {
    const values = new Set(names);
    return {contains: n => values.has(n), add: n => values.add(n), remove: n => values.delete(n)};
};
const selector = '.jet-checkboxes-list[data-query-var="destinations"][data-filter-id]';
const filters = [], frames = [], listeners = {}, nativeListeners = {};
let observer;
const document = {
    body: {classList: list('post-type-archive-tours-and-activities')},
    readyState: 'complete',
    querySelectorAll: () => filters,
    addEventListener: (name, fn) => { listeners[name] = fn; }
};
const window = {
    mad4bDestinationExpansion: {continentIds: [1, 2, 3]},
    requestAnimationFrame: fn => frames.push(fn),
    addEventListener: () => {},
    JetSmartFilters: {events: {subscribe: (name, fn) => { nativeListeners[name] = fn; }}}
};
function filter() {
    const tree = {classList: list('jet-list-tree', 'jet-list-collapsible'), children: []};
    const f = {tree, querySelector: () => ({children: [tree]})};
    filters.push(f);
    return f;
}
function branch(f, id, collapsed = true, direct = true) {
    const content = {classList: list('jet-list-tree__children')};
    const row = {
        classList: list('jet-list-tree__parent'), nextElementSibling: content, clicks: 0,
        querySelector: () => ({value: id}),
        closest: s => s === selector ? f : s === '.jet-list-tree__parent' ? row : null,
        click() {
            row.clicks++;
            listeners.click({target: row});
            if (row.classList.contains('jet-list-toggle-collapsed')) {
                row.classList.remove('jet-list-toggle-collapsed');
                content.classList.remove('jet-list-content-collapsed');
            } else {
                row.classList.add('jet-list-toggle-collapsed');
                content.classList.add('jet-list-content-collapsed');
            }
        }
    };
    if (collapsed) { row.classList.add('jet-list-toggle-collapsed'); content.classList.add('jet-list-content-collapsed'); }
    if (direct) f.tree.children.push(row, content);
    return row;
}
function flush() { while (frames.length) frames.shift()(); }
function change(row) { observer([{type:'attributes', target:row}]); flush(); }
const f = filter();
const africa = branch(f, 1), asia = branch(f, 2), country = branch(f, 55), nested = branch(f, 3, true, false);
const selected = branch(f, 3, false);
vm.runInNewContext(source, {window, document, MutationObserver: class {constructor(fn) {observer = fn;} observe() {}}});
flush();
assert.equal(africa.clicks, 1); assert.equal(asia.clicks, 1);
assert.equal(country.clicks, 0); assert.equal(nested.clicks, 0); assert.equal(selected.clicks, 0);
console.log('PASS all typed roots; non-continent and nested branches untouched');
africa.click(); change(africa);
assert.equal(africa.clicks, 2); assert(africa.classList.contains('jet-list-toggle-collapsed'));
selected.click(); change(selected);
assert.equal(selected.clicks, 1); assert(selected.classList.contains('jet-list-toggle-collapsed'));
console.log('PASS manual collapse including initially open native selection');
const fresh = filter(), deferred = branch(fresh, 1, false);
observer([{type:'childList',target:document.body,addedNodes:[fresh],removedNodes:[]}]); flush();
assert.equal(deferred.clicks, 0);
deferred.classList.add('jet-list-toggle-collapsed'); deferred.nextElementSibling.classList.add('jet-list-content-collapsed');
change(deferred); assert.equal(deferred.clicks, 1);
nativeListeners['ajaxFilters/updated'](); flush(); assert.equal(deferred.clicks, 1);
console.log('PASS AJAX replacement, deferred native initialization and idempotence');
vm.runInNewContext(source, {window, document, MutationObserver: class {constructor(){throw Error('duplicate binding');}}});
console.log('PASS singleton runtime');
