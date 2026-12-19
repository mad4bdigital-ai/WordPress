<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Bidirectional discovery of Tours, Stays and Transport without changing
 * JetEngine relations or inventing rate, inventory or checkout authority.
 * All source post type mappings are neutral. */
function destination_local_term($id){
 $term=get_term(absint($id),'destinations');
 if(!$term instanceof \WP_Term||is_wp_error($term))return null;
 $seen=[];$depth=0;$parent=(int)$term->parent;
 while($parent&&$depth<16){
  if(isset($seen[$parent]))return null;
  $seen[$parent]=true;$ancestor=get_term($parent,'destinations');
  if(!$ancestor instanceof \WP_Term||is_wp_error($ancestor))return null;
  $depth++;$parent=(int)$ancestor->parent;
 }
 // Depth >=2 identifies a locality below country (e.g. Africa / Egypt / Cairo).
 return $depth>=2?['id'=>$term->term_id,'name'=>$term->name,'depth'=>$depth]:null;
}
function destination_post_public($id,$type){
 $post=get_post(absint($id));
 if(!$post||$post->post_type!==$type||$post->post_status!=='publish'||
  $post->post_password!==''||get_post_meta($post->ID,'_booking_experience_qa_pricing_fixture',true)!=='')return false;
 return true;
}
function destination_source_terms($post_id){
 $terms=wp_get_object_terms(absint($post_id),'destinations',['fields'=>'ids']);
 if(is_wp_error($terms)||!is_array($terms))return [];
 $unique=[];
 foreach($terms as $id){$local=destination_local_term($id);if($local)$unique[$local['id']]=$local;}
 return array_values($unique);
}
/** A locality may optionally include children, but never broaden to country. */
function discovery_location_matches($assigned,$target,$policy='exact_locality'){
 $assigned=absint($assigned);$target=absint($target);
 if(!$assigned||!$target||!destination_local_term($assigned)||!destination_local_term($target))return false;
 if($assigned===$target)return true;
 if($policy!=='locality_and_subareas')return false;
 $current=get_term($assigned,'destinations');$seen=[];
 for($depth=0;$depth<16&&$current instanceof \WP_Term&&$current->parent;$depth++){
  $parent=absint($current->parent);
  if(isset($seen[$parent]))return false;
  if($parent===$target)return true;
  $seen[$parent]=true;$current=get_term($parent,'destinations');
 }
 return false;
}
function destination_candidate_ids($post_type,$destination_id,$limit=65){
 if(!in_array($post_type,['tours-and-activities','properties','transportations'],true))return [];
 $policy=discovery_settings()['location_policy'];
 $posts=get_posts(['post_type'=>$post_type,'post_status'=>'publish','posts_per_page'=>min($limit,500),
  'fields'=>'ids','suppress_filters'=>true,'orderby'=>'ID','order'=>'ASC',
  'tax_query'=>[['taxonomy'=>'destinations','field'=>'term_id','terms'=>[$destination_id],
   'include_children'=>$policy==='locality_and_subareas']]]);
 $ids=[];$lang=(string)apply_filters('wpml_current_language',null);$trids=[];
 foreach($posts as $id){
  if(!destination_post_public($id,$post_type))continue;
  if($lang!==''&&$lang!=='all'&&has_filter('wpml_post_language_details')){
   $info=apply_filters('wpml_post_language_details',null,$id);
   if(is_array($info)&&!empty($info['language_code'])&&$info['language_code']!==$lang)continue;
  }
  if(has_filter('wpml_element_trid')){
   $trid=apply_filters('wpml_element_trid',null,$id,'post_'.$post_type);
   if($trid&&isset($trids[$trid]))continue;
   if($trid)$trids[$trid]=true;
  }
  $matches=false;
  foreach(destination_source_terms($id) as $local)
   if(discovery_location_matches($local['id'],$destination_id,$policy)){$matches=true;break;}
  if(!$matches)continue;
  $ids[]=(int)$id;
 }
 return $ids;
}
function destination_rate_coverage($tour_id,$travel_day=null){
 $rate_ids=get_posts(['post_type'=>'tour-rates','post_status'=>'publish','posts_per_page'=>1000,'no_found_rows'=>true,
  'fields'=>'ids','meta_key'=>'related_tour_id','meta_value'=>absint($tour_id),
  'suppress_filters'=>false]);
 $after=$travel_day?strtotime($travel_day.' 00:00:00 UTC'):time();
 foreach($rate_ids as $id){
  if(!destination_post_public($id,'tour-rates'))continue;
  if((int)get_post_meta($id,'related_tour_id',true)!==(int)$tour_id)continue;
  if((string)get_post_meta($id,'avilabile_status',true)!=='1'||
   in_array(strtolower((string)get_post_meta($id,'stop_sale',true)),['1','true','yes'],true))continue;
  $from=(int)get_post_meta($id,'tour_rate_start_date',true);
  $to=(int)get_post_meta($id,'tour_rate_end_date',true);
  if($to<=0||$to<$after||($from>0&&$from>$to))continue;
  return ['rate_id'=>(int)$id,'status'=>'rate_window_only_not_departure','date_eligible'=>false];
 }
 return ['rate_id'=>null,'status'=>'inquiry_only','date_eligible'=>false];
}
/** Collect canonical Tour Rate links from original OR and multi-stage policies. */
function destination_rate_component_ids($rate_id,$kind){
 if(!in_array($kind,['property','transportation'],true))return [];
 $ids=[];
 if(function_exists('shared_product_rate_related_options')){
  $related=\shared_product_rate_related_options(absint($rate_id));
  if(is_array($related)){
   if($kind==='property')foreach($related['properties']??[] as $row)$ids[]=absint($row['id']??0);
   if($kind==='transportation')foreach($related['transportation']??[] as $entries)
    foreach($entries as $row)$ids[]=absint($row['id']??0);
  }
 }
 if(function_exists(__NAMESPACE__.'\\tour_stay_rate_plan')){
  $plan=tour_stay_rate_plan(absint($rate_id));
  if(is_array($plan)&&($plan['mode']??'')==='multi_stage'){
   foreach($plan['stages'] as $stage){
    $extras=$kind==='property'?($stage['properties']??[]):($stage['transport_ids']??[]);
    foreach($extras as $id)$ids[]=absint($id);
   }
  }
 }
 return array_values(array_unique(array_filter($ids)));
}
function destination_direct_tour_links($source_type,$source_id,$tour_ids){
 if(!in_array($source_type,['property','transportation'],true)||!$source_id)return [];
 $map=[];
 // Rate metadata is authoritative. Do not create reverse meta or copy data.
 foreach(array_slice($tour_ids,0,65) as $tour_id){
  $rates=get_posts(['post_type'=>'tour-rates','post_status'=>'publish','posts_per_page'=>1000,'no_found_rows'=>true,
   'fields'=>'ids','meta_key'=>'related_tour_id','meta_value'=>$tour_id,
   'suppress_filters'=>true]);
  foreach($rates as $rate_id){
   if(!destination_post_public($rate_id,'tour-rates')||
       (int)get_post_meta($rate_id,'related_tour_id',true)!==$tour_id)continue;
   if(!function_exists('shared_product_rate_related_options'))continue;
   $related=\shared_product_rate_related_options($rate_id);
   if(is_wp_error($related)||!is_array($related))continue;
   $matched=in_array($source_id,destination_rate_component_ids($rate_id,$source_type),true);
   if($matched){$map[$tour_id]=['kind'=>'explicit_tour_rate_relation','rate_id'=>(int)$rate_id];break;}
  }
 }
 return $map;
}
/** Ranking is a display choice, not approval or price authority. */
function destination_sort_recommendations(&$list,$settings){
 usort($list,static function($a,$b)use($settings){
  $explicit=static fn($row)=>($row['relation']??'')==='explicit_tour_rate_relation'?1:0;
  $coverage=static fn($row)=>!empty($row['rate_reference_id'])?1:0;
  $priority=match($settings['priority']){
   'explicit_first'=>$explicit($b)<=>$explicit($a),
   'rate_window_first'=>$coverage($b)<=>$coverage($a),
   default=>0,
  };
  if($priority)return $priority;
  return match($settings['sort']){
   'title_asc'=>strnatcasecmp($a['title'],$b['title'])?:($a['id']<=>$b['id']),
   'title_desc'=>strnatcasecmp($b['title'],$a['title'])?:($a['id']<=>$b['id']),
   default=>$a['id']<=>$b['id'],
  };
 });
}
/** Supplier content is permitted only if independently licensed, approved,
 * mapped to a published local product in this exact destination, and the
 * corresponding service remains permitted for discovery. */
