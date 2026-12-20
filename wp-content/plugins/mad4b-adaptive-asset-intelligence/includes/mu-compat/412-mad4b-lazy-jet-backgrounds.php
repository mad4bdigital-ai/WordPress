<?php
/**
 * Plugin Name: MAD4B — Visible Listing Background Loading
 * Version: 1.1.0
 * Description: Tenant-aware lazy loading for noncritical JetEngine image backgrounds on public homepages.
 */
defined('ABSPATH') || exit;
final class MAD4B_Visible_Listing_Backgrounds_V1 {
    public static function enabled(): bool {
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || is_user_logged_in()) return false;
        // Tenant-local option and verified MAD4B first-paint context determine eligibility.
        // Never assume one tenant's hostname, term IDs, language list, or homepage slug.
        if (!class_exists('MAD4B_Shared_First_Paint_Performance', false)) return false;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') return false;
        $probe = isset($_GET['mad4b_lazy_card_probe']) ? (string)$_GET['mad4b_lazy_card_probe'] : null;
        if ($probe === '0') return false; // Temporary A/B comparison, never turns off for other pages.
        if ($probe !== '1' && get_option('mad4b_perf_lazy_jet_backgrounds_v1','off') !== 'on') return false;

        return MAD4B_Shared_First_Paint_Performance::home_view();
    }
    public static function boot():void {
        if (!self::enabled())return;
        echo <<<'HTML'
<script id="mad4b-card-bg-lazy-init" data-no-optimize="1">
(function(){
  var root=document.documentElement;
  if(!('IntersectionObserver' in window))return;
  root.classList.add('mad4b-card-bg-lazy');
  function init(){
    try {
      var cards=document.querySelectorAll('.jet-listing-grid__item');
      var stats={total:cards.length,activated:0};
      window.mad4bCardBgStats=stats;
      var observer=new IntersectionObserver(function(entries){
        for(var i=0;i<entries.length;i++){
          var e=entries[i];
          if(e.isIntersecting){
            if(!e.target.hasAttribute('data-mad4b-card-bg-ready')){
              e.target.setAttribute('data-mad4b-card-bg-ready','1');stats.activated++;
            }
            observer.unobserve(e.target);
          }
        }
      },{rootMargin:'350px 0px',threshold:0.01});
      var seen=new WeakSet();
      for(var j=0;j<cards.length;j++){seen.add(cards[j]);observer.observe(cards[j]);}
      // JetEngine AJAX may append listing cards after DOMContentLoaded.
      // Observe only later DOM additions: never activate cards during parser layout.
      if('MutationObserver' in window && document.body){
        var mo=new MutationObserver(function(records){
          function register(card){
            if(seen.has(card))return;
            seen.add(card);stats.total++;
            observer.observe(card);
          }
          for(var a=0;a<records.length;a++){
            var nodes=records[a].addedNodes;
            for(var b=0;b<nodes.length;b++){
              var node=nodes[b];
              if(node.nodeType!==1)continue;
              if(node.matches('.jet-listing-grid__item'))register(node);
              if(node.childElementCount){
                var added=node.querySelectorAll('.jet-listing-grid__item');
                for(var c=0;c<added.length;c++)register(added[c]);
              }
            }
          }
        });
        mo.observe(document.body,{childList:true,subtree:true});
      }
      if(!cards.length)root.classList.remove('mad4b-card-bg-lazy');
    }catch(err){root.classList.remove('mad4b-card-bg-lazy');}
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});
  else init();
})();
</script>
HTML;
        $raw_selectors = get_option('mad4b_perf_card_bg_lazy_selectors_v1', []);
        if (!is_array($raw_selectors)) {
            $raw_selectors = [];
        }
        $raw_selectors = apply_filters('mad4b/perf/card_bg_lazy_selectors', $raw_selectors);
        $safe_selectors = ['[data-mad4b-card-bg-target]'];
        if (is_array($raw_selectors)) {
            foreach ($raw_selectors as $sel) {
                $sel = trim((string) $sel);
                if ($sel !== '' && preg_match('/^[.#a-zA-Z0-9_-]+$/', $sel)) {
                    $safe_selectors[] = $sel;
                }
            }
        }
        $selector_list = implode(',', array_values(array_unique($safe_selectors)));
        echo '<style id="mad4b-card-bg-lazy-css" data-no-optimize="1">' . "
