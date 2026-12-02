<?php
/** Read-only projections from native provider contracts, not substitute query engines. */
defined('ABSPATH') || exit;

require_once __DIR__ . '/trait-mad4b-scp-native-responsive-observation.php';
require_once __DIR__ . '/trait-mad4b-scp-native-wp-policy-observation.php';

final class MAD4B_SCP_Native_Presentation_Adapters {
    use MAD4B_SCP_Native_Responsive_Observation;
    use MAD4B_SCP_Native_WP_Policy_Observation;
    private static ?WeakMap $query_results=null;
    private static bool $observing=false;
    private static ?WeakMap $listing_queries=null;
    private static ?WeakMap $wp_preflight=null;
    private static ?WeakMap $include_scope_preflight=null;

    public static function register(): void {
        add_filter('mad4b_presentation_runtime_behavior_adapters',[self::class,'adapters']);
        add_action('wp',static function(){
            // Native owners can request passive observations in a dedicated audit.
            if(apply_filters('mad4b_presentation_observe_native_queries',false)===true)self::observe_queries();
        },100);
    }

    public static function adapters(array $adapters): array {
        return $adapters+[
            'wordpress_native_data'=>[self::class,'wordpress_data'],
            'jetengine_query_data'=>[self::class,'query_data'],
            'jetengine_relation_data'=>[self::class,'relation_data'],
            'jetengine_dynamic_visibility'=>[self::class,'dynamic_visibility'],
            'elementor_native_responsive'=>[self::class,'responsive_visibility'],
        ];
    }

    private static function base(array $component,array $context,string $source): array {
        return ['component_key'=>$component['component_key']??null,'context_digest'=>$context['context_digest']??null,
            'source'=>$source,'complete'=>false];
    }
    private static function state(array $base,string $state,?int $count=null): array {
        return $base+['data_state'=>$state,'data_complete'=>!in_array($state,['UNRESOLVED','PENDING'],true),'count'=>$count];
    }
    private static function positive_id($value): bool {
        return is_int($value)&&$value>0;
    }
    private static function actual_context(array $context): bool {
        return ($context['complete']??false)===true&&function_exists('did_action')&&did_action('wp')>0&&
            function_exists('is_admin')&&!is_admin()&&(!function_exists('is_preview')||!is_preview())&&
            (!function_exists('is_user_logged_in')||!is_user_logged_in());
    }

    public static function wordpress_data(array $component,array $context): array {
        $base=self::base($component,$context,'wordpress_native');
        $binding=$component['binding']??null;
        if(!is_array($binding))return self::state($base,'UNRESOLVED');
        try {
            $type=$binding['type']??null;$id=$binding['object_id']??null;$key=$binding['key']??null;
            if($type==='metadata'&&self::positive_id($id)&&is_string($key)&&$key!==''){
                $data=MAD4B_SCP_Presentation_Runtime_Behavior::native_meta_state((string)($binding['object_type']??''),$id,$key);
                return self::state($base,$data['state'])+['value_type'=>$data['value_type']??null];
            }
            if($type==='option'&&is_string($key)&&$key!==''){
                $sentinel=new stdClass;$value=get_option($key,$sentinel);
                $data=MAD4B_SCP_Presentation_Runtime_Behavior::data_state($value!==$sentinel,$value===$sentinel?null:$value);
                return self::state($base,$data['state'])+['value_type'=>$data['value_type']];
            }
            if($type==='attachment'&&self::positive_id($id)){
                $post=get_post($id);
                if(!$post||($post->post_type??null)!=='attachment')return self::state($base,'REFERENCE_BROKEN');
                // Native record exists; media delivery is an independent browser observation.
                return self::state($base,'AVAILABLE')+['media_delivery_verified'=>false];
            }
        }catch(Throwable $e){return self::state($base,'UNRESOLVED');}
        return self::state($base,'UNRESOLVED');
    }

    /** Capture an executed JetEngine query; never rerun its result query. */
    public static function observe_queries(): void {
        if(self::$observing)return;
        self::$observing=true;
        self::$query_results=new WeakMap;
        self::register_wp_policy_observation();
        add_action('jet-engine/query-builder/query/before-get-items',[self::class,'query_started'],PHP_INT_MAX,2);
        add_filter('jet-engine/query-builder/query/items',[self::class,'observe_term_policy_entry'],PHP_INT_MIN,2);
        add_filter('jet-engine/query-builder/query/items',[self::class,'query_finished'],PHP_INT_MAX,2);
        add_action('mad4b/native_query_policy/transformation',[self::class,'observe_policy_transformation'],PHP_INT_MAX,5);
        add_filter('jet-engine/query-builder/types/posts-query/wp-query',[self::class,'observe_wp_query'],PHP_INT_MAX,2);
        self::$listing_queries=new WeakMap;
        self::$wp_preflight=new WeakMap;
        self::$include_scope_preflight=new WeakMap;
        add_action('mad4b/native_query_policy/include_scope',[self::class,'observe_include_scope'],PHP_INT_MAX,5);

    }
    public static function query_started($query,$cached=false): void {
        if(is_object($query)&&self::$query_results!==null){
            $previous=self::$query_results[$query]??[];
            $sequence=($previous['sequence']??0)+1;
            $depth=($previous['depth']??0)+1;
            self::$query_results[$query]=['state'=>'PENDING','count'=>null,'cached'=>$cached===true,
                'sequence'=>$sequence,'depth'=>$depth,'ambiguous'=>$depth>1||(($previous['depth']??0)>0&&!empty($previous['ambiguous']))];
            $scope=self::$include_scope_preflight[$query]??null;
            if(self::$include_scope_preflight!==null)unset(self::$include_scope_preflight[$query]);
            if($scope!==null&&$depth===1&&$cached!==true)
                self::$query_results[$query]['include_scope']=$scope+['start_include'=>$query->final_query['include']??null];
            // Listing consumers may initialize WP_Query while obtaining native
            // pagination, before JetEngine emits before-get-items.
            $pre=self::$wp_preflight[$query]??null;
            if(self::$wp_preflight!==null)unset(self::$wp_preflight[$query]);
            if($cached!==true&&$depth===1&&is_array($pre)&&$pre['sequence']===$sequence-1&&$pre['observations']>0)
                self::$query_results[$query]=array_replace(self::$query_results[$query],['wp_selectors'=>$pre['observations']===1?$pre['wp_selectors']:null,
                    'native_page_ids'=>$pre['observations']===1?($pre['native_page_ids']??null):null,
                    'native_wp_scope'=>$pre['observations']===1?($pre['native_wp_scope']??null):null]);
        }
    }
    /** Observe the actual native WP_Query, never invoke get_current_wp_query().
     * Only deterministic, explicit collection selectors are covered here.
     * Arbitrary SQL filters, unsupported expressions and missing rows are
     * not certified by this membership observation. */
    public static function observe_wp_query($native,$query) {
        if(!is_object($query)||self::$query_results===null)return $native;
        $row=self::$query_results[$query]??[];
        $pending=($row['state']??null)==='PENDING';
        if($pending){
            if($row['depth']!==1||$row['cached']||$row['ambiguous'])return $native;
            if(array_key_exists('wp_selectors',$row)){
                $row['wp_selectors']=null;$row['native_page_ids']=null;$row['native_wp_scope']=null;self::$query_results[$query]=$row;return $native;
            }
        }else{
            $row=self::$wp_preflight[$query]??null;
            if(!is_array($row)||$row['sequence']!==(self::query_execution_sequence($query)??0))return $native;
            if(++$row['observations']!==1){
                $row['wp_selectors']=null;$row['native_page_ids']=null;$row['native_wp_scope']=null;self::$wp_preflight[$query]=$row;return $native;
            }
        }
        $row['wp_selectors']=null;
        // Snapshot the already-executed native page before JetEngine's
        // result filters. This is not a query replay or an eligibility oracle.
        $row['native_page_ids']=$native instanceof WP_Query?self::public_post_result_ids($native->posts??null):null;
        $row['native_wp_scope']=self::consume_native_wp_post_scope($native);
        if($native instanceof WP_Query&&is_array($native->query_vars)&&!$native->is_singular()&&
           (!$native->is_home()||!empty($native->query_vars['ignore_sticky_posts'])||get_option('sticky_posts',[])===[])){
            $v=$native->query_vars;$selectors=[];
            $types=$v['post_type']??null;
            if(is_string($types)&&$types!==''&&$types!=='any')$types=[$types];
            if(is_array($types)&&$types&&count($types)<=100&&
                !array_filter($types,static fn($t)=>!is_string($t)||$t===''||$t==='any'))
                $selectors['post_type']=$types;
            // WP precedence: p, then post__in, then post__not_in.
            if(empty($v['p'])){
                foreach(['post__in','post__not_in'] as $key){
                    $ids=$v[$key]??null;
                    if(empty($ids))continue;
                    if(is_array($ids)&&count($ids)<=10000&&!array_filter($ids,static fn($id)=>
                        !(is_int($id)&&$id>=0)&&!(is_string($id)&&ctype_digit($id)&&strlen($id)<=18)))
                        $selectors[$key]=array_fill_keys(array_map('intval',$ids),true);
                    break;
                }
            }
            $parent=$v['post_parent']??null;
            if(is_int($parent)&&$parent>=0)$selectors['post_parent']=$parent;
            elseif(is_string($parent)&&ctype_digit($parent)&&strlen($parent)<=18)$selectors['post_parent']=(int)$parent;
            foreach(['tax_query'=>'WP_Tax_Query','meta_query'=>'WP_Meta_Query'] as $key=>$class){
                $tree=$native->$key??null;
                if($tree instanceof $class&&!empty($tree->queries)&&is_array($tree->queries)){
                    $budget=64;
                    try{$normalized=self::predicate_tree($tree->queries,$key,$budget);}catch(Throwable $e){$normalized=null;}
                    if($normalized!==null)$selectors[$key]=$normalized;
                }
            }
            $row['wp_selectors']=$selectors?:null;
        }
        if($pending)self::$query_results[$query]=$row;else self::$wp_preflight[$query]=$row;
        return $native;
    }

