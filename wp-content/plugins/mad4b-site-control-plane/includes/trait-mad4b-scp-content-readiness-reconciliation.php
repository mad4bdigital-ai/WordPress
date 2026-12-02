<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__.'/class-mad4b-scp-language-authority.php';
/** Byte-preserved original governed reconciliation and audit lifecycle methods. */
trait MAD4B_SCP_Content_Readiness_Reconciliation_Trait {
    // The original full cadence remains authoritative. At most one bounded
    // retry of failed, independently enrolled sources between full scans.
    public static function scheduled_window($cfg=null,$now=null):array {
        $cfg=is_array($cfg)?$cfg:self::rules();
        $now=$now??time();
        $interval=$cfg['scheduled_scan_interval_minutes']*60;
        $site=class_exists('MAD4B_SCP_Site_Profile',false)?(string)MAD4B_SCP_Site_Profile::site_uuid():'';
        $policy=hash('sha256',wp_json_encode($cfg,JSON_UNESCAPED_SLASHES));
        $history=(array)get_option(self::AUDIT,array());
        $last=0;$previous=null;
        foreach($history as $item){
            if(!is_array($item) || !in_array($item['event']??'',array('scan','scan_partial'),true))continue;
            $at=strtotime((string)($item['at']??''))?:0;
            if($at>=$last && $at<=$now){$last=$at;$previous=$item;}
        }
        $full_due=$last?$last+$interval:0;
        $out=array('mode'=>'full','scopes'=>array(),'last_full_timestamp'=>$last,
            'full_due_timestamp'=>$full_due,'next_due_timestamp'=>$full_due,
            'due'=>$last===0||$now>=$full_due,'basis_sha256'=>'');
        if($out['due'] || $interval<1800 || $site==='' ||
            ($previous['event']??'')!=='scan_partial')return $out;
        $data=$previous['data']??array();
        if(($data['scheduled']??false)!==true || ($data['site_uuid']??'')!==$site ||
            ($data['policy_sha256']??'')!==$policy || ($data['scan_mode']??'')!=='full')
            return $out;
        $basis=hash('sha256',wp_json_encode($previous,JSON_UNESCAPED_SLASHES));
        foreach($history as $item){
            if(in_array($item['event']??'',array('scan_retry','scan_retry_failed'),true) &&
                ($item['data']['retry_basis_sha256']??'')===$basis)return $out;
        }
        $failed=array();
        foreach(self::independent_external_scopes() as $scope=>$provider){
            $part=$data['scope_status'][$scope]??null;
            if(is_array($part) && ($part['complete']??null)===false &&
                ($part['reason']??'')!=='native_provider_unavailable' &&
                empty($part['identity_conflict']))$failed[]=$scope;
        }
        if(!$failed)return $out;
        $retry_due=$last+max(900,(int)floor($interval/2));
        if($retry_due>=$full_due)return $out;
        $out['mode']='retry';$out['scopes']=$failed;$out['basis_sha256']=$basis;
        $out['next_due_timestamp']=$retry_due;$out['due']=$now>=$retry_due;
        return $out;
    }
    private static function retry_discovery(array $window,array $cfg):array {
        $status=array();$issues=array();$owners=array();$registry=self::independent_external_scopes();
        foreach($window['scopes'] as $scope){
            if(!isset($registry[$scope]))continue;
            $part=self::recover_external_scope($registry[$scope],$cfg);
            $ok=($part['complete']??false)===true && is_array($part['issues']??null);
            $status[$scope]=array('complete'=>$ok,'closure_covered'=>$ok && ($part['closure_covered']??false)===true,
                'issue_count'=>count((array)($part['issues']??array())),
                'reason'=>substr(sanitize_text_field(is_string($part['reason']??null)?$part['reason']:''),0,220));
            if(!$ok)continue;
            foreach($part['issues'] as $row){
                if(isset($owners[$row['id']])){$status[$scope]['identity_conflict']=true;break;}
                $owners[$row['id']]=$scope;$issues[]=$row;
            }
        }
        return array('contract'=>'mad4b.content-readiness.discovery.v1','complete'=>false,
            'scope_status'=>$status,'issue_scopes'=>$owners,'capacity_ok'=>count($issues)<=self::MAX_ISSUES,
            'issues'=>$issues,'scanned'=>0,'scan_mode'=>'retry','retry_basis_sha256'=>$window['basis_sha256']);
    }
    public static function run_scheduled($expected_window=null) {
        if (!self::trusted_scheduled_cli()) return new WP_Error('mad4b_readiness_scheduler_unauthorized');
        $cfg=self::rules();
        if (empty($cfg['scheduled_scan_enabled'])) return new WP_Error('mad4b_readiness_scheduler_disabled');
        $window=self::scheduled_window($cfg);
        // Bind the selected mode and exact retry scope to the already reviewed
        // CLI plan. A boundary crossing or concurrent scan requires a new plan.
        if($expected_window!==null && $window!==$expected_window)
            return new WP_Error('mad4b_readiness_schedule_window_changed');
        if(!$window['due'])return array('status'=>'not_due','next_eligible_at'=>gmdate('c',$window['next_due_timestamp']));
        $retry=$window['mode']==='retry';
        $scan=$retry?self::retry_discovery($window,$cfg):self::discover($cfg);
        $result=self::reconcile_discovered($scan,true,true);
        // A failed retry consumes only the retry slot; it does not delay the
        // next full scan or manufacture a successful ledger receipt.
        if($retry && is_wp_error($result))self::audit('scan_retry_failed',array(
            'retry_basis_sha256'=>$window['basis_sha256'],'error'=>$result->get_error_code(),
            'scope_status'=>$scan['scope_status']));
        return $result;
    }
    private static function trusted_scheduled_cli() {
        return PHP_SAPI==='cli' && defined('MAD4B_READINESS_SCHEDULED_RUN')
            && MAD4B_READINESS_SCHEDULED_RUN===true;
    }
    public static function reconcile($scan,$scheduled=false) {
        // Existing public callers keep the complete-scan contract.
        return self::reconcile_discovered($scan,$scheduled,false);
    }
    private static function scan_scope(array $row,array $status):string {
        foreach(self::independent_external_scopes() as $scope=>$provider)
            if(isset($status[$scope]) && ($row['source']??'')===$provider['source'])return $scope;
        return self::historical_scope($row);
    }
    private static function historical_scope(array $row) {
        $source=(string)($row['source']??'');
        $code=(string)($row['code']??'');
        $sources=array(
            'content-completeness'=>'content_completeness',
            'mad4b-locale-experience'=>'locale_experience',
            'mad4b-browser-experience'=>'browser_experience',
            'mad4b-brand-experience'=>'brand_experience',
            'mad4b-presentation-integrity'=>'presentation_integrity',
            'mad4b-listing-media'=>'listing_media',
            'mad4b-listing-media-browser'=>'listing_media',
        );
        if(isset($sources[$source]))return $sources[$source];
        if($source!=='' && $source!=='native')return 'external';
        if(in_array($code,MAD4B_SCP_Geo_Quality::CODES,true))return 'geo_quality';
        if(in_array($code,array('wpml_language_unregistered','origin_missing',
            'pickup_guest_location_capture_unverified','origin_source_too_broad',
            'origin_source_invalid_reference','location_unlinked','media_source_unverified',
            'media_source_shared_across_records','owner_reference_missing','rate_end_date_missing',
            'expired_rate_renewal_required','expired_rate_sale_not_blocked','cron_overdue',
            'form_submissions_unread'),true))return 'native';
        return 'unknown';
    }
    private static function reconcile_discovered($scan,$scheduled,$allow_partial) {
        if ($scheduled) {
            if (!self::trusted_scheduled_cli() || empty(self::rules()['scheduled_scan_enabled']))
                return new WP_Error('mad4b_readiness_scheduler_unauthorized');
        } elseif (!current_user_can('manage_options')) return new WP_Error('mad4b_readiness_permission_denied');
        if (!is_array($scan) || !is_array($scan['issues']??null))
            return new WP_Error('mad4b_readiness_incomplete_scan');
        $partial=empty($scan['complete']);
        $scope_status=(array)($scan['scope_status']??array());
        $issue_scopes=(array)($scan['issue_scopes']??array());
        if($partial){
            // Partial admission is private, only after fresh native discovery by
            // the existing scheduled runner. No public caller can supply this proof.
            if(!$scheduled || !$allow_partial || ($scan['capacity_ok']??false)!==true ||
                !$scope_status)
                return new WP_Error('mad4b_readiness_incomplete_scan');
            foreach($scope_status as $part)
                if(!empty($part['identity_conflict']))
                    return new WP_Error('mad4b_readiness_scope_identity_conflict');
            $eligible=array_filter($scope_status,static fn($p)=>($p['complete']??false)===true);
            if(!$eligible)return new WP_Error('mad4b_readiness_incomplete_scan');
            $scan['issues']=array_values(array_filter($scan['issues'],static function($row)use($eligible,$issue_scopes){
                return isset($eligible[$issue_scopes[$row['id']]??'']);
            }));
        }
        // Serialize full-ledger reconciliation with the bounded WPML URL
        // ContentJob intake. Never overwrite a freshly linked issue using
        // a stale discovery snapshot from another WordPress CLI session.
        global $wpdb;
        $readinessLock='mad4b_wpml_url_jobs_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$readinessLock))!==1)
            return new WP_Error('mad4b_readiness_shared_ledger_lock_busy',
                'A governed ContentJob intake is updating the issue ledger; retry after it completes.');
        try {
        $old=(array)get_option(self::STORE,array());$now=gmdate('c');$new=$old;
        // Resolve history is archived only when capacity demands it.
        $archive=(array)get_option(self::RESOLVED_ARCHIVE,array());
        $reopened_archived=array();
        $seen=array();
        foreach ($scan['issues'] as $row) {
            $key=$row['id'];
            if($partial){
                $prior=$new[$key]??$archive[$key]??null;
                $scope=$issue_scopes[$key]??'';
                if(self::scan_scope($row,$scope_status)!==$scope ||
                    (is_array($prior) && (self::scan_scope($prior,$scope_status)!==$scope ||
                        ($prior['source']??'')!==($row['source']??''))))
                    return new WP_Error('mad4b_readiness_scope_identity_conflict');
            }
            $seen[$key]=true;
            $previous=$new[$key]??($archive[$key]??array());
            if(!isset($new[$key])&&isset($archive[$key]))$reopened_archived[$key]=true;
            $status=($previous['status']??'')==='resolved'?'open':($previous['status']??'open');
            $new[$key]=array_merge($previous,$row,
                array('status'=>$status,'first_seen'=>$previous['first_seen']??$now,'last_seen'=>$now,
                    // A reopened issue is active again: its old closure timestamp is not current.
                    'resolved_at'=>null,
                    'reopens'=>($previous['status']??'')==='resolved'?($previous['reopens']??0)+1:($previous['reopens']??0)));
            // This is an explicit, deduplicated ContentJob intake REQUEST.
            // The native ContentJob service owns real creation, and requires a
            // verified principal, brand scope, and independently selected market.
            $code=(string)($row['code']??'');
            // Brand review is a ContentJob intake REQUEST, never a direct
            // publish/write grant. Keep exact revisions and the live site brand.
            if (($row['source']??'')==='mad4b-brand-experience' &&
                in_array($code,['brand_listing_message_alignment','brand_experiential_media_authenticity','brand_identity_attribution_mismatch','brand_external_link_attribution_mismatch'],true)
                && ($row['post_type']??'')==='tours-and-activities') {
                $e=(array)($row['source_evidence']??[]);
                $brand=(array)($e['brand_scope']??[]);
                $post_id=absint($row['object_id']??0);
                $actual_site=class_exists('MAD4B_SCP_Site_Profile')
                    ? (string)MAD4B_SCP_Site_Profile::site_uuid() : '';
                $canonical_id=self::canonical($post_id,'tours-and-activities');
                // WPML may leave a published translated sibling while the
                // primary-language parent is still a draft. Give that live
                // page its own explicit review intake; do not publish or
                // authorize the unpublished canonical source.
                $orphan_translation=$post_id>0
                    && $post_id!==$canonical_id && $canonical_id>0
                    && get_post_status($canonical_id)!=='publish'
                    && in_array($code,array(
                        'brand_identity_attribution_mismatch',
                        'brand_external_link_attribution_mismatch'),true);
                $published_translation_review=$post_id>0
                    && $post_id!==$canonical_id && $canonical_id>0
                    && get_post_status($post_id)==='publish'
                    && in_array($code,array(
                        'brand_identity_attribution_mismatch',
                        'brand_external_link_attribution_mismatch'),true);
                if($post_id && get_post_status($post_id)==='publish'
                    && ($post_id===$canonical_id || $published_translation_review)
                    && $actual_site!=='' && hash_equals($actual_site,(string)($brand['site_uuid']??''))
                    && preg_match('/^[a-f0-9]{64}$/D',(string)($e['source_sha256']??''))
                    && preg_match('/^[a-f0-9]{64}$/D',(string)($e['brand_evidence_sha256']??''))) {
                    $new[$key]['content_job_request']=[
                        'contract'=>'mad4b.brand-quality-contentjob-intake.v1',
                        'status'=>(!empty($previous['content_job_id'])
                            && ($previous['source_evidence']['source_sha256']??'')===$e['source_sha256']
                            && ($previous['source_evidence']['brand_evidence_sha256']??'')===$e['brand_evidence_sha256'])
                            ?'LINKED':'PRIORITY_INTAKE',
                        'source_issue_id'=>$key,'gap_code'=>$code,
                        'priority'=>in_array($code,['brand_identity_attribution_mismatch','brand_external_link_attribution_mismatch'],true)?95:($code==='brand_listing_message_alignment'?82:76),
                        'site_uuid'=>$actual_site,'brand_id'=>(string)($brand['brand_id']??''),
                        'brand_revision'=>absint($brand['revision']??0),
                        'brand_evidence_sha256'=>(string)$e['brand_evidence_sha256'],
                        'brand_authority_level'=>(string)($e['authority_level']??'provisional'),
                        'post_type'=>'tours-and-activities','source_post_id'=>$post_id,
                        'canonical_post_id'=>$post_id,
                        'review_scope'=>$orphan_translation?'published_translation_orphan':
                            ($published_translation_review?'published_translation_copy_review':'canonical_published_tour'),
                        'unpublished_parent_post_id'=>$orphan_translation?$canonical_id:0,
                        'source_sha256'=>(string)$e['source_sha256'],
                        'content_type'=>$code==='brand_experiential_media_authenticity'?'media_review':'editorial_review',
                        'deduplication_key'=>hash('sha256',$actual_site.'|'.$post_id.'|'.$code.'|'.$e['brand_evidence_sha256'].'|'.$e['source_sha256']),
                        'reason'=>(string)($e['review_guidance']??'Brand-aware source review required'),
                        'requires_governed_content_job_admission'=>true,
                        'requires_current_brand_context'=>true,
                        'publication_authorized'=>false,
                        'media_replacement_authorized'=>false,
                    ];
                }
            }
            if($code==='pickup_guest_location_capture_unverified' && $row['post_type']==='tours-and-activities'){
                $priorKey=hash('sha256',get_current_blog_id().'|tours-and-activities|'.absint($row['object_id']).'|origin_missing');
                if(!empty($old[$priorKey]['content_job_id']) &&
                   ($row['source_evidence']['research_job_id']??'')===$old[$priorKey]['content_job_id']){
                    $new[$key]['content_job_id']=$old[$priorKey]['content_job_id'];
                    $new[$key]['reclassified_from_origin_issue']=$priorKey;
                    $new[$key]['research_evidence_reused']=true;
                }
            }
            // Existing Issue Ledger is the only source of origin research intake.
            // Native ContentJob creation remains governed by its own actor gate.
            if ($code==='origin_missing' && ($row['post_type']??'')==='tours-and-activities') {
                $post_id=absint($row['object_id']??0);
                $canonical_id=self::canonical($post_id,'tours-and-activities');
                $site_uuid=class_exists('MAD4B_SCP_Site_Profile')
                    ? (string) MAD4B_SCP_Site_Profile::site_uuid() : '';
                if ($post_id && $canonical_id && $site_uuid
                    && get_post_status($post_id)==='publish') {
                    $term_ids=wp_get_object_terms($post_id,'destinations',array('fields'=>'ids'));
                    $term_ids=is_wp_error($term_ids) ? array() : array_map('intval',(array)$term_ids);
                    sort($term_ids,SORT_NUMERIC);
                    $fingerprint=hash('sha256',$site_uuid.'|tours-and-activities|'.$canonical_id.'|origin_missing');
                    $source_sha=hash('sha256',wp_json_encode(array(
                        'canonical_id'=>$canonical_id,
                        'origin_term'=>get_post_meta($post_id,'tour_origin_location_term',true),
                        'destination_terms'=>$term_ids,
                    ),JSON_UNESCAPED_SLASHES));
                    $new[$key]['content_job_request']=array(
                        'contract'=>'mad4b.readiness-contentjob-intake.v1',
                        'status'=>!empty($previous['content_job_id']) ? 'LINKED' : 'PRIORITY_INTAKE',
                        'priority'=>85, 'source_issue_id'=>$key,
                        'gap_code'=>'origin_missing','post_type'=>'tours-and-activities',
                        'source_post_id'=>$post_id,'canonical_post_id'=>$canonical_id,
                        'site_uuid'=>$site_uuid,'content_type'=>'research_observation',
                        'source_sha256'=>$source_sha,'deduplication_key'=>$fingerprint,
                        'reason'=>'Resolve the canonical origin source using official evidence; distinguish pickup from cruise boarding, and verify coordinates before any writeback.',
                        'requires_governed_content_job_admission'=>true,
                        'publication_authorized'=>false,'price_inference_authorized'=>false
                    );
                }
            }
            // Source-only Geo / transport ContentJob intake requests.
            // Discovery never creates a job, geocodes, changes taxonomy, prices,
            // or dispatches tasks; admission is delegated to the native provider.
            if (in_array($code, array(
                'geo_station_destination_unlinked',
                'geo_station_locality_unverified',
                'geo_station_coordinates_invalid',
                'geo_transport_route_stations_invalid',
                'geo_transport_price_evidence_unverified',
                'geo_transport_rate_expired',
                'geo_cruise_boarding_unverified',
                'geo_cruise_boarding_applicability_unverified',
                'geo_property_pickup_unverified'
            ), true) && !empty($row['object_id'])) {
                $post_id=absint($row['object_id']);
                $type=sanitize_key((string)($row['post_type']??''));
                $canonical_id=self::canonical($post_id,$type);
                $site_uuid=class_exists('MAD4B_SCP_Site_Profile')
                    ? (string)MAD4B_SCP_Site_Profile::site_uuid() : '';
                if ($canonical_id && $site_uuid && get_post_status($post_id)==='publish') {
                    $evidence=(array)($row['source_evidence']??array());
                    $family=str_starts_with($code,'geo_transport_price')
                        || $code==='geo_transport_rate_expired'
                        ? 'transport_pricing_opportunity' : 'geo_source_verification';
                    $fingerprint=hash('sha256',$site_uuid.'|'.$type.'|'.$canonical_id.'|'.$code);
                    $source_sha=hash('sha256',wp_json_encode(array(
                        'post_id'=>$post_id,'canonical_id'=>$canonical_id,
                        'issue_code'=>$code,'evidence'=>$evidence,
                    ),JSON_UNESCAPED_SLASHES));
                    $new[$key]['content_job_request']=array(
                        'contract'=>'mad4b.geo-fact-verification-intake.v1',
                        'status'=>!empty($previous['content_job_id'])?'LINKED':'PRIORITY_INTAKE',
                        'priority'=>$family==='transport_pricing_opportunity'?58:68,
                        'source_issue_id'=>$key,'gap_code'=>$code,
                        'post_type'=>$type,'source_post_id'=>$post_id,
                        'canonical_post_id'=>$canonical_id,'site_uuid'=>$site_uuid,
                        'content_type'=>'research_observation',
                        'task_family'=>$family,'source_sha256'=>$source_sha,
                        'deduplication_key'=>$fingerprint,
                        'requires_governed_content_job_admission'=>true,
                        'independent_source_verification_required'=>true,
                        'external_dispatch_authorized'=>false,
                        'publication_authorized'=>false,
                        'taxonomy_write_authorized'=>false,
                        'price_inference_authorized'=>false,
                        'commercial_booking_authorized'=>false
                    );
                }
            }
            if(($row['source']??'')==='mad4b-locale-experience' &&
               preg_match('/^lexp_(asset_http_error|cross_locale_link|visible_term_parity|filter_visibility_drift|untranslated_ui_candidate)_([a-z]{2})$/D',$code,$m) &&
               class_exists('MAD4B_SCP_Locale_Experience_Alerts') &&
               MAD4B_SCP_Locale_Experience_Alerts::current()) {
                $site_uuid=class_exists('MAD4B_SCP_Site_Profile')
                    ?(string)MAD4B_SCP_Site_Profile::site_uuid():'';
                $e=(array)($row['source_evidence']??array());
                if($site_uuid && !empty($e['observations'])){
                    $new[$key]['priority']=max(0,min(100,(int)($row['priority']??0)));
                    $new[$key]['content_job_request']=array(
                       'contract'=>'mad4b.locale-experience-contentjob-intake.v1',
                       'status'=>!empty($previous['content_job_id'])?'LINKED':'PRIORITY_INTAKE',
                       'priority'=>$new[$key]['priority'],
                       'source_issue_id'=>$key,'site_uuid'=>$site_uuid,
                       'language'=>$m[2],'gap_code'=>$code,
                       'content_type'=>'localization_observation',
                       'task_family'=>in_array($m[1],array('asset_http_error','cross_locale_link'),true)
                          ?'published_experience_repair':'wpml_eligibility_investigation',
                       'source_sha256'=>hash('sha256',wp_json_encode($e,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)),
                       'deduplication_key'=>hash('sha256',$site_uuid.'|'.$code),
                       'requires_governed_content_job_admission'=>true,
                       'requires_original_wpml_and_query_evidence'=>true,
                       'auto_translation_authorized'=>false,'auto_publication_authorized'=>false,
                       'external_scraper_dispatch_authorized'=>false
                    );
                }
            }
            // Pricing Workbench: durable, review-only native ContentJob requests.
            // The verified external scanner cannot provide job IDs or authorizations;
            // reconciler owns this intake contract after source validation.
            if (($row['source']??'')==='mad4b-pricing-workbench'
                && str_starts_with($code,'pricing_')) {
                $type=(string)($row['post_type']??'');
                $post_id=absint($row['object_id']??0);
                $site_uuid=class_exists('MAD4B_SCP_Site_Profile')
                    ? (string)MAD4B_SCP_Site_Profile::site_uuid() : '';
                $canonical=$post_id ? self::canonical($post_id,$type) : 0;
                if ($site_uuid && ($type==='site' || ($canonical
                    && get_post_status($post_id)==='publish'))) {
                    $configuration=in_array($code,array(
                        'pricing_market_profile_missing','pricing_tax_policy_missing'
                    ),true);
                    $subject_type=$configuration?'pricing_configuration_review':'pricing_source_research';
                    $fingerprint=hash('sha256', $site_uuid.'|pricing|'.$type.'|'.
                        ($canonical?:0).'|'.$code);
                    $snapshot=hash('sha256',wp_json_encode(array(
                        'site_uuid'=>$site_uuid,'code'=>$code,'type'=>$type,
                        'canonical_id'=>$canonical,
                        'post_modified_gmt'=>$post_id?get_post_field('post_modified_gmt',$post_id):'',
                        'label'=>(string)($row['label']??''),
                        'tax_option'=>$code==='pricing_tax_policy_missing'
                            ?get_option('woocommerce_calc_taxes'):null,
                    ),JSON_UNESCAPED_SLASHES));
                    $prior=(array)($previous['content_job_request']??array());
                    $linked=!empty($previous['content_job_id']);
                    $state=$linked
                        ? (($prior['source_sha256']??'')!==$snapshot
                            ?'SOURCE_CHANGED_REVIEW':'LINKED')
                        :'PRIORITY_INTAKE';
                    $new[$key]['content_job_request']=array(
                        'contract'=>'mad4b.pricing-source-contentjob-intake.v1',
                        'status'=>$state,'priority'=>($row['severity']??'')==='critical'?90:75,
                        'source_issue_id'=>$key,'gap_code'=>$code,
                        'post_type'=>$type,'source_post_id'=>$post_id,
                        'canonical_post_id'=>$canonical,'site_uuid'=>$site_uuid,
                        'content_type'=>$subject_type,'task_family'=>$subject_type,
                        'source_sha256'=>$snapshot,'deduplication_key'=>$fingerprint,
                        'requires_governed_content_job_admission'=>true,
                        'requires_independent_supplier_evidence'=>!$configuration,
                        'financial_authorization'=>false,'price_inference_authorized'=>false,
                        'publication_authorized'=>false,'checkout_authorized'=>false,
                        'external_dispatch_authorized'=>false
                    );
                }
            }
            if(($row['source']??'')==='dynamic-filter-seo-bridge'
                && preg_match('/^dfsb_wpml_(term_missing|route_slug|base_slug_unverified|cpt_base_unverified)_([a-z0-9_-]+)_([0-9]+)_([a-z]{2})$/D',$code,$m)) {
                $new[$key]['content_job_request']=array(
                    'contract'=>'mad4b.wpml-term-content-job-request.v1',
                    'status'=>!empty($previous['content_job_id'])?'LINKED':'PRIORITY_INTAKE',
                    'priority'=>max(0,min(100,(int)($row['priority']??30))),
                    'triage'=>(array)($row['triage']??array()),
                    'source_issue_id'=>$key,
                    'content_type'=>in_array($m[1],array('base_slug_unverified','cpt_base_unverified'),true)
                        ? 'wpml_rewrite_base_translation' : 'taxonomy_translation',
                    'subject_kind'=>$m[1]==='cpt_base_unverified' ? 'post_type' : 'taxonomy',
                    'subject_name'=>$m[2],
                    'taxonomy'=>$m[1]==='cpt_base_unverified' ? '' : $m[2],
                    'source_term_id'=>(int)$m[3], 'language'=>$m[4],
                    'reason'=>$m[1], 'deduplication_key'=>$key,
                    'requires_governed_content_job_admission'=>true
                );
            }
            // Media integrity findings are source-backed ContentJob intake
            // requests, not automatically published or blindly rewritten URLs.
            // Dedup key is scoped to exact company, post and metadata digest.
            if(($row['source']??'')==='mad4b-media-origin-integrity'
                && in_array((string)($row['code']??''),array(
                    'media_gallery_destination_review',
                    'media_gallery_shared_across_tours',
                    'media_presentation_images_shared',
                    'media_foreign_upload_origin',
                    'media_local_attachment_missing',
                    'media_local_attachment_ambiguous',
                    'media_duplicate_attachment_records'),true)) {
                $e=(array)($row['source_evidence']??array());
                $site=class_exists('MAD4B_SCP_Site_Profile',false)
                    ?(string)MAD4B_SCP_Site_Profile::site_uuid():'';
                $post_id=(int)($row['object_id']??0);
                if($site!=='' && $post_id>0
                    && hash_equals($site,(string)($e['site_uuid']??''))
                    && preg_match('/^[a-f0-9]{64}$/D',(string)($e['source_sha256']??''))) {
                    $policy=class_exists('MAD4B_SCP_Context_Authority',false)
                        ?MAD4B_SCP_Context_Authority::review_policy():array();
                    $mode=(string)($policy['mode']??'human_only');
                    // WPML siblings belong to one original media family.
                    // Do not create two Content Jobs for identical gallery
                    // content when EN and ES share one tour/gallery.
                    $authority=MAD4B_SCP_Language_Authority::resolve_default_language();
                    $default_language=$authority['language'];
                    $canonical=$post_id;
                    if($authority['provider']==='wpml' && $default_language!==null)
                        $canonical=(int)apply_filters('wpml_object_id',
                            $post_id,'tours-and-activities',false,$default_language);
                    elseif($authority['provider']==='polylang' && function_exists('pll_get_post'))
                        $canonical=(int)pll_get_post($post_id,$default_language);
                    if($canonical<=0 || get_post_status($canonical)!=='publish')
                        $canonical=$post_id;
                    $language_details=apply_filters(
                        'wpml_post_language_details',null,$post_id);
                    $source_language=sanitize_key((string)(
                        is_array($language_details)
                        ?($language_details['language_code']??''):''));
                    $shared_gallery_code=in_array((string)$row['code'],array(
                        'media_gallery_shared_across_tours',
                        'media_presentation_images_shared',
                        'media_foreign_upload_origin',
                        'media_duplicate_attachment_records'),true);
                    $snapshot=$shared_gallery_code
                        ?(string)($e['gallery_fingerprint_sha256']??'')
                        :(string)$e['source_sha256'];
                    $dedup=hash('sha256',$site.'|'.$canonical.'|'.
                        $row['code'].'|'.$snapshot);
                    $new[$key]['content_job_request']=array(
                        'contract'=>'mad4b.media-integrity-contentjob-intake.v1',
                        'status'=>(!empty($previous['content_job_id'])
                            &&($previous['source_evidence']['source_sha256']??'')
                              ===$e['source_sha256'])?'LINKED':'PRIORITY_INTAKE',
                        'source_issue_id'=>$key,
                        'gap_code'=>(string)$row['code'],
                        'priority'=>(int)($row['priority']??80),
                        'site_uuid'=>$site,'brand_id'=>(string)($e['brand_id']??''),
                        'post_type'=>'tours-and-activities',
                        'source_post_id'=>$post_id,
                        'canonical_post_id'=>$canonical,
                        'source_language'=>$source_language,
                        'deduplication_scope'=>'canonical_tour_media_family',
                        'source_sha256'=>(string)$e['source_sha256'],
                        'gallery_sha256'=>(string)($e['gallery_fingerprint_sha256']??''),
                        'content_type'=>'media_review',
                        'review_mode_inherited'=>$mode,
                        'deduplication_key'=>$dedup,
                        'recommended_action'=>'compare_actual_photographs_with_tour_and_brand_context_then_select_verified_local_assets',
                        'original_meta_preserved'=>true,
                        'requires_governed_content_job_admission'=>true,
                        'requires_current_brand_context'=>true,
                        'requires_photographic_relevance_review'=>true,
                        'publication_authorized'=>false,
                        'media_replacement_authorized'=>false,
                    );
                }
            }
        }
        // Only close rules evaluated by this scan; removing a configured rule
        // must not silently resolve its pre-existing open issues.
        $rules=self::rules();
        $brand_coverage=(array)($scan['brand_integrity_coverage']??array());
        foreach ($new as $key=>$row) {
            if(isset($seen[$key]) || ($row['status']??'')==='resolved')continue;
            $scope=self::scan_scope($row,$scope_status);
            if($partial){
                // Shared hooks and legacy listing discovery lack explicit absence proof.
                if(in_array($scope,array('external','listing_media','unknown'),true) ||
                    ($scope_status[$scope]['complete']??false)!==true)continue;
            }
            // Discovery may succeed while evidence is insufficient to close
            // an absent finding (e.g. unknown field or stale locale snapshot).
            if(isset($scope_status[$scope]['closure_covered']) &&
                $scope_status[$scope]['closure_covered']!==true)continue;
            if(!self::rule_enabled_for($row,$rules,$brand_coverage))continue;
            $new[$key]['status']='resolved';$new[$key]['resolved_at']=$now;
        }
        $archived_this_scan=array();
        if(count($new)>self::MAX_ISSUES){
            // Keep all actionable issues, and preserve resolved history in a
            // cold, non-autoload WordPress option. No destructive truncation.
            $active=0;$resolved=array();
            foreach($new as $key=>$entry){
                if(($entry['status']??'open')==='resolved')$resolved[$key]=$entry;
                else $active++;
            }
            if($active>self::MAX_ISSUES)
                return new WP_Error('mad4b_readiness_active_capacity_exceeded',
                    'Actionable findings exceed the bounded issue registry. No records were changed.',
                    array('active'=>$active,'capacity'=>self::MAX_ISSUES));
            // Retain the most recently resolved records for the normal board.
            // The 100-entry reserve shrinks if more active issues are present.
            uasort($resolved,static function($a,$b){
                $x=(string)($a['resolved_at']??$a['last_seen']??'');
                $y=(string)($b['resolved_at']??$b['last_seen']??'');
                return strcmp($y,$x);
            });
            $retain=min(100,max(0,self::MAX_ISSUES-$active-50));
            foreach($resolved as $key=>$entry){
                if($retain>0){--$retain;continue;}
                $archived_this_scan[$key]=$entry;
                unset($new[$key]);
            }
            if(count($new)>self::MAX_ISSUES)
                return new WP_Error('mad4b_readiness_capacity_exceeded',
                    'Issue registry capacity exceeded after resolved-history planning; nothing saved.');
        }
        // Stage the archival copy before trimming the active ledger. If a
        // later write fails, duplicate resolved history is safe; loss is not.
        $next_archive=$archive;
        foreach($archived_this_scan as $key=>$row)$next_archive[$key]=$row;
        if($next_archive!==$archive){
            update_option(self::RESOLVED_ARCHIVE,$next_archive,false);
            if((array)get_option(self::RESOLVED_ARCHIVE,array())!==$next_archive)
                return new WP_Error('mad4b_readiness_archive_readback_failed',
                    'Resolved-history archive was not verified; active ledger unchanged.');
        }
        update_option(self::STORE,$new,false);
        $verified=(array)get_option(self::STORE,array());
        if($verified!==$new)
            return new WP_Error('mad4b_readiness_scan_readback_failed',
                'Issue ledger write was not confirmed. Archived copies were retained.');
        // A previously resolved issue can reopen with its original history.
        // Remove its stale archival copy only after its active readback passed.
        foreach(array_keys($reopened_archived) as $key)unset($next_archive[$key]);
        foreach(array_keys($new) as $key)unset($next_archive[$key]);
        if($next_archive!==(array)get_option(self::RESOLVED_ARCHIVE,array())){
            update_option(self::RESOLVED_ARCHIVE,$next_archive,false);
            if((array)get_option(self::RESOLVED_ARCHIVE,array())!==$next_archive)
                self::audit('archive_cleanup_deferred',array(
                    'active_records_verified'=>count($new),
                    'archive_cleanup_required'=>true));
        }
        if($archived_this_scan)self::audit('resolved_archive',array(
            'moved'=>count($archived_this_scan),
            'active_retained'=>count($new),
            'archive_sha256'=>hash('sha256',serialize($next_archive))));
        // A zero finding count is a valid clean result only with complete
        // site-bound source coverage. Keep the proof in the original audit.
        $coverage=(array)($scan['brand_integrity_coverage']??array());
        $retry=($scan['scan_mode']??'')==='retry';
        self::audit($retry?'scan_retry':($partial?'scan_partial':'scan'),array(
            'complete'=>!$partial,'scope_status'=>$scope_status,
            'scan_mode'=>$retry?'retry':'full','scheduled'=>$scheduled,
            'site_uuid'=>class_exists('MAD4B_SCP_Site_Profile',false)?(string)MAD4B_SCP_Site_Profile::site_uuid():'',
            'policy_sha256'=>hash('sha256',wp_json_encode($rules,JSON_UNESCAPED_SLASHES)),
            'retry_basis_sha256'=>$retry?($scan['retry_basis_sha256']??''):'',
            'scanned'=>$scan['scanned'],'current'=>count($scan['issues']),
            'brand_integrity'=>array(
                'complete'=>!empty($coverage['complete']),
                'scanned'=>absint($coverage['scanned']??0),
                'coverage_gap_count'=>absint($coverage['coverage_gap_count']??0),
                'issue_count'=>absint($coverage['issue_count']??0),
                'post_types'=>(array)($coverage['scan_post_types']??array()),
                'site_uuid'=>(string)($coverage['site_uuid']??''),
                'contract'=>(string)($coverage['contract']??''),
            )));

        // Only newly confirmed source transitions enter the local event journal.
        // Event automation ingests held outbox rows, never dispatches email here.
        if(class_exists('MAD4B_SCP_Readiness_Integrations'))
            MAD4B_SCP_Readiness_Integrations::record_changes($old,$new);
        $summary=self::summary($new);
        if($partial)$summary+=array('status'=>'partial','complete'=>false,'scope_status'=>$scope_status);
        return $summary;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$readinessLock));
        }
    }
    private static function rule_enabled_for($issue,$cfg,array $brand_coverage=array()) {
        // Dynamic cost findings own exact product/component/context reconciliation.
        // Broad/partial scans never silently resolve this source.
        if(($issue['source']??'')==='mad4b-dynamic-cost-readiness')return false;
        // Never resolve a Term Meta finding on an absent feed or source-only
        // disappearance; require complete raw census and public render readback.
        if (($issue['source']??'')==='mad4b-destination-term-integrity')
            return class_exists('MAD4B_Destination_Term_Alerts_V1',false)
                && is_callable(['MAD4B_Destination_Term_Alerts_V1','can_resolve'])
                && MAD4B_Destination_Term_Alerts_V1::can_resolve($issue)===true;
        if (($issue['source']??'')==='mad4b-presentation-integrity')
            return str_starts_with((string)($issue['code']??''),'pres_browser_')
                ? MAD4B_SCP_Presentation_Integrity_V1::browser_covered()
                : MAD4B_SCP_Presentation_Integrity_V1::covered();
        // A complete scan of one post-type set must never silently close a
        // historical Brand Integrity issue belonging to a type no longer in
        // the enrolled/site-authorized inventory. Scope and source coverage
        // must be verified before resolving an absent issue.
        if (($issue['source']??'')==='mad4b-brand-experience') {
            if(!class_exists('MAD4B_SCP_Brand_Experience_Quality',false))return false;
            if(in_array((string)($issue['code']??''),array(
                'brand_identity_attribution_mismatch',
                'brand_external_link_attribution_mismatch'),true)) {
                $site=(string)($brand_coverage['site_uuid']??'');
                $source_site=(string)($issue['source_evidence']['brand_scope']['site_uuid']??'');
                return !empty($brand_coverage['complete'])
                    && !empty($brand_coverage['coverage_complete'])
                    && $site!=='' && $source_site!==''
                    && hash_equals($site,$source_site)
                    && in_array((string)($issue['post_type']??''),
                        (array)($brand_coverage['scan_post_types']??array()),true);
            }
            return true;
        }

        if (($issue['source']??'')==='mad4b-listing-media-browser') {
            return class_exists('MAD4B_Listing_Media_Diagnostics',false) &&
                (MAD4B_Listing_Media_Diagnostics::browser_readback()['live']??'')==='background_present';
        }
        if (($issue['source']??'')==='mad4b-listing-media') return class_exists('MAD4B_Listing_Media_Diagnostics',false);
        if(($issue['source']??'')==='mad4b-google-ttd-pricing' &&
            ($issue['code']??'')==='gttd_requirements_unverified')
            return class_exists('MAD4B_GTTD_Readiness_V1') &&
                has_filter('mad4b/content_readiness/external_issues')!==false;
        if(($issue['source']??'')==='mad4b-tour-gallery-diagnostics')
            return has_filter('mad4b/content_readiness/external_issues')!==false;
        if(($issue['source']??'')==='mad4b-media-origin-integrity')
            return class_exists('MAD4B_Media_Origin_Integrity_V1',false)
                && has_filter('mad4b/content_readiness/external_issues')!==false;
        if(($issue['source']??'')==='mad4b-transport-pdf-alerts')
            return class_exists('MAD4B_Transport_PDF_Central_Alerts_V1',false)
                && MAD4B_Transport_PDF_Central_Alerts_V1::can_resolve((array)$issue);
        if(($issue['source']??'')==='mad4b-package-cost-readiness')
            return class_exists('MAD4B_CP4_Cost_Alerts_V1',false)
                && MAD4B_CP4_Cost_Alerts_V1::can_resolve((array)$issue);
        if(($issue['source']??'')==='mad4b-browser-experience')return class_exists('MAD4B_SCP_Locale_Experience_Alerts') && MAD4B_SCP_Locale_Experience_Alerts::browser_can_resolve($issue);
        if(($issue['source']??'')==='mad4b-rate-planner')return false; // Only its explicit, covered Tour/period scan may resolve planner gaps.
        if(($issue['source']??'')==='mad4b-locale-experience' &&
            preg_match('/^lexp_(?:asset_http_error|cross_locale_link|visible_term_parity|filter_visibility_drift|untranslated_ui_candidate)_[a-z]{2}$/D',(string)($issue['code']??'')))
            return class_exists('MAD4B_SCP_Locale_Experience_Alerts') &&
                MAD4B_SCP_Locale_Experience_Alerts::current()!==null;

        if(($issue['source']??'')==='mad4b-home-translation')
            return has_filter('mad4b/content_readiness/external_issues')!==false;
        $type=$issue['post_type']??'';$code=$issue['code']??'';
        // Rotating UI scans are intentionally partial. Do not auto-resolve a
        // structural issue for a source template omitted from this scan window.
        if(str_starts_with((string)$code,'loc_ui_') &&
           ($issue['source']??'')==='mad4b-locale-structural-health')
            return class_exists('MAD4B_WPML_Visible_UI_Alerts_V1') &&
                MAD4B_WPML_Visible_UI_Alerts_V1::covered_source(absint($issue['object_id']??0));
        if(str_starts_with($code,'loc_') && ($issue['source']??'')==='mad4b-elementor-localization')
            return class_exists('MAD4B_WPML_Visible_UI_Alerts_V1') &&
                MAD4B_WPML_Visible_UI_Alerts_V1::covered_locale_source(absint($issue['object_id']??0));
        if($type==='site' && str_starts_with($code,'perf_') &&
           ($issue['source']??'')==='mad4b-live-performance')
            return class_exists('MAD4B_Live_Render_Blocking_Monitor_V1') &&
                MAD4B_Live_Render_Blocking_Monitor_V1::report()['fresh'];
        if($type==='site' && str_starts_with($code,'dfsb_')){
            // Never resolve a source issue when its scanner is disconnected.
            return has_filter('mad4b/content_readiness/external_issues')!==false;
        }
        if((str_starts_with($code,'policy_rate_')||str_starts_with($code,'policy_hotel_')) &&
           ($issue['source']??'')==='mad4b-policy-intelligence') {
            return class_exists('MAD4B_Company_Policy_Intelligence_V2')
                && in_array($code,[
                    'policy_rate_no_valid','policy_rate_ambiguous',
                    'policy_rate_limit','policy_rate_provider_missing',
                    'policy_rate_currency','policy_hotel_no_valid',
                    'policy_hotel_ambiguous','policy_hotel_currency'
                ],true);
        }
        if(str_starts_with($code,'ccr_')) {
            $settings=MAD4B_SCP_Content_Completeness::settings();
            if(empty($settings['enabled'])||($issue['source']??'')!=='content-completeness')return false;
            $rule_id=(string)($issue['source_evidence']['rule_id']??'');
            foreach($settings['rules'] as $rule)
                if(($rule['id']??'')===$rule_id)return true;
            return false;
        }
        if(str_starts_with($code,'geo_'))
            return !empty($cfg['geo_quality_enabled']) &&
                in_array($type,$cfg['post_types'],true) &&
                in_array($code,MAD4B_SCP_Geo_Quality::CODES,true);
        if($code==='cron_overdue')return (bool)$cfg['check_cron'];
        if($code==='form_submissions_unread')return !empty($cfg['form_id']);
        if(!in_array($type,$cfg['post_types'],true))return false;
        switch($code) {
            case 'wpml_language_unregistered':return (bool)$cfg['check_wpml'];
            case 'origin_missing':return !empty($cfg['origin_fields'][$type]);
            case 'pickup_guest_location_capture_unverified':return !empty($cfg['origin_fields'][$type]);
            case 'origin_source_too_broad':
            case 'origin_source_invalid_reference':return !empty($cfg['origin_source_fields'][$type])&&!empty($cfg['origin_source_taxonomies'][$type]);
            case 'location_unlinked':return !empty($cfg['location_taxonomies'][$type])&&taxonomy_exists($cfg['location_taxonomies'][$type]);
            case 'media_source_unverified':return !empty($cfg['media_fields'][$type]);
            case 'media_source_shared_across_records':return !empty($cfg['media_fields'][$type])&&!empty($cfg['media_reuse_threshold']);
            case 'owner_reference_missing':return !empty($cfg['owner_fields'][$type]);
            case 'rate_end_date_missing':return !empty($cfg['end_date_fields'][$type]);
            case 'expired_rate_renewal_required':
            case 'expired_rate_sale_not_blocked':return !empty($cfg['end_date_fields'][$type]);
            default:return false;
        }
    }
    private static function audit($event,$data) {
        $rows=(array)get_option(self::AUDIT,array());
        $rows[]=array('event'=>$event,'data'=>$data,'at'=>gmdate('c'),'actor'=>get_current_user_id());
        update_option(self::AUDIT,array_slice($rows,-100),false);
    }
}
