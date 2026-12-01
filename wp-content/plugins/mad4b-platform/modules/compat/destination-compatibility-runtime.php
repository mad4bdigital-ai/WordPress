<?php
if(!defined('ABSPATH'))exit;

/** Stable Lab-only compatibility runtime for destination taxonomy. */
// Migrated from 092-legacy-location-public-retirement.php

/** Reversible retirement of public legacy Locations CPT in isolated local WordPress Lab. */
add_action('init', static function () {
    if ((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED)) return;
    $type = get_post_type_object('locations');
    if (!$type) return;
    $type->publicly_queryable = false;
    $type->exclude_from_search = true;
    $type->has_archive = false;
    $type->show_in_nav_menus = false;
}, PHP_INT_MAX);


// Migrated from 093-query-builder-filter-bridge.php

/** Generic Query Builder / Smart Filters bridge. Lab-scoped during certification. */
add_action('jet-engine/query-builder/query/after-query-setup', static function($query) {
    if ((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) || !is_tax('destinations')) return;
    if (($query->query_id ?? '') !== 'single_destination_term_archive_related_tours') return;
    if (empty($_REQUEST['jsf']) || !function_exists('jet_smart_filters')) return;
    $filter = jet_smart_filters()->query->get_query_args();
    $terms = $filter['tax_query'] ?? [];
    if (!is_array($terms) || !$terms) return;
    foreach ($terms as $taxonomy => $condition) {
        if (!taxonomy_exists($taxonomy) || !is_array($condition)) return;
        $ids = array_filter(array_map('absint', (array)($condition['terms'] ?? [])));
        if (!$ids) return;
        $terms[$taxonomy]['terms'] = array_values($ids);
    }
    $query->set_filtered_prop('tax_query', $terms);
}, 11);


// Migrated from 097-lab-jsf-destination-rewrite-fix.php

/** ETG WooCommerce Lab: JSF permalink support for hierarchical destinations. */
add_filter('rewrite_rules_array',static function($rules){
 if((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED))return $rules;
 $key='destination/(?:[^/]+/)*([^/]+)/jsf/(.*)/?$';
 $target='index.php?taxonomy=destinations&term=$matches[1]&jsf=$matches[2]';
 return [$key=>$target]+$rules;
},PHP_INT_MAX);


/**
 * Explicit per-installation redirect mapping. Until an administrator migrates
 * the historical aliases, retain the existing compatibility behavior.
 * Once configured, even an empty map is authoritative: no fixed-ID fallback.
 * Resolve only exact location aliases to eligible local destination terms.
 */
function mad4b_legacy_destination_redirect_map_v1(): ?array {
    $map=get_option('mad4b_legacy_location_redirects_v1',null);
    if($map===null)return null;
    return is_array($map)?$map:[];
}
function mad4b_legacy_destination_alias_key_v1(string $request_uri): string {
    $path=wp_parse_url($request_uri,PHP_URL_PATH);
    if(!is_string($path)||$path===''||strlen($path)>2048)return '';
    $parts=explode('/',trim($path,'/'));
    foreach($parts as &$part){
        $part=rawurldecode($part);
        if($part===''||$part==='.'||$part==='..'||preg_match('~[\x00-\x20/\\?#]~u',$part)!==0)return '';
    }
    unset($part);
    $key='/'.implode('/',$parts);
    if(!preg_match('~^/(?:[a-zA-Z0-9_-]+/)?locations(?:/[^/]+)?$~uD',$key))return '';
    return $key;
}
function mad4b_legacy_destination_redirect_target_v1(string $request_uri): string {
    $map=mad4b_legacy_destination_redirect_map_v1();
    if($map===null)return '';
    $key=mad4b_legacy_destination_alias_key_v1($request_uri);
    return $key===''?'':mad4b_legacy_destination_alias_target_v1($key,$map[$key]??null);
}
function mad4b_legacy_destination_alias_target_v1(string $key,$id): string {
    if(!(is_int($id)||(is_string($id)&&ctype_digit($id)))||(int)$id<1)return '';
    $term=WP_Term::get_instance((int)$id,'destinations');
    if(!$term instanceof WP_Term||$term->taxonomy!=='destinations')return '';
    $eligible=static function(int $id):bool {
        if(function_exists('native_destination_activation_visible'))return native_destination_activation_visible($id);
        return function_exists('destinations_activation_allowed')&&destinations_activation_allowed($id);
    };
    if(!$eligible((int)$term->term_id))return '';
    $public=(string)get_term_meta($term->term_id,'is_public',true);
    if($public!=='1'){
        // The original provider stores publication on the default-language
        // record. Inherit only an absent value and an exact WPML translation.
        // An explicit localized denial is never replaced.
        if($public!==''||!defined('ICL_SITEPRESS_VERSION'))return '';
        $default=apply_filters('wpml_default_language',null);
        if(!is_string($default)||$default==='')return '';
        $canonical=(int)apply_filters('wpml_object_id',$term->term_id,'destinations',false,$default);
        if($canonical<1||$canonical===(int)$term->term_id)return '';
        $source=WP_Term::get_instance($canonical,'destinations');
        if(!$source instanceof WP_Term||$source->taxonomy!=='destinations'
            ||(string)get_term_meta($canonical,'is_public',true)!=='1'||!$eligible($canonical))return '';
        $source_language=apply_filters('wpml_element_language_code',null,[
            'element_id'=>(int)$source->term_taxonomy_id,'element_type'=>'tax_destinations']);
        if($source_language!==$default)return '';
    }
    $url=get_term_link($term);
    if(!is_string($url)||$url==='')return '';
    $home=wp_parse_url((string)get_option('home'));
    $target=wp_parse_url($url);
    if(!is_array($home)||!is_array($target)||!isset($home['scheme'],$home['host'],$target['scheme'],$target['host'])
        ||!in_array(strtolower($target['scheme']),['http','https'],true)
        ||strtolower($home['scheme'])!==strtolower($target['scheme'])
        ||strtolower($home['host'])!==strtolower($target['host'])
        ||($home['port']??null)!==($target['port']??null)
        ||isset($target['user'])||isset($target['pass'])||isset($target['fragment']))return '';
    if(rtrim(rawurldecode((string)($target['path']??'')),'/')===$key)return '';
    return $url;
}
/**
 * Review-only migration planner. Input rows are explicit historical alias
 * evidence, not inferred from similar names. Existing local entries are
 * preserved, including ones that now fail validation. No option is written.
 */
