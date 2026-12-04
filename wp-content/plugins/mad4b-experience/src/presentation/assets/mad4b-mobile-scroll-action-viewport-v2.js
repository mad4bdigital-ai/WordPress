/* Original Elementor CTA dock: edge-to-edge on mobile, floats track measured height. */
(function(){
 'use strict';
 if(!document.body||!document.body.classList.contains('post-type-archive-tours-and-activities'))return;
 if(window.MAD4BMobileDockReady)return;
 var node=null,marker=null,originalParent=null,host=null,pending=false,observer=null;
 function discover(){
  var explicit=document.querySelectorAll('.mad4b-archive-dock');
  if(explicit.length)return explicit.length===1?explicit[0]:null;
  var legacy=document.querySelectorAll('.elementor-element-650c69');
  return legacy.length===1?legacy[0]:null;
 }
 function release(){
  if(!host)return;
  if(marker&&marker.parentNode&&marker.parentNode.isConnected)marker.parentNode.insertBefore(node,marker);
  else if(originalParent&&originalParent.isConnected)originalParent.appendChild(node);
  host.remove();host=null;
  if(marker&&marker.parentNode)marker.parentNode.removeChild(marker);
  marker=null;originalParent=null;
  delete node.dataset.mad4bDockMounted;
 }
 var limit=window.MAD4BMobileDockResponsive;
 var mobileMax=limit&&limit.mobile_max;
 if(!Number.isInteger(mobileMax)||mobileMax<2||mobileMax>=16384)return;
 window.MAD4BMobileDockReady=true;
 var media=window.matchMedia('(max-width:'+mobileMax+'px)');
 function mobile(){return media.matches;}
 function mount(){
  if(host&&(!marker||!marker.parentNode||!marker.parentNode.isConnected)){
   release();node.classList.remove('mad4b-archive-dock-resolved');node=null;
   if(observer)observer.disconnect();
  }
  var next=discover();
  if(next!==node){
   if(node){release();node.classList.remove('mad4b-archive-dock-resolved');}
   if(observer)observer.disconnect();
   node=next;
   if(node&&observer)observer.observe(node);
  }
  document.body.classList.toggle('mad4b-archive-dock-active',!!node&&mobile());
  if(!node)return false;
  node.classList.toggle('mad4b-archive-dock-resolved',mobile());
  if(mobile()){
   if(!host){
    marker=document.createComment('MAD4B Elementor dock origin');
    originalParent=node.parentNode;
    originalParent.insertBefore(marker,node);
    host=document.createElement('div');
    host.className='mad4b-mobile-dock-host elementor';
    var wrapper=node.closest('.elementor');
    if(wrapper){
     Array.from(wrapper.classList).filter(function(c){return /^elementor-[0-9]+$/.test(c)}).forEach(function(c){host.classList.add(c)});
    }
    // Retain the historical wrapper class only for the legacy binding.
    else if(node.classList.contains('elementor-element-650c69'))host.classList.add('elementor-30843');
    host.setAttribute('data-mad4b-dock','original-elementor');
    document.body.appendChild(host);
   }
   if(node.parentNode!==host)host.appendChild(node);
   node.dataset.mad4bDockMounted='viewport';
  }else if(host){
   release();
  }
  return true;
 }
 function measure(){
  pending=false;
  if(!mount()){document.body.style.setProperty('--mad4b-mobile-dock-height','0px');return;}
  if(!mobile()){
   document.body.style.removeProperty('--mad4b-mobile-dock-height');
   document.body.style.removeProperty('--mad4b-mobile-dock-visual-shift');
   return;
  }
  var surface=host||node,box=surface.getBoundingClientRect(),style=getComputedStyle(surface);
  var visible=box.width>80&&style.display!=='none'&&style.visibility!=='hidden';
  document.body.style.setProperty('--mad4b-mobile-dock-height',
    (visible?Math.min(Math.ceil(box.height),175):0)+'px');
  /* No compensating transform: portal is already viewport-fixed at bottom 0. */
  document.body.style.removeProperty('--mad4b-mobile-dock-visual-shift');
 }
 function schedule(){if(!pending){pending=true;requestAnimationFrame(measure);}}
 function init(){
  if('ResizeObserver' in window)observer=new ResizeObserver(schedule);
  schedule();
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});
 else init();
 document.addEventListener('dfsb/ajax-presentation-updated',schedule);
 document.addEventListener('dfsb/ajax-presentation-reset',schedule);
 window.addEventListener('pageshow',schedule,{passive:true});
 window.addEventListener('resize',schedule,{passive:true});
 if(media.addEventListener)media.addEventListener('change',schedule);
 if(window.visualViewport)window.visualViewport.addEventListener('resize',schedule,{passive:true});
})();
