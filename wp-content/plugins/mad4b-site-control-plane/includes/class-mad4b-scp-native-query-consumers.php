<?php
/** Passive query-to-renderer association, using JetEngine's actual consumer hooks. */
defined('ABSPATH') || exit;
final class MAD4B_SCP_Native_Query_Consumers {
    private static bool $registered=false;

    public static function register(): void {
        if(self::$registered||is_admin()||is_preview()||is_feed()||is_user_logged_in())return;
        $class='Jet_Engine\\Query_Builder\\Manager';
        if(!class_exists($class,false))return;
        $manager=$class::instance();
        $source=$manager->listings->source??null;
        if(!is_string($source)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$source))return;
        self::$registered=true;
        MAD4B_SCP_Native_Presentation_Adapters::observe_queries();
        add_action('jet-engine/query-builder/listings/on-query',[self::class,'bind'],PHP_INT_MAX,3);
        add_filter('jet-engine/listing/grid/query/'.$source,[self::class,'consume'],PHP_INT_MAX,3);
        add_filter('jet-engine/listing/container-atts',[self::class,'attributes'],PHP_INT_MAX,3);
    }

    public static function bind($query,$settings,$renderer): void {
        MAD4B_SCP_Native_Presentation_Adapters::listing_query_bound($query,$settings,$renderer);
    }

    public static function consume($items,$settings,$renderer) {
        return MAD4B_SCP_Native_Presentation_Adapters::listing_query_consumed($items,$settings,$renderer);
    }

    /** Preserve legacy count markers only for exact, settled native binding.
     * Count drift stays diagnostic and is not advertised as a matched result. */
    public static function attributes($attributes,$settings,$renderer) {
        if(!is_array($attributes)||!is_object($renderer))return $attributes;
        $ordinal=MAD4B_SCP_Native_Presentation_Adapters::listing_observation_ordinal($renderer);
        if($ordinal===null)return $attributes;
        $receipt=MAD4B_SCP_Native_Presentation_Adapters::listing_query_observation($renderer,$ordinal);
        MAD4B_SCP_Native_Presentation_Adapters::discard_listing_observation($renderer);
        if(($receipt['state']??null)!=='COUNT_OBSERVED'||($receipt['count_matches']??null)!==true)return $attributes;
        $attributes[]='data-mad4b-query-result-count="'.(string)$receipt['count'].'"';
        $attributes[]='data-mad4b-query-result-id="'.(string)$receipt['query_id'].'"';
        return $attributes;
    }
}
