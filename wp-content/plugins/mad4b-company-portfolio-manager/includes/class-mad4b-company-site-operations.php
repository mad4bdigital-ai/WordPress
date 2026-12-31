<?php
/**
 * MAD4B Company Management: bounded company-site operational processing.
 * Central creates explicit, exact-target requests; original host-local WP-CLI
 * performs independent identity/binding checks and owns the actual action.
 * This is not a generic remote shell, OAuth replacement, grant, or 313 receipt.
 */
defined('ABSPATH') || exit;
final class MAD4B_Company_Site_Operations_V1 {
    const CONTRACT = 'mad4b.company.site-operations.v1';
    const STORE = 'mad4b_company_site_operations_v1';
    const OPERATIONS = [
        'site.binding.inspect' => 'Inspect exact Site Profile and deployment binding',
        'site.readiness.run' => 'Run existing authorized Content Readiness scan',
        'site.runtime.inspect' => 'Inspect Control Plane and Readiness operational capabilities',
        'site.catalog.inspect' => 'Observe the exact site native capability and operation catalogs',
        'site.authority.inspect' => 'Inspect registered Agent, Grant, Runtime Gates and Approval providers',
        'site.content.inspect' => 'Inspect exact-site Source Loop, Brand Core, and governed publication blockers',
        'site.presentation.inspect' => 'Inspect Presentation Integrity browser evidence'
    ];
    const MAX_ITEMS = 100;
    const AGE = 7200;
    const ABILITY='mad4b/company-authority-inspection';
    private static $authority_registration=null;
    const CATALOG_ABILITY='mad4b/company-remote-catalog';
    private static $catalog_registration=null;
    const RECONCILE_ABILITY='mad4b/company-release-reconciliation';
    private static $reconcile_registration=null;
    public static function registered_read_abilities():array {
        $names=self::registration_matches()?[self::ABILITY]:[];
        if(self::central()&&is_object(self::$catalog_registration)&&function_exists('wp_get_ability')
            &&wp_get_ability(self::CATALOG_ABILITY)===self::$catalog_registration)$names[]=self::CATALOG_ABILITY;
        if(self::central()&&is_object(self::$reconcile_registration)&&function_exists('wp_get_ability')
            &&wp_get_ability(self::RECONCILE_ABILITY)===self::$reconcile_registration
            &&is_callable(['MAD4B_Company_Reconcile_Operation_Readiness_V1','inspect']))$names[]=self::RECONCILE_ABILITY;
        return $names;
    }
    /** Exact-site descriptive snapshot, never an executable dispatcher. */
    private static function catalog_snapshot($s):?array {
        if(!is_array($s)||array_diff(['families','candidates','operations','alerts'],array_keys($s))||array_diff(array_keys($s),['families','candidates','operations','alerts','alert_sources','configuration_routing','provider_observations','native_observations']))return null;
        $f=$s['families'];$c=$s['candidates'];$o=$s['operations'];$alerts=$s['alerts'];
        $token=static fn($v,$max=160)=>is_string($v)&&strlen($v)<=$max&&preg_match('/^[a-zA-Z0-9_.-]+$/D',$v);
        $ability=static fn($v)=>is_string($v)&&strlen($v)<=160&&preg_match('#^[a-zA-Z0-9_.-]+/[a-zA-Z0-9_./-]+$#D',$v);
        if(!is_array($f)||count($f)>250)return null;
        $seen=[];
        foreach($f as $family=>$members){
            if(!$token($family,100)||!is_array($members)||!$members)return null;
            foreach($members as $name=>$readonly){
                if(!$ability($name)||isset($seen[$name])||($readonly!==null&&!is_bool($readonly)))return null;
                $seen[$name]=true;
            }
        }
        if(count($seen)>2500)return null;
        if($c!==null){
            if(!is_array($c)||!array_is_list($c)||count($c)>2500)return null;
            $unique=[];foreach($c as $name){if(!$ability($name)||isset($unique[$name]))return null;$unique[$name]=true;}
        }
        if($o!==null){
            if(!is_array($o)||count($o)>500)return null;
            foreach($o as $id=>$r){
                if(!$token($id)||!is_array($r)||array_keys($r)!==[0,1,2,3]
                    ||($r[0]!==''&&!$ability($r[0]))||!$token($r[1])||!is_bool($r[2])||!is_bool($r[3])||($r[3]&&!$r[2]))return null;
            }
        }
        if(!is_array($alerts)||array_keys($alerts)!==['content','configuration','css','readiness_event_held'])return null;
        foreach($alerts as $v)if($v!==null&&(!is_int($v)||$v<0||$v>1000000000))return null;
        if(array_key_exists('alert_sources',$s)){
            $sources=$s['alert_sources'];
            if(!is_array($sources)||array_keys($sources)!==['content','configuration'])return null;
            foreach($sources as $kind=>$groups){
                if($groups===null)continue;
                if(!is_array($groups)||count($groups)>100)return null;
                $sum=0;foreach($groups as $key=>$v){if(!$token($key,100)||!is_int($v)||$v<1||$v>10000)return null;$sum+=$v;}
                if($sum!==$alerts[$kind])return null;
            }
        }
        $routing=$s['configuration_routing']??null;
        if($routing!==null){
            if(!is_array($routing)||array_keys($routing)!==['groups','unclassified']
                ||!is_int($routing['unclassified'])||$routing['unclassified']<0||$routing['unclassified']>10000
                ||!is_array($routing['groups'])||count($routing['groups'])>100)return null;
            $total=$routing['unclassified'];
            foreach($routing['groups'] as $family=>$actions){
                if(!$token($family,100)||!is_array($actions)||!$actions||count($actions)>100)return null;
                foreach($actions as $action=>$n){if(!$token($action,100)||!is_int($n)||$n<1||$n>10000)return null;$total+=$n;}
            }
            if($total!==$alerts['configuration'])return null;
        }
        if(array_key_exists('provider_observations',$s)){
            $v=$s['provider_observations'];
            if(!is_array($v)||array_keys($v)!==['adapter_states','css_probe','event_checks'])return null;
            $states=$v['adapter_states'];$css=$v['css_probe'];$checks=$v['event_checks'];
            if($states!==null){
                if(!is_array($states)||count($states)>96)return null;
                $n=0;foreach($states as $k=>$count){if(!$token($k,80)||!is_int($count)||$count<1||$count>96)return null;$n+=$count;}
                if($n>96)return null;
            }
            if($css!==null&&(!is_array($css)||array_keys($css)!==['fresh','complete','observed_issues']||!is_bool($css['fresh'])||!is_bool($css['complete'])||!is_int($css['observed_issues'])||$css['observed_issues']<0||$css['observed_issues']>80||($css['fresh']&&$css['complete']&&$css['observed_issues']!==$alerts['css'])))return null;
            if($checks!==null){
                if(!is_array($checks)||count($checks)>40)return null;
                foreach($checks as $key=>$value)if(!$token($key,80)||!is_bool($value))return null;
            }
        }
        if(array_key_exists('native_observations',$s)){
            $obs=$s['native_observations'];
            if(!is_array($obs)||array_keys($obs)!==['adapter_registry','css_runtime','event_provider_loaded']||!is_bool($obs['event_provider_loaded']))return null;
            $ids=$obs['adapter_registry'];$css=$obs['css_runtime'];
            if($ids!==null){
                if(!is_array($ids)||!array_is_list($ids)||count($ids)>250)return null;
                $unique=[];foreach($ids as $id){if(!$token($id,100)||isset($unique[$id]))return null;$unique[$id]=true;}
            }
            if($css!==null){
                if(!is_array($css)||array_keys($css)!==['manifest_present','release','epoch_match','route_sample_count','sample_states']
                    ||!is_bool($css['manifest_present'])||!$token($css['release'],80)
                    ||($css['epoch_match']!==null&&!is_bool($css['epoch_match']))
                    ||!is_int($css['route_sample_count'])||$css['route_sample_count']<0||$css['route_sample_count']>32
                    ||!is_array($css['sample_states'])||count($css['sample_states'])>32)return null;
                $sum=0;foreach($css['sample_states'] as $key=>$value){
                    if(!is_string($key)||!preg_match('#^[a-zA-Z0-9_.-]{1,80}/[a-zA-Z0-9_.-]{1,80}$#D',$key)||!is_int($value)||$value<1||$value>32)return null;$sum+=$value;
                }
                if($sum!==$css['route_sample_count'])return null;
            }
        }
        $json=json_encode($s,JSON_UNESCAPED_SLASHES);
        if(!is_string($json)||strlen($json)>80000)return null;
        return $s;
    }
    /** Exact original ability names are review entrypoints, not inferred
     * write equivalence. Unknown native classifications remain unbound. */
    private static function alert_routes(array $s,bool $fresh):array {
        $registered=[];foreach($s['families'] as $members)foreach($members as $name=>$flag)$registered[$name]=$flag;
        $routes=[];
        $add=static function($family,$action,$count,$name,$effect)use(&$routes,$registered,$fresh){
            $present=$name!==null&&array_key_exists($name,$registered);
            $matches=$present&&$registered[$name]===($effect==='read_plan');
            $routes[]=['family'=>$family,'native_action'=>$action,'count'=>$count,
                'ability'=>$name,'registered'=>$name===null?null:$present,
                'state'=>!$fresh?'STALE_CATALOG':($matches?'ORIGINAL_PROVIDER_REVIEW_ENTRYPOINT':($present?'EFFECT_UNVERIFIED':'NO_REGISTERED_ENTRYPOINT')),
                'effect'=>$effect,'exact_issue_revalidation_required'=>true,
                'execution_authorized'=>false,'alert_closure_verified'=>false];
        };
        foreach($s['configuration_routing']['groups']??[] as $family=>$actions)foreach($actions as $action=>$count){
            $name=null;$effect='unknown';
            if($family==='configuration'&&$action==='configuration_job_manual_promotion'){$name='mad4b/configuration-job-promote';$effect='job_creation_only';}
            if($family==='investigation'&&$action==='investigate_root_cause'){$name='mad4b/root-cause-remediation-plan';$effect='read_plan';}
            $add($family,$action,$count,$name,$effect);
        }
        // These are diagnostic entrypoints, not generic repair or automatic
        // closure. Original issue-specific planning remains in Reconcile.
        $add('content','review_original_issue_provider',$s['alerts']['content'],'mad4b/operational-remediation-status','read_plan');
        $add('adapter','inspect_provider_readiness',null,'mad4b/mcp-provider-readiness-matrix','read_plan');
        $add('css','inspect_live_css_evidence',$s['alerts']['css'],'mad4b/live-css-regressions','read_plan');
        $eventAbility='mad4b/readiness-event-observation';
        if(array_key_exists($eventAbility,$registered))
            $add('readiness_event','review_held_event_prerequisites',$s['alerts']['readiness_event_held'],$eventAbility,'read_plan');
        else $add('readiness_event','review_held_event_prerequisites',$s['alerts']['readiness_event_held'],null,'original_provider_rest_review');
        return $routes;
    }
    public static function catalog_inspection($input=[]){
        if(!self::authority_read_permission())return self::deny('catalog_read_denied');
        if(!is_array($input)||array_diff(array_keys($input),['company','environment','family','query','view','offset','limit','expected_evidence_sha256'])
            ||!is_string($input['company']??null)||!is_string($input['environment']??null))return self::deny('catalog_input_invalid');
        $family=$input['family']??'';$query=$input['query']??'';$view=$input['view']??'abilities';
        $offset=$input['offset']??0;$limit=$input['limit']??50;$expected=$input['expected_evidence_sha256']??'';
        if(!is_string($family)||strlen($family)>100||!is_string($query)||strlen($query)>160
            ||!in_array($view,['abilities','operations'],true)||!is_int($offset)||$offset<0||$offset>2500
            ||!is_int($limit)||$limit<1||$limit>100||!is_string($expected)
            ||($expected!==''&&!preg_match('/^[a-f0-9]{64}$/D',$expected))||($offset>0&&$expected===''))
            return self::deny('catalog_input_invalid');
        $plan=self::plan($input['company'],$input['environment'],'site.catalog.inspect');
        $latest=null;
        if(isset($plan['plan_sha256']))foreach(self::rows() as $r){
            if(!is_array($r)||($r['operation']??null)!=='site.catalog.inspect')continue;
            foreach(['company_code','environment','site_uuid','canonical_origin','plan_sha256'] as $key)
                if(($r[$key]??null)!==$plan[$key])continue 2;
            if($latest===null||($r['requested_epoch']??0)>($latest['requested_epoch']??0)
                ||(($r['requested_epoch']??0)===($latest['requested_epoch']??0)&&strcmp((string)($r['request_id']??''),(string)($latest['request_id']??''))>0))$latest=$r;
        }
        $state=$latest['state']??'NOT_CHECKED';
        if($state==='QUEUED'&&($latest['expires_epoch']??0)<time())$state='EXPIRED';
        $evidence=$latest['evidence_sha256']??null;
        $s=null;$fresh=false;
        if($state==='COMPLETED'&&is_string($evidence)&&preg_match('/^[a-f0-9]{64}$/D',$evidence)
            &&in_array($latest['result_contract']??null,['mad4b.company-site.catalog-readback.v1','mad4b.company-site.remote-catalog-readback.v1'],true)){
            $diag=self::receipt_diagnostic((array)($latest['diagnostic']??[]));$s=$diag['catalog_snapshot']??null;
            $at=strtotime((string)($latest['finished_at']??''));$fresh=$s!==null&&$at!==false&&$at<=time()&&$at>=time()-self::AGE;
        }
        if($expected!==''&&($s===null||$expected!==$evidence))return self::deny('catalog_snapshot_changed');
        $families=[];$rows=[];$registered=[];$candidateSet=[];
        if($s!==null){
            $candidateSet=array_fill_keys($s['candidates']??[],true);
            foreach($s['families'] as $category=>$members){
                $families[$category]=count($members);
                foreach($members as $name=>$readonly)$registered[$name]=[$category,$readonly];
            }
            if($view==='abilities'){
                foreach($registered as $name=>$r){
                    if(($family!==''&&$family!==$r[0])||($query!==''&&stripos($name.' '.$r[0],$query)===false))continue;
                    $rows[]=['ability'=>$name,'family'=>$r[0],'readonly'=>$r[1],
                        'registered'=>true,'control_plane_candidate'=>$s['candidates']===null?null:isset($candidateSet[$name])];
                }
                foreach($candidateSet as $name=>$_){
                    if(isset($registered[$name])||$family!==''||($query!==''&&stripos($name,$query)===false))continue;
                    $rows[]=['ability'=>$name,'family'=>null,'readonly'=>null,'registered'=>false,'control_plane_candidate'=>true];
                }
            }else foreach($s['operations']??[] as $id=>$r){
                if($family!==''&&$family!==$r[1])continue;
                if($query!==''&&stripos($id.' '.$r[0].' '.$r[1],$query)===false)continue;
                $rows[]=['operation'=>$id,'ability'=>$r[0],'provider'=>$r[1],
                    'registered'=>$r[2],'source_remote_parity_ready'=>$r[3],'central_execution_authorized'=>false];
            }
        }
        return ['contract'=>'mad4b.company.remote-catalog.v1','plan'=>$plan,'latest_state'=>$state,
            'summary_fresh'=>$fresh,'observed_at'=>$latest['finished_at']??null,'evidence_sha256'=>$evidence,
            'registered_count'=>$s===null?null:count($registered),'candidate_count'=>$s===null||$s['candidates']===null?null:count($candidateSet),
            'operation_count'=>$s===null||$s['operations']===null?null:count($s['operations']),
            'families'=>$families,'alerts'=>$s['alerts']??null,'alert_sources'=>$s['alert_sources']??null,'configuration_routing'=>$s['configuration_routing']??null,'provider_observations'=>$s['provider_observations']??null,'native_observations'=>$s['native_observations']??null,'alert_routes'=>$s===null?[]:self::alert_routes($s,$fresh),'view'=>$view,'total_matches'=>count($rows),
            'rows'=>array_slice($rows,$offset,$limit),'next_offset'=>$offset+$limit<count($rows)?$offset+$limit:null,
            'coverage_complete'=>false,'read_only'=>true,'authorization_conferred'=>false,'mutation_performed'=>false];
    }

