<?php
/**
 * MAD4B Unified Date UI V1 — presentation-only native adapters.
 * Can be enabled per company; no checkout, inventory or price writes.
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/unified-date-intent-v1.php';

function mad4b_unified_date_enabled_v1(): bool {
    if (get_option('mad4b_unified_date_enabled_v1', 'off') === 'on') return true;
    // Private source preview before rollout; never enable for public users by URL.
    return is_user_logged_in() && current_user_can('manage_options')
        && isset($_GET['mad4b_date_preview']) && $_GET['mad4b_date_preview'] === '1';
}

/** Read the historical archive facet without inventing a second date policy. */
function mad4b_unified_date_legacy_archive_v1(): array {
    $key='_meta_query_advanced_date__any__mad4b_tour_date_start__mad4b_tour_date_end|date';
    $marker='advanced_date__any__mad4b_tour_date_start__mad4b_tour_date_end!date:';
    $raw=null;
    if(wp_doing_ajax()){
        if(($_POST['action']??'')!=='jet_smart_filters' || !is_array($_POST['query']??null)
            || !array_key_exists($key,$_POST['query']))return ['status'=>'absent'];
        if(!function_exists('shared_presentation_catalog_contract_v1')
            || ($_POST['provider']??'')!==(shared_presentation_catalog_contract_v1()['provider']??null)
            || !function_exists('shared_presentation_catalog_jsf_request_v1')
            || !shared_presentation_catalog_jsf_request_v1())return ['status'=>'invalid','reason'=>'legacy_date_context_unqualified'];
        $raw=wp_unslash($_POST['query'][$key]);
        if($raw==='')return ['status'=>'absent'];
    }else{
        $uri=$_SERVER['REQUEST_URI']??'';
        if(!is_string($uri)||!str_starts_with($uri,'/')||str_starts_with($uri,'//')||strlen($uri)>2000)return ['status'=>'absent'];
        $path=wp_parse_url($uri,PHP_URL_PATH);
        if(!is_string($path)||!str_contains($path,$marker))return ['status'=>'absent'];
        if(!function_exists('shared_presentation_catalog_url_context_v1')
            || !shared_presentation_catalog_url_context_v1($uri))return ['status'=>'invalid','reason'=>'legacy_date_context_unqualified'];
        $values=[];
        foreach(explode('/',$path) as $part){
            if(str_starts_with($part,$marker))$values[]=substr($part,strlen($marker));
        }
        if(count($values)!==1)return ['status'=>'invalid','reason'=>'legacy_date_duplicate'];
        $raw=$values[0];
    }
    $window=MAD4B_Unified_Date_Intent_V1::parse_legacy_window($raw);
    if(!$window)return ['status'=>'invalid','reason'=>'legacy_date_invalid'];
    $input=['mad4b_date_mode'=>$window['from']===$window['to']?'fixed':'flex',
        'mad4b_date_from'=>$window['from'],'mad4b_date_to'=>$window['to']];
    $intent=MAD4B_Unified_Date_Intent_V1::normalize($input,true,0);
    if(!is_array($intent))return ['status'=>'invalid','reason'=>is_wp_error($intent)?$intent->get_error_code():'legacy_date_invalid'];
    return ['status'=>'valid','intent'=>$intent,'legacy_archive_window'=>$window];
}

/** Remove only the exact synthetic JSF date pair represented by the resolved intent. */
function mad4b_unified_date_strip_legacy_archive_meta_v1(array $meta,array $window):array {
    if(strtoupper((string)($meta['relation']??'AND'))!=='AND')return $meta;
    $from=(new DateTimeImmutable($window['from'],new DateTimeZone('UTC')))->getTimestamp();
    $to=(new DateTimeImmutable($window['to'],new DateTimeZone('UTC')))->getTimestamp()+DAY_IN_SECONDS-1;
    foreach($meta as $index=>$group){
        if(!is_array($group)||strtoupper((string)($group['relation']??''))!=='OR'||count($group)!==3)continue;
        $keys=[];
        foreach($group as $key=>$clause){
            if($key==='relation')continue;
            if(!is_array($clause)||array_diff(array_keys($clause),['key','value','type','compare'])
                ||($clause['type']??null)!=='NUMERIC'||($clause['compare']??null)!=='BETWEEN'
                ||!is_array($clause['value']??null)||count($clause['value'])!==2
                ||count(array_filter($clause['value'],'is_scalar'))!==2
                ||array_values(array_map('strval',$clause['value']))!==[(string)$from,(string)$to])continue 2;
            $keys[]=$clause['key']??'';
        }
        sort($keys);
        if($keys===['mad4b_tour_date_end','mad4b_tour_date_start'])unset($meta[$index]);
    }
    return $meta;
}

