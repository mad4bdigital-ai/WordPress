<?php
/** Native JetSmartFilters options bounded to the verified destination discovery set. */
defined('ABSPATH')||exit;
if((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED))return;

require_once __DIR__.'/registry-destination-activity-count.php';

add_filter('jet-smart-filters/filters/filter-options',static function($options,$filter_id){
 if(!in_array((int)$filter_id,[67261,67262],true))return $options;
 $current=registry_destination_activity_current_term();
 if(!$current)return [''=>__('Select…','default')];
 $available=registry_destination_activity_ids($current);
 if(!$available)return [''=>__('Select…','default')];
 $keep=[];
 if((int)$filter_id===67262){
  foreach(registry_destination_activity_descendants($current) as $child){
   // Only expose an option with at least one eligible activity in its subtree.
   if(registry_destination_activity_ids($child))$keep[$child]=true;
  }
 }else{
  foreach($available as $post_id){
   $terms=wp_get_post_terms($post_id,'tour-styles',['fields'=>'ids']);
   if(is_wp_error($terms))continue;
   foreach($terms as $id)$keep[(int)$id]=true;
  }
 }
 $filtered=[];
 foreach((array)$options as $key=>$value){
  if((string)$key==='' || (is_array($value)&&($value['value']??false)==='')){
   $filtered[$key]=$value;continue;
  }
  $v=is_array($value)?($value['value']??null):$key;
  if($v!==null && isset($keep[(int)$v]))$filtered[$key]=$value;
 }
 return $filtered;
},35,2);

/**
 * JetSmartFilters mixed mode replaces Listing Grid items over AJAX while
 * Elementor's original Query Count dynamic tag sits outside that provider.
 * Preserve the native Elementor widget, and synchronize its *visible-items*
 * count after a supported native provider redraw. No CSS/alternate renderer.
 */
add_action('wp_footer',static function():void{
 if(!is_tax('destinations')||!registry_destination_activity_current_term())return;
?>
<script id="registry-destination-activity-count-bridge">
(function(){
  function init(){
    const root=document.querySelector('.registry-destination-activities');
    if(!root)return;
    const label=root.querySelector('.jet-listing-dynamic-field__content');
    if(!label)return;
    const lang=(document.documentElement.getAttribute('lang')||'en').toLowerCase();
    const ar=lang.startsWith('ar');
    let pending=false;
    function refresh(){
      pending=false;
      const count=root.querySelectorAll('.jet-listing-grid__item').length;
      const txt=ar?'عرض '+count.toLocaleString('ar-EG')+' من الأنشطة':
        'Showing '+count.toLocaleString('en-US')+' '+(count===1?'activity':'activities');
      if(label.textContent.trim()!==txt)label.textContent=txt;
    }
    function schedule(){
      if(!pending){pending=true;requestAnimationFrame(refresh);}
    }
    new MutationObserver(function(mutations){
      for(const m of mutations){
        const target=m.target.nodeType===1?m.target:m.target.parentElement;
        if(target && target.closest('.jet-listing-grid')){
          schedule();return;
        }
        if(Array.from(m.addedNodes).some(n=>n.nodeType===1 &&
            (n.matches?.('.jet-listing-grid__items,.jet-listing-grid__item') ||
             n.querySelector?.('.jet-listing-grid__items,.jet-listing-grid__item')))){
          schedule();return;
        }
      }
    }).observe(root,{childList:true,subtree:true});
    schedule();
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});
  else init();
})();
</script>
<?php
},150);