"
            . 'html.mad4b-card-bg-lazy .jet-listing-grid__item:not([data-mad4b-card-bg-ready]) :is(' . $selector_list . '),' . "
"
            . 'html.mad4b-card-bg-lazy .jet-listing-grid__item:not([data-mad4b-card-bg-ready]) :is(' . $selector_list . ') > .elementor-motion-effects-container > .elementor-motion-effects-layer' . "
"
            . '{background-image:none!important}' . "
"
            . "</style>
";
    }

    /**
     * Per-company immutable selection of offscreen Elementor section backgrounds.
     * Config is a typed policy (Elementor IDs + mode), never user-supplied CSS.
     */
    private static function section_background_policy(): array {
        if (!self::enabled()) return [];
        $input=get_option('mad4b_perf_home_section_background_policy_v2',[]);
        if (!is_array($input) || count($input)>16) return [];
        $items=[]; $seen=[];
        foreach ($input as $candidate) {
            if (!is_array($candidate)) continue;
            $id=strtolower((string)($candidate['elementor_id']??''));
            $mode=(string)($candidate['mode']??'');
            if (!preg_match('/^[a-f0-9]{5,16}$/D',$id)
                || !in_array($mode,['self','before','after','cta-bg'],true)
                || isset($seen[$id])) continue;
            $seen[$id]=true;
            $items[]=['elementor_id'=>$id,'mode'=>$mode];
        }
        return $items;
    }

    public static function boot_section_backgrounds(): void {
        $policy=self::section_background_policy();
        if (!$policy) return;
        $ids=[]; $rules=[];
        foreach($policy as $record) {
            $id=$record['elementor_id'];
            $ids[]=$id;
            $selector='html.mad4b-section-bg-lazy .elementor-element-'.$id
                .':not([data-mad4b-section-bg-ready])';
            switch ($record['mode']) {
                case 'before': $selector.='::before';break;
                case 'after': $selector.='::after';break;
                case 'cta-bg': $selector.=' .elementor-cta__bg';break;
                default:break;
            }
            $rules[]=$selector.'{background-image:none!important}';
        }
        $json=wp_json_encode($ids,JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) return;
        // Runs before any Elementor DOM is parsed: CSS backgrounds are not
        // fetched until the section enters an observer near-viewport margin.
        // If JS or IntersectionObserver is unavailable the original CSS wins.
        echo '<script id="mad4b-section-bg-lazy-init" data-no-optimize="1">';
        echo '(function(){"use strict";'
            .'var root=document.documentElement;'
            .'if(!window.IntersectionObserver||!window.matchMedia'
            .'||!matchMedia("(max-width:767px)").matches)return;'
            .'root.classList.add("mad4b-section-bg-lazy");'
            .'var ids='.$json.';'
            .'function init(){try{'
            .'var selector=ids.map(function(id){return ".elementor-element-"+id;}).join(",");'
            .'var nodes=document.querySelectorAll(selector);'
            .'if(!nodes.length){root.classList.remove("mad4b-section-bg-lazy");return;}'
            .'var stats={total:nodes.length,revealed:0};window.mad4bSectionBgStats=stats;'
            .'var observer=new IntersectionObserver(function(entries){'
            .'entries.forEach(function(entry){if(!entry.isIntersecting)return;'
            .'if(!entry.target.hasAttribute("data-mad4b-section-bg-ready")){'
            .'entry.target.setAttribute("data-mad4b-section-bg-ready","1");stats.revealed++;}'
            .'observer.unobserve(entry.target);'
            .'});'
            .'},{rootMargin:"450px 0px",threshold:0.01});'
            .'nodes.forEach(function(node){observer.observe(node);});'
            .'}catch(err){root.classList.remove("mad4b-section-bg-lazy");}}'
            .'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",init,{once:true});'
            .'else init();'
            .'})();';
        echo '</script>'.PHP_EOL;
        echo '<style id="mad4b-section-bg-lazy-css" data-no-optimize="1">'
            .'@media(max-width:767px){'.implode('',$rules).'}'
            .'</style>'.PHP_EOL;
    }

}
add_action('wp_head',['MAD4B_Visible_Listing_Backgrounds_V1','boot_section_backgrounds'],-1);
add_action('wp_head',['MAD4B_Visible_Listing_Backgrounds_V1','boot'],0);
