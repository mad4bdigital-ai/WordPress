<?php
/**
 * Plugin Name: MAD4B — Portable Rate Program Policy
 * Description: Cruise-only JetEngine Rate Program selection; neutral default and exact Tour inheritance.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Rate_Program_Policy_V1', false)) {
final class MAD4B_Rate_Program_Policy_V1 {
 const META='related_program_term_id';
 const LINK='related_tour_id';
 const TAX='programs';
 const MODE='cruise_tour';
 static function linked_tour(int $rate):int {
  if($rate<=0||get_post_type($rate)!=='tour-rates')return 0;
  $tour=absint(get_post_meta($rate,self::LINK,true));
  return $tour && get_post_type($tour)==='tours-and-activities'?$tour:0;
 }
 static function tour_is_cruise(int $tour):bool {
  if($tour<=0||get_post_type($tour)!=='tours-and-activities')return false;
  if((string)get_post_meta($tour,'tour_mode',true)===self::MODE)return true;
  // Some older WPML translations retained the generic 'tour' mode. A
  // verified published sibling with a canonical cruise_tour mode is enough
  // for *read-only Program inheritance*, not a metadata or pricing write.
  if(!class_exists('MAD4B_Cruise_Program_Context_V1',false))return false;
  $family=MAD4B_Cruise_Program_Context_V1::family($tour);
  if(!$family||!in_array($tour,array_values($family),true))return false;
  $canonical=MAD4B_Cruise_Program_Context_V1::canonical($tour);
  return $canonical>0 && get_post_status($canonical)==='publish'
    && (string)get_post_meta($canonical,'tour_mode',true)===self::MODE;
 }
 static function valid_program(int $term):bool {
  if(!$term)return false;
  $t=get_term($term,self::TAX);
  return $t instanceof WP_Term && $t->taxonomy===self::TAX;
 }
 static function inherited_program(int $tour):int {
  if(!self::tour_is_cruise($tour))return 0;
  // Canonical shared program belongs to the WPML Tour family. The selected
  // language may have a different Post ID or no local program taxonomy link.
  // Only a *unique, explicitly linked* family Program is inheritable; a
  // catalog suggestion must never become a stored Rate selection.
  if(class_exists('MAD4B_Cruise_Program_Context_V1',false)){
   $context=MAD4B_Cruise_Program_Context_V1::resolve($tour);
   if(($context['selection_status']??'')==='selected'
      &&($context['selected_by']??'')==='tour_explicit_unique'){
    $candidate=absint($context['selected_program_id']??0);
    if(self::valid_program($candidate)){
     $lang=apply_filters('wpml_element_language_code',null,
      ['element_id'=>$tour,'element_type'=>'post_tours-and-activities']);
     if(is_string($lang)&&$lang!==''){
      $translation=absint(apply_filters('wpml_object_id',$candidate,self::TAX,true,$lang));
      if(self::valid_program($translation))return $translation;
     }
     return $candidate;
    }
   }
   // A family with conflicting Program assignments must remain neutral.
   if(($context['selection_status']??'')==='tour_program_choice_required')return 0;
  }
  $ids=[];
  $related=wp_get_object_terms($tour,self::TAX,['fields'=>'ids']);
  if(!is_wp_error($related))foreach($related as $id)if(self::valid_program((int)$id))$ids[(int)$id]=true;
  $meta=get_post_meta($tour,'related_program_terms',true);
  foreach((is_array($meta)?$meta:[]) as $item){
   $id=is_array($item)?absint($item['term_id']??$item['value']??0):absint($item);
   if(self::valid_program($id))$ids[$id]=true;
  }
  return count($ids)===1?(int)array_key_first($ids):0;
 }
 static function effective(int $rate):array {
  $tour=self::linked_tour($rate);
  if(!self::tour_is_cruise($tour))return ['eligible'=>false,'term_id'=>0,'source'=>'not_cruise'];
  $explicit=absint(get_post_meta($rate,self::META,true));
  if(self::valid_program($explicit))return ['eligible'=>true,'term_id'=>$explicit,'source'=>'rate_override'];
  $inherit=self::inherited_program($tour);
  return ['eligible'=>true,'term_id'=>$inherit,'source'=>$inherit?'linked_tour':'neutral'];
 }
 static function reconcile_on_save(int $rate,$post=null):void {
  if(!$rate||wp_is_post_revision($rate)||wp_is_post_autosave($rate)||get_post_type($rate)!=='tour-rates')return;
  $raw=get_post_meta($rate,self::META,true);if($raw===''||$raw===null)return;
  $tour=self::linked_tour($rate);
  if(!self::tour_is_cruise($tour)||!self::valid_program(absint($raw))){
   delete_post_meta($rate,self::META);
   // Rate prices, seasonal relationships and quote state are never touched.
  }
 }
 static function ajax_context():void {
  if(!current_user_can('edit_posts'))wp_send_json_error(['code'=>'forbidden'],403);
  check_ajax_referer('mad4b_rate_program_admin_v1','nonce');
  $tour=absint($_POST['tour_id']??0);
  $eligible=self::tour_is_cruise($tour);
  wp_send_json_success(['eligible'=>$eligible,'inherited_program'=>$eligible?self::inherited_program($tour):0]);
 }
 static function admin_assets($hook):void {
  if(!in_array($hook,['post.php','post-new.php'],true))return;
  $screen=function_exists('get_current_screen')?get_current_screen():null;
  if(!$screen||$screen->post_type!=='tour-rates')return;
  $rate=absint($_GET['post']??0);$tour=self::linked_tour($rate);
  $data=['ajaxUrl'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('mad4b_rate_program_admin_v1'),
   'initialTour'=>$tour,'initialCruise'=>self::tour_is_cruise($tour),
   'labelNoCruise'=>'Program is available only for Cruise Tours. Choose a linked cruise tour first.',
   'labelInheritance'=>'Blank = inherit one Program from the linked Cruise Tour when available, otherwise Not specified.'];
  wp_register_script('mad4b-rate-program-admin-v1',false,[], '1.0.0',true);
  wp_enqueue_script('mad4b-rate-program-admin-v1');
  wp_add_inline_script('mad4b-rate-program-admin-v1','window.MAD4BRateProgramV1='.wp_json_encode($data).';','before');
  wp_add_inline_script('mad4b-rate-program-admin-v1',self::admin_js());
 }
 private static function admin_js():string {return <<<'JS'
(function(){'use strict';
const cfg=window.MAD4BRateProgramV1;if(!cfg)return;
let seenTour=null,seq=0,program=null,wrap=null,lastChecked=null;
function field(key){return document.querySelector('select[name="'+key+'"],input[name="'+key+'"],select[name="jet_engine_meta['+key+']"],input[name="jet_engine_meta['+key+']"],select[id="'+key+'"],input[id="'+key+'"]');}
function rowOf(el){return el.closest('.cx-vui-component,.jet-engine-meta-box__field,.jet-engine-meta-field,.cx-control,tr')||el.parentElement;}
function notice(row,msg){let el=row.querySelector('.mad4b-rate-program-note');if(!el){el=document.createElement('small');el.className='mad4b-rate-program-note';el.style.cssText='display:block;margin-top:6px;color:#516375;font-size:12px;';row.appendChild(el);}if(el.textContent!==msg)el.textContent=msg;}
function apply(isCruise){if(!program||!document.contains(program))return;wrap=rowOf(program); if(!wrap)return;
 if(isCruise){wrap.style.display='';program.disabled=false;notice(wrap,cfg.labelInheritance);}
 else{program.value='';program.disabled=true;wrap.style.display='none';}
}
function scan(){program=field('related_program_term_id');const link=field('related_tour_id');if(!program)return;
 const parsed=link?parseInt(link.value,10)||0:cfg.initialTour||0;
 if(parsed===seenTour&&lastChecked!==null){apply(lastChecked);return;}
 seenTour=parsed;lastChecked=null;const current=++seq;if(!parsed){lastChecked=false;apply(false);return;}
 if(parsed===cfg.initialTour){lastChecked=!!cfg.initialCruise;apply(lastChecked);return;}
 const data=new FormData();data.append('action','mad4b_rate_program_tour_context_v1');data.append('nonce',cfg.nonce);data.append('tour_id',String(parsed));
 fetch(cfg.ajaxUrl,{method:'POST',credentials:'same-origin',body:data}).then(r=>r.json()).then(res=>{if(current!==seq)return;lastChecked=!!(res&&res.success&&res.data&&res.data.eligible);apply(lastChecked);}).catch(()=>{if(current===seq){lastChecked=false;apply(false);}});
}
let pending=false;function schedule(){if(pending)return;pending=true;requestAnimationFrame(()=>{pending=false;scan();});}
document.addEventListener('change',e=>{if(e.target&&e.target.matches('select,input'))schedule();},true);
document.addEventListener('DOMContentLoaded',schedule);
if(document.readyState!=='loading')schedule();
new MutationObserver(schedule).observe(document.documentElement,{childList:true,subtree:true});
})();
JS;}
 static function cli($args):void {
  $mode=$args[0]??'audit';if($mode!=='audit')WP_CLI::error('Only read-only audit supported');
  global $wpdb;$rows=$wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='tour-rates' AND post_status IN ('publish','draft')");
  $out=['site'=>home_url(),'rates'=>count($rows),'cruise_rates'=>0,'noncruise_program_values'=>[],'cruise_without_program'=>[],'inherited'=>0];
  foreach($rows as $r){$id=(int)$r;$v=get_post_meta($id,self::META,true);$is=self::tour_is_cruise(self::linked_tour($id));if($is){++$out['cruise_rates'];$info=self::effective($id);if(($info['source']??'')==='linked_tour')++$out['inherited'];if(!$info['term_id']&&count($out['cruise_without_program'])<12)$out['cruise_without_program'][]=$id;}elseif($v!==''&&$v!==null&&count($out['noncruise_program_values'])<12)$out['noncruise_program_values'][]=$id;}
  $schemaRow=$wpdb->get_row("SELECT id,meta_fields FROM {$wpdb->prefix}jet_post_types WHERE slug='tour-rates' LIMIT 1",ARRAY_A);
  $f=null;foreach((array)maybe_unserialize($schemaRow['meta_fields']??'') as $candidate){if(($candidate['name']??'')===self::META){$f=$candidate;break;}}
  $queryId=absint($f['query_id']??0);
  $queryRow=$queryId?$wpdb->get_row($wpdb->prepare("SELECT args,status FROM {$wpdb->prefix}jet_post_types WHERE id=%d",$queryId),ARRAY_A):null;
  $qa=maybe_unserialize($queryRow['args']??'');
  $out['schema']=['cpt_id'=>(int)($schemaRow['id']??0),'query_id'=>$queryId,
    'query_contract'=>$qa['query_id']??'', 'taxonomy'=>$qa['terms']['taxonomy']??[],
    'neutral_default'=>(string)($f['default_val']??'UNSET')==='','placeholder'=>$f['placeholder']??'',
    'valid'=>($qa['query_id']??'')==='mad4b_rate_cruise_program_terms_v1'
       && in_array('programs',(array)($qa['terms']['taxonomy']??[]),true)
       && isset($f['default_val']) && $f['default_val']==='' && !empty($f['placeholder'])];
  WP_CLI::line(wp_json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
 }
 static function boot():void {
  add_action('save_post_tour-rates',[__CLASS__,'reconcile_on_save'],999,2);
  add_action('wp_ajax_mad4b_rate_program_tour_context_v1',[__CLASS__,'ajax_context']);
  add_action('admin_enqueue_scripts',[__CLASS__,'admin_assets'],20);
  if(defined('WP_CLI')&&WP_CLI&&class_exists('WP_CLI'))WP_CLI::add_command('mad4b rate-program',[__CLASS__,'cli']);
 }
}
MAD4B_Rate_Program_Policy_V1::boot();
}