/**
 * Resolve the current published Tour ID dynamically across singular renders,
 * JetSmartFilters AJAX, and JetEngine native lazy-load AJAX (get_listing).
 * Returns 0 on archives and non-tour contexts. Presentation-only; never grants
 * booking, checkout, or pricing authority.
 */
function mad4b_unified_date_current_tour_id_v1(array $args = []): int {
    if (function_exists('shared_product_verified_presentation_tour_id')) {
        $verified = (int) shared_product_verified_presentation_tour_id();
        if ($verified > 0) return $verified;
    }
    if (wp_doing_ajax()) {
        $candidates = [];
        $pq = $_POST['page_settings']['queried_id'] ?? null;
        if (is_string($pq) && preg_match('/^([1-9][0-9]*)\|WP_Post$/D', $pq, $m)) {
            $candidates[] = absint($m[1]);
        } elseif (is_scalar($pq) && ctype_digit((string)$pq)) {
            $candidates[] = absint($pq);
        }
        $sq = $_POST['settings']['queried_id'] ?? null;
        if (is_scalar($sq) && ctype_digit((string)$sq)) {
            $candidates[] = absint($sq);
        }
        if (!empty($args['queried_object_id']) && is_scalar($args['queried_object_id']) && ctype_digit((string)$args['queried_object_id'])) {
            $candidates[] = absint($args['queried_object_id']);
        }
        foreach ($candidates as $cand) {
            if ($cand > 0 && get_post_type($cand) === 'tours-and-activities' && get_post_status($cand) === 'publish') {
                return $cand;
            }
        }
        return 0;
    }
    if (is_singular('tours-and-activities')) {
        $cand = (int) get_queried_object_id();
        if ($cand > 0 && get_post_type($cand) === 'tours-and-activities' && get_post_status($cand) === 'publish') {
            return $cand;
        }
    }
    return 0;
}
function mad4b_unified_date_request_v1(): array {
    // A cleared date in a JetSmartFilters AJAX request must not re-inherit
    // a stale date from the referrer URL.
    if (wp_doing_ajax()
        && ((isset($_POST['mad4b_date_clear']) && $_POST['mad4b_date_clear'] === '1')
            || (isset($_POST['query']) && is_array($_POST['query'])
                && isset($_POST['query']['mad4b_date_clear'])
                && $_POST['query']['mad4b_date_clear'] === '1'))) {
        return ['status'=>'absent'];
    }
    $known = ['mad4b_date_mode','mad4b_date_from','mad4b_date_to'];
    $candidates = [];
    // JetSmartFilters validates query[...] against a signed allowlist.
    // Read top-level POST intent keys first; retain legacy query[...] fallback.
    if (wp_doing_ajax()) {
        $top = [];
        foreach ($known as $k) {
            if (isset($_POST[$k])) $top[$k] = $_POST[$k];
        }
        if ($top) $candidates[] = $top;
    }
    if (wp_doing_ajax() && isset($_POST['query']) && is_array($_POST['query'])) $candidates[] = $_POST['query'];
    if ($_GET) $candidates[] = $_GET;
    if (wp_doing_ajax() && isset($_POST['referrer']['uri']) && is_string($_POST['referrer']['uri'])) {
        $refPath=wp_unslash($_POST['referrer']['uri']);
        if (str_starts_with($refPath,'/') && !str_starts_with($refPath,'//')) {
            parse_str((string)wp_parse_url($refPath,PHP_URL_QUERY),$refParams);
            if(is_array($refParams)) $candidates[] = $refParams;
        }
    }
    if (wp_doing_ajax()) {
        foreach (['url','current_url'] as $key) {
            if (!empty($_POST[$key]) && is_string($_POST[$key])) {
                $url = wp_unslash($_POST[$key]);
                if (wp_parse_url($url, PHP_URL_HOST) === wp_parse_url(home_url(), PHP_URL_HOST)) {
                    parse_str((string)wp_parse_url($url,PHP_URL_QUERY), $params);
                    $candidates[] = $params;
                }
            }
        }
        $ref = wp_get_referer();
        if ($ref && wp_parse_url($ref,PHP_URL_HOST) === wp_parse_url(home_url(),PHP_URL_HOST)) {
            parse_str((string)wp_parse_url($ref,PHP_URL_QUERY), $params);
            $candidates[] = $params;
        }
    }
    foreach ($candidates as $candidate) {
        if (!isset($candidate['mad4b_date_mode'])) continue;
        $input = [];
        foreach ($known as $key) {
            if (!isset($candidate[$key])) continue;
            if (!is_scalar($candidate[$key])) return ['status'=>'invalid','reason'=>'invalid_input_shape'];
            $input[$key] = sanitize_text_field(wp_unslash((string)$candidate[$key]));
        }
        $normalized = MAD4B_Unified_Date_Intent_V1::normalize($input,true,mad4b_unified_date_current_tour_id_v1());
        return is_wp_error($normalized)
            ? ['status'=>'invalid', 'reason'=>$normalized->get_error_code()]
            : (is_array($normalized) ? ['status'=>'valid','intent'=>$normalized] : ['status'=>'absent']);
    }
    if (isset($_GET['travel_date']) && is_scalar($_GET['travel_date'])) {
        $legacyDate=MAD4B_Unified_Date_Intent_V1::parse_legacy_date(wp_unslash((string)$_GET['travel_date']));
        if ($legacyDate) {
            $candidate=MAD4B_Unified_Date_Intent_V1::normalize(['mad4b_date_mode'=>'fixed','mad4b_date_from'=>$legacyDate],true,mad4b_unified_date_current_tour_id_v1());
            if(is_array($candidate))return ['status'=>'valid','intent'=>$candidate];
        }
    }
    return mad4b_unified_date_legacy_archive_v1();
}