    /** Bounded, conservative subset. Entire unsupported trees stay unknown. */
    private static function predicate_tree(array $tree,string $kind,int &$budget,int $depth=0):?array {
        if($depth>8||--$budget<0)return null;
        $relation=strtoupper((string)($tree['relation']??'AND'));
        if(!in_array($relation,['AND','OR'],true))return null;
        $children=[];
        foreach($tree as $key=>$clause){
            if($key==='relation')continue;
            if(!is_array($clause))return null;
            if($kind==='tax_query'&&isset($clause['taxonomy'])){
                $taxonomy=$clause['taxonomy'];$op=strtoupper((string)($clause['operator']??'IN'));
                if(!is_string($taxonomy)||!taxonomy_exists($taxonomy)||!in_array($op,['IN','NOT IN','AND','EXISTS','NOT EXISTS'],true))return null;
                if(in_array($op,['EXISTS','NOT EXISTS'],true))$children[]=['taxonomy'=>$taxonomy,'op'=>$op,'terms'=>[]];
                else{
                    if(!is_array($clause['terms']??null)||!$clause['terms']||count($clause['terms'])>500||
                       !in_array($clause['field']??'term_id',['term_id','term_taxonomy_id','slug','name'],true))return null;
                    foreach($clause['terms'] as $term)if(!is_int($term)&&!is_string($term))return null;
                    // Use WordPress's own transformation and hierarchy expansion
                    // on a private copy; never change the original query.
                    $copy=$clause+['field'=>'term_id','include_children'=>true,'operator'=>$op];
                    $native=new WP_Tax_Query([]);
                    global $wpdb;
                    $native->primary_table=$wpdb->posts;$native->primary_id_column='ID';
                    $native->get_sql_for_clause($copy,[]);
                    if(!empty($wpdb->last_error)||!is_array($copy)||($copy['field']??null)!=='term_taxonomy_id'||
                       !is_array($copy['terms']??null)||count($copy['terms'])>10000||!$copy['terms'])return null;
                    $children[]=['taxonomy'=>$taxonomy,'op'=>$op,'terms'=>array_values(array_unique(array_map('intval',$copy['terms'])))];
                }
            }elseif($kind==='meta_query'&&array_key_exists('key',$clause)){
                $key=$clause['key'];$op=strtoupper((string)($clause['compare']??'='));$type=strtoupper((string)($clause['type']??'CHAR'));
                $decimal=preg_match('/^DECIMAL\(([1-9][0-9]?),\s*([0-9]{1,2})\)$/D',$type,$m)&&
                    (int)$m[1]<=18&&(int)$m[2]<(int)$m[1];
                $scale=$decimal?(int)$m[2]:0;
                $precision=$decimal?(int)$m[1]:15;
                if(!is_string($key)||!preg_match('/^[a-zA-Z0-9_-]{1,191}$/D',$key)||
                   strtoupper((string)($clause['compare_key']??'='))!=='='||isset($clause['type_key'])||
                   (!in_array($type,['SIGNED','NUMERIC','UNSIGNED'],true)&&!$decimal)||
                   !in_array($op,['=','!=','>','>=','<','<=','IN','NOT IN','BETWEEN','NOT BETWEEN'],true))return null;
                $values=is_array($clause['value']??null)?array_values($clause['value']):[$clause['value']??null];
                $multi=in_array($op,['IN','NOT IN','BETWEEN','NOT BETWEEN'],true);
                if(!$values||count($values)>500||(!$multi&&count($values)!==1)||
                   (in_array($op,['BETWEEN','NOT BETWEEN'],true)&&count($values)!==2))return null;
                $numbers=[];
                foreach($values as $value){$n=self::integer_predicate_value($value,$type==='UNSIGNED',$scale,$precision);if($n===null)return null;$numbers[]=$n;}
                $children[]=['key'=>$key,'op'=>$op,'unsigned'=>$type==='UNSIGNED','scale'=>$scale,'precision'=>$precision,'values'=>$numbers];
            }else{
                $child=self::predicate_tree($clause,$kind,$budget,$depth+1);
                if($child===null)return null;
                $children[]=$child;
            }
            if(--$budget<0)return null;
        }
        return $children?['relation'=>$relation,'children'=>$children]:null;
    }

    private static function integer_predicate_value($value,bool $unsigned,int $scale=0,int $precision=15):?int {
        if(!is_int($value)&&!is_string($value))return null;
        $s=(string)$value;
        if(!preg_match('/^(-?)([0-9]{1,18})(?:\.([0-9]{1,18}))?$/D',$s,$m))return null;
        $fraction=rtrim($m[3]??'','0');$whole=ltrim($m[2],'0');
        if(strlen($fraction)>$scale||strlen($whole)>$precision-$scale)return null;
        $digits=$whole.str_pad($fraction,$scale,'0');
        if(strlen(ltrim($digits,'0'))>15)return null;
        $n=(int)($m[1].($digits!==''?$digits:'0'));
        return $unsigned&&$n<0?null:$n;
    }

