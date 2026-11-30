/* Opens the original ChatbotX launcher; never creates a second chat instance. */
(function(){
 'use strict';
 var href='#mad4b-chatbotx-open';
 function button(){return document.querySelector('.ahc-btn');}
 function openExisting(){
  var b=button();if(!b)return false;
  if(!b.classList.contains('ahc-btn--open'))b.click();
  return true;
 }
 function open(){
  if(openExisting())return;
  var cfg=window.MAD4B_CHATBOTX_DELAY;
  if(cfg&&typeof cfg.requestOpen==='function')cfg.requestOpen();
  var observer=new MutationObserver(function(){if(openExisting())observer.disconnect();});
  observer.observe(document.documentElement,{childList:true,subtree:true});
  window.setTimeout(function(){
   observer.disconnect();
   if(!button())window.location.assign(window.MAD4B_SUPPORT_HELP_URL||'/help-center/');
  },11000);
 }
 document.addEventListener('click',function(ev){
  var origin=ev.target;if(!origin||typeof origin.closest!=='function')return;
  var target=origin.closest('a[href="'+href+'"]');if(!target)return;
  ev.preventDefault();
  open();
 },true);
})();
