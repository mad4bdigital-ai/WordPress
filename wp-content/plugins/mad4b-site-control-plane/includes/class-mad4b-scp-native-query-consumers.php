<?php
/** Passive query-to-renderer association, using JetEngine's actual consumer hooks. */
defined('ABSPATH') || exit;
final class MAD4B_SCP_Native_Query_Consumers {
    private static ?WeakMap $consumers=null;

    public static function register(): void {
        if(self::$consumers!==null||is_admin()||is_preview()||is_feed()||is_user_logged_in())return;
        $class='Jet_Engine\\Query_Builder\\Manager';
        if(!class_exists($class,false))return;
        $manager=$class::instance();
        $source=$manager->listings->source??null;
        if(!is_string($source)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$source))return;
        self::$consumers=new WeakMap;
        MAD4B_SCP_Native_Presentation_Adapters::observe_queries();
        add_action('jet-engine/query-builder/listings/on-query',[self::class,'bind'],PHP_INT_MAX,3);
        add_filter('jet-engine/listing/grid/query/'.$source,[self::class,'consume'],PHP_INT_MAX,3);
        add_filter('jet-engine/listing/container-atts',[self::class,'attributes'],PHP_INT_MAX,3);
    }

    public static function bind($query,$settings,$renderer): void {
        if(self::$consumers===null||!is_object($query)||!is_object($renderer))return;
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
        $attributes[]='data-mad4b-query-result-count="'.(string)$receipt['count'].'"';
        $attributes[]='data-mad4b-query-result-id="'.(string)$receipt['query_id'].'"';
        return $attributes;
    }
}