    /** Native relationship/meta cache only; no per-result SQL replay.
     * Missing cache or noncanonical numeric data means unknown, not false. */
    private static function predicate_matches(array $node,string $kind,int $id):?bool {
        if(isset($node['children'])){
            $unknown=false;$or=$node['relation']==='OR';
            foreach($node['children'] as $child){
                $match=self::predicate_matches($child,$kind,$id);
                if($match===null)$unknown=true;
                elseif($match===$or)return $or;
            }
            return $unknown?null:!$or;
        }
        if($kind==='tax_query'){
            $terms=get_object_term_cache($id,$node['taxonomy']);
            if(!is_array($terms)||count($terms)>10000)return null;
            $actual=[];
            foreach($terms as $term){
                if(!($term instanceof WP_Term)||$term->taxonomy!==$node['taxonomy'])return null;
                $actual[]=(int)$term->term_taxonomy_id;
            }
            $hits=count(array_intersect($node['terms'],$actual));
            return match($node['op']){
                'IN'=>$hits>0,'NOT IN'=>$hits===0,'AND'=>$hits===count($node['terms']),
                'EXISTS'=>count($actual)>0,'NOT EXISTS'=>count($actual)===0,default=>null
            };
        }
        $meta=wp_cache_get($id,'post_meta');
        if(!is_array($meta)||count($meta)>2000)return null;
        // SQL's collation can match differently cased keys. Only exact cached
        // keys are evaluated; absence is deliberately not a negative proof.
        $values=$meta[$node['key']]??null;
        foreach($meta as $key=>$unused)if(!is_string($key)||($key!==$node['key']&&
            (strcasecmp(rtrim($key),$node['key'])===0||preg_match('/[^\x20-\x7e]/',$key))))return null;
        if(!is_array($values)||!$values||count($values)>500)return null;
        $unknown=false;$v=$node['values'];$op=$node['op'];
        foreach($values as $value){
            $n=self::integer_predicate_value($value,$node['unsigned'],$node['scale'],$node['precision']);
            if($n===null){$unknown=true;continue;}
            $match=match($op){
                '='=>$n===$v[0],'!='=>$n!==$v[0],'>'=>$n>$v[0],'>='=>$n>=$v[0],'<'=>$n<$v[0],'<='=>$n<=$v[0],
                'IN'=>in_array($n,$v,true),'NOT IN'=>!in_array($n,$v,true),
                'BETWEEN'=>$n>=$v[0]&&$n<=$v[1],'NOT BETWEEN'=>$n<$v[0]||$n>$v[1],default=>false
            };
            if($match)return true;
        }
        return $unknown?null:false;
    }

    /** Native relation readback, scoped to the object recorded by setup.
     * Do not rerun the relation query or resolve an arbitrary dynamic source.
     * A relation cache is not an independent database snapshot. */
    private static function relation_selector($query):?array {
        if(!is_a($query,'Jet_Engine\Relations\Query_Builder\Relations_Query')||
           !is_array($query->final_query??null)||!function_exists('jet_engine'))return null;
        try{
            $args=$query->final_query;
            $snapshot=$query->get_query_hash_args();
            $relation_id=$args['rel_id']??null;$object=$snapshot['rel_object_id']??null;
            $direction=$args['rel_object']??'child_object';
            if(!self::positive_id($relation_id)||!self::positive_id($object)||
                !in_array($direction,['parent_object','child_object'],true)||
                !is_array($snapshot)||($args['rel_object_from']??'current_object')!=='current_object')return null;
            $current=$query->get_object_id($args);
            if(!self::positive_id($current)||$current!==$object)return null;
            $relation=jet_engine()->relations->get_active_relations((int)$relation_id);
            if(!$relation||$relation->get_object_type_for($direction)->get_name()!=='posts')return null;
            $type=$relation->get_object_name_for($direction);
            if(!is_string($type)||$type==='')return null;
            $method=$direction==='parent_object'?'get_parents':'get_children';
            $ids=$relation->$method((int)$object,'ids');
            global $wpdb;
            if(!empty($wpdb->last_error)||!is_array($ids)||count($ids)>10000)return null;
            foreach($ids as $id)if(!(self::positive_id($id)||(is_string($id)&&preg_match('/^[1-9][0-9]{0,17}$/D',$id))))return null;
            return ['type'=>$type,'ids'=>array_fill_keys(array_map('intval',$ids),true)];
        }catch(Throwable $e){return null;}
    }

    /** Service decisions belong to the platform's native policy owner.
     * Never infer an owner from a slug or replicate its channel rules. */
    private static function service_selector(array $items):?array {
        if(!function_exists('service_channel_owner')||!function_exists('service_visible_in_current_page'))return null;
        $matches=[];$decisions=[];
        try{
            foreach($items as $post){
                $owner=service_channel_owner($post->post_type??null);
                if(!is_string($owner)||$owner==='')return null;
                if(!array_key_exists($owner,$decisions)){
                    $decision=service_visible_in_current_page($owner);
                    if(!is_bool($decision))return null;
                    $decisions[$owner]=$decision;
                }
                $matches[]=$decisions[$owner];
            }
        }catch(Throwable $e){return null;}
        return $matches?:null;
    }

    private static function selector_observation(array $row,$items,?array $ids):array {
        $unknown=['state'=>'UNRESOLVED','selectors'=>[],'checked_items'=>0,'mismatched_items'=>0,'certifies_semantics'=>false];
        $selectors=$row['wp_selectors']??[];
        if(!is_array($selectors))$selectors=[];
        if($ids===null||!$ids)return $unknown;
        $qualified=$selectors;
        $compound=[];
        foreach(['tax_query','meta_query'] as $kind){
            if(!isset($selectors[$kind]))continue;
            $matches=[];
            foreach($ids as $id){
                try{$match=self::predicate_matches($selectors[$kind],$kind,$id);}catch(Throwable $e){$match=null;}
                if($match===null){unset($qualified[$kind]);continue 2;}
                $matches[]=$match;
            }
            $compound[$kind]=$matches;
        }
        if(isset($row['relation_selector'])){
            $relation=$row['relation_selector'];
            $compound['relation_query']=array_map(static fn($p)=>$p->post_type===$relation['type']&&isset($relation['ids'][$p->ID]),$items);
            $compound['relation_query']=array_values($compound['relation_query']);
            $qualified['relation_query']=true;
        }
        $service=self::service_selector($items);
        if($service!==null){$compound['service_eligibility']=$service;$qualified['service_eligibility']=true;}
        if(!$qualified)return $unknown;
        $mismatch=0;$index=0;
        foreach($items as $post){
            if(isset($selectors['post_type'])&&!is_string($post->post_type??null))return $unknown;
            if(isset($selectors['post_parent'])&&!is_int($post->post_parent??null))return $unknown;
            if((isset($selectors['post_type'])&&!in_array($post->post_type,$selectors['post_type'],true))||
               (isset($selectors['post__in'])&&!isset($selectors['post__in'][$post->ID]))||
               (isset($selectors['post__not_in'])&&isset($selectors['post__not_in'][$post->ID]))||
               (isset($selectors['post_parent'])&&$post->post_parent!==$selectors['post_parent'])||
               (isset($compound['tax_query'])&&!$compound['tax_query'][$index])||
               (isset($compound['meta_query'])&&!$compound['meta_query'][$index])||
               (isset($compound['relation_query'])&&!$compound['relation_query'][$index])||
               (isset($compound['service_eligibility'])&&!$compound['service_eligibility'][$index]))$mismatch++;
            $index++;
        }
        return ['state'=>$mismatch?'SELECTOR_MISMATCH':'SELECTORS_MATCH','selectors'=>array_keys($qualified),
            'checked_items'=>count($ids),'mismatched_items'=>$mismatch,'certifies_semantics'=>false];
    }