/**
 * Apply date eligibility as an AND constraint to existing native post filters.
 *
 * An upstream post__in=[0] is a deny-all sentinel, not an empty list. Never
 * broaden this into date-matching IDs. Empty/missing post__in means no earlier
 * explicit post selection and is allowed to be narrowed by travel date.
 */
function mad4b_unified_date_intersect_post_ids_v1(array $matching,array $args):array {
    $ids=array_values(array_unique(array_filter(array_map(
        static fn($value):int => is_scalar($value) && is_numeric($value) && (int)$value>0 ? (int)$value : 0,
        $matching
    ))));
    if(array_key_exists('post__in',$args)){
        $raw=(array)$args['post__in'];
        if($raw){
            // Query 310 and archive may receive post__in=[0] (or other
            // invalid ID markers) from prior AND filters. Do not discard
            // the sentinel and re-include date-eligible Rate IDs.
            foreach($raw as $value) {
                if(!is_scalar($value) || !is_numeric($value)
                   || (int)$value<=0) return [0];
            }
            $existing=array_values(array_unique(array_map('intval',$raw)));
            if(!$existing)return [0];
            $ids=array_values(array_intersect($ids,$existing));
        }
    }
    return $ids?:[0];
}

/** Shared read-only date eligibility for the native archive and presentation consumers. */
function mad4b_unified_date_matching_locale_v1(array $intent):array {
    static $memo=[];
    $lang=has_filter('wpml_current_language')?(string)apply_filters('wpml_current_language',null):'';
    $key=hash('sha256',wp_json_encode([$intent['date_from'],$intent['date_to'],$intent['mode'],$lang]));
    if(!isset($memo[$key])){
        $matching=MAD4B_Unified_Date_Intent_V1::matching_tour_ids($intent);
        if($lang!==''&&has_filter('wpml_object_id')){
            $matching=array_map(static fn($id):int=>(int)apply_filters('wpml_object_id',$id,'tours-and-activities',false,$lang),$matching);
        }
        $memo[$key]=array_values(array_unique(array_filter(array_map('intval',$matching),static fn($id)=>$id>0&&get_post_type($id)==='tours-and-activities'&&get_post_status($id)==='publish')));
    }
    return $memo[$key];
}

