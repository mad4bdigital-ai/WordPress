const assert=require('node:assert/strict');
const fs=require('node:fs'); const vm=require('node:vm');
const source=fs.readFileSync('wp-content/plugins/mad4b-experience/src/presentation/modules/tour-gallery/mad4b-nested-uael-carousel.js','utf8');
function node(raw,initialized=false,visible=true){return {raw,initialized,visible,isConnected:true,calls:0,getClientRects(){return this.visible?[1]:[]},getAttribute(){return this.raw}}}
const native=node('{}',true), missing=node('{"slidesToShow":2}'), invalid=node('{'), hidden=node('{}',false,false), delayed=node('{}'), detached=node('{}');
const frames=[], imageCallbacks=[], events={};
const doc={readyState:'complete',querySelectorAll:()=>[native,missing,invalid,hidden,delayed,detached]};
function $(n){return {hasClass:()=>n.initialized,slick(options){n.calls++;n.initialized=true;n.options=options},imagesLoaded(fn){imageCallbacks.push(fn)},on(event,fn){events[event]=fn}}}; $.fn={slick(){}};
const win={jQuery:$,requestAnimationFrame(fn){frames.push(fn)}};
vm.runInNewContext(source,{window:win,document:doc});
frames.shift()(); assert.equal(imageCallbacks.length,3);
events['elementor/popup/show']();frames.shift()();assert.equal(imageCallbacks.length,3,'no duplicate pending initialization');
delayed.initialized=true;detached.isConnected=false;imageCallbacks.splice(0).forEach(fn=>fn());frames.splice(0).forEach(fn=>fn());
assert.equal(native.calls,0);assert.equal(missing.calls,1);assert.equal(missing.options.slidesToShow,2);assert.equal(invalid.calls,0);assert.equal(hidden.calls,0);assert.equal(delayed.calls,0);assert.equal(detached.calls,0);
hidden.visible=true;events['elementor/popup/show']();frames.shift()();imageCallbacks.splice(0).forEach(fn=>fn());frames.splice(0).forEach(fn=>fn());assert.equal(hidden.calls,1);assert.equal(missing.calls,1);
console.log('PASS native preservation, missing fallback, invalid settings, hidden popup, pending deduplication, detached node, native callback race');