    /** Only typed public WP_Post objects share the native data-post-id semantics.
     * Other providers, arbitrary arrays, users and protected posts remain unknown.
     * Keep IDs request-local and never expose them from the observation interface. */
    private static function public_post_result_ids($items):?array {
        if(!is_array($items)||count($items)>1000)return null;
        $ids=[];
        foreach($items as $item){
            if(!($item instanceof WP_Post)||!is_int($item->ID)||$item->ID<1||
                $item->post_status!=='publish'||$item->post_password!==''||
                !function_exists('is_post_publicly_viewable')||!is_post_publicly_viewable($item))return null;
            $ids[]=$item->ID;
        }
        return $ids;
    }

    /** Multiset comparison: preserve duplicates and distinguish reordered results.
     * This is evidence of data differences, not a verdict on authored injections. */
    private static function compare_result_ids(?array $expected,?array $actual):array {
        if($expected===null||$actual===null)return ['state'=>'UNRESOLVED','missing'=>null,'extra'=>null,'order_matches'=>null];
        $e=array_count_values($expected);$a=array_count_values($actual);
        $missing=0;$extra=0;
        foreach($e as $id=>$n)$missing+=max(0,$n-($a[$id]??0));
        foreach($a as $id=>$n)$extra+=max(0,$n-($e[$id]??0));
        return ['state'=>$missing||$extra?'MEMBERSHIP_DIFFERS':($expected===$actual?'EXACT_SEQUENCE':'ORDER_DIFFERS'),
            'missing'=>$missing,'extra'=>$extra,'order_matches'=>$expected===$actual];
    }

    private static function scope_ids($ids,bool $zero=false):?array {
        if(!is_array($ids)||!array_is_list($ids)||count($ids)>10000)return null;
        foreach($ids as $id)if(!is_int($id)||$id<($zero?0:1))return null;
        return $ids;
    }

    /** Observe a provider setup decision once. Never replay native policies. */
    public static function observe_include_scope($query,$policy,$prior,$allowed,$applied):void {
        if(!is_object($query)||self::$include_scope_preflight===null||($query->query_type??null)!=='terms')return;
        $state=self::$query_results[$query]??[];
        if(($state['depth']??0)>0)return;
        $sequence=$state['sequence']??0;
        $p=self::scope_ids($prior,true);$a=self::scope_ids($allowed);$actual=self::scope_ids($applied,true);
        $valid=!isset(self::$include_scope_preflight[$query])&&in_array($policy,['destination_related_scope.v1','tour_destination_ancestor_scope.v1'],true)&&$p!==null&&$a!==null&&$actual!==null;
        $expected=$valid?($p?array_values(array_intersect($a,$p)):$a):[];
        self::$include_scope_preflight[$query]=['sequence'=>$sequence,'valid'=>$valid,'policy'=>$valid?$policy:null,
            'applied'=>$actual,'expected'=>$valid?($expected?:[0]):null];
    }

    private static function qualify_include_scope(array $row,$query,$items):?array {
        $scope=$row['include_scope']??null;
        if(!is_array($scope))return null;
        $unknown=['state'=>'UNRESOLVED','policy'=>null,'allowed_count'=>null,'returned_count'=>null,'outside_count'=>null,
            'baseline'=>'PROVIDER_FINAL_QUERY_INCLUDE','certifies_native_sql'=>false,'certifies_result_universe'=>false,'certifies_pagination'=>false];
        if(!$scope['valid']||$scope['sequence']!==$row['sequence']-1||$row['ambiguous']||$row['cached']||
            ($scope['start_include']??null)!==$scope['applied']||($query->final_query['include']??null)!==$scope['applied']||array_values((array)($query->final_query['taxonomy']??[]))!==['destinations']||
            self::destination_term_ids($items)===null)return $unknown;
        $allowed=array_fill_keys(array_filter($scope['expected']),true);
        $outside=0;
        foreach($items as $term){
            if(!is_int($term->term_id??null)||$term->term_id<1)return $unknown;
            if(!isset($allowed[$term->term_id]))$outside++;
        }
        return ['state'=>$scope['applied']===$scope['expected']&&$outside===0?'OWNER_SCOPE_MATCH':'OWNER_SCOPE_MISMATCH',
            'policy'=>$scope['policy'],'allowed_count'=>count($allowed),'returned_count'=>count($items),'outside_count'=>$outside,
            'baseline'=>'PROVIDER_FINAL_QUERY_INCLUDE','certifies_native_sql'=>false,'certifies_result_universe'=>false,'certifies_pagination'=>false];
    }

    /** Typed destination identity, kept separate from native post IDs. */
    private static function destination_term_ids($items):?array {
        if(!is_array($items)||count($items)>1000)return null;
        $ids=[];
        foreach($items as $item){
            if(!$item instanceof WP_Term||$item->taxonomy!=='destinations'||
                !is_int($item->term_taxonomy_id)||$item->term_taxonomy_id<1)return null;
            $ids[]=$item->term_taxonomy_id;
        }
        return $ids;
    }

    /** Earliest observed provider filter entry, not a raw database census. */
    public static function observe_term_policy_entry($items,$query){
        if(!is_object($query)||self::$query_results===null||($query->query_type??null)!=='terms')return $items;
        $row=self::$query_results[$query]??null;
        if(is_array($row)&&$row['state']==='PENDING'&&$row['depth']===1&&!$row['cached']&&!$row['ambiguous']){
            $row['term_policy_entry']=array_key_exists('term_policy_entry',$row)?null:self::destination_term_ids($items);
            self::$query_results[$query]=$row;
        }
        return $items;
    }