/** Explicit canonical date projection; never reads or mutates request globals. */
add_filter('dfsb_commerce_date_count_projection',static function($prior,array $context){
    if(!mad4b_unified_date_enabled_v1()||!function_exists('shared_presentation_catalog_contract_v1'))return $prior;
    $contract=shared_presentation_catalog_contract_v1();
    if(($context['provider']??'').'/'.($context['query_id']??'')!==($contract['provider']??null))return $prior;
    $language=(string)($context['language']??'');
    if(has_filter('wpml_current_language')&&($language===''||$language!==(string)apply_filters('wpml_current_language',null)))return $prior;
    $input=$context['commerce_date_params']??null;
    if(!is_array($input)||!$input||array_diff(array_keys($input),['mad4b_date_mode','mad4b_date_from','mad4b_date_to','travel_date','legacy_archive_date']))return $prior;
    foreach($input as $value){if(!is_string($value)||$value==='')return $prior;}
    $legacyWindow=null;$nativeMetaConsumed=false;
    if(isset($input['legacy_archive_date'])){
        if(count($input)!==1)return $prior;
        $legacyWindow=MAD4B_Unified_Date_Intent_V1::parse_legacy_window($input['legacy_archive_date']);
        if(!$legacyWindow)return $prior;
        $input=['mad4b_date_mode'=>$legacyWindow['from']===$legacyWindow['to']?'fixed':'flex','mad4b_date_from'=>$legacyWindow['from'],'mad4b_date_to'=>$legacyWindow['to']];
        if(array_key_exists('commerce_native_meta_query',$context)){
            $meta=$context['commerce_native_meta_query'];
            if(!is_array($meta)||!$meta)return $prior;
            $remaining=mad4b_unified_date_strip_legacy_archive_meta_v1($meta,$legacyWindow);
            if($remaining===$meta||array_diff_key($remaining,['relation'=>true]))return $prior;
            $nativeMetaConsumed=true;
        }
    }
    if(isset($input['travel_date'])){
        if(count($input)!==1)return $prior;
        $date=MAD4B_Unified_Date_Intent_V1::parse_legacy_date($input['travel_date']);
        if(!$date)return $prior;
        $input=['mad4b_date_mode'=>'fixed','mad4b_date_from'=>$date];
    }
    $intent=MAD4B_Unified_Date_Intent_V1::normalize($input,true,0);
    if(!is_array($intent))return $prior;
    return ['contract'=>'mad4b.date-count-projection.v1','post_ids'=>mad4b_unified_date_matching_locale_v1($intent),
        'language'=>$language,'authorizing'=>false,'booking_authorized'=>false,'native_meta_consumed'=>$nativeMetaConsumed];
},10,2);

/** JSF and JetEngine retain their own query providers. We narrow only their tour archive listing. */
add_filter('jet-engine/query-builder/types/posts-query/args', static function($args,$query) {
    if (!mad4b_unified_date_enabled_v1() || !is_array($args)) return $args;
    if (!is_object($query) || !in_array((string)($query->query_id??''),['tours_query_archive'],true)) return $args;
    $request = mad4b_unified_date_request_v1();
    if (($request['status']??'absent')==='absent') return $args;
    if ($request['status']==='invalid') {
        $args['post__in']=[0];
        return $args;
    }
    $matching=mad4b_unified_date_matching_locale_v1($request['intent']);
    if(!empty($request['legacy_archive_window']) && is_array($args['meta_query']??null)) {
        $args['meta_query']=mad4b_unified_date_strip_legacy_archive_meta_v1($args['meta_query'],$request['legacy_archive_window']);
    }
    $args['post__in']=mad4b_unified_date_intersect_post_ids_v1($matching,$args);
    return $args;
}, 65, 2);


/** JetSearch REST suggestions: filter on the server, not by hiding DOM cards. */
add_filter('jet-search/ajax-search/query-args',static function($args,$handler){
    if(!mad4b_unified_date_enabled_v1()||!is_array($args))return $args;
    $url=(string)($_SERVER['REQUEST_URI']??'');
    if(!str_contains($url,'/jet-search/v1/search-posts')
       && !(wp_doing_ajax() && ($_REQUEST['action']??'')==='jet_ajax_search'))return $args;
    $types=(array)($args['post_type']??[]);
    if(!in_array('tours-and-activities',$types,true))return $args;
    if(!isset($_GET['mad4b_date_mode']))return $args;
    $keys=['mad4b_date_mode','mad4b_date_from','mad4b_date_to'];$data=[];
    foreach($keys as $key){
        if(!isset($_GET[$key]))continue;
        if(!is_scalar($_GET[$key])){$args['post__in']=[0];return $args;}
        $data[$key]=sanitize_text_field(wp_unslash((string)$_GET[$key]));
    }
    $parsed=MAD4B_Unified_Date_Intent_V1::normalize($data,true,mad4b_unified_date_current_tour_id_v1());
    if(!is_array($parsed) || is_wp_error($parsed)){$args['post__in']=[0];return $args;}
    $ids=MAD4B_Unified_Date_Intent_V1::matching_tour_ids($parsed);
    $args['post__in']=mad4b_unified_date_intersect_post_ids_v1($ids,$args);
    return $args;
},75,2);

/**
 * Restore the native WCML display currency for JetSmartFilters Ajax only.
 * It never overrides rate currency, FX tables, checkout or payments.
 */
