<?php
/** Native presentation policy projection. Never creates lazy admission. */
defined('ABSPATH') || exit;
final class MAD4B_Company_Adaptive_Listing_Policy_V1 {
    private static bool $booted=false;
    public static function parent_context(): bool {
        if(!function_exists('jet_engine'))return false;
        $jet=jet_engine();$data=is_object($jet)?($jet->listings->data??null):null;
        if(!is_object($data)||!method_exists($data,'get_current_object'))return false;
        $object=$data->get_current_object();$id=(int)get_queried_object_id();
        if($object instanceof WP_Post)return (int)$object->ID>0 && (int)$object->ID!==$id;
        if($object instanceof WP_Term)return (int)$object->term_id>0 && (int)$object->term_id!==$id;
        return false;
    }
    public static function policy_allows(array $settings): bool {
        $id=absint($settings['lisitng_id']??0);
        if(!$id || get_post_meta($id,MAD4B_Company_Adaptive_Controls::LISTING_META,true)==='native')return false;
        $r=MAD4B_Company_Policy_Registry_V2::render_policy($settings);
        return ($r['values']['strategy']??'off')==='ajax_only';
    }
    public static function decision($enabled,$settings) {
        if(self::parent_context())return false;
        if(!$enabled||!is_array($settings))return $enabled;
        $id=absint($settings['lisitng_id']??0);
        if($id && get_post_meta($id,MAD4B_Company_Adaptive_Controls::LISTING_META,true)==='native')return false;
        // Preserve explicit native JetEngine lazy configuration. Policy can only
        // constrain auto-admission, not turn a rejected listing into AJAX.
        if(!empty($settings['lazy_load'])&&filter_var($settings['lazy_load'],FILTER_VALIDATE_BOOLEAN))return $enabled;
        return self::policy_allows($settings)?$enabled:false;
    }
    public static function offset($options,$settings) {
        if(!is_array($options)||!is_array($settings)||self::parent_context()||
           !empty($settings['lazy_load'])||!self::policy_allows($settings)||
           !function_exists('mad4b_secondary_grid_lazy_eligible')||!mad4b_secondary_grid_lazy_eligible($settings))return $options;
        $r=MAD4B_Company_Policy_Registry_V2::render_policy($settings);
        $options['offset']=max(0,min(2500,(int)($r['values']['prefetch_px']??900))).'px';
        $options['mad4b_policy_decision_id']=$r['receipt']['decision_id'];
        return $options;
    }
    public static function boot(): void {
        if(self::$booted||!defined('MAD4B_Company_Adaptive_Controls::OWNER')
            ||!class_exists('MAD4B_Company_Policy_Registry_V2',false))return;
        self::$booted=true;
        add_filter('jet-engine/listing/grid/is_lazy_load',[self::class,'decision'],999,2);
        add_filter('jet-engine/listing/grid/lazy-load/options',[self::class,'offset'],90,2);
    }
}
