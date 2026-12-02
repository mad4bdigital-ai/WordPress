<?php
/** Passive query-to-renderer association, using JetEngine's actual consumer hooks. */
defined('ABSPATH') || exit;
final class MAD4B_SCP_Native_Query_Consumers {
    private static ?WeakMap $consumers=null;
    private static ?WeakMap $loops=null;

    public static function register(): void {
        if(self::$consumers!==null||is_admin()||is_preview()||is_feed()||is_user_logged_in())return;
        $class='Jet_Engine\\Query_Builder\\Manager';
        if(!class_exists($class,false))return;
        $manager=$class::instance();
        $source=$manager->listings->source??null;
        if(!is_string($source)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$source))return;
        self::$consumers=new WeakMap;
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
        if(self::$consumers===null||!is_object($query)||!is_object($renderer))return;
        if(self::$loops!==null)unset(self::$loops[$renderer]);
        $id=filter_var($query->id??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false){unset(self::$consumers[$renderer]);return;}
        self::$consumers[$renderer]=['query'=>$query,'id'=>$id,
            'baseline'=>MAD4B_SCP_Native_Presentation_Adapters::query_execution_sequence($query)??0,'receipt'=>null];
    }

    public static function consume($items,$settings,$renderer) {
        if(self::$consumers===null||!is_object($renderer)||!isset(self::$consumers[$renderer]))return $items;
        $row=self::$consumers[$renderer];
        // One result per actual on-query binding. Repeated/foreign consumers are
        // not permitted to reuse the previous completed observation.
        if($row['receipt']!==null){unset(self::$consumers[$renderer]);return $items;}
        $observed=MAD4B_SCP_Native_Presentation_Adapters::query_observation($row['query']);
        $request=$renderer->query_vars['request']??[];
        $request_id=filter_var($request['query_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $listing_id=filter_var($renderer->listing_query_id??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$observed||$observed['sequence']<=$row['baseline']||
            $request_id!==$row['id']||$listing_id!==$row['id']){
            unset(self::$consumers[$renderer]);return $items;
        }
        $state=$observed['state'];$count=$observed['count'];
        if(!in_array($state,['AVAILABLE','EMPTY'],true)||!is_array($items)||count($items)!==$count){
            $state='UNRESOLVED';$count=null;
        }
        $row['receipt']=['state'=>$state,'count'=>$count,'query_id'=>$row['id'],'sequence'=>$observed['sequence']];
        self::$consumers[$renderer]=$row;
        return $items;
    }

    /** Emit bounded count evidence only on the native result container.
     * Lazy/hidden/unrendered grids have no such receipt. No result values leave PHP. */
    public static function attributes($attributes,$settings,$renderer) {
        if(!is_array($attributes)||self::$consumers===null||!is_object($renderer)||!isset(self::$consumers[$renderer]))return $attributes;
        $row=self::$consumers[$renderer];unset(self::$consumers[$renderer]);
        $receipt=$row['receipt'];
        if(!is_array($receipt)||!in_array($receipt['state'],['AVAILABLE','EMPTY'],true)||!is_int($receipt['count']))return $attributes;
        if(self::$loops!==null)self::$loops[$renderer]=['count'=>null,'post_ids'=>null,'position'=>0];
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
            // Only published WP_Post identities are qualified here. Native term,
            // user, CCT and arbitrary SQL rows require their own identity adapter.
            $ids=is_array($filtered)?[]:null;
            foreach($filtered??[] as $item){
                $id=self::public_post_id($item);
                if($id===null){$ids=null;break;}
                $ids[]=$id;
            }
            self::$loops[$renderer]=['count'=>$count,'post_ids'=>$ids,'position'=>0];
        }
        return $items;
    }

    private static function public_post_id($item): ?int {
        if(!$item instanceof WP_Post||($item->post_status??null)!=='publish'||
            !is_int($item->ID??null)||$item->ID<1)return null;
        return $item->ID;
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
            if(is_array($loop['post_ids'])&&isset($loop['post_ids'][$position])){
                $expected=$loop['post_ids'][$position];
                $attributes['data-mad4b-listing-result-position']=(string)($position+1);
                // This ID is already present as the public listing data-post-id.
                $attributes['data-mad4b-listing-expected-post']=(string)$expected;
                $attributes['data-mad4b-listing-source-match']=self::public_post_id($item)===$expected?'1':'0';
            }
        }
        return $attributes;
    }

    public static function finish($renderer): void {
        if(self::$loops!==null&&is_object($renderer))unset(self::$loops[$renderer]);
    }

}