function mad4b_unified_date_currency_context_ajax_v1():void {
    if(!mad4b_unified_date_enabled_v1())return;
    if(!in_array((string)($_POST['provider']??''),[
      'jet-engine/tour_rates_accordion','jet-engine/tours_query_archive'],true))return;
    $raw_currency=null;
    if(isset($_POST['mad4b_currency'])&&is_string($_POST['mad4b_currency'])){
        $raw_currency=$_POST['mad4b_currency'];
    }elseif(isset($_POST['query'])&&is_array($_POST['query'])&&is_string($_POST['query']['mad4b_currency']??null)){
        $raw_currency=$_POST['query']['mad4b_currency'];
    }
    if($raw_currency===null)return;
    $currency=strtoupper(sanitize_text_field(wp_unslash($raw_currency)));
    $settings=get_option('_wcml_settings',[]);
    if(!in_array($currency,['USD','EUR','EGP','GBP'],true)
       ||!isset($settings['currency_options'][$currency]))return;
    $wcml=$GLOBALS['woocommerce_wpml']->multi_currency??null;
    if(is_object($wcml)&&method_exists($wcml,'set_client_currency')
       &&function_exists('WCML\functions\getSitePress')) {
       $wcml->set_client_currency($currency);
    }
}
add_action('wp_ajax_jet_smart_filters','mad4b_unified_date_currency_context_ajax_v1',0);
add_action('wp_ajax_nopriv_jet_smart_filters','mad4b_unified_date_currency_context_ajax_v1',0);
/** Get read-only date coverage for the Rates section; never adjust amounts. */
function mad4b_unified_tour_rates_for_date_v1(int $tourId,array $intent):array {
    if($tourId<1 || ($intent['contract']??'')!==MAD4B_Unified_Date_Intent_V1::CONTRACT)return [];
    $allowed=function_exists('shared_product_eligible_tour_rate_ids')
        ? shared_product_eligible_tour_rate_ids($tourId):[];
    if(!is_array($allowed))return [];
    $result=[];
    foreach($allowed as $rateId){
        $rateId=absint($rateId);
        if(!$rateId || get_post_type($rateId)!=='tour-rates' || get_post_status($rateId)!=='publish')continue;
        $rateFrom=get_post_meta($rateId,'tour_rate_start_date',true);
        $rateTo=get_post_meta($rateId,'tour_rate_end_date',true);
        if(!is_numeric($rateFrom)||!is_numeric($rateTo))continue;
        if((int)$rateFrom <= (int)$intent['window_to_ts'] &&
           (int)$rateTo >= (int)$intent['window_from_ts'])$result[]=$rateId;
    }
    return array_values(array_unique($result));
}
/**
 * Tour Rate Date Intent read-only projection.
 * Preserves JetEngine query 310, existing package/season constraints and
 * the underlying native JetSmartFilters Date Range widget.
 * UI writes a canonical URL; this server filter is the source of truth.
 */
add_filter('jet-engine/query-builder/types/posts-query/args', static function($args,$query){
    if(!mad4b_unified_date_enabled_v1() || !is_array($args) || !is_object($query)) return $args;
    if((int)($query->id??0)!==310
       || !in_array((string)($query->query_id??''),['tour_rates','tour_rates_accordion'],true))return $args;
    if(is_admin() && !wp_doing_ajax())return $args;
    $request=mad4b_unified_date_request_v1();
    if(($request['status']??'absent')==='absent')return $args;
    if(($request['status']??'')!=='valid'){
        $args['post__in']=[0];
        return $args;
    }
    $tourId = mad4b_unified_date_current_tour_id_v1($args);
    if(!$tourId || get_post_type($tourId)!=='tours-and-activities'){
        $args['post__in']=[0];
        return $args;
    }
    $matching=mad4b_unified_tour_rates_for_date_v1($tourId,$request['intent']);
    $args['post__in']=mad4b_unified_date_intersect_post_ids_v1($matching,$args);
    return $args;
},85,2);
add_action('init', static function():void {
    add_shortcode('mad4b_unified_date_picker', static function($attrs):string {
        if (!mad4b_unified_date_enabled_v1()) return '';
        $a=shortcode_atts(['context'=>'archive'],$attrs,'mad4b_unified_date_picker');
        $context=in_array((string)$a['context'],['home','archive'],true)?$a['context']:'archive';
        return '<div class="mad4b-ud-root" data-mad4b-date-context="'.esc_attr($context).'"></div>';
    });
}, 15);