function destination_authorized_supplier_offers($destination_id,$settings,$limit,$language,$surface,$permitted){
 if($settings['suppliers']!=='authorized_mapped'||!function_exists(__NAMESPACE__.'\\supplier_catalog_preview'))return [];
 // Supplier targeting requires a verified server-approved market. Do not
 // infer an Egyptian market from a default when the customer selected another.
 $context=function_exists('recommendation_context')?\recommendation_context():[];
 $market=is_array($context)?(string)($context['market_country']??''):'';
 if(!preg_match('/^[A-Z]{2}$/D',$market))return [];
 $types=['tour'=>'tours','activity'=>'tours','package'=>'tours',
  'accommodation'=>'properties','transportation'=>'transportations'];
 $result=[];$seen=[];
 foreach($types as $kind=>$service){
  if(!discovery_target_allowed($surface,$service)||!call_user_func($permitted,$service))continue;
  $entries=supplier_catalog_preview($market,in_array($language,['','all'],true)?'en':$language,$kind);
  if(is_wp_error($entries)||!is_array($entries))continue;
  foreach(array_slice($entries['items']??[],0,15) as $entry){
   $id=absint($entry['mapped_product_id']??0);
   if(!$id||!isset($entry['product_integration'])||!is_array($entry['product_integration']))continue;
   if(!destination_post_public($id,get_post_type($id)))continue;
   $match=false;
   foreach(destination_source_terms($id) as $loc)
    if(discovery_location_matches($loc['id'],$destination_id,$settings['location_policy'])){$match=true;break;}
   if(!$match)continue;
   $identity=(string)$entry['supplier_id'].':'.(string)$entry['supplier_product_id'];
   if(isset($seen[$identity]))continue;
   $seen[$identity]=true;
   $result[]=['id'=>$id,'title'=>$entry['title'],'supplier_name'=>$entry['supplier_name'],
    'supplier_id'=>$entry['supplier_id'],'supplier_product_id'=>$entry['supplier_product_id'],
    'product_type'=>$kind,'relation'=>'licensed_supplier_mapped_locality',
    'url'=>null,'pricing_status'=>'supplier_quote_required',
    'price_approved'=>false,'availability_confirmed'=>false,'checkout_ready'=>false];
  }
 }
 usort($result,static fn($a,$b)=>strnatcasecmp($a['title'],$b['title']));
 return array_slice($result,0,$limit);
}
function destination_discovery($args=[]){
 if(!is_array($args))return new \WP_Error('destination_request_invalid');
 $source_type=(string)($args['source_type']??'');
 $source_id=absint($args['source_id']??0);
 $types=['tour'=>'tours-and-activities','property'=>'properties','transportation'=>'transportations'];
 $destination_id=absint($args['destination_id']??0);
 $follow_on=(string)($args['follow_on_after']??'');
 $settings=discovery_settings();
 $surface=discovery_surface_for_source($source_type);
 // This display context is not checkout nationality verification. Explicit
 // approved Market Profiles and manual passport selections are separate.
 $audience=function_exists('recommendation_context')?\recommendation_context():[];
 if(!is_array($audience))$audience=[];
 if(!discovery_enabled($surface))return new \WP_Error('destination_discovery_disabled');
 $limit=filter_var($args['limit']??$settings['limit'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>12]]);
 if($limit!==false)$limit=min((int)$limit,$settings['limit']);
 if(!$limit||($source_type!==''&&!isset($types[$source_type]))||
    ($source_type===''&&$source_id!==0)||($source_type!==''&&$source_id===0))
  return new \WP_Error('destination_request_invalid');
 if($follow_on===' '||($settings['date_policy']==='future_required'&&$follow_on===''))
  return new \WP_Error('destination_follow_on_date_required');
 if($follow_on!==''){
  $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$follow_on,new \DateTimeZone('UTC'));
  $today=\DateTimeImmutable::createFromFormat('!Y-m-d',wp_date('Y-m-d'),new \DateTimeZone('UTC'));
  if(!$date||$date->format('Y-m-d')!==$follow_on||!$today||$date<$today||
     (int)$today->diff($date)->format('%a')>$settings['date_horizon_days'])
   return new \WP_Error('destination_follow_on_date_invalid');
 }
 $source_terms=[];
 if($source_type!==''){
  if(!destination_post_public($source_id,$types[$source_type]))return new \WP_Error('destination_source_not_public');
  $source_terms=destination_source_terms($source_id);
  if(!$source_terms)return new \WP_Error('destination_source_locality_missing');
 }
 if($destination_id===0){
  if(count($source_terms)!==1)return new \WP_Error('destination_specific_locality_required');
  $destination_id=$source_terms[0]['id'];
 }
 $location=destination_local_term($destination_id);
 if(!$location)return new \WP_Error('destination_locality_invalid');
 if($source_type!==''){
  $matchedSource=false;
  foreach($source_terms as $local)
   if(discovery_location_matches($local['id'],$destination_id,$settings['location_policy'])){$matchedSource=true;break;}
  if(!$matchedSource)return new \WP_Error('destination_source_locality_mismatch');
 }
 $permitted=static fn($type)=>!function_exists('service_channel_allowed')||
  \service_channel_allowed($type,'destination_discovery');
 // Cache a bounded, non-authoritative presentation projection only. Changing
 // Service Activation or current WPML language changes the cache namespace.
 $modes=function_exists('service_channel_mode')?[
  \service_channel_mode('tours'),\service_channel_mode('properties'),
  \service_channel_mode('transportations')]:[];
 $language=(string)apply_filters('wpml_current_language',null);
 $cache_key='bdv6_'.md5(wp_json_encode([$source_type,$source_id,$destination_id,
  $follow_on,$limit,$modes,$language,get_locale(),$settings,
  $audience['market_profile_id']??'',$audience['passport_manual']??'',
  $audience['passport_auto']??'',
  get_option('service-activation',[])['discovery_nationality_gate']??'manual_only',
  get_option('service-activation',[])['discovery_market_gate']??'approved_profile']));
 $cached=get_transient($cache_key);
 if(is_array($cached)&&($cached['schema']??'')==='booking.destination-discovery.v1')return $cached;
 $tour_ids=$permitted('tours')&&discovery_target_allowed($surface,'tours')
  ?destination_candidate_ids('tours-and-activities',$destination_id):[];
 $linked=destination_direct_tour_links($source_type,$source_id,$tour_ids);
 $tours=[];
 foreach($tour_ids as $id){
  if($source_type==='tour'&&$id===$source_id)continue;
  $relation=$linked[$id]??null;
  $rate=destination_rate_coverage($id,$follow_on?:null);
  if($settings['date_policy']==='rate_window_only'&&$follow_on!==''&&$rate['rate_id']===null)continue;
  $tours[]=['id'=>$id,'title'=>html_entity_decode(wp_strip_all_tags(get_the_title($id)),ENT_QUOTES|ENT_HTML5,'UTF-8'),
   'url'=>get_permalink($id),'relation'=>$relation['kind']??'same_locality_not_explicitly_linked',
   'relation_rate_id'=>$relation['rate_id']??null,
   'pricing_status'=>$rate['status'], 'rate_reference_id'=>$rate['rate_id'],
   'departure_confirmed'=>false,'availability_confirmed'=>false,'checkout_ready'=>false];
 }
 destination_sort_recommendations($tours,$settings);
 $direct_services=['property'=>[],'transportation'=>[]];
 if($source_type==='tour'){
  $rates=get_posts(['post_type'=>'tour-rates','post_status'=>'publish','posts_per_page'=>1000,'no_found_rows'=>true,
    'fields'=>'ids','meta_key'=>'related_tour_id','meta_value'=>$source_id,'suppress_filters'=>true]);
  foreach($rates as $rate_id){
   if(!destination_post_public($rate_id,'tour-rates')||(int)get_post_meta($rate_id,'related_tour_id',true)!==$source_id)continue;
   foreach(['property','transportation'] as $kind)
    foreach(destination_rate_component_ids($rate_id,$kind) as $service_id)$direct_services[$kind][$service_id]=(int)$rate_id;
  }
 }
 $services=[];
 foreach(['property'=>'properties','transportation'=>'transportations'] as $kind=>$type){
  $services[$kind]=[];
  if(!$permitted($type)||!discovery_target_allowed($surface,$type))continue;
  foreach(destination_candidate_ids($type,$destination_id,55) as $id){
   if($kind===$source_type&&$id===$source_id)continue;
   // Only independent sale mode permits linking directly to the product page.
   $standalone=!function_exists('service_channel_allowed')||\service_channel_allowed($type,'standalone');
   $services[$kind][]=['id'=>$id,'title'=>html_entity_decode(wp_strip_all_tags(get_the_title($id)),ENT_QUOTES|ENT_HTML5,'UTF-8'),
    'relation'=>isset($direct_services[$kind][$id])?'explicit_tour_rate_relation':'same_locality_not_explicitly_linked',
    'relation_rate_id'=>$direct_services[$kind][$id]??null,
    'url'=>$standalone?get_permalink($id):null,
    'context'=>'destination_inquiry','pricing_status'=>'on_request',
    'pickup_or_stop_verified'=>false,
    'route_coverage_status'=>$kind==='transportation'?'destination_taxonomy_only':'not_applicable',
    'availability_confirmed'=>false,'checkout_ready'=>false];
  }
  // Direct Tour Rate references must not be lost behind a bounded ID-ordered
  // locality discovery query. Merge valid explicit choices before ranking.
  if($source_type==='tour')foreach($direct_services[$kind] as $id=>$rate_id){
   $id=absint($id);
   if(in_array($id,array_column($services[$kind],'id'),true)||!destination_post_public($id,$type))continue;
   $matches=false;
   foreach(destination_source_terms($id) as $local)
    if(discovery_location_matches($local['id'],$destination_id,$settings['location_policy'])){$matches=true;break;}
   if(!$matches)continue;
   $standalone=!function_exists('service_channel_allowed')||\service_channel_allowed($type,'standalone');
   $services[$kind][]=['id'=>$id,'title'=>html_entity_decode(wp_strip_all_tags(get_the_title($id)),ENT_QUOTES|ENT_HTML5,'UTF-8'),
    'relation'=>'explicit_tour_rate_relation','relation_rate_id'=>$rate_id,
    'url'=>$standalone?get_permalink($id):null,
    'context'=>'destination_inquiry','pricing_status'=>'on_request',
    'pickup_or_stop_verified'=>false,
    'route_coverage_status'=>$kind==='transportation'?'destination_taxonomy_only':'not_applicable',
    'availability_confirmed'=>false,'checkout_ready'=>false];
  }
  destination_sort_recommendations($services[$kind],$settings);
  $services[$kind]=array_slice($services[$kind],0,$limit);
 }
 $result=['schema'=>'booking.destination-discovery.v1','destination'=>$location,
  'source'=> $source_type!==''?['type'=>$source_type,'id'=>$source_id]:null,
  'follow_on_after'=>$follow_on?:null,'tours'=>array_slice($tours,0,$limit),
  'properties'=>$services['property'],'transportations'=>$services['transportation'],
  'tour_sequence_status'=>'candidate_tours_only_no_confirmed_departures',
  'location_matching'=>$settings['location_policy'],'commercial_authority'=>'inquiry_only',
  'price_confirmed'=>false,'availability_confirmed'=>false,'checkout_ready'=>false,
  'supplier_offers'=>destination_authorized_supplier_offers($destination_id,$settings,$limit,$language,$surface,$permitted)];
 // Every consumer of this API sees exactly the same approved-audience
 // projection as JetEngine cards. No option/cookie can approve a price.
 if(function_exists('recommendation_eligible_post')){
  $audience['destination_id']=$destination_id;
  $audience['surface']=$surface==='tour'?'tour':'destination';
  foreach(['tours','properties','transportations','supplier_offers'] as $field){
   $result[$field]=array_values(array_filter($result[$field],static function($entry)use($audience,$field,$surface){
    $id=absint($entry['id']??0);
    if(!$id||!\recommendation_eligible_post($id,$audience))return false;
    // Tour-only components must be traceable to an actual Tour Rate,
    // never advertised as independently bookable same-locality products.
    if($surface==='tour'&&in_array($field,['properties','transportations'],true)
       &&function_exists('service_channel_mode')&&
       \service_channel_mode($field)==='tour_only'&&
       ($entry['relation']??'')!=='explicit_tour_rate_relation')return false;
    return true;
   }));
  }
 }
 set_transient($cache_key,$result,3*MINUTE_IN_SECONDS);
 return $result;
}
/** Public read-only discovery: IDs are validated server-side, no arbitrary URL / price. */
add_action('rest_api_init',static function(){
 register_rest_route('booking-experience/v1','/destination-discovery',[
  'methods'=>\WP_REST_Server::READABLE,'permission_callback'=>'__return_true',
  'args'=>[
   'destination_id'=>['type'=>'integer','minimum'=>1],
   'source_id'=>['type'=>'integer','minimum'=>0],
   'source_type'=>['type'=>'string','enum'=>['tour','property','transportation']],
   'follow_on_after'=>['type'=>'string','pattern'=>'^\\d{4}-\\d{2}-\\d{2}$'],
   'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>12]],
  'callback'=>static function($req){
   $args=[];foreach(['destination_id','source_type','source_id','follow_on_after','limit'] as $key)
    if($req->has_param($key))$args[$key]=$req->get_param($key);
   $result=destination_discovery($args);
   if(is_wp_error($result))return new \WP_Error($result->get_error_code(),'Destination discovery unavailable',['status'=>422]);
   return rest_ensure_response($result);
  }
 ]);
});
/** Place on an approved destination landing page or original product template. */
add_shortcode('booking_destination_services',static function($attributes){
 $args=shortcode_atts(['destination_id'=>0,'source_type'=>'','source_id'=>0,'limit'=>0,'follow_on_after'=>''],$attributes);
 if(!$args['limit'])unset($args['limit']);
 if(!$args['source_type']){
  $term=get_queried_object();
  if(!$args['destination_id']&&$term instanceof \WP_Term&&$term->taxonomy==='destinations')
   $args['destination_id']=$term->term_id;
  $kind=['tours-and-activities'=>'tour','properties'=>'property','transportations'=>'transportation'];
  $post=get_post();if(!$args['destination_id']&&$post&&isset($kind[$post->post_type])){
   $args['source_type']=$kind[$post->post_type];$args['source_id']=$post->ID;
  }
 }
 $result=destination_discovery($args);
 if(is_wp_error($result)&&$result->get_error_code()==='destination_specific_locality_required'&&
    $args['source_type']&&$args['source_id']){
  $items=[];
  foreach(array_slice(destination_source_terms($args['source_id']),0,5) as $local){
   $next=$args;$next['destination_id']=$local['id'];
   $section=destination_discovery($next);
   if(is_wp_error($section))continue;
   $items[]='<details><summary>'.esc_html($local['name']).'</summary>'.
    destination_discovery_html($section).'</details>';
  }
  return $items?'<div class="booking-destination-localities">'.implode('',$items).'</div>':'';
 }
 if(is_wp_error($result))return '';
 return destination_discovery_html($result);
});
function destination_discovery_html($result){
 $html='<section class="booking-destination-services" data-destination-id="'.(int)$result['destination']['id'].'">';
 $html.='<h2>'.esc_html(sprintf(__('Explore more in %s','woocommerce'),$result['destination']['name'])).'</h2>';
 $groups=['properties'=>__('Stays in this destination','woocommerce'),
  'transportations'=>__('Transfers and transport','woocommerce'),
  'tours'=>__('Next tours and experiences to explore','woocommerce'),
  'supplier_offers'=>__('Licensed partner experiences','woocommerce')];
 foreach($groups as $field=>$heading){
  if(!$result[$field])continue;
  $html.='<section class="booking-destination-group"><h3>'.esc_html($heading).'</h3><ul>';
  foreach($result[$field] as $item){
   $html.='<li>';
   if($item['url'])$html.='<a href="'.esc_url($item['url']).'">'.esc_html($item['title']).'</a>';
   else $html.='<strong>'.esc_html($item['title']).'</strong>';
   if(($item['relation']??'')==='explicit_tour_rate_relation')$html.=' <small>'.esc_html__('Linked to this product by Tour Rate','woocommerce').'</small>';
   if($field==='supplier_offers')$html.=' <small>'.esc_html__('Operated by','woocommerce').': '.esc_html($item['supplier_name']).'</small>';
   if($field!=='tours')$html.=' <small>'.esc_html__('Details and price on request','woocommerce').'</small>';
   else $html.=' <small>'.esc_html__('Departure and availability require confirmation','woocommerce').'</small>';
   $html.='</li>';
  }
  $html.='</ul></section>';
 }
 $html.='<p><small>'.esc_html__('Recommendations use matching local destinations; prices, schedules and availability are not confirmed.','woocommerce').'</small></p>';
 return $html.'</section>';
}
