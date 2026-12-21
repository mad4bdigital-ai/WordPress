/* Original Elementor CTA dock: edge-to-edge fixed while above origin,
 * returns cleanly to its original parent container once scrolled past it. */
(function(){
 'use strict';
 if(!document.body||!document.body.classList.contains('post-type-archive-tours-and-activities'))return;
 if(window.MAD4BMobileDockReady)return;
 var node=null,marker=null,placeholder=null,originalParent=null,host=null,pending=false,observer=null,lastHeight=72;
 function discover(){
  var explicit=document.querySelectorAll('.mad4b-archive-dock');
  return explicit.length===1?explicit[0]:null;
 }
 function ensureOrigin(){
  if(!node||marker)return;
  marker=document.createComment('MAD4B Elementor dock origin');
  originalParent=node.parentNode;
  if(!originalParent)return;
  originalParent.insertBefore(marker,node);
  placeholder=document.createElement('div');
  placeholder.className='mad4b-mobile-dock-placeholder';
  placeholder.setAttribute('aria-hidden','true');
  placeholder.style.display='none';
  placeholder.style.width='100%';
  placeholder.style.pointerEvents='none';
  originalParent.insertBefore(placeholder,node);
 }
 function returnToOrigin(keepTracked){
  if(host){
   if(marker&&marker.parentNode&&marker.parentNode.isConnected)marker.parentNode.insertBefore(node,marker);
   else if(originalParent&&originalParent.isConnected)originalParent.appendChild(node);
   host.remove();host=null;
  }
  if(placeholder){
   placeholder.style.display='none';
   placeholder.style.height='0px';
  }
  if(keepTracked&&node){
   node.dataset.mad4bDockMounted='origin';
   node.classList.remove('mad4b-archive-dock-resolved');
  }else{
   if(node){
    delete node.dataset.mad4bDockMounted;
    node.classList.remove('mad4b-archive-dock-resolved');
   }
   if(placeholder&&placeholder.parentNode)placeholder.parentNode.removeChild(placeholder);
   if(marker&&marker.parentNode)marker.parentNode.removeChild(marker);
   marker=null;placeholder=null;originalParent=null;
  }
 }
 var limit=window.MAD4BMobileDockResponsive;
 var mobileMax=limit&&limit.mobile_max;
 if(!Number.isInteger(mobileMax)||mobileMax<2||mobileMax>=16384)return;
 window.MAD4BMobileDockReady=true;
 var media=window.matchMedia('(max-width:'+mobileMax+'px)');
 function mobile(){return media.matches;}
 function viewportBottom(){
  return (window.visualViewport&&window.visualViewport.height)?(window.visualViewport.offsetTop+window.visualViewport.height):window.innerHeight;
 }
 function shouldFloat(){
  if(!mobile()||!node||!originalParent||!originalParent.isConnected)return false;
  var anchor=host?placeholder:node;
  var rect=anchor.getBoundingClientRect();
  var vpBottom=viewportBottom();
  /* Float only while the dock's original slot bottom is below the viewport bottom.
   * Once the user scrolls down to or past the original parent position, dock returns inline. */
  return rect.bottom>vpBottom+1;
 }
 function sync(){
  pending=false;
  if(marker&&(!marker.parentNode||!marker.parentNode.isConnected)){
   returnToOrigin(false);node=null;
   if(observer)observer.disconnect();
  }
  var next=discover();
  if(next!==node){
   if(node){returnToOrigin(false);}
   if(observer)observer.disconnect();
   node=next;
   if(node&&observer)observer.observe(node);
  }
  if(!node){
   document.body.classList.remove('mad4b-archive-dock-active');
   document.body.style.setProperty('--mad4b-mobile-dock-height','0px');
   return;
  }
  if(!mobile()){
   returnToOrigin(false);
   document.body.classList.remove('mad4b-archive-dock-active');
   document.body.style.removeProperty('--mad4b-mobile-dock-height');
   document.body.style.removeProperty('--mad4b-mobile-dock-visual-shift');
   return;
  }
  ensureOrigin();
  var floating=shouldFloat();
  if(floating){
   if(!host){
    host=document.createElement('div');
    host.className='mad4b-mobile-dock-host elementor';
    var wrapper=node.closest('.elementor');
    if(wrapper){
     Array.from(wrapper.classList).filter(function(c){return /^elementor-[0-9]+$/.test(c)}).forEach(function(c){host.classList.add(c)});
    }
    host.setAttribute('data-mad4b-dock','original-elementor');
    document.body.appendChild(host);
   }
   if(placeholder){
    var inlineH=Math.max(lastHeight,Math.ceil(node.getBoundingClientRect().height)||0);
    placeholder.style.height=inlineH+'px';
    placeholder.style.display='block';
   }
   if(node.parentNode!==host)host.appendChild(node);
   node.classList.add('mad4b-archive-dock-resolved');
   node.dataset.mad4bDockMounted='viewport';
   document.body.classList.add('mad4b-archive-dock-active');
   var box=host.getBoundingClientRect(),style=getComputedStyle(host);
   var visible=box.width>80&&style.display!=='none'&&style.visibility!=='hidden';
   var h=visible?Math.min(Math.ceil(box.height),175):0;
   if(h>20)lastHeight=h;
   document.body.style.setProperty('--mad4b-mobile-dock-height',h+'px');
   document.body.style.removeProperty('--mad4b-mobile-dock-visual-shift');
  }else{
   returnToOrigin(true);
   document.body.classList.remove('mad4b-archive-dock-active');
   document.body.style.setProperty('--mad4b-mobile-dock-height','0px');
   document.body.style.removeProperty('--mad4b-mobile-dock-visual-shift');
  }
 }
 function schedule(){if(!pending){pending=true;requestAnimationFrame(sync);}}
 function init(){
  if('ResizeObserver' in window)observer=new ResizeObserver(schedule);
  schedule();
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});
 else init();
 document.addEventListener('dfsb/ajax-presentation-updated',schedule);
 document.addEventListener('dfsb/ajax-presentation-reset',schedule);
 window.addEventListener('scroll',schedule,{passive:true});
 window.addEventListener('pageshow',schedule,{passive:true});
 window.addEventListener('resize',schedule,{passive:true});
 if(media.addEventListener)media.addEventListener('change',schedule);
 if(window.visualViewport){
  window.visualViewport.addEventListener('resize',schedule,{passive:true});
  window.visualViewport.addEventListener('scroll',schedule,{passive:true});
 }
})();