    /** Native owner supplies decisions made during its actual filtering.
     * A receipt cannot waive a selector violation or certify pagination. */
    public static function observe_policy_transformation($query,$policy,$before,$after,$decisions):void {
        if(!is_object($query)||self::$query_results===null)return;
        $row=self::$query_results[$query]??null;
        if(!is_array($row)||$row['state']!=='PENDING'||$row['depth']!==1||$row['cached']||$row['ambiguous'])return;
        // The protocol is bounded by execution, not a fixed query ID or
        // site. Only explicit owner contracts qualify; a hook name alone
        // is not sufficient evidence of a supported transformation.
        $chain=$row['policy_transformation']??[];
        if(array_key_exists('policy_transformation',$row)&&$row['policy_transformation']===null)return;
        $rank=$policy==='destination_demand_order.v1';
        $term_policy=$rank||$policy==='destination_featured_tour_eligibility.v1';
        $kind=$term_policy?'destination_terms':'public_posts';
        $input=$term_policy?self::destination_term_ids($before):self::public_post_result_ids($before);
        $output=$term_policy?self::destination_term_ids($after):self::public_post_result_ids($after);
        $valid=in_array($policy,['service_channel_visibility.v1','recommendation_audience_visibility.v1','destination_demand_order.v1','destination_featured_tour_eligibility.v1'],true)&&
            count($chain)<16&&$input!==null&&$output!==null&&is_array($decisions)&&
            array_is_list($decisions)&&count($decisions)===count($input)&&!array_filter($decisions,$rank?static fn($v)=>!is_int($v)||$v<0:static fn($v)=>!is_bool($v))&&
            !in_array($policy,array_column($chain,'policy'),true);
        $expected=[];
        if($valid){
            if($rank){
                $positions=array_keys($input);
                usort($positions,static fn($a,$b)=>($decisions[$b]<=>$decisions[$a])?:($a<=>$b));
                foreach($positions as $i)$expected[]=$input[$i];
            }else foreach($input as $i=>$id)if($decisions[$i])$expected[]=$id;
            if($chain&&($chain[count($chain)-1]['output']!==$input||$chain[count($chain)-1]['kind']!==$kind))$valid=false;
        }
        if($valid){
            $chain[]=['input'=>$input,'output'=>$output,'expected'=>$expected,'policy'=>$policy,'kind'=>$kind];
            $row['policy_transformation']=$chain;
        }else $row['policy_transformation']=null;
        self::$query_results[$query]=$row;
    }

    private static function qualify_policy_transformation(array $row,?array $final,$items):?array {
        if(!array_key_exists('policy_transformation',$row))return null;
        $unknown=['state'=>'UNRESOLVED','policy'=>null,'input_count'=>null,'output_count'=>null,'removed'=>null,
            'stages'=>[],'certifies_result_universe'=>false,'certifies_pagination'=>false];
        $chain=$row['policy_transformation'];$kind=$chain[0]['kind']??null;
        $native=$kind==='destination_terms'?($row['term_policy_entry']??null):($row['native_page_ids']??null);
        if($kind==='destination_terms')$final=self::destination_term_ids($items);
        if(!is_array($chain)||!$chain||$native===null||$final===null||$chain[0]['input']!==$native||$chain[count($chain)-1]['output']!==$final)return $unknown;
        $stages=[];$matched=true;$removed=0;
        foreach($chain as $receipt){
            $match=$receipt['expected']===$receipt['output'];
            $matched=$matched&&$match;
            $denied=count($receipt['input'])-count($receipt['expected']);$removed+=$denied;
            $stages[]=['policy'=>$receipt['policy'],'state'=>$match?'OWNER_POLICY_MATCH':'OWNER_POLICY_MISMATCH',
                'input_count'=>count($receipt['input']),'output_count'=>count($receipt['output']),'removed'=>$denied];
        }
        return ['state'=>$matched?'OWNER_POLICY_MATCH':'OWNER_POLICY_MISMATCH',
            'policy'=>count($chain)===1?$chain[0]['policy']:null,'input_count'=>count($native),'output_count'=>count($final),
            'removed'=>$removed,'stages'=>$stages,'identity_kind'=>$kind,'baseline'=>$kind==='destination_terms'?'PROVIDER_FILTER_ENTRY':'NATIVE_WP_QUERY_PAGE','certifies_result_universe'=>false,'certifies_pagination'=>false];
    }

    public static function query_finished($items,$query) {
        if(is_object($query)&&self::$query_results!==null){
            $previous=self::$query_results[$query]??[];
            // Never turn an observation of an arbitrary query into a known execution.
            if(($previous['state']??null)==='PENDING'&&($previous['depth']??0)>0){
                $depth=$previous['depth']-1;
                $state=$depth>0?'PENDING':(!empty($previous['ambiguous'])?'UNRESOLVED':
                    (function_exists('is_wp_error')&&is_wp_error($items)?'QUERY_ERROR':
                        (is_array($items)?($items?'AVAILABLE':'EMPTY'):'UNRESOLVED')));
                if($depth===0&&!$previous['cached']&&in_array($state,['AVAILABLE','EMPTY'],true)&&
                    is_a($query,'Jet_Engine\Query_Builder\Queries\SQL_Query')){
                    // JetEngine can return an empty array after a native SQL error.
                    // Record the error class only; never retain SQL or error text.
                    $error=$query->sql_query_strings['items']['error']??null;
                    if(is_string($error)&&$error!=='')$state='QUERY_ERROR';
                }
                $ids=in_array($state,['AVAILABLE','EMPTY'],true)?self::public_post_result_ids($items):null;
                if($ids&&!$previous['cached']&&$depth===0){
                    $relation=self::relation_selector($query);
                    if($relation!==null)$previous['relation_selector']=$relation;
                }
                $selector=self::selector_observation($previous,$items,$ids);
                $page_delta=self::compare_result_ids(
                    $depth===0&&!$previous['cached']?($previous['native_page_ids']??null):null,$ids);
                $page_delta['certifies_result_universe']=false;
                $page_delta['classifies_authored_filters']=false;
                $policy_observation=$depth===0&&!$previous['cached']?self::qualify_policy_transformation($previous,$ids,in_array($state,['AVAILABLE','EMPTY'],true)?$items:null):null;
                $include_observation=$depth===0?self::qualify_include_scope($previous,$query,in_array($state,['AVAILABLE','EMPTY'],true)?$items:null):null;
                $wp_scope=$depth===0&&!$previous['cached']&&!$previous['ambiguous']?($previous['native_wp_scope']??null):null;
                if($wp_scope!==null){
                    // Keep a mismatch visible, but never qualify a later
                    // provider transformation on the strength of the native page.
                    $wp_scope['provider_binding']=$page_delta['state']==='EXACT_SEQUENCE'?'EXACT_SEQUENCE':'UNRESOLVED';
                }
                $term_ids=$depth===0&&!$previous['cached']&&($query->query_type??null)==='terms'&&
                    in_array($state,['AVAILABLE','EMPTY'],true)?self::destination_render_ids($items):null;
                $term_scope=$depth===0&&!$previous['cached']&&!$previous['ambiguous']?($previous['native_term_scope']??null):null;
                if($term_scope!==null)$term_scope['provider_binding']=$term_ids!==null&&$term_ids===($previous['native_term_ids']??null)?'EXACT_SEQUENCE':'UNRESOLVED';
                unset($previous['native_term_scope'],$previous['native_term_ids']);
                unset($previous['native_wp_scope']);
                unset($previous['include_scope']);
                unset($previous['term_policy_entry']);
                unset($previous['policy_transformation']);
                unset($previous['native_page_ids']);
                unset($previous['relation_selector']);
                unset($previous['wp_selectors']);
                self::$query_results[$query]=array_replace($previous,['state'=>$state,'depth'=>$depth,
                    'count'=>in_array($state,['AVAILABLE','EMPTY'],true)?count($items):null,
                    'public_post_ids'=>$ids,'selector_observation'=>$selector,'native_page_delta'=>$page_delta,'policy_observation'=>$policy_observation,'include_scope_observation'=>$include_observation,'native_wp_scope_observation'=>$wp_scope,'native_term_scope_observation'=>$term_scope,'destination_term_ids'=>$term_ids]);
            }
        }
        return $items; // never alter the provider's result
    }

