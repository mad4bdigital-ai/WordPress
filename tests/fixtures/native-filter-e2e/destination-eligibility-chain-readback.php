<?php
/** Isolated native owner integration; synthetic provider definition. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
require_once ABSPATH.'observer/company-top-cities-eligibility.php';
require_once ABSPATH.'observer/mad4b-destination-demand-rank-v1.php';
if(!post_type_exists('tours-and-activities'))register_post_type('tours-and-activities',['public'=>true]);
if(!taxonomy_exists('destinations'))register_taxonomy('destinations',['tours-and-activities'],['public'=>true,'hierarchical'=>true]);
$tag='fixture-eligibility-'.bin2hex(random_bytes(6));$terms=[];$posts=[];$image=null;$previous_wp_query=$GLOBALS['wp_query'];
try{
    foreach(['country','a','b','c','child'] as $label){
        $parent=$label==='country'?0:($label==='child'?$terms['a']:$terms['country']);
        $r=wp_insert_term($tag.'-'.$label,'destinations',['parent'=>$parent]);
        if(is_wp_error($r))throw new RuntimeException('fixture term creation');
        $id=$terms[$label]=(int)$r['term_id'];
        foreach(['is_public'=>'1','destination_public_status'=>'1','is_featured'=>'1','featured_image'=>'1','destination_type'=>$label==='country'?'country':($label==='child'?'place_attraction':'city')] as $key=>$value)update_term_meta($id,$key,$value);
    }
    foreach(['child','b','b'] as $i=>$label){
        $id=wp_insert_post(['post_type'=>'tours-and-activities','post_status'=>'publish','post_title'=>$tag.'-'.$i],true);
        if(is_wp_error($id)||!$id)throw new RuntimeException('fixture tour creation');
        $posts[]=$id;
        if(is_wp_error(wp_set_object_terms($id,[$terms[$label]],'destinations')))throw new RuntimeException('fixture association');
    }
    $ids=[$terms['a'],$terms['b'],$terms['c']];
    $items=get_terms(['taxonomy'=>'destinations','include'=>$ids,'hide_empty'=>false,'orderby'=>'include']);
    if(is_wp_error($items)||array_map(static fn($t)=>(int)$t->term_id,$items)!==$ids)throw new RuntimeException('fixture term order');
    if(!mad4b_homepage_destination_is_eligible($terms['child']))throw new RuntimeException('active hierarchy not resolved');
    update_term_meta($terms['country'],'destination_public_status','0');
    if(mad4b_homepage_destination_is_eligible($terms['child']))throw new RuntimeException('inactive ancestor accepted');
    update_term_meta($terms['country'],'destination_public_status','1');
    $a=MAD4B_SCP_Native_Presentation_Adapters::class;$a::observe_queries();
    $q=(object)['id'=>288,'query_type'=>'terms','query'=>['taxonomy'=>['destinations'],'orderby'=>'name','meta_query'=>[['key'=>'destination_type','value'=>'city','compare'=>'=']]]];
    $a::query_started($q);
    $result=apply_filters('jet-engine/query-builder/query/items',$items,$q);
    $r=$a::query_observation($q)['policy_observation'];
    if(array_map(static fn($t)=>(int)$t->term_id,$result)!==[$terms['b'],$terms['a']]||
        ($r['state']??null)!=='OWNER_POLICY_MATCH'||$r['input_count']!==3||$r['output_count']!==2||$r['removed']!==1||
        array_column($r['stages'],'policy')!==['destination_featured_tour_eligibility.v1','destination_demand_order.v1'])
        throw new RuntimeException('native chain qualification failed '.json_encode($r));
    echo wp_json_encode(['state'=>$r['state'],'stages'=>$r['stages'],'ancestor_activation_check'=>true,'descendant_tour_eligibility'=>true]).PHP_EOL;
    // Native JetEngine Terms_Query execution with exact current listing object.
    $data=jet_engine()->listings->data;$data->set_current_object(get_post($posts[0]));
    $class='Jet_Engine\\Query_Builder\\Queries\\Terms_Query';
    foreach(['allowed','intersection-empty','outside','start-drift'] as $mode){
        $prior=$mode==='intersection-empty'?[$terms['b']]:[$terms['a'],$terms['b']];
        $query=new $class(['type'=>'terms','query_id'=>'single_tour_city','cache_query'=>false,
            'query'=>['taxonomy'=>['destinations'],'include'=>$prior,'hide_empty'=>false,'fields'=>'all']]);
        $fault=static function($items,$q)use($query,$terms,$mode){
            if($q===$query&&$mode==='outside')$items[]=get_term($terms['b'],'destinations');
            return $items;
        };
        add_filter('jet-engine/query-builder/query/items',$fault,1600,2);
        if($mode==='start-drift'){
            $query->setup_query();$query->final_query['include']=[$terms['b']];
        }
        $result=$query->get_items();
        remove_filter('jet-engine/query-builder/query/items',$fault,1600);
        $scope=$a::query_observation($query)['include_scope_observation'];
        $expected=match($mode){'allowed','intersection-empty'=>'OWNER_SCOPE_MATCH','outside'=>'OWNER_SCOPE_MISMATCH',default=>'UNRESOLVED'};
        if(($scope['state']??null)!==$expected)throw new RuntimeException('include scope '.$mode.' '.json_encode($scope));
        if($mode==='allowed'&&(count($result)!==1||(int)$result[0]->term_id!==$terms['a']))throw new RuntimeException('native ancestor membership');
        if($mode==='intersection-empty'&&count($result)!==0)throw new RuntimeException('empty intersection widened');
        if($mode==='outside'&&$scope['outside_count']!==1)throw new RuntimeException('outside result not detected');
        echo wp_json_encode(['mode'=>$mode,'include_scope'=>$scope]).PHP_EOL;
    }

    // Actual related-destination owner, with a native archive context
    // and a small, valid local image fixture for its image predicate.
    $upload=wp_get_upload_dir();
    $image=$upload['basedir'].'/'.$tag.'.png';
    if(file_put_contents($image,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ZPZkAAAAASUVORK5CYII='))===false)throw new RuntimeException('fixture image failed');
    foreach(['a','b','c'] as $label)update_term_meta($terms[$label],'featured_image',$upload['baseurl'].'/'.$tag.'.png');
    $GLOBALS['wp_query']=new WP_Query(['post_type'=>'tours-and-activities','tax_query'=>[['taxonomy'=>'destinations','field'=>'term_id','terms'=>[$terms['child']]]]]);
    if(!is_tax('destinations')||(int)get_queried_object_id()!==$terms['child'])throw new RuntimeException('fixture archive context');
    $query=new $class(['type'=>'terms','query_id'=>'mad4b-destination-related-same_country--city','cache_query'=>false,
        'query'=>['taxonomy'=>['destinations'],'include'=>[$terms['a'],$terms['b']],'hide_empty'=>false,'fields'=>'all']]);
    $result=$query->get_items();
    $scope=$a::query_observation($query)['include_scope_observation'];
    if(($scope['state']??null)!=='OWNER_SCOPE_MATCH'||$scope['policy']!=='destination_related_scope.v1'||
       count($result)!==1||(int)$result[0]->term_id!==$terms['b'])throw new RuntimeException('related scope '.json_encode($scope));
    echo wp_json_encode(['mode'=>'related-archive','include_scope'=>$scope]).PHP_EOL;
    // Real WordPress get_terms wrapper, observing its actual native object.
    $observed=null;$native=null;
    $capture=static function($items,$tax,$args,$q)use(&$observed,&$native,$a){
        if(($q->query_vars['_mad4b_home_featured_role']??null)==='states_cities'){
            $observed=$a::native_wp_scope_observation($q);$native=$q;
        }
        return $items;
    };
    add_filter('get_terms',$capture,PHP_INT_MAX,4);
    foreach(['allowed','empty','outside','drift'] as $mode){
        $observed=null;$native=null;
        $fault=static function($items,$tax,$args,$q)use($terms,$mode){
            if($mode==='outside'&&($q->query_vars['_mad4b_home_featured_role']??null)==='states_cities')$items[]=get_term($terms['child'],'destinations');
            return $items;
        };
        $drift=static function($q)use($terms,$mode){
            if($mode==='drift'&&($q->query_vars['_mad4b_home_featured_role']??null)==='states_cities')$q->query_vars['include']=[$terms['child']];
        };
        add_filter('get_terms',$fault,1600,4);add_action('pre_get_terms',$drift,32);
        $result=get_terms(['taxonomy'=>'destinations','include'=>$mode==='empty'?[$terms['child']]:[$terms['a'],$terms['b']],
            'hide_empty'=>false,'_mad4b_home_featured_role'=>'states_cities']);
        remove_filter('get_terms',$fault,1600);remove_action('pre_get_terms',$drift,32);
        $expected=match($mode){'allowed','empty'=>'OWNER_SCOPE_MATCH','outside'=>'OWNER_SCOPE_MISMATCH',default=>'UNRESOLVED'};
        if(($observed['state']??null)!==$expected)throw new RuntimeException('native home scope '.$mode.' '.json_encode($observed));
        if($mode==='allowed'&&count($result)!==2)throw new RuntimeException('native allowed count');
        if($mode==='empty'&&count($result)!==0)throw new RuntimeException('native empty scope widened');
        if($mode==='outside'&&$observed['outside_count']!==1)throw new RuntimeException('native outside count');
        echo wp_json_encode(['mode'=>'wp-terms-'.$mode,'scope'=>$observed]).PHP_EOL;
        $a::native_wp_policy_begin($native);
        if($a::native_wp_scope_observation($native)!==null)throw new RuntimeException('stale native receipt');
    }
    remove_filter('get_terms',$capture,PHP_INT_MAX);
    // Native Terms_Query item execution versus its internal pagination census.
    $consumer=MAD4B_SCP_Native_Query_Consumers::class;$consumer::register();
    foreach(['plain','paginated','empty','late-native','late-provider','late-consumer','late-loop'] as $mode){
        $query=new $class(['id'=>997,'type'=>'terms','query_id'=>'mad4b-home-authorized-states-cities','cache_query'=>false,
            'query'=>['taxonomy'=>['destinations'],'include'=>$mode==='empty'?[$terms['child']]:[$terms['a'],$terms['b']],
            'hide_empty'=>false,'fields'=>'all','orderby'=>'include']+($mode==='paginated'?['number_per_page'=>1]:[])]);
        $render=(object)['listing_query_id'=>997,'query_vars'=>['request'=>['query_id'=>997],'page'=>1,'pages'=>1]];
        $a::listing_query_bound($query,[],$render);
        $native_fault=static function($items,$tax,$args,$q)use($mode,$terms){
            if($mode==='late-native'&&($q->query_vars['_mad4b_home_featured_role']??null)==='states_cities'&&count($items)===2)
                return array_reverse($items);
            return $items;
        };
        // This callback is registered AFTER the observer at the same priority.
        add_filter('get_terms',$native_fault,PHP_INT_MAX,4);
        $provider_fault=static function($items,$q)use($mode,$query){
            return $mode==='late-provider'&&$q===$query?array_reverse($items):$items;
        };
        add_filter('jet-engine/query-builder/query/items',$provider_fault,1600,2);
        $items=$query->get_items();
        remove_filter('get_terms',$native_fault,PHP_INT_MAX);remove_filter('jet-engine/query-builder/query/items',$provider_fault,1600);
        $scope=$a::query_observation($query)['native_term_scope_observation'];
        $binding=in_array($mode,['late-native','late-provider'],true)?'UNRESOLVED':'EXACT_SEQUENCE';
        if(($scope['state']??null)!=='OWNER_SCOPE_MATCH'||$scope['provider_binding']!==$binding)throw new RuntimeException('term provider '.$mode.' '.json_encode($scope));
        if($mode==='paginated'&&$scope['returned_count']!==1)throw new RuntimeException('count helper misbound');
        $a::listing_query_consumed($mode==='late-consumer'?array_reverse($items):$items,[],$render);
        $receipt=$a::listing_query_observation($render,$a::listing_observation_ordinal($render));
        $match=$mode!=='late-consumer';
        if(($receipt['term_result_identity']['state']==='EXACT_SEQUENCE')!==$match||
            ($receipt['native_term_scope_observation']['provider_binding']??null)!==($match?$binding:null))throw new RuntimeException('term listing '.$mode);
        if($a::term_policy_loop_matches($query,$receipt['execution_sequence'],$items)!==true)throw new RuntimeException('term loop mismatch');
        $attrs=$consumer::attributes([],[],$render);
        $marked=in_array('data-mad4b-query-term-scope-state="owner_scope_match"',$attrs,true);
        if($marked!==($match&&$binding==='EXACT_SEQUENCE'))throw new RuntimeException('term container marker '.$mode);
        $loop=$mode==='late-loop'?array_reverse($items):$items;
        $consumer::loop_items($loop,[],$render);
        $bound=0;
        foreach($loop as $i=>$item){
            $attr=$consumer::item_attributes([],$item,$i,$render,false);
            if(($attr['data-mad4b-listing-term-policy-bound']??null)==='1')$bound++;
        }
        if($bound!==($marked&&$mode!=='late-loop'?count($items):0))throw new RuntimeException('term loop marker '.$mode);
        $consumer::finish($render);
        echo wp_json_encode(['mode'=>'term-provider-'.$mode,'binding'=>$scope['provider_binding'],'native_count'=>$scope['returned_count'],
            'term_identity'=>$receipt['term_result_identity']['state'],'container_marked'=>$marked,'bound_items'=>$bound]).PHP_EOL;
    }


}finally{
    $GLOBALS['wp_query']=$previous_wp_query;
    if($image!==null&&is_file($image))unlink($image);
    foreach($posts as $id)wp_delete_post($id,true);
    foreach(array_reverse($terms) as $id)wp_delete_term($id,'destinations');
}
