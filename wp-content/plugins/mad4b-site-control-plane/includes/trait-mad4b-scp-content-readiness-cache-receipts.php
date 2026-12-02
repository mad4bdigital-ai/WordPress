<?php
/** Content Readiness cache receipts; original facade methods preserved. */
defined('ABSPATH') || exit;
trait MAD4B_SCP_Content_Readiness_Cache_Receipts_Trait {
    private static function index_recovery_dependencies(array $deps):?array {
        $set=[];
        foreach($deps as $dep){
            if(!is_string($dep)||strlen($dep)>190||
                !preg_match('/^(?:post|template|listing|query_id):[1-9][0-9]*$|^(?:query_pt|query_taxonomy):[a-z0-9_-]+$|^(?:term|query_tax):[a-z0-9_-]+:[1-9][0-9]*$/D',$dep))return null;
            $set[$dep]=true;
        }
        // Native cache owner uses this bound; no overflow/global purge.
        if(!$set||count($set)>160)return null;
        $keys=array_keys($set);sort($keys,SORT_STRING);return $keys;
    }

    /** Site policy may tune the retry interval; invalid policy values
     * retain conservative defaults. No environment-specific gate. */
    public static function index_cache_retry_policy():array {
        $raw=get_option(self::POLICY,[]);
        $raw=is_array($raw)?($raw['index_cache_recovery']??[]):[];
        $raw=is_array($raw)?$raw:[];
        $int=static fn($key,$default,$min,$max)=>is_int($raw[$key]??null)&&$raw[$key]>=$min&&$raw[$key]<=$max?$raw[$key]:$default;
        $base=$int('base_seconds',30,10,3600);
        $cap=max($base,$int('max_seconds',3600,30,86400));
        return ['base_seconds'=>$base,'max_seconds'=>$cap,'watchdog_seconds'=>$int('watchdog_seconds',300,30,3600)];
    }

    /** A separate native cron event recovers a missing single-event retry.
     * Ordinary public GET requests neither enqueue nor execute recovery. */
    public static function ensure_index_cache_recovery_schedule():bool {
        if(!current_user_can('manage_options')&&!(function_exists('wp_doing_cron')&&wp_doing_cron()))return false;
        $item=((array)get_option(self::BROWSER_QUEUE,[]))[hash('sha256','native_index_repaired|0')]??null;
        if(($item['origin_pending']??null)!==true||!is_string($item['generation']??null)||
            !is_array($item['cache_recovery']??null))return false;
        $policy=self::index_cache_retry_policy();
        $hook='mad4b_native_index_cache_watchdog';
        // Arm watchdog first, so a failed retry schedule remains recoverable.
        $watchdog=wp_next_scheduled($hook,[])!==false||
            wp_schedule_single_event(time()+$policy['watchdog_seconds'],$hook,[],true)===true||
            wp_next_scheduled($hook,[])!==false;
        $retry=self::schedule_index_cache_retry($item['generation']);
        return $watchdog&&$retry;
    }

    public static function index_cache_watchdog():void {
        if(!function_exists('wp_doing_cron')||!wp_doing_cron())return;
        self::ensure_index_cache_recovery_schedule();
    }

    /** Retain a verified post-repair scope in the existing recheck queue.
     * Cron receives only its generation, not arbitrary dependency inputs. */
    public static function schedule_index_cache_retry(string $generation):bool {
        if(!current_user_can('manage_options')&&!(function_exists('wp_doing_cron')&&wp_doing_cron()))return false;
        $item=((array)get_option(self::BROWSER_QUEUE,[]))[hash('sha256','native_index_repaired|0')]??null;
        $recovery=$item['cache_recovery']??null;
        if(($item['generation']??null)!==$generation||($item['origin_pending']??null)!==true||
            !is_array($recovery)||!is_int($recovery['next_retry_at']??null))return false;
        $args=[$generation];
        if(wp_next_scheduled('mad4b_native_index_cache_retry',$args)!==false)return true;
        $scheduled=wp_schedule_single_event(max(time()+1,$recovery['next_retry_at']),'mad4b_native_index_cache_retry',$args,true);
        return $scheduled===true||wp_next_scheduled('mad4b_native_index_cache_retry',$args)!==false;
    }

    public static function retry_index_cache_cron($generation):void {
        if(!is_string($generation)||!function_exists('wp_doing_cron')||!wp_doing_cron())return;
        self::retry_index_cache($generation);
    }