    /** Bind semantic evidence to the exact public post sequence entering the loop. */
    public static function semantic_loop_matches(object $query,int $sequence,$items):bool {
        $row=self::$query_results!==null?(self::$query_results[$query]??null):null;
        if(!is_array($row)||($row['sequence']??null)!==$sequence||($row['depth']??null)!==0||
            !in_array($row['state']??null,['AVAILABLE','EMPTY'],true))return false;
        $ids=self::public_post_result_ids($items);
        return $ids!==null&&$ids===($row['public_post_ids']??null);
    }

    /** Bind both native taxonomy identity and the public rendered term ID. */
    private static function destination_render_ids($items):?array {
        if(self::destination_term_ids($items)===null||!function_exists('is_taxonomy_viewable')||!is_taxonomy_viewable('destinations'))return null;
        $ids=[];
        foreach($items as $item){
            if(!is_int($item->term_id??null)||$item->term_id<1)return null;
            $ids[]=$item->term_taxonomy_id.':'.$item->term_id;
        }
        return $ids;
    }

    public static function term_policy_loop_matches(object $query,int $sequence,$items):bool {
        $row=self::$query_results!==null?(self::$query_results[$query]??null):null;
        if(!is_array($row)||($row['sequence']??null)!==$sequence||($row['depth']??null)!==0||
            !in_array($row['state']??null,['AVAILABLE','EMPTY'],true)||($query->query_type??null)!=='terms'||
            !function_exists('is_taxonomy_viewable')||!is_taxonomy_viewable('destinations'))return false;
        $ids=self::destination_render_ids($items);
        return $ids!==null&&$ids===($row['destination_term_ids']??null);
    }

    /** Request-local observation; never infer association from ID or timing. */
    public static function listing_query_bound($query,$settings,$render):void {
        if(self::$listing_queries===null||!is_object($query)||!is_object($render))return;
        $id=filter_var($query->id??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false){self::discard_listing_observation($render);return;}
        $old=self::$listing_queries[$render]??[];
        if(self::$wp_preflight!==null){
            $sequence=self::query_execution_sequence($query)??0;
            $prior=self::$wp_preflight[$query]??null;
            self::$wp_preflight[$query]=['sequence'=>$sequence,'observations'=>is_array($prior)&&$prior['sequence']===$sequence?2:0,'wp_selectors'=>null];
        }
        self::$listing_queries[$render]=[
            'ordinal'=>($old['ordinal']??0)+1,'query'=>$query,'query_id'=>$id,
            'start_sequence'=>self::query_execution_sequence($query)??0,
            'state'=>in_array($old['state']??null,['PENDING','AMBIGUOUS'],true)?'AMBIGUOUS':'PENDING',
        ];
    }

