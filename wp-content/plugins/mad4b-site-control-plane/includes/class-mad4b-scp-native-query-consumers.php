<?php
/** Passive query-to-renderer association, using JetEngine's actual consumer hooks. */
defined('ABSPATH') || exit;
final class MAD4B_SCP_Native_Query_Consumers {
    private static bool $registered=false;
    private static ?WeakMap $loops=null;
    private static bool $load_more=false;
    private static bool $filter_render=false;

    public static function register(): void {
        if(is_admin()||is_preview()||is_feed()||is_user_logged_in())return;
        self::register_observers();
    }

    /** Native handler fires after JetEngine validates the listing query.
     * Observe anonymous public responses only; no generic admin AJAX opt-in. */
    public static function register_load_more(): void {
        if(is_user_logged_in())return;
        self::$load_more=true;
        self::register_observers();
    }

    /** Passive observation only. JetSmartFilters still validates the request
     * and renders through its own provider; never register for generic AJAX. */
    public static function register_filter_render($render,$provider_id,$query_id,$provider): void {
        if(is_user_logged_in()||$provider_id!=='jet-engine'||
           !is_object($provider)||!is_a($provider,'Jet_Smart_Filters_Provider_Jet_Engine'))return;
        self::$filter_render=true;
        self::register_observers();
    }