function mad4b_legacy_destination_redirect_plan_v1(array $rows): array {
    $current=mad4b_legacy_destination_redirect_map_v1()??[];
    $proposed=$current;$groups=[];$issues=[];$verified=[];
    foreach($rows as $i=>$row){
        if(!is_array($row)||!is_string($row['alias']??null)){
            $issues[]=['row'=>$i,'reason'=>'invalid_evidence'];continue;
        }
        $key=mad4b_legacy_destination_alias_key_v1($row['alias']);
        $id=$row['term_id']??null;
        if($key===''||!(is_int($id)||(is_string($id)&&ctype_digit($id)))||(int)$id<1){
            $issues[]=['row'=>$i,'reason'=>'invalid_alias_or_term'];continue;
        }
        $groups[$key][(int)$id]=true;
    }
    foreach($groups as $key=>$ids){
        if(count($ids)!==1){
            $issues[]=['alias'=>$key,'reason'=>'ambiguous_target'];continue;
        }
        $id=(int)array_key_first($ids);
        if(array_key_exists($key,$current)&&(string)$current[$key]!==(string)$id){
            $issues[]=['alias'=>$key,'reason'=>'existing_target_conflict'];continue;
        }
        $url=mad4b_legacy_destination_alias_target_v1($key,$id);
        if($url===''){
            $issues[]=['alias'=>$key,'term_id'=>$id,'reason'=>'target_not_eligible'];continue;
        }
        $proposed[$key]=$id;
        $verified[]=['alias'=>$key,'term_id'=>$id,'url'=>$url];
    }
    ksort($proposed,SORT_STRING);
    return ['contract'=>'mad4b.legacy-destination-redirect-plan.v1',
        'proposed_map'=>$proposed,'verified'=>$verified,'issues'=>$issues,
        'existing_map_present'=>mad4b_legacy_destination_redirect_map_v1()!==null,
        'mutation_performed'=>false,'authorizing'=>false];
}
add_action('template_redirect',static function(){
    if(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED')||!MAD4B_COMMERCE_RUNTIME_ENABLED||is_admin())return;
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true))return;
    $target=mad4b_legacy_destination_redirect_target_v1((string)($_SERVER['REQUEST_URI']??''));
    if($target!==''&&wp_safe_redirect($target,301,'MAD4B-Local-Destination-Alias'))exit;
},-12000);

// Migrated from 098-lab-location-legacy-redirect.php

