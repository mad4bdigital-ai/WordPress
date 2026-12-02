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
        if(self::$loops!==null)self::$loops[$renderer]=['count'=>null,'identities'=>null,'position'=>0];
        $attributes[]='data-mad4b-query-result-count="'.(string)$receipt['count'].'"';
        $attributes[]='data-mad4b-query-result-id="'.(string)$receipt['query_id'].'"';
        return $attributes;
    }

    /** The native listing loop may intentionally transform the query result.
     * Observe its own final input; do not equate it with the raw query count. */
    public static function loop_items($items,$settings,$renderer) {
        if(self::$loops!==null&&is_object($renderer)&&isset(self::$loops[$renderer])){
            $filtered=is_array($items)?array_values(array_filter($items)):null;
            $count=is_array($filtered)?count($filtered):null;
            // Resolve only identities proven to be public and native. Unknown
            // provider rows remain unqualified rather than inheriting a post ID.
            $ids=is_array($filtered)?[]:null;
            foreach($filtered??[] as $item){
                $id=self::public_identity($item);
                $ids[]=$id;
            }
            self::$loops[$renderer]=['count'=>$count,'identities'=>$ids,'position'=>0];
        }
        return $items;
    }

    /** The built-in branches mirror JetEngine's native get_current_object_id.
     * Extensions can supply an explicit public identity for registered sources. */
    private static function public_identity($item): ?array {
        if(!is_object($item))return null;
        $identity=null;
        if(get_class($item)==='WP_Post'){
            $type=$item->post_type??null;
            if(($item->post_status??null)!=='publish'||!empty($item->post_password)||
                !is_string($type)||!function_exists('is_post_type_viewable')||!is_post_type_viewable($type))return null;
            $identity=['kind'=>'post','scope'=>$type,'id'=>$item->ID??null];
        }elseif(get_class($item)==='WP_Term'){
            $taxonomy=$item->taxonomy??null;
            if(!is_string($taxonomy)||!function_exists('is_taxonomy_viewable')||!is_taxonomy_viewable($taxonomy))return null;
            $identity=['kind'=>'term','scope'=>$taxonomy,'id'=>$item->term_id??null];
        }elseif(!in_array(get_class($item),['WP_User','WP_Comment'],true)){
            // No implicit ID/ _ID fallback for arbitrary object shapes.
            $identity=apply_filters('mad4b_presentation_public_listing_identity',null,$item);
        }
        if(!is_array($identity)||!is_string($identity['kind']??null)||!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$identity['kind'])||
            !is_string($identity['scope']??null)||!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$identity['scope'])||
            !is_int($identity['id']??null)||$identity['id']<1||$identity['id']>9007199254740991)return null;
        return ['kind'=>$identity['kind'],'scope'=>$identity['scope'],'id'=>$identity['id']];
    }

    public static function item_attributes($attributes,$item,$index,$renderer,$static=false) {
        if(!is_array($attributes)||self::$loops===null||!is_object($renderer)||!isset(self::$loops[$renderer]))return $attributes;
        $count=self::$loops[$renderer]['count'];
        if(!is_int($count)||!is_bool($static))return $attributes;
        $attributes['data-mad4b-listing-item-kind']=$static?'static':'result';
        $attributes['data-mad4b-listing-loop-count']=(string)$count;
        if(!$static){
            $loop=self::$loops[$renderer];
            $position=$loop['position'];
            $loop['position']++;
            self::$loops[$renderer]=$loop;
            if(is_array($loop['identities'])&&isset($loop['identities'][$position])){
                $expected=$loop['identities'][$position];
                $attributes['data-mad4b-listing-result-position']=(string)($position+1);
                // This ID is already present as the public listing data-post-id.
                $attributes['data-mad4b-listing-expected-object']=(string)$expected['id'];
                $attributes['data-mad4b-listing-identity-kind']=$expected['kind'];
                $actual=self::public_identity($item);
                if($actual!==null)$attributes['data-mad4b-listing-source-match']=$actual===$expected?'1':'0';
            }
        }
        return $attributes;
    }

    public static function finish($renderer): void {
        if(self::$loops!==null&&is_object($renderer))unset(self::$loops[$renderer]);
    }

}