add_action('wp_enqueue_scripts', static function():void {
    if (!mad4b_unified_date_enabled_v1()) return;
    if (!is_front_page() && !is_post_type_archive('tours-and-activities')
        && !is_singular('tours-and-activities')) return;
    if (!wp_script_is('flatpickr','registered')) {
        wp_register_script('flatpickr',plugins_url('assets/libs/flatpickr/flatpickr.min.js',WP_PLUGIN_DIR.'/fluentform/fluentform.php'),[],null,true);
    }
    if (!wp_style_is('flatpickr','registered')) {
        wp_register_style('flatpickr',plugins_url('assets/libs/flatpickr/flatpickr.min.css',WP_PLUGIN_DIR.'/fluentform/fluentform.php'),[],null);
    }
    wp_enqueue_script('flatpickr');
    wp_enqueue_style('flatpickr');
    wp_enqueue_style('mad4b-unified-date-v1',plugins_url('assets/unified-date-v0.3.18.css',__FILE__),['flatpickr'],'0.3.18.16');
    wp_enqueue_script('mad4b-unified-date-v1',plugins_url('assets/unified-date-v0.4.8.js',__FILE__),['flatpickr'],'0.4.8.20',true);
    if (!has_filter('script_loader_tag', 'mad4b_unified_date_defer_sync_v1')) {
        add_filter('script_loader_tag', 'mad4b_unified_date_defer_sync_v1', 999, 2);
    }
    $data=[
        'archiveUrl'=>home_url('/tours-and-activities/'),
        'ajaxUrl'=>admin_url('admin-ajax.php'),
        'policy'=>MAD4B_Unified_Date_Intent_V1::settings(is_singular('tours-and-activities')?(int)get_queried_object_id():0),
        'today'=>wp_date('Y-m-d'),
        'request'=>mad4b_unified_date_request_v1(),
        // Optional per-company Elementor search Popup. Disabled on unconfigured sites.
        'mobilePopupId'=>is_front_page()?max(0,(int)get_option('mad4b_unified_date_mobile_popup_id',0)):0,
        'destinationPlaceholder'=>__('Destination','mad4b-commerce'),
        'destinations'=>is_front_page()&&taxonomy_exists('destinations')?array_values(array_map(static function($t){return['id'=>(int)$t->term_id,'name'=>(string)$t->name,'slug'=>(string)$t->slug,'parent'=>(int)$t->parent,'count'=>(int)(($mc=mad4b_ud_dest_counts_v1())&&isset($mc[(int)$t->term_id])?$mc[(int)$t->term_id]:0)];},is_array($dt=get_terms(['taxonomy'=>'destinations','hide_empty'=>true,'orderby'=>'name','order'=>'ASC']))?array_values(array_filter($dt,static function($t){$mc=mad4b_ud_dest_counts_v1();return isset($mc[(int)$t->term_id])&&$mc[(int)$t->term_id]>0&&mad4b_ud_dest_is_active_v1((int)$t->term_id);})):[])):[],
        'context'=>is_front_page()?'home':(is_singular('tours-and-activities')?'single':'archive'),
    ];
    // One verified Tour / Program schedule, sourced from the ORIGINAL owner.
    // Never infer a combined Cruise rate program from unrelated Tour weekdays.
    if (is_singular('tours-and-activities') &&
        class_exists('Shared_Product_Program_Schedule',false) &&
        class_exists('MAD4B_Cruise_Program_Context_V1',false)) {
        $tourId=(int)get_queried_object_id();
        $cruise=MAD4B_Cruise_Program_Context_V1::resolve($tourId);
        $canonical=MAD4B_Cruise_Program_Context_V1::canonical($tourId);
        $scheduleTour=$canonical?:$tourId;
        $schedule=Shared_Product_Program_Schedule::schedule_decision($scheduleTour);
        $known=($schedule['status']??'')==='eligible' &&
            !empty($schedule['weekdays']);
        if(!empty($cruise['cruise']))
            $known=$known && ($cruise['selection_status']??'')==='selected' &&
              (int)($cruise['selected_program_id']??0)>0 &&
              count((array)($cruise['linked_program_ids']??[]))===1 &&
              empty($cruise['requires_supplier_confirmation']);
        if($known && class_exists('MAD4B_Signed_Schedule_Bridge_V1',false) &&
           MAD4B_Signed_Schedule_Bridge_V1::policy_mode()==='verified_only')
            $data['operatingSchedule']=[
                'status'=>'verified_weekday_source',
                'weekdays'=>array_values(array_map('intval',$schedule['weekdays'])),
                'include'=>array_values((array)$schedule['exceptions']['include']),
                'exclude'=>array_values((array)$schedule['exceptions']['exclude']),
                'programId'=>(int)($cruise['selected_program_id']??0),
                'bookingConfirmed'=>false,
            ];
    }
    if (is_singular('tours-and-activities') && ($data['request']['status']??'')==='valid') {
        $tourId=get_queried_object_id();
        $data['rateEligibleIds']=mad4b_unified_tour_rates_for_date_v1((int)$tourId,$data['request']['intent']);
        $data['rateContext']='date_window_coverage_only';
    }
    // Never include raw request values, checkout data or secrets in this public config.
    if (($data['request']['status']??'')==='valid') {
        $safe=$data['request']['intent'];
        $data['request']=['status'=>'valid','mode'=>$safe['mode'],'from'=>$safe['date_from'],'to'=>$safe['date_to']];
    }
    wp_add_inline_script('mad4b-unified-date-v1','window.MAD4BUnifiedDateV1='.wp_json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
}, 60);

// The Elementor container owns order, sizing, wrapping, help and Apply.
// Keep JetSmartFilters' provider inputs for the native query and no-JS fallback.
add_filter('elementor/widget/render_content',static function($html,$widget){
    if ($widget->get_name() !== 'jet-smart-filters-date-range'
        || !mad4b_unified_date_enabled_v1() || !is_singular('tours-and-activities')
        || !in_array('mad4b-native-date',explode(' ',(string)$widget->get_settings('_css_classes')),true)
        || !in_array($widget->get_settings('query_id'),['tour_rates','tour_rates_accordion'],true)
        || !str_contains($html,'jet-date-range')) return $html;
    $label=esc_html__('Travel Dates','mad4b-commerce');
    return '<div class="mad4b-ud-root mad4b-ud mad4b-ud--rates" data-mad4b-date-context="rates">'
        .'<button type="button" class="mad4b-ud__trigger" aria-haspopup="dialog" aria-expanded="false">'
        .'<span class="mad4b-ud__summary">'.$label.'</span><span aria-hidden="true">⌄</span></button></div>'
        .'<div hidden>'.$html.'</div><noscript>'.$html.'</noscript>';
},20,2);

if (!function_exists('mad4b_unified_date_defer_sync_v1')) {
    function mad4b_unified_date_defer_sync_v1(string $tag, string $handle): string {
        if ($handle !== 'mad4b-unified-date-v1' || stripos($tag, ' defer') !== false || stripos($tag, ' async') !== false) return $tag;
        return preg_replace('/^<script\b/i', '<script defer', $tag, 1) ?: $tag;
    }
}


// Public read-only AJAX destination search for the Passport-style hero search popover.
if (!function_exists('mad4b_ud_dest_search_ajax_v1')) {
    function mad4b_ud_dest_search_ajax_v1(){
        $q = isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
        if (!taxonomy_exists('destinations')) wp_send_json_success([]);
        $args = ['taxonomy'=>'destinations','hide_empty'=>true,'orderby'=>'name','order'=>'ASC','number'=>30];
        if ($q !== '') $args['search'] = $q;
        else $args['parent'] = 0;
        $terms = get_terms($args);
        if (is_wp_error($terms)) wp_send_json_success([]);
        $out = [];
        foreach ($terms as $t) {
            $pn = '';
            if ((int)$t->parent > 0) {
                $pt = get_term((int)$t->parent, 'destinations');
                if ($pt && !is_wp_error($pt)) $pn = (string)$pt->name;
            }
            $cnt_w=(int)(($mc=mad4b_ud_dest_counts_v1())&&isset($mc[(int)$t->term_id])?$mc[(int)$t->term_id]:0); if($cnt_w<=0||!mad4b_ud_dest_is_active_v1((int)$t->term_id)) continue; $out[] = ['id'=>(int)$t->term_id,'name'=>(string)$t->name,'parent'=>(int)$t->parent,'parentName'=>$pn,'count'=>(int)(($mc=mad4b_ud_dest_counts_v1())&&isset($mc[(int)$t->term_id])?$mc[(int)$t->term_id]:0)];
        }
        wp_send_json_success($out);
    }
    add_action('wp_ajax_mad4b_ud_dest_search','mad4b_ud_dest_search_ajax_v1');
    add_action('wp_ajax_nopriv_mad4b_ud_dest_search','mad4b_ud_dest_search_ajax_v1');
}


// WPML-aware published tour count per destination term (cached 5m per language).
if (!function_exists('mad4b_ud_dest_counts_v1')) {
    function mad4b_ud_dest_counts_v1($lang = '') {
        global $wpdb;
        $lang = $lang ?: (string) apply_filters('wpml_current_language', '');
        $ck = 'mad4b_ud_dc_' . preg_replace('/[^a-z0-9_-]/i', '', $lang ?: 'all');
        $cached = get_transient($ck);
        if (is_array($cached)) return $cached;
        $icl = $wpdb->prefix . 'icl_translations';
        $has_icl = ($lang !== '') && ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $icl)) === $icl);
        if ($has_icl) {
            $sql = $wpdb->prepare(
                "SELECT tr.term_taxonomy_id, tt.term_id, COUNT(DISTINCT p.ID) AS cnt
                 FROM {$wpdb->term_relationships} tr
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'destinations'
                 INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = 'tours-and-activities' AND p.post_status = 'publish'
                 INNER JOIN {$icl} icl ON icl.element_id = p.ID AND icl.element_type = 'post_tours-and-activities' AND icl.language_code = %s
                 GROUP BY tr.term_taxonomy_id, tt.term_id",
                $lang
            );
        } else {
            $sql = "SELECT tr.term_taxonomy_id, tt.term_id, COUNT(DISTINCT p.ID) AS cnt
                    FROM {$wpdb->term_relationships} tr
                    INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'destinations'
                    INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = 'tours-and-activities' AND p.post_status = 'publish'
                    GROUP BY tr.term_taxonomy_id, tt.term_id";
        }
        $rows = $wpdb->get_results($sql);
        $out = [];
        if (is_array($rows)) {
            foreach ($rows as $r) $out[(int)$r->term_id] = (int)$r->cnt;
        }
        set_transient($ck, $out, 300);
        return $out;
    }
}


