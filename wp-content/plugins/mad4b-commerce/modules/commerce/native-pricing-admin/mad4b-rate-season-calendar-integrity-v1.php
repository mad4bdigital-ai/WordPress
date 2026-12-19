<?php
/**
 * Plugin Name: MAD4B Rate Season Calendar Integrity
 * Description: Bound Query 310 native Rate availability to season term month/day metadata and Date Intent, preserving JetSmartFilters AND semantics.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Rate_Season_Calendar_Integrity_V1 {
    private static int $verifiedAjaxTour=0;

    /**
     * Restore the translated published Tour language before JetEngine Query
     * 310 evaluates public pricing eligibility. Native JetSmartFilters AJAX
     * runs at admin-ajax.php and otherwise defaults to the site language.
     * Require vendor's exact signed settings plus same-origin verified Tour
     * permalink and the authored Elementor provider/listing binding.
     */
    public static function prepare_ajax_locale():void {
        if(!wp_doing_ajax()||($_SERVER['REQUEST_METHOD']??'')!=='POST'
          ||(string)($_POST['action']??'')!=='jet_smart_filters'
          ||!function_exists('jet_smart_filters'))return;
        $provider=(string)($_POST['provider']??'');
        if(!in_array($provider,['jet-engine/tour_rates','jet-engine/tour_rates_accordion'],true))
            return;
        $settings=$_POST['settings']??null;
        if(!is_array($settings))return;
        $short=substr($provider,strlen('jet-engine/'));
        if((string)($settings['_element_id']??'')!==$short
          ||(int)($settings['custom_query_id']??0)!==310)return;
        $signature=(string)($settings['jsf_signature']??'');
        if(!preg_match('/^[a-f0-9]{32}$/D',$signature))return;
        unset($settings['jsf_signature']);
        $vendor=jet_smart_filters()->render;
        $canonicalSignature=(string)$vendor->create_signature(
          $vendor->prepare_provider_settings_for_signature($settings,'jet-engine'));
        if(!hash_equals($canonicalSignature,$signature))return;
        $ref=wp_get_referer();
        $base=strtolower((string)wp_parse_url(home_url('/'),PHP_URL_HOST));
        $refHost=strtolower((string)wp_parse_url((string)$ref,PHP_URL_HOST));
        $requestHost=strtolower((string)($_SERVER['HTTP_HOST']??''));
        $refScheme=strtolower((string)wp_parse_url((string)$ref,PHP_URL_SCHEME));
        if(!$ref||!in_array($refScheme,['https','http'],true)
          ||$base===''||$refHost!==$base
          ||$requestHost!==$base)return;
        $tour=(int)url_to_postid((string)$ref);
        if(!$tour||get_post_type($tour)!=='tours-and-activities'
          ||get_post_status($tour)!=='publish')return;
        $details=apply_filters('wpml_post_language_details',null,$tour);
        $target=is_array($details)?(string)($details['language_code']??''):'';
        if(!preg_match('/^[a-z]{2,5}$/D',$target))return;
        $prior=(string)apply_filters('wpml_current_language','');
        if($prior!==$target)do_action('wpml_switch_language',$target);
        $canonical=(string)wp_parse_url(get_permalink($tour),PHP_URL_PATH);
        $path=(string)wp_parse_url((string)$ref,PHP_URL_PATH);
        $canonical=untrailingslashit(rawurldecode($canonical));
        $path=untrailingslashit(rawurldecode($path));
        $valid=$canonical!==''&&($path===$canonical||
          str_starts_with($path,$canonical.'/jsf/'));
        $expected=class_exists('MAD4B_Rate_Filter_Provider_Binding_V1',false)
          ?MAD4B_Rate_Filter_Provider_Binding_V1::expected_listing($short):0;
        if(!$valid||$expected<1
          ||(int)($settings['lisitng_id']??0)!==$expected){
            if($prior!==''&&$prior!==$target)do_action('wpml_switch_language',$prior);
            return;
        }
        self::$verifiedAjaxTour=$tour;
    }
    public static function signed_ajax(int $tour,string $provider,int $listing):void {
        if(wp_doing_ajax()&&in_array($provider,
            ['jet-engine/tour_rates','jet-engine/tour_rates_accordion'],true))
            self::$verifiedAjaxTour=$tour;
    }
    private static function is_rate_query($query):bool {
        return is_object($query)&&(int)($query->id??0)===310
            &&($query->query_id??'')==='tour_rates';
    }
    public static function request_tour(array $args=[]):int {
        if(wp_doing_ajax()){
            if((string)($_POST['action']??'')!=='jet_smart_filters'
                ||!in_array((string)($_POST['provider']??''),
                   ['jet-engine/tour_rates','jet-engine/tour_rates_accordion'],true))
                return 0;
            if(self::$verifiedAjaxTour)return self::$verifiedAjaxTour;
            // JetSmartFilters signs the actual provider settings, but the
            // prior signed_context_accepted bridge expects queried_id which
            // may not be sent by JetEngine. Independently verify the same
            // native vendor signature and the authored provider binding.
            $settings=$_POST['settings']??null;
            if(!is_array($settings)||!function_exists('jet_smart_filters'))return 0;
            $provider=substr((string)($_POST['provider']??''),strlen('jet-engine/'));
            if(!in_array($provider,['tour_rates','tour_rates_accordion'],true)
                ||(string)($settings['_element_id']??'')!==$provider
                ||(int)($settings['custom_query_id']??0)!==310)return 0;
            $signature=(string)($settings['jsf_signature']??'');
            if(!preg_match('/^[a-f0-9]{32}$/D',$signature))return 0;
            unset($settings['jsf_signature']);
            $render=jet_smart_filters()->render;
            $prepared=$render->prepare_provider_settings_for_signature($settings,'jet-engine');
            $expected=(string)$render->create_signature($prepared);
            if(!hash_equals($expected,$signature))return 0;
            $tour=absint($args['queried_object_id']??0);
            if(!$tour||get_post_type($tour)!=='tours-and-activities'
                ||get_post_status($tour)!=='publish'
                ||!class_exists('Shared_Product_Presentation_Context_v1'))return 0;
            $ref=wp_get_referer();
            $ctx=$ref?Shared_Product_Presentation_Context_v1::resolve_referer(
                $tour,(string)$ref,(string)($_SERVER['HTTP_HOST']??'')):[];
            if(empty($ctx['ok'])||$provider!==(string)($ctx['provider_id']??'')
                ||(int)($settings['lisitng_id']??0)!==(int)($ctx['listing_id']??0))return 0;
            self::$verifiedAjaxTour=$tour;
            return $tour;
        }
        if(is_admin()||!is_singular('tours-and-activities'))return 0;
        $tour=(int)get_queried_object_id();
        return $tour>0&&get_post_status($tour)==='publish'?$tour:0;
    }
    /** @return array{active:bool,term:?WP_Term,invalid:bool} */
    public static function selected_season():array {
        $raw=null;
        if(wp_doing_ajax()){
            if(!self::$verifiedAjaxTour)return ['active'=>false,'term'=>null,'invalid'=>false];
            $query=$_POST['query']??[];
            if(!is_array($query))return ['active'=>true,'term'=>null,'invalid'=>true];
            foreach(['_tax_query_season','season'] as $key)
                if(array_key_exists($key,$query)){$raw=$query[$key];break;}
        }else{
            $path=rawurldecode((string)wp_parse_url(
                (string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH));
            if(preg_match('~(?:^|/)jsf/jet-engine:(?:tour_rates|tour_rates_accordion)/(?:[^?#]*/)?tax/season:([^/]+)(?:/|$)~',
                $path,$m))$raw=$m[1];
            else foreach(['_tax_query_season','season'] as $key) {
                if(array_key_exists($key,$_GET)){$raw=$_GET[$key];break;}
            }
        }
        if($raw===null||$raw==='')return ['active'=>false,'term'=>null,'invalid'=>false];
        if(!is_scalar($raw)||strlen((string)$raw)>90)
            return ['active'=>true,'term'=>null,'invalid'=>true];
        $value=trim(sanitize_text_field(wp_unslash((string)$raw)));
        $term=null;
        if(preg_match('/^[1-9][0-9]*$/D',$value))
            $term=get_term(absint($value),'season');
        else if(preg_match('/^[a-z0-9-]+$/D',$value))
            $term=get_term_by('slug',$value,'season');
        if(!$term instanceof WP_Term||$term->taxonomy!=='season')
            return ['active'=>true,'term'=>null,'invalid'=>true];
        return ['active'=>true,'term'=>$term,'invalid'=>false];
    }
    /**
     * Read JetSmartFilters' native date facet without requiring the optional
     * full Commerce runtime. Same strict UTC parser and 730-day maximum as
     * shared_presentation_tour_rate_window_v1(), whose upstream definition
     * is guarded by MAD4B_COMMERCE_RUNTIME_ENABLED on some companies.
     */
    private static function native_window($raw):?array {
        if(!is_scalar($raw) || !preg_match(
          '/^([0-9]{4}\.[0-9]{1,2}\.[0-9]{1,2})(?:-([0-9]{4}\.[0-9]{1,2}\.[0-9]{1,2}))?$/D',
          (string)$raw,$m))return null;
        $timestamps=[];
        foreach([$m[1],$m[2]??$m[1]]as $value){
            [$year,$month,$day]=array_map('intval',explode('.',$value));
            if(!checkdate($month,$day,$year))return null;
            $date=DateTimeImmutable::createFromFormat('!Y.n.j',
               sprintf('%04d.%d.%d',$year,$month,$day),new DateTimeZone('UTC'));
            if(!$date)return null;
            $timestamps[]=$date->getTimestamp();
        }
        if($timestamps[0]>$timestamps[1]
          ||$timestamps[1]-$timestamps[0]>730*DAY_IN_SECONDS)return null;
        return ['from'=>$timestamps[0],'to'=>$timestamps[1]+DAY_IN_SECONDS-1];
    }
    public static function selected_window():array {
        $window=null;
        if(function_exists('mad4b_unified_date_request_v1')){
            $request=mad4b_unified_date_request_v1();
            if(($request['status']??'absent')==='invalid')
                return ['active'=>true,'invalid'=>true,'from'=>null,'to'=>null];
            if(($request['status']??'absent')==='valid'){
                $intent=(array)($request['intent']??[]);
                $from=(string)($intent['date_from']??'');
                $to=(string)($intent['date_to']??$from);
                $window=['from'=>$from,'to'=>$to];
            }
        }
        $query=wp_doing_ajax()?($_POST['query']??[]):$_REQUEST;
        if(is_array($query)){
            $key='_meta_query_advanced_date__any__tour_rate_start_date__tour_rate_end_date|date';
            if(isset($query[$key])){
                $raw=wp_unslash($query[$key]);
                $parsed=function_exists('shared_presentation_tour_rate_window_v1')
                  ?shared_presentation_tour_rate_window_v1($raw)
                  :self::native_window($raw);
                if(!$parsed)return ['active'=>true,'invalid'=>true,'from'=>null,'to'=>null];
                $native=['from'=>gmdate('Y-m-d',$parsed['from']),
                          'to'=>gmdate('Y-m-d',$parsed['to'])];
                $window=$window
                    ? ['from'=>max($window['from'],$native['from']),
                       'to'=>min($window['to'],$native['to'])]
                    : $native;
            }
        }
        if(!$window)return ['active'=>false,'invalid'=>false,'from'=>null,'to'=>null];
        foreach(['from','to']as $k)if(!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$window[$k]??''))
            return ['active'=>true,'invalid'=>true,'from'=>null,'to'=>null];
        return ['active'=>true,'invalid'=>$window['from']>$window['to'],
                'from'=>$window['from'],'to'=>$window['to']];
    }
    public static function policy_term_id(WP_Term $term):int {
        if($term->taxonomy!=='season')return 0;
        $translated=(int)$term->term_id;
        // Explicit locale config (including season_enabled=0) always wins.
        if(get_term_meta($translated,'season_enabled',true)!=='')return $translated;
        if(function_exists('shared_product_season_policy_term_id')){
            $resolved=(int)shared_product_season_policy_term_id($term);
            if($resolved>0&&get_term_meta($resolved,'season_enabled',true)!=='')
                return $resolved;
        }
        // The shared Commerce pricing runtime is not always enabled for
        // public presentation. Keep exactly the same bidirectional WPML
        // policy inheritance independently in Query 310.
        $default=(string)apply_filters('wpml_default_language','');
        $current=(string)apply_filters('wpml_current_language','');
        if($default===''||$current===''||$default===$current)return $translated;
        $original=(int)apply_filters('wpml_object_id',$translated,'season',false,$default);
        if(!$original||$original===$translated
            ||get_term_meta($original,'season_enabled',true)==='')return $translated;
        $back=(int)apply_filters('wpml_object_id',$original,'season',false,$current);
        return $back===$translated?$original:$translated;
    }
    /**
     * True iff the period shares at least one entire travel calendar date
     * with the season's recurring term-meta month/day interval.
     * This handles Winter crossing New Year and inclusive endpoints.
     */
    public static function period_overlaps(WP_Term $term,string $from,string $to):bool {
        if($term->taxonomy!=='season'||$from>$to)return false;
        $sid=self::policy_term_id($term);
        if($sid<=0||get_term_meta($sid,'season_enabled',true)!=='1')return false;
        $mode=(string)get_term_meta($sid,'season_mode',true);
        if($mode!==''&&$mode!=='travel')return false;
        $sm=(int)get_term_meta($sid,'season_start_month',true);
        $sd=(int)get_term_meta($sid,'season_start_day',true);
        $em=(int)get_term_meta($sid,'season_end_month',true);
        $ed=(int)get_term_meta($sid,'season_end_day',true);
        $cross=(string)get_term_meta($sid,'season_cross_year',true)==='1';
        $startYear=(int)substr($from,0,4);
        $endYear=(int)substr($to,0,4);
        if($startYear<2000||$endYear>2100||$endYear-$startYear>16)return false;
        for($year=$startYear-1;$year<=$endYear;$year++){
            $finalYear=$year+($cross?1:0);
            if(!checkdate($sm,$sd,$year)||!checkdate($em,$ed,$finalYear))continue;
            $a=sprintf('%04d-%02d-%02d',$year,$sm,$sd);
            $b=sprintf('%04d-%02d-%02d',$finalYear,$em,$ed);
            if($a<=$b&&$a<=$to&&$b>=$from)return true;
        }
        return false;
    }
    public static function rate_matches(int $rate,int $tour,?WP_Term $requested,?array $dates):bool {
        if(get_post_type($rate)!=='tour-rates'||get_post_status($rate)!=='publish'
            ||(int)get_post_meta($rate,'related_tour_id',true)!==$tour)return false;
        $start=(int)get_post_meta($rate,'tour_rate_start_date',true);
        $end=(int)get_post_meta($rate,'tour_rate_end_date',true);
        if($start<=0||$end<$start)return false;
        $from=gmdate('Y-m-d',$start);
        $to=gmdate('Y-m-d',$end);
        if($dates){
            $from=max($from,(string)$dates['from']);
            $to=min($to,(string)$dates['to']);
            if($from>$to)return false;
        }
        $terms=wp_get_post_terms($rate,'season');
        if(is_wp_error($terms))return false;
        if(!$terms)return !$requested; // Preserve unseasoned Rates for date-only searches.
        foreach($terms as $term){
            if(!$term instanceof WP_Term)continue;
            if($requested){
                $canonical=function_exists('shared_product_season_policy_term_id')
                    ? self::policy_term_id($term):(int)$term->term_id;
                $target=self::policy_term_id($requested);
                if((int)$term->term_id!==(int)$requested->term_id
                   &&(!$target||$canonical!==$target))continue;
            }
            if(self::period_overlaps($term,$from,$to))return true;
        }
        return false;
    }
    public static function narrow($args,$query){
        if(!is_array($args)||!self::is_rate_query($query))return $args;
        $tour=self::request_tour($args);
        if(!$tour||get_post_type($tour)!=='tours-and-activities'
            ||get_post_status($tour)!=='publish')return $args;
        $season=self::selected_season();
        $dates=self::selected_window();
        if(!$season['active']&&!$dates['active'])return $args;
        if($season['invalid']||$dates['invalid']){
            $args['post__in']=[0];
            return $args;
        }
        // Never broaden an earlier AND-filter's post__in=[0] deny sentinel.
        $prior=$args['post__in']??[];
        if(!is_array($prior)){$args['post__in']=[0];return $args;}
        if($prior){
            foreach($prior as $p)if(!is_scalar($p)||!is_numeric($p)||(int)$p<1){
                $args['post__in']=[0];return $args;
            }
        }
        $eligible=function_exists('shared_product_eligible_tour_rate_ids')
            ? shared_product_eligible_tour_rate_ids($tour):[];
        if($prior)$eligible=array_values(array_intersect(array_map('intval',$prior),$eligible));
        $passed=[];
        foreach($eligible as $rate) {
            if(self::rate_matches((int)$rate,$tour,$season['term'],
                $dates['active']?['from'=>$dates['from'],'to'=>$dates['to']]:null))
                $passed[]=(int)$rate;
        }
        $args['post__in']=$passed?:[0];
        return $args;
    }
}
add_action('wp_ajax_jet_smart_filters',
    ['MAD4B_Rate_Season_Calendar_Integrity_V1','prepare_ajax_locale'],0);
add_action('wp_ajax_nopriv_jet_smart_filters',
    ['MAD4B_Rate_Season_Calendar_Integrity_V1','prepare_ajax_locale'],0);
add_action('shared_product/presentation/signed_context_accepted',
    ['MAD4B_Rate_Season_Calendar_Integrity_V1','signed_ajax'],20,3);
add_filter('jet-engine/query-builder/types/posts-query/args',
    ['MAD4B_Rate_Season_Calendar_Integrity_V1','narrow'],900,2);
