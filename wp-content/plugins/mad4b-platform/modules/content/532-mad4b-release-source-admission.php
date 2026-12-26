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
            $branch=$ref;
            if($kind==='local_integration' && is_string($ref) && strpos($ref,'@')!==false) {
                $parts=explode('@',$ref);
                if(count($parts)!==2||!preg_match('/^[a-f0-9]{40}$/D',$parts[1]))
                    return new WP_Error('mad4b_release_source_commit_invalid','Use branch@full-commit SHA.');
                $branch=$parts[0];
            }
            if(!is_string($branch)||strlen($branch)>120||!preg_match('#^[A-Za-z0-9_][A-Za-z0-9._/-]*$#D',$branch)
                ||strpos($branch,'..')!==false||strpos($branch,'//')!==false||substr($branch,-1)==='/'
                ||substr($branch,-1)==='.'||substr($branch,-5)==='.lock')
                return new WP_Error('mad4b_release_source_ref_invalid','A bounded, safe Git branch is required.');
        }elseif($ref!=='')return new WP_Error('mad4b_release_source_ref_unexpected','This source does not accept a branch reference.');
        return array('type'=>$kind,'reference'=>$ref);
    }
    public static function can_read() {return current_user_can('manage_options');}
    // Re-selecting the same nonauthorizing request is a read/reuse action.
    // An explicit refresh or changed source/identity creates a new request.
    public static function selection_request($current,$next,$refresh=false) {
        if(is_array($current) && is_array($next)
           && is_int($current['requested_at']??null) && $current['requested_at']>0
           && $current['requested_at']<=($next['requested_at']??0)
           && ($current['contract']??null)==='mad4b.release-source-request.v1'
           && ($current['authorizing']??null)===false) {
            $same=true;
            foreach(array('type','reference','site_uuid','profile_digest','requested_by','contract','authorizing') as $k)
                if(!array_key_exists($k,$current)||!array_key_exists($k,$next)||$current[$k]!==$next[$k]){$same=false;break;}
            if($same){
                if(!$refresh)return $current;
                // A fresh reconciliation is not cancellation or retargeting.
                if(($current['purpose']??'')==='local_technical_review'
                   && preg_match('/^[a-f0-9]{40}$/D',(string)($current['target_commit']??''))) {
                    $next['purpose']=$current['purpose'];
                    $next['target_commit']=$current['target_commit'];
                }
            }
        }
        return $next;
    }
    public static function selection_from_form($kind,$ref,$mode=null,$commit='') {
        if($kind!=='local_integration'||$mode===null)return self::validate_selection($kind,$ref);
        if($mode==='latest' && is_string($ref) && strpos($ref,'@')===false)
            return self::validate_selection($kind,$ref);
        if($mode==='pinned' && is_string($ref) && strpos($ref,'@')===false
           && is_string($commit) && preg_match('/^[a-f0-9]{40}$/D',$commit))
            return self::validate_selection($kind,$ref.'@'.$commit);
        return new WP_Error('mad4b_release_source_mode_invalid','Choose a branch and an exact 40-character commit for pinned comparison.');
    }
    /** Exact local update preparation intent, not an execution or install grant. */
    public static function local_update_request($current,$next,$observation) {
        if(($current['type']??'')!=='local_integration'||($next['type']??'')!=='local_integration'
           ||($current['reference']??null)!==($next['reference']??null)
           ||strpos((string)($next['reference']??''),'@')!==false
           ||($current['authorizing']??null)!==false||($next['authorizing']??null)!==false
           ||!in_array($observation['state']??'',array('CURRENT_SOURCE_REPORT','SOURCE_PREFLIGHT_REFRESH_REQUIRED'),true)
           ||($observation['authorizing']??null)!==false
           ||!preg_match('/^[a-f0-9]{40}$/D',(string)($observation['current_head']??'')))
            return new WP_Error('mad4b_local_update_current_source_required','Select the local branch and refresh its current source observation first.');
        foreach(array('site_uuid','profile_digest','requested_by','contract') as $key)
            if(!isset($current[$key],$next[$key])||$current[$key]!==$next[$key])
                return new WP_Error('mad4b_local_update_identity_changed','Source request identity changed.');
        $next['purpose']='local_technical_review';
        $next['target_commit']=$observation['current_head'];
        if(($current['purpose']??'')===$next['purpose']&&($current['target_commit']??'')===$next['target_commit'])
            return $current;
        return $next;
    }
    public static function local_update_status($req,$head,$candidate) {
        $out=array('state'=>'NOT_REQUESTED','target_commit'=>'','mode'=>'local_native_tests',
            'github_pr_required_for_local_tests'=>false,'deployment_mode'=>'on_demand',
            'execution_dispatched'=>false,'release_certified'=>false,'authorizing'=>false);
        if(($req['purpose']??'')!=='local_technical_review'||($req['type']??'')!=='local_integration'
            ||($req['authorizing']??null)!==false||strpos((string)($req['reference']??''),'@')!==false
            ||!preg_match('/^[a-f0-9]{40}$/D',(string)($req['target_commit']??'')))return $out;
        $out['target_commit']=$req['target_commit'];
        $out['state']=!$head?'AWAITING_CURRENT_SOURCE_OBSERVATION':
            ($head!==$out['target_commit']?'SOURCE_CHANGED_NEW_REQUEST_REQUIRED':
            ((($candidate['state']??'')==='VERIFIED_UNSIGNED_BUILD'&&($candidate['source_commit']??'')===$head)
                ?'AWAITING_TECHNICAL_QUALIFICATION':'AWAITING_EXACT_BUILD'));
        return $out;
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
        $mode=isset($_POST['source_commit_mode'])&&is_string($_POST['source_commit_mode'])?wp_unslash($_POST['source_commit_mode']):null;
        $commit=isset($_POST['source_commit'])&&is_string($_POST['source_commit'])?trim(wp_unslash($_POST['source_commit'])):'';
        $v=self::selection_from_form($type,$ref,$mode,$commit);
        if(is_wp_error($v))wp_die(esc_html($v->get_error_message()),'',array('response'=>422));
        $v['site_uuid']=MAD4B_SCP_Site_Profile::site_uuid();
        $v['profile_digest']=MAD4B_SCP_Site_Profile::profile_digest();
        $v['requested_by']=(int)get_current_user_id();
        $v['requested_at']=time();
        $v['contract']='mad4b.release-source-request.v1';
        $v['authorizing']=false;
        $current=self::request();
        $refresh=isset($_POST['refresh_preflight']) && $_POST['refresh_preflight']==='1';
        $prepare=isset($_POST['request_local_update']) && $_POST['request_local_update']==='1';
        $next=$prepare?self::local_update_request($current,$v,self::dynamic_source_status()):
            self::selection_request($current,$v,$refresh);
        if(is_wp_error($next))wp_die(esc_html($next->get_error_message()),'',array('response'=>409));
        if($next!==$current)update_option(self::OPTION,$next,false);
        wp_safe_redirect(admin_url('admin.php?page=mad4b-runtime-components&tab=maintenance#mad4b-release-source-selector'));
        exit;
    }
    // Keep the release-owned path scope identical to source_preflight.py.
    // Cross-language inventory parity fixtures check every root and alias.
    private const MU_NESTED_ROOTS=array('assets','brand-options-tags','cart-variations-lab-assets','company-patterns','company-settings-navigator','company-start-reconcile','header-market-preferences','hybrid-native-selection-assets','includes','listing-option-selection-assets','mad4b-adaptive-media','mad4b-admin-design-assets','mad4b-company-task-origin-assets','mad4b-composite-media','mad4b-configuration-jobs','mad4b-destination-cards','mad4b-destination-unified','mad4b-extra-cards-carousel','mad4b-extra-feature-contract-v1','mad4b-extra-form6','mad4b-extra-quick-preview','mad4b-home-first-screen','mad4b-host-authority-owner-ui','mad4b-mobile-critical-css','mad4b-navigation-lazy-listings','mad4b-nile-board-bridge','mad4b-nile-program-itinerary','mad4b-page-modes','mad4b-property-units-preview-assets','mad4b-rate-program-support','mad4b-shared-render','mad4b-stay-pricing-admin','mad4b-stay-readiness','mad4b-support-assets','mad4b-tour-gallery-popup-layout','mad4b-tour-mobile-popup','mad4b-tour-photo-quality','mad4b-trip-ui-v1','mad4b-uael-gallery-viewport','mad4b-uael-home-selective','mad4b-unified-operation-authority','portable-modules','shared-product-core','templates','woo-lab-assets');
    private const MU_SOURCE_SUFFIXES=array('.css','.html','.js','.json','.php','.py','.svg');
    private const MU_LEGACY_ALIASES=array('assets'=>'mad4b-platform/legacy-mu-tree/assets','brand-options-tags'=>'mad4b-platform/legacy-mu-tree/brand-options-tags','cart-variations-lab-assets'=>'mad4b-commerce/legacy-mu-tree/cart-variations-lab-assets','company-patterns'=>'mad4b-platform/legacy-mu-assets/company-patterns','company-start-reconcile'=>'mad4b-platform/legacy-mu-tree/company-start-reconcile','header-market-preferences'=>'mad4b-platform/legacy-mu-tree/header-market-preferences','hybrid-native-selection-assets'=>'mad4b-commerce/legacy-mu-tree/hybrid-native-selection-assets','listing-option-selection-assets'=>'mad4b-commerce/legacy-mu-tree/listing-option-selection-assets','mad4b-admin-design-assets'=>'mad4b-platform/legacy-mu-tree/mad4b-admin-design-assets','mad4b-company-task-origin-assets'=>'mad4b-platform/legacy-mu-tree/mad4b-company-task-origin-assets','mad4b-support-assets'=>'mad4b-platform/legacy-mu-tree/mad4b-support-assets','mad4b-unified-operation-authority'=>'mad4b-platform/legacy-mu-tree/mad4b-unified-operation-authority','shared-product-core'=>'mad4b-commerce/legacy-mu-tree/shared-product-core','woo-lab-assets'=>'mad4b-commerce/legacy-mu-tree/woo-lab-assets');
    private static function inventory_failure($code,$logical_path) {
        // Report a logical release path, never an absolute server path or
        // raw exception message. An incomplete inventory cannot be admitted.
        return new WP_Error($code,'Cannot verify the complete release inventory.',
            array('inventory_path'=>substr($logical_path,0,512),'inventory_complete'=>false));
    }
    private static function inventory_directory($path,$logical_path) {
        if(!is_readable($path)||!is_executable($path))
            return self::inventory_failure('mad4b_preflight_inventory_directory_unreadable',$logical_path);
        return true;
    }
    private static function inventory_file($path,$name,&$items,&$total,$limit) {
        clearstatcache(true,$path);
        if(is_link($path))return self::inventory_failure('mad4b_preflight_inventory_symlink',$name);
        if(!is_file($path)||!is_readable($path))
            return self::inventory_failure('mad4b_preflight_inventory_file_unreadable',$name);
        $before=@stat($path);
        if(!is_array($before))return self::inventory_failure('mad4b_preflight_inventory_stat_failed',$name);
        $size=$before['size'];
        if(isset($items[$name])||$size>$limit||$total+$size>$limit||count($items)>=6000)
            return self::inventory_failure('mad4b_preflight_inventory_budget',$name);
        $hash=@hash_file('sha256',$path);
        clearstatcache(true,$path);
        $after=@stat($path);
        if(!is_string($hash)||!is_array($after)||is_link($path))
            return self::inventory_failure('mad4b_preflight_inventory_hash_failed',$name);
        foreach(array('dev','ino','size','mtime','ctime','mode') as $key)
            if($before[$key]!==$after[$key])
                return self::inventory_failure('mad4b_preflight_inventory_file_changed',$name);
        $items[$name]=$hash;$total+=$size;
        return true;
    }
    private static function nested_mu_inventory($mu,&$items,&$total,$limit) {
        foreach(self::MU_NESTED_ROOTS as $dirname) {
            $base=$mu.'/'.$dirname;
            if(is_link($base)) {
                $alias=self::MU_LEGACY_ALIASES[$dirname]??null;
                $expected=$alias===null?null:WP_CONTENT_DIR.'/plugins/'.$alias;
                if($expected===null||is_link($expected)||!is_dir($expected)
                    ||realpath($base)!==$expected)
                    return new WP_Error('mad4b_preflight_mu_alias_denied','Unexpected nested MU alias.');
                $base=$expected;
            }
            if(!file_exists($base))continue;
            if(!is_dir($base))return new WP_Error('mad4b_preflight_mu_root_invalid','Nested MU root is not a directory.');
            $readable=self::inventory_directory($base,'mu/'.$dirname);
            if(is_wp_error($readable))return $readable;
            $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
            foreach($iterator as $file) {
                $path=$file->getPathname();
                $rel=str_replace(DIRECTORY_SEPARATOR,'/',substr($path,strlen($base)+1));
                $name='mu/'.$dirname.'/'.$rel;
                if($file->isLink())return self::inventory_failure('mad4b_preflight_mu_symlink',$name);
                if($file->isDir()){
                    $readable=self::inventory_directory($path,$name);
                    if(is_wp_error($readable))return $readable;
                    continue;
                }
                if(!$file->isFile())continue;
                $parts=explode('/',$rel);
                foreach($parts as $part) {
                    if($part===''||$part[0]==='.')continue 2;
                    if(strpos($part,chr(92))!==false||strpos($part,chr(0))!==false)
                        return self::inventory_failure('mad4b_preflight_mu_path_invalid',$name);
                }
                $extension='.'.strtolower(pathinfo($rel,PATHINFO_EXTENSION));
                if(!in_array($extension,self::MU_SOURCE_SUFFIXES,true))continue;
                $read=self::inventory_file($path,$name,$items,$total,$limit);
                if(is_wp_error($read))return $read;
            }
        }
        return true;
    }
    /** Recompute the same sorted file->SHA-256 inventory as the host collector. */
    public static function current_site_inventory() {
        $root=WP_CONTENT_DIR.'/plugins/mad4b-site-control-plane';
        if(!is_dir($root)||is_link($root))return new WP_Error('mad4b_preflight_target_missing','Control Plane root missing');
        $items=array();$total=0;$limit=268435456;
        $logical='plugin/';
        try {
            $readable=self::inventory_directory($root,$logical);
            if(is_wp_error($readable))return $readable;
            $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
            foreach($iterator as $file) {
                $path=$file->getPathname();
                $logical='plugin/'.str_replace(DIRECTORY_SEPARATOR,'/',substr($path,strlen($root)+1));
                if($file->isLink())return self::inventory_failure('mad4b_preflight_target_symlink',$logical);
                if($file->isDir()){
                    $readable=self::inventory_directory($path,$logical);
                    if(is_wp_error($readable))return $readable;
                    continue;
                }
                if(!$file->isFile())continue;
                $read=self::inventory_file($path,$logical,$items,$total,$limit);
                if(is_wp_error($read))return $read;
            }
            $mu=WP_CONTENT_DIR.'/mu-plugins';$logical='mu/';
            if(is_dir($mu)) {
                $readable=self::inventory_directory($mu,$logical);
                if(is_wp_error($readable))return $readable;
                $list=@scandir($mu);
                if(!is_array($list))return self::inventory_failure('mad4b_preflight_mu_listing_failed',$logical);
                foreach($list as $name) {
                    if($name==='.'||$name==='..'||substr($name,-4)!=='.php'||stripos($name,'mad4b')===false)continue;
                    $file=$mu.'/'.$name;$logical='mu/'.$name;
                    if(is_link($file))return self::inventory_failure('mad4b_preflight_mu_symlink',$logical);
                    if(!is_file($file))continue;
                    $read=self::inventory_file($file,$logical,$items,$total,$limit);
                    if(is_wp_error($read))return $read;
                }
                $logical='mu/';
                $nested=self::nested_mu_inventory($mu,$items,$total,$limit);
                if(is_wp_error($nested))return $nested;
            }
        } catch(Throwable $e) {return self::inventory_failure('mad4b_preflight_inventory_exception',$logical);}
        ksort($items,SORT_STRING);$lines='';
        foreach($items as $name=>$hash)$lines.=$name."\0".$hash."\n";
        return array('sha256'=>hash('sha256',$lines),'files'=>count($items));
    }
    private static function evidence_file() {return self::dir().'attestation.json';}
    /** A signed qualification is necessary, NEVER sufficient, for code deployment. */
    public static function check($expected_source_sha='') {
        $request=self::request();
        $e=null;$receipt_sha='';
        $out=self::verify_source_binding($expected_source_sha,$request,$e,$receipt_sha);
        if(empty($out['signed_source_binding_verified']))return $out;
        // Only the private signature verifier can supply the expected inventory.
        // The caller cannot substitute a preimage, proof or provider result.
        $out=self::check_target_inventory($out,$e,$receipt_sha);
        if(!empty($out['preflight_ready']) && self::request()!==$request) {
            $out['preflight_ready']=false;
            $out['signed_source_binding_verified']=false;
            $out['target_inventory_verified']=false;
            unset($out['receipt_sha256'],$out['expires_at']);
            $out['blockers'][]='source_request_changed_during_preflight';
        }
        return $out;
    }
    /** Verify the enrolled source proof without reading the mutable target tree. */
    private static function verify_source_binding($expected_source_sha,array $request,&$e,&$receipt_sha) {
        $e=null;$receipt_sha='';
        $out=array('contract'=>self::CONTRACT,'preflight_ready'=>false,'authorizing'=>false,
                   'grant_created'=>false,'release_approved'=>false,'blockers'=>array(),
                   'source_sha'=>'','signed_source_binding_verified'=>false,'target_inventory_verified'=>false);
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
        if(($request['type']??'')==='local_integration' && strpos((string)$request['reference'],'@')!==false) {
            $out['blockers'][]='historical_source_comparison_only';return $out;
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
        if(($request['purpose']??'')==='local_technical_review'
           && (!preg_match('/^[a-f0-9]{40}$/D',(string)($request['target_commit']??''))
               || ($request['target_commit']??'')!==$e['source_sha'])) {
            $out['blockers'][]='local_update_target_changed_new_request_required';return $out;
        }
        $out['source_sha']=$e['source_sha'];
        if($expected_source_sha!==''&&!hash_equals((string)$expected_source_sha,(string)$e['source_sha'])) {
            $out['blockers'][]='selected_source_sha_mismatch';return $out;
        }
        // Source identity and target inventory are distinct observations.
        // Neither observation alone authorizes release.
        $out['signed_source_binding_verified']=true;
        $receipt_sha=hash('sha256',$raw);
        return $out;
    }
    private static function check_target_inventory(array $out,array $e,$receipt_sha) {
        $current=self::current_site_inventory();
        if(is_wp_error($current)) {
            $out['blockers'][]='target_inventory_read_failed';
            $out['inventory_error_code']=$current->get_error_code();
            $data=$current->get_error_data();
            if(is_array($data)&&is_string($data['inventory_path']??null))
                $out['inventory_error_path']=$data['inventory_path'];
            return $out;
        }
        if(!hash_equals((string)$e['target_inventory_sha256'],(string)($current['sha256']??''))) {
            $out['blockers'][]='target_inventory_changed_after_preflight';return $out;
        }
        $out['target_inventory_verified']=true;
        if((int)($e['expires_at']??0)<=time()) {
            $out['blockers'][]='source_preflight_expired_during_inventory';
            return $out;
        }
        $out['preflight_ready']=true;
        $out['receipt_sha256']=$receipt_sha;
        $out['expires_at']=(int)$e['expires_at'];
        return $out;
    }
    public static function require_for_release($sha) {
        $result=self::check((string)$sha);
        return !empty($result['preflight_ready']) ? true
            : new WP_Error('mad4b_release_source_preflight_required',
                'A fresh, exact, signed Host reconciliation preflight must qualify the selected source and target before code release.',
                array('blockers'=>$result['blockers'],'source_sha'=>$result['source_sha'],
                      'signed_source_binding_verified'=>$result['signed_source_binding_verified'],
                      'target_inventory_verified'=>$result['target_inventory_verified']));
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
    /** Compare only observed local identities; a different ref is not necessarily older.
     * This diagnostic never changes the selected request or admits a release.
     */
    public static function master_source_observation($req,$head,$catalog) {
        $out=array('state'=>'AWAITING_MASTER_OBSERVATION','master_head'=>'',
            'observation_only'=>true,'authorizing'=>false);
        if(($catalog['state']??'')!=='CURRENT_BRANCH_CATALOG')return $out;
        foreach(($catalog['branches']??array()) as $branch){
            if(($branch['reference']??'')==='master' && preg_match('/^[a-f0-9]{40}$/D',(string)($branch['head']??'')))
                $out['master_head']=$branch['head'];
        }
        if(!$out['master_head'])return $out;
        if(($req['type']??'')!=='local_integration'){
            $out['state']='LOCAL_MASTER_AVAILABLE_NOT_SELECTED';return $out;
        }
        $ref=$req['reference']??'';
        if(strpos($ref,'@')!==false){
            $out['state']='PINNED_COMPARISON_PRESERVED';return $out;
        }
        if(!preg_match('/^[a-f0-9]{40}$/D',(string)$head)){
            $out['state']='AWAITING_SELECTED_HEAD';return $out;
        }
        if($ref==='master')
            $out['state']=$head===$out['master_head']?'MASTER_CURRENT':'MASTER_OBSERVATION_CHANGED';
        else
            $out['state']=$head===$out['master_head']?'OTHER_REF_SAME_COMMIT':'OTHER_REF_DIFFERENT_COMMIT';
        return $out;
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
    public static function validate_release_versions($row,$req,$head,$now) {
        $empty=array('source_versions'=>array(),'candidate'=>array('state'=>'NO_VERIFIED_BUILD_FOR_SELECTED_COMMIT'));
        ksort($req,SORT_STRING);
        $sha=hash('sha256',wp_json_encode($req,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n");
        if(!is_array($row)||($row['contract']??'')!=='mad4b.release-version-observation.v1'
            ||($req['type']??'')!=='local_integration'||!preg_match('/^[a-f0-9]{40}$/D',$head)
            ||($row['source_commit']??'')!==$head||!hash_equals($sha,(string)($row['request_sha']??''))
            ||($row['authorizing']??null)!==false||($row['observation_only']??null)!==true
            ||!is_int($row['observed_at']??null)||$row['observed_at']>$now+30||$now-$row['observed_at']>660
            ||!is_array($row['source_versions']??null))return $empty;
        foreach($row['source_versions'] as $key=>$value){
            if(!in_array($key,array('control_plane','company_manager'),true)||!is_string($value)
                ||!preg_match('/^[0-9A-Za-z._+-]{1,80}$/D',$value))return $empty;
        }
        $empty['source_versions']=$row['source_versions'];
        $c=$row['candidate']??null;
        if(is_array($c)&&($c['state']??'')==='VERIFIED_UNSIGNED_BUILD'
            &&($c['source_commit']??'')===$head&&isset($empty['source_versions']['control_plane'])
            &&($c['version']??null)===$empty['source_versions']['control_plane']
            &&is_string($c['archive_sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$c['archive_sha256']))
        {
            $empty['candidate']=array_intersect_key($c,array_flip(array('state','source_commit','version','archive_sha256')));
            $i=$c['package_identity']??null;
            if(is_array($i)&&($i['contract']??'')==='mad4b.local-package-identity-observation.v1'
                &&($i['source_commit_sha']??'')===$head&&($i['version']??'')===$c['version']
                &&($i['archive_sha256']??'')===$c['archive_sha256']
                &&($i['observation_only']??null)===true&&($i['authorizing']??null)===false
                &&($i['release_certified']??null)===false
                &&is_int($i['size_bytes']??null)&&$i['size_bytes']>0&&$i['size_bytes']<=24*1024*1024
                &&is_int($i['source_blob_matches']??null)&&$i['source_blob_matches']>0
                &&is_string($i['build_fingerprint']??null)&&preg_match('/^[a-f0-9]{64}$/D',$i['build_fingerprint'])
                &&is_string($i['package_manifest_digest']??null)&&preg_match('/^[a-f0-9]{64}$/D',$i['package_manifest_digest']))
                $empty['candidate']['package_identity']=array_intersect_key($i,array_flip(array(
                    'contract','source_commit_sha','version','archive_sha256','size_bytes',
                    'source_blob_matches','build_fingerprint','package_manifest_digest',
                    'observation_only','authorizing','release_certified')));
        }
        return $empty;
    }
    private static function release_versions($req,$head) {
        $path='/run/mad4b-source-discovery/release-versions.json';
        if(!self::can_read()||!is_file($path)||is_link($path)||filesize($path)>8192||fileowner($path)!==0
            ||filegroup($path)!==33||(fileperms($path)&0777)!==0640)
            return array('source_versions'=>array(),'candidate'=>array('state'=>'NO_VERIFIED_BUILD_FOR_SELECTED_COMMIT'));
        return self::validate_release_versions(json_decode((string)file_get_contents($path),true),$req,$head,time());
    }
    /** Request-bound package identity for read-only Plugin Update diagnostics. */
    public static function selected_package_observation($head) {
        if(!self::can_read()||!is_string($head)||!preg_match('/^[a-f0-9]{40}$/D',$head))return null;
        $req=self::request();
        if(($req['type']??'')!=='local_integration')return null;
        $row=self::release_versions($req,$head);
        if(self::request()!==$req)return null;
        return $row['candidate']['package_identity']??null;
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
        $versions=self::release_versions($r,$head);
        $catalog=self::local_branch_catalog();
        return array('contract'=>'mad4b.release-source-presentation.v1','source_type'=>$type,
            'source_reference'=>$ref,'current_head'=>$head,'report_source_sha'=>$report,
            'source_state'=>$state,'host_reconciliation'=>$host,'conflicts'=>$conflicts,
            'signed_current_preflight'=>$ready,'blockers'=>$blockers,
            'authorizing'=>false,'observation_only'=>true,'branch_catalog'=>$catalog,
            'master_source'=>self::master_source_observation($r,$head,$catalog),
            'last_report'=>self::last_report(),'release_versions'=>$versions,
            'local_update'=>self::local_update_status($r,$head,$versions['candidate']),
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
        $parts=explode('@',$ref,2);$pinned=$type==='local_integration'&&count($parts)===2;
        $selected_branch=$pinned?$parts[0]:$ref;$commit=$pinned?$parts[1]:'';
        echo '</select></label></p><p><label>Branch <input class="regular-text" name="source_ref" '.($type==='local_integration'?'list="mad4b-source-local-branches" ':'').'maxlength="120" value="'.esc_attr($selected_branch).'" placeholder="Search or enter a branch"></label></p>';
        echo '<div data-source-commit-controls'.($type==='local_integration'?'':' hidden').'><p><label>Commit selection <select name="source_commit_mode"><option value="latest" '.selected(!$pinned,true,false).'>Follow latest HEAD</option><option value="pinned" '.selected($pinned,true,false).'>Pin specific commit (comparison only)</option></select></label></p>';
        echo '<p><label>Target commit <input class="regular-text code" name="source_commit" maxlength="40" value="'.esc_attr($commit).'" placeholder="40-character Git SHA"></label> <button type="button" class="button" data-source-pin-head>Use discovered branch HEAD</button></p><p class="description">Pinned selection is for exact comparison. It does not admit an installation.</p></div>';
        $catalog=self::local_branch_catalog();
        echo '<datalist id="mad4b-source-local-branches">';
        foreach($catalog['branches'] as $branch)echo '<option value="'.esc_attr($branch['reference']).'" data-head="'.esc_attr($branch['head']).'" label="'.esc_attr(substr($branch['head'],0,10)).'"></option>';
        echo '</datalist><p class="description" data-source-branch-feedback>'.esc_html($catalog['state']==='CURRENT_BRANCH_CATALOG'?count($catalog['branches']).' local branches discovered.':'Branch discovery unavailable; enter an exact branch manually.').'</p>';
        if(current_user_can('update_plugins'))echo '<button type="submit" class="button button-primary">Select source</button> <button type="submit" name="refresh_preflight" value="1" class="button button-secondary">Request fresh reconciliation</button>';
        if(current_user_can('update_plugins')&&$type==='local_integration'&&!$pinned)
            echo '<button type="submit" name="request_local_update" value="1" class="button button-secondary">Request local update preparation</button><p class="description">Records an exact source request for local tests; does not dispatch a build or authorize installation.</p>';
        echo '</form>';
        if(current_user_can('update_plugins')){
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            echo '<input type="hidden" name="action" value="'.esc_attr(self::ACTION).'">';
            wp_nonce_field(self::ACTION);
            echo '<input type="hidden" name="source_kind" value="local_integration"><input type="hidden" name="source_ref" value="master"><input type="hidden" name="source_commit_mode" value="latest">';
            echo '<button type="submit" class="button">Follow local master</button> <span>Explicit source selection only; no build or installation approval.</span></form>';
        }
        $view=self::presentation_status();
        echo '<div data-mad4b-source-status data-url="'.esc_url(rest_url('mad4b-source-preflight/v1/status')).'" data-nonce="'.esc_attr(wp_create_nonce('wp_rest')).'">';
        self::status_field('Source status','selection',($view['source_type']?:'UNSELECTED').($view['source_reference']?' / '.$view['source_reference']:''));
        $branch_head='Unavailable';
        foreach($catalog['branches'] as $item)if($item['reference']===$selected_branch){$branch_head=$item['head'];break;}
        self::status_field('Selection mode','commit_mode',$pinned?'PINNED_COMPARISON':($type==='local_integration'?'FOLLOW_HEAD':'Not applicable'));
        self::status_field('Selected target commit','selected_commit',$pinned?$commit:($view['current_head']?:'Unavailable'));
        self::status_field('Development branch HEAD','development_head',$type==='local_integration'?$branch_head:'Not applicable');
        self::status_field('Resolved comparison commit','current_head',$view['current_head']?:'Unavailable');
        self::status_field('Report commit','report_source_sha',$view['report_source_sha']?:'Unavailable');
        $versions=$view['release_versions'];
        self::status_field('Selected source Control Plane version','source_control_plane_version',$versions['source_versions']['control_plane']??'Unavailable');
        self::status_field('Selected source Company Manager version','source_company_manager_version',$versions['source_versions']['company_manager']??'Unavailable');
        $candidate=$versions['candidate'];
        self::status_field('Selected source built candidate (not certified)','candidate_version',($candidate['state']==='VERIFIED_UNSIGNED_BUILD')?$candidate['version'].' · '.$candidate['state']:'No verified build for selected commit');
        self::status_field('Local technical update request','local_update_state',$view['local_update']['state']);
        self::status_field('Update request commit','local_update_commit',$view['local_update']['target_commit']?:'Not requested');
        self::status_field('Technical review policy','local_update_policy','Local native tests; on-demand deployment under original admission');
        self::status_field('Last recorded report','last_report',self::last_report_text($view['last_report']));
        self::status_field('Source synchronization','source_state',$view['source_state']);
        self::status_field('Local master HEAD','master_head',$view['master_source']['master_head']?:'Unavailable');
        self::status_field('Local master comparison (observation only)','master_source_state',$view['master_source']['state']);
        self::status_field('Host reconciliation','host_reconciliation',$view['host_reconciliation']);
        self::status_field('Differences awaiting review','conflicts',is_int($view['conflicts'])?(string)$view['conflicts']:'Awaiting current report');
        self::status_field('Signed Host preflight (release review only)','signed_current_preflight',$view['signed_current_preflight']?'QUALIFIED FOR RELEASE REVIEW':'NOT QUALIFIED');
        self::status_field('Blockers','blockers',implode(', ',$view['blockers'])?:'None reported');
        self::status_field('Git changes in latest observation (not site differences)','incremental_components',self::component_text($view['incremental_review']));
        self::status_field('Current site differences by component','reconciliation_components',self::component_text($view['component_review']));

        echo '<p><button type="button" class="button button-secondary" data-source-refresh>Refresh status</button> <span role="status" aria-live="polite" data-source-feedback>Status display refreshes while this page is visible; Host evidence is refreshed separately.</span></p></div>';
        wp_enqueue_script('mad4b-source-preflight-ui',plugin_dir_url(__FILE__).'mad4b-source-preflight-ui.js',array(),'1.1.6',true);
        echo '<p><em>This screen does not approve or execute a release. Original signed package, owner, grant and rollback gates remain mandatory.</em></p></section>';
    }
}
MAD4B_Release_Source_Admission::boot();
