(function(){
 'use strict';
 var root=document.documentElement;
 var visibleClass='mad4b-city-geometry-visible';
 var selector='.elementor-element-95d1c9c';
 if(!root || !root.getBoundingClientRect || !window.requestAnimationFrame) {
  if(root)root.classList.remove('mad4b-city-geometry-lazy');
  return;
 }
 var queued=false,mutTimer=0,mutationObserver=null,intersectionObserver=null;
 var observedCards=new WeakSet(),observedSwipers=new WeakSet(),observedSliderEls=new WeakSet();
 var stats={version:'2.3.0',revealed:0,swipers:0,swiperEvents:0,ajaxCards:0,fallbacks:0,intentWarm:0,idleWarm:0,navigationWarm:0};
 window.mad4bCityImageStats=stats;
 function cards(){return document.querySelectorAll(selector);}
 function viewport(){return {w:window.innerWidth||root.clientWidth,h:window.innerHeight||root.clientHeight};}
 function near(card,sliderRects,vp,preRect){
  var r=preRect||card.getBoundingClientRect();
  if(r.width<1 || r.height<1)return false;
  var sw=vp.w,sh=vp.h;
  if(r.bottom < -650 || r.top>sh+800)return false;
  var slider=card.closest('.swiper,.jet-listing-grid__slider');
  var left=-260,right=sw+260;
  if(slider){
   var s=sliderRects && sliderRects.get(slider);
   if(!s){s=slider.getBoundingClientRect();if(sliderRects)sliderRects.set(slider,s);}
   if(s.bottom < -650 || s.top>sh+800)return false;
   left=Math.max(left,s.left-260);
   right=Math.min(right,s.right+260);
  }
  return r.right>left && r.left<right;
 }
 function reveal(card){
  if(!card.classList.contains(visibleClass)){
   card.classList.add(visibleClass);stats.revealed++;
  }
  var item=card.closest('.jet-listing-grid__item');
  if(item && !item.hasAttribute('data-mad4b-card-bg-ready'))
   item.setAttribute('data-mad4b-card-bg-ready','1');
  if(intersectionObserver)intersectionObserver.unobserve(card);
 }
 var finishedLoad=document.readyState==='complete';
 var cityIntent=false,idleWarmUsed=false,idleWarmQueued=false;
 var touchStartX=null,touchStartY=null,touchSlider=null;
 function homeSlider(){
  var widget=document.querySelector('.elementor-element-b25dbff');
  return widget?widget.querySelector('.jet-listing-grid__slider'):null;
 }
 function sliderNearby(slider){
  if(!slider || document.hidden)return false;
  var r=slider.getBoundingClientRect();
  var h=window.innerHeight||root.clientHeight;
  return r.width>0 && r.height>0 && r.bottom>-160 && r.top<h+180;
 }
 function fromTarget(target){
  var element=target && target.closest?target:null;
  if(!element || !element.closest('.elementor-element-b25dbff'))return null;
  return homeSlider();
 }
 function warmAdjacent(slider,direction,reason){
  if(!sliderNearby(slider))return false;
  var slides=slider.querySelectorAll('.jet-listing-grid__item.swiper-slide');
  if(!slides || slides.length<2 || slides.length>80)return false;
  var r=slider.getBoundingClientRect(),min=Math.max(0,r.left),max=Math.min(window.innerWidth||root.clientWidth,r.right);
  var first=-1,last=-1;
  for(var i=0;i<slides.length;i++){
   var b=slides[i].getBoundingClientRect();
   if(b.width && b.right>min+8 && b.left<max-8){
    if(first<0)first=i;
    last=i;
   }
  }
  if(first<0)return false;
  var start=direction<0?first:last;
  for(var step=1;step<=Math.min(2,slides.length-1);step++){
   var index=(start+(direction<0?-step:step)+slides.length)%slides.length;
   var card=slides[index].querySelector(selector);
   if(!card || card.classList.contains(visibleClass))continue;
   reveal(card);
   stats.intentWarm++;
   if(reason==='idle')stats.idleWarm++;
   if(reason==='navigation'){
    stats.navigationWarm++;
    idleWarmUsed=true;
   }
   return true;
  }
  return false;
 }
 function warmNavigation(slider,direction){
  if(!sliderNearby(slider))return 0;
  var warmed=warmAdjacent(slider,direction,'navigation')?1:0;
  if(warmed && networkAllowsIdle() && warmAdjacent(slider,direction,'navigation'))
   warmed++;
  return warmed;
 }
 function networkAllowsIdle(){
  var connection=navigator.connection||navigator.mozConnection||navigator.webkitConnection;
  if(!connection)return true;
  return !connection.saveData &&
    !/^(?:slow-2g|2g|3g)$/i.test(connection.effectiveType||'');
 }
 function queueIdleWarm(){
  if(!finishedLoad || !cityIntent || idleWarmUsed || idleWarmQueued ||
      !networkAllowsIdle() || !sliderNearby(homeSlider()))return;
  idleWarmQueued=true;
  var cb=function(){
   idleWarmQueued=false;
   if(finishedLoad && cityIntent && !idleWarmUsed && sliderNearby(homeSlider())){
    if(warmAdjacent(homeSlider(),1,'idle'))idleWarmUsed=true;
   }
  };
  if('requestIdleCallback' in window)requestIdleCallback(cb,{timeout:1700});
  else window.setTimeout(cb,450);
 }
 function cityUserIntent(){
  cityIntent=true;
  queueIdleWarm();
 }
 function onCityNavigation(event){
  var slider=fromTarget(event.target);
  if(!slider)return;
  var prev=event.target.closest('.prev-arrow');
  var next=event.target.closest('.next-arrow');
  if(!prev && !next)return;
  cityUserIntent();
  warmNavigation(slider,prev?-1:1);
  schedule();
  window.setTimeout(schedule,90);
 }
 function onCityKey(event){
  if(!event || !/^(ArrowLeft|ArrowRight|Enter| )$/.test(event.key))return;
  var slider=fromTarget(event.target);
  if(!slider)return;
  var prev=event.target.closest('.prev-arrow'),next=event.target.closest('.next-arrow');
  if(!prev && !next && !/^(ArrowLeft|ArrowRight)$/.test(event.key))return;
  cityUserIntent();
  warmNavigation(slider,prev?-1:(next?1:(event.key==='ArrowLeft'?-1:1)));
 }
 function eventScan(sw,isNavigationEvent){
  stats.swiperEvents++;
  schedule();
  window.setTimeout(schedule,90);
  window.setTimeout(schedule,310);
  if(isNavigationEvent && cityIntent && sw && sw.el && fromTarget(sw.el)){
   warmAdjacent(homeSlider(),1,'navigation');
   queueIdleWarm();
  }
 }
 function bindSwipers(){
  var list=document.querySelectorAll('.swiper,.jet-listing-grid__slider');
  for(var i=0;i<list.length;i++){
   var slider=list[i];
   var sw=slider.swiper;
   if(!sw || !sw.on || observedSwipers.has(sw))continue;
   if(!observedSliderEls.has(slider)){
    if(!slider.querySelector(selector))continue;
    observedSliderEls.add(slider);
   }
   observedSwipers.add(sw);stats.swipers++;
   ['slideChange','slideChangeTransitionStart','slideChangeTransitionEnd',
    'transitionStart','transitionEnd']
    .forEach(function(name){sw.on(name,function(){eventScan(sw,true);});});
   ['resize','observerUpdate','update','loopFix']
    .forEach(function(name){sw.on(name,function(){eventScan(sw,false);});});
  }
 }
 function scan(){
  queued=false;
  bindSwipers();
  var list=cards();
  if(!list.length)return;
  var toReveal=[],sliderRects=new WeakMap(),vp=null;
  for(var i=0;i<list.length;i++){
   var card=list[i];
   if(card.classList.contains(visibleClass))continue;
   if(!observedCards.has(card)){
    observedCards.add(card);stats.ajaxCards++;
    if(intersectionObserver)intersectionObserver.observe(card);
   }
   if(!vp)vp=viewport();
   if(near(card,sliderRects,vp,null))toReveal.push(card);
  }
  for(var j=0;j<toReveal.length;j++)reveal(toReveal[j]);
 }
 function schedule(){if(queued)return;queued=true;window.requestAnimationFrame(scan);}
 function scheduleDebounced(){
  if(mutTimer)return;
  mutTimer=window.setTimeout(function(){mutTimer=0;schedule();},120);
 }
 function mutationRelevant(mutations){
  for(var i=0;i<mutations.length;i++){
   var added=mutations[i].addedNodes;
   for(var j=0;j<added.length;j++){
    var n=added[j];
    if(!n || n.nodeType!==1)continue;
    if((n.matches && (n.matches(selector) || n.matches('.swiper,.jet-listing-grid__slider'))) ||
       (n.querySelector && (n.querySelector(selector) || n.querySelector('.swiper,.jet-listing-grid__slider')))){
     return true;
    }
   }
  }
  return false;
 }
 function fallback(){
  if(document.hidden)return;
  bindSwipers();
  var list=cards(),sliderRects=new WeakMap(),vp=null;
  for(var i=0;i<list.length;i++){
   if(list[i].classList.contains(visibleClass))continue;
   if(!vp)vp=viewport();
   if(near(list[i],sliderRects,vp,null)){
    stats.fallbacks++;schedule();return;
   }
  }
 }
 try{
  if('IntersectionObserver' in window){
   intersectionObserver=new IntersectionObserver(function(entries){
    var toReveal=[],sliderRects=new WeakMap(),vp=null;
    for(var i=0;i<entries.length;i++){
     var e=entries[i];
     if(!e.isIntersecting || e.target.classList.contains(visibleClass))continue;
     if(!vp)vp=viewport();
     if(near(e.target,sliderRects,vp,e.boundingClientRect))toReveal.push(e.target);
    }
    for(var j=0;j<toReveal.length;j++)reveal(toReveal[j]);
   },{rootMargin:'650px 260px 800px 260px',threshold:0.01});
  }
  window.addEventListener('scroll',schedule,{passive:true});
  window.addEventListener('wheel',function(event){
   if(event.isTrusted && sliderNearby(homeSlider()))cityUserIntent();
  },{passive:true});
  var lastHoveredNav=null;
  document.addEventListener('pointermove',function(event){
   if(!event.isTrusted || !(event.movementX || event.movementY))return;
   var slider=fromTarget(event.target);
   if(!slider){lastHoveredNav=null;return;}
   cityUserIntent();
   var arrow=event.target.closest('.next-arrow,.prev-arrow');
   if(!arrow){lastHoveredNav=null;return;}
   if(arrow===lastHoveredNav)return;
   lastHoveredNav=arrow;
   warmNavigation(slider,arrow.matches('.prev-arrow')?-1:1);
   schedule();
  },{passive:true});
  document.addEventListener('pointerdown',onCityNavigation,true);
  document.addEventListener('click',onCityNavigation,true);
  document.addEventListener('keydown',onCityKey,true);
  document.addEventListener('touchstart',function(event){
   var slider=fromTarget(event.target);
   if(!slider || !event.touches || !event.touches.length)return;
   touchStartX=event.touches[0].clientX;
   touchStartY=event.touches[0].clientY;
   touchSlider=slider;
  },{passive:true});
  document.addEventListener('touchmove',function(event){
   if(event.isTrusted && sliderNearby(homeSlider()))cityUserIntent();
   if(!touchSlider || touchStartX===null || !event.touches || !event.touches.length)return;
   var dx=event.touches[0].clientX-touchStartX;
   var dy=event.touches[0].clientY-touchStartY;
   if(Math.abs(dx)<22 || Math.abs(dx)<Math.abs(dy)*1.2)return;
   cityUserIntent();
   var rtl=(touchSlider.swiper && touchSlider.swiper.rtlTranslate) ||
    document.documentElement.dir==='rtl';
   warmNavigation(touchSlider,(dx<0)!==!!rtl?1:-1);
   touchStartX=null;
  },{passive:true});
  document.addEventListener('touchend',function(){touchStartX=null;touchSlider=null;},{passive:true});
  window.addEventListener('resize',schedule,{passive:true});
  window.addEventListener('orientationchange',schedule,{passive:true});
  if(window.visualViewport){
   window.visualViewport.addEventListener('resize',schedule,{passive:true});
   window.visualViewport.addEventListener('scroll',schedule,{passive:true});
  }
  if('MutationObserver' in window){
   mutationObserver=new MutationObserver(function(mutations){
    if(mutationRelevant(mutations))scheduleDebounced();
   });
   mutationObserver.observe(document.body||root,{childList:true,subtree:true});
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',schedule,{once:true});
  else schedule();
  window.addEventListener('load',function(){
   finishedLoad=true;
   schedule();
   queueIdleWarm();
   if('requestIdleCallback' in window)requestIdleCallback(fallback,{timeout:1500});
   else window.setTimeout(fallback,1200);
  },{once:true});
  window.mad4bCityVisibleReady=true;
  window.setInterval(fallback,3000);
 }catch(e){
  root.classList.remove('mad4b-city-geometry-lazy');
  if(mutationObserver)mutationObserver.disconnect();
  if(intersectionObserver)intersectionObserver.disconnect();
 }
})();
