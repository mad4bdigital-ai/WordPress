<?php
/**
 * Release source selection + signed host preflight admission.
 * This layer never grants a release or modifies a company/site runtime.
 * The original release, owner, authorization and rollback policies still apply.
 */
defined('ABSPATH') || exit;
final class MAD4B_Release_Source_Admission {
    const CONTRACT='mad4b.release-source-admission.v1';
    const OPTION='mad4b_release_source_request_v1';
    const ACTION='mad4b_release_source_request';
    const ABILITY='mad4b/release-source-preflight-status';
    const MAX_AGE=900;
    const EVIDENCE_SUBDIR='mad4b-source-preflight';

    public static function boot() {
        add_action('admin_post_'.self::ACTION,array(__CLASS__,'handle_request'));
        add_action('wp_abilities_api_init',array(__CLASS__,'register_ability'),69);
        if(defined('WP_CLI') && WP_CLI && class_exists('WP_CLI'))
            WP_CLI::add_command('mad4b release-source-status',array(__CLASS__,'cli_status'));
        add_action('rest_api_init',array(__CLASS__,'register_read_route'));
    }
    private static function dir() {return WP_CONTENT_DIR.'/mu-plugins/'.self::EVIDENCE_SUBDIR.'/';}
    public static function request() {
        $v=get_option(self::OPTION,array());
        return is_array($v)?$v:array();
    }
    public static function validate_selection($kind,$ref) {
        if(!in_array($kind,array('local_integration','live_toursdev','github_master','github_candidate'),true))
            return new WP_Error('mad4b_release_source_kind_invalid','Unknown allowlisted source kind.');
        if(in_array($kind,array('local_integration','github_candidate'),true)) {
            if(!is_string($ref)||strlen($ref)>120||!preg_match('#^[A-Za-z0-9_][A-Za-z0-9._/-]*$#D',$ref)
                ||strpos($ref,'..')!==false||strpos($ref,'//')!==false||substr($ref,-1)==='/'
                ||substr($ref,-1)==='.'||substr($ref,-5)==='.lock')
                return new WP_Error('mad4b_release_source_ref_invalid','A bounded, safe Git branch is required.');
        }elseif($ref!=='')return new WP_Error('mad4b_release_source_ref_unexpected','This source does not accept a branch reference.');
        return array('type'=>$kind,'reference'=>$ref);
    }
    public static function can_read() {return current_user_can('manage_options');}
    // Re-selecting the same nonauthorizing request is a read/reuse action.
    // An explicit refresh or changed source/identity creates a new request.
    public static function selection_request($current,$next,$refresh=false) {
        if(!$refresh && is_array($current) && is_array($next)
           && is_int($current['requested_at']??null) && $current['requested_at']>0
           && $current['requested_at']<=($next['requested_at']??0)
           && ($current['contract']??null)==='mad4b.release-source-request.v1'
           && ($current['authorizing']??null)===false) {
            $same=true;
            foreach(array('type','reference','site_uuid','profile_digest','requested_by','contract','authorizing') as $k)
                if(!array_key_exists($k,$current)||!array_key_exists($k,$next)||$current[$k]!==$next[$k]){$same=false;break;}
            if($same)return $current;
        }
        return $next;
    }
    public static function handle_request() {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::can_read() || !current_user_can('update_plugins')
           || !class_exists('MAD4B_SCP_Site_Profile')
           || !MAD4B_SCP_Site_Profile::origin_enrolled()
           || !MAD4B_SCP_Site_Profile::user_is_enrolled(get_current_user_id()))
            wp_die('Enrolled administrator and update capability required.','',array('response'=>403));
        check_admin_referer(self::ACTION);
        $type=isset($_POST['source_kind'])&&is_string($_POST['source_kind'])
            ?sanitize_key(wp_unslash($_POST['source_kind'])):'';
        $ref=isset($_POST['source_ref'])&&is_string($_POST['source_ref'])
            ?trim((string)wp_unslash($_POST['source_ref'])):'';
        if(!in_array($type,array('local_integration','github_candidate'),true))$ref='';
        $v=self::validate_selection($type,$ref);
        if(is_wp_error($v))wp_die(esc_html($v->get_error_message()),'',array('response'=>422));
        $v['site_uuid']=MAD4B_SCP_Site_Profile::site_uuid();
        $v['profile_digest']=MAD4B_SCP_Site_Profile::profile_digest();
        $v['requested_by']=(int)get_current_user_id();
        $v['requested_at']=time();
        $v['contract']='mad4b.release-source-request.v1';
        $v['authorizing']=false;
        $current=self::request();
        $refresh=isset($_POST['refresh_preflight']) && $_POST['refresh_preflight']==='1';
        $next=self::selection_request($current,$v,$refresh);
        if($next!==$current)update_option(self::OPTION,$next,false);
        wp_safe_redirect(admin_url('admin.php?page=mad4b-runtime-components&tab=maintenance#mad4b-release-source-selector'));
        exit;
    }
    /** Recompute the same sorted file->SHA-256 inventory as the host collector. */
    public static function current_site_inventory() {
        $root=WP_CONTENT_DIR.'/plugins/mad4b-site-control-plane';
        if(!is_dir($root)||is_link($root))return new WP_Error('mad4b_preflight_target_missing','Control Plane root missing');
        $items=array();$total=0;$limit=268435456;
        try {
            $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
            foreach($iterator as $file) {
                if($file->isLink())return new WP_Error('mad4b_preflight_target_symlink','Unexpected Control Plane symlink');
                if(!$file->isFile())continue;
                $path=$file->getPathname();
                $name='plugin/'.str_replace(DIRECTORY_SEPARATOR,'/',substr($path,strlen($root)+1));
                $size=$file->getSize();$total+=$size;
                if($total>$limit||count($items)>=6000||$size>$limit||!$file->isReadable())
                    return new WP_Error('mad4b_preflight_target_inventory_budget','Control Plane exceeds bounded verification');
                $hash=hash_file('sha256',$path);
                if($hash===false)return new WP_Error('mad4b_preflight_target_hash_failed','Unreadable Control Plane file');
                $items[$name]=$hash;
            }
            $mu=WP_CONTENT_DIR.'/mu-plugins';
            if(is_dir($mu)) {
                $list=scandir($mu);
                if(!is_array($list))return new WP_Error('mad4b_preflight_mu_listing_failed','Cannot inspect MU files');
                foreach($list as $name) {
                    if($name==='.'||$name==='..'||substr($name,-4)!=='.php'||stripos($name,'mad4b')===false)continue;
                    $file=$mu.'/'.$name;
                    if(is_link($file))return new WP_Error('mad4b_preflight_mu_symlink','Unexpected selected MU symlink');
                    if(!is_file($file))continue;
                    $size=filesize($file);$total+=$size;
                    if($total>$limit||count($items)>=6000||$size>$limit||!is_readable($file))
                        return new WP_Error('mad4b_preflight_mu_inventory_budget','Selected MU exceeds budget');
                    $hash=hash_file('sha256',$file);
                    if($hash===false)return new WP_Error('mad4b_preflight_mu_hash_failed','Unreadable MU file');
                    $items['mu/'.$name]=$hash;
                }
            }
        } catch(Throwable $e) {return new WP_Error('mad4b_preflight_inventory_exception','Cannot compute exact target inventory');}
        ksort($items,SORT_STRING);$lines='';
        foreach($items as $name=>$hash)$lines.=$name."\0".$hash."\n";
        return array('sha256'=>hash('sha256',$lines),'files'=>count($items));
    }
    private static function evidence_file() {return self::dir().'attestation.json';}
    /** A signed qualification is necessary, NEVER sufficient, for code deployment. */
    public static function check($expected_source_sha='') {
        $out=array('contract'=>self::CONTRACT,'preflight_ready'=>false,'authorizing'=>false,
                   'grant_created'=>false,'release_approved'=>false,'blockers'=>array(),
                   'source_sha'=>'','target_inventory_verified'=>false);
        $request=self::request();
        if(($request['contract']??'')!=='mad4b.release-source-request.v1'
           || !isset($request['type'],$request['reference']) || empty($request['site_uuid'])) {
            $out['blockers'][]='source_not_selected';return $out;
        }
        if(!class_exists('MAD4B_SCP_Site_Profile')
           || !MAD4B_SCP_Site_Profile::origin_enrolled()
           || !MAD4B_SCP_Site_Profile::site_urls_match_enrollment()
           || (string)($request['site_uuid']??'')!==(string)MAD4B_SCP_Site_Profile::site_uuid()
           || !hash_equals((string)($request['profile_digest']??''),(string)MAD4B_SCP_Site_Profile::profile_digest())) {
            $out['blockers'][]='source_site_profile_changed';return $out;
        }
        $path=self::evidence_file();$public=self::dir().'release-public.pem';
        if(!is_file($path)||is_link($path)||!is_file($public)||is_link($public)) {
            $out['blockers'][]='signed_host_preflight_missing';return $out;
        }
        if(filesize($path)>16384 || filesize($public)>8192 || !function_exists('openssl_verify')) {
            $out['blockers'][]='signed_host_preflight_unavailable';return $out;
        }
        $envelope=json_decode((string)file_get_contents($path),true);
        if(!is_array($envelope)||array_keys($envelope)!==array('contract','payload_b64','signature_b64')
           ||($envelope['contract']??'')!=='mad4b.host-source-preflight-signature.v1') {
            $out['blockers'][]='signed_host_preflight_format_invalid';return $out;
        }
        $raw=base64_decode((string)$envelope['payload_b64'],true);
        $signature=base64_decode((string)$envelope['signature_b64'],true);
        $key=openssl_pkey_get_public((string)file_get_contents($public));
        if(!is_string($raw)||!is_string($signature)||$key===false
           ||openssl_verify($raw,$signature,$key,OPENSSL_ALGO_SHA256)!==1) {
            $out['blockers'][]='signed_host_preflight_signature_invalid';return $out;
        }
        $e=json_decode($raw,true);$now=time();
        if(!is_array($e)||($e['contract']??'')!=='mad4b.host-source-preflight.v1'
           ||!preg_match('/^[a-f0-9]{40}$/D',(string)($e['source_sha']??''))
           ||!preg_match('/^[a-f0-9]{64}$/D',(string)($e['target_inventory_sha256']??''))
           ||($e['reconciliation_ready']??false)!==true
           ||($e['source_manifest_ready']??false)!==true
           ||($e['authorizing']??null)!==false
           ||(int)($e['issued_at']??0)>$now+30
           ||(int)($e['expires_at']??0)<=$now
           ||(int)($e['expires_at']??0)-(int)($e['issued_at']??0)>self::MAX_AGE
           ||(string)($e['site_uuid']??'')!==(string)$request['site_uuid']
           ||(string)($e['profile_digest']??'')!==(string)$request['profile_digest']
           ||(string)($e['origin']??'')!==untrailingslashit(home_url())
           ||(string)($e['source_kind']??'')!==(string)$request['type']
           ||(string)($e['source_reference']??'')!==(string)$request['reference']
           ||(int)($e['issued_at']??0)<(int)($request['requested_at']??0)-30) {
            $out['blockers'][]='signed_host_preflight_binding_invalid';return $out;
        }
        $out['source_sha']=$e['source_sha'];
        if($expected_source_sha!==''&&!hash_equals((string)$expected_source_sha,(string)$e['source_sha'])) {
            $out['blockers'][]='selected_source_sha_mismatch';return $out;
        }
        $current=self::current_site_inventory();
        if(is_wp_error($current)||!hash_equals((string)$e['target_inventory_sha256'],(string)($current['sha256']??''))) {
            $out['blockers'][]='target_inventory_changed_after_preflight';return $out;
        }
        $out['target_inventory_verified']=true;
        $out['preflight_ready']=true;
        $out['receipt_sha256']=hash('sha256',$raw);
        $out['expires_at']=(int)$e['expires_at'];
        return $out;
    }
    public static function require_for_release($sha) {
        $result=self::check((string)$sha);
        return !empty($result['preflight_ready']) ? true
            : new WP_Error('mad4b_release_source_preflight_required',
                'A fresh, exact, signed Host reconciliation preflight must qualify the selected source and target before code release.',
                array('blockers'=>$result['blockers'],'source_sha'=>$result['source_sha']));
    }
    public static function register_ability() {
        if(!function_exists('wp_register_ability')||wp_has_ability(self::ABILITY))return;
        wp_register_ability(self::ABILITY,array(
            'label'=>'Release Source Preflight Status',
            'description'=>'Read signed Host reconciliation evidence without granting deploy authority.',
            'category'=>'mad4b-read','permission_callback'=>array(__CLASS__,'can_read'),
            'execute_callback'=>array(__CLASS__,'ability_status'),
            'input_schema'=>array('type'=>'object','additionalProperties'=>false),
            'output_schema'=>array('type'=>'object','additionalProperties'=>true),
            'meta'=>array('public'=>false,'show_in_rest'=>false,
                'mcp'=>array('public'=>false,'type'=>'tool','surface'=>'read','production_mutation_allowed'=>false),
                'annotations'=>array('readonly'=>true,'destructive'=>false,'idempotent'=>true)),
        ));
    }
    /** Local and SSH WP-CLI use the same existing read-only Ability and principal. */
    public static function cli_status($args,$assoc_args) {
        if($args || $assoc_args){WP_CLI::error('No source, scope or mutation arguments are accepted.');return;}
        if(!self::can_read()){WP_CLI::error('Admin permission required.');return;}
        if(!function_exists('wp_get_ability') || !wp_has_ability(self::ABILITY)){WP_CLI::error('Original source status Ability unavailable.');return;}
        $result=wp_get_ability(self::ABILITY)->execute(array());
        if(is_wp_error($result)){WP_CLI::error($result->get_error_message());return;}
        WP_CLI::line(wp_json_encode($result,JSON_UNESCAPED_SLASHES));
    }
    public static function ability_status($input=array()) {
        if(!self::can_read())return new WP_Error('mad4b_source_preflight_admin_required','Admin permission required');
        return array('selection'=>self::request(),'admission'=>self::check(),'source_observation'=>self::dynamic_source_status(),'presentation'=>self::presentation_status());
    }
    public static function host_report_status() {
        $path=self::dir().'status.json';
        if(!is_file($path)||is_link($path)||filesize($path)>10000)return array('state'=>'AWAITING_HOST_PREFLIGHT');
        $row=json_decode((string)file_get_contents($path),true);
        if(!is_array($row)||!in_array(($row['status']??''),array('NEEDS_RECONCILIATION','NEEDS_PACKAGE_PROVENANCE','READY_FOR_CERTIFICATION_REVIEW','BLOCKED'),true))
            return array('state'=>'AWAITING_HOST_PREFLIGHT');
        $req=self::request();
        if((int)($row['processed_at']??0)<(int)($req['requested_at']??0))
            return array('state'=>'AWAITING_HOST_PREFLIGHT');
        return array('state'=>$row['status'], 'conflicts'=>max(0,(int)($row['conflicts']??0)),
            'signed_qualification'=>!empty($row['signed']),
            'plan_sha'=>(string)($row['reconciliation_plan_sha256']??''),
            'source_sha'=>preg_match('/^[a-f0-9]{40}$/D',(string)($row['source_sha']??'')) ? (string)$row['source_sha'] : '');
    }
    /** Last request-bound report, for display only; never current evidence. */
    public static function last_report_observation($row,$req,$now) {
        if(!is_array($row)||!is_array($req)||($req['type']??'')!=='local_integration'
           ||($row['authorizing']??null)!==false
           ||!in_array($row['status']??'',array('NEEDS_RECONCILIATION','NEEDS_PACKAGE_PROVENANCE','READY_FOR_CERTIFICATION_REVIEW'),true)
           ||!is_int($req['requested_at']??null)||!is_int($row['processed_at']??null)||$row['processed_at']<$req['requested_at']
           ||$row['processed_at']>$now+30
           ||!preg_match('/^[a-f0-9]{40}$/D',(string)($row['source_sha']??''))
           ||!is_int($row['conflicts']??null)||$row['conflicts']<0)return null;
        ksort($req,SORT_STRING);
        $sha=hash('sha256',wp_json_encode($req,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n");
        if(!hash_equals($sha,(string)($row['request_sha']??'')))return null;
        return array('source_sha'=>$row['source_sha'],'state'=>$row['status'],'conflicts'=>$row['conflicts'],
            'processed_at'=>$row['processed_at'],'observation_only'=>true,'authorizing'=>false);
    }
    private static function last_report() {
        if(!self::can_read())return null;
        $path=self::dir().'status.json';
        if(!is_file($path)||is_link($path)||filesize($path)>10000)return null;
        return self::last_report_observation(json_decode((string)file_get_contents($path),true),self::request(),time());
    }
    private static function last_report_text($row) {
        if(!is_array($row))return 'No request-matched report recorded';
        return substr($row['source_sha'],0,12).' · '.$row['conflicts'].' differences · '.gmdate('Y-m-d H:i:s',$row['processed_at']).' UTC (last report, not current verification)';
    }
    /** Read-only projection; never a source of admission or a signed receipt. */
    public static function dynamic_source_status() {
        $req=self::request();$host=self::host_report_status();
        if(($req['type']??'')!=='local_integration')
            return array('state'=>'LOCAL_SOURCE_OBSERVATION_NOT_APPLICABLE','host'=>$host,'authorizing'=>false);
        $path=self::dir().'source-observation.json';
        $unavailable=array('state'=>'AWAITING_CURRENT_SOURCE_OBSERVATION','authorizing'=>false);
        if(!is_file($path)||is_link($path)||filesize($path)>8192)return $unavailable;
        $row=json_decode((string)file_get_contents($path),true);
        $sorted=$req;ksort($sorted,SORT_STRING);
        $request_sha=hash('sha256',wp_json_encode($sorted,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n");
        $now=time();$at=$row['observed_at']??null;
        if(!is_array($row)||($row['contract']??'')!=='mad4b.host-source-observation.v1'
           ||($row['authorizing']??null)!==false||($row['observation_only']??null)!==true
           ||($row['source_kind']??'')!==$req['type']||($row['source_reference']??'')!==($req['reference']??'')
           ||!hash_equals($request_sha,(string)($row['request_sha']??''))
           ||!is_int($at)||$at>$now+30||$now-$at>660
           ||!preg_match('/^[a-f0-9]{40}$/D',(string)($row['current_head']??'')))return $unavailable;
        $head=$row['current_head'];
        $current=($row['report_current']??null)===true && ($host['source_sha']??'')===$head;
        $signed=self::check($head);
        return array('state'=>$current?'CURRENT_SOURCE_REPORT':'SOURCE_PREFLIGHT_REFRESH_REQUIRED',
            'current_head'=>$head,'report_source_sha'=>$host['source_sha']??'',
            'host_reconciliation'=>$current?$host['state']:'AWAITING_CURRENT_PREFLIGHT',
            'conflicts'=>$current?($host['conflicts']??null):null,
            'observed_at'=>$at,'signed_current_preflight'=>$current&&!empty($signed['preflight_ready']),
            'blockers'=>$signed['blockers']??array(),'authorizing'=>false);
    }
    public static function validate_branch_catalog($row,$now) {
        $empty=array('state'=>'AWAITING_BRANCH_DISCOVERY','branches'=>array());
        if(!is_array($row)||($row['contract']??'')!=='mad4b.local-source-branch-catalog.v1'
           ||($row['observation_only']??null)!==true||($row['authorizing']??null)!==false
           ||!is_int($row['observed_at']??null)||$row['observed_at']>$now+30||$now-$row['observed_at']>660
           ||!is_array($row['branches']??null)||count($row['branches'])>1000)return $empty;
        $branches=array();$seen=array();
        foreach($row['branches'] as $item){
            if(!is_array($item)||!is_string($item['reference']??null)||!is_string($item['head']??null)
               ||strpos($item['reference'],'@')!==false||is_wp_error(self::validate_selection('local_integration',$item['reference']))
               ||!preg_match('/^[a-f0-9]{40}$/D',$item['head'])||isset($seen[$item['reference']]))return $empty;
            $seen[$item['reference']]=true;
            $branches[]=array('reference'=>$item['reference'],'head'=>$item['head']);
        }
        return array('state'=>'CURRENT_BRANCH_CATALOG','branches'=>$branches,'observed_at'=>$row['observed_at']);
    }
    public static function local_branch_catalog() {
        $path='/run/mad4b-source-discovery/branches.json';
        $empty=array('state'=>'AWAITING_BRANCH_DISCOVERY','branches'=>array());
        if(!self::can_read()||!is_file($path)||is_link($path)||filesize($path)>262144
           ||fileowner($path)!==0||filegroup($path)!==33||(fileperms($path)&0777)!==0640)return $empty;
        return self::validate_branch_catalog(json_decode((string)file_get_contents($path),true),time());
    }
    public static function validate_component_observation($row,$kind,$req,$head,$now,$expected_total=null,$expected_plan='') {
        $empty=array('state'=>'AWAITING_CURRENT_COMPONENT_REVIEW','components'=>array());
        $incremental=$kind==='incremental';
        $contract=$incremental?'mad4b.incremental-source-review.v1':'mad4b.source-component-review.v1';
        $key=$incremental?'affected_components':'components';
        $total_key=$incremental?'affected_logical_paths':'total';
        ksort($req,SORT_STRING);
        $request_sha=hash('sha256',wp_json_encode($req,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n");
        if(!is_array($row)||($row['contract']??'')!==$contract
           ||($row['observation_only']??null)!==true||($row['authorizing']??null)!==false
           ||!is_string($head)||!preg_match('/^[a-f0-9]{40}$/D',$head)||($row['commit']??'')!==$head
           ||!hash_equals($request_sha,(string)($row['request_sha']??''))
           ||!is_int($row['observed_at']??null)||$row['observed_at']>$now+30||$now-$row['observed_at']>($incremental?660:1800)
           ||!is_array($row[$key]??null)||count($row[$key])>1000
           ||!is_int($row[$total_key]??null)||$row[$total_key]<0||$row[$total_key]>12000
           ||(!$incremental&&(!is_int($expected_total)||$row[$total_key]!==$expected_total||!preg_match('/^[a-f0-9]{64}$/D',$expected_plan)||($row['reconciliation_plan_sha256']??'')!==$expected_plan)))return $empty;
        if($incremental && (($row['source_reference']??'')!==($req['reference']??'')
           ||($row['full_preflight_required']??null)!==true))return $empty;
        $components=array();$sum=0;
        foreach($row[$key] as $name=>$count){
            if(!is_string($name)||strlen($name)>240||preg_match('/[[:cntrl:]]/',$name)||!is_int($count)||$count<1||$count>12000)return $empty;
            $components[$name]=$count;$sum+=$count;
        }
        if($sum!==$row[$total_key])return $empty;
        arsort($components,SORT_NUMERIC);
        $out=array('state'=>'CURRENT_COMPONENT_REVIEW','components'=>$components,'total'=>$sum,'observed_at'=>$row['observed_at']);
        if(!$incremental && is_array($row['progress']??null)) {
            $p=$row['progress'];$valid=($p['review_only']??null)===true&&($p['authorizing']??null)===false;
            foreach(array('unchanged','changed','new','no_longer_different','previous_total') as $k)
                if(!is_int($p[$k]??null)||$p[$k]<0||$p[$k]>12000)$valid=false;
            if($valid && $p['unchanged']+$p['changed']+$p['new']===$sum
                && $p['unchanged']+$p['changed']+$p['no_longer_different']===$p['previous_total']
                && preg_match('/^[a-f0-9]{64}$/D',(string)($p['previous_plan_sha256']??'')))
                $out['progress']=array_intersect_key($p,array_flip(array('unchanged','changed','new','no_longer_different','previous_total','previous_plan_sha256','review_only','authorizing')));
        }
        if($incremental){
            foreach(array('blobs_hashed','blobs_reused','bytes_hashed') as $metric){
                if(!is_int($row[$metric]??null)||$row[$metric]<0)return $empty;
                $out[$metric]=$row[$metric];
            }
            $out['cache_state']=(string)($row['cache_state']??'');
        }
        return $out;
    }
    private static function component_observation($kind,$req,$head,$total=null,$plan='') {
        $empty=array('state'=>'AWAITING_CURRENT_COMPONENT_REVIEW','components'=>array());
        if(!self::can_read()||($req['type']??'')!=='local_integration')return $empty;
        $path='/run/mad4b-source-discovery/'.($kind==='incremental'?'incremental-review.json':'component-review.json');
        if(!is_file($path)||is_link($path)||filesize($path)>262144||fileowner($path)!==0||filegroup($path)!==33||(fileperms($path)&0777)!==0640)return $empty;
        return self::validate_component_observation(json_decode((string)file_get_contents($path),true),$kind,$req,$head,time(),$total,$plan);
    }
    private static function component_text($review) {
        if($review['state']!=='CURRENT_COMPONENT_REVIEW')return 'Awaiting current component review';
        $rows=array();
        foreach($review['components'] as $name=>$count)$rows[]=$name.': '.$count;
        $text=$rows?implode(' | ',$rows):'No differences in this observation';
        if(isset($review['progress'])) { $p=$review['progress']; $text.=' | Since previous observation: unchanged '.$p['unchanged'].', changed '.$p['changed'].', new '.$p['new'].', no longer different '.$p['no_longer_different'].' (not approval)'; }
        return $text;
    }
    /** One display contract for server render, REST and the existing Ability. */
    public static function presentation_status() {
        $r=self::request();$type=(string)($r['type']??'');$ref=(string)($r['reference']??'');
        if($type==='local_integration'){
            $d=self::dynamic_source_status();
            $state=$d['state'];
            $host=$d['host_reconciliation']??$state;
            $head=$d['current_head']??'';
            $report=$d['report_source_sha']??'';
            $conflicts=$d['conflicts']??null;
            $ready=($d['signed_current_preflight']??false)===true;
            $blockers=$d['blockers']??array('current_source_observation_unavailable');
        }else{
            $h=self::host_report_status();$signed=self::check();
            $state='LOCAL_SOURCE_OBSERVATION_NOT_APPLICABLE';$host=$h['state'];
            $head='';$report=$h['source_sha']??'';
            $conflicts=$h['conflicts']??null;$ready=!empty($signed['preflight_ready']);
            $blockers=$signed['blockers']??array();
        }
        return array('contract'=>'mad4b.release-source-presentation.v1','source_type'=>$type,
            'source_reference'=>$ref,'current_head'=>$head,'report_source_sha'=>$report,
            'source_state'=>$state,'host_reconciliation'=>$host,'conflicts'=>$conflicts,
            'signed_current_preflight'=>$ready,'blockers'=>$blockers,
            'authorizing'=>false,'observation_only'=>true,'branch_catalog'=>self::local_branch_catalog(),
            'last_report'=>self::last_report(),
            'incremental_review'=>self::component_observation('incremental',$r,$head),
            'component_review'=>self::component_observation('reconciliation',$r,$head,$conflicts,self::host_report_status()['plan_sha']??''));
    }
    public static function register_read_route() {
        register_rest_route('mad4b-source-preflight/v1','/status',array(
            'methods'=>'GET','permission_callback'=>array(__CLASS__,'can_read'),
            'callback'=>array(__CLASS__,'rest_status')));
    }
    public static function rest_status($request) {
        if(!self::can_read())return new WP_Error('mad4b_source_preflight_admin_required','Admin permission required',array('status'=>403));
        if($request->get_method()!=='GET'||$request->get_body()!==''
           ||array_diff(array_keys($request->get_query_params()),array('_wpnonce','rest_route')))
            return new WP_Error('mad4b_source_status_read_only','Only the existing local source status can be read.',array('status'=>422));
        $response=rest_ensure_response(self::presentation_status());
        $response->header('Cache-Control','private, no-store, max-age=0');
        return $response;
    }
    private static function status_field($label,$field,$value) {
        echo '<p><strong>'.esc_html($label).':</strong> <span data-source-field="'.esc_attr($field).'">'.esc_html($value).'</span></p>';
    }
    public static function render_selector() {
        if(!self::can_read())return;
        $r=self::request();$type=(string)($r['type']??'');$ref=(string)($r['reference']??'');
        echo '<section id="mad4b-release-source-selector" class="mad4b-scp-panel"><h3>Release Source &amp; Reconciliation Preflight</h3>';
        echo '<p>Choose the source to inspect. Selecting the same source keeps its existing request. Reconciliation is automatic; independent signed proof is required for release review, not source inspection.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<input type="hidden" name="action" value="'.esc_attr(self::ACTION).'">';
        wp_nonce_field(self::ACTION);
        echo '<p><label>Release source <select name="source_kind">';
        $types=array('local_integration'=>'Local Git branch / master','live_toursdev'=>'Live Tours.dev code','github_master'=>'GitHub master','github_candidate'=>'GitHub candidate branch');
        foreach($types as $key=>$title)echo '<option value="'.esc_attr($key).'" '.selected($type,$key,false).'>'.esc_html($title).'</option>';
        echo '</select></label></p><p><label>Branch (only for local/candidate) <input class="regular-text" name="source_ref" '.($type==='local_integration'?'list="mad4b-source-local-branches" ':'').'maxlength="120" value="'.esc_attr($ref).'" placeholder="Search or enter a branch"></label></p>';
        $catalog=self::local_branch_catalog();
        echo '<datalist id="mad4b-source-local-branches">';
        foreach($catalog['branches'] as $branch)echo '<option value="'.esc_attr($branch['reference']).'" label="'.esc_attr(substr($branch['head'],0,10)).'"></option>';
        echo '</datalist><p class="description" data-source-branch-feedback>'.esc_html($catalog['state']==='CURRENT_BRANCH_CATALOG'?count($catalog['branches']).' local branches discovered.':'Branch discovery unavailable; enter an exact branch manually.').'</p>';
        if(current_user_can('update_plugins'))echo '<button type="submit" class="button button-primary">Select source</button> <button type="submit" name="refresh_preflight" value="1" class="button button-secondary">Request fresh reconciliation</button>';
        echo '</form>';
        $view=self::presentation_status();
        echo '<div data-mad4b-source-status data-url="'.esc_url(rest_url('mad4b-source-preflight/v1/status')).'" data-nonce="'.esc_attr(wp_create_nonce('wp_rest')).'">';
        self::status_field('Source status','selection',($view['source_type']?:'UNSELECTED').($view['source_reference']?' / '.$view['source_reference']:''));
        self::status_field('Resolved Git commit','current_head',$view['current_head']?:'Unavailable');
        self::status_field('Report commit','report_source_sha',$view['report_source_sha']?:'Unavailable');
        self::status_field('Last recorded report','last_report',self::last_report_text($view['last_report']));
        self::status_field('Source synchronization','source_state',$view['source_state']);
        self::status_field('Host reconciliation','host_reconciliation',$view['host_reconciliation']);
        self::status_field('Differences awaiting review','conflicts',is_int($view['conflicts'])?(string)$view['conflicts']:'Awaiting current report');
        self::status_field('Signed Host preflight (release review only)','signed_current_preflight',$view['signed_current_preflight']?'QUALIFIED FOR RELEASE REVIEW':'NOT QUALIFIED');
        self::status_field('Blockers','blockers',implode(', ',$view['blockers'])?:'None reported');
        self::status_field('Git changes in latest observation (not site differences)','incremental_components',self::component_text($view['incremental_review']));
        self::status_field('Current site differences by component','reconciliation_components',self::component_text($view['component_review']));

        echo '<p><button type="button" class="button button-secondary" data-source-refresh>Refresh status</button> <span role="status" aria-live="polite" data-source-feedback>Status display refreshes while this page is visible; Host evidence is refreshed separately.</span></p></div>';
        wp_enqueue_script('mad4b-source-preflight-ui',trailingslashit((defined('WPMU_PLUGIN_URL') ? WPMU_PLUGIN_URL : content_url('/mu-plugins'))).'mad4b-source-preflight-ui.js',array(),'1.1.2',true);
        echo '<p><em>This screen does not approve or execute a release. Original signed package, owner, grant and rollback gates remain mandatory.</em></p></section>';
    }
}
MAD4B_Release_Source_Admission::boot();
