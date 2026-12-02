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
        if(self::$loops!==null)self::$loops[$renderer]=['count'=>null,'identities'=>null,'position'=>0,'query'=>$row['query']];
        $attributes[]='data-mad4b-query-result-count="'.(string)$receipt['count'].'"';
        $attributes[]='data-mad4b-query-result-id="'.(string)$receipt['query_id'].'"';
        if($receipt['count']>0){
            $page=filter_var($renderer->query_vars['page']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $pages=filter_var($renderer->query_vars['pages']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($page!==false&&$pages!==false&&$page<=$pages){
                $attributes[]='data-mad4b-native-page="'.(string)$page.'"';
                $attributes[]='data-mad4b-native-pages="'.(string)$pages.'"';
            }
        }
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
                $id=self::public_identity($item,self::$loops[$renderer]['query']);
                $ids[]=$id;
            }
            self::$loops[$renderer]=['count'=>$count,'identities'=>$ids,'position'=>0,'query'=>self::$loops[$renderer]['query']];
        }
        return $items;
    }

    /** The built-in branches mirror JetEngine's native get_current_object_id.
     * Extensions can supply an explicit public identity for registered sources. */
    private static function public_identity($item,$query=null): ?array {
        try {return self::resolve_public_identity($item,$query);}catch(Throwable $e){return null;}
    }

    private static function resolve_public_identity($item,$query): ?array {
        if(!is_object($item))return null;
        if(is_object($query)&&is_a($query,'Jet_Engine\Query_Builder\Queries\SQL_Query')){
            return self::sql_identity($item,$query);
        }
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
        }elseif(is_a($item,'WC_Product')){
            // JetEngine's WooCommerce integration uses the product's native ID.
            // Require a matching publicly viewable, unprotected product post.
            $id=$item->get_id();
            $post=is_int($id)&&$id>0?get_post($id):null;
            if($item->get_status()!=='publish'||!$post instanceof WP_Post||
                ($post->post_type??null)!=='product'||self::public_identity($post)===null)return null;
            $identity=['kind'=>'wc_product','scope'=>'product','id'=>$id];
        }elseif(is_object($query)&&is_a($query,'Jet_Engine\Modules\Custom_Content_Types\Query_Builder\CCT_Query')){
            $identity=self::cct_identity($item,$query);
        }elseif(!in_array(get_class($item),['WP_User','WP_Comment'],true)){
            // Provider-owned adapters receive the actual query instance.
            // SQL positional IDs and arbitrary _ID properties are not stable keys.
            $identity=apply_filters('mad4b_presentation_public_listing_identity',null,$item,$query);
        }
        if(!is_array($identity)||!is_string($identity['kind']??null)||!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$identity['kind'])||
            !is_string($identity['scope']??null)||!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$identity['scope'])||
            !is_int($identity['id']??null)||$identity['id']<1||$identity['id']>9007199254740991)return null;
        return ['kind'=>$identity['kind'],'scope'=>$identity['scope'],'id'=>$identity['id']];
    }

    /** Native SQL cast targets are explicit. A SQL row cast into a WordPress
     * class is not itself proof of a public persisted object. */
    private static function sql_identity(object $item,object $query): ?array {
        if(!is_callable([$query,'get_allowed_cast_object']))return null;
        $cast=$query->get_allowed_cast_object();
        if($cast==='WP_Post'&&get_class($item)==='WP_Post'){
            $identity=self::public_identity($item);
            if($identity===null)return null;
            $persisted=get_post($identity['id']);
            return self::public_identity($persisted)===$identity?$identity:null;
        }
        if($cast==='WP_Term'&&get_class($item)==='WP_Term'){
            $identity=self::public_identity($item);
            if($identity===null||!function_exists('get_term'))return null;
            $persisted=get_term($identity['id'],$identity['scope']);
            return self::public_identity($persisted)===$identity?$identity:null;
        }
        // Uncast SQL results use positional display IDs. A provider can
        // explicitly qualify their stable identity in a future transport.
        return null;
    }

    /** Native CCT factory + published single-post association. Do not infer
     * public accessibility from a numeric CCT row ID or status alone. */
    private static function cct_identity(object $item,object $query): ?array {
        $module='Jet_Engine\Modules\Custom_Content_Types\Module';
        if(!class_exists($module,false)||($item->cct_status??null)!=='publish')return null;
        $slug=$item->cct_slug??null;
        if(!is_string($slug)||!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$slug))return null;
        $manager=$module::instance()->manager??null;
        $factory=$query->content_type??null;
        if(!$factory||!$manager||!is_callable([$manager,'get_content_types'])||
            $manager->get_content_types($slug)!==$factory||!is_callable([$factory,'get_arg'])||
            $factory->get_arg('slug')!==$slug||
            !in_array($factory->get_arg('has_single'),[true,1,'1','true','yes'],true))return null;
        $id=filter_var($item->_ID??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $post_id=filter_var($item->cct_single_post_id??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false||$post_id===false)return null;
        $post=get_post($post_id);
        if(!$post instanceof WP_Post||($post->post_type??null)!==$factory->get_arg('related_post_type')||
            self::public_identity($post)===null)return null;
        return ['kind'=>'cct','scope'=>$slug,'id'=>$id];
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
                $actual=self::public_identity($item,$loop['query']);
                if($actual!==null)$attributes['data-mad4b-listing-source-match']=$actual===$expected?'1':'0';
            }
        }
        return $attributes;
    }

    public static function finish($renderer): void {
        if(self::$loops!==null&&is_object($renderer))unset(self::$loops[$renderer]);
    }

}
