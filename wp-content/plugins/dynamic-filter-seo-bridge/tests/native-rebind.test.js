// Native JSF rebind against server-rendered, initially unmarked .jet-filter nodes.
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../assets/js/jsf-native-rebind.js'),'utf8');
const groups={},nodes=[],callbacks={},timers=[],events=[],calls=[];let now=0,nextTimer=1;const foreign=()=>{};
const html={tagName:'HTML',parentElement:null,children:[]};
const body={tagName:'BODY',parentElement:html,children:[]};html.children.push(body);
function section(){const n={tagName:'SECTION',parentElement:body,children:[]};body.children.push(n);return n;}
const sectionA=section(),sectionB=section();
function el(id,provider,query,parent=sectionA){
 const attrs={};const data={getAttribute:k=>({ 'data-filter-id':String(id),'data-content-provider':provider,'data-query-id':query }[k]??null)};
 const node={nodeType:1,tagName:'DIV',parentElement:parent,children:[],isConnected:true,
  querySelector(sel){return sel==='[data-filter-id][data-content-provider][data-query-id]'?data:null;},
  matches(sel){return sel==='.jet-filter';},getAttribute:k=>attrs[k]??null,
  setAttribute(k,v){attrs[k]=v;},removeAttribute(k){delete attrs[k];},attrs};
 parent.children.push(node);nodes.push(node);return node;
}
function disconnect(node){node.isConnected=false;if(node.parentElement){const a=node.parentElement.children,i=a.indexOf(node);if(i>=0)a.splice(i,1);node.parentElement=null;}}
// Independent copy of the JetSmartFilters public.js path algorithm.
function jsfPath(node){let path='';try{for(;node.parentElement;){const siblings=Array.from(node.parentElement.children).filter(x=>x.tagName===node.tagName);const index=siblings.indexOf(node);path=(index?node.tagName+':nth-of-type('+(index+1)+')':node.tagName)+(path?'>':'')+path;node=node.parentElement;}return 'html > '+path.toLowerCase();}catch(_){return false;}}
function filter(node){const data=node.querySelector('[data-filter-id][data-content-provider][data-query-id]');return {filterId:Number(data.getAttribute('data-filter-id')),path:jsfPath(node),$container:[node],isHierarchy:false,isAdditional:false};}
function group(key){return groups[key]={filters:[],isAjaxLoading:false};}
group('jet-engine/custom_A');group('other-provider/custom_B');
const a=el(5,'jet-engine','custom_A'),b=el(5,'other-provider','custom_B',sectionB),unknown=el(5,'unknown','custom_A');
const channels={existing:[foreign]};
const jsf={filterGroups:groups,events:{channels,subscribe(n,fn){(channels[n]??=[]).push(fn);}},initFilter(wrapper){const node=wrapper&&wrapper.jquery?wrapper[0]:wrapper;calls.push(node);node.setAttribute('jsf-filter','');const data=node.querySelector('[data-filter-id][data-content-provider][data-query-id]');const key=data.getAttribute('data-content-provider')+'/'+data.getAttribute('data-query-id');const handler=function nativeFilterHandler(){};node.handler=handler;channels.existing.push(handler);groups[key].filters.push(filter(node));}};
const window={DFSB_AJAX:{jsfVersion:'3.8.5.1',supportedJsfVersions:['3.8.5.1']},JetSmartFilters:jsf,
 jQuery:n=>({jquery:true,0:n}),setTimeout(fn,delay){const id=nextTimer++;timers.push({id,fn,delay:delay||0});return id;},clearTimeout(){},addEventListener(){}};
