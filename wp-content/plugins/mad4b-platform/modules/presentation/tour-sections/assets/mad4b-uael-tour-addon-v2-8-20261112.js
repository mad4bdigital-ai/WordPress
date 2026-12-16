(function(window,document){
 'use strict';
 const selector='.elementor-popup-modal [data-mad4b-uael-tour="1"]';
 const el=(tag,cls,label)=>{
  const node=document.createElement(tag);
  if(cls)node.className=cls;
  if(label!==undefined)node.textContent=String(label);
  return node;
 };
 // Keep the first filter at the leading edge; reveal a selected filter
 // horizontally only when it actually leaves the visible viewport.
 // This never scrolls the parent dialog vertically (unlike scrollIntoView).
 const revealActive=(widget,tab)=>{
  const bar=widget.querySelector('.uael-masonry-filters-wrapper');
  if(!bar||!tab)return;
  const r=tab.getBoundingClientRect(),b=bar.getBoundingClientRect();
  const gutter=8;
  let delta=0;
  if(r.left<b.left+gutter)delta=r.left-(b.left+gutter);
  else if(r.right>b.right-gutter)delta=r.right-(b.right-gutter);
  if(Math.abs(delta)>3)bar.scrollBy({left:delta,behavior:'smooth'});
 };
 const normUrl=(v)=>{
  try{return new URL(v,window.location.href).pathname.toLowerCase();}catch{return String(v).split('?')[0].toLowerCase();}
 };
 const activate=(widget)=>{
  if(!widget||widget.dataset.mad4bUaelReady==='1')return;
  const host=widget.querySelector('[data-mad4b-uael-tour="1"]');
  if(!host)return;
  const template=widget.querySelector('template[data-mad4b-uael-native-template]');
  if(template)template.replaceWith(template.content.cloneNode(true));
  const gallery=widget.querySelector('.uael-gallery-parent .uael-img-gallery-wrap');
  if(!gallery)return;
  const filterBar=widget.querySelector('.uael-masonry-filters');
  const tabs=[...(filterBar?.querySelectorAll('.uael-masonry-filter')||[])];
  for(const tab of tabs){
   tab.setAttribute('role','button');tab.tabIndex=0;
   tab.addEventListener('keydown',(e)=>{
    if(e.key==='Enter'||e.key===' '){e.preventDefault();tab.click();}
   });
  }
  widget.dataset.mad4bUaelReady='1';
  if(window.elementorFrontend?.hooks?.doAction && window.jQuery){
   try{window.elementorFrontend.hooks.doAction('frontend/element_ready/uael-image-gallery.default',window.jQuery(widget),window.jQuery);}
   catch(e){widget.dataset.mad4bUaelReady='init-error';return;}
  }
  if(!gallery.querySelector('.uael-grid-item')){widget.dataset.mad4bUaelReady='missing-gallery';return;}
  // Timeline is an enhancement on top of one native UAEL gallery; the native
  // masonry, filtering data and Fancybox links remain untouched.
  let manifest=null;
  try{manifest=JSON.parse(host.dataset.mad4bTimeline||'null');}catch{}
  if(!manifest||!Array.isArray(manifest.days)||manifest.days.length<1||!tabs.length)return;
  // No artificial half-viewport padding: it caused the blank strip before
  // the first category (hundreds of pixels on desktop/mobile).
  const bar=widget.querySelector('.uael-masonry-filters-wrapper');
  if(bar&&filterBar){
    filterBar.style.removeProperty('padding-inline-start');
    filterBar.style.removeProperty('padding-inline-end');
    bar.scrollLeft=0;
  }
  const nativeLinks=new Map();
  gallery.querySelectorAll('a[data-fancybox][href]').forEach((link)=>{
    const path=normUrl(link.getAttribute('href'));
    if(!nativeLinks.has(path))nativeLinks.set(path,link);
  });
  const heading=(String(manifest.timeline_title||'Itinerary Timeline')).trim();
  const days=manifest.days;
  const staged=manifest.timeline_unit==='stage';
  const wrap=el('section','mad4b-journey-timeline');
  if(staged)wrap.classList.add('mad4b-journey-stages');
  wrap.dataset.timelineUnit=staged?'stage':'day';
  wrap.setAttribute('aria-label',heading);
  if(manifest.is_rtl)wrap.dir='rtl';
  wrap.append(el('h2','mad4b-journey-timeline-title',heading));
  const lead=el('p','mad4b-journey-timeline-lead',`${days.length} ${manifest.days_plural||'Days'} · ${manifest.unique_photo_count||0} ${manifest.photos_label||'photos'}`);
  wrap.append(lead);
  // A Program label appears only when the published Cruise really links to
  // one verified reusable Program. No Program label for standard Tours or
  // an unselected multiple-Program Cruise.
  if(manifest.tour_mode==='cruise_tour' &&Number(manifest.program_id)>0
      &&typeof manifest.program_label==='string' &&manifest.program_label.trim()){
    const program=el('p','mad4b-journey-program',
      String(manifest.program_prefix||'Cruise Program')+': '+manifest.program_label.trim());
    program.dataset.programId=String(manifest.program_id);
    program.setAttribute('aria-label',program.textContent);
    wrap.append(program);
  }
  let previewCount=0;
  for(const day of days){
   const item=el('article','mad4b-journey-day');
   item.dataset.day=String(day.day); // stable index for original UAEL cross-references
   if(staged){item.classList.add('mad4b-journey-stage');item.dataset.stage=String(day.day);}
   const head=el('div','mad4b-journey-day-heading');
   const num=el('span','mad4b-journey-day-number',String(day.day));
   num.setAttribute('aria-label',`${manifest.day_label||'Day'} ${day.day}`);
   const words=el('div','mad4b-journey-day-words');
   words.append(el('span','mad4b-journey-day-kicker',`${manifest.day_label||'Day'} ${day.day}`));
   words.append(el('h3','mad4b-journey-day-title',day.title||''));
   if(staged &&typeof day.summary==='string' &&day.summary.trim())
     words.append(el('p','mad4b-journey-stage-summary',day.summary.trim()));
   // Only render a stage clock when the Tour explicitly stores one.
   // Never borrow the departure-time taxonomy or estimate minutes per stop.
   if(staged &&typeof day.time_label==='string'&&day.time_label.trim()){
     const when=el('span','mad4b-journey-stage-time',day.time_label.trim());
     const iso=String(day.start_time||'');
     if(/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(iso))when.dataset.stageTime=iso;
     words.append(when);
   }
   if(day.optional)words.append(el('span','mad4b-journey-optional',manifest.optional_label||'Optional'));
   head.append(num,words);item.append(head);
   const pictures=el('div','mad4b-journey-day-images');
   let added=0;
   for(const photo of (day.photos||[])){
    const native=nativeLinks.get(normUrl(photo.url));
    if(!native)continue;
    const tile=el('button','mad4b-journey-photo');tile.type='button';
    const img=el('img');
    const nativeImg=native.querySelector('img');
    img.src=(nativeImg&&nativeImg.currentSrc)||photo.thumbnail||photo.url;
    img.alt=photo.alt||photo.destination||day.title||'';
    img.loading='lazy';img.decoding='async';
    const label=el('span','mad4b-journey-photo-place',photo.destination||'');
    tile.setAttribute('aria-label',`${manifest.day_label||'Day'} ${day.day} · ${img.alt}`);
    tile.append(img,label);
    // The ORIGINAL UAEL/Fancybox link owns the lightbox and its gallery set.
    tile.addEventListener('click',()=>native.click());
    pictures.append(tile);added++;previewCount++;
   }
   if(added)item.append(pictures);
   else if(!staged)item.append(el('p','mad4b-journey-no-photo',manifest.fallback_text||'No verified photo for this day'));
   // Empty photo stages still show their actual visit description and
   // confirmed time; no repetitive empty-photo notices on day trips.
   wrap.append(item);
  }
  const extras=(manifest.overview||[]).filter(p=>nativeLinks.has(normUrl(p.url)));
  if(extras.length){
   const overview=el('section','mad4b-journey-overview');
   overview.append(el('h3','mad4b-journey-overview-title',manifest.overview_title||'Tour Photos'));
   const grid=el('div','mad4b-journey-day-images');
   for(const photo of extras){
    const native=nativeLinks.get(normUrl(photo.url));
    if(!native)continue;
    const tile=el('button','mad4b-journey-photo');tile.type='button';
    const img=el('img');img.src=native.querySelector('img')?.currentSrc||photo.thumbnail||photo.url;
    img.alt=photo.alt||manifest.overview_title||'Tour Photos';img.loading='lazy';img.decoding='async';
    tile.setAttribute('aria-label',img.alt);
    tile.append(img);tile.addEventListener('click',()=>native.click());grid.append(tile);previewCount++;
   }
   overview.append(grid);wrap.append(overview);
  }
  // No linkable photos means leave the native widget as a safe fallback.
  if(previewCount<1)return;
  const all=tabs[0];
  all.textContent=heading;
  all.setAttribute('aria-label',heading);
  all.dataset.mad4bTimelineTab='1';
  const allPhotos=el('button','mad4b-uael-all-photos-tab',manifest.all_title||'All Photos');
  allPhotos.type='button';allPhotos.dataset.mad4bView='all';
  all.insertAdjacentElement('afterend',allPhotos);
  gallery.parentNode.insertBefore(wrap,gallery);
  host.dataset.mad4bTimelineActive='1';
  widget.classList.add('mad4b-uael-timeline-widget');
  const scrollChoice=tab=>requestAnimationFrame(()=>revealActive(widget,tab));
  const mode=(view,selected)=>{
    const showTimeline=view==='timeline';
    host.classList.toggle('mad4b-timeline-active',showTimeline);
    wrap.hidden=!showTimeline;
    gallery.setAttribute('aria-hidden',showTimeline?'true':'false');
    const allActive=view==='all';
    allPhotos.classList.toggle('mad4b-selected',allActive);
    allPhotos.setAttribute('aria-pressed',allActive?'true':'false');
    if(allActive)tabs.forEach(t=>t.classList.remove('uael-current'));
    else if(showTimeline){tabs.forEach(t=>t.classList.toggle('uael-current',t===all));}
    const active=selected|| (allActive?allPhotos:all);
    for(const tab of [...tabs,allPhotos]){
      tab.setAttribute('aria-current',tab===active?'true':'false');
    }
    const filter=view==='native'?selected.dataset.filter:'*';
    const cards=[...gallery.querySelectorAll('.uael-grid-item')];
    if(filter==='*'||(/^\.[\w-]+$/.test(filter)&&cards.some(c=>c.matches(filter)))){
      const engine=window.jQuery?.(cards[0]?.parentElement)?.data('isotope');
      if(engine?.arrange)engine.arrange({filter});
      else for(const card of cards){
        if(!card.matches(filter)){
          if(!card.hasAttribute('data-journey-display'))card.dataset.journeyDisplay=card.style.display;
          card.style.setProperty('display','none','important');
        }else if(card.hasAttribute('data-journey-display')){
          card.style.display=card.dataset.journeyDisplay;
          delete card.dataset.journeyDisplay;
        }
      }
      tabs.forEach(t=>t.classList.toggle('uael-current',t===active));
    }
    scrollChoice(active);
  };
  all.addEventListener('click',()=>window.setTimeout(()=>mode('timeline',all),40));
  tabs.slice(1).forEach(tab=>tab.addEventListener('click',()=>window.setTimeout(()=>mode('native',tab),40)));
  allPhotos.addEventListener('click',e=>{
    e.preventDefault();e.stopPropagation();
    // Reset UAEL Isotope to show all; then select our independent All Photos view.
    all.click();
    window.setTimeout(()=>{
      mode('all',allPhotos);
      window.dispatchEvent(new Event('resize'));
    },65);
  });
  mode('timeline',all);
  widget.dataset.mad4bTimelineReady='1';
  widget.dataset.mad4bTimelinePhotos=String(previewCount);
 };
 // Native Fancybox is appended to <body>, which Elementor interprets as an
 // outside click when the lightbox closes. Move only THIS gallery's fixed
 // Fancybox container inside the open tour dialog, preserving UAEL internals.
 const nestFancybox=()=>{
   const fancy=document.querySelector('body > .fancybox-container.uael-gallery-fancybox');
   if(!fancy)return;
   const popup=[...document.querySelectorAll('.elementor-popup-modal')]
       .find(x=>getComputedStyle(x).display!=='none'&&x.querySelector('[data-mad4b-uael-tour="1"]'));
   const message=popup?.querySelector('.dialog-message');
   if(message)message.appendChild(fancy);
 };
 const observeFancybox=()=>{
   if(!document.body)return;
   const observer=new MutationObserver(nestFancybox);
   observer.observe(document.body,{childList:true});
   nestFancybox();
 };
 const activateAll=()=>document.querySelectorAll(selector).forEach(host=>activate(host.closest('.elementor-widget-uael-image-gallery')));
 const scheduled=()=>{
  for(const delay of [0,90,260,740])window.setTimeout(activateAll,delay);
 };
 // Escape generates BOTH keydown and keyup. Fancybox closes on keydown,
 // then Elementor can close the parent popup on keyup if it is not suppressed.
 // The suppression is strictly limited to the one Escape that closed Fancybox.
 let consumedFancyEscape=false;
 const onFancyboxEscape=(event)=>{
   if(event.key!=='Escape')return;
   if(event.type==='keyup'&&consumedFancyEscape){
     consumedFancyEscape=false;
     event.preventDefault();event.stopPropagation();event.stopImmediatePropagation();
     return;
   }
   if(event.type!=='keydown'||!document.querySelector(selector)||
      !document.querySelector('.fancybox-container.fancybox-is-open'))return;
   const api=window.jQuery?.fancybox;
   if(!api||typeof api.close!=='function')return;
   consumedFancyEscape=true;
   event.preventDefault();event.stopPropagation();event.stopImmediatePropagation();
   api.close();
 };
 window.addEventListener('keydown',onFancyboxEscape,true);
 window.addEventListener('keyup',onFancyboxEscape,true);
 window.addEventListener('mad4b:uael-server-hydrated',scheduled);
 if(window.jQuery)window.jQuery(document).on('elementor/popup/show',scheduled);
 document.addEventListener('click',e=>{
  const trigger=e.target.closest('#single_tour_gellery_button,[href*="popup%3Aopen"]');
  if(trigger)scheduled();
 },true);
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',()=>{observeFancybox();scheduled();},{once:true});
 else {observeFancybox();scheduled();}
})(window,document);