    private static function register_observers(): void {
        if(self::$registered)return;
        $class='Jet_Engine\\Query_Builder\\Manager';
        if(!class_exists($class,false))return;
        $manager=$class::instance();
        $source=$manager->listings->source??null;
        if(!is_string($source)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$source))return;
        self::$registered=true;
        self::$loops=new WeakMap;
        MAD4B_SCP_Native_Presentation_Adapters::observe_queries();
        add_action('jet-engine/query-builder/listings/on-query',[self::class,'bind'],PHP_INT_MIN,3);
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
        return MAD4B_SCP_Native_Presentation_Adapters::listing_query_consumed($items,$settings,$renderer,self::$load_more);
    }

    /** Preserve legacy count markers only for exact, settled native binding.
     * Count drift stays diagnostic and is not advertised as a matched result. */
    public static function attributes($attributes,$settings,$renderer) {
        if(!is_array($attributes)||!is_object($renderer))return $attributes;
        $claim=self::take_observation($renderer);
        if($claim===null)return $attributes;
        [$receipt,$query]=$claim;
        $page=filter_var($renderer->query_vars['page']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
        $pages=filter_var($renderer->query_vars['pages']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
        $empty_filter=self::$filter_render&&$receipt['count']===0&&$receipt['native_page']===1&&$receipt['native_pages']===0&&
            $page===1&&in_array($renderer->query_vars['pages']??null,[0,'0'],true);
        if($empty_filter)$pages=0;
        if(!$empty_filter&&is_array($renderer->query_vars??null)&&array_key_exists('pages',$renderer->query_vars)&&($pages===false||$page>$pages))$page=false;
        if(self::$loops!==null)self::$loops[$renderer]=['count'=>null,'identities'=>null,'position'=>0,'query'=>$query,'page'=>$page===false?null:$page,'query_id'=>$receipt['query_id']];
        if($page!==false)$attributes[]='data-mad4b-listing-render-page="'.(string)$page.'"';
        $attributes[]='data-mad4b-query-result-count="'.(string)$receipt['count'].'"';
        $attributes[]='data-mad4b-query-result-id="'.(string)$receipt['query_id'].'"';
        $selector=$receipt['selector_observation']??null;
        if(is_array($selector)&&in_array($selector['state'],['SELECTORS_MATCH','SELECTOR_MISMATCH'],true)&&
            $selector['checked_items']===$receipt['count']&&$receipt['native_result_identity']['state']==='EXACT_SEQUENCE'){
            $attributes[]='data-mad4b-query-selector-state="'.strtolower($selector['state']).'"';
            $attributes[]='data-mad4b-query-selector-families="'.implode(',',array_intersect($selector['selectors'],['post_type','post__in','post__not_in','post_parent','tax_query','meta_query','relation_query','service_eligibility'])).'"';
            $attributes[]='data-mad4b-query-selector-checked="'.(string)$selector['checked_items'].'"';
            $attributes[]='data-mad4b-query-selector-mismatches="'.(string)$selector['mismatched_items'].'"';
        }
        $policy=$receipt['policy_observation']??null;
        if(is_array($policy)&&in_array($policy['state'],['OWNER_POLICY_MATCH','OWNER_POLICY_MISMATCH'],true)&&
            !empty($policy['stages'])&&$policy['output_count']===$receipt['count']&&
            $receipt['native_result_identity']['state']==='EXACT_SEQUENCE'){
            $attributes[]='data-mad4b-query-policy-state="'.strtolower($policy['state']).'"';
            $kinds=array_map(static fn($stage)=>str_replace('.v1','',$stage['policy']),$policy['stages']);
            $attributes[]='data-mad4b-query-policy-kind="'.implode(',',$kinds).'"';
            $attributes[]='data-mad4b-query-policy-stages="'.count($kinds).'"';
            $attributes[]='data-mad4b-query-policy-input="'.(string)$policy['input_count'].'"';
            $attributes[]='data-mad4b-query-policy-output="'.(string)$policy['output_count'].'"';
            $attributes[]='data-mad4b-query-policy-removed="'.(string)$policy['removed'].'"';
        }
        $wp_scope=$receipt['native_wp_scope_observation']??null;
        if(is_array($wp_scope)&&$wp_scope['provider_binding']==='EXACT_SEQUENCE'&&
            in_array($wp_scope['state'],['OWNER_SCOPE_MATCH','OWNER_SCOPE_MISMATCH'],true)&&
            $wp_scope['policy']==='service_post_type_scope.v1'&&$wp_scope['returned_count']===$receipt['count']&&
            $receipt['native_result_identity']['state']==='EXACT_SEQUENCE'){
            $attributes[]='data-mad4b-query-wp-scope-state="'.strtolower($wp_scope['state']).'"';
            $attributes[]='data-mad4b-query-wp-scope-kind="service_post_type_scope"';
            $attributes[]='data-mad4b-query-wp-scope-allowed="'.(string)$wp_scope['allowed_count'].'"';
            $attributes[]='data-mad4b-query-wp-scope-returned="'.(string)$wp_scope['returned_count'].'"';
            $attributes[]='data-mad4b-query-wp-scope-outside="'.(string)$wp_scope['outside_count'].'"';
        }
        // Term scope uses typed taxonomy identity, separate from the post
        // semantic contract. The loop must still match before binding items.
        $term_scope=$receipt['native_term_scope_observation']??null;
        if(is_array($term_scope)&&($term_scope['provider_binding']??null)==='EXACT_SEQUENCE'&&
            in_array($term_scope['state'],['OWNER_SCOPE_MATCH','OWNER_SCOPE_MISMATCH'],true)&&
            $term_scope['policy']==='home_destination_include.v1'&&$term_scope['returned_count']===$receipt['count']&&
            $receipt['term_result_identity']['state']==='EXACT_SEQUENCE'){
            $attributes[]='data-mad4b-query-term-scope-state="'.strtolower($term_scope['state']).'"';
            $attributes[]='data-mad4b-query-term-scope-kind="home_destination_include"';
            $attributes[]='data-mad4b-query-term-scope-allowed="'.(string)$term_scope['allowed_count'].'"';
            $attributes[]='data-mad4b-query-term-scope-returned="'.(string)$term_scope['returned_count'].'"';
            $attributes[]='data-mad4b-query-term-scope-outside="'.(string)$term_scope['outside_count'].'"';
            $loop=self::$loops[$renderer];$loop['term_policy_sequence']=$receipt['execution_sequence'];self::$loops[$renderer]=$loop;
        }
        // Delta is a diagnostic, not a verdict: native result filters can
        // intentionally remove, inject or reorder items before listing.
        $delta=$receipt['native_page_delta']??null;
        if(is_array($delta)&&in_array($delta['state'],['EXACT_SEQUENCE','MEMBERSHIP_DIFFERS','ORDER_DIFFERS'],true)&&
            $receipt['native_result_identity']['state']==='EXACT_SEQUENCE'){
            $attributes[]='data-mad4b-query-native-page-state="'.strtolower($delta['state']).'"';
            $attributes[]='data-mad4b-query-native-page-missing="'.(string)$delta['missing'].'"';
            $attributes[]='data-mad4b-query-native-page-extra="'.(string)$delta['extra'].'"';
        }
        if(self::$loops!==null&&(isset($selector['state'])||isset($delta['state']))&&
            $receipt['native_result_identity']['state']==='EXACT_SEQUENCE'){
            $loop=self::$loops[$renderer];
            $loop['semantic_sequence']=$receipt['execution_sequence'];
            self::$loops[$renderer]=$loop;
        }
        if(self::$filter_render&&self::$loops!==null&&$page!==false&&$pages!==false&&
            $receipt['native_page']===$page&&$receipt['native_pages']===$pages){
            try {
                $batch=bin2hex(random_bytes(16));
                $loop=self::$loops[$renderer];
                $loop['filter_batch']=['batch'=>$batch,'pages'=>$pages,'sequence'=>$receipt['execution_sequence']];
                self::$loops[$renderer]=$loop;
                $attributes[]='data-mad4b-listing-filter-batch="'.$batch.'"';
                $attributes[]='data-mad4b-listing-filter-pages="'.(string)$pages.'"';
            }catch(Throwable $e){}
        }
        if($receipt['count']>0){
            if($page!==false&&$pages!==false&&$page<=$pages){
                $attributes[]='data-mad4b-native-page="'.(string)$page.'"';
                $attributes[]='data-mad4b-native-pages="'.(string)$pages.'"';
            }
        }
        return $attributes;
    }

    /** Consume exactly one settled renderer receipt, whether the native path
     * emits a container or directly invokes posts_loop(). */
    private static function take_observation(object $renderer): ?array {
        $ordinal=MAD4B_SCP_Native_Presentation_Adapters::listing_observation_ordinal($renderer);
        if($ordinal===null)return null;
        $receipt=MAD4B_SCP_Native_Presentation_Adapters::listing_query_observation($renderer,$ordinal);
        $query=MAD4B_SCP_Native_Presentation_Adapters::listing_query_instance($renderer,$ordinal);
        MAD4B_SCP_Native_Presentation_Adapters::discard_listing_observation($renderer);
        if(($receipt['state']??null)!=='COUNT_OBSERVED'||($receipt['count_matches']??null)!==true||!is_object($query))return null;
        return [$receipt,$query];
    }

    private static function claim_fragment(object $renderer): void {
        if(!self::$load_more||self::$loops===null||isset(self::$loops[$renderer]))return;
        $claim=self::take_observation($renderer);
        if($claim===null)return;
        [$receipt,$query]=$claim;
        $page=$receipt['native_page'];$pages=$receipt['native_pages'];
        $actual=filter_var($renderer->query_vars['page']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
        if(!is_int($page)||!is_int($pages)||$pages<1||$page>$pages||$actual!==$page)return;
        try {$batch=bin2hex(random_bytes(16));}catch(Throwable $e){return;}
        self::$loops[$renderer]=['count'=>null,'identities'=>null,'position'=>0,'query'=>$query,'page'=>$page,'query_id'=>$receipt['query_id'],
            'fragment'=>['batch'=>$batch,'pages'=>$pages,'sequence'=>$receipt['execution_sequence']]];
        if($receipt['native_result_identity']['state']==='EXACT_SEQUENCE'){
            $loop=self::$loops[$renderer];
            $loop['semantic_sequence']=$receipt['execution_sequence'];
            $loop['fragment_semantic']=['query_count'=>$receipt['count'],
                'selector'=>$receipt['selector_observation']??null,'delta'=>$receipt['native_page_delta']??null,
                'policy'=>$receipt['policy_observation']??null,'wp_scope'=>$receipt['native_wp_scope_observation']??null];
            self::$loops[$renderer]=$loop;
        }
    }

    /** The native listing loop may intentionally transform the query result.
     * Observe its own final input; do not equate it with the raw query count. */
    public static function loop_items($items,$settings,$renderer) {
        if(is_object($renderer))self::claim_fragment($renderer);
        if(self::$loops!==null&&is_object($renderer)&&isset(self::$loops[$renderer])){
            $loop=self::$loops[$renderer];
            $bound=$loop['fragment']??$loop['filter_batch']??null;
            if($bound!==null&&($loop['count']!==null||
                MAD4B_SCP_Native_Presentation_Adapters::query_execution_sequence($loop['query'])!==$bound['sequence'])){
                unset(self::$loops[$renderer]);return $items;
            }
            $filtered=is_array($items)?array_values(array_filter($items)):null;
            $count=is_array($filtered)?count($filtered):null;
            // Resolve only identities proven to be public and native. Unknown
            // provider rows remain unqualified rather than inheriting a post ID.
            $ids=is_array($filtered)?[]:null;
            foreach($filtered??[] as $item){
                $id=self::public_identity($item,self::$loops[$renderer]['query']);
                $ids[]=$id;
            }
            $semantic=isset($loop['semantic_sequence'])&&$loop['count']===null&&
                MAD4B_SCP_Native_Presentation_Adapters::semantic_loop_matches($loop['query'],$loop['semantic_sequence'],$filtered);
            $term_bound=isset($loop['term_policy_sequence'])&&$loop['count']===null&&
                MAD4B_SCP_Native_Presentation_Adapters::term_policy_loop_matches($loop['query'],$loop['term_policy_sequence'],$filtered);
            self::$loops[$renderer]=array_replace($loop,['count'=>$count,'identities'=>$ids,'position'=>0,'semantic_bound'=>$semantic,'term_policy_bound'=>$term_bound]);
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
        $loop=self::$loops[$renderer];
        $fragment=$loop['fragment']??null;
        $bound=$fragment??$loop['filter_batch']??null;
        if($bound!==null&&MAD4B_SCP_Native_Presentation_Adapters::query_execution_sequence($loop['query'])!==$bound['sequence']){
            unset(self::$loops[$renderer]);return $attributes;
        }
        $count=self::$loops[$renderer]['count'];
        if(!is_int($count)||!is_bool($static))return $attributes;
        $attributes['data-mad4b-listing-item-kind']=$static?'static':'result';
        $attributes['data-mad4b-listing-loop-count']=(string)$count;
        if(is_int(self::$loops[$renderer]['page']??null)){
            $attributes['data-mad4b-listing-item-page']=(string)self::$loops[$renderer]['page'];
            $attributes['data-mad4b-listing-item-query']=(string)self::$loops[$renderer]['query_id'];
        }
        if($fragment!==null){
            // Opaque per-render grouping, not an authorization token or proof of cumulative coverage.
            $attributes['data-mad4b-listing-fragment']=$fragment['batch'];
            $attributes['data-mad4b-listing-fragment-pages']=(string)$fragment['pages'];
        }
        if(isset($loop['filter_batch'])){
            $attributes['data-mad4b-listing-filter-batch']=$loop['filter_batch']['batch'];
            $attributes['data-mad4b-listing-filter-pages']=(string)$loop['filter_batch']['pages'];
        }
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
                if($actual===$expected&&!empty($loop['semantic_bound'])&&
                    MAD4B_SCP_Native_Presentation_Adapters::query_execution_sequence($loop['query'])===$loop['semantic_sequence'])
                    $attributes['data-mad4b-listing-semantic-bound']='1';
                if($actual===$expected&&$expected['kind']==='term'&&!empty($loop['term_policy_bound'])&&
                    MAD4B_SCP_Native_Presentation_Adapters::query_execution_sequence($loop['query'])===$loop['term_policy_sequence'])
                    $attributes['data-mad4b-listing-term-policy-bound']='1';
                if($fragment!==null&&isset($attributes['data-mad4b-listing-semantic-bound'],$loop['fragment_semantic'])){
                    $sem=$loop['fragment_semantic'];$s=$sem['selector'];$d=$sem['delta'];
                    $attributes['data-mad4b-fragment-query-count']=(string)$sem['query_count'];
                    $policy=$sem['policy']??null;
                    if(is_array($policy)&&in_array($policy['state'],['OWNER_POLICY_MATCH','OWNER_POLICY_MISMATCH'],true)&&
                        !empty($policy['stages'])&&$policy['output_count']===$sem['query_count']){
                        $kinds=array_map(static fn($stage)=>str_replace('.v1','',$stage['policy']),$policy['stages']);
                        if(!array_diff($kinds,['service_channel_visibility','recommendation_audience_visibility'])){
                            foreach(['state'=>strtolower($policy['state']),'kind'=>implode(',',$kinds),'stages'=>count($kinds),
                                'input'=>$policy['input_count'],'output'=>$policy['output_count'],'removed'=>$policy['removed']] as $key=>$value)
                                $attributes['data-mad4b-fragment-policy-'.$key]=(string)$value;
                        }
                    }
                    $scope=$sem['wp_scope']??null;
                    if(is_array($scope)&&($scope['provider_binding']??null)==='EXACT_SEQUENCE'&&
                        in_array($scope['state'],['OWNER_SCOPE_MATCH','OWNER_SCOPE_MISMATCH'],true)&&
                        $scope['policy']==='service_post_type_scope.v1'&&$scope['returned_count']===$sem['query_count']){
                        foreach(['state'=>strtolower($scope['state']),'kind'=>'service_post_type_scope','allowed'=>$scope['allowed_count'],
                            'returned'=>$scope['returned_count'],'outside'=>$scope['outside_count']] as $key=>$value)
                            $attributes['data-mad4b-fragment-wp-scope-'.$key]=(string)$value;
                    }
                    if(is_array($s)&&in_array($s['state'],['SELECTORS_MATCH','SELECTOR_MISMATCH'],true)&&$s['checked_items']===$sem['query_count']){
                        $attributes['data-mad4b-fragment-selector-state']=strtolower($s['state']);
                        $attributes['data-mad4b-fragment-selector-families']=implode(',',array_intersect($s['selectors'],['post_type','post__in','post__not_in','post_parent','tax_query','meta_query','relation_query','service_eligibility']));
                        $attributes['data-mad4b-fragment-selector-checked']=(string)$s['checked_items'];
                        $attributes['data-mad4b-fragment-selector-mismatches']=(string)$s['mismatched_items'];
                    }
                    if(is_array($d)&&in_array($d['state'],['EXACT_SEQUENCE','MEMBERSHIP_DIFFERS','ORDER_DIFFERS'],true)){
                        $attributes['data-mad4b-fragment-delta-state']=strtolower($d['state']);
                        $attributes['data-mad4b-fragment-delta-missing']=(string)$d['missing'];
                        $attributes['data-mad4b-fragment-delta-extra']=(string)$d['extra'];
                    }
                }
            }
        }
        return $attributes;
    }

    public static function finish($renderer): void {
        if(self::$loops!==null&&is_object($renderer))unset(self::$loops[$renderer]);
    }

}
