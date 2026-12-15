'use strict';
const assert = require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const source=fs.readFileSync(process.argv[2]||path.join(__dirname,'../assets/js/dfsb-wpml-filter-switcher.js'),'utf8');
const handlers={};
const links=[
  {href:'https://tours.dev.mad4b.com/tours-and-activities/',locale:'en',dataset:{},
   matches(s){return s==='a.wpml-ls-link[hreflang]';},
   getAttribute(n){return n==='hreflang'?this.locale:null;},
   removeAttribute(n){delete this.dataset[n];}},
  {href:'https://tours.dev.mad4b.com/ar/tours-and-activities/',locale:'ar',dataset:{},
   matches(s){return s==='a.wpml-ls-link[hreflang]';},
   getAttribute(n){return n==='hreflang'?this.locale:null;},
   removeAttribute(n){delete this.dataset[n];}}
];
const document={readyState:'complete',
  querySelectorAll(s){return s==='a.wpml-ls-link[hreflang]'?links:[];},
  addEventListener(){},
};
const window={location:{origin:'https://tours.dev.mad4b.com',
  pathname:'/es/tours-and-activities/',hash:''},
 DFSB_WPML_FILTER_SWITCHER:{
   contract:'dfsb.wpml-native-language-switch.v1',
   sourceLanguage:'es',provider:'jet-engine/tours_query_archive',
   map:{'tour-types':{
    'excursiones-de-un-dia':{es:'excursiones-de-un-dia',en:'day-tours',ar:'daytours'},
    'medio-dia':{es:'medio-dia',en:'half-day'}
   }}
 },
 JetSmartFilters:{events:{subscribe(name,handler){handlers[name]=handler;}}},
 addEventListener(){}
};
vm.runInNewContext(source,{window,document,URL},{timeout:1500});
assert.equal(typeof handlers['ajaxFilters/start-loading'],'function','Must update WPML on JSF start');
assert.equal(typeof handlers['ajaxFilters/updated'],'function','Must support JSF completion');
const initial=links[0].href;
window.location.pathname='/es/tours-and-activities/jsf/jet-engine:tours_query_archive/tax/tour-types:excursiones-de-un-dia,medio-dia,operator_AND/';
handlers['ajaxFilters/start-loading']('jet-engine','tours_query_archive');
assert.equal(links[0].href,
 'https://tours.dev.mad4b.com/tours-and-activities/jsf/jet-engine:tours_query_archive/tax/tour-types:day-tours,half-day,operator_AND/');
assert.equal(links[1].href,
 'https://tours.dev.mad4b.com/ar/tours-and-activities/jsf/jet-engine:tours_query_archive/tax/tour-types:daytours/#dfsb-unavailable=1');
window.location.pathname='/es/tours-and-activities/';
handlers['ajaxFilters/start-loading']('jet-engine','tours_query_archive');
assert.equal(links[0].href,initial,'Removing all filters must restore unfiltered language URL');
assert.equal(links[1].href,'https://tours.dev.mad4b.com/ar/tours-and-activities/','Reset clears unavailable marker');
const dateSegment='/meta/advanced_date__any__mad4b_tour_date_start__mad4b_tour_date_end!date:2026.12.20-2026.12.25';
const taxSegment='/tax/tour-types:excursiones-de-un-dia,medio-dia,operator_AND';
const translatedTax='/tax/tour-types:day-tours,half-day,operator_AND';
const route='/jsf/jet-engine:tours_query_archive';
for(const segments of [taxSegment+dateSegment,dateSegment+taxSegment]){
 window.location.pathname='/es/tours-and-activities'+route+segments+'/pagenum/3/';
 handlers['ajaxFilters/start-loading']('jet-engine','tours_query_archive');
 assert.equal(links[0].href,'https://tours.dev.mad4b.com/tours-and-activities'+route+segments.replace(taxSegment,translatedTax)+'/','Preserve date and translated taxonomy, reset pagination');
}
window.location.pathname='/es/tours-and-activities'+route+dateSegment+'/';
handlers['ajaxFilters/start-loading']('jet-engine','tours_query_archive');
assert.equal(links[0].href,'https://tours.dev.mad4b.com/tours-and-activities'+route+dateSegment+'/','Date-only locale navigation retains native date');
window.location.pathname='/es/tours-and-activities/';
handlers['ajaxFilters/updated']('jet-engine','tours_query_archive');
assert.equal(links[0].href,initial,'Reset clears date and pagination state');
console.log('PASS: immediate JSF-start translation, same-facet AND, missing locale, native date preservation, pagination reset and filter reset');


window.location.search='?mad4b_date_mode=fixed&mad4b_date_from=2026-12-20&mad4b_date_to=2026-12-25&paged=3&unrelated=do-not-copy';
handlers['ajaxFilters/start-loading']('jet-engine','tours_query_archive');
let dest=new URL(links[0].href);
assert.equal(dest.searchParams.get('mad4b_date_mode'),'fixed');
assert.equal(dest.searchParams.get('mad4b_date_from'),'2026-12-20');
assert.equal(dest.searchParams.get('mad4b_date_to'),'2026-12-25');
assert.equal(dest.searchParams.has('paged'),false);
assert.equal(dest.searchParams.has('unrelated'),false);
window.location.pathname='/es/tours-and-activities'+route+taxSegment+'/';
handlers['ajaxFilters/start-loading']('jet-engine','tours_query_archive');
dest=new URL(links[0].href);
assert.equal(dest.pathname,'/tours-and-activities'+route+translatedTax+'/');
assert.equal(dest.searchParams.get('mad4b_date_from'),'2026-12-20');
window.location.search='?travel_date=2026.12.20';
handlers['ajaxFilters/start-loading']('jet-engine','tours_query_archive');
dest=new URL(links[0].href);
assert.equal(dest.searchParams.get('travel_date'),'2026.12.20');
assert.equal(dest.searchParams.has('mad4b_date_mode'),false);
window.location.search='?mad4b_date_from=2026-12-20&mad4b_date_from=2026-12-21';
handlers['ajaxFilters/updated']('jet-engine','tours_query_archive');
assert.equal(new URL(links[0].href).searchParams.has('mad4b_date_from'),false);
window.location.search='';
window.location.pathname='/es/tours-and-activities/';
handlers['ajaxFilters/updated']('jet-engine','tours_query_archive');
assert.equal(links[0].href,initial,'Reset removes canonical date state');
console.log('PASS: canonical and legacy date query parameters, mixed taxonomy state, duplicate rejection, unrelated parameter isolation and reset');
