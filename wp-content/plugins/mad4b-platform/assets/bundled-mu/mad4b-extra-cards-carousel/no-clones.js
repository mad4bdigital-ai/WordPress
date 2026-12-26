/* MAD4B: preserve native Elementor/JetEngine slides per view; never create synthetic slides. */
(function () {
  'use strict';
  if (window.__mad4bExtrasNoClonesHooked) return;
  var hooks = window.JetPlugins && window.JetPlugins.hooks;
  if (!hooks || typeof hooks.addFilter !== 'function') return;
  window.__mad4bExtrasNoClonesHooked = true;
  function actualItems(slider) {
    if (!slider || typeof slider.closest !== 'function') return -1;
    if (!slider.closest('.mad4b-extra-cards-carousel').length) return -1;
    var list = slider.find('> .jet-listing-grid__items > .jet-listing-grid__item:not(.slick-cloned):not(.swiper-slide-duplicate)');
    return list && typeof list.length === 'number' ? list.length : -1;
  }
  hooks.addFilter('jet-engine.listing-grid.slider.swiper.options','mad4b/extra-cards/no-clones',function(options,slider){
    var count=actualItems(slider);
    if (count < 0) return options;
    options.loop=false;
    options.infinite=false;
    options.autoplay=false;
    options.centeredSlides=false;
    options.loopAddBlankSlides=false;
    options.loopFillGroupWithBlank=false;
    options.watchOverflow=true;
    options.slidesPerGroup=1;
    // Never cap slidesPerView to results count: two results should keep
    // Elementor's three-column desktop geometry with an empty third slot.
    if(count<=1){options.navigation=false;options.pagination=false;}
    return options;
  });
  hooks.addFilter('jet-engine.listing-grid.slider.slick.options','mad4b/extra-cards/no-clones',function(options,slider){
    var count=actualItems(slider);
    if(count<0)return options;
    options.infinite=false;
    options.autoplay=false;
    options.centerMode=false;
    options.slidesToScroll=1;
    // Retain JetEngine's authored slidesToShow at every breakpoint.
    if(count<=1){options.arrows=false;options.dots=false;}
    return options;
  });
})();
