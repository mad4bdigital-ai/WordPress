<?php
/**
 * Plugin Name: MAD4B — WP All Export / WP All Import Integration
 * Description: Reusable, provider-authorized list-table actions for every native/custom Post Type and Taxonomy. Data transfer stays inside WP All Export Pro and WP All Import Pro.
 * Version: 1.1.0
 * Author: MAD4B
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_WPAIE_Addon_V1',false)){
final class MAD4B_WPAIE_Addon_V1 {
 const CONTRACT='mad4b.wp-all-import-export-addon.v1';
 const VERSION='1.1.0';
 private static function provider(string $action):bool{
   if($action==='export')
      return class_exists('PMXE_Plugin',false) &&
        current_user_can(PMXE_Plugin::$capabilities);
   if($action==='import')
      return class_exists('PMXI_Plugin',false) &&
        current_user_can(PMXI_Plugin::$capabilities);
   return false;
 }
 private static function typeContext(string $postType):?array{
   $obj=get_post_type_object($postType);
   if(!$obj||empty($obj->show_ui)||
      !current_user_can($obj->cap->edit_posts))return null;
   return ['kind'=>'post_type','slug'=>$postType,
     'name'=>$obj->labels->name?:$postType];
 }
 private static function taxonomyContext(string $tax):?array{
   $obj=get_taxonomy($tax);
   if(!$obj||empty($obj->show_ui)||
      !current_user_can($obj->cap->manage_terms))return null;
   return ['kind'=>'taxonomy','slug'=>$tax,
     'name'=>$obj->labels->name?:$tax];
 }
 public static function urls(array $context):array{
   $data=['mad4b_wpaie_kind'=>$context['kind'],
          'mad4b_wpaie_slug'=>$context['slug']];
   return [
     'export'=>add_query_arg(['page'=>'pmxe-admin-export']+$data,admin_url('admin.php')),
     'import'=>add_query_arg(['page'=>'pmxi-admin-import']+$data,admin_url('admin.php'))
   ];
 }
 public static function toolbar(?array $context):string{
   if(!$context)return '';
   $url=self::urls($context);
   $out='';
   if(self::provider('export'))$out.='<a class="button mad4b-all-export" href="'.
       esc_url($url['export']).'">Export '.esc_html($context['name']).'</a> ';
   if(self::provider('import'))$out.='<a class="button mad4b-all-import" href="'.
       esc_url($url['import']).'">Import '.esc_html($context['name']).'</a> ';
   return $out;
 }
 public static function postsListToolbar(string $postType,string $which='top'):void{
   if($which!=='top'||!is_admin())return;
   $html=self::toolbar(self::typeContext($postType));
   if($html)echo '<span class="mad4b-wpaie-native-list-actions" style="display:inline-flex;align-items:center;gap:6px;margin-left:8px">'.
      $html.'</span>';
 }
 public static function taxonomyListToolbar():void{
   if(!is_admin())return;
   $screen=get_current_screen();
   if(!$screen||$screen->base!=='edit-tags'||!$screen->taxonomy)return;
   $context=self::taxonomyContext((string)$screen->taxonomy);
   if(!$context)return;
   $html=self::toolbar($context);
   if(!$html)return;
   echo '<div class="notice notice-info inline mad4b-wpaie-native-tax-actions" style="padding:9px 12px;margin:10px 0">'.
      '<strong>'.esc_html($context['name']).'</strong> · MAD4B data exchange: '.
      $html.'<span style="color:#646970">Processed by WP All Export / WP All Import. No file action runs until confirmed in the respective plugin.</span></div>';
 }
 private static function contextFromRequest():?array{
   if(!isset($_GET['mad4b_wpaie_kind'],$_GET['mad4b_wpaie_slug']))return null;
   $kind=sanitize_key(wp_unslash((string)$_GET['mad4b_wpaie_kind']));
   $slug=sanitize_key(wp_unslash((string)$_GET['mad4b_wpaie_slug']));
   if($kind==='post_type')return self::typeContext($slug);
   if($kind==='taxonomy')return self::taxonomyContext($slug);
   return null;
 }
 public static function providerWizardNotice():void{
   if(!is_admin()||!isset($_GET['page']))return;
   $page=sanitize_key(wp_unslash((string)$_GET['page']));
   if(!in_array($page,['pmxe-admin-export','pmxi-admin-import'],true))return;
   $action=$page==='pmxe-admin-export'?'export':'import';
   if(!self::provider($action))return;
   $ctx=self::contextFromRequest();
   if(!$ctx)return;
   $type=$ctx['kind']==='taxonomy'?'Taxonomy':'Post Type';
   echo '<div class="notice notice-info mad4b-wpaie-native-context"><p><strong>MAD4B Addon · '.
     esc_html($type).': '.esc_html($ctx['name']).'</strong> — '.
     ($action==='export'
       ?'WP All Export is responsible for the data file. Review the selected type, fields and filters before starting.'
       :'WP All Import is responsible for mapping, update matching, dry-run/preview and final import. Choose this type after supplying the file; no import starts from this link.').
     '</p></div>';
 }
 public static function exportWizardPreset():void{
   if(!is_admin()||!self::provider('export'))return;
   if(sanitize_key((string)($_GET['page']??''))!=='pmxe-admin-export')return;
   if(isset($_GET['action'])&&sanitize_key((string)$_GET['action'])!=='index')return;
   $context=self::contextFromRequest();
   if(!$context)return;
   // The plugin initializes its own ddSlick controls; this runs only on
   // an explicit user-initiated contextual link, never on ordinary exports.
   // Only select the first wizard's type. Never submit or execute an export.
   $target=$context['kind']==='taxonomy'?'taxonomies':$context['slug'];
   $tax=$context['kind']==='taxonomy'?$context['slug']:'';
   $payload=wp_json_encode(['postType'=>$target,'tax'=>$tax],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
   echo '<script id="mad4b-wpaie-export-preset-v1">(function(context){'.
      'if(!window.jQuery)return;'.
      'jQuery(function($){'.
        'var chooser=$("#file_selector");if(!chooser.length||typeof chooser.ddslick!=="function")return;'.
        'var options=chooser.find("option");var ix=-1;options.each(function(i){if(this.value===context.postType)ix=i;});'.
        'if(ix<0)return;'.
        'var select=function(el,index){'.
          'if(typeof el.ddslick!=="function")return;'.
          'try{el.ddslick("select",{index:index});}catch(e){}'.
        '};'.
        'select(chooser,ix);'.
        'if(context.tax){'.
          'var tax=$("#taxonomy_to_export");if(tax.length){'.
             'var ti=-1;tax.find("option").each(function(i){if(this.value===context.tax)ti=i;});'.
             'if(ti>=0)select(tax,ti);'.
          '}'.
        '}'.
      '});'.
   '})('.$payload.');</script>';
 }
 /**
  * WordPress core fixes .tablenav height at 32px on desktop. When JetEngine
  * and other plugins add filters, multiple lines visually escape the fixed
  * container and overlap pagination / the first record. Let the natural
  * content determine the height. This applies to ALL native list screens
  * rather than Transportations-only and is CSS-only (no reflows/JS timers).
  */
 public static function listLayoutStyles():void{
   if(!is_admin()||!function_exists('get_current_screen'))return;
   $screen=get_current_screen();
   if(!$screen||!in_array($screen->base,['edit','edit-tags'],true))return;
   if(!current_user_can('edit_posts') && !current_user_can('manage_categories'))
      return;
   echo '<style id="mad4b-wpaie-list-layout-v110">
    @media screen and (min-width:783px) {
      body.wp-admin #posts-filter > .tablenav.top {
        display:flex !important;
        flex-flow:row wrap !important;
        align-items:flex-start !important;
        align-content:flex-start !important;
        column-gap:8px;
        row-gap:8px;
        height:auto !important;
        min-height:32px !important;
        margin:8px 0 12px !important;
        padding:0 0 2px;
        clear:both;
        overflow:visible;
      }
      body.wp-admin #posts-filter > .tablenav.top > .alignleft.actions {
        display:flex !important;
        flex:0 1 auto !important;
        flex-flow:row wrap !important;
        align-items:center !important;
        gap:6px !important;
        float:none !important;
        clear:none !important;
        min-width:0;
        max-width:100% !important;
        height:auto !important;
        margin:0 !important;
        padding:0 !important;
      }
      body.wp-admin #posts-filter > .tablenav.top > .alignleft.actions select,
      body.wp-admin #posts-filter > .tablenav.top > .alignleft.actions input:not([type=hidden]) {
        max-width:100%;
        margin:0 !important;
      }
      body.wp-admin #posts-filter > .tablenav.top > .tablenav-pages {
        float:none !important;
        position:static !important;
        inset:auto !important;
        transform:none !important;
        flex:0 0 100% !important;
        order:99;
        display:flex;
        flex-flow:row wrap;
        align-items:center;
        justify-content:flex-end;
        gap:6px;
        box-sizing:border-box;
        max-width:100%;
        min-width:0;
        min-height:32px;
        height:auto !important;
        margin:0 !important;
        padding:0 !important;
        text-align:right;
      }
      body.wp-admin #posts-filter > .tablenav.top > .tablenav-pages .pagination-links {
        display:inline-flex;
        align-items:center;
        flex-flow:row nowrap;
        gap:3px;
        max-width:100%;
      }
      body.wp-admin #posts-filter > .tablenav.top > br.clear,
      body.wp-admin #posts-filter > .tablenav.top::after {
        display:none !important;
      }
      body.wp-admin #posts-filter > .tablenav.bottom {
        height:auto !important;
        min-height:32px;
        clear:both;
      }
      body.wp-admin #posts-filter > .wp-list-table {
        clear:both;
        display:table;
        width:100% !important;
        max-width:100%;
        box-sizing:border-box;
      }
      body.wp-admin #posts-filter > .wp-list-table th,
      body.wp-admin #posts-filter > .wp-list-table td {
        overflow-wrap:anywhere;
      }
      body.wp-admin #posts-filter .mad4b-wpaie-native-list-actions {
        display:inline-flex !important;
        flex-wrap:wrap;
        flex:0 1 auto;
        align-items:center;
        max-width:100%;
        gap:6px;
        margin:0 !important;
        vertical-align:middle;
      }
      body.wp-admin #posts-filter .mad4b-wpaie-native-list-actions > .button {
        white-space:nowrap;
        max-width:100%;
        margin:0;
      }
    }
    @media screen and (max-width:782px) {
      body.wp-admin #posts-filter > .tablenav.top {
        height:auto !important;
        min-height:0;
        clear:both;
      }
      body.wp-admin #posts-filter > .wp-list-table {
        clear:both;
        max-width:100%;
      }
      body.wp-admin .mad4b-wpaie-native-tax-actions {max-width:100%;box-sizing:border-box;}
    }
   </style>';
 }
 public static function boot():void{
   add_action('restrict_manage_posts',[self::class,'postsListToolbar'],45,2);
   add_action('admin_notices',[self::class,'taxonomyListToolbar'],30);
   add_action('admin_notices',[self::class,'providerWizardNotice'],35);
   add_action('admin_footer',[self::class,'exportWizardPreset'],200);
   add_action('admin_head-edit.php',[self::class,'listLayoutStyles'],99);
   add_action('admin_head-edit-tags.php',[self::class,'listLayoutStyles'],99);
 }
}
add_action('plugins_loaded',[MAD4B_WPAIE_Addon_V1::class,'boot'],20);
}
