(() => {
 'use strict';
 const config = window.abkDateDisplay || {};
 if (config.mode !== 'browser') return;
 const calendars = new Set(['auto','gregory','islamic','persian','buddhist']);
 const calendar = calendars.has(config.calendar) ? config.calendar : 'auto';
 const validLocale = s => typeof s === 'string' && /^[a-zA-Z]{2,3}(?:[-_][a-zA-Z0-9]{2,8})*$/.test(s);
 const localeList = () => {
  const browser = Array.isArray(navigator.languages) ? navigator.languages : [];
  const fromBrowser = [...browser, navigator.language].filter(validLocale);
  const fromSite = [config.siteLocale, document.documentElement.lang].filter(validLocale);
  return [...new Set([...fromBrowser, ...fromSite].map(s => s.replace(/_/g,'-')))];
 };
 function formatter() {
  const opts={year:'numeric',month:'2-digit',day:'2-digit',timeZone:'UTC'};
  if(calendar !== 'auto')opts.calendar=calendar;
  for(const locale of localeList()){
   try {
    if(Intl.DateTimeFormat.supportedLocalesOf([locale]).length !== 1)continue;
    const fmt=new Intl.DateTimeFormat(locale,opts);
    if(calendar !== 'auto' && fmt.resolvedOptions().calendar !== calendar)continue;
    return fmt;
   } catch (_) { /* Try next source. */ }
  }
  return null; // JetEngine configured PHP fallback remains visible.
 }
 const sourceFormats = new Set(['Y-m-d','d/m/Y','m/d/Y','d.m.Y']);
 function parseSource(el){
  let iso=el.getAttribute('datetime')||el.getAttribute('data-date-iso')||el.dataset.dateIso;
  if(iso)return iso;
  // Only declared formats: never guess between day/month and month/day.
  const fmt=el.getAttribute('data-date-source-format');
  if(!sourceFormats.has(fmt))return null;
  const text=el.textContent.trim();
  let year,month,day,match;
  if(fmt==='Y-m-d'){
   match=/^(\d{4})-(\d{2})-(\d{2})$/.exec(text);
   if(!match)return null;
   [,year,month,day]=match;
  }else{
   const sep=fmt==='d.m.Y'?'\.':'\/';
   match=new RegExp('^(\\d{2})'+sep+'(\\d{2})'+sep+'(\\d{4})$').exec(text);
   if(!match)return null;
   year=match[3];
   if(fmt==='m/d/Y'){month=match[1];day=match[2];}
   else{day=match[1];month=match[2];}
  }
  return [year,month,day].join('-');
 }
 function update(root){
  const fmt=formatter();
  if(!fmt)return;
  const nodes=[];
  if(root.nodeType===1 && root.matches('time[datetime], [data-localize-date], .jet-listing-dynamic-field__content[data-date-source-format]'))nodes.push(root);
  if(root.querySelectorAll)root.querySelectorAll('time[datetime], [data-localize-date], .jet-listing-dynamic-field__content[data-date-source-format]').forEach(el=>nodes.push(el));
  for(const el of nodes){
   // Never rewrite structured dates, form fields, or time elements containing rich content.
   if(el.matches('input,textarea,select') || el.closest('form,[contenteditable="true"],.jet-date-range,.jet-date-period'))continue;
   if(el.children.length || !el.textContent.trim())continue;
   const iso=parseSource(el);
   if(!/^\d{4}-\d{2}-\d{2}$/.test(iso||''))continue;
   const date=new Date(iso+'T12:00:00Z');
   if(Number.isNaN(date.getTime())||date.toISOString().slice(0,10)!==iso)continue;
   if(!el.dataset.abkDateOriginal)el.dataset.abkDateOriginal=el.textContent;
   if(!el.dataset.dateIso)el.dataset.dateIso=iso;
   try {
    el.textContent=fmt.format(date);
    el.setAttribute('lang',fmt.resolvedOptions().locale);
    el.dataset.calendar=fmt.resolvedOptions().calendar;
   }catch(_){} // Preserve server value.
  }
 }
 function init(){
  update(document);
  if(!document.body)return;
  new MutationObserver(records=>{
   let languageChanged=false;
   for(const record of records){
    if(record.type==='attributes' && record.target===document.documentElement) languageChanged=true;
    if(record.type==='childList')record.addedNodes.forEach(node=>{if(node.nodeType===1)update(node);});
   }
   if(languageChanged)update(document);
  }).observe(document.documentElement,{childList:true,subtree:true,attributes:true,attributeFilter:['lang']});
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});
 else init();
})();
