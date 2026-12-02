<?php
/** Positive graph evidence -> existing durable route ledger. No purge in this class. */
defined('ABSPATH')||exit;
final class MAD4B_Query_Definition_Delivery_V1 {
    public static function observed_urls(array $preview,string $origin,callable $safe):array {
        $urls=[];
        if(($preview['contract']??null)!=='mad4b.page-dependency.impact-preview.v1'||!is_array($preview['nodes']??null))return [];
        foreach($preview['nodes'] as $node){
            if(!is_array($node)||($node['node_kind']??null)!=='page')continue;
            $path=$node['page_path']??null;
            if(!is_string($path)||!str_starts_with($path,'/')||str_starts_with($path,'//')||
                str_contains($path,'?')||str_contains($path,'#')||preg_match('/[\x00-\x20\\\\]/',rawurldecode($path))||
                preg_match('~(?:^|/)\.{1,2}(?:/|$)~',rawurldecode($path)))continue;
            $url=rtrim($origin,'/').$path;
            if($safe($url))$urls[$url]=true;
        }
        return array_keys($urls);
    }

    /** Use the complete positive path set rather than the operator preview
     * (which is intentionally limited to 50 graph rows). No negative proof. */
    private static function observed_query_urls(int $id):?array {
        global $wpdb;
        $p=$wpdb->prefix.'mad4b_pd_pages';$e=$wpdb->prefix.'mad4b_pd_edges';
        $rows=$wpdb->get_results($wpdb->prepare("SELECT DISTINCT p.page_path,p.node_kind
            FROM $p p JOIN $e e ON p.page_hash=e.page_hash
            WHERE e.dep_hash=%s AND e.expires_at>UTC_TIMESTAMP()
            AND p.expires_at>UTC_TIMESTAMP() AND p.node_kind='page'
            ORDER BY p.page_path",hash('sha256','query_id:'.$id)),ARRAY_A);
        if(!is_array($rows)||$wpdb->last_error!=='')return null;
        return self::observed_urls(['contract'=>'mad4b.page-dependency.impact-preview.v1','nodes'=>$rows],
            (string)get_option('home'),[MAD4B_Cache_Lifecycle_V1::class,'safe_url']);
    }
    /** Existing route intents are immutable; add newly observed consumers. */
    public static function expand_plan(array $plan,array $intents,array $ledger):?array {
        if(!is_array($plan['routes']??null))return null;
        $new=array_diff_key($intents,$plan['routes']);
        if(!$new)return $plan;
        $extension=self::plan($new,$ledger);
        if($extension===null)return null;
        $plan['routes']+=$extension['routes'];
        return $plan;
    }

    /** Persist the intended revision and its predecessor before queue delivery. */
    public static function plan(array $intents,array $ledger):?array {
        if(!$intents)return null;
        $routes=[];
        foreach($intents as $key=>$row){
            if(!is_array($row)||!is_string($row['revision']??null)||!preg_match('/^[a-f0-9]{24}$/D',$row['revision']))return null;
            $old=$ledger[$key]??null;
            if($old!==null&&(!is_array($old)||!is_string($old['revision']??null)))return null;
            $routes[$key]=['prior_revision'=>$old['revision']??null,'intent'=>$row];
        }
        return ['routes'=>$routes,'coverage_complete'=>false];
    }
    /** Pure CAS transition: never overwrite a newer revision or dispatch twice. */
    public static function stage(array $ledger,array $plan):?array {
        $next=$ledger;
        if(!is_array($plan['routes']??null)||!$plan['routes'])return null;
        foreach($plan['routes'] as $key=>$route){
            $intent=$route['intent']??null;$old=$ledger[$key]??null;
            if(!is_array($intent)||!is_string($intent['revision']??null)||
                !array_key_exists('prior_revision',$route))return null;
            if(($old['revision']??null)===$intent['revision'])continue;
            if(($old['revision']??null)!==$route['prior_revision'])continue;
            // Do not displace a route whose existing delivery is not verified.
            if($old!==null&&($old['state']??null)!=='VERIFIED')continue;
            $next[$key]=$intent;
        }
        return $next===$ledger?null:$next;
    }

    /** Rebase only superseded routes whose replacement has independently
     * verified. Never infer that another mutation covered this query change. */
    public static function recover(array $plan,array $ledger,callable $new_intent):array {
        foreach($plan['routes']??[] as $key=>$route){
            $intent=$route['intent']??null;$old=$ledger[$key]??null;
            if(!is_array($intent)||!is_array($old))continue;
            $revision=$old['revision']??null;
            if(!is_string($revision)||$revision===($intent['revision']??null)||
                $revision===($route['prior_revision']??null))continue;
            if(($old['state']??null)!=='VERIFIED'||($old['proof']['revision_match']??false)!==true||
                ($old['proof']['observed_revision']??null)!==$revision||
                ($old['url']??null)!==($intent['url']??null))continue;
            $replacement=$new_intent($key,$intent);
            if(!is_array($replacement)||($replacement['url']??null)!==($intent['url']??null)||
                !is_string($replacement['revision']??null)||!preg_match('/^[a-f0-9]{24}$/D',$replacement['revision'])||
                $replacement['revision']===$revision||$replacement['revision']===$intent['revision'])continue;
            $plan['routes'][$key]=['prior_revision'=>$revision,'intent'=>$replacement,
                'superseded_revision'=>$intent['revision']];
        }
        return $plan;
    }

    public static function status(array $ledger,array $plan):array {
        $states=[];
        foreach($plan['routes']??[] as $key=>$route){
            $old=$ledger[$key]??null;$intent=$route['intent']??[];
            if(($old['revision']??null)===($intent['revision']??null)&&isset($intent['revision'])){
                $verified=($old['state']??null)==='VERIFIED'&&($old['proof']['revision_match']??false)===true&&
                    ($old['proof']['observed_revision']??null)===$intent['revision'];
                $states[$key]=$verified?'verified_observed_route':'pending_verification';
            }elseif(($old['revision']??null)===($route['prior_revision']??null)){
                $states[$key]='awaiting_stage';
            }else $states[$key]='revision_superseded';
        }
        return ['routes'=>$states,'all_observed_routes_verified'=>count($states)>0&&
            count(array_filter($states,static fn($s)=>$s==='verified_observed_route'))===count($states),
            'coverage_complete'=>false,'invalidation_verified'=>false];
    }
    public static function run():array {
        $unknown=['state'=>'delivery_unavailable','coverage_complete'=>false];
        if(!class_exists('MAD4B_Page_Dependency_Cache',false)||!MAD4B_Page_Dependency_Cache::ready()||
            !class_exists('MAD4B_Query_Definition_Observer_V1',false)||
            MAD4B_Cache_Lifecycle_V1::ledger_connection(false)===null)return $unknown;
        global $wpdb;
        $key=MAD4B_Query_Definition_Observer_V1::OPTION;
        try{
            $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key));
            if($wpdb->last_error!==''||!is_string($raw))return $unknown;
            $state=maybe_unserialize($raw);
            if(!is_array($state)||($state['contract']??null)!==1||!is_array($state['pending']??null))return $unknown;
            add_option(MAD4B_Cache_Lifecycle_V1::OPTION,[],'','no');
            $ledger=MAD4B_Cache_Lifecycle_V1::read_route_ledger();
            if($ledger===null)return $unknown;
            // One new plan per pass; all already staged plans are checked.
            $created=false;$plans=[];
            foreach($state['pending'] as $id=>$pending){
                if(!is_int($id)||$id<1||!is_array($pending))continue;
                // HTML invalidation must follow the observed internal epoch transitions.
                $epoch=$pending['epoch_plan']??null;
                if(!is_array($epoch)||!MAD4B_Query_Definition_Epochs_V1::status($epoch)['complete_observed_nodes'])continue;
                $plan=$pending['route_plan']??null;
                // A plan made by an older release may have verified before epoch delivery.
                if(is_array($plan)&&($pending['route_after_epoch']??false)!==true)$plan=null;
                if(!is_array($plan)&&!$created){
                    $urls=self::observed_query_urls($id);
                    if($urls===null)continue;
                    $plan=self::plan(MAD4B_Cache_Lifecycle_V1::build_route_intents($urls,'query_definition_change'),$ledger);
                    if($plan!==null){$state['pending'][$id]['route_plan']=$plan;$state['pending'][$id]['route_after_epoch']=true;$created=true;}
                }
                if(is_array($plan)){
                    $urls=self::observed_query_urls($id);
                    if($urls!==null){
                        $expanded=self::expand_plan($plan,MAD4B_Cache_Lifecycle_V1::build_route_intents($urls,'query_definition_change'),$ledger);
                        if($expanded!==null&&$expanded!==$plan){
                            $plan=$expanded;$state['pending'][$id]['route_plan']=$plan;$created=true;
                        }
                    }
                    $rebased=self::recover($plan,$ledger,static function($key,$intent){
                        $rows=MAD4B_Cache_Lifecycle_V1::build_route_intents([$intent['url']],'query_definition_change');
                        return $rows[$key]??null;
                    });
                    if($rebased!==$plan){$state['pending'][$id]['route_plan']=$rebased;$created=true;$plan=$rebased;}
                    $plans[$id]=$plan;
                }
            }
            if($created){
                if($wpdb->update($wpdb->options,['option_value'=>maybe_serialize($state)],['option_name'=>$key,'option_value'=>$raw])!==1)
                    return ['state'=>'concurrent_plan_retry','coverage_complete'=>false];
                wp_cache_delete($key,'options');
            }
            foreach($plans as $id=>$plan){
                MAD4B_Cache_Lifecycle_V1::mutate_route_ledger(static fn($rows)=>self::stage($rows,$plan));
            }
            $ledger=MAD4B_Cache_Lifecycle_V1::read_route_ledger();
            if($ledger===null)return $unknown;
            $results=[];
            foreach($plans as $id=>$plan)$results[$id]=self::status($ledger,$plan);
            // Partial reverse graph evidence cannot certify all consumers.
            // Keep the observer's pending record even when known routes verify.
            return ['state'=>'observed_route_delivery','plans'=>count($plans),'queries'=>$results,
                'coverage_complete'=>false,'invalidation_verified'=>false];
        }catch(Throwable $e){return $unknown;}
    }
}