const document={readyState:'loading',body:{},addEventListener(n,fn){(callbacks[n]??=[]).push(fn);},querySelectorAll:selector=>selector==='.jet-filter[jsf-filter]'?nodes.filter(n=>n.isConnected&&n.getAttribute('jsf-filter')!==null):nodes.filter(n=>n.isConnected),dispatchEvent(e){events.push(e);}};
vm.runInNewContext(source,{window,document,Date:{now:()=>now},CustomEvent:class{constructor(type,opts){this.type=type;this.detail=opts.detail;}}});
function fire(name,...args){(channels[name]||[]).slice().forEach(fn=>fn(...args));}
function drain(){let guard=0;while(timers.length){if(++guard>100)throw new Error('timer loop');const t=timers.shift();now+=t.delay;t.fn();}}
// Capture native subscriptions before JSF initializes its first server-rendered filters.
callbacks['jet-smart-filters/before-init'][0]();
jsf.initFilter(window.jQuery(a));jsf.initFilter(window.jQuery(b));
assert.equal(a.getAttribute('jsf-filter'),'');assert.equal(b.getAttribute('jsf-filter'),'');
callbacks['jet-smart-filters/inited'][0]();drain();
assert.deepEqual(calls,[a,b]);assert.equal(groups['jet-engine/custom_A'].filters[0].path,jsfPath(a));
assert.equal(channels.existing.length,3);assert.equal(channels.existing[0],foreign);
// Repeated init is idempotent.
callbacks['jet-smart-filters/inited'][0]();fire('ajaxFilters/updated','jet-engine','custom_A');drain();assert.equal(calls.length,2);
// A new server-rendered node has no jsf-filter attribute; loading gates rebind.
const oldAHandler=a.handler;disconnect(a);const a2=el(5,'jet-engine','custom_A');groups['jet-engine/custom_A'].isAjaxLoading=true;fire('ajaxFilters/updated','jet-engine','custom_A');drain();assert.equal(calls.length,2,'loading group is untouched');
groups['jet-engine/custom_A'].isAjaxLoading=false;fire('ajaxFilters/end-loading','jet-engine','custom_A');drain();
assert.equal(calls.length,3,'unmarked replacement initialized');assert.equal(a2.getAttribute('jsf-filter'),'');assert.equal(channels.existing.includes(oldAHandler),false,'initial native listener disposed');assert.equal(channels.existing.length,3);
assert.deepEqual(groups['jet-engine/custom_A'].filters.map(x=>x.$container[0]),[a2]);
// JSF may evict the old group entry before the adapter observes it; listener cleanup and rebind still work.
const oldBHandler=b.handler;disconnect(b);groups['other-provider/custom_B'].filters=[];const b2=el(5,'other-provider','custom_B',sectionB);fire('ajaxFilters/updated','other-provider','custom_B');drain();
assert.equal(calls.length,4,'replacement initialized after native eviction');assert.equal(channels.existing.includes(oldBHandler),false);assert.equal(channels.existing.length,3);
// A second live copy with the same filter ID but a different native CSS path is distinct.
const a3=el(5,'jet-engine','custom_A',sectionB);fire('ajaxFilters/updated','jet-engine','custom_A');drain();
assert.equal(calls.length,5,'second responsive copy initialized');assert.equal(groups['jet-engine/custom_A'].filters.filter(x=>x.$container[0].isConnected).length,2);
// If the provider group disappears, owned listeners are still removed.
const oldA3Handler=a3.handler;disconnect(a3);delete groups['jet-engine/custom_A'];fire('ajaxFilters/updated','jet-engine','custom_A');drain();
assert.equal(channels.existing.includes(oldA3Handler),false,'listener disposed without group');assert.equal(channels.existing.length,3);
// No initialization is attempted until the native group exists again.
const a4=el(5,'jet-engine','custom_A',sectionA);fire('ajaxFilters/updated','jet-engine','custom_A');drain();assert.equal(calls.length,5);
group('jet-engine/custom_A');fire('ajaxFilters/updated','jet-engine','custom_A');drain();assert.equal(calls.length,6);assert.equal(a4.getAttribute('jsf-filter'),'');
// Unknown providers and unsupported JSF versions remain inert.
const a5=el(5,'jet-engine','custom_A',sectionB);window.DFSB_AJAX.jsfVersion='unsupported';fire('ajaxFilters/updated','jet-engine','custom_A');drain();assert.equal(calls.length,6);
console.log('PASS: initial listener ownership, unmarked DOM discovery, exact path identity, native loading, evicted group cleanup, provider recovery and version gate');