// Enforce company DB-driven `destination-activation` policy across destination levels (+ WPML source ID fallback).
if (!function_exists('mad4b_ud_dest_is_active_v1')) {
    function mad4b_ud_dest_is_active_v1($term_id) {
        static $policy = null;
        if ($policy === null) {
            $raw = get_option('destination-activation', []);
            $c = is_array($raw) ? array_map('intval', (array)($raw['active_continents'] ?? [])) : [];
            $k = is_array($raw) ? array_map('intval', (array)($raw['active_countries'] ?? [])) : [];
            $g = is_array($raw) ? array_map('intval', (array)($raw['active_governorates'] ?? [])) : [];
            $policy = ['on' => (count($c)+count($k)+count($g)) > 0, 'cont' => array_flip($c), 'ctry' => array_flip($k), 'gov' => array_flip($g)];
        }
        $tid = (int)$term_id;
        if ($tid <= 0) return false;
        $def_lang = (string) apply_filters('wpml_default_language', '');
        $src_id = $def_lang ? (int) apply_filters('wpml_object_id', $tid, 'destinations', true, $def_lang) : $tid;
        foreach (array_unique([$tid, $src_id]) as $check_id) {
            $pub = get_term_meta($check_id, 'is_public', true);
            $pst = get_term_meta($check_id, 'destination_public_status', true);
            if ($pub === '0' || $pub === 0 || $pub === 'false' || $pst === '0' || strtolower((string)$pst) === 'inactive' || strtolower((string)$pst) === 'hidden' || strtolower((string)$pst) === 'draft') {
                return false;
            }
        }
        if (!$policy['on']) return true;
        $chain = [];
        $cur = get_term($tid, 'destinations');
        $guard = 0;
        while ($cur && !is_wp_error($cur) && $guard++ < 6) {
            $cid = (int)$cur->term_id;
            $csrc = $def_lang ? (int) apply_filters('wpml_object_id', $cid, 'destinations', true, $def_lang) : $cid;
            $chain[] = [$cid, $csrc];
            $cur = $cur->parent > 0 ? get_term((int)$cur->parent, 'destinations') : null;
        }
        if (!$chain) return false;
        $chain = array_reverse($chain); // [0]=continent, [1]=country, [2]=governorate, [3+]=child
        $in = static function($pair, $map) { return isset($map[$pair[0]]) || isset($map[$pair[1]]); };
        if (isset($chain[0]) && !empty($policy['cont']) && !$in($chain[0], $policy['cont'])) return false;
        if (isset($chain[1]) && !empty($policy['ctry']) && !$in($chain[1], $policy['ctry'])) return false;
        if (isset($chain[2]) && !empty($policy['gov']) && !$in($chain[2], $policy['gov'])) return false;
        return true;
    }
}