/** LAB-only historical location permalink canonicalization independent of CPT records. */
add_action('template_redirect',static function(){
 if((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED)||is_admin())return;
 if(mad4b_legacy_destination_redirect_map_v1()!==null)return;
 $path=wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
 if(!preg_match('~^/(?:(en|fr|de|es|it|ar)/)?locations/([^/]+)/?$~u',$path,$m))return;
 $language=!empty($m[1])?$m[1]:'en';
 $slug=rawurldecode($m[2]);
 $map=[
  'en'=>['east-bank-of-the-nile-river-in-luxor'=>2308,'west-bank-of-the-nile-river-in-luxor'=>2309],
  'fr'=>['rive-est-du-nil-a-louxor'=>2746,'rive-ouest-du-nil-a-louxor'=>2747],
  'de'=>['rive-est-du-nil-a-louxor'=>2749,'westufer-des-nils-in-luxor'=>2750],
  'es'=>['orilla-oriental-del-rio-nilo-en-luxor'=>2635,'orilla-oeste-del-rio-nilo-en-luxor'=>2645],
  'ar'=>['الضفة-الشرقية-لنهر-النيل-في-الأقصر'=>2382,'الضفة-الغربية-لنهر-النيل-في-الأقصر'=>2387]
 ];
 $id=$map[$language][$slug]??null;
 if(!$id)return;
 do_action('wpml_switch_language',$language);
 $target=get_term_link($id,'destinations');
 if(is_wp_error($target))return;
 wp_safe_redirect($target,301,'ETG-LAB-Independent-Locations');exit;
},0);
/* Handle historic links for WPML-hidden languages before WPML's front-end redirect. */
add_action('init',static function(){
 if((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED)||is_admin())return;
 if(mad4b_legacy_destination_redirect_map_v1()!==null)return;
 $path=wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
 if(!preg_match('~^/(fr|de|ar)/locations/([^/]+)/?$~u',$path,$m))return;
 $slug=rawurldecode($m[2]);$lang=$m[1];
 $map=['fr'=>['rive-est-du-nil-a-louxor'=>2746,'rive-ouest-du-nil-a-louxor'=>2747],'de'=>['rive-est-du-nil-a-louxor'=>2749,'westufer-des-nils-in-luxor'=>2750],'ar'=>['الضفة-الشرقية-لنهر-النيل-في-الأقصر'=>2382,'الضفة-الغربية-لنهر-النيل-في-الأقصر'=>2387]];
 $id=$map[$lang][$slug]??null;if(!$id)return;
 do_action('wpml_switch_language',$lang);$target=get_term_link($id,'destinations');
 if(is_wp_error($target))return;
 wp_safe_redirect($target,301,'ETG-LAB-Hidden-Legacy-Locations');exit;
},50);


// Migrated from 099-lab-destinations-archive-router.php

/** Isolated ETG WooCommerce Lab: render destinations archive before Woo product archive selection. */
add_action('template_redirect', static function () {
    if ((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) || !is_tax('destinations') || is_admin()) return;
    $template=WP_CONTENT_DIR.'/themes/astra-child/taxonomy-destinations.php';
    if (!is_readable($template)) return;
    include $template;
    exit;
}, -10000);

add_action('wp_enqueue_scripts', static function() {
    if ((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) || !is_tax('destinations') || !class_exists('Elementor\Plugin')) return;
    Elementor\Plugin::instance()->frontend->enqueue_styles();
    Elementor\Plugin::instance()->frontend->enqueue_scripts();
}, 999);

/* Stable legacy Locations archive redirect. Applies to archive root only. */
add_action('template_redirect', static function () {
    if ((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) || is_admin()) return;
    if(mad4b_legacy_destination_redirect_map_v1()!==null)return;
    $path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (!in_array($path, ['/locations', '/locations/'], true)) return;
    $term = get_term(665, 'destinations');
    if (!$term || is_wp_error($term)) return;
    $url = get_term_link($term, 'destinations');
    if (is_wp_error($url)) return;
    wp_safe_redirect($url, 301, 'Lab-Legacy-Geo-Archive');
    exit;
}, -11000);

/** Preserve Astra's Elementor full-width archive layout for migrated taxonomy.
 * Previous local-only archive bypassed Theme Builder at template_redirect,
 * causing Astra's plain container, extra 20px gutter and wrong CSS context.
 */
add_filter('astra_get_content_layout',static function($layout){
 if((defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED) && !is_admin() && is_tax('destinations'))return 'page-builder';
 return $layout;
},99);

/** Manually rendered Elementor archives still require their active Kit CSS.
 * The forced taxonomy router runs outside Elementor Theme Builder's normal
 * location bootstrap, which otherwise supplies global color/font tokens.
 */
add_action('wp_enqueue_scripts',static function(){
 if((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED)||!is_tax('destinations')||
    !class_exists('\Elementor\Plugin')||!class_exists('\Elementor\Core\Files\CSS\Post'))return;
 $kit=\Elementor\Plugin::instance()->kits_manager->get_kit_for_frontend();
 if(!$kit)return;
 \Elementor\Core\Files\CSS\Post::create($kit->get_main_id())->enqueue();
},50);
add_filter('body_class',static function($classes){
 if((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED)||!is_tax('destinations')||
    !class_exists('\Elementor\Plugin'))return $classes;
 $kit=\Elementor\Plugin::instance()->kits_manager->get_kit_for_frontend();
 if($kit)$classes[]='elementor-kit-'.$kit->get_main_id();
 return $classes;
},99);

/** Prevent a second, blank native Astra mobile header above ElementsKit.
 * The destination archive includes its own full Elementor header template.
 */
add_filter('astra_header_display',static function($display){
 if((defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED) && !is_admin() && is_tax('destinations'))return 'disabled';
 return $display;
},99);
