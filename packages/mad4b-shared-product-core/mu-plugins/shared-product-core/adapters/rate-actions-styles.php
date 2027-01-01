<?php
/** Lab only: Elementor global typography and rem-based actions for card and accordion layouts. */
if (!defined('ABSPATH') || (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || MAD4B_COMMERCE_RUNTIME_ENABLED!==true)) return;
add_action('wp_head',static function(){
 if(is_admin()||!is_singular(['tours-and-activities','properties','transportations']))return;
 if(!class_exists('Elementor\Plugin'))return;
 $manager=\Elementor\Plugin::instance()->kits_manager??null;
 if(!$manager||!is_callable([$manager,'get_active_kit']))return;
 $kit=$manager->get_active_kit();
 $settings=$kit?$kit->get_settings():[];
 $family=(string)($settings['button_typography_font_family']??'');
 $weight=(string)($settings['button_typography_font_weight']??'');
 $size=$settings['button_typography_font_size']['size']??null;
 $family=str_replace(['\\','"','\n','\r'],['','', '', ''],$family);
 $weight=preg_match('/^(?:[1-9]00|normal|bold)$/',$weight)?$weight:'inherit';
 $size=is_string($size)&&preg_match('/^clamp\([a-z0-9., +%\-]+\)$/i',$size)?$size:'1rem';
 ?>
<style id="rate-lab-elementor-button-font-bridge">:root{--rate-lab-button-font-family:"<?php echo esc_html($family); ?>";--rate-lab-button-font-weight:<?php echo esc_html($weight); ?>;--rate-lab-button-font-size:<?php echo esc_html($size); ?>}</style>
<?php if(!function_exists('mad4b_elementor_visual_css_owner_active_v1') || !mad4b_elementor_visual_css_owner_active_v1()): ?>
<style id="rate-lab-rate-actions-style">
:where(#tour_rates,#tour_rates_accordion) .rate-select-actions{display:flex;align-items:center;justify-content:flex-end;gap:.5rem;min-height:2.75rem;margin-block:.625rem .25rem;position:relative;font-family:var(--rate-lab-button-font-family,inherit);font-size:clamp(.875rem,calc(var(--rate-lab-button-font-size,1rem) * .55),1.125rem);font-weight:var(--rate-lab-button-font-weight,inherit);line-height:var(--e-global-typography-text-line-height,1.4);letter-spacing:var(--e-global-typography-text-letter-spacing,normal)}
:where(#tour_rates,#tour_rates_accordion) .rate-select-actions [hidden]{display:none!important}
:where(#tour_rates,#tour_rates_accordion) .rate-select-actions button{box-sizing:border-box;min-height:2.75rem;border-radius:.625rem;padding:.625rem 1rem;font:inherit;letter-spacing:inherit;line-height:1.25;cursor:pointer;transition:opacity .18s ease,transform .18s ease,background-color .18s ease,color .18s ease,visibility .18s ease}
:where(#tour_rates,#tour_rates_accordion) .rate-choose-rate-for-preview{color:var(--e-global-color-primary,#172a40);background:var(--e-global-color-accent,#91cb18);border:.0625rem solid transparent;font-weight:var(--rate-lab-button-font-weight,inherit)}
:where(#tour_rates,#tour_rates_accordion) .rate-remove-rate-preview{display:inline-flex;align-items:center;justify-content:center;width:2.75rem;height:2.75rem;padding:0;font-size:1.5rem;line-height:1;color:var(--e-global-color-primary,#172a40);background:transparent;border:.0625rem solid currentColor}
:where(#tour_rates,#tour_rates_accordion) .rate-select-actions button:focus-visible{outline:.15rem solid var(--e-global-color-accent,currentColor);outline-offset:.15rem}
:where(#tour_rates,#tour_rates_accordion) .rate-choose-rate-for-preview:hover{filter:brightness(.94)}
:where(#tour_rates,#tour_rates_accordion) .rate-remove-rate-preview:hover{background:var(--e-global-color-secondary,#eef1f2)}
:where(#tour_rates,#tour_rates_accordion) .rate-select-actions{padding-inline:.375rem}
:where(#tour_rates_accordion) .rate-select-actions{padding-inline:0;margin-block:.75rem .375rem;justify-content:flex-start}
@media (hover:hover) and (pointer:fine){
:where(#tour_rates,#tour_rates_accordion) .rate-select-actions:not([data-selected="true"]) .rate-choose-rate-for-preview{opacity:1;visibility:visible;transform:none;pointer-events:auto}
:where(#tour_rates,#tour_rates_accordion) .jet-listing-grid__item:hover .rate-select-actions:not([data-selected="true"]) .rate-choose-rate-for-preview,
:where(#tour_rates,#tour_rates_accordion) .jet-listing-grid__item:focus-within .rate-select-actions:not([data-selected="true"]) .rate-choose-rate-for-preview,
:where(#tour_rates_accordion) .jet-toggle:hover .rate-select-actions:not([data-selected="true"]) .rate-choose-rate-for-preview,
:where(#tour_rates_accordion) .jet-toggle:focus-within .rate-select-actions:not([data-selected="true"]) .rate-choose-rate-for-preview,
:where(#tour_rates,#tour_rates_accordion) .rate-select-actions:hover .rate-choose-rate-for-preview,:where(#tour_rates,#tour_rates_accordion) .rate-select-actions:focus-within .rate-choose-rate-for-preview{opacity:1!important;visibility:visible!important;transform:none!important;pointer-events:auto!important}
}
@media (hover:none),(pointer:coarse){:where(#tour_rates,#tour_rates_accordion) .rate-choose-rate-for-preview{opacity:1;visibility:visible;transform:none}}
@media (max-width:47.99rem){:where(#tour_rates,#tour_rates_accordion) .rate-select-actions{gap:.375rem;margin-block:.5rem;min-height:2.5rem}:where(#tour_rates,#tour_rates_accordion) .rate-select-actions button{min-height:2.5rem;padding:.5rem .75rem}:where(#tour_rates,#tour_rates_accordion) .rate-remove-rate-preview{width:2.5rem;height:2.5rem;padding:0}}
@media (prefers-reduced-motion:reduce){:where(#tour_rates,#tour_rates_accordion) .rate-select-actions button{transition:none}}
/* REV84: move the original Select widget below the native Rate date row. */
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .tour-rate-native-actions.rate-positioned-by-date{
 width:100%;align-self:stretch;min-width:0;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions{
 min-height:30px;margin:2px 0 7px;padding:0;justify-content:flex-end;gap:6px;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions button{
 min-height:29px;padding:5px 11px;border-radius:7px;font-size:11.5px;line-height:1.2;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-choose-rate-for-preview{
 opacity:1!important;visibility:visible!important;transform:none!important;pointer-events:auto!important;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .tour-rate-period-row .jet-listing-dynamic-field__content{
 font-size:14px!important;line-height:1.35!important;
}
@media(max-width:600px){
 :where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .tour-rate-period-row .jet-listing-dynamic-field__content{
  font-size:12.5px!important;
 }
 :where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions button{
  min-height:28px;padding:5px 9px;font-size:11px;
 }
}
/* REV87: full-width Package Select visual based on original Silver/Gold cards.
   Keep the existing rate selection/remove actions and source of truth. */
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date{
 width:100%!important;min-width:0;max-width:100%;margin:0!important;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions{
 display:flex;align-items:stretch;justify-content:stretch;
 width:100%;max-width:100%;min-width:0;
 padding:0!important;margin:8px 0 10px!important;
 min-height:48px;gap:0;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions button{
 display:flex;align-items:center;justify-content:center;gap:12px;
 box-sizing:border-box;width:100%;max-width:100%;min-width:0;min-height:48px;
 padding:9px 14px!important;border-radius:10px!important;
 font-family:var(--rate-lab-button-font-family,inherit);
 font-size:clamp(14px,1.15vw,16px)!important;font-weight:650!important;
 line-height:1.2!important;letter-spacing:normal!important;text-align:center;
 opacity:1!important;visibility:visible!important;transform:none!important;
 pointer-events:auto!important;box-shadow:none!important;cursor:pointer;
 transition:background-color .15s ease,border-color .15s ease,box-shadow .15s ease;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions button[hidden]{
 display:none!important;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions .rate-choose-rate-for-preview,
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions .rate-remove-rate-preview{
 background:#fffdf8!important;color:#326993!important;
 border:2px solid #5686b0!important;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions button::before{
 content:"";display:block;flex:0 0 22px;width:22px;height:22px;
 box-sizing:border-box;border:2px solid currentColor;border-radius:50%;
 background:transparent;opacity:.9;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions .rate-native-selected-label{
 display:inline;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions .rate-accordion-remove-icon{
 display:none;
}
/* Gold tier uses the palette of its existing badge and card border. */
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions[data-rate-tier="gold"] .rate-choose-rate-for-preview,
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions[data-rate-tier="gold"] .rate-remove-rate-preview{
 color:#fff!important;background:linear-gradient(95deg,#af7b08,#c59818)!important;
 border:2px solid #b5850c!important;
}
/* Keep the complete button when chosen, with radio confirmation. */
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions[data-selected="true"]:not([data-rate-tier="gold"]) .rate-remove-rate-preview{
 background:#326993!important;color:#fff!important;border-color:#326993!important;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions[data-selected="true"] .rate-remove-rate-preview::before{
 background:radial-gradient(circle at center,currentColor 0 5px,transparent 5.5px);
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions button:hover:not(:disabled){
 filter:none!important;box-shadow:0 2px 6px rgba(20,48,70,.12)!important;
}
/* REV88: a tinted overlay on hover, without changing the button's layout.
   Inset shadow provides the overlay over the original Silver/Gold fill and
   never covers the label or the circular selector. */
@media(hover:hover) and (pointer:fine){
 :where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions:not([data-rate-tier="gold"]) button:hover:not(:disabled){
  box-shadow:inset 0 0 0 80px rgba(44,105,154,.13),0 3px 9px rgba(44,105,154,.14)!important;
 }
 :where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions[data-rate-tier="gold"] button:hover:not(:disabled){
  box-shadow:inset 0 0 0 80px rgba(75,43,2,.24),0 3px 9px rgba(136,96,10,.19)!important;
 }
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions:not([data-rate-tier="gold"]) button:focus-visible{
 box-shadow:inset 0 0 0 80px rgba(44,105,154,.13)!important;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions[data-rate-tier="gold"] button:focus-visible{
 box-shadow:inset 0 0 0 80px rgba(75,43,2,.24)!important;
}
:where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions button:focus-visible{
 outline:3px solid #1a659b!important;outline-offset:2px!important;
}
:where(#tour_rates_accordion) .rate-select-actions .rate-native-selected-label{display:none}
@media(max-width:600px){
 :where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions{
  min-height:42px;margin:6px 0 8px!important;
 }
 :where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions button{
  min-height:42px;padding:8px 10px!important;
  border-radius:8px!important;font-size:13px!important;gap:9px;
 }
 :where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-positioned-by-date .rate-select-actions button::before{
  width:18px;height:18px;flex-basis:18px;
 }
}
/* A real button after the JetAccordion header avoids overlapping its content.
   Original card action is hidden only if the replacement was actually mounted. */
:where(#tour_rates_accordion) .jet-toggle.mad4b-rate-header-action-enabled .rate-select-actions{display:none!important}
:where(#tour_rates_accordion) .jet-toggle.mad4b-rate-header-action-enabled > .mad4b-rate-header-select{
 display:flex;justify-content:center;align-items:center;gap:10px;
 width:calc(100% - 24px);min-height:44px;margin:8px 12px 12px;
 padding:9px 14px;box-sizing:border-box;
 border:2px solid var(--e-global-color-primary,#326993);border-radius:10px;background:Canvas;color:var(--e-global-color-primary,CanvasText);
 font-family:var(--rate-lab-button-font-family,inherit);font-weight:650;
 font-size:clamp(14px,1.15vw,16px);line-height:1.25;
 position:relative;z-index:4;cursor:pointer;
}
:where(#tour_rates_accordion) .jet-toggle.mad4b-rate-header-action-enabled > .mad4b-rate-header-select[data-rate-tier="gold"]{
 border-color:var(--e-global-color-accent,#b5850c);background:Canvas;color:var(--e-global-color-primary,CanvasText)
}
:where(#tour_rates_accordion) .jet-toggle.mad4b-rate-header-action-enabled > .mad4b-rate-header-select[aria-pressed="true"]{
 background:var(--m4-tour-active,var(--e-global-color-accent,Highlight));
 color:var(--m4-tour-contrast,var(--m4-auto-contrast,HighlightText));
 box-shadow:inset 0 0 0 2px currentColor
}
:where(#tour_rates_accordion) .jet-toggle.mad4b-rate-header-action-enabled > .mad4b-rate-header-select:focus-visible{
 outline:3px solid var(--e-global-color-accent,#91cb18);outline-offset:2px
}
@media(max-width:600px){
 :where(#tour_rates_accordion) .jet-toggle.mad4b-rate-header-action-enabled > .mad4b-rate-header-select{
  min-height:44px;margin:6px 8px 10px;width:calc(100% - 16px);font-size:13px
 }
}
</style>
<?php endif; ?>
<?php });


// Native widget lifecycle: one shared, versioned script on source and company.
add_action('wp_enqueue_scripts', static function(): void {
    if (!is_singular('tours-and-activities')) return;
    $filename = 'mad4b-rate-widget-lifecycle-2.5.0-20261214.js';
    // Resolve the original asset and its URL together. Platform owns the
    // relocated file; do not copy it into Commerce or alter widget behavior.
    $path = WPMU_PLUGIN_DIR . '/assets/' . $filename;
    $url = content_url('mu-plugins/assets/' . $filename);
    if (!is_file($path) || !is_readable($path)) {
        $relative = 'mad4b-platform/legacy-mu-tree/assets/' . $filename;
        $path = WP_PLUGIN_DIR . '/' . $relative;
        $url = plugins_url($relative);
    }
    if (!is_file($path) || !is_readable($path)) return;
    wp_enqueue_script('mad4b-source-rate-actions', $url, [],
        (string) filemtime($path), true);
}, 99);


// Preserve Elementor's authored card, moving only the existing select widget
// after its dates at runtime (also after JetSmartFilters re-renders).
add_action('wp_footer',static function(){
 if(!is_singular('tours-and-activities'))return;
 ?>
<script id="rate-actions-position-by-dates-rev84">
(()=>{'use strict';
 // Visual selection state follows the shared Tour selection broker even on
 // pages without the old Booking Preview module. No Rate is generated here.
 const syncState=()=>{
  const selected=String(window.SharedPresentationSelectionV1?.getSnapshot?.().selectedRateId||'');
  document.querySelectorAll(':where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier .rate-select-actions').forEach(group=>{
   const isSelected=selected!==''&&selected===group.dataset.rateActions;
   group.dataset.selected=String(isSelected);
   const choose=group.querySelector('[data-rate-booking-rate-id]');
   const remove=group.querySelector('[data-rate-remove-rate-id]');
   if(choose){choose.hidden=isSelected;choose.setAttribute('aria-pressed',String(isSelected));}
   if(remove)remove.hidden=!isSelected;
  });
 };
 const arrange=()=>{
  document.querySelectorAll(':where(#tour_rates,#tour_rates_accordion) .tour-native-package-tier').forEach(card=>{
   const owned=selector=>Array.from(card.querySelectorAll(selector))
    .filter(node=>node.closest('.tour-native-package-tier')===card);
   const dates=owned('.tour-rate-period-row'),actions=owned('.tour-rate-native-actions');
   if(dates.length!==1||actions.length!==1)return;
   const dateRow=dates[0],widget=actions[0];
   if(!dateRow.parentElement||dateRow.contains(widget)||widget.contains(dateRow))return;
   if(widget.previousElementSibling!==dateRow){
    dateRow.insertAdjacentElement('afterend',widget);
   }
   widget.classList.add('rate-positioned-by-date');
  });
  syncState();
 };
 let queued=false;
 const schedule=()=>{
  if(queued)return;
  queued=true;
  requestAnimationFrame(()=>{queued=false;arrange();});
 };
 arrange();
 new MutationObserver(records=>{
  if(records.some(r=>r.addedNodes.length))schedule();
 }).observe(document.body,{childList:true,subtree:true});
 document.addEventListener('jet-filter-content-rendered',schedule);
 document.addEventListener('shared-presentation-selection-changed',syncState);
 document.addEventListener('shared-presentation-rehydration-requested',schedule);
 window.addEventListener('load',schedule,{once:true});
})();
</script>
<?php },60);
