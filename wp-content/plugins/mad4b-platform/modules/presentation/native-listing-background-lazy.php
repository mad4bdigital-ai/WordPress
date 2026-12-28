<?php
/**
 * Staging-only native JetEngine listing card background loading.
 * Dynamic/DB-driven selectors via `mad4b_listing_bg_lazy_config_v1` (zero hardcoded element IDs).
 * Never touches hero, menu, or brand media.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;
add_action('wp_head', static function () {
	if (wp_get_environment_type() !== 'staging' || is_admin() || is_feed() || is_preview()) {
		return;
	}
	if (class_exists('Elementor\\Plugin') && isset(\Elementor\Plugin::$instance->preview)
		&& \Elementor\Plugin::$instance->preview->is_preview_mode()) {
		return;
	}
	$cfg = get_option('mad4b_listing_bg_lazy_config_v1', array());
	if (!is_array($cfg)) {
		$cfg = array();
	}
	$card_selectors = array();
	if (!empty($cfg['card_selectors']) && is_array($cfg['card_selectors'])) {
		foreach ($cfg['card_selectors'] as $s) {
			$s = trim((string) $s);
			if ($s !== '') {
				$card_selectors[] = $s;
			}
		}
	}
	if (empty($card_selectors)) {
		$card_selectors = array('.jet-listing-grid__item [data-mad4b-bg-lazy]');
	}
	$slider_selector = isset($cfg['slider_selector']) && is_string($cfg['slider_selector']) && trim($cfg['slider_selector']) !== ''
		? trim($cfg['slider_selector'])
		: '.jet-listing-grid .swiper';
	$selector_css = implode(',', $card_selectors);
	$selector_js  = wp_json_encode($selector_css);
	$slider_js    = wp_json_encode($slider_selector);
	?>
	<style id="mad4b-staging-listing-bg-lazy" data-no-optimize="1">
	html.mad4b-listing-bg-lazy :is(<?php echo esc_html($selector_css); ?>):not(.mad4b-listing-bg-visible) { background-image: none !important; }
	</style>
	<script id="mad4b-staging-listing-bg-observer" data-no-optimize="1">
	(function(){
		'use strict';
		var root=document.documentElement;
		if(!root||!('IntersectionObserver' in window)||!('MutationObserver' in window))return;
		var selector=<?php echo $selector_js; ?>;
		var sliderSelector=<?php echo $slider_js; ?>;
		var observer,mo,queued=false,watched=0,swiperHooks=new WeakSet(),seen=new WeakSet();
		function exposeViewportSlides(){
			var sliders=document.querySelectorAll(sliderSelector);
			for(var i=0;i<sliders.length;i++){
				var slider=sliders[i],bounds=slider.getBoundingClientRect();
				if(bounds.bottom < -500 || bounds.top > window.innerHeight+650)continue;
				var swiper=slider.swiper;
				if(swiper&&!swiperHooks.has(swiper)){
					swiperHooks.add(swiper);swiper.on('slideChange',schedule);swiper.on('resize',schedule);
				}
				var cards=slider.querySelectorAll(selector);
				for(var j=0;j<cards.length;j++){
					var r=cards[j].getBoundingClientRect();
					var buffer=Math.min(Math.max(140,r.width),450);
					if(r.right>bounds.left-buffer && r.left<bounds.right+buffer)
						cards[j].classList.add('mad4b-listing-bg-visible');
				}
			}
		}
		function scan(){
			queued=false;
			if(!observer)return;
			exposeViewportSlides();
			var elements=document.querySelectorAll(selector);
			for(var i=0;i<elements.length;i++)if(!seen.has(elements[i])){
				seen.add(elements[i]);observer.observe(elements[i]);watched++;
			}
		}
		function schedule(){if(queued)return;queued=true;requestAnimationFrame(scan);}
		try {
			observer=new IntersectionObserver(function(items){
				for(var i=0;i<items.length;i++)if(items[i].isIntersecting){
					items[i].target.classList.add('mad4b-listing-bg-visible');
					observer.unobserve(items[i].target);
				}
			},{rootMargin:'450px 0px 450px 0px'});
			mo=new MutationObserver(schedule);
			mo.observe(root,{childList:true,subtree:true});
			root.classList.add('mad4b-listing-bg-lazy');
			schedule();
			document.addEventListener('DOMContentLoaded',schedule,{once:true});
			window.addEventListener('load',schedule,{once:true});
			window.addEventListener('scroll',schedule,{passive:true});
			window.addEventListener('resize',schedule,{passive:true});
			window.setTimeout(schedule,1300);
			window.setTimeout(function(){if(!watched){root.classList.remove('mad4b-listing-bg-lazy');mo.disconnect();}},18000);
		}catch(e){root.classList.remove('mad4b-listing-bg-lazy');if(mo)mo.disconnect();if(observer)observer.disconnect();}
	})();
	</script>
	<?php
}, 5);
