<?php
/**
 * Plugin Name: MAD4B Optional Extra Quick Preview — Native Tour Single
 * Description: A same-origin, authorized activity preview reusing the existing Elementor Tour Single page; no second product/template or payment action.
 * Version: 1.2.1
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Extra_Quick_Preview_V1',false)){
final class MAD4B_Extra_Quick_Preview_V1 {
 const KEY='mad4b_extra_quickview';
 const MAX_RELATIONS=100;
 private static function linked(int $parent,int $extra):bool {
  if(!$parent||!$extra||$parent===$extra||get_post_type($parent)!=='tours-and-activities'||get_post_type($extra)!=='tours-and-activities'
    ||(string)get_post_meta($parent,'tour_extras_status',true)!=='1')return false;
  $related=get_post_meta($parent,'tour_optional_extras',true);
  if(is_string($related))$related=maybe_unserialize($related);
  if(is_string($related))$related=explode(',',$related);
  if(!is_array($related)||count($related)>self::MAX_RELATIONS)return false;
  foreach($related as $id)if(is_scalar($id)&&ctype_digit(trim((string)$id))&&(int)$id===$extra)return true;
  return false;
 }
 public static function authorized(int $parent,int $extra,string $nonce=''):bool {
  if(!self::linked($parent,$extra))return false;
  $post=get_post($extra);$owner=get_post($parent);
  if(!$post||!$owner||$post->post_status!=='publish'||$post->post_password!==''||$owner->post_password!==''
    ||!in_array((string)get_post_meta($extra,'tour_mode',true),['activity','extra_trip'],true)
    ||in_array(strtolower((string)get_post_meta($extra,'stop_sale',true)),['1','yes','true'],true))return false;
  $parentLang=apply_filters('wpml_post_language_details',null,$parent);
  $extraLang=apply_filters('wpml_post_language_details',null,$extra);
  if(is_array($parentLang)&&is_array($extraLang)&&!empty($parentLang['language_code'])&&!empty($extraLang['language_code'])
    &&$parentLang['language_code']!==$extraLang['language_code'])return false;
  $editorPreview=$owner->post_status==='draft' && is_user_logged_in() &&current_user_can('edit_post',$parent)
    &&$nonce!=='' && wp_verify_nonce($nonce,'mad4b-extra-preview:'.$parent.':'.$extra);
  $public=$owner->post_status==='publish'
    &&!in_array((string)get_post_meta($parent,'tour_public_status',true),['0','false'],true)
    &&!in_array((string)get_post_meta($extra,'tour_public_status',true),['0','false'],true);
  return (bool)($public||$editorPreview);
 }
 public static function url(int $parent,int $extra):string {
  $nonce='';
  if(get_post_status($parent)==='draft'&&is_user_logged_in()&&current_user_can('edit_post',$parent))
    $nonce=wp_create_nonce('mad4b-extra-preview:'.$parent.':'.$extra);
  if(!self::authorized($parent,$extra,$nonce))return '';
  $url=get_permalink($extra);if(!$url)return '';
  $params=[self::KEY=>'1','mad4b_parent'=>(string)$parent,'mad4b_extra'=>(string)$extra];
  if($nonce)$params['mad4b_preview_nonce']=$nonce;
  return add_query_arg($params,$url);
 }
 // Transportations reuse this same Quick View controller and the existing
 // Elementor Transportation Single page. The Presentation resolver alone
 // authorizes the linked transport choice; no parallel widget or booking API.
 const TRANSPORT_KEY='mad4b_transport_quickview';
 // Scoped proof for the already-existing Transport Presentation resolver:
 // only the exact, private parent Tour editor and the exact linked iframe
 // transport receive a read-only delegated preview context.
 public static function delegated_transport_editor_preview(int $tour):bool {
  [$parent,$transport,$nonce]=self::transport_request();
  return $tour>0&&$parent===$tour&&$transport>0&&$nonce!==''
   &&is_user_logged_in()&&current_user_can('edit_post',$tour)
   &&get_post_type($tour)==='tours-and-activities'
   &&get_post_type($transport)==='transportations'
   &&get_post_status($tour)==='draft'
   &&(bool)wp_verify_nonce($nonce,'mad4b-transport-preview:'.$tour.':'.$transport);
 }
 // Policy guards are evaluated before WP_Query has a queried object.
 // This is a narrow exception for a linked, verified Tour component iframe,
 // NOT a change to the service's standalone availability or public archive.
 public static function scoped_transport_query_allowed($query=null):bool {
  [$parent,$transport,$nonce]=self::transport_request();
  if(!$parent||!$transport||get_post_type($transport)!=='transportations')return false;
  $post=get_post($transport);if(!$post)return false;
  if(!($query instanceof WP_Query)){
   // After WP has resolved the target, require an exact Transport Single.
   // During the initial main-query policy hook, inspect its requested ID/slug.
   global $wp_query;
   if(doing_action('pre_get_posts')&&$wp_query instanceof WP_Query)$query=$wp_query;
   elseif(!is_singular('transportations')
     ||(int)get_queried_object_id()!==$transport)return false;
  }
  if($query instanceof WP_Query){
   if(!$query->is_main_query())return false;
   $types=(array)$query->get('post_type');
   if($types&&!in_array('transportations',$types,true))return false;
   $postId=absint($query->get('p'));
   $slug=(string)$query->get('name');
   $cptSlug=(string)$query->get('transportations');
   if($postId!==$transport&&$slug!==$post->post_name&&$cptSlug!==$post->post_name)return false;
  }
  return self::transport_category($parent,$transport,$nonce)!=='';
 }
 // Elementor/JetEngine temporarily switches the nested Listing's global
 // post type and is_singular flag while still rendering an authorized Tour
 // preview. This proof is valid ONLY inside Elementor's render_content hook.
 public static function embedded_transport_editor_preview(int $tour):bool {
  global $wp_the_query;
  return $tour>0&&get_post_type($tour)==='tours-and-activities'
   &&get_post_status($tour)==='draft'&&is_user_logged_in()
   &&current_user_can('edit_post',$tour)
   &&($wp_the_query instanceof WP_Query)&&$wp_the_query->is_preview()
   &&(int)$wp_the_query->get_queried_object_id()===$tour
   &&doing_filter('elementor/widget/render_content')
   &&get_post_type(get_the_ID())==='transportations';
 }
 private static function transport_category(int $tour,int $transport,string $nonce=''):string {
  if(!$tour||!$transport||get_post_type($tour)!=='tours-and-activities'
    ||get_post_type($transport)!=='transportations'
    ||get_post_status($transport)!=='publish'
    ||!class_exists('Shared_Product_Presentation_Transport_Context_v1')
    ||!function_exists('native_component_selection_public')
    ||!native_component_selection_public($transport,'transportations'))return '';
  $parent=get_post($tour);$child=get_post($transport);
  if(!$parent||!$child||$parent->post_password!==''||$child->post_password!=='')return '';
  $editor=$parent->post_status==='draft'
    &&is_user_logged_in()&&current_user_can('edit_post',$tour)
    &&$nonce!==''&&wp_verify_nonce($nonce,'mad4b-transport-preview:'.$tour.':'.$transport);
  $public=$parent->post_status==='publish'
    &&native_component_selection_public($tour,'tours-and-activities')
    &&!in_array((string)get_post_meta($tour,'tour_public_status',true),['0','false'],true);
  if(!$editor&&!$public)return '';
  $parentLang=apply_filters('wpml_post_language_details',null,$tour);
  $childLang=apply_filters('wpml_post_language_details',null,$transport);
  if(is_array($parentLang)&&is_array($childLang)
    &&!empty($parentLang['language_code'])&&!empty($childLang['language_code'])
    &&$parentLang['language_code']!==$childLang['language_code'])return '';
  foreach(Shared_Product_Presentation_Transport_Context_v1::categories() as $mode=>$descriptor){
   $raw=get_post_meta($tour,$descriptor['source'],true);
   if(is_string($raw))$raw=maybe_unserialize($raw);
   if(is_string($raw))$raw=explode(',',$raw);
   if(!is_array($raw)||count($raw)>self::MAX_RELATIONS)continue;
   $resolved=Shared_Product_Presentation_Transport_Context_v1::resolve($tour,$mode,$raw,(bool)$editor);
   if(($resolved['status']??'')==='ready'
     &&in_array($transport,(array)($resolved['ids']??[]),true))return $mode;
  }
  return '';
 }
 public static function transport_url(int $parent,int $transport):string {
  $nonce='';
  if(get_post_status($parent)==='draft'&&is_user_logged_in()&&current_user_can('edit_post',$parent))
   $nonce=wp_create_nonce('mad4b-transport-preview:'.$parent.':'.$transport);
  if(self::transport_category($parent,$transport,$nonce)==='')return '';
  $url=get_permalink($transport);if(!$url)return '';
  $params=[self::TRANSPORT_KEY=>'1','mad4b_parent'=>(string)$parent,
    'mad4b_transport'=>(string)$transport];
  if($nonce)$params['mad4b_preview_nonce']=$nonce;
  return add_query_arg($params,$url);
 }
 public static function transport_request():array {
  if((string)($_GET[self::TRANSPORT_KEY]??'')!=='1')return [0,0,''];
  $nonce=isset($_GET['mad4b_preview_nonce'])&&is_string($_GET['mad4b_preview_nonce'])
   ?sanitize_text_field(wp_unslash($_GET['mad4b_preview_nonce'])):'';
  return [absint($_GET['mad4b_parent']??0),absint($_GET['mad4b_transport']??0),$nonce];
 }
 public static function authorized_transport_request():int {
  static $value=null;
  if($value!==null)return $value;
  [$parent,$transport,$nonce]=self::transport_request();
  return $value=$transport&&self::transport_category($parent,$transport,$nonce)!==''
   ?$transport:0;
 }
 public static function transport_button($html,$widget){
  if(!is_string($html)||!is_object($widget)||!method_exists($widget,'get_name')
    ||$widget->get_name()!=='button'||!method_exists($widget,'get_settings'))return $html;
  $css=(string)$widget->get_settings('_css_classes');
  if(!preg_match('/(?:^|\\s)mad4b-transport-preview-trigger(?:\\s|$)/',$css))return $html;
  global $wp_the_query;
  if(!($wp_the_query instanceof WP_Query)||self::authorized_request())return '';
  $parent=(int)$wp_the_query->get_queried_object_id();
  if(get_post_type($parent)!=='tours-and-activities'
    ||(!$wp_the_query->is_singular('tours-and-activities')
      &&!(doing_filter('elementor/widget/render_content')
        &&get_post_type(get_the_ID())==='transportations')))return '';
  $child=(int)get_the_ID();
  $url=self::transport_url($parent,$child);
  if(!$url||!preg_match('/<a\\b[^>]*class=[\\x22\\x27][^\\x22\\x27]*elementor-button/s',$html))return '';
  $group=self::transport_category($parent,$child,
    get_post_status($parent)==='draft'?wp_create_nonce('mad4b-transport-preview:'.$parent.':'.$child):'');
  $extra=' data-mad4b-transport-preview-url="'.esc_url($url).'"'
    .' data-mad4b-transport-preview-id="'.esc_attr((string)$child).'"'
    .' data-mad4b-transport-preview-parent="'.esc_attr((string)$parent).'"'
    .' data-mad4b-transport-preview-group="'.esc_attr('transport-'.$group).'"'
    .' aria-haspopup="dialog"';
  $result=preg_replace('/(<a\\b)([^>]*class=[\\x22\\x27][^\\x22\\x27]*elementor-button[^>]*>)/s',
   '$1'.$extra.'$2',$html,1);
  if(!is_string($result)||$result===$html)return '';
  // Existing Elementor Button still owns every responsive and hover style.
  return preg_replace('/href=[\\x22\\x27][^\\x22\\x27]*[\\x22\\x27]/',
    'href="'.esc_url($url).'"',$result,1);
 }
 public static function request():array {
  if((string)($_GET[self::KEY]??'')!=='1')return [0,0,''];
  $parent=absint($_GET['mad4b_parent']??0);$child=absint($_GET['mad4b_extra']??0);
  $nonce=isset($_GET['mad4b_preview_nonce'])&&is_string($_GET['mad4b_preview_nonce'])
    ?sanitize_text_field(wp_unslash($_GET['mad4b_preview_nonce'])):'';
  return [$parent,$child,$nonce];
 }
 public static function authorized_request():int {
  [$parent,$child,$nonce]=self::request();
  return $child&&self::authorized($parent,$child,$nonce)?$child:0;
 }
 public static function guest_safe_query_allowlist(WP_Query $query):int {
  $child=self::authorized_request();if(!$child||!$query->is_main_query())return 0;
  $post=get_post($child);if(!$post)return 0;
  $slug=(string)$query->get('name');
  $postId=absint($query->get('p'));
  if($slug!==''&&$slug===$post->post_name)return $child;
  if($postId===$child)return $child;
  return 0;
 }
 public static function validate_request():void {
  if((string)($_GET[self::TRANSPORT_KEY]??'')==='1'){
   [$tour,$transport]=self::transport_request();
   $authorized=self::authorized_transport_request();
   if(!$authorized||!is_singular('transportations')
     ||(int)get_queried_object_id()!==$authorized){
    status_header(403);nocache_headers();
    wp_die(esc_html__('This transport preview is unavailable.','mad4b'),
     'Preview unavailable',['response'=>403]);
   }
   nocache_headers();header('X-Frame-Options: SAMEORIGIN');
   header('Referrer-Policy: same-origin');
   header("Content-Security-Policy: frame-ancestors 'self'");
   return;
  }
  [$parent,$child]=self::request();if(!$parent&&!$child)return;
  if((string)($_GET[self::KEY]??'')!=='1')return;
  $authorized=self::authorized_request();
  if(!$authorized||!is_singular('tours-and-activities')||(int)get_queried_object_id()!==$authorized){
   status_header(403);nocache_headers();wp_die(esc_html__('This optional experience preview is unavailable.','mad4b'),'Preview unavailable',['response'=>403]);
  }
  nocache_headers();header('X-Frame-Options: SAMEORIGIN');header('Referrer-Policy: same-origin');
  header('Content-Security-Policy: frame-ancestors \'self\'');
 }
 // Elementor's persisted document fragment cache is generated outside the
 // request-specific builder_content_data filter and can resurrect Tags or
 // hide a preview-only native CTA. Respect Elementor's own cache switch for
 // this verified iframe only, without disabling it on Tours or other pages.
 public static function preview_elementor_cache_option($previous){
  $transport=self::authorized_transport_request();
  if($transport&&is_singular('transportations')
    &&(int)get_queried_object_id()===$transport)return 'disable';
  return $previous;
 }
 public static function body_class(array $classes):array {
  if(self::authorized_transport_request()
    &&(int)get_queried_object_id()===self::authorized_transport_request()){
   $classes[]='mad4b-extra-quickview-frame';// shared dialog/iframe layout contract
   $classes[]='mad4b-transport-quickview-frame';
  }
  if(self::authorized_request()&&(int)get_queried_object_id()===self::authorized_request())$classes[]='mad4b-extra-quickview-frame';
  return $classes;
 }
 public static function embed_style():void {
  $extra=self::authorized_request();
  $transport=self::authorized_transport_request();
  $current=(int)get_queried_object_id();
  if((!$extra||$current!==$extra)&&(!$transport||$current!==$transport))return;
  echo '<style id="mad4b-extra-quickview-frame-style">'
    .'body.mad4b-extra-quickview-frame{margin:0!important;padding:0!important}'
    .'body.mad4b-extra-quickview-frame #wpadminbar,'
    .'body.mad4b-extra-quickview-frame .elementor-location-header,'
    .'body.mad4b-extra-quickview-frame .elementor-location-footer,'
    .'body.mad4b-extra-quickview-frame #masthead,'
    .'body.mad4b-extra-quickview-frame #colophon,'
    .'body.mad4b-extra-quickview-frame .ast-header-break-point .main-header-bar,'
    .'body.mad4b-extra-quickview-frame .mad4b-tour-inquiry-column,'
    .'body.mad4b-extra-quickview-frame .tour-booking-form,'
    .'body.mad4b-extra-quickview-frame .shared-extra-feature-carousel,'
    .'body.mad4b-extra-quickview-frame .shared-extra-standard-listing{display:none!important}'
    .'body.mad4b-extra-quickview-frame .mad4b-preview-content-root{--content-width:100%!important;width:100%!important;max-width:100%!important;gap:0!important}'
    .'body.mad4b-extra-quickview-frame .mad4b-preview-content-root > .e-con-inner{width:100%!important;max-width:100%!important;min-width:0!important;gap:0!important}'
    .'body.mad4b-extra-quickview-frame .mad4b-preview-content-root > .e-con-inner > .mad4b-preview-primary-content{--width:100%!important;flex:0 0 100%!important;width:100%!important;max-width:100%!important;min-width:0!important;box-sizing:border-box!important;padding-inline:clamp(10px,2vw,20px)!important}'
    .'body.mad4b-extra-quickview-frame .mad4b-tour-consult-cta{padding-bottom:clamp(20px,3vw,34px)!important}'
    .'body.mad4b-extra-quickview-frame .mad4b-tour-consult-cta .mad4b-tour-consult-heading{margin-top:clamp(16px,3vw,32px)!important}'
    .'body.mad4b-extra-quickview-frame .mad4b-extra-preview-cta-action{display:flex;flex-direction:column;align-items:flex-start;gap:9px;margin-top:18px;max-width:100%}'
    .'body.mad4b-extra-quickview-frame .mad4b-extra-preview-cta-add{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;max-width:100%;padding:12px 22px;background:#164a53;color:#fff;border:1px solid #164a53;border-radius:12px;font-size:15px;font-weight:700;cursor:pointer;white-space:normal;text-align:center}'
    .'body.mad4b-extra-quickview-frame .mad4b-extra-preview-cta-add:hover{background:#21646b;color:#fff}'
    .'body.mad4b-extra-quickview-frame .mad4b-extra-preview-cta-add:focus-visible{outline:3px solid #b98e4a;outline-offset:3px}'
    .'body.mad4b-extra-quickview-frame .mad4b-extra-preview-cta-add:disabled{opacity:.62;cursor:wait}'
    .'body.mad4b-extra-quickview-frame .mad4b-extra-preview-cta-message{font-size:13px;line-height:1.5;color:#b13d27;max-width:100%}'
    .'body.mad4b-transport-quickview-frame .mad4b-transport-preview-inline-cta{display:flex!important;flex-direction:column;align-items:flex-start;gap:9px;margin:24px 0 30px;min-width:0;max-width:100%;width:100%}'
    .'body.mad4b-transport-quickview-frame .mad4b-transport-preview-inline-cta .elementor-button{display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:12px 22px;background:#164a53!important;color:#fff!important;border:1px solid #164a53;border-radius:12px;font-size:15px;font-weight:700;cursor:pointer;white-space:normal;text-align:center}'
    .'body.mad4b-transport-quickview-frame .mad4b-transport-preview-inline-cta .elementor-button:hover{background:#21646b!important;color:#fff!important}'
    .'body.mad4b-transport-quickview-frame .mad4b-transport-preview-inline-cta .elementor-button:focus-visible{outline:3px solid #b98e4a;outline-offset:3px}'
    .'body.mad4b-transport-quickview-frame .mad4b-transport-preview-inline-cta .elementor-button[aria-disabled=true]{opacity:.6;cursor:not-allowed}'
    .'body.mad4b-transport-quickview-frame .mad4b-transport-preview-inline-status{font-size:13px;line-height:1.5;color:#b13d27;max-width:100%}'
    .'@media(max-width:767px){body.mad4b-transport-quickview-frame .mad4b-transport-preview-inline-cta{align-items:stretch}body.mad4b-transport-quickview-frame .mad4b-transport-preview-inline-cta .elementor-button{width:100%}}'

    .'@media(max-width:767px){body.mad4b-extra-quickview-frame .mad4b-extra-preview-cta-action{align-items:stretch}body.mad4b-extra-quickview-frame .mad4b-extra-preview-cta-add{width:100%}}'
    .'body.mad4b-extra-quickview-frame .site-content,body.mad4b-extra-quickview-frame .ast-container{margin:0 auto!important;max-width:1200px!important;padding:0 16px!important}'
    .'body.mad4b-extra-quickview-frame{--wp-admin--admin-bar--height:0px;scroll-padding-top:8px}'
    // Astra outputs its own fixed scroll-to-top in every Tour Single. The
    // parent page already owns scrolling; omit this duplicate in the iframe.
    .'body.mad4b-extra-quickview-frame #ast-scroll-top{display:none!important}'
    // Only the authorized iframe: let the ORIGINAL Elementor popup own the
    // single vertical scrolling surface. No iframe-body/outer dialog scroll.
    .'html.mad4b-extra-quickview-gallery-active,body.mad4b-extra-quickview-frame.mad4b-extra-quickview-gallery-active{height:100%!important;overflow:hidden!important}'
    .'body.mad4b-extra-quickview-frame.mad4b-extra-quickview-gallery-active .elementor-popup-modal:has([data-mad4b-uael-tour="1"]){inset:0!important;width:100vw!important;height:100dvh!important;max-height:100dvh!important;box-sizing:border-box!important}'
    .'body.mad4b-extra-quickview-frame.mad4b-extra-quickview-gallery-active .elementor-popup-modal:has([data-mad4b-uael-tour="1"]) .dialog-widget-content{width:100%!important;max-width:100%!important;height:100dvh!important;max-height:100dvh!important;border-radius:0!important;box-sizing:border-box!important}'
    .'body.mad4b-extra-quickview-frame.mad4b-extra-quickview-gallery-active .elementor-popup-modal:has([data-mad4b-uael-tour="1"]) .dialog-message{height:100%!important;max-height:100dvh!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain!important;scrollbar-gutter:stable;box-sizing:border-box!important;padding:clamp(10px,2vw,24px)!important}'
    .'body.mad4b-extra-quickview-frame.mad4b-extra-quickview-gallery-active .elementor-popup-modal:has([data-mad4b-uael-tour="1"]) .dialog-close-button{position:absolute!important;z-index:120!important;inset-block-start:8px!important;inset-inline-end:12px!important}'
    .'</style>';
 }
 // Use the original Elementor document tree, without modifying stored templates.
 // On authorized quickview only, preserve the original Tour Soft CTA
 // ("Ready to experience this journey?") as the last content section.
 // Everything following it is pruned through each enclosing layout.
 private static function has_role(array $node,string $role):bool {
  $classes=preg_split('/\s+/',trim((string)($node['settings']['_css_classes']??'')));
  return in_array($role,$classes,true);
 }
 private static function title(array $node):string {
  return strtolower(trim((string)($node['settings']['_title']??'')));
 }
 private static function anchor(array $node,bool $transport):bool {
  if(($node['elType']??'')!=='container')return false;
  return $transport
   ?self::has_role($node,'mad4b-preview-transport-tags')||self::title($node)==='tags'
   :self::has_role($node,'mad4b-tour-consult-cta')||self::title($node)==='soft cta';
 }
 private static function matching_nodes(array $nodes,callable $match):array {
  $found=[];
  foreach($nodes as $node){
   if(!is_array($node))continue;
   if($match($node))$found[]=$node;
   foreach(self::matching_nodes((array)($node['elements']??[]),$match) as $child)$found[]=$child;
  }
  return $found;
 }
 // Match the authored layout roles and unique native boundary, never a site ID.
 private static function content_shape(array $data,bool $transport):?array {
  $matches=[];
  $match=static fn(array $node):bool=>self::anchor($node,$transport);
  foreach($data as $rootKey=>$root){
   if(!is_array($root)||($root['elType']??'')!=='container')continue;
   $role=$transport?'transportation content':'tour content';
   if(self::title($root)!==$role&&!self::has_role($root,'mad4b-preview-content-root'))continue;
   if(count(self::matching_nodes((array)($root['elements']??[]),$match))!==1)continue;
   foreach((array)($root['elements']??[]) as $primaryKey=>$primary){
    if(!is_array($primary)||($primary['elType']??'')!=='container')continue;
    if(count(self::matching_nodes((array)($primary['elements']??[]),$match))===1)
     $matches[]=[$rootKey,$primaryKey];
   }
  }
  return count($matches)===1?$matches[0]:null;
 }
 private static function add_role(array &$node,string $role):void {
  if(!self::has_role($node,$role))
   $node['settings']['_css_classes']=trim((string)($node['settings']['_css_classes']??'').' '.$role);
 }
 private static function referenced_content(int $id,bool $transport):bool {
  static $cache=[];
  $key=$id.':'.(int)$transport;
  if(array_key_exists($key,$cache))return $cache[$key];
  $cache[$key]=false;
  if(!$id||get_post_type($id)!=='elementor_library'||get_post_status($id)!=='publish')return false;
  $raw=get_post_meta($id,'_elementor_data',true);
  $data=is_array($raw)?$raw:json_decode((string)$raw,true);
  return $cache[$key]=is_array($data)&&self::content_shape($data,$transport)!==null;
 }
 private static function contains_tour_content_reference(array $node,bool $transport):bool {
  if(($node['widgetType']??'')==='template'
    &&self::referenced_content(absint($node['settings']['template_id']??0),$transport))return true;
  $short=(string)($node['settings']['shortcode']??'');
  if($short!=='' && preg_match('/\[elementor-template\s+id=[\x22\x27]?(\d+)/i',$short,$m)
    &&self::referenced_content((int)$m[1],$transport))return true;
  foreach(($node['elements']??[]) as $child)if(is_array($child)
    &&self::contains_tour_content_reference($child,$transport))return true;
  return false;
 }
 // Reuse the unique authored mobile button, not a local widget identifier.
 private static function find_transport_native_button(array $nodes):?array {
  $containers=self::matching_nodes($nodes,static fn(array $node):bool=>
   ($node['elType']??'')==='container'&&(self::title($node)==='button mobile'||self::has_role($node,'mad4b-preview-transport-mobile-cta')));
  if(count($containers)!==1)return null;
  $buttons=self::collect_native_buttons((array)($containers[0]['elements']??[]));
  return count($buttons)===1?$buttons[0]:null;
 }
 private static function collect_native_buttons(array $nodes):array {
  $out=[];
  foreach($nodes as $node){
   if(!is_array($node))continue;
   if(($node['widgetType']??'')==='button')$out[]=$node;
   foreach(self::collect_native_buttons((array)($node['elements']??[])) as $button)$out[]=$button;
  }
  return $out;
 }
 private static function truncate_before_anchor_with_button(array $nodes,callable $anchor,bool &$found,array $button):array {
  $result=[];
  foreach($nodes as $node){
   if($found)break;
   if(!is_array($node)){$result[]=$node;continue;}
   if($anchor($node)){$found=true;$result[]=$button;break;}
   if(is_array($node['elements']??null))
    $node['elements']=self::truncate_before_anchor_with_button($node['elements'],$anchor,$found,$button);
   $result[]=$node;
  }
  return $result;
 }
 private static function truncate_after_anchor(array $nodes,callable $anchor,bool &$found):array {
  $out=[];
  foreach($nodes as $node){
   if($found)break;
   if(!is_array($node)){$out[]=$node;continue;}
   if($anchor($node)){$out[]=$node;$found=true;break;}
   if(isset($node['elements'])&&is_array($node['elements']))
    $node['elements']=self::truncate_after_anchor($node['elements'],$anchor,$found);
   $out[]=$node;
  }
  return $out;
 }
 public static function preview_sections_until_cta($data,$document_id) {
  if(!is_array($data)||!is_numeric($document_id)
    ||get_post_type((int)$document_id)!=='elementor_library')return $data;
  $extra=self::authorized_request();
  $transport=self::authorized_transport_request();
  $current=(int)get_queried_object_id();
  $isTransport=$transport&&is_singular('transportations')&&$current===$transport;
  $isExtra=$extra&&is_singular('tours-and-activities')&&$current===$extra;
  if(!$isExtra&&!$isTransport)return $data;
  return self::project_document($data,(bool)$isTransport);
 }
 private static function project_document(array $data,bool $isTransport):array {
  $shape=self::content_shape($data,$isTransport);
  $found=false;
  if($shape!==null){
   [$root,$primary]=$shape;
   $original=$data;
   self::add_role($data[$root],'mad4b-preview-content-root');
   self::add_role($data[$root]['elements'][$primary],'mad4b-preview-primary-content');
   if($isTransport){
    $native=self::find_transport_native_button($data);
    if(!is_array($native)||($native['widgetType']??'')!=='button')return $original;
    $settings=(array)($native['settings']??[]);
    // Remove the original mobile popup/submit and visibility bindings: this
    // preview-only native Elementor Button must never open the old popup.
    foreach(['__dynamic__','jedv_conditions','display_condition_list',
       'button_css_id','_animation_mobile','custom_attributes'] as $key)unset($settings[$key]);
    $settings['text']=__('Select transport','mad4b');
    $settings['link']=['url'=>'#','is_external'=>'','nofollow'=>''];
    $settings['_css_classes']='mad4b-transport-preview-inline-cta';
    $settings['align']='left';
    $settings['align_mobile']='justify';
    $native['settings']=$settings;
    $anchor=static fn(array $node):bool=>self::anchor($node,true);
    $result=self::truncate_before_anchor_with_button($data,$anchor,$found,$native);
    return $found?$result:$original;
   }
   $anchor=static fn(array $node):bool=>self::anchor($node,false);
   $result=self::truncate_after_anchor($data,$anchor,$found);
   return $found?$result:$original;
  }
  // Discover the main Tour Content boundary through its native Elementor
  // Template reference, not an independently-maintained operation/section list.
  $anchor=static function(array $node)use($isTransport):bool {
   return ($node['elType']??'')==='container'
    &&self::contains_tour_content_reference($node,$isTransport);
  };
  $result=self::truncate_after_anchor($data,$anchor,$found);
  return $found?$result:$data;
 }
 // Elementor's authored inquiry column must not render inside the authorized
 // same-origin Extras Quick View. No form markup/handlers in the iframe.
 // The original Tour Single and all six Elementor translations stay unchanged.
 public static function suppress_inquiry_sidebar($should_render,$element){
  if(!$should_render||!is_object($element)||!method_exists($element,'get_settings'))return $should_render;
  $extra=self::authorized_request();$transport=self::authorized_transport_request();
  $current=(int)get_queried_object_id();
  if((!$extra||!is_singular('tours-and-activities')||$current!==$extra)
    &&(!$transport||!is_singular('transportations')||$current!==$transport))return $should_render;
  $title=strtolower(trim((string)$element->get_settings('_title')));
  if(in_array($title,['side inquery form','side inquiry form'],true)||self::has_role(['settings'=>['_css_classes'=>$element->get_settings('_css_classes')]],'mad4b-tour-inquiry-column'))return false;
  return $should_render;
 }
 // Attach a selection affordance to the EXISTING Elementor Soft CTA heading.
 // This is preview-only markup; selections remain owned by the native card.
 public static function cta_select_markup($html,$widget){
  if(!is_string($html)||!is_object($widget)||!method_exists($widget,'get_name')||!method_exists($widget,'get_settings')||$widget->get_name()!=='heading'||
     !self::has_role(['settings'=>['_css_classes'=>$widget->get_settings('_css_classes')]],'mad4b-tour-consult-heading'))return $html;
  [$parent,$extra]=self::request();
  if(!$parent||!$extra||self::authorized_request()!==$extra||
     !is_singular('tours-and-activities')||(int)get_queried_object_id()!==$extra)return $html;
  $label=function_exists('mad4b_shared_extra_ui_label_v1')
    ?mad4b_shared_extra_ui_label_v1('select'):__('Select extra','mad4b');
  $action='<div class="mad4b-extra-preview-cta-action">'
    .'<button type="button" class="mad4b-extra-preview-cta-add"'
    .' data-mad4b-preview-select="'.esc_attr((string)$extra).'"'
    .' data-mad4b-preview-parent="'.esc_attr((string)$parent).'">'
    .esc_html($label).'</button>'
    .'<output class="mad4b-extra-preview-cta-message" aria-live="polite"></output></div>';
  return $html.$action;
 }
 public static function transport_frame_select_markup($html,$widget){
  if(!is_string($html)||!is_object($widget)||!method_exists($widget,'get_name')
    ||$widget->get_name()!=='button'||!method_exists($widget,'get_settings'))return $html;
  if(!preg_match('/(?:^|\\s)mad4b-transport-preview-inline-cta(?:\\s|$)/',
    (string)$widget->get_settings('_css_classes')))return $html;
  [$tour,$transport]=self::transport_request();
  if(!$tour||!$transport||self::authorized_transport_request()!==$transport
    ||!is_singular('transportations')||(int)get_queried_object_id()!==$transport)return '';
  $group=self::transport_category($tour,$transport,(string)(self::transport_request()[2]??''));
  if($group==='')return '';
  $markup=' data-mad4b-preview-transport-select="'.esc_attr((string)$transport).'"'
    .' data-mad4b-preview-transport-group="'.esc_attr('transport-'.$group).'"'
    .' data-mad4b-preview-parent="'.esc_attr((string)$tour).'"'
    .' aria-label="'.esc_attr(__('Select transport and close','mad4b')).'"';
  // Only decorate the actual Elementor Button anchor, not arbitrary HTML.
  return preg_replace_callback('/<a\\b[^>]*>/i',static function($match)use($markup){
   if(!str_contains($match[0],'elementor-button'))return $match[0];
   $anchor=preg_replace('/\\shref=(["\\\'])[^"\\\']*\\1/i',' href="#"',$match[0],1);
   return substr($anchor,0,-1).$markup.'>';
  },$html,1);
 }
 public static function frame_assets():void{
  $extra=self::authorized_request();$transport=self::authorized_transport_request();
  $current=(int)get_queried_object_id();
  if((!$extra||!is_singular('tours-and-activities')||$current!==$extra)
    &&(!$transport||!is_singular('transportations')||$current!==$transport))return;
  $jl=__DIR__.'/mad4b-extra-quick-preview/quick-preview-frame.js';$js=is_readable($jl)?$jl:((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/mad4b-extra-quick-preview/quick-preview-frame.js');$ju=is_readable($jl)?plugins_url('mad4b-extra-quick-preview/quick-preview-frame.js',__FILE__):content_url('mu-plugins/mad4b-extra-quick-preview/quick-preview-frame.js');if(is_readable($js))wp_enqueue_script('mad4b-extra-quick-preview-frame',$ju,
      [],(string)filemtime($js),true);
 }
 public static function shortcode_action($output,$tag,$attr,$m){
  if($tag!=='extra_select_actions'||!is_string($output)||$output===''||!str_contains($output,'data-extra-actions='))return $output;
  global $wp_the_query;
  if(!($wp_the_query instanceof WP_Query)||!$wp_the_query->is_singular('tours-and-activities'))return $output;
  $parent=absint($wp_the_query->get_queried_object_id());$child=absint(get_the_ID());
  $url=self::url($parent,$child);if(!$url)return $output;
  $button='<button type="button" class="mad4b-extra-preview-open" data-mad4b-extra-preview="'.esc_attr((string)$child).'"'
      .' data-mad4b-extra-preview-title="'.esc_attr(get_the_title($child)).'"'
      .' data-mad4b-extra-preview-url="'.esc_url($url).'"'
      .' aria-haspopup="dialog">'.esc_html__('Quick preview','mad4b').'</button>';
  return str_replace('<output aria-live="polite"></output>',$button.'<output aria-live="polite"></output>',$output);
 }
 public static function assets():void {
  global $wp_the_query;
  if(!($wp_the_query instanceof WP_Query)||!$wp_the_query->is_singular('tours-and-activities')||self::authorized_request())return;
  $parent=absint($wp_the_query->get_queried_object_id());
  $ids=get_post_meta($parent,'tour_optional_extras',true);
  if(is_string($ids))$ids=maybe_unserialize($ids);
  if(is_string($ids))$ids=explode(',',$ids);
  $has=false;
  if(is_array($ids))foreach(array_slice($ids,0,self::MAX_RELATIONS) as $id){
   if(is_scalar($id)&&ctype_digit(trim((string)$id))&&self::url($parent,(int)$id)!==''){$has=true;break;}
  }
  if(!$has&&class_exists('Shared_Product_Presentation_Transport_Context_v1')){
   foreach(Shared_Product_Presentation_Transport_Context_v1::categories() as $descriptor){
    $raw=get_post_meta($parent,$descriptor['source'],true);
    if(is_string($raw))$raw=maybe_unserialize($raw);
    if(is_string($raw))$raw=explode(',',$raw);
    if(!is_array($raw))continue;
    foreach(array_slice($raw,0,self::MAX_RELATIONS) as $id)
     if(is_scalar($id)&&ctype_digit(trim((string)$id))
       &&self::transport_url($parent,(int)$id)!==''){$has=true;break 2;}
   }
  }
  if(!$has)return;
  $jl=__DIR__.'/mad4b-extra-quick-preview/quick-preview.js';$cl=__DIR__.'/mad4b-extra-quick-preview/quick-preview.css';$js=is_readable($jl)?$jl:((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/mad4b-extra-quick-preview/quick-preview.js');$css=is_readable($cl)?$cl:((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/mad4b-extra-quick-preview/quick-preview.css');$ju=is_readable($jl)?plugins_url('mad4b-extra-quick-preview/quick-preview.js',__FILE__):content_url('mu-plugins/mad4b-extra-quick-preview/quick-preview.js');$cu=is_readable($cl)?plugins_url('mad4b-extra-quick-preview/quick-preview.css',__FILE__):content_url('mu-plugins/mad4b-extra-quick-preview/quick-preview.css');if(!is_readable($js)||!is_readable($css))return;wp_enqueue_script('mad4b-extra-quick-preview',$ju,[],(string)filemtime($js),true);wp_enqueue_style('mad4b-extra-quick-preview',$cu,[],(string)filemtime($css));
 }
}}
add_filter('elementor/frontend/builder_content_data',[MAD4B_Extra_Quick_Preview_V1::class,'preview_sections_until_cta'],99,2);
add_filter('elementor/frontend/container/should_render',[MAD4B_Extra_Quick_Preview_V1::class,'suppress_inquiry_sidebar'],80,2);
add_filter('elementor/widget/render_content',[MAD4B_Extra_Quick_Preview_V1::class,'cta_select_markup'],90,2);
add_filter('elementor/widget/render_content',[MAD4B_Extra_Quick_Preview_V1::class,'transport_frame_select_markup'],91,2);
add_filter('elementor/widget/render_content',[MAD4B_Extra_Quick_Preview_V1::class,'transport_button'],92,2);
add_filter('do_shortcode_tag',[MAD4B_Extra_Quick_Preview_V1::class,'shortcode_action'],70,4);
add_action('template_redirect',[MAD4B_Extra_Quick_Preview_V1::class,'validate_request'],1);
add_filter('pre_option_elementor_element_cache_ttl',
 [MAD4B_Extra_Quick_Preview_V1::class,'preview_elementor_cache_option'],10,1);
add_filter('body_class',[MAD4B_Extra_Quick_Preview_V1::class,'body_class']);
add_action('wp_head',[MAD4B_Extra_Quick_Preview_V1::class,'embed_style'],80);
add_action('wp_enqueue_scripts',[MAD4B_Extra_Quick_Preview_V1::class,'assets'],116);
add_action('wp_enqueue_scripts',[MAD4B_Extra_Quick_Preview_V1::class,'frame_assets'],117);
