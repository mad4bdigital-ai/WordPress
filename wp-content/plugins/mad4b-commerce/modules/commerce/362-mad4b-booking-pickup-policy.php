<?php
/**
 * Native Booking Pickup Policy v1.0.
 * A presentation/booking-logistics resolver inside the EXISTING commerce owner.
 * Does not participate in rate/price/checkout amount calculation.
 */
defined('ABSPATH') || exit;
final class MAD4B_Booking_Pickup_Policy {
    const KEY='mad4b_pickup_mode_v1';
    const PROGRAM_KEY='mad4b_pickup_program_modes_v1';
    const GLOBAL_KEY='mad4b_pickup_global_mode_v1';
    const SLUG='mad4b-pickup-meeting-policy';
    public static function modes():array {
        return ['auto'=>'Automatic (existing service evidence)',
            'hotel_pickup'=>'Hotel pickup / drop-off',
            'hotel_or_cruise'=>'Hotel or cruise-ship pickup',
            'meeting_point'=>'Fixed meeting point (manual arrangements)',
            'airport_pickup'=>'Airport reception',
            'port_pickup'=>'Port / marina reception',
            'coordination'=>'Pickup coordination required',
            'none'=>'No pickup / meeting-point fields'];
    }
    private static function normalize($value):string {
        $value=is_string($value)?sanitize_key($value):'';
        return array_key_exists($value,self::modes())?$value:'auto';
    }
    private static function validTour(int $tour):bool {
        return $tour>0 && get_post_type($tour)==='tours-and-activities'
            && get_post_status($tour)==='publish';
    }
    public static function canonical(int $tour):int {
        if(!has_filter('wpml_object_id'))return $tour;
        $lang=(string)apply_filters('wpml_default_language','en');
        $source=absint(apply_filters('wpml_object_id',$tour,'tours-and-activities',false,$lang));
        return $source && self::validTour($source)?$source:$tour;
    }
    public static function rateFor(int $tour,int $rate):int {
        if($rate<1||get_post_type($rate)!=='tour-rates'||
           get_post_status($rate)!=='publish')return 0;
        if((int)get_post_meta($rate,'related_tour_id',true)===$tour)return $rate;
        if(!function_exists('shared_form6_verified_rate_parent_v1')){
            require_once dirname(__DIR__).'/presentation/company-runtime-capability-contract-v1.php';
            $relative='adapters/presentation-form6-occupancy-policy-v1.php';
            $root=MAD4B_Company_Runtime_Capability_Contract_V1::shared_provider_root([$relative]);
            if($root===null)return 0;
            require_once $root.$relative;
        }
        return function_exists('shared_form6_verified_rate_parent_v1') &&
            shared_form6_verified_rate_parent_v1($tour,$rate)>0 ? $rate : 0;
    }
    public static function programFor(int $tour,string $program):string {
        $program=sanitize_title($program);
        if($program==='' || strlen($program)>100)return '';
        $terms=wp_get_post_terms($tour,'programs',['fields'=>'slugs']);
        return is_array($terms)&&in_array($program,$terms,true)?$program:'';
    }
    private static function flatten($data):string {
        if(is_scalar($data))return html_entity_decode(wp_strip_all_tags((string)$data),ENT_QUOTES|ENT_HTML5,'UTF-8');
        if(!is_array($data))return '';
        $out=[];
        array_walk_recursive($data,static function($v)use(&$out){
            if(is_scalar($v))$out[]=html_entity_decode(wp_strip_all_tags((string)$v),ENT_QUOTES|ENT_HTML5,'UTF-8');
        });
        return implode(' | ',$out);
    }
    private static function hotelEvidence(string $text):bool {
        return preg_match('~(?:hotel.{0,35}(?:pick[ -]?up|drop[ -]?off|transfer|collection)|
            (?:pick[ -]?up|drop[ -]?off|collection).{0,50}(?:hotel|cruise)|
            (?:recogida|traslado|regreso).{0,55}(?:hotel|crucero)|
            (?:hotel|crucero).{0,55}(?:recogida|traslado|regreso)|
            (?:abholung|transfer).{0,40}hotel|hotel.{0,40}abholung|
            (?:prise.en.charge|transfert).{0,40}h[oô]tel|
            (?:prelievo|trasferimento).{0,40}hotel|
            (?:استقبال|توصيل|الانتقال).{0,40}(?:الفندق|فندق|المركب|كروز)|
            (?:الفندق|فندق|المركب).{0,40}(?:استقبال|توصيل))~ixu',$text)===1;
    }
    private static function disclaimed(string $text):bool {
        return preg_match('~(?:no|not|without|excluded|not.included|sin|no.incluye|nicht|
            ohne|non.compris|sans|non.incluso|غير.مشمول|بدون|لا.يشمل)
            .{0,42}(?:hotel.{0,20}(?:pickup|transfer)|pickup|recogida|استقبال.الفندق)~ixu',$text)===1;
    }
    private static function autoEvidence(int $tour):array {
        // Source service inclusions outrank narrative itinerary; neither is
        // interpreted as an approved supplier or confirmed traveler pickup.
        $included=self::flatten(get_post_meta($tour,'includes',true));
        if(self::hotelEvidence($included)&&!self::disclaimed($included))
            return ['mode'=>'hotel_pickup','source'=>'jetengine_includes','included'=>true];
        $itinerary=self::flatten(get_post_meta($tour,'itinerary_item',true));
        if(self::hotelEvidence($itinerary)&&!self::disclaimed($itinerary))
            return ['mode'=>'coordination','source'=>'jetengine_itinerary','included'=>null];
        $highlights=self::flatten(get_post_meta($tour,'tour_highlights_content',true));
        if(self::hotelEvidence($highlights)&&!self::disclaimed($highlights))
            return ['mode'=>'coordination','source'=>'legacy_highlights','included'=>null];
        // Accommodation tours may require an arrival meeting point without
        // stating "hotel pickup". Reuse the same BookingExperience owner.
        // Rate stay is applied only after a selected Rate is verified.
        return ['mode'=>'none','source'=>'no_explicit_pickup_evidence','included'=>null];
    }
    private static function termsMode(int $tour):array {
        $terms=wp_get_post_terms($tour,'tour-types',['fields'=>'all']);
        if(is_wp_error($terms))return [];
        // Most specific term before its parent; stable ID tie-break so
        // classifications cannot unpredictably override each other.
        usort($terms,static function($a,$b){
            $depthA=count(get_ancestors((int)$a->term_id,'tour-types','taxonomy'));
            $depthB=count(get_ancestors((int)$b->term_id,'tour-types','taxonomy'));
            return ($depthB<=>$depthA) ?: ((int)$a->term_id<=>(int)$b->term_id);
        });
        foreach($terms as $term) {
            $mode=self::normalize(get_term_meta((int)$term->term_id,self::KEY,true));
            if($mode!=='auto')return ['mode'=>$mode,'source'=>'tour_type_term','included'=>null];
        }
        return [];
    }
    public static function resolve(int $tour,int $rate=0,string $program=''):array {
        $base=['mode'=>'none','source'=>'invalid_tour','included'=>null,
            'tour_id'=>$tour,'rate_id'=>0,'program'=>'','eligible'=>false,'pickup_location_required'=>false];
        if(!self::validTour($tour))return $base;
        $canonical=self::canonical($tour);
        $base['tour_id']=$tour;
        $base['rate_id']=self::rateFor($tour,$rate);
        if($base['rate_id'] && $program===''){
            $term=absint(get_post_meta($base['rate_id'],'related_program_term_id',true));
            if($term){
                $record=get_term($term,'programs');
                if($record instanceof WP_Term)$program=$record->slug;
            }
        }
        $base['program']=self::programFor($tour,$program);
        $decision=[];
        if($base['rate_id']){
            $mode=self::normalize(get_post_meta($base['rate_id'],self::KEY,true));
            if($mode!=='auto')$decision=['mode'=>$mode,'source'=>'selected_rate','included'=>null];
        }
        if(!$decision && $base['program']){
            $map=get_post_meta($tour,self::PROGRAM_KEY,true);
            if(!is_array($map))$map=[];
            if(!isset($map[$base['program']]) && $canonical!==$tour){
                $map=get_post_meta($canonical,self::PROGRAM_KEY,true);
                if(!is_array($map))$map=[];
            }
            $mode=self::normalize($map[$base['program']]??'');
            if($mode!=='auto')$decision=['mode'=>$mode,'source'=>'selected_program','included'=>null];
        }
        if(!$decision){
            $mode=self::normalize(get_post_meta($tour,self::KEY,true));
            if($mode==='auto' && $canonical!==$tour)
                $mode=self::normalize(get_post_meta($canonical,self::KEY,true));
            if($mode!=='auto')$decision=['mode'=>$mode,'source'=>'tour_override','included'=>null];
        }
        if(!$decision)$decision=self::termsMode($tour);
        if(!$decision && $canonical!==$tour)$decision=self::termsMode($canonical);
        if(!$decision){
            $mode=self::normalize(get_option(self::GLOBAL_KEY,'auto'));
            if($mode!=='auto')$decision=['mode'=>$mode,'source'=>'company_default','included'=>null];
        }
        if(!$decision) {
            $decision=self::autoEvidence($canonical);
            if($decision['mode']==='none'&&$canonical!==$tour)
                $decision=self::autoEvidence($tour);
            if($decision['mode']==='none' && $base['rate_id'] &&
               class_exists('MAD4B_Booking_Pickup_Fields',false) &&
               MAD4B_Booking_Pickup_Fields::stay_context_for_rate($tour,$base['rate_id'])!=='')
                $decision=['mode'=>'coordination','source'=>'selected_rate_stay_only','included'=>null];
            $decision['source'].=$canonical!==$tour?'_canonical_or_translation':'';
        }
        $mode=$decision['mode'];
        return array_merge($base,$decision,[
            'eligible'=>!in_array($mode,['none','auto'],true),
            'pickup_location_required'=>in_array($mode,['hotel_pickup','hotel_or_cruise','coordination',
                'airport_pickup','port_pickup','meeting_point'],true),
            'canonical_tour_id'=>$canonical,
        ]);
    }
    private static function permitted():bool {
        return current_user_can('commerce_manage_pricing') && current_user_can('manage_woocommerce');
    }
    public static function menu():void {
        if(!self::permitted())return;
        add_submenu_page('mad4b-pricing-workspace','Pickup & Meeting Policy',
            'Pickup & Meeting Policy','commerce_manage_pricing',self::SLUG,[__CLASS__,'page']);
    }
    /**
     * Existing MAD4B FastCGI path-generation invalidation, scoped to Tour
     * pages only; keeps Woo order-pay, home, cart, Redis and admin untouched.
     * Called after an actual policy edit, never on a visitor page request.
     */
    private static function invalidatePublishedTours(int $tour=0):bool {
        if(!class_exists('MAD4B_Cache_Control_V1',false) ||
           !method_exists('MAD4B_Cache_Control_V1','socket_purge'))return false;
        $ids=$tour?[$tour]:get_posts([
            'post_type'=>'tours-and-activities','post_status'=>'publish',
            'posts_per_page'=>450,'fields'=>'ids','suppress_filters'=>true,
        ]);
        if(!is_array($ids)||count($ids)>450)return false;
        $paths=[];$prior=apply_filters('wpml_current_language',null);
        try{
            foreach($ids as $id){
                $id=absint($id);
                if(!self::validTour($id))continue;
                $lang=apply_filters('wpml_post_language_details',null,$id);
                $code=is_array($lang)?(string)($lang['language_code']??''):'';
                if(!preg_match('/^[a-z]{2}$/D',$code))continue;
                do_action('wpml_switch_language',$code);
                $url=get_permalink($id);
                if(!is_string($url))continue;
                $path=MAD4B_Cache_Control_V1::path_from_url($url);
                if(is_string($path) && preg_match(
                  '~^/(?:[a-z]{2}/)?tours-and-activities/[^/]{2,250}/$~D',$path))
                    $paths[$path]=true;
            }
        }finally{
            do_action('wpml_switch_language',$prior);
        }
        if(!$paths)return false;
        foreach(array_chunk(array_keys($paths),60) as $batch){
            $result=MAD4B_Cache_Control_V1::socket_purge($batch);
            if(($result['status']??'')!=='ok' ||
               (int)($result['versioned']??-1)!==count($batch))return false;
        }
        return true;
    }
    public static function save():void {
        if(!self::permitted())wp_die('Insufficient permissions',403);
        check_admin_referer('mad4b_pickup_policy_save_v1');
        $new=self::normalize(wp_unslash($_POST['company_mode']??'auto'));
        $tour=absint($_POST['tour_id']??0);
        $rate=absint($_POST['rate_id']??0);
        $term=absint($_POST['tour_type_term_id']??0);
        $termMode=self::normalize(wp_unslash($_POST['term_mode']??'auto'));
        $program=sanitize_title(wp_unslash($_POST['program']??''));
        $mode=self::normalize(wp_unslash($_POST['local_mode']??'auto'));
        if($tour && !self::validTour($tour))wp_die('Published Tour required',400);
        if($rate && !$tour)wp_die('Tour required for Rate',400);
        if($tour && $rate && !self::rateFor($tour,$rate))
            wp_die('Rate does not belong to this Tour',400);
        if($tour && !$rate && $program!=='' && !self::programFor($tour,$program))
            wp_die('Program does not belong to this Tour',400);
        if($term){
            $obj=get_term($term,'tour-types');
            if(!$obj instanceof WP_Term)wp_die('Valid Tour Type term required',400);
        }
        $changedCompany=self::normalize(get_option(self::GLOBAL_KEY,'auto'))!==$new;
        $changedTerm=false;
        $changed=$changedCompany;
        if($changedCompany)update_option(self::GLOBAL_KEY,$new,false);
        if($term){
            $oldTerm=self::normalize(get_term_meta($term,self::KEY,true));
            if($oldTerm!==$termMode){
                if($termMode==='auto')delete_term_meta($term,self::KEY);
                else update_term_meta($term,self::KEY,$termMode);
                $changed=true;
                $changedTerm=true;
            }
        }
        if($tour){
            if($rate){
                if(self::normalize(get_post_meta($rate,self::KEY,true))!==$mode){
                    update_post_meta($rate,self::KEY,$mode);
                    $changed=true;
                }
            }elseif($program!==''){
                if(!self::programFor($tour,$program))wp_die('Program does not belong to this Tour',400);
                $map=get_post_meta($tour,self::PROGRAM_KEY,true);
                if(!is_array($map))$map=[];
                if(self::normalize($map[$program]??'auto')!==$mode){
                    if($mode==='auto')unset($map[$program]);else $map[$program]=$mode;
                    update_post_meta($tour,self::PROGRAM_KEY,$map);
                    $changed=true;
                }
            }else if(self::normalize(get_post_meta($tour,self::KEY,true))!==$mode){
                update_post_meta($tour,self::KEY,$mode);
                $changed=true;
            }
            // Save source EN policy only when explicitly selected; WPML
            // languages inherit the canonical unless they have a local override.
            clean_post_cache($tour);
        }
        $purge=$changed?self::invalidatePublishedTours(
            ($changedCompany || $changedTerm)?0:$tour):true;
        // A company or Tour Type edit affects potentially every Tour and
        // translation. An individual Tour edit can invalidate only that Tour.
        wp_safe_redirect(add_query_arg(['page'=>self::SLUG,'tour_id'=>$tour,
            'updated'=>1,'cache_ok'=>$purge?1:0],admin_url('admin.php')));exit;
    }
    public static function page():void {
        if(!self::permitted())wp_die('Insufficient permissions',403);
        $tour=absint($_GET['tour_id']??0);$data=$tour?self::resolve($tour):[];
        echo '<div class="wrap"><h1>Pickup &amp; Meeting Policy</h1>';
        echo '<p>Travel pickup and hotel coordination are not WooCommerce physical shipping. Rules here never change a price, supplier confirmation, or payment.</p>';
        if(isset($_GET['updated'])){
            $cacheOk=(int)($_GET['cache_ok']??0)===1;
            echo '<div class="notice '.($cacheOk?'notice-success':'notice-warning').'"><p>'.
                 ($cacheOk?'Policy saved; affected Tour HTML invalidated.':
                   'Policy saved. Tour HTML cache invalidation incomplete; verify public pages.').
                 '</p></div>';
        }
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<input type="hidden" name="action" value="mad4b_pickup_policy_save_v1">';
        wp_nonce_field('mad4b_pickup_policy_save_v1');
        echo '<table class="form-table"><tbody>';
        self::row('Company default','company_mode',get_option(self::GLOBAL_KEY,'auto'));
        echo '<tr><th>Tour Type policy</th><td><select name="tour_type_term_id">';
        echo '<option value="0">No Tour Type update</option>';
        $terms=get_terms(['taxonomy'=>'tour-types','hide_empty'=>false]);
        if(is_array($terms))foreach($terms as $term)
          echo '<option value="'.absint($term->term_id).'">'.esc_html($term->name).
            ' (#'.absint($term->term_id).')</option>';
        echo '</select><p class="description">Optional Tour Type override; inherited by matching published Tours unless overridden at Tour, program or Rate level.</p></td></tr>';
        self::row('Tour Type override','term_mode','auto');
        echo '<tr><th>Published Tour ID</th><td><input type="number" min="0" name="tour_id" value="'.esc_attr($tour?:'').'" placeholder="e.g. 60473"><p class="description">Optional; leave blank to save only company default. Use published Tour ID, not translation text.</p></td></tr>';
        echo '<tr><th>Optional published Rate ID</th><td><input type="number" min="0" name="rate_id" placeholder="Optional Rate override"></td></tr>';
        echo '<tr><th>Optional program slug</th><td><input type="text" name="program" placeholder="Optional: one published Tour program"><p class="description">A Rate override takes priority. Empty Rate and program edit the Tour directly.</p></td></tr>';
        self::row('Tour / selected Rate / program','local_mode',$tour?get_post_meta($tour,self::KEY,true):'auto');
        echo '</tbody></table>';
        submit_button('Save pickup policy');
        echo '</form>';
        if($tour && self::validTour($tour)){
            echo '<h2>Effective decision for Tour #'.absint($tour).'</h2><table class="widefat striped"><tbody>';
            foreach(['mode','source','included','eligible','canonical_tour_id'] as $field)
                echo '<tr><th>'.esc_html($field).'</th><td>'.
                    esc_html(is_bool($data[$field]??null)?($data[$field]?'true':'false'):
                        (string)($data[$field]??'not verified')).'</td></tr>';
            echo '</tbody></table>';
        }
        echo '<p><strong>Order of precedence:</strong> selected Rate → program → Tour → Tour Type → company default → source service evidence (Includes, Itinerary, Highlights).';
        echo ' Content-derived pickup remains subject to service-area and supplier confirmation.</p></div>';
    }
    private static function row(string $label,string $name,$value):void {
        echo '<tr><th>'.esc_html($label).'</th><td><select name="'.esc_attr($name).'">';
        foreach(self::modes() as $key=>$title)
            echo '<option value="'.esc_attr($key).'" '.selected(self::normalize($value),$key,false).'>'.esc_html($title).'</option>';
        echo '</select></td></tr>';
    }
    public static function boot():void {
        if(!is_admin())return;
        add_action('admin_menu',[__CLASS__,'menu'],115);
        add_action('admin_post_mad4b_pickup_policy_save_v1',[__CLASS__,'save']);
    }
}
MAD4B_Booking_Pickup_Policy::boot();