    public static function registration_matches():bool {
        return self::central()&&is_object(self::$authority_registration)
            &&function_exists('wp_get_ability')&&wp_get_ability(self::ABILITY)===self::$authority_registration;
    }
    public static function authority_read_permission():bool {
        return self::owner()&&is_user_logged_in()
            &&class_exists('MAD4B_SCP_Policy',false)
            &&MAD4B_SCP_Policy::can_read()===true&&MAD4B_SCP_Policy::can_admin()===true;
    }
    /** Read the exact target and its latest existing diagnostic; never queue an operation. */
    public static function authority_inspection($input=[]){
        if(!self::authority_read_permission())return self::deny('authority_read_denied');
        if(!is_array($input)||array_diff(array_keys($input),['company','environment'])
            ||!is_string($input['company']??null)||!is_string($input['environment']??null))
            return self::deny('authority_input_invalid');
        $plan=self::plan($input['company'],$input['environment'],'site.authority.inspect');
        $latest=null;
        if(isset($plan['plan_sha256'])){
            foreach(self::rows() as $r){
                if(!is_array($r)||($r['operation']??null)!=='site.authority.inspect'
                    ||($r['company_code']??null)!==$plan['company_code']
                    ||($r['environment']??null)!==$plan['environment']
                    ||($r['site_uuid']??null)!==$plan['site_uuid']
                    ||($r['canonical_origin']??null)!==$plan['canonical_origin']
                    ||($r['plan_sha256']??null)!==$plan['plan_sha256'])continue;
                if($latest===null||(int)($r['requested_epoch']??0)>(int)($latest['requested_epoch']??0))$latest=$r;
            }
        }
        $summary=null;$fresh=false;$state=$latest['state']??'NOT_CHECKED';
        if($latest!==null&&$state==='QUEUED'&&(int)($latest['expires_epoch']??0)<time())$state='EXPIRED';
        if($state==='COMPLETED'&&in_array($latest['result_contract']??null,
            ['mad4b.company-site.authority-readback.v1','mad4b.company-site.remote-authority-readback.v1'],true)
            &&is_string($latest['evidence_sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$latest['evidence_sha256'])){
            $diag=self::receipt_diagnostic((array)($latest['diagnostic']??[]));
            if(is_array($diag)&&isset($diag['authority_summary'])){
                $summary=$diag['authority_summary'];
                $finished=strtotime((string)($latest['finished_at']??''));
                $fresh=$finished!==false&&$finished<=time()&&$finished>=time()-self::AGE;
            }
        }
        return ['contract'=>'mad4b.company.authority-inspection.v1','plan'=>$plan,
            'latest_state'=>$state,'summary'=>$summary,'summary_fresh'=>$fresh,
            'request_id'=>$latest['request_id']??null,
            'observed_at'=>$latest['finished_at']??null,
            'read_only'=>true,'execution_ready'=>false,'authorization_conferred'=>false,'mutation_performed'=>false];
    }
    /** Discover the existing workflow only when this Addon owns its read registration. */
    public static function project_authority_operation($rows){
        if(!is_array($rows)||!self::registration_matches())return $rows;
        $id='company_site_authority_inspection';
        if(array_key_exists($id,$rows))return $rows;
        $rows[$id]=['feature_id'=>'company-authority-management',
            'capability_tags'=>['company','authority','agent','agent-grant','runtime-gates','approval-ticket','inspection','readback'],
            'provider'=>'mad4b-company-portfolio-manager','registrar_id'=>'mad4b-company-portfolio-manager',
            'source_plugin'=>'mad4b-company-portfolio-manager','trust_class'=>'informational',
            'remote_ability'=>self::ABILITY,'status_ability'=>self::ABILITY,
            'local_surface'=>'wp-admin:Company Manager/Site Operations/Authority Management',
            'authority_surface'=>'mad4b-read','executor'=>'wordpress_native',
            'remote_mode'=>'existing_exact_site_plan_and_receipt_read_only',
            'remote_caller_role'=>'owner','production_policy'=>'deny','human_decision_required'=>false];
        return $rows;
    }
    public static function release_reconciliation_inspection($input=[]){
        if(!self::authority_read_permission())return self::deny('release_reconciliation_read_denied');
        if(!is_array($input)||array_diff(array_keys($input),['company','environment','expected_site_uuid'])
            ||!is_string($input['company']??null)||!is_string($input['environment']??null)
            ||!is_string($input['expected_site_uuid']??null)||!wp_is_uuid($input['expected_site_uuid']))
            return self::deny('release_reconciliation_input_invalid');
        if(!is_callable(['MAD4B_Company_Reconcile_Operation_Readiness_V1','inspect']))
            return self::deny('release_reconciliation_provider_unavailable');
        return MAD4B_Company_Reconcile_Operation_Readiness_V1::inspect($input['company'],$input['environment'],$input['expected_site_uuid']);
    }
    public static function project_remote_catalog($rows){
        if(!is_array($rows))return $rows;
        if(in_array(self::CATALOG_ABILITY,self::registered_read_abilities(),true)&&!isset($rows['company_remote_catalog'])){
            $rows['company_remote_catalog']=['feature_id'=>'company-remote-control-plane',
                'capability_tags'=>['company','federated','catalog','alerts','provider','reconciliation'],
                'provider'=>'mad4b-company-portfolio-manager','registrar_id'=>'mad4b-company-portfolio-manager',
                'source_plugin'=>'mad4b-company-portfolio-manager','trust_class'=>'informational',
                'remote_ability'=>self::CATALOG_ABILITY,'status_ability'=>self::CATALOG_ABILITY,
                'local_surface'=>'wp-admin:Company Manager/Site Operations',
                'authority_surface'=>'mad4b-read','executor'=>'wordpress_native',
                'remote_mode'=>'exact_site_catalog_receipt_read_only','remote_caller_role'=>'owner',
                'production_policy'=>'deny','human_decision_required'=>false];
        }
        if(in_array(self::RECONCILE_ABILITY,self::registered_read_abilities(),true)&&!array_key_exists('company_release_reconciliation',$rows)){
            $rows['company_release_reconciliation']=['feature_id'=>'company-release-reconciliation',
                'capability_tags'=>['company','release','reconciliation','authority','provider','readback'],
                'provider'=>'mad4b-company-portfolio-manager','registrar_id'=>'mad4b-company-portfolio-manager',
                'source_plugin'=>'mad4b-company-portfolio-manager','trust_class'=>'informational',
                'remote_ability'=>self::RECONCILE_ABILITY,'status_ability'=>self::RECONCILE_ABILITY,
                'local_surface'=>'wp-admin:Company Manager/Start Reconcile','authority_surface'=>'mad4b-read',
                'executor'=>'wordpress_native','remote_mode'=>'exact_site_original_preflight_read_only',
                'remote_caller_role'=>'owner','production_policy'=>'deny','human_decision_required'=>false];
        }
        return $rows;
    }

    private static function central():bool {
        return class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
            && MAD4B_Company_Portfolio_Manager_V1::staging()
            && class_exists('MAD4B_Company_Environment_Registry_V2',false);
    }
    private static function cli():bool {
        return self::central() && PHP_SAPI==='cli' && defined('WP_CLI') && WP_CLI
            && class_exists('WP_CLI',false) && get_current_user_id()===0
            && !WP_CLI::get_config('user');
    }
    public static function owner():bool {
        return self::central() && current_user_can('manage_options')
            && current_user_can('activate_plugins');
    }
    private static function deny(string $reason):WP_Error {
        return new WP_Error('mad4b_company_site_operations_'.$reason,
            'Exact Company Management site operation denied: '.$reason,['status'=>409]);
    }
    private static function target(string $company,string $environment):array {
        if(!self::central() || !preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$company)
            || !in_array($environment,['staging','production'],true))return [];
        $t=MAD4B_Company_Environment_Registry_V2::target($company,$environment);
        if(!is_array($t)||($t['company_id']??'')!==$company
            ||($t['environment']??'')!==$environment
            ||!wp_is_uuid((string)($t['site_uuid']??'')))return [];
        $url=untrailingslashit((string)($t['canonical_origin']??''));
        if(!preg_match('#^https://[a-z0-9.-]+$#i',$url)
            ||wp_parse_url($url,PHP_URL_HOST)===false)return [];
        return $t;
    }
    public static function plan(string $company,string $environment,string $operation):array {
        $base=['contract'=>self::CONTRACT.'.plan',
            'company_code'=>$company,'environment'=>$environment,'operation'=>$operation,
            'operation_registered'=>isset(self::OPERATIONS[$operation]),
            'central_execution_authorized'=>false,
            'requires_independent_host_local_wpcli_identity'=>true,
            'requires_original_site_policy'=>true,'generic_cli_allowed'=>false,
            'site_profile_mutation_allowed'=>false,'oauth_required_for_host_local'=>false,
            'credentials_returned'=>false,'effect_executed'=>false];
        if(!isset(self::OPERATIONS[$operation]))return $base+['state'=>'OPERATION_UNSUPPORTED'];
        $target=self::target($company,$environment);
        if(!$target)return $base+['state'=>'COMPANY_ENVIRONMENT_TARGET_UNVERIFIED'];
        $uuid=(string)$target['site_uuid'];$origin=untrailingslashit((string)$target['canonical_origin']);
        $identity=[self::CONTRACT,$company,$environment,$uuid,$origin,$operation];
        $hash=hash('sha256',implode("\n",$identity));
        $remote_candidate=!empty($target['write_authorized']);
        return $base+[
            'state'=>'ENROLLED_TARGET_REQUIRES_INDEPENDENT_HOST_LOCAL_READBACK',
            'plan_sha256'=>$hash,'site_uuid'=>$uuid,'canonical_origin'=>$origin,
            'label'=>self::OPERATIONS[$operation],
            'company_connection_state'=>(string)($target['connection_state']??'UNKNOWN'),
            'central_execution_authorized'=>false, // host-local route is not a signed central remote grant
            'remote_registry_candidate'=>$remote_candidate,
            'host_local_operation_eligible_for_preflight'=>true,
            'native_worker_operation'=>'mad4b company-site-ops',
            'reconciler'=>'Company Management -> exact site WP-CLI -> original local operation -> receipt',
            'receipt_claim'=>'original_site_owned_readback_not_original_313',
            'routing_policy'=>class_exists('MAD4B_Company_Central_Preferred_Router_V1',false)
                ? MAD4B_Company_Central_Preferred_Router_V1::routing_policy(
                    $company,$environment,$operation)
                : [
                    'state'=>'ROUTER_NOT_LOADED',
                    'preferred_lane'=>null,
                    'candidate_lanes'=>['vps_client_mcp_cross_ssh','company_manager_connected_api'],
                    'default_authorization'=>'company_manager_oauth',
                    'remote_write_requires_original_signed_grant'=>true,
                    'fallback'=>'pre_dispatch_only_same_target_no_replay_after_attempt'
                  ],
            'default_grant_authorization'=>'company_manager_oauth',
            'oauth_route_is_not_original_313_write_grant'=>true,
            'transport_choice_is_not_original_mutation_authority'=>true
        ];
    }
    private static function lock() {
        global $wpdb;
        $lock='mad4b_company_site_ops_queue_'.get_current_blog_id();
        return (int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))===1?$lock:null;
    }
    private static function unlock(?string $key):void {
        if($key){global $wpdb;$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key));}
    }
    private static function rows():array {
        $r=get_option(self::STORE,[]);return is_array($r)?$r:[];
    }
    public static function request(string $company,string $environment,string $operation,string $expected_sha,string $actor):array {
        if(!$actor || (!self::cli()&&!self::owner()))return ['state'=>'NOT_AUTHORIZED'];
        $plan=self::plan($company,$environment,$operation);
        if(!isset($plan['plan_sha256']) || !preg_match('/^[a-f0-9]{64}$/D',$expected_sha)
            ||!hash_equals($plan['plan_sha256'],$expected_sha))return ['state'=>'STALE_OR_UNVERIFIED_PLAN'];
        $lock=self::lock();if(!$lock)return ['state'=>'QUEUE_LOCK_BUSY'];
        try {
            $rows=self::rows();$now=time();
            foreach($rows as $id=>$r)if(($r['state']??'')==='QUEUED'
                &&($r['company_code']??'')===$company
                &&($r['environment']??'')===$environment
                &&($r['operation']??'')===$operation
                &&($r['expires_epoch']??0)>$now)
                return ['state'=>'ALREADY_QUEUED','request_id'=>$id,'plan_sha256'=>$expected_sha];
            if(count($rows)>=self::MAX_ITEMS){
                uasort($rows,static fn($a,$b)=>($a['requested_epoch']??0)<=>($b['requested_epoch']??0));
                foreach($rows as $id=>$r)if(count($rows)>=self::MAX_ITEMS
                    &&($r['state']??'')!=='QUEUED')unset($rows[$id]);
                if(count($rows)>=self::MAX_ITEMS)return ['state'=>'QUEUE_CAPACITY_REACHED'];
            }
            $id=wp_generate_uuid4();
            $rows[$id]=[
                'request_id'=>$id,'contract'=>self::CONTRACT.'.request',
                'company_code'=>$company,'environment'=>$environment,'operation'=>$operation,
                'site_uuid'=>$plan['site_uuid'],'canonical_origin'=>$plan['canonical_origin'],
                'plan_sha256'=>$plan['plan_sha256'],'state'=>'QUEUED',
                'requested_epoch'=>$now,'expires_epoch'=>$now+self::AGE,
                'actor'=>$actor,'created_at'=>gmdate('c'),
                'authority_granted'=>false,'original_313_certified'=>false
            ];
            if(!update_option(self::STORE,$rows,false)&&get_option(self::STORE)!==$rows)
                return ['state'=>'OPTION_WRITE_FAILED'];
            if(class_exists('MAD4B_SCP_Audit',false))
                MAD4B_SCP_Audit::record('mad4b/company-site-operation-requested',
                    ['request_id'=>$id,'company_code'=>$company,'environment'=>$environment,
                     'site_uuid'=>$plan['site_uuid'],'operation'=>$operation,
                     'plan_sha256'=>$expected_sha,'actor'=>$actor,
                     'authority_granted'=>false],'intent');
            return ['state'=>'QUEUED','request_id'=>$id,
                'plan_sha256'=>$expected_sha,'site_uuid'=>$plan['site_uuid'],
                'receipt_state'=>'AWAITING_INDEPENDENT_HOST_READBACK'];
        } finally {self::unlock($lock);}
    }
    public static function pending():array {
        if(!self::cli())return ['contract'=>self::CONTRACT.'.pending','authorized'=>false,'items'=>[]];
        $rows=[];$now=time();
        foreach(self::rows() as $r)if(($r['state']??'')==='QUEUED'
            &&(int)($r['expires_epoch']??0)>$now) {
            $rows[]=$r;if(count($rows)>=10)break;
        }
        return ['contract'=>self::CONTRACT.'.pending','authorized'=>true,
                'items'=>$rows,'count'=>count($rows)];
    }
    private static function receipt_diagnostic(array $candidate):?array {
        // Advisory-only status label, not a signed privilege or proof. Evidence
        // digest and the immutable host receipt remain the authoritative source.
        $catalog=null;
        if(array_key_exists('catalog_snapshot',$candidate)){
            $catalog=self::catalog_snapshot($candidate['catalog_snapshot']);
            if($catalog===null||($candidate['finding']??null)!=='CATALOG_INSPECTED')return null;
            unset($candidate['catalog_snapshot']);
        }
        $summary=$candidate['authority_summary']??null;
        if(array_key_exists('authority_summary',$candidate)){
            $keys=['agent','grant','gates','approval','remote_write','native_count'];
            if(!is_array($summary)||array_diff($keys,array_keys($summary))||array_diff(array_keys($summary),array_merge($keys,['registry_counts','native_scope'])))return null;
            $scope=$summary['native_scope']??null;
            if($scope!==null){
                if(!is_array($scope)||array_keys($scope)!==['central','site','unknown','featured_drift']||!is_bool($scope['featured_drift']))return null;
                $declared=0;$registered=0;
                foreach(['central','site','unknown'] as $family){
                    $pair=$scope[$family];if(!is_array($pair)||array_keys($pair)!==[0,1])return null;
                    foreach($pair as $v)if(!is_int($v)||$v<0||$v>1000)return null;
                    if($pair[1]>$pair[0])return null;
                    $declared+=$pair[0];$registered+=$pair[1];
                }
                if($declared>1000||$registered!==$summary['native_count'])return null;
            }
            $counts=$summary['registry_counts']??null;
            if($counts!==null){
                if($summary['agent']!==true||!is_array($counts)||array_keys($counts)!==['enabled_agents','enabled_subjects','grants','wildcard_grants'])return null;
                foreach($counts as $v)if(!is_int($v)||$v<0||$v>1000000000)return null;
                if($counts['wildcard_grants']>$counts['grants'])return null;
            }
            foreach(['agent','grant','gates','approval','remote_write'] as $key)
                if(!is_bool($summary[$key])&&$summary[$key]!==null)return null;
            if($summary['native_count']!==null&&(!is_int($summary['native_count'])||$summary['native_count']<0||$summary['native_count']>1000))return null;
            if(($candidate['finding']??null)!=='AUTHORITY_INSPECTED')return null;
            unset($candidate['authority_summary']);
        }
        if(array_keys($candidate)!==['route','finding','site_binding_verified','presentation_fresh','policy_blockers_count'])return null;
        if(!in_array($candidate['route'],['local_wpcli','vps_client_mcp_cross_ssh','unavailable'],true))return null;
        if(!in_array($candidate['finding'],[
            'BINDING_VERIFIED','BINDING_UNVERIFIED','PRESENTATION_VERIFIED','RUNTIME_INSPECTED','AUTHORITY_INSPECTED','CATALOG_INSPECTED',
            'PRESENTATION_EVIDENCE_NOT_VERIFIED','READINESS_COMPLETED',
            'READINESS_NOT_DUE','ORIGINAL_SIGNED_REMOTE_WRITE_REQUIRED',
            'REMOTE_SITE_POLICY_BLOCKED','REMOTE_SITE_PROFILE_UNREADY',
            'REMOTE_ROUTE_UNAVAILABLE','EXECUTION_FAILED','STATUS_UNVERIFIED'
        ],true))return null;
        foreach(['site_binding_verified','presentation_fresh'] as $key)
            if(!is_bool($candidate[$key])&&$candidate[$key]!==null)return null;
        if(!is_int($candidate['policy_blockers_count'])||$candidate['policy_blockers_count']<0
            ||$candidate['policy_blockers_count']>100)return null;
        if($summary!==null)$candidate['authority_summary']=$summary;
        if($catalog!==null)$candidate['catalog_snapshot']=$catalog;
        return $candidate;
    }
    public static function receipt(string $request_id,string $expected_sha,string $state,
                                  string $result_hash,string $result_contract,array $diagnostic=[]):array {
        if(!self::cli()||!wp_is_uuid($request_id)||!preg_match('/^[a-f0-9]{64}$/D',$expected_sha)
            ||!preg_match('/^[a-f0-9]{64}$/D',$result_hash)
            ||!in_array($state,['COMPLETED','NOT_DUE','BLOCKED','NOT_LOCALLY_BOUND','FAILED'],true)
            ||!in_array($result_contract,[
                'mad4b.cli-readiness.v1.run','mad4b.cli-readiness.v1.plan',
                'mad4b.company-site.binding-readback.v1',
                'mad4b.company-site.remote-binding-readback.v1',
                'mad4b.company-site.remote-readiness-plan.v1',
                'mad4b.company-site.remote-readiness-run.v1',
                'mad4b.company-site.runtime-readback.v1',
                'mad4b.company-site.authority-readback.v1',
                'mad4b.company-site.catalog-readback.v1',
                'mad4b.company-site.remote-catalog-readback.v1',
                'mad4b.company-site.remote-authority-readback.v1',
                'mad4b.company-site.content-readback.v1',
                'mad4b.company-site.remote-content-readback.v1',
                'mad4b.company-site.remote-presentation-readback.v1',
                'mad4b.presentation-browser-evidence.v1',
                'mad4b.company-site.runner-error.v1'],true))return ['state'=>'RECEIPT_REJECTED'];
        $lock=self::lock();if(!$lock)return ['state'=>'QUEUE_LOCK_BUSY'];
        try{
            $all=self::rows();$r=$all[$request_id]??null;
            if(!is_array($r)||($r['state']??'')!=='QUEUED'
                ||!hash_equals((string)($r['plan_sha256']??''),$expected_sha)
                ||(int)($r['expires_epoch']??0)<time())return ['state'=>'STALE_REQUEST'];
            $allowed_receipts=[
                'site.binding.inspect'=>[
                    'mad4b.company-site.binding-readback.v1'=>['COMPLETED','BLOCKED'],
                    'mad4b.company-site.remote-binding-readback.v1'=>['COMPLETED','BLOCKED']],
                'site.readiness.run'=>[
                    'mad4b.cli-readiness.v1.run'=>['COMPLETED','NOT_DUE'],
                    'mad4b.cli-readiness.v1.plan'=>['NOT_DUE','BLOCKED'],
                    'mad4b.company-site.remote-readiness-plan.v1'=>['NOT_DUE','BLOCKED'],
                    'mad4b.company-site.remote-readiness-run.v1'=>['COMPLETED']],
                'site.runtime.inspect'=>['mad4b.company-site.runtime-readback.v1'=>['COMPLETED']],
                'site.catalog.inspect'=>[
                    'mad4b.company-site.catalog-readback.v1'=>['COMPLETED'],
                    'mad4b.company-site.remote-catalog-readback.v1'=>['COMPLETED']],
                'site.authority.inspect'=>[
                    'mad4b.company-site.authority-readback.v1'=>['COMPLETED'],
                    'mad4b.company-site.remote-authority-readback.v1'=>['COMPLETED']],
                'site.content.inspect'=>[
                    'mad4b.company-site.content-readback.v1'=>['COMPLETED','BLOCKED'],
                    'mad4b.company-site.remote-content-readback.v1'=>['COMPLETED','BLOCKED']],
                'site.presentation.inspect'=>[
                    'mad4b.presentation-browser-evidence.v1'=>['COMPLETED','BLOCKED'],
                    'mad4b.company-site.remote-presentation-readback.v1'=>['COMPLETED','BLOCKED']],
            ];
            $source_allowed=$allowed_receipts[(string)$r['operation']][$result_contract]??[];
            if($result_contract==='mad4b.company-site.runner-error.v1')
                $source_allowed=['BLOCKED','NOT_LOCALLY_BOUND','FAILED'];
            if(!in_array($state,$source_allowed,true))return ['state'=>'RESULT_CONTRACT_OPERATION_MISMATCH'];
            $plan=self::plan((string)$r['company_code'],(string)$r['environment'],(string)$r['operation']);
            if(($plan['plan_sha256']??'')!==$expected_sha
                ||($plan['site_uuid']??'')!==$r['site_uuid']
                ||($plan['canonical_origin']??'')!==$r['canonical_origin'])return ['state'=>'TARGET_DRIFT'];
            $r['state']=$state;$r['finished_at']=gmdate('c');
            $r['evidence_sha256']=$result_hash;$r['result_contract']=$result_contract;
            $r['host_local_only']=!str_starts_with($result_contract,'mad4b.company-site.remote-');
            $r['original_313_certified']=false;
            if($r['operation']==='site.catalog.inspect'&&$state==='COMPLETED'&&!isset($diagnostic['catalog_snapshot']))return ['state'=>'RECEIPT_DIAGNOSTIC_INVALID'];
            if($r['operation']==='site.authority.inspect'&&$state==='COMPLETED'
                &&!isset($diagnostic['authority_summary']))return ['state'=>'RECEIPT_DIAGNOSTIC_INVALID'];
            if($diagnostic){
                $safe=self::receipt_diagnostic($diagnostic);
                if($safe===null)return ['state'=>'RECEIPT_DIAGNOSTIC_INVALID'];
                if(isset($safe['catalog_snapshot'])&&($r['operation']!=='site.catalog.inspect'||$state!=='COMPLETED'))return ['state'=>'RECEIPT_DIAGNOSTIC_INVALID'];
                if(isset($safe['authority_summary'])&&($r['operation']!=='site.authority.inspect'||$state!=='COMPLETED'))return ['state'=>'RECEIPT_DIAGNOSTIC_INVALID'];
                $r['diagnostic']=$safe;
                if($safe['route']==='vps_client_mcp_cross_ssh')$r['host_local_only']=false;
            }
            $all[$request_id]=$r;
            if(!update_option(self::STORE,$all,false)&&get_option(self::STORE)!==$all)
                return ['state'=>'OPTION_WRITE_FAILED'];
            if(class_exists('MAD4B_SCP_Audit',false))
                MAD4B_SCP_Audit::record('mad4b/company-site-operation-receipt',
                    ['request_id'=>$request_id,'site_uuid'=>$r['site_uuid'],
                    'operation'=>$r['operation'],'result_state'=>$state,
                    'result_contract'=>$result_contract,'evidence_sha256'=>$result_hash,
                    'original_313_certified'=>false],'ok');
            return ['state'=>$state,'request_id'=>$request_id,'evidence_sha256'=>$result_hash,
                    'original_313_certified'=>false];
        }finally{self::unlock($lock);}
    }
    public static function status(string $request_id):array {
        if(!self::cli()&&!self::owner())return ['state'=>'NOT_AUTHORIZED'];
        $row=self::rows()[$request_id]??null;
        if(!is_array($row))return ['state'=>'NOT_FOUND'];
        if(($row['state']??'')==='QUEUED'&&($row['expires_epoch']??0)<time())
            $row['state']='EXPIRED';
        return $row;
    }
    private static function cli_diagnostic(string $encoded,bool $catalog=false):array {
        if($encoded==='')return [];
        if(strlen($encoded)>($catalog?110000:700)||!preg_match('/^[A-Za-z0-9+\/=]+$/D',$encoded))return ['invalid'=>true];
        $decoded=base64_decode($encoded,true);
        if(!is_string($decoded)||strlen($decoded)>($catalog?81000:600))return ['invalid'=>true];
        $value=json_decode($decoded,true);
        return is_array($value)?$value:['invalid'=>true];
    }
    public static function cli_command(array $args,array $opts):void {
        if(!self::cli())WP_CLI::error('Central native site operator context required.');
        $op=$args[0]??'';
        $allowed=['company','environment','operation','expected-plan','request-id','state','evidence-sha','result-contract','diagnostic-b64'];
        if(count($args)!==1||array_diff(array_keys($opts),$allowed))WP_CLI::error('Unsupported site operation arguments');
        $v=match($op){
            'plan'=>self::plan((string)($opts['company']??''),(string)($opts['environment']??''),(string)($opts['operation']??'')),
            'request'=>self::request((string)($opts['company']??''),(string)($opts['environment']??''),(string)($opts['operation']??''),(string)($opts['expected-plan']??''),'native_host_operator'),
            'pending'=>self::pending(),
            'status'=>self::status((string)($opts['request-id']??'')),
            'receipt'=>self::receipt((string)($opts['request-id']??''),(string)($opts['expected-plan']??''),(string)($opts['state']??''),(string)($opts['evidence-sha']??''),(string)($opts['result-contract']??''),
                self::cli_diagnostic((string)($opts['diagnostic-b64']??''),in_array($opts['result-contract']??'',['mad4b.company-site.catalog-readback.v1','mad4b.company-site.remote-catalog-readback.v1'],true))),
            default=>['state'=>'OPERATION_UNSUPPORTED']
        };
        WP_CLI::line(wp_json_encode($v,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
        if(in_array($v['state']??'',['OPERATION_UNSUPPORTED','RECEIPT_REJECTED','STALE_REQUEST','TARGET_DRIFT','STALE_OR_UNVERIFIED_PLAN','RESULT_CONTRACT_OPERATION_MISMATCH','RECEIPT_DIAGNOSTIC_INVALID','NOT_AUTHORIZED','QUEUE_LOCK_BUSY','OPTION_WRITE_FAILED','QUEUE_CAPACITY_REACHED','COMPANY_ENVIRONMENT_TARGET_UNVERIFIED'],true))
            WP_CLI::error('Company site operation rejected');
    }
    public static function menu():void {
        if(!self::central()||!current_user_can('manage_options'))return;
        add_submenu_page('mad4b-company-brand-readiness','Federated Control Plane Manager',
          'Control Plane Manager','manage_options','mad4b-company-site-operations',[__CLASS__,'page']);
    }
    public static function page():void {
        if ( class_exists( 'MAD4B_Company_Brand_Readiness_Hub' ) && method_exists( 'MAD4B_Company_Brand_Readiness_Hub', 'render_company_nav' ) ) { echo '<div class="wrap">'; MAD4B_Company_Brand_Readiness_Hub::render_company_nav( 'mad4b-company-site-operations' ); echo '</div>'; }
        MAD4B_Company_Site_Operations_Dashboard_V1::render();
    }
    public static function admin_request():void {
        if(!self::owner())wp_die('Central company operator required', '', ['response'=>403]);
        $company=sanitize_key((string)($_POST['company']??''));
        $environment=sanitize_key((string)($_POST['environment']??''));
        $operation=sanitize_text_field((string)($_POST['operation']??''));
        $sha=(string)($_POST['expected_plan']??'');
        check_admin_referer('mad4b_company_site_ops_'.$sha);
        $r=self::request($company,$environment,$operation,$sha,'central_admin_'.get_current_user_id());
        $url=add_query_arg(['page'=>'mad4b-company-site-operations','company'=>$company,
            'environment'=>$environment,'request_state'=>$r['state']??'UNKNOWN',
            'request_id'=>(string)($r['request_id']??'')],admin_url('admin.php'));
        wp_safe_redirect($url);exit;
    }
    public static function rest():void {
        // Loaded lazily for genuine REST route registration; the UI module is
        // not parsed for ordinary visitor requests.
        require_once __DIR__.'/class-mad4b-company-site-operations-dashboard.php';
        $ns='mad4b-company-management/v1';
        register_rest_route($ns,'/remote-catalog',[
            'methods'=>'GET','permission_callback'=>[__CLASS__,'authority_read_permission'],
            'callback'=>static function($r){
                $input=[];foreach(['company','environment','family','query','view','offset','limit','expected_evidence_sha256'] as $key){
                    $v=$r->get_param($key);if($v===null)continue;
                    if(in_array($key,['offset','limit'],true)&&is_string($v)&&preg_match('/^[0-9]{1,4}$/D',$v))$v=(int)$v;
                    $input[$key]=$v;
                }return rest_ensure_response(self::catalog_inspection($input));
            }]);
        register_rest_route($ns,'/site-operations/plan',[
            'methods'=>'GET','permission_callback'=>[__CLASS__,'owner'],
            'callback'=>static fn($r)=>rest_ensure_response(self::plan(
                sanitize_key((string)$r['company']),sanitize_key((string)$r['environment']),
                (string)$r['operation']))]);
        register_rest_route($ns,'/site-operations/status/(?P<request_id>[a-f0-9-]{36})',[
            'methods'=>'GET','permission_callback'=>[__CLASS__,'owner'],
            'callback'=>static fn($r)=>rest_ensure_response(self::status((string)$r['request_id']))]);
        register_rest_route($ns,'/site-operations/overview',[
            'methods'=>'GET','permission_callback'=>[__CLASS__,'owner'],
            'callback'=>static fn($r)=>rest_ensure_response(MAD4B_Company_Site_Operations_Dashboard_V1::overview(
                (string)$r['company'],(string)$r['environment']))]);
        register_rest_route($ns,'/site-operations/requests',[
            'methods'=>'POST',
            'permission_callback'=>static fn($r)=>MAD4B_Company_Portfolio_Manager_V1::rest_write_permission($r),
            'callback'=>static function($r){
                $body=(array)$r->get_json_params();
                return rest_ensure_response(self::request(
                    sanitize_key((string)($body['company']??'')),
                    sanitize_key((string)($body['environment']??'')),
                    (string)($body['operation']??''),
                    (string)($body['expected_plan_sha256']??''),
                    'central_rest_admin_'.get_current_user_id()
                ));
            }]);
    }
    public static function abilities():void {
        if(!self::central() || !function_exists('wp_register_ability'))return;
        if(function_exists('wp_has_ability')&&!wp_has_ability(self::ABILITY)){
            self::$authority_registration=wp_register_ability(self::ABILITY,[
                'label'=>'Company Authority Inspection',
                'description'=>'Read exact company and environment authority inspection plan and existing diagnostic receipt. No execution, grant or policy change.',
                'category'=>'mad4b-read','permission_callback'=>[__CLASS__,'authority_read_permission'],
                'execute_callback'=>[__CLASS__,'authority_inspection'],
                'input_schema'=>['type'=>'object','properties'=>[
                    'company'=>['type'=>'string','maxLength'=>48],
                    'environment'=>['type'=>'string','enum'=>['staging','production']]],
                    'required'=>['company','environment'],'additionalProperties'=>false],
                'output_schema'=>['type'=>'object','additionalProperties'=>true],
                'meta'=>['public'=>false,'show_in_rest'=>false,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],
                    'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]
            ]);
        }
        if(function_exists('wp_has_ability')&&!wp_has_ability(self::CATALOG_ABILITY)){
            self::$catalog_registration=wp_register_ability(self::CATALOG_ABILITY,[
                'label'=>'Company Remote Control Plane Catalog',
                'description'=>'Read paginated exact-site capability and operation snapshot, alert counters and source registration status. Does not dispatch operations.',
                'category'=>'mad4b-read','permission_callback'=>[__CLASS__,'authority_read_permission'],
                'execute_callback'=>[__CLASS__,'catalog_inspection'],
                'input_schema'=>['type'=>'object','properties'=>[
                    'company'=>['type'=>'string','maxLength'=>48],'environment'=>['type'=>'string','enum'=>['staging','production']],
                    'family'=>['type'=>'string','maxLength'=>100],'query'=>['type'=>'string','maxLength'=>160],
                    'view'=>['type'=>'string','enum'=>['abilities','operations']],
                    'offset'=>['type'=>'integer','minimum'=>0,'maximum'=>2500],'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>100],
                    'expected_evidence_sha256'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$']],
                    'required'=>['company','environment'],'additionalProperties'=>false],
                'output_schema'=>['type'=>'object','additionalProperties'=>true],
                'meta'=>['public'=>false,'show_in_rest'=>false,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],
                    'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]
            ]);
        }
        if(function_exists('wp_has_ability')&&!wp_has_ability(self::RECONCILE_ABILITY)
            &&is_callable(['MAD4B_Company_Reconcile_Operation_Readiness_V1','inspect'])){
            self::$reconcile_registration=wp_register_ability(self::RECONCILE_ABILITY,[
                'label'=>'Company Release Reconciliation',
                'description'=>'Inspect exact-site original readiness, existing delegation reuse, central package integrity and protected release prerequisites. Does not approve or execute.',
                'category'=>'mad4b-read','permission_callback'=>[__CLASS__,'authority_read_permission'],
                'execute_callback'=>[__CLASS__,'release_reconciliation_inspection'],
                'input_schema'=>['type'=>'object','properties'=>[
                    'company'=>['type'=>'string','maxLength'=>48],
                    'environment'=>['type'=>'string','enum'=>['staging','production']],
                    'expected_site_uuid'=>['type'=>'string','format'=>'uuid']],
                    'required'=>['company','environment','expected_site_uuid'],'additionalProperties'=>false],
                'output_schema'=>['type'=>'object','additionalProperties'=>true],
                'meta'=>['public'=>false,'show_in_rest'=>false,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],
                    'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]
            ]);
        }
        $defs=[
            'mad4b/company-site-operation-plan'=>[
                'required'=>['company','environment','operation'],
                'props'=>['company'=>['type'=>'string'],'environment'=>['type'=>'string'],
                          'operation'=>['type'=>'string']],
                'callback'=>static fn($v)=>self::plan((string)($v['company']??''),
                    (string)($v['environment']??''),(string)($v['operation']??''))],
            'mad4b/company-site-operation-status'=>[
                'required'=>['request_id'],
                'props'=>['request_id'=>['type'=>'string']],
                'callback'=>static fn($v)=>self::status((string)($v['request_id']??''))]
        ];
        foreach($defs as $id=>$d){
            if(function_exists('wp_has_ability') && wp_has_ability($id))continue;
            wp_register_ability($id,[
                'label'=>str_replace('-',' ',str_replace('mad4b/','',$id)),
                'description'=>'Read original Company Management target plan and host-local operation receipt, without granting any host write.',
                'category'=>'mad4b-read',
                'permission_callback'=>static fn()=>self::owner(),
                'execute_callback'=>$d['callback'],
                'input_schema'=>['type'=>'object','properties'=>$d['props'],'required'=>$d['required'],'additionalProperties'=>false],
                'output_schema'=>['type'=>'object','additionalProperties'=>true],
                'meta'=>['public'=>false,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],
                    'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]
            ]);
        }
    }
    public static function boot():void {
        // REST_REQUEST is defined after plugins_loaded by WordPress; testing it
        // here would silently disable the dashboard's authenticated API.
        // Register only callbacks on public requests, not an active scan or IO.
        if(!self::central())return;
        add_action('rest_api_init',[__CLASS__,'rest']);
        add_action('wp_abilities_api_init',[__CLASS__,'abilities'],39);
        add_filter('mad4b_scp_remote_operation_catalog',[__CLASS__,'project_authority_operation'],30);
        add_filter('mad4b_scp_remote_operation_catalog',[__CLASS__,'project_remote_catalog'],30);
        if(is_admin()){
            require_once __DIR__.'/class-mad4b-company-site-operations-dashboard.php';
            add_action('admin_menu',[__CLASS__,'menu'],50);
            add_action('admin_enqueue_scripts',['MAD4B_Company_Site_Operations_Dashboard_V1','assets'],25);
            add_action('admin_post_mad4b_company_site_ops_request',[__CLASS__,'admin_request']);
        }
        if(defined('WP_CLI')&&WP_CLI&&class_exists('WP_CLI',false)){
            require_once __DIR__.'/class-mad4b-company-site-operations-dashboard.php';
            WP_CLI::add_command('mad4b company-site-ops',[__CLASS__,'cli_command']);
        }
    }}
