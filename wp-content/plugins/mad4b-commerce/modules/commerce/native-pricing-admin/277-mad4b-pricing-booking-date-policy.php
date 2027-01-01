<?php
/**
 * Plugin Name: MAD4B Pricing Workspace Booking Date Policy
 * Description: Native JetEngine Pricing Controls -> original Unified Date Intent, with Tour Mode/Tour inheritance.
 * Version: 1.0.4
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Pricing_Booking_Date_Policy_V1', false)) {
final class MAD4B_Pricing_Booking_Date_Policy_V1 {
    public const PAGE='etg-dynamic-pricing-controls';
    public const ORIGINAL='mad4b_unified_date_policy';
    public const TOUR_META='mad4b_booking_min_lead_days_override_v1';
    public const MODE_PREFIX='mad4b_booking_lead_mode_';
    public const GLOBAL_PREFIX='mad4b_booking_date_';
    public const BOUNDS=[
        'min_lead_days'=>[0,365,5],
        'min_flex_gap_days'=>[0,30,2],
        'max_flex_days'=>[1,730,90],
        'max_advance_days'=>[1,1095,730],
    ];
    public const MODES=[
        'tour'=>'Tour / Package','cruise_tour'=>'Cruise Tour',
        'activity'=>'Activity','extra_trip'=>'Extra Trip',
        'day_tour'=>'Day Tour','half_day'=>'Half-Day Tour','other'=>'Other',
    ];

    private static function parse($v,int $min,int $max):?int {
        if(!is_scalar($v) || !preg_match('/^[0-9]{1,4}$/D',trim((string)$v)))return null;
        $n=(int)$v;
        return $n>=$min && $n<=$max?$n:null;
    }
    public static function canonical():array {
        $stored=get_option(self::ORIGINAL,[]);
        $stored=is_array($stored)?$stored:[];
        $out=[];
        foreach(self::BOUNDS as $key=>$rule) {
            $n=self::parse($stored[$key]??null,$rule[0],$rule[1]);
            $out[$key]=$n??$rule[2];
        }
        return $out;
    }
    public static function option_key(string $name):string {
        return self::PAGE.'_'. $name;
    }
    public static function resolve(int $tour):array {
        $min=self::canonical()['min_lead_days'];
        $origin='company';
        if($tour<1||get_post_type($tour)!=='tours-and-activities')
            return ['min_lead_days'=>$min,'source'=>$origin];
        // A translated tour must NOT acquire a different departure window
        // simply because its imported tour_mode or meta differs from the
        // canonical company authoring language. One WPML family = one policy.
        $canonical=$tour;
        if(has_filter('wpml_object_id')) {
            $default=(string)apply_filters('wpml_default_language','en');
            $reference=(int)apply_filters('wpml_object_id',$tour,'tours-and-activities',false,$default);
            if($reference>0&&get_post_type($reference)==='tours-and-activities'
                &&get_post_status($reference)==='publish')$canonical=$reference;
        }
        $mode=(string)get_post_meta($canonical,'tour_mode',true);
        if(!isset(self::MODES[$mode]))$mode='other';
        $saved=self::parse(get_option(self::option_key(self::MODE_PREFIX.$mode),''),0,365);
        if($saved!==null){$min=$saved;$origin='tour_mode';}
        $local=self::parse(get_post_meta($canonical,self::TOUR_META,true),0,365);
        if($local!==null){$min=$local;$origin=$canonical===$tour?'tour_override':'wpml_source_tour';}
        return ['min_lead_days'=>$min,'source'=>$origin,'tour_mode'=>$mode];
    }

    /**
     * Source-backed readiness summary inside the existing Pricing Workspace.
     * Every WPML family counts once, never invents a sailing weekday or
     * promotes missing price fields into a payable WooCommerce order.
     * Cache is short-lived and invalidated by ordinary post/meta/term writes.
     */
    public static function coverage_html():string {
        // JetEngine also assembles option schemas during front-end and REST bootstrap.
        if (!is_admin() || wp_doing_ajax() || wp_doing_cron()
            || (defined('REST_REQUEST') && REST_REQUEST)
            || ($_GET['page'] ?? '') !== self::PAGE) return '';
        if(!current_user_can('edit_posts'))return '';
        $cacheKey='workspace_operating_coverage_v2';
        $cached=wp_cache_get($cacheKey,'mad4b_pricing_readiness');
        if(is_string($cached))return $cached;
        $ids=get_posts(['post_type'=>'tours-and-activities',
            'post_status'=>'publish','numberposts'=>-1,
            'fields'=>'ids','suppress_filters'=>true]);
        $families=[];$language=has_filter('wpml_default_language')
            ?(string)apply_filters('wpml_default_language','en'):'en';
        foreach($ids as $id) {
            $id=(int)$id;$canonical=$id;
            if(has_filter('wpml_object_id')) {
                $parent=(int)apply_filters('wpml_object_id',$id,
                    'tours-and-activities',false,$language);
                if($parent>0 && get_post_type($parent)==='tours-and-activities'
                   &&get_post_status($parent)==='publish')$canonical=$parent;
            }
            if(!isset($families[$canonical]))$families[$canonical]=[];
            $families[$canonical][]=$id;
        }
        $missingSchedules=[];$unpriced=[];$cruiseUnassigned=[];
        foreach($families as $canonical=>$translations) {
            $schedule=class_exists('Shared_Product_Program_Schedule',false)
                ?Shared_Product_Program_Schedule::schedule_decision((int)$canonical):[];
            if(($schedule['status']??'unknown')==='unknown')
                $missingSchedules[]=$canonical;
            $rateReady=false;
            if(class_exists('Commerce\\Composition\\SingleFluentPaymentRouter',false)) {
                $rateReady=(bool)Commerce\Composition\SingleFluentPaymentRouter::rates((int)$canonical);
            }
            // Distinguish source data coverage from payment-route enablement.
            // Tours.dev may be inquiry-only by company policy even with fully
            // populated direct prices; never label every tour as unpriced.
            $unit=class_exists('MAD4B_Component_Selling_Basis_V1',false)
                ?MAD4B_Component_Selling_Basis_V1::unit((int)$canonical)
                :(string)get_post_meta($canonical,'tour_price_unit',true);
            $amount=get_post_meta($canonical,'start_price',true);
            $currency=class_exists('MAD4B_Component_Selling_Basis_V1',false)
                ?MAD4B_Component_Selling_Basis_V1::currency((int)$canonical)
                :(string)get_post_meta($canonical,'tour_base_currency',true);
            $directInputReady=in_array($unit,[
                'per_person','per_room','per_cabin','per_vehicle',
                'per_day','per_trip','table'],true)
                &&is_numeric($amount)&&is_finite((float)$amount)
                &&(float)$amount>0&&preg_match('/^[A-Z]{3}$/D',$currency);
            if(!$rateReady&&!$directInputReady)$unpriced[]=$canonical;
            if(class_exists('MAD4B_Cruise_Program_Context_V1',false)) {
                $cruise=MAD4B_Cruise_Program_Context_V1::resolve((int)$canonical);
                if(!empty($cruise['cruise'])&&($cruise['selection_status']??'')!=='selected')
                    $cruiseUnassigned[]=$canonical;
            }
        }
        $list=static function(array $ids,string $label):string {
            if(!$ids)return '<p>'.esc_html($label).': 0</p>';
            $links=[];
            foreach(array_slice($ids,0,12) as $id) {
                $url=get_edit_post_link($id,'');
                $title=get_the_title($id);
                if($url)$links[]='<a href="'.esc_url($url).'">'.esc_html($title).'</a>';
                else $links[]=esc_html((string)$id);
            }
            return '<p><strong>'.esc_html($label).': '.count($ids).'</strong></p>'
                .'<p>'.implode(' · ',$links)
                .(count($ids)>12?' · …':'').'</p>';
        };
        $html='<div class="mad4b-readiness" aria-label="Original schedule and price coverage">'
            .'<p><strong>Automatic readiness, unique WPML tour families:</strong> '
            .count($families).' published; '.count($ids).' translated posts.</p>'
            .$list($missingSchedules,'Operating weekdays unverified')
            . $list($unpriced,'Missing original Rate/Direct pricing inputs')
            .$list($cruiseUnassigned,'Cruise Program selection unresolved')
            .'<p>Missing supplier dates or price certificates stay inquiry/review-only. '
            .'The site timezone is independent per company. Input completeness does not certify signed checkout. No dates or prices are '
            .'generated, and this summary never confirms supplier inventory.</p></div>';
        wp_cache_set($cacheKey,$html,'mad4b_pricing_readiness',60);
        return $html;
    }
    public static function invalidate_coverage():void {
        wp_cache_delete('workspace_operating_coverage_v2','mad4b_pricing_readiness');
    }
    public static function page_fields(array $fields,$page):array {
        if(!is_object($page)||($page->slug??'')!==self::PAGE)return $fields;
        $known=[];
        foreach($fields as $field)if(is_array($field)&&isset($field['name']))$known[$field['name']]=true;
        $base=self::canonical();
        $items=[
            ['name'=>'mad4b_booking_date_policy_tab_v1',
             'title'=>'Booking & Date Eligibility','object_type'=>'tab','tab_layout'=>'vertical',
             'width'=>'100%'],
            ['name'=>'mad4b_booking_date_policy_help_v1','title'=>'Date eligibility authority',
             'object_type'=>'field','type'=>'html','width'=>'100%',
             'html'=>'<p>Unified Date Intent is the original booking-date authority for the visitor calendar, Fluent Forms and WooCommerce payment reference verification. It is independent from deposit/balance payment schedules and from the legacy minimum_booking_lead_hours field.</p>'],
        ];
        foreach(self::BOUNDS as $key=>$bounds) {
            $title=[
                'min_lead_days'=>'Minimum Booking Lead (Days)',
                'min_flex_gap_days'=>'Minimum Flex Date Gap (Days)',
                'max_flex_days'=>'Maximum Flex Date Span (Days)',
                'max_advance_days'=>'Maximum Booking Horizon (Days)',
            ][$key];
            $items[]=[
                'name'=>self::GLOBAL_PREFIX.$key,'title'=>$title,
                'object_type'=>'field','type'=>'number','width'=>'50%',
                'min'=>$bounds[0],'max'=>$bounds[1],'step'=>1,
                'default_val'=>$base[$key],
                'description'=>($key==='min_lead_days'
                    ?'Company minimum. 0–365; first allowed travel date = WordPress today + this many days.'
                    :'Original Unified Date Intent. Value is inherited by all Tours unless an explicit override applies.'),
            ];
        }
        $items[]=['name'=>'mad4b_booking_date_modes_help_v1',
            'title'=>'Tour Mode minimum-day overrides','object_type'=>'field','type'=>'html','width'=>'100%',
            'html'=>'<h3>Tour Mode → Tour inheritance</h3><p>Blank inherits the company minimum. A value 0–365 overrides only the matching Tour Mode; the individual Tour field has highest priority.</p>'];
        foreach(self::MODES as $mode=>$label) {
            $items[]=[
                'name'=>self::MODE_PREFIX.$mode,'title'=>'Minimum Lead — '.$label,
                'object_type'=>'field','type'=>'number','width'=>'50%',
                'min'=>0,'max'=>365,'step'=>1,'default_val'=>'',
                'description'=>'Optional. Blank = company default; explicit 0 = zero-day lead subject to remaining booking policies.',
            ];
        }
        // Existing operating-day and cruise providers own these sources.
        // Diagnostic, NOT a second set of editable schedules.
        $scheduleReady=class_exists('Shared_Product_Scheduling_Eligibility',false)
            &&class_exists('Shared_Product_Program_Schedule',false);
        $status=$scheduleReady
            ?(class_exists('MAD4B_Signed_Schedule_Bridge_V1',false)
              ?'<strong>Original Program Scheduling connected to signed requests. Mode: '.esc_html(MAD4B_Signed_Schedule_Bridge_V1::policy_mode()).'.</strong>'
              :'<strong>Original Program Scheduling available for read-only calendar, but signed request bridge unavailable.</strong>')
            :'<strong>Operating-day provider not loaded for this site. Weekday terms are descriptive until certified by the payment authority.</strong>';
        $manage=$scheduleReady
            ?'<p><a href="'.esc_url(admin_url('admin.php?page=wc-settings&tab=program_scheduling')).'">Open original WooCommerce Program Scheduling policies</a></p>'
            :'<p>Activate the original source-owned Program Scheduling contract before enforcing weekday gates. Do not assume WooCommerce or Fluent Forms verifies these days.</p>';
        $items[]=[
            'name'=>'mad4b_booking_operating_checkout_mode_v1',
            'title'=>'Operating Days — Signed Payment Validation',
            'object_type'=>'field','type'=>'select','width'=>'100%',
            'options'=>[
                'verified_only'=>'Enforce original weekday/program/exception eligibility before payment',
                'disabled'=>'Disable only the additional weekday gate (date-window still enforced)',
            ],
            'default_val'=>'verified_only',
            'description'=>'Default: verified_only. This checks requestable departures, not supplier inventory or booking confirmation. Policy is recalculated at Form #6 signing and at Woo order-pay.',
        ];
        $items[]=[
            'name'=>'mad4b_booking_operating_readiness_v1',
            'title'=>'Operating Days, WPML and Nile Cruise Programs',
            'object_type'=>'field','type'=>'html','width'=>'100%',
            'html'=>'<h3>Operating-day authority & Cruise Program validation</h3><p>'.$status.'</p>'.$manage
              .'<p><strong>Original weekday data:</strong> JetEngine taxonomy <code>schudle-days-of-weak</code>; weekdays are canonical IDs/numbers and translated labels must not create alternate Monday/Friday policies.</p>'
              .'<p><strong>Cruise operating days:</strong> use each linked Programs taxonomy entry, direction and selected Tour Rate. A 4-day and 5-day cruise may depart on different weekdays. Price/Rate period alone never confirms sailing availability.</p>'
              .'<p><strong>Existing optional rules:</strong> inclusion/exclusion date fields, component-specific advance notice, site-vs-service timezone, and unresolved operating schedule all remain owned by the original scheduling provider. This section does not create a parallel save action.</p>',
        ];
        $items[]=[
            'name'=>'mad4b_booking_operating_live_coverage_v1',
            'title'=>'Automatic Readiness — WPML Families & Pricing Sources',
            'object_type'=>'field','type'=>'html','width'=>'100%',
            'html'=>self::coverage_html(),
        ];
        // Put the new native JetEngine fields next to current lead-time/quote controls.
        $out=[];$inserted=false;
        foreach($fields as $field){
            $out[]=$field;
            if(($field['name']??'')==='minimum_booking_lead_hours'){
                foreach($items as $item)if(!isset($known[$item['name']]))$out[]=$item;
                $inserted=true;
            }
        }
        if(!$inserted)foreach($items as $item)if(!isset($known[$item['name']]))$out[]=$item;
        return $out;
    }
    public static function tour_fields(array $fields):array {
        $isTour=false;
        foreach($fields as $field){
            if(($field['name']??'')===self::TOUR_META)return $fields;
            if(($field['name']??'')==='tour_rates_display_style')$isTour=true;
        }
        if(!$isTour)return $fields;
        $fields[]=[
            'name'=>self::TOUR_META,'title'=>'Minimum Booking Lead (Days) — Tour Override',
            'object_type'=>'field','type'=>'number','width'=>'50%',
            'min'=>0,'max'=>365,'step'=>1,'default_val'=>'',
            'description'=>'Blank = inherit Pricing Workspace / Tour Mode / Company. Explicit 0–365 days. For WPML translations edit this value on the original-language Tour, not separate translations.',
        ];
        return $fields;
    }
    // Existing MAD4B Unified Date option remains the one authoritative company setting.
    public static function reflect_company($value,string $field) {
        $key=substr($field,strlen(self::GLOBAL_PREFIX));
        return self::canonical()[$key]??$value;
    }
    public static function sanitize_global($new,$old,string $field){
        $key=substr($field,strlen(self::GLOBAL_PREFIX));
        $bounds=self::BOUNDS[$key]??null;
        if(!$bounds)return $old;
        $value=self::parse($new,$bounds[0],$bounds[1]);
        if($value===null)return $old;
        $next=self::canonical();$next[$key]=$value;
        if($next['max_advance_days']<$next['min_lead_days']
           ||$next['max_flex_days']<$next['min_flex_gap_days'])return $old;
        return (string)$value;
    }
    public static function publish_global($old,$new,string $field):void {
        $key=substr($field,strlen(self::GLOBAL_PREFIX));
        if(!isset(self::BOUNDS[$key]))return;
        $v=self::parse($new,self::BOUNDS[$key][0],self::BOUNDS[$key][1]);
        if($v===null)return;
        $next=self::canonical();$next[$key]=$v;
        if($next['max_advance_days']<$next['min_lead_days']
           ||$next['max_flex_days']<$next['min_flex_gap_days'])return;
        if($next!==self::canonical())update_option(self::ORIGINAL,$next,false);
    }
    public static function sanitize_mode($new,$old):string {
        if($new===''||$new===null)return '';
        $n=self::parse($new,0,365);
        return $n===null?(string)$old:(string)$n;
    }
    public static function validate_tour_meta($check,$postId,$metaKey,$metaValue) {
        if($check!==null||$metaKey!==self::TOUR_META||
           get_post_type((int)$postId)!=='tours-and-activities')return $check;
        if($metaValue===''||$metaValue===null)return $check;
        return self::parse($metaValue,0,365)===null?false:$check;
    }
    public static function boot():void {
        // Woo Program Scheduling remains the original provider, but the
        // company-wide *base* lead is edited in Pricing Workspace only.
        // Resolve legacy readers and Woo settings display from this same
        // company policy. Tour/Rate/component leads are independently
        // checked as the longest mandatory notice in the scheduling engine.
        add_filter('option_shared_product_schedule_lead_days',static fn($value)=>
            (string)self::canonical()['min_lead_days'],25);
        // WordPress uses default_option_* when an old Woo setting has never
        // been saved. It must mirror the Workspace authority in that case too.
        add_filter('default_option_shared_product_schedule_lead_days',static fn($value)=>
            (string)self::canonical()['min_lead_days'],25);
        add_filter('pre_update_option_shared_product_schedule_lead_days',static fn($next,$old)=>
            (string)self::canonical()['min_lead_days'],25,2);
        add_action('save_post_tours-and-activities',[self::class,'invalidate_coverage'],100);
        add_action('save_post_tour-rates',[self::class,'invalidate_coverage'],100);
        add_action('set_object_terms',[self::class,'invalidate_coverage'],100);
        add_action('added_post_meta',[self::class,'invalidate_coverage'],100);
        add_action('updated_post_meta',[self::class,'invalidate_coverage'],100);
        add_action('deleted_post_meta',[self::class,'invalidate_coverage'],100);
        add_filter('jet-engine/options-pages/raw-fields',[self::class,'page_fields'],25,2);
        add_filter('jet-engine/meta-boxes/raw-fields',[self::class,'tour_fields'],65,1);
        foreach(self::BOUNDS as $key=>$_rule){
            $name=self::GLOBAL_PREFIX.$key;
            $option=self::option_key($name);
            add_filter('option_'.$option,static fn($value)=>self::reflect_company($value,$name),10,1);
            add_filter('pre_update_option_'.$option,static fn($value,$old)=>self::sanitize_global($value,$old,$name),10,2);
            add_action('update_option_'.$option,static fn($old,$new)=>self::publish_global($old,$new,$name),20,2);
            add_action('add_option_'.$option,static fn($nameUnused,$new)=>self::publish_global(null,$new,$name),20,2);
        }
        // JetEngine owns the UI; the original provider bridge owns the stored
        // operational setting. No second admin form or global Commerce runtime.
        $modeField=self::option_key('mad4b_booking_operating_checkout_mode_v1');
        add_filter('option_'.$modeField,static fn($value)=>
            class_exists('MAD4B_Signed_Schedule_Bridge_V1',false)
              ? MAD4B_Signed_Schedule_Bridge_V1::policy_mode() : 'verified_only',10,1);
        add_filter('pre_update_option_'.$modeField,static fn($new,$old)=>
            in_array($new,['verified_only','disabled'],true)?$new:$old,10,2);
        add_action('update_option_'.$modeField,static function($old,$new):void {
            if(in_array($new,['verified_only','disabled'],true))
                update_option('mad4b_scheduling_checkout_mode_v1',$new,false);
        },20,2);
        add_action('add_option_'.$modeField,static function($name,$new):void {
            if(in_array($new,['verified_only','disabled'],true))
                update_option('mad4b_scheduling_checkout_mode_v1',$new,false);
        },20,2);
        foreach(array_keys(self::MODES) as $mode){
            add_filter('pre_update_option_'.self::option_key(self::MODE_PREFIX.$mode),
                [self::class,'sanitize_mode'],10,2);
        }
        add_filter('add_post_metadata',[self::class,'validate_tour_meta'],10,4);
        add_filter('update_post_metadata',[self::class,'validate_tour_meta'],10,4);
    }
}
MAD4B_Pricing_Booking_Date_Policy_V1::boot();
}