    public static function listing_query_consumed($items,$settings,$render,bool $native_fragment=false) {
        if(self::$listing_queries===null||!is_object($render)||!isset(self::$listing_queries[$render]))return $items;
        $row=self::$listing_queries[$render];
        if($row['state']!=='PENDING'){
            $row['state']='UNRESOLVED';self::$listing_queries[$render]=$row;return $items;
        }
        $query=$row['query'];$execution=self::$query_results[$query]??[];
        $sequence=$execution['sequence']??null;
        $count=is_array($items)?count($items):null;
        $request=$render->query_vars['request']??[];
        $request_id=filter_var($request['query_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $listing_id=filter_var($render->listing_query_id??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        // The validated direct load-more handler bypasses render(), which
        // normally sets listing_query_id. Accept only the exact native
        // custom-query settings supplied to this consumer in that path.
        if($native_fragment&&($render->listing_query_id??null)===null&&
            in_array($settings['custom_query']??null,['yes',true,1,'1'],true)){
            $listing_id=filter_var($settings['custom_query_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        }
        // Pagination/helpers may execute the same object more than once.
        // Such evidence is ambiguous; even equal counts cannot identify it.
        if($sequence!==$row['start_sequence']+1||
            !in_array($execution['state']??null,['AVAILABLE','EMPTY'],true)||$count===null||
            $request_id!==$row['query_id']||$listing_id!==$row['query_id']){
            $row['state']='UNRESOLVED';
        }else{
            $row['state']='COUNT_OBSERVED';$row['sequence']=$sequence;$row['count']=$count;
            $row['query_count']=$execution['count'];
            // Snapshot native pagination before the AJAX handler can overwrite the renderer page.
            $row['native_page']=filter_var($render->query_vars['page']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]])?:null;
            $pages=filter_var($render->query_vars['pages']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
            $row['native_pages']=$pages!==false&&($pages>0||$count===0)?$pages:null;
            $row['result_identity']=self::compare_result_ids($execution['public_post_ids']??null,self::public_post_result_ids($items));
            $row['selector_observation']=$execution['selector_observation']??null;
            $row['native_page_delta']=$execution['native_page_delta']??null;
            $row['policy_observation']=$execution['policy_observation']??null;
            $row['native_wp_scope_observation']=$row['result_identity']['state']==='EXACT_SEQUENCE'?($execution['native_wp_scope_observation']??null):null;
            $row['term_result_identity']=self::compare_result_ids($execution['destination_term_ids']??null,
                ($query->query_type??null)==='terms'?self::destination_render_ids($items):null);
            $row['native_term_scope_observation']=$row['term_result_identity']['state']==='EXACT_SEQUENCE'?($execution['native_term_scope_observation']??null):null;
            $row['term_policy_observation']=$row['term_result_identity']['state']==='EXACT_SEQUENCE'?($execution['policy_observation']??null):null;
            $row['term_include_scope_observation']=$row['term_result_identity']['state']==='EXACT_SEQUENCE'?($execution['include_scope_observation']??null):null;

        }
        self::$listing_queries[$render]=$row;
        return $items;
    }

    /** Request-local native object for provider identity resolution only. */
    public static function listing_query_instance(object $render,int $ordinal):?object {
        $receipt=self::listing_query_observation($render,$ordinal);
        if(($receipt['state']??null)!=='COUNT_OBSERVED')return null;
        return self::$listing_queries[$render]['query'];
    }

    public static function discard_listing_observation(object $render):void {
        // Keep the ordinal monotonic even after emitting/invalidating a receipt.
        if(self::$listing_queries!==null&&isset(self::$listing_queries[$render])){
            $row=self::$listing_queries[$render];
            self::$listing_queries[$render]=['ordinal'=>$row['ordinal'],'state'=>'UNRESOLVED'];
        }
    }

    public static function listing_observation_ordinal(object $render):?int {
        return self::$listing_queries!==null?(self::$listing_queries[$render]['ordinal']??null):null;
    }

    /** Exact render instance plus ordinal; count evidence is not DOM or semantic parity. */
    public static function listing_query_observation(object $render,int $ordinal):array {
        $unknown=['state'=>'UNRESOLVED','count'=>null,'certifies_behavior'=>false,'result_identity_verified'=>false];
        $row=self::$listing_queries!==null?(self::$listing_queries[$render]??null):null;
        if(!is_array($row)||$row['ordinal']!==$ordinal||$row['state']!=='COUNT_OBSERVED'||
            self::query_execution_sequence($row['query'])!==$row['sequence'])return $unknown;
        return ['state'=>'COUNT_OBSERVED','count'=>$row['count'],'execution_sequence'=>$row['sequence'],
            'render_ordinal'=>$ordinal,'query_id'=>$row['query_id'],'query_count'=>$row['query_count'],
            'native_page'=>$row['native_page']??null,'native_pages'=>$row['native_pages']??null,
            'count_matches'=>$row['count']===$row['query_count'],'certifies_behavior'=>false,
            'result_identity_verified'=>false,'native_result_identity'=>$row['result_identity']??self::compare_result_ids(null,null),
            'selector_observation'=>$row['selector_observation']??null,'native_page_delta'=>$row['native_page_delta']??null,'policy_observation'=>$row['policy_observation']??null,'native_wp_scope_observation'=>$row['native_wp_scope_observation']??null,
            'term_result_identity'=>$row['term_result_identity']??self::compare_result_ids(null,null),
            'native_term_scope_observation'=>$row['native_term_scope_observation']??null,'term_policy_observation'=>$row['term_policy_observation']??null,'term_include_scope_observation'=>$row['term_include_scope_observation']??null];
    }

    /** Callers capture this token at the exact native execution they consume.
     * A later execution of the same query object cannot verify an earlier one. */
    public static function query_execution_sequence(object $query): ?int {
        return self::$query_results!==null?(self::$query_results[$query]['sequence']??null):null;
    }

    /** Only a request-local completed execution, not a query definition or cached global. */
    public static function query_observation(object $query): ?array {
        $row=self::$query_results!==null?(self::$query_results[$query]??null):null;
        return is_array($row)&&($row['depth']??null)===0?array_intersect_key($row,array_flip(['state','count','cached','sequence','selector_observation','native_page_delta','policy_observation','include_scope_observation','native_wp_scope_observation','native_term_scope_observation'])):null;
    }

    public static function query_data(array $component,array $context): array {
        $base=self::base($component,$context,'jetengine_native_query_items');
        $binding=$component['binding']??null;
        $id=is_array($binding)?($binding['query_id']??null):null;
        $manager_class='Jet_Engine\\Query_Builder\\Manager';
        if(!self::positive_id($id)||!class_exists($manager_class,false)||!self::actual_context($context))
            return self::state($base,'UNRESOLVED');
        try {
            $manager=$manager_class::instance();
            if(!did_action('jet-engine/query-builder/after-queries-setup')||!is_callable([$manager,'get_query_by_id']))
                return self::state($base,'UNRESOLVED');
            $registered=$manager->get_query_by_id($id);
            if(!$registered)return self::state($base,'REFERENCE_BROKEN');
            $query=$binding['runtime_instance']??null;
            if(!is_object($query)||($query!==$registered&&(int)($query->id??0)!==$id)||self::$query_results===null||
                !isset(self::$query_results[$query]))return self::state($base,'UNRESOLVED');
            $observed=self::$query_results[$query];
            if(($binding['execution_sequence']??null)!==$observed['sequence'])return self::state($base,'UNRESOLVED');
            return self::state($base,$observed['state'],$observed['count'])+['cached'=>$observed['cached'],'execution_sequence'=>$observed['sequence'],'selector_observation'=>$observed['selector_observation']??null,'native_page_delta'=>$observed['native_page_delta']??null,'policy_observation'=>$observed['policy_observation']??null,'native_wp_scope_observation'=>$observed['native_wp_scope_observation']??null];
        }catch(Throwable $e){return self::state($base,'UNRESOLVED');}
    }

    public static function relation_data(array $component,array $context): array {
        $base=self::base($component,$context,'jetengine_native_relations');
        $binding=$component['binding']??null;
        if(!is_array($binding)||!self::actual_context($context)||!function_exists('jet_engine'))
            return self::state($base,'UNRESOLVED');
        $id=$binding['relation_id']??null;$object=$binding['object_id']??null;$direction=$binding['direction']??null;
        if(!self::positive_id($id)||!self::positive_id($object)||!in_array($direction,['parents','children'],true))
            return self::state($base,'UNRESOLVED');
        try {
            $manager=jet_engine()->relations??null;
            if(!$manager||!is_callable([$manager,'get_active_relations']))return self::state($base,'UNRESOLVED');
            $relation=$manager->get_active_relations($id);
            if(!$relation){
                // An inactive definition is not the same as a missing definition.
                $data=$manager->data??null;
                if(!$data||!is_callable([$data,'get_raw']))return self::state($base,'UNRESOLVED');
                $definitions=$data->get_raw();
                global $wpdb;
                if(!empty($wpdb->last_error)||!is_array($definitions))return self::state($base,'UNRESOLVED');
                foreach($definitions as $definition){
                    if(!is_array($definition)||!isset($definition['id']))return self::state($base,'UNRESOLVED');
                    if((string)$definition['id']===(string)$id)return self::state($base,'UNRESOLVED');
                }
                return self::state($base,'RELATION_MISSING');
            }
            $method=$direction==='parents'?'get_parents':'get_children';
            if(!is_callable([$relation,$method]))return self::state($base,'UNRESOLVED');
            $ids=$relation->$method($object,'ids');
            global $wpdb;
            if(!empty($wpdb->last_error)||!is_array($ids))return self::state($base,'UNRESOLVED');
            foreach($ids as $related)if((!is_int($related)&&!is_string($related))||
                !preg_match('/^[1-9][0-9]*$/D',(string)$related))return self::state($base,'UNRESOLVED');
            return self::state($base,$ids?'AVAILABLE':'RELATION_EMPTY',count($ids));
        }catch(Throwable $e){return self::state($base,'UNRESOLVED');}
    }

    /** Verify ancestry through native child objects, never matching IDs alone.
     * A listing can instantiate the same template/element ID repeatedly.
     * The supplied path is root-to-target and belongs to this request. */
    /**
     * Read exact, authored panel predicates through Elementor and JetEngine.
     * No query is executed merely to fill an unknown observation. In particular
     * an unobserved query or missing operand cannot be interpreted as empty.
     */
    public static function nested_tabs_projection(array $node,array $context,array $instances,array $query_bindings=[]): array {
        $unknown=['state'=>'unresolved','node'=>$node];
        if(!self::actual_context($context)||($node['widgetType']??null)!=='nested-tabs'||
            !is_array($node['elements']??null)||!$node['elements'])return $unknown;
        $manager_class='Jet_Engine\Query_Builder\Manager';
        $gates=[];
        try {
            foreach($node['elements'] as $panel){
                $id=$panel['id']??null;$instance=is_string($id)?($instances[$id]??null):null;
                if(!is_string($id)||$id===''||isset($gates[$id])||!is_object($instance)||
                    !is_callable([$instance,'get_id'])||$instance->get_id()!==$id||
                    !is_callable([$instance,'get_settings'])||!is_callable([$instance,'get_settings_for_display']))return $unknown;
                $raw=$panel['settings']??null;$saved=$instance->get_settings();
                $display=$instance->get_settings_for_display();
                if(!is_array($raw)||!is_array($saved)||!is_array($display)||
                    !filter_var($raw['jedv_enabled']??false,FILTER_VALIDATE_BOOLEAN)||
                    !filter_var($saved['jedv_enabled']??false,FILTER_VALIDATE_BOOLEAN))return $unknown;
                // Only exact explicit panel conditions participate, not inferred
                // conditions from a parent, title, or another render instance.
                $rules=$raw['jedv_conditions']??null;$resolved=$display['jedv_conditions']??null;
                if(!is_array($rules)||!array_is_list($rules)||!$rules||
                    !is_array($resolved)||count($rules)!==count($resolved)||
                    ($saved['jedv_conditions']??null)!==$rules)return $unknown;
                foreach($rules as $i=>$rule){
                    $r=$resolved[$i]??null;$type=$rule['jedv_condition']??null;
                    if(!is_array($rule)||!is_array($r)||!is_string($type)||
                        ($r['jedv_condition']??null)!==$type)return $unknown;
                    if(in_array($type,['query-has-items','query-has-not-items'],true)){
                        $qid=filter_var($rule['query_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                        if($qid===false||isset($rule['__dynamic__']['query_id'])||
                            (string)($r['query_id']??'')!==(string)$qid||!class_exists($manager_class,false))return $unknown;
                        $query=$manager_class::instance()->get_query_by_id($qid);
                        if(!is_object($query))return $unknown;
                        // A single explicit query predicate can use an exact
                        // execution supplied by the owning render path.
                        if(count($rules)!==1)return $unknown;
                        $mode=$raw['jedv_type']??'show';
                        if(!in_array($mode,['show','hide'],true)||($saved['jedv_type']??'show')!==$mode||
                            isset($raw['__dynamic__']['jedv_type']))return $unknown;
                        $gate=self::observed_query_panel_gate($instance,$query,$qid,$type,$mode,$context,$query_bindings[$id]??null);
                        if($gate===null)return $unknown;
                        $gates[$id]=$gate;
                        continue 2;
                    }
                    // Native option existence can be evaluated on the real
                    // Elementor instance. Other condition families are not yet
                    // admitted to automatic structural projection.
                    if(!in_array($type,['exists','not-exists'],true)||
                        !array_key_exists('jedv_field',$r)||
                        (!isset($rule['__dynamic__']['jedv_field'])&&empty($rule['jedv_field'])))return $unknown;
                    if(isset($rule['__dynamic__']['jedv_field'])&&
                        !self::registered_option_predicate($rule['__dynamic__']['jedv_field']))return $unknown;
                }
                $component=['component_key'=>$id,'binding'=>['element_instance'=>$instance,'evaluate_native'=>true]];
                $decision=self::dynamic_visibility($component,$context);
                if(($decision['gate_complete']??false)!==true||!in_array($decision['visibility_gate']??null,['allow','deny'],true))return $unknown;
                $gates[$id]=$decision['visibility_gate'];
            }
            if(count($instances)!==count($gates))return $unknown;
            return MAD4B_SCP_Presentation_Runtime_Behavior::project_nested_tabs($node,$gates);
        }catch(Throwable $e){return $unknown;}
    }



    /** An owner-bound, completed native query execution is necessary; no
     * additional query is dispatched and no global result cache is consulted. */
    private static function observed_query_panel_gate(object $panel,object $query,int $id,string $condition,string $mode,array $context,$binding): ?string {
        $module='Jet_Engine\Modules\Dynamic_Visibility\Module';
        $checker='Jet_Engine\Modules\Dynamic_Visibility\Condition_Checker';
        if(!is_array($binding)||($binding['panel_instance']??null)!==$panel||
            ($binding['runtime_instance']??null)!==$query||($binding['query_id']??null)!==$id||
            !is_string($context['context_digest']??null)||$context['context_digest']===''||
            ($binding['context_digest']??null)!==$context['context_digest']||
            !is_int($binding['execution_sequence']??null)||!class_exists($module,false)||!class_exists($checker,false))return null;
        $registry=$module::instance()->conditions??null;
        if(!$registry||!is_callable([$registry,'get_condition'])||!$registry->get_condition($condition)||
            (new $checker)->prevent_check())return null;
        $decision=self::query_data(['component_key'=>$panel->get_id(),'binding'=>$binding],$context);
        $state=$decision['data_state']??null;$count=$decision['count']??null;
        if(($decision['data_complete']??false)!==true||!is_int($count)||$count<0||
            !in_array($state,['AVAILABLE','EMPTY'],true)||($state==='EMPTY')!==($count===0))return null;
        // Matches native Has_Items / Has_Not_Items for a single predicate.
        $allowed=$count>0;
        if($condition==='query-has-not-items')$allowed=!$allowed;
        if($mode==='hide')$allowed=!$allowed;
        return $allowed?'allow':'deny';
    }

    /** An unregistered dynamic option is not a known empty value. */
    private static function registered_option_predicate($raw): bool {
        if(!is_string($raw)||!function_exists('shortcode_parse_atts')||!function_exists('jet_engine')||
            !preg_match('/^\[elementor-tag\s+([^\]]+)\]$/D',$raw,$m))return false;
        $attrs=shortcode_parse_atts($m[1]);
        if(!is_array($attrs)||($attrs['name']??null)!=='jet-options-page'||!is_string($attrs['settings']??null))return false;
        $tag_class='Elementor\Plugin';
        if(!class_exists($tag_class,false))return false;
        $manager=$tag_class::$instance->dynamic_tags??null;
        if(!$manager||!is_callable([$manager,'get_tags'])||!isset($manager->get_tags()['jet-options-page']))return false;
        $settings=json_decode(rawurldecode($attrs['settings']),true);
        $field=is_array($settings)?($settings['option_field']??null):null;
        if(!is_string($field)||substr_count($field,'::')!==1)return false;
        [$slug,$key]=explode('::',$field,2);
        if($slug===''||$key==='')return false;
        $pages=jet_engine()->options_pages->registered_pages??null;
        $page=is_array($pages)?($pages[$slug]??null):null;
        return is_object($page)&&is_callable([$page,'get_field_type_by_name'])&&
            $page->get_field_type_by_name($key)==='text';
    }

    /** Explicit audit of the native checker, using the real element and its
     * native display settings. Never reconstruct the provider's boolean logic. */
    public static function dynamic_visibility(array $component,array $context): array {
        $base=self::base($component,$context,'jetengine_native_condition_checker')+['gate_complete'=>false];
        $binding=$component['binding']??null;
        $module_class='Jet_Engine\\Modules\\Dynamic_Visibility\\Module';
        $checker_class='Jet_Engine\\Modules\\Dynamic_Visibility\\Condition_Checker';
        if(!self::actual_context($context)||!is_array($binding)||($binding['evaluate_native']??null)!==true||
            !class_exists($module_class,false)||!class_exists($checker_class,false))return $base;
        $element=$binding['element_instance']??null;
        if(!is_object($element)||!is_callable([$element,'get_settings'])||!is_callable([$element,'get_settings_for_display']))return $base;
        try {
            $settings=$element->get_settings();$display=$element->get_settings_for_display();
            if(!is_array($settings)||!is_array($display))return $base;
            $enabled=filter_var($settings['jedv_enabled']??false,FILTER_VALIDATE_BOOLEAN);
            $checker=new $checker_class;
            if($checker->prevent_check())return $base;
            if($enabled){
                $rules=$display['jedv_conditions']??null;
                $registry=$module_class::instance()->conditions??null;
                if(!is_array($rules)||!$rules||!$registry||!is_callable([$registry,'get_condition']))return $base;
                foreach($rules as $rule)
                    if(!is_array($rule)||!is_string($rule['jedv_condition']??null)||!$registry->get_condition($rule['jedv_condition']))return $base;
            }
            $visible=$checker->check_cond($settings,$display);
            if(!is_bool($visible))return $base;
            return array_replace($base,['gate_complete'=>true,'visibility_gate'=>$visible?'allow':'deny',
                'visibility_reason'=>$visible?null:'dynamic_visibility']);
        }catch(Throwable $e){return $base;}
    }
}
