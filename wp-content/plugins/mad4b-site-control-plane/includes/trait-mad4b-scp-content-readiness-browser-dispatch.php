<?php
/** Content Readiness browser dispatch; original facade methods preserved. */
defined('ABSPATH') || exit;
trait MAD4B_SCP_Content_Readiness_Browser_Dispatch_Trait {
    /** Dispatch progress is scheduling metadata, not browser evidence. */
    public static function repair_dispatch_cursor(array $input,array $item,array $impact):?array {
        $keys=['key','generation','scope_digest','viewport_digest','page','viewport','page_index','expected_revision'];
        if(array_diff(array_keys($input),$keys)||count($input)!==count($keys)||
            ($input['key']??null)!==hash('sha256','native_index_repaired|0')||
            ($item['reason']??null)!=='native_index_repaired'||($item['origin_pending']??null)!==false||
            !is_string($input['generation']??null)||$input['generation']!==($item['generation']??null)||
            !is_string($input['scope_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['scope_digest'])||
            ($impact['scope_digest']??null)!==$input['scope_digest']||
            !is_int($input['page_index']??null)||$input['page_index']<0||
            !is_int($impact['cursor']??null)||!is_int($impact['total']??null)||$input['page_index']>=$impact['total']||
            !is_int($input['expected_revision']??null)||$input['expected_revision']<0)return null;
        $offset=$input['page_index']-$impact['cursor'];
        if($offset<0||!is_string($input['page']??null)||($impact['pages'][$offset]??null)!==$input['page'])return null;
        $plan=$impact['viewport_plan']??[];
        if(($plan['complete']??null)!==true||($input['viewport_digest']??null)!==($plan['digest']??null)||
            !is_array($input['viewport']??null))return null;
        $view=array_search($input['viewport'],$plan['viewports'],true);
        if($view===false)return null;
        $revision=$item['dispatch_cursor']['revision']??0;
        if(!is_int($revision)||$revision!==$input['expected_revision']||$revision>=PHP_INT_MAX-1)return null;
        return ['contract'=>'mad4b.repair-dispatch-cursor.v1','revision'=>$revision+1,
            'scope_digest'=>$input['scope_digest'],'viewport_digest'=>$plan['digest'],
            'page_index'=>$input['page_index'],'viewport_index'=>$view,'recorded_at'=>gmdate('c')];
    }

    public static function repair_lease_policy():array {
        $raw=get_option(self::POLICY,[]);
        $raw=is_array($raw)?($raw['index_cache_recovery']??[]):[];
        $raw=is_array($raw)?$raw:[];
        $seconds=$raw['browser_lease_seconds']??900;
        if(!is_int($seconds)||$seconds<60||$seconds>900)$seconds=900;
        $heartbeat=$raw['browser_heartbeat_seconds']??30;
        if(!is_int($heartbeat)||$heartbeat<10||$heartbeat>300)$heartbeat=30;
        return ['lease_seconds'=>$seconds,'heartbeat_seconds'=>min($heartbeat,intdiv($seconds,3))];
    }

    public static function record_repair_dispatch(array $input):array {
        $denied=['contract'=>'mad4b.repair-dispatch-cursor.v1','persisted'=>false,'certifies_behavior'=>false];
        if(!current_user_can('manage_options')||!is_int($input['page_index']??null)||$input['page_index']<0)return $denied;
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return $denied;
        try{
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);$key=hash('sha256','native_index_repaired|0');
            $item=$queue[$key]??null;
            if(!is_array($item)||($item['generation']??null)!==($input['generation']??null)||($item['origin_pending']??null)!==false)return $denied;
            $impact=self::browser_impact_candidates(0,intdiv($input['page_index'],250)*250,250);
            if(self::repair_lease_active($item,time()))return $denied+['state'=>'lease_busy'];
            $cursor=self::repair_dispatch_cursor($input,$item,$impact);
            if($cursor===null)return $denied;
            $token=bin2hex(random_bytes(32));
            $now=time();$policy=self::repair_lease_policy();$expires=$now+$policy['lease_seconds'];
            $queue[$key]['dispatch_cursor']=$cursor;
            $queue[$key]['dispatch_lease']=['revision'=>$cursor['revision'],'token_sha256'=>hash('sha256',$token),
                'expires_at'=>$expires,'page_sha256'=>hash('sha256',$input['page']),
                'device'=>MAD4B_SCP_Browser_Context_Coverage::device($input['viewport']),
                'scope_digest'=>$cursor['scope_digest'],'viewport_digest'=>$cursor['viewport_digest']];
            update_option(self::BROWSER_QUEUE,$queue,false);
            if((array)get_option(self::BROWSER_QUEUE,[])!==$queue)return $denied;
            return array_replace($denied,['persisted'=>true,'cursor'=>$cursor,
                'lease'=>['contract'=>'mad4b.repair-dispatch-lease.v1','token'=>$token,'expires_at'=>$expires,'server_now'=>$now,'heartbeat_seconds'=>$policy['heartbeat_seconds']]]);
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }

    public static function repair_lease_active(array $item,int $now):bool {
        $lease=$item['dispatch_lease']??null;
        return is_array($lease)&&is_int($lease['expires_at']??null)&&$lease['expires_at']>$now;
    }
    private static function repair_lease_identity(array $input,array $item,int $now):bool {
        $lease=$item['dispatch_lease']??[];
        return self::repair_lease_active($item,$now)&&($item['origin_pending']??null)===false&&
            ($input['generation']??null)===($item['generation']??null)&&
            is_int($input['dispatch_revision']??null)&&$input['dispatch_revision']===($lease['revision']??null)&&
            is_string($input['dispatch_token']??null)&&preg_match('/^[a-f0-9]{64}$/D',$input['dispatch_token'])&&
            is_string($lease['token_sha256']??null)&&hash_equals($lease['token_sha256'],hash('sha256',$input['dispatch_token']));
    }
    public static function repair_lease_receipt_matches(array $input,array $item,int $now):bool {
        if(!self::repair_lease_identity($input,$item,$now))return false;
        $lease=$item['dispatch_lease'];
        $view=$input['viewport']??null;
        return is_string($input['page']??null)&&hash_equals($lease['page_sha256'],hash('sha256',$input['page']))&&
            is_array($view)&&is_int($view['width']??null)&&is_int($view['height']??null)&&
            MAD4B_SCP_Browser_Context_Coverage::device($view)===$lease['device']&&
            ($input['scope_digest']??null)===$lease['scope_digest']&&($input['viewport_digest']??null)===$lease['viewport_digest'];
    }
    public static function renew_repair_dispatch(array $input):array {
        $result=['contract'=>'mad4b.repair-dispatch-lease.v1','renewed'=>false,'certifies_behavior'=>false];
        if(!current_user_can('manage_options')||array_diff(array_keys($input),['generation','dispatch_revision','dispatch_token']))return $result;
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return $result;
        try{
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);$key=hash('sha256','native_index_repaired|0');$item=$queue[$key]??null;
            $now=time();
            if(!is_array($item)||!self::repair_lease_identity($input,$item,$now))return $result;
            $policy=self::repair_lease_policy();
            $expires=$now+$policy['lease_seconds'];
            $queue[$key]['dispatch_lease']['expires_at']=$expires;
            update_option(self::BROWSER_QUEUE,$queue,false);
            if((array)get_option(self::BROWSER_QUEUE,[])!==$queue)return $result;
            return array_replace($result,['renewed'=>true,'revision'=>$input['dispatch_revision'],
                'server_now'=>$now,'expires_at'=>$expires,'heartbeat_seconds'=>$policy['heartbeat_seconds']]);
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }

    public static function release_repair_dispatch(array $input):array {
        $result=['contract'=>'mad4b.repair-dispatch-lease.v1','released'=>false,'certifies_behavior'=>false];
        if(!current_user_can('manage_options')||array_diff(array_keys($input),['generation','dispatch_revision','dispatch_token']))return $result;
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return $result;
        try{
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);$key=hash('sha256','native_index_repaired|0');$item=$queue[$key]??null;
            if(!is_array($item)||!self::repair_lease_identity($input,$item,time()))return $result;
            unset($queue[$key]['dispatch_lease']);update_option(self::BROWSER_QUEUE,$queue,false);
            $result['released']=(array)get_option(self::BROWSER_QUEUE,[])===$queue;
            return $result;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }

    public static function browser_queue_status() {
        $plan=MAD4B_SCP_Browser_Context_Coverage::native_plan();
        $requests=(array)get_option(self::BROWSER_QUEUE,[]);
        foreach($requests as &$item){
            if(isset($item['dispatch_lease']))unset($item['dispatch_lease']['token_sha256']);
            if(($item['reason']??'')==='public_content_changed'&&get_post_status((int)$item['object_id'])==='publish'){
                $item['page']=MAD4B_SCP_Locale_Experience_Alerts::browser_public_post_permalink((int)$item['object_id']);
                if(is_string($item['page'])&&$item['page']!=='')$item['page_scope_digest']=MAD4B_SCP_Browser_Context_Coverage::page_scope($item['page'],$plan);
            }
        }unset($item);
        // One graph scan for the queue; no graph is needed on ordinary page events.
        $roots=[];
        foreach($requests as $item)foreach((array)($item['resource_roots']??[]) as $root)
            if(is_string($root))$roots[$root]=true;
        if($roots&&current_user_can('manage_options')&&class_exists('MAD4B_SCP_Resource_Dependencies')){
            try {
                $graph=MAD4B_SCP_Resource_Dependencies::inspect_resource_roots(array_keys($roots));
                if(is_array($graph)&&is_array($graph['roots']??null)){
                    $languages=self::browser_active_languages();
                    if(!is_array($languages))$languages=[];
                    foreach($requests as &$item){
                        if(empty($item['resource_roots']))continue;
                        $item+=self::browser_resource_priority((array)$item['resource_roots'],$graph['roots'],$languages);
                    }
                    unset($item);
                }
            }catch(\Throwable $error){
                // Priority discovery failure must not suppress normal coverage.
            }
        }
        return ['contract'=>'mad4b.browser-recheck-queue.v1','repair_dispatch_contract'=>'mad4b.repair-dispatch-cursor.v1','repair_lease_contract'=>'mad4b.repair-dispatch-lease.v1','repair_heartbeat_contract'=>'mad4b.repair-dispatch-lease.v1','trusted_origins'=>MAD4B_SCP_Locale_Experience_Alerts::trusted_browser_origins(),'viewport_plan'=>$plan,'requests'=>$requests];
    }
}
