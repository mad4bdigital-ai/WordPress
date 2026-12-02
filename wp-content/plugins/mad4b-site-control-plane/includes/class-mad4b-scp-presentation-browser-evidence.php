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
        $recheck=$input['recheck']??[];
        if(!is_array($recheck))return null;
        $generation=$recheck['generation']??null;$scope=$recheck['scope_digest']??null;
        if(($generation!==null&&(!is_string($generation)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$generation)))||
            ($scope!==null&&(!is_string($scope)||!preg_match('/^[a-f0-9]{64}$/D',$scope)))||
            (isset($recheck['page'])&&$recheck['page']!==$page))return null;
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
                in_array($check['kind']??null,['native_direct_transport_generation','native_direct_transport_coverage'],true))return null;
        }
        return ['contract'=>self::COMPONENT_CONTRACT,'page'=>$page,'at'=>$at,'device'=>$device,
            'context'=>['language'=>$lang,'viewport'=>['width'=>$view['width'],'height'=>$view['height']],'phase'=>$phase],
            'generation'=>$generation,'scope_digest'=>$scope,'complete'=>$raw['complete'],
            'total'=>$raw['total'],'instances'=>$rows,'listing_results'=>$listing_results,'filter_providers'=>$filter_providers,'filter_events'=>$filter_events,'filter_indexer'=>$filter_indexer,'filter_indexer_rules'=>$filter_indexer_rules,'direct_listing_transport'=>$direct_listing_transport,'certifies_behavior'=>false];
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
        foreach(['native_direct_transport_generation'=>$status,'native_direct_transport_coverage'=>$coverage] as $kind=>$expected){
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
            foreach($groups as $i=>$group){
                $scope=$scopes[$i];
                if(!is_array($group)||!array_key_exists('batches',$group))return null;
                $batches=$group['batches'];
                if($scope['state']==='empty'){
                    if($batches!==[])return null;
                    $clean[]=['batches'=>[]];continue;
                }
                $nonempty++;
                if($batches===null){$uncertain=true;$clean[]=['batches'=>null];continue;}
                if($scope['state']==='unknown'||!is_array($batches)||!array_is_list($batches)||!$batches||
                    count($batches)>250||count($batches)!==$scope['observed_pages'])return null;
                $rows=[];$family=null;$total_items=0;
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
        }else{
            foreach($checks as $check)if(($check['channel']??null)==='filter'&&($check['kind']??null)==='native_filter_semantic_coverage')$result['complete']=false;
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

    private static function normalize_listing_results($raw,array $checks): ?array {
        if(!is_array($raw)||($raw['contract']??null)!=='mad4b.listing-result-observation.v1'||
            !is_bool($raw['complete']??null)||!is_bool($raw['settled']??null)||
            !is_array($raw['groups']??null)||!array_is_list($raw['groups'])||count($raw['groups'])>250)return null;
        $groups=[];$complete=$raw['complete'];
        $observed=[];$identities=[];$paginations=[];$fragments=[];$fragment_semantics=[];$lazy_checks=[];$selectors=[];$deltas=[];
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
            unset($selectors[$component],$deltas[$component]);
            $groups[]=$clean+['status'=>$status,'identity_status'=>$identity,'pagination_status'=>$pagination];
        }
        if($selectors||$deltas||$fragment_semantics)$complete=false;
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
            $retained+=count($row['instances']??[]);$count++;
            if($retained>10000||$count>128)unset($next[$k]);
        }
        if(($next[$key]??null)!==$snapshot)return false;
        if($next!==$old)update_option(self::COMPONENT_OPTION,$next,false);
        return (array)get_option(self::COMPONENT_OPTION,[])===$next;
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
