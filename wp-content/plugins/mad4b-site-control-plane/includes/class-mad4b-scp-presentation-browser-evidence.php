<?php
/**
 * Browser evidence ingress for MAD4B Presentation Integrity.
 * Imports local, bounded Chromium audit results into an immutable site-scoped
 * option. Does not trigger browser work or perform network IO during WP GET.
 */
defined('ABSPATH') || exit;
final class MAD4B_SCP_Presentation_Browser_Evidence_V1 {
    public const CONTRACT = 'mad4b.presentation-browser-evidence.v1';
    public const OPTION = 'mad4b_presentation_browser_evidence_v1';
    public const SOURCE = 'mad4b-presentation-integrity';
    public const FRESH_SECONDS = 86400;

    public const COMPONENT_OPTION='mad4b_presentation_component_observations_v1';
    public const COMPONENT_CONTRACT='mad4b.presentation-component-observation.v1';

    public const AJAX_OPTION='mad4b_presentation_ajax_observations_v1';

    /** Count-only evidence. Never persist request URLs, headers or bodies. */
    public static function normalize_ajax_observation(array $input): ?array {
        $raw=$input['ajax_lifecycle']??null;$checks=$input['checks']??null;
        if(!is_array($raw)||!is_array($checks)||!array_is_list($checks)||!$checks||count($checks)>500)return null;
        $counts=[];
        foreach(['observed','completed','failed','blocked','pending'] as $k){
            if(!is_int($raw[$k]??null)||$raw[$k]<0||$raw[$k]>1000000)return null;
            $counts[$k]=$raw[$k];
        }
        if($counts['observed']!==$counts['completed']+$counts['failed']+$counts['blocked']+$counts['pending'])return null;
        $state=$counts['failed']?'failed':($counts['pending']?'pending':($counts['blocked']?'unresolved':($counts['observed']?'network_complete':'not_observed')));
        if(($raw['state']??null)!==$state)return null;
        $at=is_string($input['captured_at']??null)?strtotime($input['captured_at']):false;
        if($at===false||$at>time()+300||$at<time()-MAD4B_SCP_Locale_Experience_Alerts::MAX_AGE)return null;
        $first=reset($checks);
        if(!is_array($first))return null;
        $page=$first['page']??null;$device=$first['device']??null;
        if(!is_string($page)||!is_string($device)||!preg_match('/^viewport-[1-9][0-9]{0,4}x[1-9][0-9]{0,4}$/D',$device))return null;
        $origin=MAD4B_SCP_Locale_Experience_Alerts::browser_origin($page);$parts=wp_parse_url($page);
        if($origin===''||!in_array($origin,MAD4B_SCP_Locale_Experience_Alerts::trusted_browser_origins(),true)||
           !is_array($parts)||isset($parts['query'])||isset($parts['fragment'])||isset($parts['user'])||isset($parts['pass']))return null;
        $probe=false;$observed=[];
        foreach($checks as $check){
            if(!is_array($check)||($check['page']??null)!==$page||($check['device']??null)!==$device)return null;
            if(($check['channel']??null)==='observer'&&($check['kind']??null)==='page_probe_complete'&&($check['status']??null)==='passed')$probe=true;
            if(($check['channel']??null)!=='ajax')continue;
            $kind=$check['kind']??null;
            if(!is_string($kind)||isset($observed[$kind])||($check['component']??null)!=='page')return null;
            $observed[$kind]=$check['status']??null;
        }
        $expected=[];
        if($counts['failed'])$expected['ajax_network_failure']='failed';
        elseif($state==='network_complete')$expected['ajax_network_failure']='passed';
        if($counts['pending']||$counts['blocked'])$expected['ajax_lifecycle_unresolved']='unknown';
        ksort($observed);ksort($expected);
        if(!$probe||$observed!==$expected)return null;
        $r=$input['recheck']??[];
        if(!is_array($r))return null;
        $generation=$r['generation']??null;$scope=$r['scope_digest']??null;
        if(($generation!==null&&(!is_string($generation)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$generation)))||
           ($scope!==null&&(!is_string($scope)||!preg_match('/^[a-f0-9]{64}$/D',$scope)))||
           (isset($r['page'])&&$r['page']!==$page))return null;
        return ['contract'=>'mad4b.presentation-ajax-observation.v1','page'=>$page,'device'=>$device,'at'=>$at,
            'generation'=>$generation,'scope_digest'=>$scope,'counts'=>$counts,'state'=>$state,'certifies_behavior'=>false];
    }

    /** Called under browser ingestion lock; exact readback, never closes a recheck. */
    public static function store_ajax_observation(array $snapshot):bool {
        if(!current_user_can('manage_options'))return false;
        $key=hash('sha256',wp_json_encode([$snapshot['page'],$snapshot['device'],$snapshot['generation'],$snapshot['scope_digest']]));
        $old=(array)get_option(self::AJAX_OPTION,[]);$next=$old;
        if(isset($next[$key])&&(($next[$key]['at']??0)>$snapshot['at']||
           (($next[$key]['at']??0)===$snapshot['at']&&$next[$key]!==$snapshot)))return false;
        $next[$key]=$snapshot;
        foreach($next as $k=>$row)if(($row['at']??0)<time()-MAD4B_SCP_Locale_Experience_Alerts::MAX_AGE)unset($next[$k]);
        uasort($next,static fn($a,$b)=>$b['at']<=>$a['at']);
        $next=array_slice($next,0,128,true);
        if(($next[$key]??null)!==$snapshot)return false;
        if($next!==$old)update_option(self::AJAX_OPTION,$next,false);
        return (array)get_option(self::AJAX_OPTION,[])===$next;
    }

    /** Bounded page-wide stacking observation; diagnostic only, never an authority signal. */
    private static function normalize_page_layer_stack($raw,string $page,string $device,?string $language):?array {
        if(!is_array($raw)||($raw['contract']??null)!=='mad4b.page-layer-stack.v1'||
            !is_bool($raw['complete']??null)||!is_int($raw['total_layers']??null)||$raw['total_layers']<0||$raw['total_layers']>10000||
            !is_string($raw['page_key']??null)||!is_string($raw['language']??null)||!is_string($language)||
            !preg_match('/^[A-Za-z]{2,8}(?:[-_][A-Za-z0-9]{1,8}){0,5}$/D',$raw['language'])||$raw['language']!==$language||!is_array($raw['viewport']??null)||
            !is_int($raw['viewport']['width']??null)||!is_int($raw['viewport']['height']??null)||
            !is_array($raw['rendered_documents']??null)||!array_is_list($raw['rendered_documents'])||count($raw['rendered_documents'])>1000||
            !is_bool($raw['rendered_documents_complete']??null)||!is_array($raw['layers']??null)||!array_is_list($raw['layers'])||count($raw['layers'])>600||
            !is_array($raw['relations']??null)||!array_is_list($raw['relations'])||count($raw['relations'])>1200)return null;
        $parts=wp_parse_url($page);$path=is_array($parts)?($parts['path']??'/'):null;
        if($raw['page_key']!==$path||$device!=='viewport-'.$raw['viewport']['width'].'x'.$raw['viewport']['height']||
            ($raw['complete']&&$raw['total_layers']!==count($raw['layers']))||$raw['total_layers']<count($raw['layers']))return null;
        $valid_key=static fn($v)=>is_string($v)&&preg_match('/^(?:page-root|elementor:[1-9][0-9]{0,14}:[a-zA-Z0-9_-]{1,80}:(?:page|[1-9][0-9]{0,14}):[1-9][0-9]{0,6}|id:[a-zA-Z0-9_-]{1,80}:[0-9]{1,6}|landmark:[a-zA-Z0-9_-]{1,80}:[0-9]{1,6})$/D',$v)===1;
        $roles=['header','navigation','booking','dialog','modal','sticky_navigation','sticky','fixed','content'];
        $positions=['static','relative','absolute','fixed','sticky'];$layers=[];$keys=[];
        foreach($raw['layers'] as $row){
            if(!is_array($row)||!$valid_key($row['key']??null)||isset($keys[$row['key']])||
                !in_array($row['role']??null,$roles,true)||!in_array($row['position']??null,$positions,true)||
                !is_string($row['z_index']??null)||($row['z_index']!=='auto'&&!preg_match('/^-?[0-9]{1,10}$/D',$row['z_index']))||
                !is_array($row['context_path']??null)||!array_is_list($row['context_path'])||!$row['context_path']||count($row['context_path'])>20||
                !is_string($row['sticky_top']??null)||strlen($row['sticky_top'])>32||!is_bool($row['visible']??null)||!is_array($row['bounds']??null))return null;
            foreach($row['context_path'] as $context)if(!$valid_key($context))return null;
            $bounds=$row['bounds'];foreach(['left','top','right','bottom'] as $edge)if(!is_int($bounds[$edge]??null)||$bounds[$edge]<-10000000||$bounds[$edge]>10000000)return null;
            if($bounds['right']<$bounds['left']||$bounds['bottom']<$bounds['top'])return null;
            $keys[$row['key']]=true;
            $layers[]=['key'=>$row['key'],'role'=>$row['role'],'position'=>$row['position'],'z_index'=>$row['z_index'],
                'context_path'=>array_values($row['context_path']),'sticky_top'=>$row['sticky_top'],'visible'=>$row['visible'],
                'bounds'=>['left'=>$bounds['left'],'top'=>$bounds['top'],'right'=>$bounds['right'],'bottom'=>$bounds['bottom']]];
        }
        $relations=[];$seen=[];
        foreach($raw['relations'] as $row){
            if(!is_array($row)||!is_string($row['front']??null)||!is_string($row['back']??null)||$row['front']===$row['back']||
                !isset($keys[$row['front']],$keys[$row['back']]))return null;
            $key=$row['front'].'|'.$row['back'];if(isset($seen[$key]))return null;$seen[$key]=true;
            $relations[]=['front'=>$row['front'],'back'=>$row['back']];
        }
        $documents=[];$documents_complete=$raw['rendered_documents_complete'];$ids=[];$seen_documents=[];
        foreach($raw['rendered_documents'] as $document_id){
            if(!is_int($document_id)||$document_id<1||$document_id>999999999999999||isset($seen_documents[$document_id]))return null;
            $seen_documents[$document_id]=true;$ids[]=$document_id;
        }
        sort($ids,SORT_NUMERIC);
        foreach($ids as $document_id){
            $post=function_exists('get_post')?get_post($document_id):null;
            $raw_document=function_exists('get_post_meta')?get_post_meta($document_id,'_elementor_data',true):null;
            if(!$post||!is_string($raw_document)||$raw_document===''){$documents_complete=false;continue;}
            $documents[]=['post_id'=>$document_id,'sha256'=>hash('sha256',$raw_document)];
        }
        $normalized=['contract'=>'mad4b.page-layer-stack.v1','complete'=>$raw['complete'],'total_layers'=>$raw['total_layers'],
            'page_key'=>$raw['page_key'],'language'=>$raw['language'],'viewport'=>['width'=>$raw['viewport']['width'],'height'=>$raw['viewport']['height']],
            'rendered_documents'=>$ids,'rendered_documents_complete'=>$raw['rendered_documents_complete'],
            'layers'=>$layers,'relations'=>$relations,'documents_complete'=>$documents_complete,'documents'=>$documents,'certifies_behavior'=>false];
        $normalized['snapshot_sha256']=hash('sha256',wp_json_encode($normalized));
        return $normalized;
    }

    /** Find a fresh complete page baseline that actually contains this Elementor document. */
    public static function find_page_layer_stack_baseline(int $document_id,string $page,string $language,int $width,int $height,?string $expected_sha256=null,?string $expected_scope_digest=null) {
        if($document_id<1||$language===''||!preg_match('/^[A-Za-z]{2,8}(?:[-_][A-Za-z0-9]{1,8}){0,5}$/D',$language)||
            $width<1||$height<1||$width>16384||$height>16384||
            ($expected_sha256!==null&&!preg_match('/^[a-f0-9]{64}$/D',$expected_sha256))||
            ($expected_scope_digest!==null&&!preg_match('/^[a-f0-9]{64}$/D',$expected_scope_digest)))
            return new WP_Error('elementor_layer_context_invalid');
        $origin=MAD4B_SCP_Locale_Experience_Alerts::browser_origin($page);$parts=wp_parse_url($page);
        if($origin===''||!in_array($origin,MAD4B_SCP_Locale_Experience_Alerts::trusted_browser_origins(),true)||
            !is_array($parts)||isset($parts['query'])||isset($parts['fragment'])||isset($parts['user'])||isset($parts['pass']))
            return new WP_Error('elementor_layer_page_invalid');
        $device='viewport-'.$width.'x'.$height;$rows=(array)get_option(self::COMPONENT_OPTION,[]);$matches=[];
        $needle='elementor:'.$document_id.':';
        foreach($rows as $row){
            if(!is_array($row)||($row['page']??null)!==$page||!is_int($row['at']??null)||
                $row['at']<time()-self::FRESH_SECONDS||$row['at']>time()+300)continue;
            $ctx=$row['context']??null;$view=$ctx['viewport']??null;$stack=$row['page_layer_stack']??null;
            if(!is_array($ctx)||($ctx['language']??null)!==$language||($ctx['phase']??null)!=='initial_observation'||
                !is_array($view)||($view['width']??null)!==$width||($view['height']??null)!==$height||
                !is_array($stack)||($stack['contract']??null)!=='mad4b.page-layer-stack.v1'||($stack['complete']??null)!==true||($stack['language']??null)!==$language||
                ($stack['documents_complete']??null)!==true||!is_array($stack['documents']??null)||!$stack['documents']||
                !is_string($stack['snapshot_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$stack['snapshot_sha256']))continue;
            if(!in_array($document_id,(array)($stack['rendered_documents']??[]),true))continue;
            $versions_match=true;$requested_document_found=false;
            foreach($stack['documents'] as $version){
                if(!is_array($version)||!is_int($version['post_id']??null)||$version['post_id']<1||!is_string($version['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$version['sha256'])){$versions_match=false;break;}
                if($version['post_id']===$document_id)$requested_document_found=true;
                $current=function_exists('get_post_meta')?get_post_meta($version['post_id'],'_elementor_data',true):null;
                if(!is_string($current)||!hash_equals($version['sha256'],hash('sha256',$current))){$versions_match=false;break;}
            }
            if(!$versions_match||!$requested_document_found)continue;
            $unsigned=$stack;unset($unsigned['snapshot_sha256']);
            $digest=wp_json_encode($unsigned);if(!is_string($digest)||!hash_equals($stack['snapshot_sha256'],hash('sha256',$digest)))continue;
            if($expected_sha256!==null&&!hash_equals($expected_sha256,$stack['snapshot_sha256']))continue;
            if($expected_scope_digest!==null&&(!is_string($row['scope_digest']??null)||!hash_equals($expected_scope_digest,$row['scope_digest'])))continue;
            $matches[]=['contract'=>'mad4b.elementor-page-layer-preflight.v1','state'=>'fresh_complete_page_baseline',
                'document_id'=>$document_id,'page'=>$page,'language'=>$language,'viewport'=>['width'=>$width,'height'=>$height],
                'observed_at'=>$row['at'],'generation'=>$row['generation']??null,'scope_digest'=>$row['scope_digest']??null,
                'page_layer_stack_sha256'=>$stack['snapshot_sha256'],'layer_count'=>count($stack['layers']??[]),
                'relationship_count'=>count($stack['relations']??[]),'authorizing'=>false,'certifies_behavior'=>false];
        }
        if(!$matches)return new WP_Error('elementor_layer_page_baseline_missing','A fresh complete pre-change Browser Evidence baseline for this exact page, language and viewport is required.');
        usort($matches,static fn($a,$b)=>$b['observed_at']<=>$a['observed_at']);
        return $matches[0];
    }

    /** Bind a completed Elementor document lifecycle to the same route/language DOM receipt. */
    private static function runtime_document_trace_evidence(array $row,int $document_id,string $page,string $language):array {
        $unknown=['verified'=>false,'events'=>[],'request_id_sha256'=>null];
        $raw=$row['raw_html']??null;
        if(!is_array($raw)||($raw['available']??false)!==true)return $unknown;
        $alignment=$raw['runtime_trace_alignment']??null;
        $source=$raw['runtime_trace_source']??null;$dom=$raw['runtime_trace_dom']??null;
        if(!is_array($alignment)||($alignment['status']??null)!=='request_bound_complete'||
            ($alignment['receipt_bound']??null)!==true||($alignment['trace_complete']??null)!==true||
            !is_array($source)||($source['state']??null)!=='present'||
            !is_array($dom)||($dom['state']??null)!=='present')return $unknown;
        $trace=$source['evidence']??null;$domTrace=$dom['evidence']??null;
        if(!is_array($trace)||$trace!==$domTrace||
            ($trace['contract']??null)!=='mad4b.elementor-runtime-document-trace.v1'||
            ($trace['trace_complete']??null)!==true||
            !is_string($trace['request_id_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$trace['request_id_sha256'])||
            ($trace['language']??null)!==$language||!in_array($document_id,$trace['rendered_documents']??[],true))return $unknown;
        $path=wp_parse_url($page,PHP_URL_PATH);
        if(!is_string($path)||$path===''||!is_string($trace['route_sha256']??null)||
            !hash_equals($trace['route_sha256'],hash('sha256',$path)))return $unknown;
        $events=[];
        foreach($trace['events']??[] as $event){
            if(!is_array($event)||($event['document_id']??null)!==$document_id||
                ($event['state']??null)!=='builder_content_pipeline_completed'||
                ($event['builder_content_pipeline_completed']??null)!==true)continue;
            $events[]=['sequence'=>$event['sequence'],'parent_sequence'=>$event['parent_sequence']??null,
                'parent_document_id'=>$event['parent_document_id']??null,'depth'=>$event['depth'],
                'invocation_kind'=>$event['invocation_kind'],'started_at'=>$event['started_at'],
                'completed_at'=>$event['completed_at'],'runtime_method'=>$event['runtime_method'],
                'completion_hook'=>$event['completion_hook']];
        }
        if(!$events)return $unknown;
        return ['verified'=>true,'events'=>$events,'request_id_sha256'=>$trace['request_id_sha256']];
    }

    /** Join direct source candidates to exact route/language/viewport DOM observations.
     * Only rendered-document evidence proves page membership; source callers remain separate candidates. */
    public static function discover_rendered_template_consumers(int $document_id,array $candidate_pages,array $candidate_viewports,array $source_invocation_candidates=[],?string $expected_scope_digest=null):array {
        $base=['contract'=>'mad4b.elementor-rendered-template-consumers.v1','state'=>'UNRESOLVED',
            'document_id'=>$document_id,'scope_digest'=>$expected_scope_digest,'candidate_page_count'=>count($candidate_pages),
            'candidate_viewports'=>[],'observed_consumers'=>[],'unobserved_candidate_pages'=>[],
            'unobserved_candidate_page_count'=>0,'direct_source_invocation_candidates'=>[],
            'coverage_complete'=>false,'absence_proven'=>false,'runtime_render_verified'=>false,'authorizing'=>false];
        if($document_id<1||!current_user_can('manage_options')||
            ($expected_scope_digest!==null&&!preg_match('/^[a-f0-9]{64}$/D',$expected_scope_digest))||!array_is_list($candidate_pages)||
            count($candidate_pages)>2000||!array_is_list($candidate_viewports)||!$candidate_viewports||count($candidate_viewports)>32||
            !array_is_list($source_invocation_candidates)||count($source_invocation_candidates)>500)
            return $base+['reason'=>'consumer_context_scope_invalid'];
        $trusted=MAD4B_SCP_Locale_Experience_Alerts::trusted_browser_origins();$pages=[];
        foreach($candidate_pages as $page){
            if(!is_string($page))return $base+['reason'=>'consumer_page_invalid'];
            $parts=wp_parse_url($page);$origin=MAD4B_SCP_Locale_Experience_Alerts::browser_origin($page);
            if(!is_array($parts)||$origin===''||!in_array($origin,$trusted,true)||isset($parts['query'])||
                isset($parts['fragment'])||isset($parts['user'])||isset($parts['pass']))
                return $base+['reason'=>'consumer_page_untrusted'];
            $pages[$page]=true;
        }
        if(count($pages)!==count($candidate_pages))return $base+['reason'=>'duplicate_candidate_page'];
        $viewports=[];
        foreach($candidate_viewports as $view){
            if(!is_array($view)||!is_int($view['width']??null)||!is_int($view['height']??null)||
                $view['width']<1||$view['height']<1||$view['width']>16384||$view['height']>16384)
                return $base+['reason'=>'consumer_viewport_invalid'];
            $key=$view['width'].'x'.$view['height'];$viewports[$key]=['width'=>$view['width'],'height'=>$view['height']];
        }
        if(count($viewports)!==count($candidate_viewports))return $base+['reason'=>'duplicate_candidate_viewport'];
        $base['candidate_viewports']=array_values($viewports);
        $rows=(array)get_option(self::COMPONENT_OPTION,[]);if(count($rows)>128)return $base+['reason'=>'component_observation_ledger_unbounded'];
        $matched=[];$considered=0;
        foreach($rows as $row){
            if(!is_array($row)||!is_int($row['at']??null)||$row['at']<time()-self::FRESH_SECONDS||$row['at']>time()+300)continue;
            $page=$row['page']??null;$ctx=$row['context']??null;$stack=$row['page_layer_stack']??null;$view=$ctx['viewport']??null;
            if(!is_string($page)||!isset($pages[$page])||
                ($expected_scope_digest!==null&&(!is_string($row['scope_digest']??null)||!hash_equals($expected_scope_digest,$row['scope_digest'])))||
                !is_array($ctx)||($ctx['phase']??null)!=='initial_observation'||
                !is_string($ctx['language']??null)||!preg_match('/^[A-Za-z]{2,8}(?:[-_][A-Za-z0-9]{1,8}){0,5}$/D',$ctx['language'])||
                !is_array($view)||!is_int($view['width']??null)||!is_int($view['height']??null)||
                !isset($viewports[$view['width'].'x'.$view['height']])||!is_array($stack)||
                ($stack['contract']??null)!=='mad4b.page-layer-stack.v1'||($stack['complete']??null)!==true||
                ($stack['rendered_documents_complete']??null)!==true||($stack['documents_complete']??null)!==true||
                ($stack['language']??null)!==$ctx['language']||!is_array($stack['rendered_documents']??null)||
                !in_array($document_id,$stack['rendered_documents'],true)||
                !is_string($stack['snapshot_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$stack['snapshot_sha256']))continue;
            ++$considered;$documents=$stack['documents']??[];$versions_match=is_array($documents)&&count($documents)>0;
            $found=false;$target_hash=null;
            foreach($documents as $version){
                if(!is_array($version)||!is_int($version['post_id']??null)||$version['post_id']<1||
                    !is_string($version['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$version['sha256'])){$versions_match=false;break;}
                $current=function_exists('get_post_meta')?get_post_meta($version['post_id'],'_elementor_data',true):null;
                if(!is_string($current)||!hash_equals($version['sha256'],hash('sha256',$current))){$versions_match=false;break;}
                if($version['post_id']===$document_id){$found=true;$target_hash=$version['sha256'];}
            }
            if(!$versions_match||!$found)continue;
            $unsigned=$stack;unset($unsigned['snapshot_sha256']);$digest=wp_json_encode($unsigned);
            if(!is_string($digest)||!hash_equals($stack['snapshot_sha256'],hash('sha256',$digest)))continue;
            $key=hash('sha256',wp_json_encode([$page,$ctx['language'],$view['width'],$view['height']]));
            $runtime_trace=self::runtime_document_trace_evidence($row,$document_id,$page,$ctx['language']);
            $candidate=['page'=>$page,'language'=>$ctx['language'],'viewport'=>['width'=>$view['width'],'height'=>$view['height']],
                'observed_at'=>$row['at'],'document_sha256'=>$target_hash,'layer_stack_sha256'=>$stack['snapshot_sha256'],
                'rendered_document_dom_observed'=>true,'visible_state'=>'not_inferred_from_document_marker',
                'runtime_execution_path'=>$runtime_trace['verified']?'elementor_builder_content_lifecycle':'unresolved',
                'runtime_render_verified'=>$runtime_trace['verified'],
                'runtime_invocation_count'=>count($runtime_trace['events']),
                'runtime_invocation_events'=>$runtime_trace['events'],
                'runtime_request_id_sha256'=>$runtime_trace['request_id_sha256'],
                'dom_correlation_verified'=>$runtime_trace['verified'],'php_callsite_verified'=>false,
                'coverage_complete'=>false,'absence_proven'=>false,'authorizing'=>false];
            if(!isset($matched[$key])||$matched[$key]['observed_at']<$candidate['observed_at'])$matched[$key]=$candidate;
        }
        $observed_pages=[];$observed_page_viewports=[];
        foreach($matched as $row){$observed_pages[$row['page']]=true;$observed_page_viewports[$row['page'].'|'.$row['viewport']['width'].'x'.$row['viewport']['height']]=true;}
        foreach(array_keys($pages) as $page){
            if(!isset($observed_pages[$page]))$base['unobserved_candidate_pages'][]=$page;
            foreach($viewports as $viewport_key=>$viewport){
                $routeViewport=$page.'|'.$viewport_key;
                if(!isset($observed_page_viewports[$routeViewport]))$base['unobserved_route_viewport_contexts'][]=['page'=>$page,'viewport'=>$viewport];
            }
        }
        $base['observed_consumers']=array_values($matched);$base['observed_consumer_count']=count($matched);
        $runtime_verified_count=count(array_filter($matched,static fn($consumer)=>($consumer['runtime_render_verified']??false)===true));
        $base['runtime_render_verified']=$runtime_verified_count>0;
        $base['runtime_verified_consumer_count']=$runtime_verified_count;
        $base['observed_page_count']=count($observed_pages);$base['unobserved_candidate_page_count']=count($base['unobserved_candidate_pages']);
        $base['candidate_route_viewport_context_count']=count($pages)*count($viewports);
        $base['unobserved_route_viewport_context_count']=count($base['unobserved_route_viewport_contexts']??[]);
        $source=[];
        foreach($source_invocation_candidates as $candidate){
            if(!is_array($candidate)||($candidate['template_id']??null)!==$document_id||
                !is_string($candidate['source_path']??null)||!preg_match('~^(?!/)(?!.*(?:^|/)\.\./)[A-Za-z0-9_.@/-]{1,240}$~D',$candidate['source_path'])||
                !is_int($candidate['source_line']??null)||$candidate['source_line']<1||
                !is_int($candidate['source_ordinal']??null)||$candidate['source_ordinal']<1||
                !is_string($candidate['source_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$candidate['source_sha256'])||
                !in_array($candidate['argument_state']??null,['literal_template_id','literal_shortcode_template_id'],true)||
                !in_array($candidate['method']??null,['get_builder_content_for_display','get_builder_content','do_shortcode[elementor-template]'],true))continue;
            $source[]=['source_path'=>$candidate['source_path'],'source_line'=>$candidate['source_line'],
                'source_ordinal'=>$candidate['source_ordinal'],'source_sha256'=>$candidate['source_sha256'],
                'argument_state'=>$candidate['argument_state'],'method'=>$candidate['method'],'loaded_at_scan'=>(bool)($candidate['loaded_at_scan']??false),
                'template_id'=>$document_id,'basis'=>'literal_active_source_invocation',
                'page_mapping'=>'not_proven_by_source_call'];
        }
        $base['direct_source_invocation_candidates']=$source;
        $base['state']=$matched?'RENDERED_DOCUMENT_ROUTE_CANDIDATES_OBSERVED':'NO_FRESH_RENDERED_DOCUMENT_OBSERVATION';
        $base['coverage_complete']=false;$base['absence_proven']=false;
        $base['inventory_contract']='candidate_page_and_native_viewport_slice';
        $base['ledger_rows_considered']=$considered;
        return $base;
    }

    /** Normalize the diagnostic-only snapshot before any ledger writes. */
    public static function normalize_component_observation(array $input): ?array {
        $raw=$input['component_instances']??null;$checks=$input['checks']??null;
        if(!is_array($raw)||($raw['contract']??null)!==self::COMPONENT_CONTRACT||
            !is_bool($raw['complete']??null)||!is_int($raw['total']??null)||$raw['total']<0||
            !is_array($raw['instances']??null)||!array_is_list($raw['instances'])||
            count($raw['instances'])>1000||count($raw['instances'])>$raw['total']||
            !is_array($checks)||!$checks)return null;
        $at=is_string($input['captured_at']??null)?strtotime($input['captured_at']):false;
        if($at===false||$at>time()+300||$at<time()-MAD4B_SCP_Locale_Experience_Alerts::MAX_AGE)return null;
        $ctx=$raw['context']??null;$view=$ctx['viewport']??null;
        $lang=$ctx['language']??null;$phase=$ctx['phase']??null;
        if(!is_array($ctx)||!is_array($view)||!is_int($view['width']??null)||!is_int($view['height']??null)||
            $view['width']<1||$view['height']<1||$view['width']>16384||$view['height']>16384||
            ($lang!==null&&(!is_string($lang)||!preg_match('/^[A-Za-z]{2,8}(?:[-_][A-Za-z0-9]{1,8}){0,5}$/D',$lang)))||
            !in_array($phase,['initial_observation','post_interaction_observation'],true))return null;
        $first=reset($checks);$page=$first['page']??null;
        $origin=MAD4B_SCP_Locale_Experience_Alerts::browser_origin($page);
        if($origin===''||!in_array($origin,MAD4B_SCP_Locale_Experience_Alerts::trusted_browser_origins(),true))return null;
        $parts=wp_parse_url($page);
        if(isset($parts['query'])||isset($parts['fragment']))return null;
        $device='viewport-'.$view['width'].'x'.$view['height'];$probe=false;
        foreach($checks as $check){
            if(!is_array($check)||($check['page']??null)!==$page||($check['device']??null)!==$device)return null;
            if(($check['channel']??null)==='observer'&&($check['kind']??null)==='page_probe_complete'&&($check['status']??null)==='passed')$probe=true;
        }
        if(!$probe)return null;
        $rows=[];$seen=[];$identity_complete=true;$native_inventories=[];
        foreach($raw['instances'] as $row){
            if(!is_array($row))return null;
            $doc=$row['document_id']??null;$object=$row['object_id']??null;$element=$row['element_id']??null;$ordinal=$row['instance_ordinal']??null;
            $geometry=$row['geometry']??null;$identity=$row['identity_complete']??null;
            if(($doc!==null&&(!is_int($doc)||$doc<=0))||($object!==null&&(!is_int($object)||$object<=0))||
                !is_string($element)||!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$element)||!is_int($ordinal)||$ordinal<1||$ordinal>1000||
                !is_bool($identity)||($identity&&$doc===null)||($row['rendered']??null)!==true||
                !array_key_exists('visible',$row)||($row['visible']!==null&&!is_bool($row['visible']))||
                !is_bool($row['accessibility_hidden']??null)||!is_array($geometry))return null;
            foreach(['width','height'] as $dimension)
                if(!is_int($geometry[$dimension]??null)||$geometry[$dimension]<0||$geometry[$dimension]>10000000)return null;
            $key=hash('sha256',wp_json_encode([$doc,$element,$object,$ordinal]));
            if(isset($seen[$key]))return null;
            $seen[$key]=true;$identity_complete=$identity_complete&&$identity;
            $binding=$row['native_binding']??null;
            if($binding!==null){
                if(!is_array($binding)||!$identity||!is_string($binding['component_key']??null)||
                    !preg_match('/^[a-f0-9]{64}$/D',$binding['component_key'])||
                    !is_string($binding['definition_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$binding['definition_digest']))return null;
                $binding=self::qualify_native_binding($doc,$element,$binding,$native_inventories);
            }
            $rows[]=['document_id'=>$doc,'element_id'=>$element,'object_id'=>$object,'instance_ordinal'=>$ordinal,
                'identity_complete'=>$identity,'native_binding'=>$binding,'rendered'=>true,'visible'=>$row['visible'],
                'geometry'=>['width'=>$geometry['width'],'height'=>$geometry['height']],
                'accessibility_hidden'=>$row['accessibility_hidden']];
        }
        if($raw['complete']&&(!$identity_complete||count($rows)!==$raw['total']))return null;
        $page_layer_stack=null;
        if(array_key_exists('page_layer_stack',$raw)){
            $page_layer_stack=self::normalize_page_layer_stack($raw['page_layer_stack'],$page,$device,is_string($lang)?$lang:null);
            if($page_layer_stack===null)return null;
        }
        $recheck=$input['recheck']??[];
        if(!is_array($recheck))return null;
        $generation=$recheck['generation']??null;$scope=$recheck['scope_digest']??null;
        if(($generation!==null&&(!is_string($generation)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$generation)))||
            ($scope!==null&&(!is_string($scope)||!preg_match('/^[a-f0-9]{64}$/D',$scope)))||
            (isset($recheck['page'])&&$recheck['page']!==$page))return null;
        $source=null;
        if(array_key_exists('raw_html',$raw)){
            $source=self::normalize_raw_html($raw['raw_html'],$checks);
            if($source===null)return null;
            if($source['available']){
                $component_alignment=self::align_component_source($source,$rows,$raw['complete'],$native_inventories);
                if($component_alignment===null)return null;
                $source['component_alignment']=$component_alignment;
                if(isset($raw['raw_html']['decision_source'])||isset($raw['raw_html']['decision_dom'])){
                    $decisions=self::normalize_render_decisions($raw['raw_html']['decision_source']??null,
                        $raw['raw_html']['decision_dom']??null,$native_inventories);
                    if($decisions===null)return null;
                    $source['render_decisions']=self::compare_render_decision_counts($decisions,$source);
                }
            }
            if(($source['location_alignment']['receipt_bound']??false)===true){
                $top=self::normalize_native_location_marker(['state'=>'present','evidence'=>$input['elementor_evidence']??null]);
                if($top!==$source['native_source'])return null;
            }
        }
        $filter_providers=null;
        if(array_key_exists('filter_providers',$raw)){
            $filter_providers=self::normalize_filter_providers($raw['filter_providers'],$checks);
            if($filter_providers===null)return null;
        }
        $filter_indexer=null;
        if(array_key_exists('filter_indexer',$raw)){
            $filter_indexer=self::normalize_filter_indexer($raw['filter_indexer'],$checks);
            if($filter_indexer===null)return null;
        }
        $filter_indexer_rules=null;
        if(array_key_exists('filter_indexer_rules',$raw)){
            $filter_indexer_rules=self::normalize_filter_indexer($raw['filter_indexer_rules'],$checks,true);
            if($filter_indexer_rules===null)return null;
        }
        $filter_hierarchy=null;
        if(array_key_exists('filter_hierarchy',$raw)){
            $filter_hierarchy=self::normalize_filter_hierarchy($raw['filter_hierarchy'],$checks);
            if($filter_hierarchy===null)return null;
        }
        $filter_events=null;
        if(array_key_exists('filter_events',$raw)){
            $filter_events=self::normalize_filter_events($raw['filter_events'],$checks);
            if($filter_events===null)return null;
        }
        $listing_results=null;
        if(array_key_exists('listing_results',$raw)){
            $listing_results=self::normalize_listing_results($raw['listing_results'],$checks);
            if($listing_results===null)return null;
        }
        $direct_listing_transport=null;
        if(array_key_exists('direct_listing_transport',$raw)){
            $direct_listing_transport=self::normalize_direct_listing_transport($raw['direct_listing_transport'],$checks,$listing_results);
            if($direct_listing_transport===null)return null;
        }else{
            foreach($checks as $check)if(($check['channel']??null)==='listing'&&
                in_array($check['kind']??null,['native_direct_transport_generation','native_direct_transport_coverage','native_direct_policy_coverage'],true))return null;
        }
        return ['contract'=>self::COMPONENT_CONTRACT,'page'=>$page,'at'=>$at,'device'=>$device,
            'context'=>['language'=>$lang,'viewport'=>['width'=>$view['width'],'height'=>$view['height']],'phase'=>$phase],
            'generation'=>$generation,'scope_digest'=>$scope,'complete'=>$raw['complete'],
            'total'=>$raw['total'],'instances'=>$rows,'listing_results'=>$listing_results,'filter_providers'=>$filter_providers,'filter_events'=>$filter_events,'filter_indexer'=>$filter_indexer,'filter_indexer_rules'=>$filter_indexer_rules,'filter_hierarchy'=>$filter_hierarchy,'raw_html'=>$source,'direct_listing_transport'=>$direct_listing_transport,'page_layer_stack'=>$page_layer_stack,'certifies_behavior'=>false];
    }

    /** Validate the bounded Elementor server trace marker without granting coverage. */
    private static function normalize_runtime_trace_marker($marker):?array {
        if(!is_array($marker)||!in_array($marker['state']??null,['absent','invalid','present'],true))return null;
        if($marker['state']!=='present')return ['state'=>$marker['state']];
        $raw=$marker['evidence']??null;
        if(!is_array($raw)||($raw['contract']??null)!=='mad4b.elementor-runtime-document-trace.v1'||
            !is_string($raw['request_id_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$raw['request_id_sha256'])||
            !is_string($raw['route_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$raw['route_sha256'])||
            !is_bool($raw['trace_complete']??null)||!is_bool($raw['overflow']??null)||
            !is_int($raw['event_count']??null)||$raw['event_count']<0||$raw['event_count']>200||
            !is_array($raw['events']??null)||!array_is_list($raw['events'])||count($raw['events'])!==$raw['event_count']||
            !is_array($raw['unclosed_sequences']??null)||!array_is_list($raw['unclosed_sequences'])||
            !is_array($raw['rendered_documents']??null)||!array_is_list($raw['rendered_documents'])||
            !is_int($raw['stack_depth']??null)||$raw['stack_depth']<0||$raw['stack_depth']>32||
            ($raw['php_callsite_verified']??null)!==false||($raw['dom_correlation_verified']??null)!==false||
            ($raw['coverage_complete']??null)!==false||($raw['absence_proven']??null)!==false||
            ($raw['authorizing']??null)!==false)return null;
        $language=$raw['language']??null;
        if($language!==null&&(!is_string($language)||!preg_match('/^[A-Za-z]{2,8}(?:[-_][A-Za-z0-9]{1,8}){0,5}$/D',$language)))return null;
        $events=[];$seen=[];$unclosed=[];$rendered=[];$previous=0;
        foreach($raw['events'] as $event){
            if(!is_array($event)||!is_int($event['sequence']??null)||$event['sequence']<1||
                $event['sequence']<=$previous||!is_int($event['document_id']??null)||$event['document_id']<1||
                !is_int($event['depth']??null)||$event['depth']<0||$event['depth']>31||
                !in_array($event['invocation_kind']??null,['root_document_render','nested_document_render'],true)||
                !in_array($event['state']??null,['pending','incomplete_unclosed_nested_document','builder_content_pipeline_completed'],true)||
                !is_bool($event['builder_content_pipeline_completed']??null)||
                $event['builder_content_pipeline_completed']!==($event['state']==='builder_content_pipeline_completed')||
                ($event['php_callsite']??null)!=='not_exposed_by_native_hook'||($event['dom_match']??null)!=='not_observed'||
                ($event['authorizing']??null)!==false||!is_bool($event['excerpt']??null)||
                !is_string($event['started_at']??null)||strtotime($event['started_at'])===false||
                !is_string($event['runtime_method']??null)||$event['runtime_method']!=='elementor/frontend/before_get_builder_content'||
                !is_string($event['completion_hook']??null)||$event['completion_hook']!=='elementor/frontend/get_builder_content')return null;
            $parent=$event['parent_sequence']??null;$parent_id=$event['parent_document_id']??null;
            if($parent===null){
                if($parent_id!==null||$event['depth']!==0||$event['invocation_kind']!=='root_document_render')return null;
            }else{
                if(!is_int($parent)||!isset($seen[$parent])||!is_int($parent_id)||$parent_id!==$seen[$parent]['document_id']||
                    $event['depth']!==$seen[$parent]['depth']+1||$event['invocation_kind']!=='nested_document_render')return null;
            }
            $event_language=$event['language']??null;$event_route=$event['route_sha256']??null;
            if(($event_language!==null&&(!is_string($event_language)||!preg_match('/^[A-Za-z]{2,8}(?:[-_][A-Za-z0-9]{1,8}){0,5}$/D',$event_language)))||
                ($event_route!==null&&(!is_string($event_route)||!preg_match('/^[a-f0-9]{64}$/D',$event_route)||!hash_equals($raw['route_sha256'],$event_route))))return null;
            $post_type=$event['document_post_type']??null;$template_type=$event['template_type']??null;
            if(($post_type!==null&&(!is_string($post_type)||strlen($post_type)>80))||
                ($template_type!==null&&(!is_string($template_type)||strlen($template_type)>80)))return null;
            $clean=['sequence'=>$event['sequence'],'document_id'=>$event['document_id'],
                'document_post_type'=>$post_type,'template_type'=>$template_type,
                'parent_sequence'=>$parent,'parent_document_id'=>$parent_id,'depth'=>$event['depth'],
                'invocation_kind'=>$event['invocation_kind'],'excerpt'=>$event['excerpt'],
                'language'=>is_string($event['language']??null)?$event['language']:null,
                'route_sha256'=>is_string($event['route_sha256']??null)?$event['route_sha256']:null,
                'started_at'=>$event['started_at'],'runtime_method'=>$event['runtime_method'],
                'completion_hook'=>$event['completion_hook'],'state'=>$event['state'],
                'builder_content_pipeline_completed'=>$event['builder_content_pipeline_completed'],
                'dom_match'=>'not_observed','php_callsite'=>'not_exposed_by_native_hook','authorizing'=>false];
            if($clean['language']!==null&&!preg_match('/^[A-Za-z]{2,8}(?:[-_][A-Za-z0-9]{1,8}){0,5}$/D',$clean['language']))return null;
            if($clean['route_sha256']!==null&&!preg_match('/^[a-f0-9]{64}$/D',$clean['route_sha256']))return null;
            if($event['state']==='builder_content_pipeline_completed'){
                if(!is_string($event['completed_at']??null)||strtotime($event['completed_at'])===false||
                    !is_bool($event['with_css']??null))return null;
                $clean['completed_at']=$event['completed_at'];$clean['with_css']=$event['with_css'];
                if(!in_array($event['document_id'],$rendered,true))$rendered[]=$event['document_id'];
            }else $unclosed[]=$event['sequence'];
            $events[]=$clean;$seen[$event['sequence']]=$clean;$previous=$event['sequence'];
        }
        $claimed_unclosed=$raw['unclosed_sequences'];
        if($claimed_unclosed!==$unclosed||$raw['rendered_documents']!==$rendered||
            $raw['trace_complete']!==(!$raw['overflow']&&!$unclosed&&$raw['stack_depth']===0))return null;
        return ['state'=>'present','evidence'=>[
            'contract'=>$raw['contract'],'request_id_sha256'=>$raw['request_id_sha256'],'route_sha256'=>$raw['route_sha256'],
            'language'=>$language,'events'=>$events,'event_count'=>count($events),
            'unclosed_sequences'=>$unclosed,'stack_depth'=>$raw['stack_depth'],'overflow'=>$raw['overflow'],
            'trace_complete'=>$raw['trace_complete'],'rendered_documents'=>$rendered,
            'php_callsite_verified'=>false,'dom_correlation_verified'=>false,
            'coverage_complete'=>false,'absence_proven'=>false,'authorizing'=>false]];
    }

    private static function align_runtime_trace(array $source,array $dom):array {
        if(($source['state']??null)==='absent'&&($dom['state']??null)==='absent')
            return ['status'=>'not_observed','receipt_bound'=>false,'trace_complete'=>false];
        if(($source['state']??null)!=='present'||($dom['state']??null)!=='present')
            return ['status'=>'missing_or_invalid_copy','receipt_bound'=>false,'trace_complete'=>false];
        $bound=$source['evidence']===$dom['evidence'];
        return ['status'=>$bound?($source['evidence']['trace_complete']?'request_bound_complete':'request_bound_incomplete'):'source_dom_mismatch',
            'receipt_bound'=>$bound,'trace_complete'=>$bound&&$source['evidence']['trace_complete']===true,
            'event_count'=>$bound?$source['evidence']['event_count']:0];
    }

    /** Independently derive marker differences; raw markup is never persisted. */
    private static function normalize_raw_html($raw,array $checks):?array {
        if(!is_array($raw)||($raw['contract']??null)!=='mad4b.raw-html-observation.v1'||
            !is_bool($raw['available']??null)||!is_bool($raw['complete']??null))return null;
        $result=['contract'=>$raw['contract'],'available'=>$raw['available'],'complete'=>false,
            'absence_proven'=>false,'certifies_behavior'=>false];
        if($raw['available']){
            $hash=$raw['response_sha256']??null;$bytes=$raw['response_bytes']??null;
            if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||
                !is_int($bytes)||$bytes<1||$bytes>4194304)return null;
            $maps=[];
            foreach(['source','dom'] as $phase){
                $part=$raw[$phase]??null;
                if(!is_array($part)||!is_bool($part['complete']??null)||!is_bool($part['truncated']??null)||
                    !is_int($part['malformed']??null)||$part['malformed']<0||$part['malformed']>260000||
                    !is_array($part['rows']??null)||!array_is_list($part['rows'])||count($part['rows'])>1000||
                    $part['complete']!==(!$part['truncated']&&!$part['malformed']))return null;
                $map=[];$total=0;
                foreach($part['rows'] as $row){
                    $key=$row['key']??null;$count=$row['count']??null;
                    if(!is_array($row)||!is_string($key)||!preg_match('/^(?:document|filter|query):([1-9][0-9]{0,15})$|^(?:component|location):([1-9][0-9]{0,15}):[a-zA-Z0-9_-]{1,100}$|^filter_binding:([1-9][0-9]{0,15}):[a-zA-Z0-9_-]{1,80}:[a-zA-Z0-9_-]{1,80}$|^binding:([1-9][0-9]{0,15}):[a-zA-Z0-9_-]{1,100}:[a-f0-9]{64}:[a-f0-9]{64}$/D',$key,$matches)||
                        (float)(($matches[1]??'')?: (($matches[2]??'')?:(($matches[3]??'')?:($matches[4]??''))))>9007199254740991||
                        !is_int($count)||$count<1||$count>2000||isset($map[$key]))return null;
                    $total+=$count;if($total>8000)return null;
                    $map[$key]=$count;
                }
                ksort($map,SORT_STRING);$maps[$phase]=$map;
                $result[$phase]=['complete'=>$part['complete'],'truncated'=>$part['truncated'],
                    'malformed'=>$part['malformed'],'rows'=>[]];
                foreach($map as $key=>$count)$result[$phase]['rows'][]=['key'=>$key,'count'=>$count];
            }
            $delta=['shared'=>0,'source_only'=>0,'dom_only'=>0,'count_changed'=>0];
            foreach($maps['source'] as $key=>$count){
                if(!isset($maps['dom'][$key]))$delta['source_only']++;
                elseif($maps['dom'][$key]!==$count)$delta['count_changed']++;
                else $delta['shared']++;
            }
            foreach($maps['dom'] as $key=>$count)if(!isset($maps['source'][$key]))$delta['dom_only']++;
            foreach($delta as $key=>$value)if(($raw['comparison'][$key]??null)!==$value)return null;
            $result['comparison']=$delta;
            $result['response_sha256']=$hash;$result['response_bytes']=$bytes;
            $result['complete']=$result['source']['complete']&&$result['dom']['complete'];
            if(array_key_exists('freshness_source',$raw)||array_key_exists('freshness_dom',$raw)){
                $markers=[];
                foreach(['freshness_source','freshness_dom'] as $phase){
                    $m=$raw[$phase]??null;
                    if(!is_array($m)||!in_array($m['state']??null,['absent','invalid','present'],true))return null;
                    if($m['state']!=='present'){$markers[]=['state'=>$m['state']];continue;}
                    $e=$m['evidence']??null;
                    if(!is_array($e)||($e['contract']??null)!=='mad4b.origin-response-freshness.v1'||
                        !is_string($e['path_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$e['path_digest'])||
                        !is_int($e['request_started_ms']??null)||!is_int($e['rendered_ms']??null)||
                        $e['request_started_ms']<1||$e['rendered_ms']>9007199254740991||
                        $e['rendered_ms']<$e['request_started_ms']||$e['rendered_ms']-$e['request_started_ms']>300000)return null;
                    $markers[]=['state'=>'present','evidence'=>array_intersect_key($e,array_flip(['contract','path_digest','request_started_ms','rendered_ms']))];
                }
                $bound=$markers[0]['state']==='present'&&$markers[0]===$markers[1];
                $result['response_freshness']=['receipt_bound'=>$bound]+($bound?$markers[0]['evidence']:[]);
            }

            if(array_key_exists('runtime_trace_source',$raw)||array_key_exists('runtime_trace_dom',$raw)||array_key_exists('runtime_trace_alignment',$raw)){
                $runtime_source=self::normalize_runtime_trace_marker($raw['runtime_trace_source']??null);
                $runtime_dom=self::normalize_runtime_trace_marker($raw['runtime_trace_dom']??null);
                if($runtime_source===null||$runtime_dom===null)return null;
                $runtime_alignment=self::align_runtime_trace($runtime_source,$runtime_dom);
                $claimed=$raw['runtime_trace_alignment']??null;
                if(!is_array($claimed)||($claimed['status']??null)!==$runtime_alignment['status']||
                    ($claimed['receipt_bound']??null)!==$runtime_alignment['receipt_bound']||
                    ($claimed['trace_complete']??null)!==$runtime_alignment['trace_complete']||
                    (($claimed['event_count']??0)!==($runtime_alignment['event_count']??0)))return null;
                $result['runtime_trace_source']=$runtime_source;
                $result['runtime_trace_dom']=$runtime_dom;
                $result['runtime_trace_alignment']=$runtime_alignment;
            }

            if(array_key_exists('native_source',$raw)||array_key_exists('native_dom',$raw)||array_key_exists('location_alignment',$raw)){
                $native_source=self::normalize_native_location_marker($raw['native_source']??null);
                $native_dom=self::normalize_native_location_marker($raw['native_dom']??null);
                if($native_source===null||$native_dom===null)return null;
                $alignment=self::align_native_location_markers($maps,$result['complete'],$native_source,$native_dom);
                $claimed=$raw['location_alignment']??null;
                if(!is_array($claimed)||($claimed['status']??null)!==$alignment['status']||
                    ($claimed['receipt_bound']??null)!==$alignment['receipt_bound']||
                    ($claimed['locations']??null)!==$alignment['locations'])return null;
                $observed=[];
                foreach($checks as $check)
                    if(($check['channel']??null)==='source'&&($check['kind']??null)==='native_location_source_dom_alignment'&&
                        ($check['component']??null)==='page')$observed[]=$check['status']??null;
                if($observed!==($alignment['status']==='not_applicable'?[]:[$alignment['status']]))return null;
                $result['native_source']=$native_source;$result['native_dom']=$native_dom;
                $result['location_alignment']=$alignment;
            }

        }
        if($raw['complete']!==$result['complete'])return null;
        $observed=[];
        foreach($checks as $check)
            if(($check['channel']??null)==='source'&&($check['kind']??null)==='raw_navigation_evidence'&&
                ($check['component']??null)==='page')$observed[]=$check['status']??null;
        if($observed!==[$result['complete']?'passed':'unknown'])return null;
        return $result;
    }

    /**
     * Join authored native revision, response identity and live observations.
     * Repeated listing instances are compared as multisets, never paired
     * by an ordinal across two snapshots. Hidden is an observed CSS state,
     * not a native deny decision. No missing element proves a condition.
     */
    private static function align_component_source(array $raw,array $instances,bool $instances_complete,array &$inventories):?array {
        $groups=[];$counts=['source'=>[],'dom'=>[]];$bound=['source'=>[],'dom'=>[]];
        foreach(['source','dom'] as $phase){
            foreach($raw[$phase]['rows'] as $row){
                $key=$row['key'];
                if(preg_match('/^component:([1-9][0-9]*):([a-zA-Z0-9_-]+)$/D',$key,$m))
                    $counts[$phase][$m[1].':'.$m[2]]=$row['count'];
                elseif(preg_match('/^binding:([1-9][0-9]*):([a-zA-Z0-9_-]+):([a-f0-9]{64}):([a-f0-9]{64})$/D',$key,$m)){
                    $base=$m[1].':'.$m[2];
                    $bound[$phase][$base]=($bound[$phase][$base]??0)+$row['count'];
                    $groups[$key]['document_id']=(int)$m[1];$groups[$key]['element_id']=$m[2];
                    $groups[$key]['binding']=['component_key'=>$m[3],'definition_digest'=>$m[4]];
                    $groups[$key][$phase]=$row['count'];
                }
            }
            foreach($bound[$phase] as $base=>$count)
                if($raw[$phase]['complete']&&$count>($counts[$phase][$base]??0))return null;
        }
        $live=[];
        foreach($instances as $row){
            $binding=$row['native_binding']??null;
            if(!is_array($binding))continue;
            $key='binding:'.$row['document_id'].':'.$row['element_id'].':'.$binding['component_key'].':'.$binding['definition_digest'];
            if(!isset($live[$key]))$live[$key]=['total'=>0,'visible'=>0,'hidden'=>0,'indeterminate'=>0];
            $live[$key]['total']++;
            $state=$row['visible']===true?'visible':($row['visible']===false?'hidden':'indeterminate');
            $live[$key][$state]++;
            if(!isset($groups[$key]))$groups[$key]=['document_id'=>$row['document_id'],'element_id'=>$row['element_id'],
                'binding'=>['component_key'=>$binding['component_key'],'definition_digest'=>$binding['definition_digest']]];
        }
        ksort($groups,SORT_STRING);
        $summary=['current'=>0,'stale'=>0,'unresolved'=>0,'transitions'=>0,'visible'=>0,'hidden'=>0,'indeterminate'=>0];
        $rows=[];$truncated=false;
        foreach($groups as $key=>$group){
            if(count($rows)>=1000){$truncated=true;break;}
            $binding=self::qualify_native_binding($group['document_id'],$group['element_id'],$group['binding'],$inventories);
            $s=$group['source']??0;$d=$group['dom']??0;
            $actual=$live[$key]??['total'=>0,'visible'=>0,'hidden'=>0,'indeterminate'=>0];
            $state='UNRESOLVED';
            if($binding['state']==='stale_or_mismatched_definition'){$state='STALE_DEFINITION';$summary['stale']++;}
            elseif($binding['state']!=='current_definition_matched'||!$raw['complete']||!$instances_complete||$d!==$actual['total'])
                $summary['unresolved']++;
            else{
                $summary['current']++;
                if($s!==$d){
                    $state=$s===0?'DOM_ONLY':($d===0?'SOURCE_ONLY':'INSTANCE_COUNT_CHANGED');
                    $summary['transitions']++;
                }else $state='CURRENT_MARKER_MATCHED';
                foreach(['visible','hidden','indeterminate'] as $k)$summary[$k]+=$actual[$k];
            }
            $rows[]=['document_id'=>$group['document_id'],'element_id'=>$group['element_id'],
                'native_binding'=>$binding,'source_count'=>$s,'dom_count'=>$d,'observed_visibility'=>$actual,'state'=>$state];
        }
        $unbound=0;
        foreach($counts as $phase=>$values)foreach($values as $key=>$n)$unbound+=max(0,$n-($bound[$phase][$key]??0));
        return ['contract'=>'mad4b.component-source-alignment.v1','rows'=>$rows,'summary'=>$summary,
            'unbound_occurrences'=>$unbound,'truncated'=>$truncated,
            'complete_marker_inventory'=>$raw['complete']&&$instances_complete&&!$truncated&&!$unbound&&!$summary['unresolved']&&!$summary['stale'],
            'certifies_visibility_policy'=>false,'certifies_data_behavior'=>false,'absence_proven'=>false];
    }

    /** Rebind actual native final gates to current authored definitions.
     * An ancestor deny suppresses buffered children even when their local
     * should_render was true. Do not infer a provider-specific cause. */
    private static function normalize_render_decisions($source,$dom,array &$inventories):?array {
        $markers=[];
        foreach([$source,$dom] as $marker){
            if(!is_array($marker)||!in_array($marker['state']??null,['absent','invalid','present'],true))return null;
            if($marker['state']!=='present'){$markers[]=['state'=>$marker['state']];continue;}
            $e=$marker['evidence']??null;
            if(!is_array($e)||($e['contract']??null)!=='mad4b.native-component-render-decisions.v1'||
                !is_bool($e['complete']??null)||!is_string($e['rendered_at']??null)||
                !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+]00:00)$/D',$e['rendered_at'])||
                strtotime($e['rendered_at'])===false||!is_array($e['rows']??null)||!array_is_list($e['rows'])||
                !$e['rows']||count($e['rows'])>500)return null;
            $rows=[];
            foreach($e['rows'] as $r){
                if(!is_array($r))return null;
                $attempt=$r['attempt']??null;$parent=$r['parent_attempt']??null;
                if($attempt!==count($rows)+1||!array_key_exists('parent_attempt',$r)||
                    ($parent!==null&&(!is_int($parent)||$parent<1||$parent>=$attempt))||
                    !is_int($r['document_id']??null)||$r['document_id']<1||$r['document_id']>9007199254740991||
                    !is_string($r['element_id']??null)||!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$r['element_id'])||
                    !is_string($r['component_key']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['component_key'])||
                    !is_string($r['definition_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['definition_digest'])||
                    !in_array($r['decision']??null,['allow','deny','unknown'],true)||
                    !is_bool($r['completed']??null)||!is_bool($r['lineage_complete']??null)||
                    (!$r['completed']&&$r['decision']!=='unknown')||
                    !in_array($r['input_gate']??'unknown',['allow','deny','unknown'],true)||
                    !in_array($r['guard']??'unknown',['unknown','shared_false_guard_present','shared_false_guard_absent'],true)||
                    !is_int($r['condition_calls']??0)||($r['condition_calls']??0)<0||($r['condition_calls']??0)>100||
                    !is_bool($r['condition_observation_truncated']??false)||
                    !in_array($r['field_output']??'not_observed',['not_observed','empty_suppressed','fallback_selected','primary_selected','unresolved'],true)||
                    !is_int($r['field_observations']??0)||($r['field_observations']??0)<0||($r['field_observations']??0)>2||
                    (in_array($r['field_output']??'not_observed',['empty_suppressed','fallback_selected','primary_selected'],true)&&
                        (($r['field_observations']??0)!==1||!$r['completed'])))return null;
                $rows[]=['attempt'=>$attempt,'parent_attempt'=>$parent,'document_id'=>$r['document_id'],
                    'element_id'=>$r['element_id'],'component_key'=>$r['component_key'],'definition_digest'=>$r['definition_digest'],
                    'decision'=>$r['decision'],'completed'=>$r['completed'],'lineage_complete'=>$r['lineage_complete'],
                    'input_gate'=>$r['input_gate']??'unknown','guard'=>$r['guard']??'unknown','condition_calls'=>$r['condition_calls']??0,
                    'condition_observation_truncated'=>$r['condition_observation_truncated']??false,
                    'field_output'=>$r['field_output']??'not_observed','field_observations'=>$r['field_observations']??0];
            }
            $markers[]=['state'=>'present','evidence'=>['contract'=>$e['contract'],'rendered_at'=>$e['rendered_at'],
                'complete'=>$e['complete'],'rows'=>$rows]];
        }
        $result=['contract'=>'mad4b.native-render-decision-alignment.v1','state'=>'UNRESOLVED',
            'receipt_bound'=>false,'rows'=>[],'summary'=>['allow'=>0,'deny'=>0,'ancestor_deny'=>0,'unknown'=>0,'stale'=>0],
            'certifies_condition_cause'=>false,'certifies_css_visibility'=>false,'absence_proven'=>false];
        if($markers[0]['state']==='absent'&&$markers[1]['state']==='absent')return array_replace($result,['state'=>'NOT_OBSERVED']);
        if($markers[0]['state']!=='present'||$markers[0]!==$markers[1])return $result;
        $result['receipt_bound']=true;
        $result['rendered_at']=$markers[0]['evidence']['rendered_at'];
        $effective=[];
        foreach($markers[0]['evidence']['rows'] as $row){
            $binding=self::qualify_native_binding($row['document_id'],$row['element_id'],$row,$inventories);
            $parent=$row['parent_attempt'];$state='unknown';
            if($binding['state']==='stale_or_mismatched_definition')$state='stale';
            elseif($binding['state']==='current_definition_matched'&&$row['completed']&&$row['lineage_complete']){
                $native=$inventories[$row['document_id']][$row['component_key']]??null;
                $prior=$parent===null?null:($result['rows'][$parent-1]??null);
                // Same-document parent must match the authored parent identity.
                $lineage=$native!==null&&($parent===null?($native['parent_key']??null)===null:
                    ($prior&&($prior['document_id']!==$row['document_id']?
                        ($native['parent_key']??null)===null:($native['parent_key']??null)===$prior['component_key'])));
                $ancestor=$parent===null?'allow':($effective[$parent]??'unknown');
                if($lineage){
                    if($row['decision']==='deny')$state='deny';
                    elseif(in_array($ancestor,['deny','ancestor_deny'],true))$state='ancestor_deny';
                    elseif($ancestor==='allow'&&$row['decision']==='allow')$state='allow';
                }
            }
            $effective[$row['attempt']]=$state;
            $result['summary'][$state]++;
            $origin='UNRESOLVED';
            if(in_array($state,['allow','deny','ancestor_deny'],true)){
                if($state==='ancestor_deny')$origin='ANCESTOR_SUPPRESSION';
                elseif($row['input_gate']==='allow'&&$row['decision']==='deny')
                    $origin='FILTER_SUPPRESSED_NATIVE_ALLOW';
                elseif($row['input_gate']==='deny'&&$row['decision']==='allow')
                    $origin='FILTER_ALLOWED_NATIVE_DENY';
                elseif($row['input_gate']==='deny'&&$row['decision']==='deny')
                    $origin='NATIVE_INPUT_DENY_PRESERVED';
                elseif($row['input_gate']==='allow'&&$row['decision']==='allow')
                    $origin='NATIVE_INPUT_ALLOW_PRESERVED';
            }
            $local_qualified=$binding['state']==='current_definition_matched'&&$row['completed']&&
                in_array($row['decision'],['allow','deny'],true);
            $local_transition='UNRESOLVED';
            if($local_qualified&&$row['input_gate']!=='unknown'){
                if($row['input_gate']==='allow')$local_transition=$row['decision']==='deny'?'FILTER_SUPPRESSED_NATIVE_ALLOW':'NATIVE_INPUT_ALLOW_PRESERVED';
                else $local_transition=$row['decision']==='allow'?'FILTER_ALLOWED_NATIVE_DENY':'NATIVE_INPUT_DENY_PRESERVED';
            }
            $native_type=$inventories[$row['document_id']][$row['component_key']]['type']??null;
            $field_state='UNRESOLVED';
            if($local_qualified&&$native_type==='jet-listing-dynamic-field'&&$row['field_observations']===1){
                $field_map=[
                    'empty_suppressed'=>'NATIVE_EMPTY_SUPPRESSED',
                    'fallback_selected'=>'NATIVE_FALLBACK_SELECTED',
                    'primary_selected'=>'NATIVE_PRIMARY_SELECTED',
                ];
                $field_state=is_string($row['field_output'])&&isset($field_map[$row['field_output']])?$field_map[$row['field_output']]:'UNRESOLVED';
            }
            $result['rows'][]=$row+['effective_gate'=>$state,'gate_transition'=>$origin,
                'local_decision_qualified'=>$local_qualified,'local_gate_transition'=>$local_transition,'native_field_state'=>$field_state,
                'certifies_fallback_output'=>false,
                'native_condition_invoked'=>$row['condition_calls']>0,
                'condition_guard_candidate'=>$row['condition_calls']>0&&$row['guard']==='shared_false_guard_present'&&$row['decision']==='deny',
                'certifies_provider_cause'=>false,'certifies_data_state'=>false];
        }
        $result['state']=$markers[0]['evidence']['complete']&&!$result['summary']['unknown']&&!$result['summary']['stale']?
            'OBSERVED_GATES_QUALIFIED':'PARTIAL';
        return $result;
    }

    /** Relate qualified native gate counts to raw response markers. A
     * mismatch may be a render-cache path or a missing wrapper; it does
     * not authorize remediation or prove a particular visibility rule. */
    private static function compare_render_decision_counts(array $decisions,array $source):array {
        $summary=['matched'=>0,'different'=>0,'unresolved'=>0];
        $groups=[];$markers=[];
        foreach($decisions['rows'] as $r){
            $key='binding:'.$r['document_id'].':'.$r['element_id'].':'.$r['component_key'].':'.$r['definition_digest'];
            if(!isset($groups[$key]))$groups[$key]=['allow'=>0,'deny'=>0,'ancestor_deny'=>0,'unknown'=>0,'stale'=>0];
            $groups[$key][$r['effective_gate']]++;
        }
        foreach($source['source']['rows']??[] as $row)
            if(str_starts_with($row['key'],'binding:'))$markers[$row['key']]=$row['count'];
        foreach($groups as $key=>$group){
            if($decisions['state']!=='OBSERVED_GATES_QUALIFIED'||!$source['source']['complete']||
                $group['unknown']||$group['stale']){$summary['unresolved']++;continue;}
            if(($markers[$key]??0)===$group['allow'])$summary['matched']++;
            else $summary['different']++;
        }
        foreach($markers as $key=>$count)if(!isset($groups[$key]))$summary['unresolved']++;
        return $decisions+['source_count_comparison'=>$summary,'certifies_output_coverage'=>false];
    }

    /** Normalize the public native marker only. No rule expressions or HTML. */
    private static function normalize_native_location_marker($marker):?array {
        if(!is_array($marker)||!in_array($marker['state']??null,['absent','invalid','present'],true))return null;
        if($marker['state']!=='present')return ['state'=>$marker['state']];
        $e=$marker['evidence']??null;
        if(!is_array($e)||($e['contract']??null)!=='mad4b.elementor-location-evidence.v1'||
            !is_string($e['rendered_at']??null)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+]00:00)$/D',$e['rendered_at'])||
            strtotime($e['rendered_at'])===false||!is_array($e['locations']??null)||!$e['locations']||count($e['locations'])>100)return null;
        $locations=[];
        foreach($e['locations'] as $location=>$row){
            if(!is_string($location)||!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$location)||!is_array($row)||
                !is_bool($row['complete']??null)||!is_bool($row['selection_complete']??null)||
                ($row['complete']&&!$row['selection_complete']))return null;
            $clean=[];
            foreach(['expected','printed'] as $key){
                $ids=$row[$key]??null;
                if(!is_array($ids)||!array_is_list($ids)||count($ids)>250)return null;
                $set=[];
                foreach($ids as $id){
                    if(!is_int($id)||$id<1||$id>9007199254740991||isset($set[$id]))return null;
                    $set[$id]=true;
                }
                $clean[$key]=array_keys($set);sort($clean[$key],SORT_NUMERIC);
            }
            $locations[$location]=$clean+['complete'=>$row['complete'],'selection_complete'=>$row['selection_complete']];
        }
        ksort($locations,SORT_STRING);
        return ['state'=>'present','evidence'=>['contract'=>$e['contract'],'rendered_at'=>$e['rendered_at'],'locations'=>$locations]];
    }

    private static function align_native_location_markers(array $maps,bool $complete,array $source,array $dom):array {
        $result=['status'=>'unknown','receipt_bound'=>false,'locations'=>[],'certifies_conditions'=>false];
        $groups=['source'=>[],'dom'=>[]];
        foreach($maps as $phase=>$map)foreach($map as $key=>$count)
            if(preg_match('/^location:([1-9][0-9]*):([a-zA-Z0-9_-]{1,80})$/D',$key,$m))
                $groups[$phase][$m[2]][(int)$m[1]]=$count;
        if($source['state']==='absent'&&$dom['state']==='absent'&&!$groups['source']&&!$groups['dom']){
            $result['status']=$complete?'not_applicable':'unknown';return $result;
        }
        if($source['state']!=='present'||$dom['state']!=='present'||$source!==$dom)return $result;
        $result['receipt_bound']=true;
        $rows=$source['evidence']['locations'];
        $keys=array_values(array_unique(array_merge(array_keys($rows),array_keys($groups['source']),array_keys($groups['dom']))));
        sort($keys,SORT_STRING);
        if(count($keys)>100)return $result;
        $failed=false;$unknown=false;
        foreach($keys as $location){
            $row=$rows[$location]??null;$s=$groups['source'][$location]??[];$d=$groups['dom'][$location]??[];
            $state='UNRESOLVED';
            if($complete&&$row&&$row['complete']&&$row['selection_complete']){
                $expected=$row['expected'];$printed=$row['printed'];
                $source_ids=array_keys($s);$dom_ids=array_keys($d);sort($source_ids,SORT_NUMERIC);sort($dom_ids,SORT_NUMERIC);
                if($expected!==$printed)$state='NATIVE_PRINT_DIFFERS';
                elseif($printed!==$source_ids||array_filter($s,static fn($v)=>$v!==1))$state='SOURCE_MARKER_DIFFERS';
                elseif($printed!==$dom_ids||array_filter($d,static fn($v)=>$v!==1))$state='DOM_TRANSITION';
                else $state=$expected?'CONSISTENT':'NATIVE_EMPTY';
            }
            $failed=$failed||in_array($state,['NATIVE_PRINT_DIFFERS','SOURCE_MARKER_DIFFERS'],true);
            $unknown=$unknown||in_array($state,['UNRESOLVED','DOM_TRANSITION'],true);
            $result['locations'][]=['location'=>$location,'state'=>$state];
        }
        $result['status']=$failed?'failed':($unknown?'unknown':'passed');
        return $result;
    }

    private static function normalize_direct_listing_transport($raw,array $checks,?array $listing):?array {
        if(!is_array($raw)||($raw['contract']??null)!=='mad4b.direct-listing-transport.v1'||
            !is_bool($raw['attached']??null)||!is_bool($raw['complete']??null)||
            !is_array($raw['groups']??null)||!array_is_list($raw['groups'])||count($raw['groups'])>250)return null;
        $result=array_intersect_key($raw,array_flip(['contract','attached','complete']));
        foreach(['sent','verified','stale','unresolved','pending','fragment_groups'] as $key){
            $v=$raw[$key]??null;if(!is_int($v)||$v<0||$v>1000)return null;$result[$key]=$v;
        }
        if($result['sent']!==$result['verified']+$result['stale']+$result['unresolved']+$result['pending'])return null;
        $groups=[];$sum=0;$unknown=false;$covered=true;
        foreach($raw['groups'] as $g){
            if(!is_array($g)||!in_array($g['state']??null,['covered','partial','unknown'],true)||
                !array_key_exists('pages',$g)||($g['pages']!==null&&(!is_int($g['pages'])||$g['pages']<1||$g['pages']>1000000))||
                !is_int($g['verified_pages']??null)||$g['verified_pages']<0||$g['verified_pages']>1000)return null;
            if($g['state']!=='unknown'&&($g['pages']===null||$g['verified_pages']<1||$g['verified_pages']>=$g['pages']||
                ($g['state']==='covered')!==($g['verified_pages']===$g['pages']-1)))return null;
            $sum+=$g['verified_pages'];$unknown=$unknown||$g['state']==='unknown';$covered=$covered&&$g['state']==='covered';
            $groups[]=array_intersect_key($g,array_flip(['pages','verified_pages','state']));
        }
        if($sum!==$result['verified']||count($groups)>$result['sent'])return null;
        $observed=0;$invalid=false;
        foreach($listing['groups']??[] as $row){
            $f=$row['fragment_context']??null;if(!$f)continue;
            $observed+=count($f['groups']);
            if(!$f['complete']||$f['invalid_items'])$invalid=true;
        }
        $consistent=$listing!==null&&!$invalid&&$observed===$result['fragment_groups'];
        $status=$result['stale']?'failed':(!$result['sent']?
            ($result['fragment_groups']||$observed?'unknown':'not_observed'):
            ($result['complete']&&$result['attached']&&!$result['pending']&&!$result['unresolved']&&
             !$unknown&&$groups&&$result['verified']===$result['sent']&&$result['fragment_groups']===$result['verified']&&$consistent?'passed':'unknown'));
        $coverage=$status==='passed'?($covered?'passed':'unknown'):$status;
        $policy_status='not_observed';$policy_groups=[];
        $policy_observed=$raw['policy_observed']??false;
        if(!is_bool($policy_observed))return null;
        if(array_key_exists('policy_groups',$raw)){
            if(!is_array($raw['policy_groups'])||!array_is_list($raw['policy_groups'])||count($raw['policy_groups'])!==count($groups))return null;
            $uncertain=$coverage!=='passed';$failed=false;
            foreach($raw['policy_groups'] as $i=>$g){
                if(!is_array($g)||!array_key_exists('batches',$g))return null;
                $batches=$g['batches'];
                if($batches===null){$uncertain=true;$policy_groups[]=['batches'=>null];continue;}
                if(!is_array($batches)||!array_is_list($batches)||count($batches)!==$groups[$i]['verified_pages']+1)return null;
                $rows=[];$signature=null;$total=0;
                foreach($batches as $j=>$b){
                    if(!is_array($b)||($b['page']??null)!==$j+1||!is_int($b['result_count']??null)||
                        $b['result_count']<0||$b['result_count']>1000||!array_key_exists('query_count',$b)||
                        ($b['query_count']!==null&&(!is_int($b['query_count'])||$b['query_count']<0||$b['query_count']>1000))||
                        !array_key_exists('policy_evidence',$b))return null;
                    $total+=$b['result_count'];if($total>1000)return null;
                    $policy=null;
                    if($b['policy_evidence']!==null){
                        if(!$policy_observed)return null;
                        $policy=self::normalize_listing_policy($b['policy_evidence'],$b,$status==='passed'?'passed':'unknown','single_page');
                        if($policy===null||isset($policy['term_scope']))return null;
                        $kinds=[];
                        foreach($policy as $key=>$v){
                            $kinds[$key]=$v['receipt']['kind']??$v['receipt']['kinds']??null;
                            if($v['status']==='failed')$failed=true;
                            elseif($v['status']!=='passed')$uncertain=true;
                        }
                        ksort($kinds);
                        if($signature!==null&&$signature!==$kinds)$uncertain=true;
                        $signature=$kinds;
                    }else $uncertain=true;
                    $rows[]=array_intersect_key($b,array_flip(['page','result_count','query_count']))+['policy_evidence'=>$policy];
                }
                $policy_groups[]=['batches'=>$rows];
            }
            if($policy_observed&&$coverage==='passed'){
                $native_counts=[];$policy_counts=[];
                foreach($listing['groups']??[] as $grid){
                    if(empty($grid['fragment_context']['groups']))continue;
                    $counts=[];
                    foreach($grid['page_context']['batches']??[] as $b){
                        if($b['local_count_status']!=='passed'||$b['local_identity_status']!=='passed')$uncertain=true;
                        $counts[]=[$b['page'],$b['result_count']];
                    }
                    $native_counts[]=wp_json_encode($counts);
                }
                foreach($policy_groups as $g){
                    $counts=[];
                    foreach($g['batches']??[] as $b)$counts[]=[$b['page'],$b['result_count']];
                    $policy_counts[]=wp_json_encode($counts);
                }
                sort($native_counts,SORT_STRING);sort($policy_counts,SORT_STRING);
                if($native_counts!==$policy_counts)$uncertain=true;
            }
            if($policy_observed)$policy_status=$status==='failed'?'failed':($coverage!=='passed'?'unknown':($failed?'failed':($uncertain?'unknown':'passed')));
        }elseif($policy_observed)return null;
        $result['policy_observed']=$policy_observed;$result['policy_groups']=$policy_groups;$result['policy_coverage_status']=$policy_status;
        foreach(['native_direct_transport_generation'=>$status,'native_direct_transport_coverage'=>$coverage,'native_direct_policy_coverage'=>$policy_status] as $kind=>$expected){
            $found=[];
            foreach($checks as $check)if(($check['channel']??null)==='listing'&&($check['kind']??null)===$kind&&($check['component']??null)==='page')$found[]=$check['status']??null;
            if($found!==($expected==='not_observed'?[]:[$expected]))$result['complete']=false;
        }
        if(!$consistent&&($result['sent']||$result['fragment_groups']||$observed))$result['complete']=false;
        return $result+['groups'=>$groups,'generation_status'=>$status,'coverage_status'=>$coverage,
            'certifies_database_snapshot'=>false,'certifies_result_semantics'=>false];
    }

    /** Keep bounded counts and independently recompute parity at ingestion.
     * This is count evidence, not proof of the identity/content of query items. */
    private static function normalize_filter_providers($raw,array $checks): ?array {
        if(!is_array($raw)||($raw['contract']??null)!=='mad4b.filter-provider-observation.v1'||
            !is_bool($raw['available']??null)||!is_bool($raw['complete']??null))return null;
        $result=['contract'=>$raw['contract'],'available'=>$raw['available'],'complete'=>$raw['complete']];
        foreach(['groups','ready','pending','missing','ambiguous','unresolved'] as $key){
            $v=$raw[$key]??null;
            if(!is_int($v)||$v<0||$v>250)return null;
            $result[$key]=$v;
        }
        if($result['groups']!==$result['ready']+$result['pending']+$result['missing']+$result['ambiguous']+$result['unresolved']||
            (!$result['available']&&$result['groups']!==0))return null;
        $status=!$result['complete']||$result['pending']||$result['missing']||$result['ambiguous']||$result['unresolved']?
            'unknown':($result['available']&&$result['groups']>0?'passed':'not_applicable');
        $observed=[];
        foreach($checks as $row)
            if(($row['channel']??null)==='filter'&&($row['kind']??null)==='native_filter_provider_readiness'&&
                ($row['component']??null)==='page')$observed[]=$row['status']??null;
        if($observed!==($status==='not_applicable'?[]:[$status]))$result['complete']=false;
        return $result+['status'=>$status,'certifies_filter_behavior'=>false];
    }

    /** Compare applied native indexer counts, not the latest global index.
     * No filter values or individual counts are retained. */
    private static function normalize_filter_indexer($raw,array $checks,bool $rules=false): ?array {
        if(!is_array($raw)||($raw['contract']??null)!==($rules?'mad4b.filter-indexer-rules.v1':'mad4b.filter-indexer-observation.v1')||
            !is_bool($raw['complete']??null))return null;
        $result=['contract'=>$raw['contract'],'complete'=>$raw['complete']];
        foreach(['filters','items','matched','mismatched','unresolved','pending_filters','unresolved_filters'] as $field){
            $v=$raw[$field]??null;
            $max=in_array($field,['filters','pending_filters','unresolved_filters'],true)?250:5000;
            if(!is_int($v)||$v<0||$v>$max)return null;
            $result[$field]=$v;
        }
        if($result['items']!==$result['matched']+$result['mismatched']+$result['unresolved']||
            $result['pending_filters']+$result['unresolved_filters']>$result['filters']||
            ($result['items']>0&&$result['filters']===$result['pending_filters']+$result['unresolved_filters']))return null;
        $status='unknown';
        if($result['complete']&&!$result['pending_filters']&&!$result['unresolved_filters']&&!$result['unresolved']){
            if($result['mismatched'])$status='failed';
            elseif($result['items']>0)$status='passed';
            elseif(!$result['filters'])$status='not_applicable';
        }
        $observed=[];
        foreach($checks as $row)
            if(($row['channel']??null)==='filter'&&($row['kind']??null)===($rules?'native_indexed_rule_parity':'native_indexed_counter_parity')&&
                ($row['component']??null)==='page')$observed[]=$row['status']??null;
        if($observed!==($status==='not_applicable'?[]:[$status]))$result['complete']=false;
        if($rules&&array_key_exists('effects',$raw)){
            if(!is_array($raw['effects']))return null;
            $effects=[];
            foreach(['matched','mismatched','external','unresolved'] as $field){
                $v=$raw['effects'][$field]??null;
                if(!is_int($v)||$v<0||$v>$result['items'])return null;
                $effects[$field]=$v;
            }
            if(array_sum($effects)!==$result['items']||
                $effects['matched']+$effects['mismatched']+$effects['external']>$result['matched'])return null;
            $effect_status='unknown';
            if($raw['complete']&&!$result['pending_filters']&&!$result['unresolved_filters']){
                if($effects['mismatched'])$effect_status='failed';
                elseif(!$effects['external']&&!$effects['unresolved']){
                    if($result['items']>0&&$effects['matched']===$result['items'])$effect_status='passed';
                    elseif(!$result['filters'])$effect_status='not_applicable';
                }
            }
            $observed_effect=[];
            foreach($checks as $row)
                if(($row['channel']??null)==='filter'&&($row['kind']??null)==='native_indexed_rule_effect'&&
                    ($row['component']??null)==='page')$observed_effect[]=$row['status']??null;
            if($observed_effect!==($effect_status==='not_applicable'?[]:[$effect_status]))$result['complete']=false;
            $result['effects']=$effects;
            $result['effect_status']=$effect_status;
            $result['certifies_interaction']=false;
        }
        return $result+['status'=>$status,'certifies_index_calculation'=>false];
    }

    /** Native hierarchy selection/level consistency, not request-to-parent provenance. */
    private static function normalize_filter_hierarchy($raw,array $checks): ?array {
        if(!is_array($raw)||($raw['contract']??null)!=='mad4b.filter-hierarchy-observation.v1'||
            !is_bool($raw['complete']??null))return null;
        $result=['contract'=>$raw['contract'],'complete'=>$raw['complete']];
        foreach(['instances','ready','pending','mismatched','unresolved'] as $field){
            $v=$raw[$field]??null;
            if(!is_int($v)||$v<0||$v>250)return null;
            $result[$field]=$v;
        }
        if($result['instances']!==$result['ready']+$result['pending']+$result['mismatched']+$result['unresolved'])return null;
        $events=null;
        if(($raw['events']??null)!==null){
            $e=$raw['events'];
            if(!is_array($e)||!is_bool($e['complete']??null))return null;
            $events=['complete'=>$e['complete']];
            foreach(['updates','completed','ambiguous','orphan','pending'] as $field){
                $v=$e[$field]??null;
                if(!is_int($v)||$v<0||$v>($field==='pending'?250:10000))return null;
                $events[$field]=$v;
            }
            if($events['completed']+2*$events['ambiguous']+$events['pending']>$events['updates'])return null;
        }
        $status='unknown';
        if($result['complete']&&!$result['pending']&&!$result['unresolved']){
            if($result['mismatched'])$status='failed';
            elseif(!$result['instances'])$status=($events&&($events['updates']||$events['orphan']))?'unknown':'not_applicable';
            elseif($events&&$events['complete']&&!$events['pending']&&!$events['ambiguous']&&!$events['orphan']&&
                $events['updates']===$events['completed']&&$result['ready']===$result['instances'])$status='passed';
        }
        $observed=[];
        foreach($checks as $row)
            if(($row['channel']??null)==='filter'&&($row['kind']??null)==='native_hierarchy_consistency'&&
                ($row['component']??null)==='page')$observed[]=$row['status']??null;
        if($observed!==($status==='not_applicable'?[]:[$status]))$result['complete']=false;
        $response_status='unknown';
        if($events&&array_key_exists('response_matched',$raw['events'])){
            foreach(['response_matched','response_mismatched','response_unresolved'] as $field){
                $v=$raw['events'][$field]??null;
                if(!is_int($v)||$v<0||$v>$events['completed'])return null;
                $events[$field]=$v;
            }
            if($events['response_matched']+$events['response_mismatched']+$events['response_unresolved']!==$events['completed'])return null;
            if($raw['complete']&&$events['complete']&&!$result['pending']&&!$events['pending']&&
                !$events['ambiguous']&&!$events['orphan']&&$events['updates']===$events['completed']){
                if(!$events['updates'])$response_status='not_observed';
                elseif($events['response_mismatched'])$response_status='failed';
                elseif(!$events['response_unresolved']&&$events['response_matched']===$events['completed'])$response_status='passed';
            }
            $response_checks=[];
            foreach($checks as $row)
                if(($row['channel']??null)==='filter'&&($row['kind']??null)==='native_hierarchy_response_parity'&&
                    ($row['component']??null)==='page')$response_checks[]=$row['status']??null;
            if($response_checks!==($response_status==='not_observed'?[]:[$response_status]))$result['complete']=false;
        }
        $parent_status='unknown';
        if($events&&array_key_exists('parent_binding',$raw['events'])){
            $binding=$raw['events']['parent_binding'];
            if(!is_array($binding)||!is_bool($binding['attached']??null))return null;
            $parent=['attached'=>$binding['attached']];
            foreach(['verified','stale','unresolved'] as $field){
                $v=$binding[$field]??null;
                if(!is_int($v)||$v<0||$v>$events['completed'])return null;
                $parent[$field]=$v;
            }
            if($parent['verified']+$parent['stale']+$parent['unresolved']!==$events['completed']||
                (!$parent['attached']&&($parent['verified']||$parent['stale'])))return null;
            if($raw['complete']&&$events['complete']&&!$result['pending']&&!$events['pending']&&
                !$events['ambiguous']&&!$events['orphan']&&$events['updates']===$events['completed']){
                if(!$events['updates'])$parent_status='not_observed';
                elseif($parent['attached']){
                    if($parent['stale'])$parent_status='failed';
                    elseif(!$parent['unresolved']&&$parent['verified']===$events['completed'])$parent_status='passed';
                }
            }
            $parent_checks=[];
            foreach($checks as $row)
                if(($row['channel']??null)==='filter'&&($row['kind']??null)==='native_hierarchy_parent_binding'&&
                    ($row['component']??null)==='page')$parent_checks[]=$row['status']??null;
            if($parent_checks!==($parent_status==='not_observed'?[]:[$parent_status]))$result['complete']=false;
            $events['parent_binding']=$parent;
        }
        return $result+['events'=>$events,'status'=>$status,'response_status'=>$response_status,'parent_status'=>$parent_status,'certifies_parent_query'=>false];
    }

    /** The updated event is lifecycle evidence only, not proof of DOM or data parity. */
    private static function normalize_filter_events($raw,array $checks): ?array {
        if(!is_array($raw)||($raw['contract']??null)!=='mad4b.filter-event-observation.v1')return null;
        $result=['contract'=>$raw['contract']];
        foreach(['available','attached','initialized','complete'] as $field){
            if(!is_bool($raw[$field]??null))return null;
            $result[$field]=$raw[$field];
        }
        foreach(['events','completed','without_update','ambiguous','orphan','pending'] as $field){
            $v=$raw[$field]??null;
            if(!is_int($v)||$v<0||$v>($field==='pending'?250:10000))return null;
            $result[$field]=$v;
        }
        $cancelled=$raw['cancelled']??0;
        if(!is_int($cancelled)||$cancelled<0||$cancelled>10000)return null;
        $result['cancelled']=$cancelled;
        if(3*$result['completed']+$cancelled+2*$result['without_update']+2*$result['ambiguous']+
            $result['orphan']+$result['pending']>$result['events'])return null;
        if(($result['complete']&&$result['available']&&(!$result['attached']||!$result['initialized']))||
            (!$result['available']&&$result['attached']))return null;
        $status='unknown';
        if($result['complete']&&!$result['pending']&&!$result['without_update']&&!$result['ambiguous']&&!$result['orphan']){
            if(!$result['events'])$status='not_observed';
            elseif($result['available']&&$result['attached']&&$result['initialized']&&$result['completed']>0&&
                $result['events']===3*$result['completed']+$cancelled)$status='passed';
        }
        $observed=[];
        foreach($checks as $row)
            if(($row['channel']??null)==='filter'&&($row['kind']??null)==='native_filter_event_sequence'&&
                ($row['component']??null)==='page')$observed[]=$row['status']??null;
        if($observed!==($status==='not_observed'?[]:[$status]))$result['complete']=false;
        $dom_status='unknown';
        if(array_key_exists('dom_changed',$raw)||array_key_exists('dom_unchanged',$raw)||array_key_exists('dom_unresolved',$raw)){
            foreach(['dom_changed','dom_unchanged','dom_unresolved'] as $field){
                $v=$raw[$field]??null;
                if(!is_int($v)||$v<0||$v>$result['completed'])return null;
                $result[$field]=$v;
            }
            if($result['dom_changed']+$result['dom_unchanged']+$result['dom_unresolved']!==$result['completed'])return null;
            if($status==='not_observed')$dom_status='not_observed';
            elseif($status==='passed'&&$result['dom_changed']===$result['completed'])$dom_status='passed';
            $dom_checks=[];
            foreach($checks as $row)
                if(($row['channel']??null)==='filter'&&($row['kind']??null)==='native_filter_dom_transition'&&
                    ($row['component']??null)==='page')$dom_checks[]=$row['status']??null;
            if($dom_checks!==($dom_status==='not_observed'?[]:[$dom_status]))$result['complete']=false;
        }
        $listing_status='unknown';
        if(array_key_exists('append_verified',$raw)||array_key_exists('replace_verified',$raw)||
            array_key_exists('listing_unresolved',$raw)||array_key_exists('listing_not_applicable',$raw)){
            $fields=['append_verified','replace_verified','listing_unresolved','listing_not_applicable'];
            $sum=0;
            foreach($fields as $field){
                $v=$raw[$field]??null;
                if(!is_int($v)||$v<0||$v>$result['completed'])return null;
                $result[$field]=$v;$sum+=$v;
            }
            if($sum!==$result['completed']||
                $result['append_verified']+$result['replace_verified']>($result['dom_changed']??0))return null;
            if($status==='not_observed')$listing_status='not_observed';
            elseif($status==='passed'&&!$result['listing_unresolved'])
                $listing_status=$result['listing_not_applicable']===$result['completed']?'not_applicable':'passed';
            $listing_checks=[];
            foreach($checks as $row)
                if(($row['channel']??null)==='filter'&&($row['kind']??null)==='native_filter_listing_binding'&&
                    ($row['component']??null)==='page')$listing_checks[]=$row['status']??null;
            if($listing_checks!==(in_array($listing_status,['not_observed','not_applicable'],true)?[]:[$listing_status]))$result['complete']=false;
        }
        $generation_status='unknown';
        if(array_key_exists('generation',$raw)){
            $g=$raw['generation'];
            if(!is_array($g)||!is_bool($g['attached']??null))return null;
            $clean=['attached'=>$g['attached']];
            foreach(['verified','stale','unresolved'] as $field){
                $v=$g[$field]??null;
                if(!is_int($v)||$v<0||$v>$result['completed'])return null;
                $clean[$field]=$v;
            }
            if(($cancelled&&!$clean['attached'])||$clean['verified']+$clean['stale']+$clean['unresolved']!==$result['completed']||
               (!$clean['attached']&&($clean['verified']||$clean['stale'])))return null;
            if($status==='not_observed')$generation_status='not_observed';
            elseif($status==='passed'&&$clean['attached'])
                $generation_status=$clean['stale']?'failed':(!$clean['unresolved']&&$clean['verified']===$result['completed']?'passed':'unknown');
            $generation_checks=[];
            foreach($checks as $check)
                if(($check['channel']??null)==='filter'&&($check['kind']??null)==='native_filter_generation_binding'&&
                    ($check['component']??null)==='page')$generation_checks[]=$check['status']??null;
            if($generation_checks!==($generation_status==='not_observed'?[]:[$generation_status]))$result['complete']=false;
            $result['generation']=$clean;
        }
        if($cancelled&&!isset($result['generation']))return null;
        $coverage_status='unknown';
        if(array_key_exists('coverage',$raw)){
            $coverage=$raw['coverage'];
            if(!is_array($coverage)||!is_array($coverage['groups']??null)||!array_is_list($coverage['groups'])||
               count($coverage['groups'])>250||count($coverage['groups'])>$result['completed']+$result['ambiguous']+$result['without_update'])return null;
            $rows=[];$all_covered=true;$empty_groups=0;
            foreach($coverage['groups'] as $g){
                if(!is_array($g)||!array_key_exists('pages',$g)||!is_int($g['observed_pages']??null)||
                   !in_array($g['state']??null,['unknown','partial','covered','empty'],true))return null;
                $pages=$g['pages'];$observed_pages=$g['observed_pages'];
                if($g['state']==='unknown'){
                    if($pages!==null||$observed_pages!==0)return null;
                }elseif($g['state']==='empty'){
                    if($pages!==0||$observed_pages!==0)return null;
                    $empty_groups++;
                }elseif(!is_int($pages)||$pages<1||$pages>1000000||$observed_pages<1||$observed_pages>$pages||
                    ($g['state']==='covered')!==($observed_pages===$pages))return null;
                $all_covered=$all_covered&&in_array($g['state'],['covered','empty'],true);
                $rows[]=['state'=>$g['state'],'pages'=>$pages,'observed_pages'=>$observed_pages];
            }
            if($empty_groups>($result['replace_verified']??0)||array_sum(array_column($rows,'observed_pages'))+$empty_groups>$result['completed']-($result['listing_not_applicable']??0))return null;
            if($status==='not_observed')$coverage_status='not_observed';
            elseif($status==='passed'&&$generation_status==='passed'){
                if(!$rows)$coverage_status=($result['listing_not_applicable']??null)===$result['completed']?'not_applicable':'unknown';
                elseif($all_covered)$coverage_status='passed';
            }
            $coverage_checks=[];
            foreach($checks as $check)
                if(($check['channel']??null)==='filter'&&($check['kind']??null)==='native_filter_page_coverage'&&
                    ($check['component']??null)==='page')$coverage_checks[]=$check['status']??null;
            if($coverage_checks!==(in_array($coverage_status,['not_observed','not_applicable'],true)?[]:[$coverage_status]))$result['complete']=false;
            $result['coverage']=['groups'=>$rows,'certifies_result_semantics'=>false,'certifies_database_snapshot'=>false];
        }
        $semantic_status='unknown';
        if(array_key_exists('semantic_coverage',$raw)){
            $groups=$raw['semantic_coverage']['groups']??null;$scopes=$result['coverage']['groups']??null;
            if(!is_array($groups)||!array_is_list($groups)||!is_array($scopes)||count($groups)!==count($scopes))return null;
            $clean=[];$uncertain=$coverage_status!=='passed';$failed=false;$nonempty=0;
            $policy_observed=$raw['semantic_coverage']['policy_observed']??false;
            if(!is_bool($policy_observed))return null;
            $policy_uncertain=$uncertain;$policy_failed=false;
            foreach($groups as $i=>$group){
                $scope=$scopes[$i];
                if(!is_array($group)||!array_key_exists('batches',$group))return null;
                $batches=$group['batches'];
                if($scope['state']==='empty'){
                    if($batches!==[])return null;
                    $clean[]=['batches'=>[]];continue;
                }
                $nonempty++;
                if($batches===null){$uncertain=true;$policy_uncertain=true;$clean[]=['batches'=>null];continue;}
                if($scope['state']==='unknown'||!is_array($batches)||!array_is_list($batches)||!$batches||
                    count($batches)>250||count($batches)!==$scope['observed_pages'])return null;
                $rows=[];$family=null;$total_items=0;$policy_signature=null;
                foreach($batches as $j=>$b){
                    if(!is_array($b)||($b['page']??null)!==$j+1||!is_int($b['result_count']??null)||
                        $b['result_count']<1||$b['result_count']>1000||!array_key_exists('query_count',$b)||
                        ($b['query_count']!==null&&(!is_int($b['query_count'])||$b['query_count']<0||$b['query_count']>1000))||
                        !array_key_exists('selector',$b)||!array_key_exists('delta',$b))return null;
                    $total_items+=$b['result_count'];if($total_items>1000)return null;
                    $receipt=self::normalize_listing_semantic($b,$b,$generation_status==='passed'&&$listing_status==='passed'?'passed':'unknown','single_page');
                    if($receipt===null)return null;
                    if($receipt['selector_status']==='failed')$failed=true;
                    elseif($receipt['selector_status']!=='passed')$uncertain=true;
                    if($receipt['selector']!==null){
                        $f=$receipt['selector']['families'];sort($f,SORT_STRING);
                        if($family!==null&&$family!==$f)$uncertain=true;
                        $family=$f;
                    }
                    if($receipt['delta_status']!=='passed')$uncertain=true;
                    if(array_key_exists('policy_evidence',$b)){
                        if(!$policy_observed)return null;
                        $policy=self::normalize_listing_policy($b['policy_evidence'],$b,$generation_status==='passed'&&$listing_status==='passed'?'passed':'unknown','single_page');
                        if($policy===null)return null;
                        $kinds=[];
                        foreach($policy as $key=>$v){
                            $kinds[$key]=$v['receipt']['kinds']??$v['receipt']['kind']??null;
                            if($v['status']==='failed')$policy_failed=true;
                            elseif($v['status']!=='passed')$policy_uncertain=true;
                        }
                        ksort($kinds);
                        if($policy_signature!==null&&$policy_signature!==$kinds)$policy_uncertain=true;
                        $policy_signature=$kinds;
                        $receipt['policy_evidence']=$policy;
                    }else $policy_uncertain=true;
                    $rows[]=array_intersect_key($b,array_flip(['page','result_count','query_count']))+$receipt;
                }
                $clean[]=['batches'=>$rows];
            }
            if(in_array($coverage_status,['not_observed','not_applicable'],true))$semantic_status=$coverage_status;
            elseif($generation_status==='passed'&&$listing_status==='passed')
                $semantic_status=$failed?'failed':($uncertain?'unknown':($nonempty?'passed':'not_applicable'));
            $semantic_checks=[];
            foreach($checks as $check)
                if(($check['channel']??null)==='filter'&&($check['kind']??null)==='native_filter_semantic_coverage'&&
                    ($check['component']??null)==='page')$semantic_checks[]=$check['status']??null;
            if($semantic_checks!==(in_array($semantic_status,['not_observed','not_applicable'],true)?[]:[$semantic_status]))$result['complete']=false;
            $result['semantic_coverage']=['groups'=>$clean,'certifies_result_semantics'=>false,'certifies_database_snapshot'=>false];
            $result['semantic_coverage_status']=$semantic_status;
            $policy_status='not_observed';
            if($policy_observed){
                if(in_array($coverage_status,['not_observed','not_applicable'],true))$policy_status=$coverage_status;
                elseif($generation_status==='passed'&&$listing_status==='passed')
                    $policy_status=$policy_failed?'failed':($policy_uncertain?'unknown':($nonempty?'passed':'not_applicable'));
                else $policy_status='unknown';
            }
            $policy_checks=[];
            foreach($checks as $check)
                if(($check['channel']??null)==='filter'&&($check['kind']??null)==='native_filter_policy_coverage'&&($check['component']??null)==='page')$policy_checks[]=$check['status']??null;
            if($policy_checks!==(in_array($policy_status,['not_observed','not_applicable'],true)?[]:[$policy_status]))$result['complete']=false;
            $result['semantic_coverage']['policy_observed']=$policy_observed;
            $result['policy_coverage_status']=$policy_status;
        }else{
            foreach($checks as $check)if(($check['channel']??null)==='filter'&&in_array($check['kind']??null,['native_filter_semantic_coverage','native_filter_policy_coverage'],true))$result['complete']=false;
        }
        return $result+['status'=>$status,'dom_status'=>$dom_status,'listing_status'=>$listing_status,
            'generation_status'=>$generation_status,'coverage_status'=>$coverage_status,'certifies_filter_behavior'=>false];
    }

    /** Verify the bounded DOM fragment inventory independently of the browser's verdict. */
    private static function normalize_listing_fragments($raw,array $row,bool $settled): ?array {
        if(!is_array($raw)||!is_bool($raw['complete']??null)||!is_array($raw['groups']??null)||
            !array_is_list($raw['groups'])||count($raw['groups'])>250)return null;
        $total=$row['result_count']+$row['static_count']+$row['unqualified_count'];
        foreach(['marked_items','invalid_items'] as $k)
            if(!is_int($raw[$k]??null)||$raw[$k]<0||$raw[$k]>$total)return null;
        if(!$raw['marked_items']||$raw['invalid_items']>$raw['marked_items'])return null;
        $groups=[];$results=0;$static=0;$seen=[];$failed=false;
        $previous=$row['page_context']['render_page']??null;$base=$previous;
        $uncertain=$previous===null||$row['unqualified_count']>0||($row['page_context']['unmarked_items']??0)>0;
        foreach($raw['groups'] as $i=>$g){
            if(!is_array($g)||($g['ordinal']??null)!==$i+1)return null;
            $b=['ordinal'=>$i+1];
            foreach(['page','query','pages','runs','marker_conflicts','result_count','static_count','identity_qualified_count','identity_mismatch_count'] as $k){
                $v=$g[$k]??null;
                $min=in_array($k,['page','query','pages','runs'],true)?1:0;
                $max=in_array($k,['page','pages'],true)?1000000:9007199254740991;
                if(!is_int($v)||$v<$min||$v>$max)return null;
                $b[$k]=$v;
            }
            $n=$b['result_count']+$b['static_count'];
            if(!$n||$b['runs']>$n||$b['marker_conflicts']>$n||
               $b['identity_mismatch_count']>$b['identity_qualified_count']||$b['identity_qualified_count']>$b['result_count'])return null;
            if(!array_key_exists('loop_count',$g)||($g['loop_count']!==null&&(!is_int($g['loop_count'])||$g['loop_count']<0||$g['loop_count']>9007199254740991))||
               !is_bool($g['conflicting_loop_counts']??null)||($g['conflicting_loop_counts']!==($g['loop_count']===null)))return null;
            $b['loop_count']=$g['loop_count'];$b['conflicting_loop_counts']=$g['conflicting_loop_counts'];
            $results+=$b['result_count'];$static+=$b['static_count'];
            if($results>$row['result_count']||$static>$row['static_count'])return null;
            $page=$b['page'];
            if($b['runs']!==1||$b['marker_conflicts']||$b['query']!==$row['query_id']||$page>$b['pages']||isset($seen[$page])||
               $b['conflicting_loop_counts']||$b['result_count']!==$b['loop_count']||$b['identity_mismatch_count']||
               ($previous!==null&&$page<=$previous))$failed=true;
            if($previous===null||$page!==$previous+1||$b['identity_qualified_count']!==$b['result_count']||!$b['result_count']||
               ($row['pagination']['native_pages']??null)!==$b['pages'])$uncertain=true;
            $seen[$page]=true;$previous=$page;$groups[]=$b;
        }
        $batches=$row['page_context']['batches']??null;
        if(!is_array($batches))$uncertain=true;
        else {
            $by_page=array_column($batches,null,'page');
            if(!isset($by_page[$base]))$uncertain=true;
            foreach($batches as $b){
                if($b['page']===$base)continue;
                $matches=array_filter($groups,static fn($g)=>$g['page']===$b['page']&&$g['result_count']===$b['result_count']&&$g['static_count']===$b['static_count']);
                if(!$matches)$uncertain=true;
            }
            foreach($groups as $g){
                $b=$by_page[$g['page']]??null;
                if(!$b||$b['result_count']!==$g['result_count']||$b['static_count']!==$g['static_count'])$uncertain=true;
            }
        }
        $accounted=$results+$static+$raw['invalid_items'];
        if($accounted>$raw['marked_items']||($raw['complete']&&$accounted!==$raw['marked_items']))return null;
        $status='unknown';
        if($settled&&$raw['complete']&&!$raw['invalid_items']&&$row['query_id']!==null&&$row['query_id']===$row['marker_query_id'])
            $status=$failed?'failed':($uncertain||!$groups?'unknown':'passed');
        $semantic_failed=false;$semantic_unknown=false;
        foreach($groups as $i=>&$g){
            $sem=$raw['groups'][$i]['semantic']??null;
            if($sem===null){$semantic_unknown=true;continue;}
            if(!is_array($sem)||!is_bool($sem['conflict']??null)||!is_int($sem['marked_items']??null)||
                $sem['marked_items']<1||$sem['marked_items']>$g['result_count']||
                !is_int($sem['bound_items']??null)||$sem['bound_items']>$sem['marked_items']||
                !array_key_exists('query_count',$sem)||($sem['query_count']!==null&&(!is_int($sem['query_count'])||$sem['query_count']<0))||
                !array_key_exists('selector',$sem)||!array_key_exists('delta',$sem))return null;
            if($sem['conflict']&&($sem['query_count']!==null||$sem['selector']!==null||$sem['delta']!==null))return null;
            $receipt=self::normalize_listing_semantic($sem,$g+['query_count'=>$sem['query_count']],
                $status==='passed'&&!$sem['conflict']&&$sem['marked_items']===$g['result_count']?'passed':'unknown','single_page');
            if($receipt===null)return null;
            $g['semantic']=['marked_items'=>$sem['marked_items'],'conflict'=>$sem['conflict'],'query_count'=>$sem['query_count']]+$receipt;
            if($receipt['selector_status']==='failed')$semantic_failed=true;
            elseif($receipt['selector_status']!=='passed')$semantic_unknown=true;
            if($receipt['delta_status']!=='passed')$semantic_unknown=true;
        }
        unset($g);
        $semantic_status=$status!=='passed'?'unknown':($semantic_failed?'failed':($semantic_unknown?'unknown':'passed'));
        return ['marked_items'=>$raw['marked_items'],'invalid_items'=>$raw['invalid_items'],'complete'=>$raw['complete'],
            'groups'=>$groups,'status'=>$status,'semantic_status'=>$semantic_status,'certifies_cumulative_scope'=>false,'certifies_filter_generation'=>false];
    }

    private static function normalize_listing_semantic($raw,array $row,string $identity,string $page_state):?array {
        if(!is_array($raw)||!is_int($raw['bound_items']??null)||$raw['bound_items']<0||
            $raw['bound_items']>$row['result_count']||
            (!array_key_exists('selector',$raw)&&!array_key_exists('delta',$raw)))return null;
        $bound=$page_state==='single_page'&&$identity==='passed'&&$row['query_count']===$row['result_count']&&
            $raw['bound_items']===$row['result_count'];
        $clean=['bound_items'=>$raw['bound_items'],'certifies_result_semantics'=>false,'certifies_result_universe'=>false];
        if(array_key_exists('selector',$raw)){
            $v=$raw['selector'];$status='unknown';$clean['selector']=null;
            if($v!==null){
                $families=['post_type','post__in','post__not_in','post_parent','tax_query','meta_query','relation_query','service_eligibility'];
                if(!is_array($v)||!in_array($v['state']??null,['selectors_match','selector_mismatch'],true)||
                    !is_array($v['families']??null)||!array_is_list($v['families'])||!$v['families']||count($v['families'])>count($families)||
                    !is_int($v['checked']??null)||$v['checked']<1||$v['checked']>1000||
                    !is_int($v['mismatches']??null)||$v['mismatches']<0||$v['mismatches']>$v['checked']||
                    ($v['state']==='selectors_match')!==($v['mismatches']===0))return null;
                $seen=[];
                foreach($v['families'] as $family){
                    if(!is_string($family)||!in_array($family,$families,true)||isset($seen[$family]))return null;
                    $seen[$family]=true;
                }
                $clean['selector']=array_intersect_key($v,array_flip(['state','families','checked','mismatches']));
                if($bound&&$v['checked']===$row['result_count']&&$row['result_count']>0)$status=$v['mismatches']?'failed':'passed';
            }
            $clean['selector_status']=$status;
        }
        if(array_key_exists('delta',$raw)){
            $v=$raw['delta'];$status='unknown';$clean['delta']=null;
            if($v!==null){
                if(!is_array($v)||!in_array($v['state']??null,['exact_sequence','membership_differs','order_differs'],true)||
                    !is_int($v['missing']??null)||$v['missing']<0||$v['missing']>1000||
                    !is_int($v['extra']??null)||$v['extra']<0||$v['extra']>1000||
                    ($v['state']==='membership_differs')!==($v['missing']+$v['extra']>0))return null;
                $clean['delta']=array_intersect_key($v,array_flip(['state','missing','extra']));
                if($bound&&$v['extra']<=$row['result_count']&&$row['result_count']+$v['missing']-$v['extra']<=1000&&
                    $v['state']==='exact_sequence')$status='passed';
            }
            $clean['delta_status']=$status;
        }
        return $clean;
    }

    /** Independently evaluate the bounded local policy observation. */
    private static function normalize_listing_policy($raw,array $row,string $identity,string $page_state):?array {
        if(!is_array($raw)||!$raw||array_diff(array_keys($raw),['post_scope','term_scope','transformation']))return null;
        $out=[];
        $bounded=static fn($v,$max)=>is_int($v)&&$v>=0&&$v<=$max;
        foreach($raw as $key=>$v){
            $status='unknown';
            if($v!==null){
                if(!is_array($v)||!$bounded($v['bound_items']??null,$row['result_count']))return null;
                $state=$v['state']??null;
                if($key==='transformation'){
                    $k=$v['kinds']??null;
                    if(!in_array($state,['owner_policy_match','owner_policy_mismatch'],true)||
                        !is_array($k)||!array_is_list($k)||!$k||count($k)>2||
                        array_filter($k,static fn($x)=>!is_string($x)||!in_array($x,['service_channel_visibility','recommendation_audience_visibility'],true))||
                        count(array_unique($k))!==count($k)||!$bounded($v['input']??null,1000)||!$bounded($v['output']??null,1000)||
                        !$bounded($v['removed']??null,2000)||($state==='owner_policy_match'&&$v['input']-$v['output']!==$v['removed']))return null;
                    $count=$v['output'];$fields=['state','kinds','input','output','removed','bound_items'];
                }else{
                    if(!in_array($state,['owner_scope_match','owner_scope_mismatch'],true)||
                        ($v['kind']??null)!==($key==='post_scope'?'service_post_type_scope':'home_destination_include')||
                        !$bounded($v['allowed']??null,10000)||!$bounded($v['returned']??null,1000)||!$bounded($v['outside']??null,$v['returned'])||
                        ($state==='owner_scope_match'&&$v['outside']!==0))return null;
                    $count=$v['returned'];$fields=['state','kind','allowed','returned','outside','bound_items'];
                }
                if($page_state==='single_page'&&$identity==='passed'&&$row['result_count']>0&&$row['query_count']===$row['result_count']&&
                    $count===$row['result_count']&&$v['bound_items']===$count)$status=str_ends_with($state,'_mismatch')?'failed':'passed';
                $v=array_intersect_key($v,array_flip($fields));
            }
            $out[$key]=['receipt'=>$v,'status'=>$status,'certifies_policy_correctness'=>false,'certifies_result_universe'=>false];
        }
        return $out;
    }

    private static function normalize_listing_results($raw,array $checks): ?array {
        if(!is_array($raw)||($raw['contract']??null)!=='mad4b.listing-result-observation.v1'||
            !is_bool($raw['complete']??null)||!is_bool($raw['settled']??null)||
            !is_array($raw['groups']??null)||!array_is_list($raw['groups'])||count($raw['groups'])>250)return null;
        $groups=[];$complete=$raw['complete'];
        $observed=[];$identities=[];$paginations=[];$fragments=[];$fragment_semantics=[];$lazy_checks=[];$selectors=[];$deltas=[];$policies=[];
        foreach($checks as $check){
            if(($check['channel']??null)==='listing'&&($check['kind']??null)==='native_listing_loop_count_parity')
                $observed[$check['component']??''][]=$check['status']??null;
            if(($check['channel']??null)==='listing'&&($check['kind']??null)==='native_listing_result_identity_parity')
                $identities[$check['component']??''][]=$check['status']??null;
            if(($check['channel']??null)==='listing'&&($check['kind']??null)==='native_listing_pagination_parity')
                $paginations[$check['component']??''][]=$check['status']??null;
            if(($check['channel']??null)==='listing'&&($check['kind']??null)==='native_listing_fragment_semantic_integrity')
                $fragment_semantics[$check['component']??''][]=$check['status']??null;
            if(($check['channel']??null)==='listing'&&($check['kind']??null)==='native_listing_fragment_integrity')
                $fragments[$check['component']??''][]=$check['status']??null;
            if(($check['channel']??null)==='listing'&&($check['kind']??null)==='native_listing_selector_integrity')
                $selectors[$check['component']??''][]=$check['status']??null;
            if(($check['channel']??null)==='listing'&&($check['kind']??null)==='native_listing_page_delta')
                $deltas[$check['component']??''][]=$check['status']??null;
            if(($check['channel']??null)==='listing'&&in_array($check['kind']??null,['native_listing_policy_post_scope','native_listing_policy_term_scope','native_listing_policy_transformation'],true))
                $policies[$check['component']??''][substr($check['kind'],strlen('native_listing_policy_'))][]=$check['status']??null;
            if(($check['channel']??null)==='listing'&&($check['kind']??null)==='native_listing_lazy_pending')
                $lazy_checks[]=$check['status']??null;
        }
        $lazy=null;$initial=false;
        if(array_key_exists('initial',$raw)||array_key_exists('lazy',$raw)){
            $l=$raw['lazy']??null;
            if(!is_bool($raw['initial']??null)||($raw['initial']&&!$raw['settled'])||
                !is_array($l)||!is_int($l['pending']??null)||$l['pending']<0||$l['pending']>250||
                !is_bool($l['complete']??null))return null;
            $initial=$raw['initial'];
            $lazy=['pending'=>$l['pending'],'complete'=>$l['complete']];
            if($lazy_checks!==($lazy['pending']||!$lazy['complete']?['unknown']:[]))$complete=false;
        }
        foreach($raw['groups'] as $index=>$row){
            if(!is_array($row)||($row['ordinal']??null)!==$index+1)return null;
            $clean=['ordinal'=>$index+1];
            foreach(['query_id','marker_query_id','query_count','loop_count','result_count','static_count','unqualified_count'] as $key){
                if(!array_key_exists($key,$row))return null;
                $value=$row[$key];$id=in_array($key,['query_id','marker_query_id'],true);
                $nullable=$id||in_array($key,['query_count','loop_count'],true);
                if(!($value===null&&$nullable)&&(!is_int($value)||$value<($id?1:0)||$value>9007199254740991))return null;
                $clean[$key]=$value;
            }
            foreach(['conflicting_loop_counts','empty_marker'] as $key){
                if(!is_bool($row[$key]??null))return null;
                $clean[$key]=$row[$key];
            }
            $page_state='legacy';
            if(array_key_exists('page_context',$row)){
                $p=$row['page_context'];$pages=$p['item_pages']??null;
                if(!is_array($p)||!is_array($pages)||!array_is_list($pages)||count($pages)>250||
                   !is_int($p['unmarked_items']??null)||$p['unmarked_items']<0||
                   $p['unmarked_items']>$clean['result_count']+$clean['static_count'])return null;
                foreach(['render_page','native_page','native_pages'] as $key)
                    if(!array_key_exists($key,$p)||($p[$key]!==null&&(!is_int($p[$key])||$p[$key]<1||$p[$key]>1000000)))return null;
                $previous=0;
                foreach($pages as $page){if(!is_int($page)||$page<=$previous||$page>1000000)return null;$previous=$page;}
                if(count($pages)>$clean['result_count']+$clean['static_count']-$p['unmarked_items'])return null;
                if($p['render_page']!==null||$p['native_page']!==null||$p['native_pages']!==null||$pages){
                    if($p['render_page']===null||$p['unmarked_items']>0||$clean['unqualified_count']>0||
                       ($p['native_page']!==null&&$p['native_page']!==$p['render_page'])||
                       ($p['native_pages']!==null&&$p['render_page']>$p['native_pages']))$page_state='unresolved';
                    elseif(count($pages)>1||($pages&&$pages!==[$p['render_page']]))$page_state='multi_page';
                    elseif(!$clean['empty_marker']&&$clean['result_count']>0&&count($pages)!==1)$page_state='unresolved';
                    else $page_state='single_page';
                }
                $clean['page_context']=array_intersect_key($p,array_flip(['render_page','native_page','native_pages','item_pages','unmarked_items']));
                if(array_key_exists('batches',$p)){
                    $batches=$p['batches'];
                    if(!is_array($batches)||!array_is_list($batches)||count($batches)!==count($pages))return null;
                    $normalized=[];$results=0;$static=0;
                    foreach($batches as $i=>$batch){
                        if(!is_array($batch)||($batch['page']??null)!==$pages[$i])return null;
                        $b=['page'=>$pages[$i]];
                        foreach(['result_count','static_count','identity_qualified_count','identity_mismatch_count'] as $k){
                            if(!is_int($batch[$k]??null)||$batch[$k]<0||$batch[$k]>9007199254740991)return null;
                            $b[$k]=$batch[$k];
                        }
                        if($b['identity_mismatch_count']>$b['identity_qualified_count']||$b['identity_qualified_count']>$b['result_count'])return null;
                        if(!array_key_exists('loop_count',$batch)||($batch['loop_count']!==null&&(!is_int($batch['loop_count'])||$batch['loop_count']<0||$batch['loop_count']>9007199254740991))||
                           !is_bool($batch['conflicting_loop_counts']??null)||($batch['conflicting_loop_counts']&&$batch['loop_count']!==null))return null;
                        $b['loop_count']=$batch['loop_count'];$b['conflicting_loop_counts']=$batch['conflicting_loop_counts'];
                        $results+=$b['result_count'];$static+=$b['static_count'];
                        if($results>$clean['result_count']||$static>$clean['static_count'])return null;
                        // Diagnostic consistency within the observed page only.
                        // No claim that all fragments are present or belong to the same filter generation.
                        $status='unknown';
                        if($raw['settled']&&$b['loop_count']!==null&&!$b['conflicting_loop_counts']&&$p['unmarked_items']===0&&$clean['unqualified_count']===0)
                            $status=$b['result_count']===$b['loop_count']?'passed':'failed';
                        $identity=$status==='passed'?($b['identity_mismatch_count']>0?'failed':($b['identity_qualified_count']===$b['result_count']?'passed':'unknown')):'unknown';
                        $normalized[]=$b+['local_count_status'=>$status,'local_identity_status'=>$identity,'certifies_fragment_scope'=>false];
                    }
                    if($results+$static+$p['unmarked_items']!==$clean['result_count']+$clean['static_count'])return null;
                    $clean['page_context']['batches']=$normalized;
                }
            }
            $clean['page_context_state']=$page_state;
            $status='unknown';
            if(in_array($page_state,['legacy','single_page'],true)&&$raw['settled']&&$clean['query_id']!==null&&$clean['marker_query_id']===$clean['query_id']&&
                $clean['query_count']!==null&&$clean['unqualified_count']===0&&!$clean['conflicting_loop_counts']){
                if($clean['empty_marker'])$status=($clean['result_count']||$clean['static_count'])?'failed':($clean['query_count']===0?'passed':'unknown');
                elseif($clean['loop_count']!==null)$status=$clean['result_count']===$clean['loop_count']?'passed':'failed';
            }
            $component='query:'.($clean['query_id']??'unknown').':grid:'.$clean['ordinal'];
            if(($observed[$component]??[])!==[$status])$complete=false;
            // Legacy count-only receipts remain diagnostic, never identity proof.
            $identity='unknown';
            if(array_key_exists('identity_qualified_count',$row)||array_key_exists('identity_mismatch_count',$row)){
                $qualified=$row['identity_qualified_count']??null;$mismatch=$row['identity_mismatch_count']??null;
                if(!is_int($qualified)||!is_int($mismatch)||$mismatch<0||$qualified<$mismatch||
                    $qualified>$clean['result_count'])return null;
                $clean['identity_qualified_count']=$qualified;$clean['identity_mismatch_count']=$mismatch;
                if($status==='passed')$identity=$mismatch>0?'failed':($qualified===$clean['result_count']?'passed':'unknown');
                if(($identities[$component]??[])!==[$identity])$complete=false;
            }
            $pagination='unknown';
            if($lazy!==null){
                $p=$row['pagination']??null;
                if(!is_array($p))return null;
                $pages=[];$qualified=true;
                foreach(['native_page','native_pages','actual_page','actual_pages'] as $field){
                    if(!array_key_exists($field,$p))return null;
                    $v=$p[$field];
                    if($v!==null&&(!is_int($v)||$v<1||$v>9007199254740991))return null;
                    $pages[$field]=$v;$qualified=$qualified&&$v!==null;
                }
                $clean['pagination']=$pages;
                if($initial&&$clean['query_id']!==null&&$clean['marker_query_id']===$clean['query_id']&&$clean['query_count']!==null){
                    if($clean['empty_marker'])$pagination=$clean['query_count']===0?'not_applicable':'unknown';
                    elseif($qualified&&$pages['native_page']<=$pages['native_pages'])
                        $pagination=$pages['native_page']===$pages['actual_page']&&$pages['native_pages']===$pages['actual_pages']?'passed':'failed';
                }
                if(($paginations[$component]??[])!==($pagination==='not_applicable'?[]:[$pagination]))$complete=false;
            }
            if(array_key_exists('fragment_context',$row)){
                $fragment=self::normalize_listing_fragments($row['fragment_context'],$clean,$raw['settled']);
                if($fragment===null)return null;
                $clean['fragment_context']=$fragment;
                if(($fragments[$component]??[])!==[$fragment['status']])$complete=false;
                // Legacy structural packets remain readable; a new semantic
                // receipt or diagnostic must agree with independent readback.
                if(isset($fragment_semantics[$component])||array_filter($fragment['groups'],static fn($g)=>isset($g['semantic'])))
                    if(($fragment_semantics[$component]??[])!==[$fragment['semantic_status']])$complete=false;
            }elseif(isset($fragments[$component])||isset($fragment_semantics[$component]))$complete=false;
            unset($fragment_semantics[$component]);
            if(array_key_exists('semantic',$row)){
                $semantic=self::normalize_listing_semantic($row['semantic'],$clean,$identity,$page_state);
                if($semantic===null)return null;
                $clean['semantic']=$semantic;
                if(($selectors[$component]??[])!==(isset($semantic['selector_status'])?[$semantic['selector_status']]:[])||
                   ($deltas[$component]??[])!==(isset($semantic['delta_status'])?[$semantic['delta_status']]:[]))$complete=false;
            }elseif(isset($selectors[$component])||isset($deltas[$component]))$complete=false;
            $policy_expected=[];
            if(array_key_exists('policy_evidence',$row)){
                $policy=self::normalize_listing_policy($row['policy_evidence'],$clean,$identity,$page_state);
                if($policy===null)return null;
                $clean['policy_evidence']=$policy;
                foreach($policy as $key=>$v)$policy_expected[$key]=[$v['status']];
            }
            $policy_checks=$policies[$component]??[];
            ksort($policy_expected);ksort($policy_checks);
            if($policy_expected!==$policy_checks)$complete=false;
            unset($policies[$component]);
            unset($selectors[$component],$deltas[$component]);
            $groups[]=$clean+['status'=>$status,'identity_status'=>$identity,'pagination_status'=>$pagination];
        }
        if($selectors||$deltas||$fragment_semantics||$policies)$complete=false;
        return ['contract'=>'mad4b.listing-result-observation.v1','complete'=>$complete,'settled'=>$raw['settled'],
            'groups'=>$groups,'initial'=>$initial,'lazy'=>$lazy,'certifies_result_semantics'=>false];
    }

    /** An observed marker must still agree with the current native document.
     * Matching revision is diagnostic identity, not semantic/visibility proof. */
    private static function qualify_native_binding(int $id,string $element,array $binding,array &$inventories): array {
        $result=['component_key'=>$binding['component_key'],'definition_digest'=>$binding['definition_digest'],
            'state'=>'native_definition_unavailable','certifies_behavior'=>false];
        if(!array_key_exists($id,$inventories)){
            $inventories[$id]=null;
            try {
                if(class_exists('MAD4B_SCP_Presentation_Integrity_V1',false)&&function_exists('get_post')&&function_exists('get_post_meta')){
                    $post=get_post($id);
                    if($post&&($post->post_status??null)==='publish'){
                        $raw=get_post_meta($id,'_elementor_data',true);
                        $nodes=is_string($raw)?json_decode($raw,true):null;
                        if(is_array($nodes)){
                            $inventory=MAD4B_SCP_Presentation_Integrity_V1::document_components($id,$nodes);
                            if($inventory['complete'])$inventories[$id]=array_column($inventory['components'],null,'component_key');
                        }
                    }
                }
            }catch(Throwable $e){}
        }
        if(is_array($inventories[$id])){
            $native=$inventories[$id][$binding['component_key']]??null;
            $result['state']=$native&&$native['element_id']===$element&&
                hash_equals($native['definition_digest'],$binding['definition_digest'])?'current_definition_matched':'stale_or_mismatched_definition';
        }
        return $result;
    }

    /** Called under the existing browser-ingestion lock. Bounded diagnostic retention,
     * not the recheck coverage ledger: eviction never establishes a successful check. */
    public static function store_component_observation(array $snapshot): bool {
        if(!current_user_can('manage_options'))return false;
        $key=hash('sha256',wp_json_encode([$snapshot['page'],$snapshot['context'],$snapshot['generation'],$snapshot['scope_digest']]));
        $old=(array)get_option(self::COMPONENT_OPTION,[]);$next=$old;
        if(isset($next[$key])&&($next[$key]['at']??0)>$snapshot['at'])return false;
        if(isset($next[$key])&&($next[$key]['at']??0)===$snapshot['at']&&$next[$key]!==$snapshot)return false;
        $next[$key]=$snapshot;
        foreach($next as $k=>$row)if(($row['at']??0)<time()-MAD4B_SCP_Locale_Experience_Alerts::MAX_AGE)unset($next[$k]);
        uasort($next,static fn($a,$b)=>$b['at']<=>$a['at']);
        $retained=0;$count=0;
        foreach($next as $k=>$row){
            $retained+=count($row['instances']??[])+count($row['page_layer_stack']['layers']??[])+count($row['page_layer_stack']['relations']??[])+count($row['raw_html']['source']['rows']??[])+count($row['raw_html']['dom']['rows']??[])+count($row['raw_html']['component_alignment']['rows']??[])+count($row['raw_html']['render_decisions']['rows']??[]);
            foreach(['native_source','native_dom'] as $phase)foreach($row['raw_html'][$phase]['evidence']['locations']??[] as $loc)
                $retained+=1+count($loc['expected']??[])+count($loc['printed']??[]);
            $count++;
            if($retained>10000||$count>128)unset($next[$k]);
        }
        if(($next[$key]??null)!==$snapshot)return false;
        if($next!==$old)update_option(self::COMPONENT_OPTION,$next,false);
        return (array)get_option(self::COMPONENT_OPTION,[])===$next;
    }

    /** Positive, fresh route candidates from already normalized observations.
     * Source-only markers remain evidence even when JavaScript removes them.
     * This is not a complete impact scope or authorization to purge a page. */
    public static function observed_filter_route_candidates(int $limit=100):array {
        $base=['routes'=>[],'complete_graph'=>false,'absence_proven'=>false,'truncated'=>false];
        if($limit<1||!current_user_can('manage_options'))return $base;
        $routes=[];
        foreach((array)get_option(self::COMPONENT_OPTION,[]) as $row){
            if(!is_array($row)||!is_int($row['at']??null)||
                $row['at']<time()-MAD4B_SCP_Locale_Experience_Alerts::MAX_AGE||$row['at']>time()+300)continue;
            $page=$row['page']??null;$raw=$row['raw_html']??null;
            if(!is_string($page)||!is_array($raw)||($raw['available']??false)!==true||
                !in_array(MAD4B_SCP_Locale_Experience_Alerts::browser_origin($page),
                    MAD4B_SCP_Locale_Experience_Alerts::trusted_browser_origins(),true))continue;
            $parts=wp_parse_url($page);
            if(!is_array($parts)||isset($parts['query'])||isset($parts['fragment']))continue;
            $source=false;$dom=false;
            foreach(['source','dom'] as $phase){
                foreach($raw[$phase]['rows']??[] as $marker){
                    if(is_string($marker['key']??null)&&preg_match('/^filter:[1-9][0-9]{0,15}$/D',$marker['key'])){
                        if($phase==='source')$source=true;else $dom=true;
                        break;
                    }
                }
            }
            if(!$source&&!$dom)continue;
            if(!isset($routes[$page])&&count($routes)>=$limit){$base['truncated']=true;continue;}
            $previous=$routes[$page]??['page'=>$page,'source'=>false,'dom'=>false];
            $previous['source']=$previous['source']||$source;
            $previous['dom']=$previous['dom']||$dom;
            $routes[$page]=$previous;
        }
        ksort($routes,SORT_STRING);$base['routes']=array_values($routes);
        return $base;
    }

    private static function site_host(): string {
        return strtolower((string)wp_parse_url(home_url('/'),PHP_URL_HOST));
    }
    private static function site_languages(): array {
        $raw = (array)get_option('icl_sitepress_settings', []);
        $langs = (array)($raw['active_languages'] ?? []);
        if (!$langs) $langs=[substr(get_locale(),0,2)];
        $out=[];
        foreach ($langs as $lang) if (is_string($lang) && preg_match('/^[a-z]{2}$/D',$lang)) $out[]=$lang;
        $out=array_values(array_unique($out));sort($out,SORT_STRING);
        return $out;
    }
    private static function valid(array $d,bool $fresh=true):bool {
        if(($d['contract']??null)!==self::CONTRACT || empty($d['complete']) ||
           strtolower((string)($d['site_host']??''))!==self::site_host())return false;
        $date=strtotime((string)($d['generated_at']??''));
        if($date===false || $date>time()+300 || ($fresh&&time()-$date>self::FRESH_SECONDS))return false;
        $coverage=(array)($d['locale_coverage']??[]);sort($coverage,SORT_STRING);
        if($coverage!==self::site_languages())return false;
        $links=$d['links']??null;$contrast=$d['contrast']??null;
        if(!is_array($links)||!is_array($contrast)||empty($links['complete'])||empty($contrast['complete'])||
           !is_array($links['issues']??null)||!is_array($links['pages']??null)||
           !is_array($contrast['issues']??null)||count($links['issues'])>90||
           count($contrast['issues'])>65||count($links['pages'])>35||
           (int)($links['summary']['links_examined']??0)<10 ||
           (int)($contrast['sampled']??0)<5)return false;
        foreach($coverage as $lang){
            $found=false;
            foreach($links['pages'] as $p){
                if(is_array($p)&&($p['locale']??'')===$lang&&
                    ($p['actual_language']??'')===$lang&&($p['mode']??'')==='mobile'){
                    $found=true;break;
                }
            }
            if(!$found)return false;
        }
        foreach($links['issues'] as $issue){
            if(!is_array($issue)||!in_array((string)($issue['code']??''),[
                'language_path_escape','target_language_mismatch','broken_target',
                'non_navigable_card_anchor','link_pointer_disabled','click_target_obscured',
                'unexpected_external_redirect','page_language_mismatch'],true)||
                !in_array((string)($issue['language']??''),$coverage,true)||
                !is_array($issue['examples']??null)||count($issue['examples'])>3||
                (int)($issue['occurrences']??0)<1)return false;
        }
        foreach($contrast['issues'] as $issue){
            if(!is_array($issue)||!in_array((string)($issue['viewport']??''),['desktop','mobile'],true)||
                !isset($issue['worst_ratio_p20'],$issue['threshold'])||
                !is_numeric($issue['worst_ratio_p20'])||!is_numeric($issue['threshold'])||
                (float)$issue['threshold']<3||(float)$issue['threshold']>7||
                (float)$issue['worst_ratio_p20']<1||(float)$issue['worst_ratio_p20']>=((float)$issue['threshold'])||
                (float)$issue['worst_ratio_p20']>21||
                !is_array($issue['examples']??null)||count($issue['examples'])>3)return false;
        }
        return true;
    }
    public static function fresh():bool {
        return self::valid((array)get_option(self::OPTION,[]));
    }
    public static function summary():array {
        $data=(array)get_option(self::OPTION,[]);
        $good=self::valid($data);
        return ['contract'=>self::CONTRACT,'site_host'=>self::site_host(),'fresh'=>$good,
           'last_scan_at'=>(string)($data['generated_at']??''),
           'languages'=>$good?$data['locale_coverage']:[],
           'links_checked'=>$good?(int)($data['links']['summary']['links_examined']??0):0,
           'pixel_samples'=>$good?(int)($data['contrast']['sampled']??0):0,
           'link_groups'=>$good?count($data['links']['issues']):0,
           'untranslated_fallback_links'=>$good?max(0,(int)($data['links']['summary']['untranslated_fallback_links']??0)):0,
           'contrast_groups'=>$good?count($data['contrast']['issues']):0,
           'read_only'=>true,'frontend_network_requests'=>0];
    }
    private static function alert(string $code,string $severity,string $label,array $evidence):array {
        return ['id'=>hash('sha256',get_current_blog_id().'|site|0|'.$code),
            'post_type'=>'site','object_id'=>0,'code'=>$code,
            'source'=>self::SOURCE,'severity'=>$severity,
            'label'=>mb_substr($label,0,225),
            'source_evidence'=>$evidence,
            'recommendation'=>'Review native Elementor/JetEngine styling, destination translation and click target; do not auto-override.'];
    }
    public static function issues():array {
        $data=(array)get_option(self::OPTION,[]);
        if(!self::valid($data))return [];
        $output=[];$at=(string)$data['generated_at'];
        foreach($data['links']['issues'] as $item){
            $code_name=(string)$item['code'];$lang=(string)$item['language'];
            $widget=preg_replace('/[^a-z0-9_-]/i','',(string)($item['widget_id']??''));
            $code='pres_browser_link_'.substr(hash('sha256',$code_name.'|'.$lang.'|'.$widget),0,16);
            $count=(int)($item['occurrences']??1);
            $e=[];
            foreach($item['examples'] as $example){
                if(!is_array($example))continue;
                $e[]=array_map(static fn($v)=>mb_substr((string)$v,0,315),
                    array_intersect_key($example,array_flip(['label','href','page_path','post_id','expected_language','target_language','status'])));
            }
            $output[]=self::alert($code,in_array($code_name,['broken_target','click_target_obscured','target_language_mismatch'],true)?'high':'medium',
                "Card navigation {$lang}: {$code_name}, {$count} observed; Elementor widget {$widget}.",
                ['report_at'=>$at,'category'=>'localized_card_link','language'=>$lang,'widget_id'=>$widget,
                 'finding'=>$code_name,'occurrences'=>$count,'examples'=>$e,
                 'confidence'=>'browser_observed_sample']);
        }
        foreach($data['contrast']['issues'] as $item){
            $widget=preg_replace('/[^a-z0-9_-]/i','',(string)($item['widget_id']??''));
            $page=mb_substr((string)($item['page']??'/'),0,180);
            $viewport=(string)$item['viewport'];$ratio=(float)$item['worst_ratio_p20'];
            $target=(float)$item['threshold'];
            $code='pres_browser_contrast_'.substr(hash('sha256',$viewport.'|'.$page.'|'.$widget),0,16);
            $output[]=self::alert($code,$ratio<3?'high':'medium',
                'Card text contrast candidate '.number_format($ratio,2).':1 vs target '.number_format($target,1).':1 (' .
                $viewport.', widget '.$widget.', '.mb_substr($page,0,60).').',
                ['report_at'=>$at,'category'=>'rendered_image_text_contrast','page'=>$page,
                 'viewport'=>$viewport,'widget_id'=>$widget,'ratio_p20'=>$ratio,
                 'threshold'=>$target,'sampled'=>15,'instances'=>(int)($item['occurrences']??1),
                 'example_text'=>mb_substr((string)($item['worst_text']??''),0,92),
                 'confidence'=>'sampled_pixels_not_full_accessibility_certification']);
        }
        return array_slice($output,0,160);
    }
    public static function cli_import(array $args=[],array $assoc=[]):void {
        $base=WP_CONTENT_DIR.'/mad4b-private/presentation-audits';
        $baseReal=realpath($base);
        $requested=isset($args[0])&&is_string($args[0])?(string)$args[0]:'';
        $file=$requested!==''?realpath($requested):false;
        // Check the original supplied path before realpath() removes link
        // identity. Realpath still confines the resolved target to the
        // dedicated first-party browser audit directory.
        if(!$baseReal||!$file||0!==strpos($file,$baseReal.DIRECTORY_SEPARATOR)||
            is_link($requested)||is_link($file)||!is_file($file)||
            filesize($file)>256000||filesize($file)<100)
            WP_CLI::error('Invalid local presentation evidence path or file size');
        $raw=file_get_contents($file);$data=json_decode((string)$raw,true);
        if(!is_array($data)||!self::valid($data))WP_CLI::error('Presentation evidence contract/site/coverage/freshness invalid');
        $existing=(array)get_option(self::OPTION,[]);
        if(strtotime((string)($existing['generated_at']??''))>strtotime($data['generated_at']))
            WP_CLI::error('Refusing to replace newer browser evidence with older audit');
        if(!update_option(self::OPTION,$data,false) && get_option(self::OPTION)!==$data)
            WP_CLI::error('Presentation evidence option update failed');
        if((array)get_option(self::OPTION,[])!==$data)WP_CLI::error('Presentation evidence readback mismatch');
        WP_CLI::line(wp_json_encode(self::summary(),JSON_UNESCAPED_SLASHES));
    }
    public static function cli_status(array $args=[],array $assoc=[]):void {
        WP_CLI::line(wp_json_encode(self::summary(),JSON_UNESCAPED_SLASHES));
    }
}
if(defined('WP_CLI')&&WP_CLI&&class_exists('WP_CLI',false)){
 WP_CLI::add_command('mad4b presentation-browser-import',['MAD4B_SCP_Presentation_Browser_Evidence_V1','cli_import']);
 WP_CLI::add_command('mad4b presentation-browser-status',['MAD4B_SCP_Presentation_Browser_Evidence_V1','cli_status']);
}
