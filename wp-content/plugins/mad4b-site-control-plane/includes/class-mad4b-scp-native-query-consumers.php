<?php
/** Passive query-to-renderer association, using JetEngine's actual consumer hooks. */
defined('ABSPATH') || exit;
final class MAD4B_SCP_Native_Query_Consumers {
    private static bool $registered=false;
    private static ?WeakMap $loops=null;

    public static function register(): void {
        if(self::$registered||is_admin()||is_preview()||is_feed()||is_user_logged_in())return;
        $class='Jet_Engine\\Query_Builder\\Manager';
        if(!class_exists($class,false))return;
        $manager=$class::instance();
        $source=$manager->listings->source??null;
        if(!is_string($source)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$source))return;
        self::$registered=true;
        self::$loops=new WeakMap;
        MAD4B_SCP_Native_Presentation_Adapters::observe_queries();
        add_action('jet-engine/query-builder/listings/on-query',[self::class,'bind'],PHP_INT_MAX,3);
        add_filter('jet-engine/listing/grid/query/'.$source,[self::class,'consume'],PHP_INT_MAX,3);
        add_filter('jet-engine/listing/container-atts',[self::class,'attributes'],PHP_INT_MAX,3);
        add_filter('jet-engine/listing/query/items',[self::class,'loop_items'],PHP_INT_MAX,3);
        add_filter('jet-engine/listing/item-attrs',[self::class,'item_attributes'],PHP_INT_MAX,5);
        add_action('jet-engine/listing/grid/after-loop',[self::class,'finish'],PHP_INT_MAX);
        add_action('jet-engine/listing/grid/not-found/after',[self::class,'finish'],PHP_INT_MAX);
    }

    public static function bind($query,$settings,$renderer): void {
        if(self::$loops!==null&&is_object($renderer))unset(self::$loops[$renderer]);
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
        if(self::$loops!==null)self::$loops[$renderer]=['count'=>null];
        $attributes[]='data-mad4b-query-result-count="'.(string)$receipt['count'].'"';
        $attributes[]='data-mad4b-query-result-id="'.(string)$receipt['query_id'].'"';
        return $attributes;
    }

    /** The native listing loop may intentionally transform the query result.
     * Observe its own final input; do not equate it with the raw query count. */
    public static function loop_items($items,$settings,$renderer) {
        if(self::$loops!==null&&is_object($renderer)&&isset(self::$loops[$renderer])){
            $count=is_array($items)?count(array_filter($items)):null;
            self::$loops[$renderer]=['count'=>$count];
        }
        return $items;
    }

    public static function item_attributes($attributes,$item,$index,$renderer,$static=false) {
        if(!is_array($attributes)||self::$loops===null||!is_object($renderer)||!isset(self::$loops[$renderer]))return $attributes;
        $count=self::$loops[$renderer]['count'];
        if(!is_int($count)||!is_bool($static))return $attributes;
        $attributes['data-mad4b-listing-item-kind']=$static?'static':'result';
        $attributes['data-mad4b-listing-loop-count']=(string)$count;
        return $attributes;
    }

    public static function finish($renderer): void {
        if(self::$loops!==null&&is_object($renderer))unset(self::$loops[$renderer]);
    }

}