    /** Idempotent with respect to repaired content: only cache invalidation
     * is replayed. The native owner may increment an epoch again. */
    public static function retry_index_cache(string $generation):array {
        $result=['state'=>'NOT_ADMITTED','index_rewritten'=>false,'origin_barrier_recorded'=>false,'retry_scheduled'=>false,'closed'=>false];
        if(!current_user_can('manage_options')&&!(function_exists('wp_doing_cron')&&wp_doing_cron()))return $result;
        global $wpdb;
        $worker='mad4b_index_cache_retry_'.get_current_blog_id();$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$worker))!==1)
            return array_replace($result,['state'=>'BUSY','retry_scheduled'=>self::schedule_index_cache_retry($generation)]);
        try{
            $key=hash('sha256','native_index_repaired|0');
            if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)
                return array_replace($result,['state'=>'QUEUE_BUSY','retry_scheduled'=>self::schedule_index_cache_retry($generation)]);
            try{
                $queue=(array)get_option(self::BROWSER_QUEUE,[]);$item=$queue[$key]??null;$recovery=$item['cache_recovery']??null;
                if(($item['generation']??null)!==$generation||($item['origin_pending']??null)!==true||!is_array($recovery))
                    return array_replace($result,['state'=>'SUPERSEDED_OR_UNAVAILABLE']);
                $deps=self::index_recovery_dependencies((array)($recovery['dependencies']??[]));
                if($deps===null||$deps!==$recovery['dependencies'])return array_replace($result,['state'=>'SCOPE_UNQUALIFIED']);
                if(($recovery['next_retry_at']??PHP_INT_MAX)>time())
                    return array_replace($result,['state'=>'NOT_DUE','retry_scheduled'=>self::schedule_index_cache_retry($generation)]);
                $attempt=min(1000000,(int)($recovery['attempts']??0)+1);
                // Persist the next opportunity before invoking the owner.
                $recovery['attempts']=$attempt;
                $policy=self::index_cache_retry_policy();
                $recovery['next_retry_at']=time()+min($policy['max_seconds'],$policy['base_seconds']*(2**min(16,$attempt-1)));
                $recovery['state']='attempting';
                $queue[$key]['cache_recovery']=$recovery;
                update_option(self::BROWSER_QUEUE,$queue,false);
                if((array)get_option(self::BROWSER_QUEUE,[])!==$queue)return array_replace($result,['state'=>'QUEUE_WRITE_FAILED']);
            }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
            $result['retry_scheduled']=self::ensure_index_cache_recovery_schedule();
            $receipt=[];
            try{
                if(class_exists('MAD4B_Page_Dependency_Cache',false)&&MAD4B_Page_Dependency_Cache::ready())
                    $receipt=MAD4B_Page_Dependency_Cache::invalidate($deps,'native_index_repaired');
            }catch(Throwable $e){}
            $result['cache_receipt']=$receipt;
            $origin=$receipt['origin_purge']??[];
            if(($receipt['contract']??null)==='mad4b.page-dependency.invalidate.v1'&&empty($receipt['status'])&&
                self::record_index_origin_ack($generation,$origin)){
                $result['origin_barrier_recorded']=true;$result['state']='BROWSER_RECHECK_PENDING';
                return $result;
            }
            $result['state']='CACHE_RETRY_PENDING';
            return $result;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$worker));}
    }

    /** Only the exact pending repair generation may accept its full
     * coordinator acknowledgment. The barrier is measured after the reply. */
    public static function record_index_origin_ack(string $generation,array $origin):bool {
        if((!current_user_can('manage_options')&&!(function_exists('wp_doing_cron')&&wp_doing_cron()))||$generation===''||
            ($origin['status']??null)!=='ok'||($origin['generation_acknowledged']??null)!==true||
            !is_int($origin['requested_paths']??null)||$origin['requested_paths']<1||
            ($origin['paths']??null)!==$origin['requested_paths']||($origin['versioned']??null)!==$origin['requested_paths'])return false;
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return false;
        try{
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);$key=hash('sha256','native_index_repaired|0');
            $item=$queue[$key]??null;
            if(!is_array($item)||($item['generation']??null)!==$generation||($item['origin_pending']??null)!==true)return false;
            $item['origin_pending']=false;$item['origin_acknowledged_ms']=(int)floor(microtime(true)*1000);
            $item['origin_path_count']=$origin['requested_paths'];
            if(isset($item['cache_recovery']))$item['cache_recovery']['state']='origin_acknowledged';
            unset($item['observed_contexts'],$item['observed_pages']);
            $queue[$key]=$item;update_option(self::BROWSER_QUEUE,$queue,false);
            return (array)get_option(self::BROWSER_QUEUE,[])===$queue;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }

    public static function browser_index_response_fresh(array $input,array $item,?array $raw):bool {
        if(($item['origin_pending']??null)!==false||!is_int($item['origin_acknowledged_ms']??null)||
            ($input['recheck']['generation']??null)!==($item['generation']??null)||
            ($raw['available']??null)!==true||($raw['complete']??null)!==true)return false;
        $receipt=$raw['response_freshness']??null;
        $captured=is_string($input['captured_at']??null)?strtotime($input['captured_at']):false;
        $path=wp_parse_url($input['recheck']['page']??'',PHP_URL_PATH);
        return is_array($receipt)&&($receipt['receipt_bound']??null)===true&&
            is_string($path)&&hash_equals(hash('sha256',$path),$receipt['path_digest']??'')&&
            is_int($receipt['request_started_ms']??null)&&is_int($receipt['rendered_ms']??null)&&$captured!==false&&
            $receipt['request_started_ms']>$item['origin_acknowledged_ms']&&
            $receipt['rendered_ms']>=$receipt['request_started_ms']&&
            $receipt['rendered_ms']<($captured+1)*1000&&
            $captured*1000-$receipt['rendered_ms']<=300000;
    }

    // A receipt is successful only when every check belongs to the probed page,
    // all checks passed, and the browser emitted an explicit completion marker.
    private static function browser_page_checks_pass(array $input,string $url):bool {
        $checks=$input['checks']??null;
        if(!is_array($checks)||!$checks||!array_is_list($checks))return false;
        $complete=false;
        foreach($checks as $check){
            if(!is_array($check)||($check['page']??null)!==$url||($check['status']??null)!=='passed')return false;
            if(($check['channel']??null)==='observer'&&($check['kind']??null)==='page_probe_complete')$complete=true;
        }
        return $complete;
    }
    public static function browser_elementor_receipt_fresh(array $input,array $item,array $impact):bool {
        $r=$input['recheck']??null;
        $e=$input['elementor_evidence']??null;
        if(!is_array($r)||!is_array($e)||($e['contract']??null)!=='mad4b.elementor-location-evidence.v1')return false;
        if(!is_string($r['scope_digest']??null)||!is_string($impact['scope_digest']??null)||
            !hash_equals($impact['scope_digest'],$r['scope_digest'])||
            ($r['generation']??null)!==($item['generation']??null))return false;
        $rendered=is_string($e['rendered_at']??null)?strtotime($e['rendered_at']):false;
        $requested=is_string($item['requested_at']??null)?strtotime($item['requested_at']):false;
        $captured=is_string($input['captured_at']??null)?strtotime($input['captured_at']):false;
        if($rendered===false||$requested===false||$captured===false||
            $rendered<$requested||$rendered>$captured||$captured-$rendered>300)return false;
        $locations=$e['locations']??null;
        if(!is_array($locations)||!$locations)return false;
        // A receipt for an unrelated registered location cannot establish target coverage.
        foreach($impact['elementor_condition_inventory']['documents']??[] as $document){
            $required=$document['location']??null;
            if(is_string($required)&&$required!==''&&!array_key_exists($required,$locations))return false;
        }
        $valid_ids=static function($ids):bool{
            return is_array($ids)&&array_is_list($ids)&&!array_filter($ids,static fn($id)=>!is_int($id)||$id<=0)&&
                count($ids)===count(array_unique($ids,SORT_REGULAR));
        };
        foreach($locations as $location=>$row){
            if(!is_string($location)||!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$location)||!is_array($row)||($row['complete']??null)!==true)return false;
            if(!$valid_ids($row['expected']??null)||!$valid_ids($row['printed']??null))return false;
            $expected=$row['expected'];$printed=$row['printed'];sort($expected,SORT_NUMERIC);sort($printed,SORT_NUMERIC);
            if($expected!==$printed)return false;
            $matched=false;
            foreach($input['checks']??[] as $check)
                if(($check['channel']??null)==='elementor'&&($check['kind']??null)==='elementor_location_template_parity'&&
                    ($check['component']??null)===$location&&($check['status']??null)==='passed')$matched=true;
            if(!$matched)return false;
        }
        return true;
    }
    private static function ack_browser_recheck(array $input,?array $validated_raw=null):bool {
        $r=$input['recheck'];if(!is_array($r)||!is_string($r['key']??null)||!is_string($r['generation']??null))return false;
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return false;
        try {
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);$key=$r['key'];$item=$queue[$key]??null;
            if(!$item||($item['generation']??'')!==$r['generation'])return false;
            if(($item['reason']??'')==='native_index_repaired'&&
                (!self::repair_lease_receipt_matches($r,$item,time())||!self::browser_index_response_fresh($input,$item,$validated_raw)))return false;
            $captured=is_string($input['captured_at']??null)?strtotime($input['captured_at']):false;
            $requested=is_string($item['requested_at']??null)?strtotime($item['requested_at']):false;
            if($captured===false||$requested===false||$captured<$requested||$captured>time()+300)return false;
            if(($item['reason']??'')!=='public_content_changed'){
                $url=$r['page']??'';if(!is_string($url)||!$url)return false;
                // Only record local evidence progress; never close an unresolved impact scope.
                $impact=self::browser_impact_candidates((int)$item['object_id'],0,250);
                $plan=$impact['viewport_plan']??[];
                if(!is_string($impact['scope_digest']??null)||($r['scope_digest']??null)!==$impact['scope_digest'])return false;
                $device=MAD4B_SCP_Browser_Context_Coverage::receipt_device($input,$url,$plan);
                if($device===null)return false;
                $in_scope=in_array($url,$impact['pages'],true);
                $cursor=$impact['next_cursor']??null;
                while(!$in_scope&&$cursor!==null){
                    if(!is_int($cursor)||$cursor<=0||$cursor>=(int)$impact['total'])return false;
                    $batch=self::browser_impact_candidates((int)$item['object_id'],$cursor,250);
                    if($batch['scope_digest']!==$impact['scope_digest']||($batch['total']??null)!==$impact['total'])return false;
                    $in_scope=in_array($url,$batch['pages'],true);
                    $next=$batch['next_cursor']??null;
                    if($next!==null&&(!is_int($next)||$next<=$cursor))return false;
                    $cursor=$next;
                }
                if(!$in_scope)return false;
                $passed=($input['component_instances']['complete']??null)===true&&self::browser_page_checks_pass($input,$url)&&
                    (empty($impact['elementor_condition_inventory'])||self::browser_elementor_receipt_fresh($input,$item,$impact));
                $queue[$key]=MAD4B_SCP_Browser_Context_Coverage::record($item,$url,$device,$plan,$impact['scope_digest'],$input['captured_at'],$passed);
                $stored=$queue[$key]['observed_contexts'][MAD4B_SCP_Browser_Context_Coverage::key($url,$device)]??[];
                if(!$passed||($stored['captured_at']??null)!==$input['captured_at']||($stored['status']??null)!=='passed'){
                    update_option(self::BROWSER_QUEUE,$queue,false);return false;
                }
                if(MAD4B_SCP_Browser_Context_Coverage::page_covered($queue[$key]['observed_contexts']??[],$url,$plan,$requested))
                    $queue[$key]['observed_pages'][hash('sha256',$url)]=['page'=>$url,'captured_at'=>$input['captured_at']];
                if($impact['complete']){
                    $covered=$impact['total']>0;
                    for($offset=0;$offset<$impact['total'];$offset+=250){
                        $batch=$offset===0?$impact:self::browser_impact_candidates((int)$item['object_id'],$offset,250);
                        if($batch['scope_digest']!==$impact['scope_digest']||!$batch['complete']){$covered=false;break;}
                        foreach($batch['pages'] as $page){
                            if(!MAD4B_SCP_Browser_Context_Coverage::page_covered($queue[$key]['observed_contexts']??[],$page,$plan,$requested)){
                                $covered=false;break;
                            }
                        }
                        if(!$covered)break;
                    }
                    if($covered)unset($queue[$key]);
                }
                update_option(self::BROWSER_QUEUE,$queue,false);
                return (array)get_option(self::BROWSER_QUEUE,[])===$queue;
            }
            $url=get_permalink((int)$item['object_id']);
            // A page can be unpublished after the request was queued. Do not keep an
            // impossible page-specific receipt pending forever: require a fresh
            // site-wide inventory and browser verification instead.
            if(!$url||get_post_status((int)$item['object_id'])!=='publish'){
                unset($queue[$key]);
                $queue['sitewide']= ['reason'=>'sitewide_recheck','object_id'=>0,
                    'generation'=>wp_generate_uuid4(),'requested_at'=>gmdate('c')];
                update_option(self::BROWSER_QUEUE,$queue,false);
                return false;
            }
            // A page-specific request needs a completed page probe, not a missing/empty audit.
            $plan=MAD4B_SCP_Browser_Context_Coverage::native_plan();
            $scope=MAD4B_SCP_Browser_Context_Coverage::page_scope($url,$plan);
            if(($r['scope_digest']??null)!==$scope)return false;
            $device=MAD4B_SCP_Browser_Context_Coverage::receipt_device($input,$url,$plan);
            if($device===null)return false;
            $passed=($input['component_instances']['complete']??null)===true&&self::browser_page_checks_pass($input,$url);
            $queue[$key]=MAD4B_SCP_Browser_Context_Coverage::record($item,$url,$device,$plan,$scope,$input['captured_at'],$passed);
            $stored=$queue[$key]['observed_contexts'][MAD4B_SCP_Browser_Context_Coverage::key($url,$device)]??[];
            $passed=$passed&&($stored['captured_at']??null)===$input['captured_at']&&($stored['status']??null)==='passed';
            if($passed&&MAD4B_SCP_Browser_Context_Coverage::page_covered($queue[$key]['observed_contexts']??[],$url,$plan,$requested))
                unset($queue[$key]);
            update_option(self::BROWSER_QUEUE,$queue,false);
            return $passed&&(array)get_option(self::BROWSER_QUEUE,[])===$queue;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
}
