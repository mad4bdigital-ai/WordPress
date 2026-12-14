<?php
/**
 * Plugin Name: MAD4B Package Supplier Admission Readback
 * Version: 1.0.0
 * Description: Native-provider-only readiness of Package cost components; no rates, quotes, or checkout changes.
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Pricing_Page_Context_V1',false)) require_once __DIR__.'/000-mad4b-pricing-page-context.php';

final class MAD4B_Package_Supplier_Admission_V1 {
    const CONTRACT='mad4b.package-supplier-admission.read.v1';
    const LINK_META='_mad4b_package_stay_verified_room_program_links_v1';

    public const AJAX='mad4b_package_supplier_admission_review_v1';

    /** Source-owned guide COST fingerprint, not a commercial signature. */
    public static function guideEvidenceReady($receipt):bool {
        if(!is_array($receipt) ||
           ($receipt['contract']??'')!=='mad4b.guide-cost-component.v1' ||
           ($receipt['supplier']??'')!=='self' ||
           ($receipt['currency']??'')!=='EGP' ||
           ($receipt['amount_type']??'')!=='internal_cost_not_sell' ||
           ($receipt['not_price_authority']??false)!==true ||
           ($receipt['apply_to_retail_total']??true)!==false ||
           ($receipt['checkout_ready']??true)!==false ||
           (int)($receipt['source_record_revision']??0)<1 ||
           !preg_match('/^[a-f0-9]{64}$/D',(string)($receipt['source_hash']??'')) ||
           !preg_match('/^[a-f0-9]{64}$/D',(string)($receipt['cost_fingerprint']??'')))
            return false;
        foreach(['unit_cost','effective_guide_days','cost'] as $key)
            if(!isset($receipt[$key])||!is_numeric($receipt[$key])||
               !is_finite((float)$receipt[$key])||(float)$receipt[$key]<0)
                return false;
        $count=$receipt['guide_count']??null;
        if(!is_int($count)||$count<0||$count>30)return false;
        $expected=round((float)$receipt['unit_cost']*
            (float)$receipt['effective_guide_days']*$count,2);
        if(abs($expected-(float)$receipt['cost'])>0.01)return false;
        $unsigned=$receipt;
        unset($unsigned['cost_fingerprint']);
        return hash_equals((string)$receipt['cost_fingerprint'],
            hash('sha256',wp_json_encode($unsigned)));
    }


    public static function ajax():void {
        if(!current_user_can('commerce_manage_pricing') ||
           !current_user_can('manage_woocommerce'))
            wp_send_json_error(['code'=>'package_admission_forbidden'],403);
        if(!check_ajax_referer(self::AJAX,'nonce',false))
            wp_send_json_error(['code'=>'package_admission_nonce_invalid'],403);
        $id=filter_var($_POST['tour_id']??null,FILTER_VALIDATE_INT);
        $adults=filter_var($_POST['adults']??null,FILTER_VALIDATE_INT);
        $children=filter_var($_POST['children']??null,FILTER_VALIDATE_INT);
        $infants=filter_var($_POST['infants']??null,FILTER_VALIDATE_INT);
        $rawDate=$_POST['date']??'';
        $rawCurrency=$_POST['currency']??'EGP';
        if(!is_string($rawDate)||!is_string($rawCurrency))
            wp_send_json_error(['code'=>'package_admission_dimensions_invalid'],422);
        $date=sanitize_text_field(wp_unslash($rawDate));
        $currency=strtoupper(sanitize_key(wp_unslash($rawCurrency)));
        if($id===false||$adults===false||$children===false||$infants===false)
            wp_send_json_error(['code'=>'package_admission_dimensions_invalid'],422);
        $result=self::inspect((int)$id,$date,$currency,(int)$adults,(int)$children,(int)$infants);
        if(is_wp_error($result))
            wp_send_json_error(['code'=>$result->get_error_code()],422);
        wp_send_json_success(['result'=>$result,'original_source'=>'read_only',
            'edit_tour_url'=>current_user_can('edit_post',(int)$id)
                ?get_edit_post_link((int)$id,'raw'):null,
            'saved'=>false]);
    }

    public static function enqueue():void {
        if(!is_admin()||
            !MAD4B_Pricing_Page_Context_V1::matches($_GET['page']??'')||
            !current_user_can('commerce_manage_pricing')||
            !current_user_can('manage_woocommerce'))return;
        $assetRoot='plugins/mad4b-platform/legacy-mu-tree/assets/';
        $file=WP_CONTENT_DIR.'/'.$assetRoot.'mad4b-package-supplier-admission-review-v1.js';
        if(!is_readable($file)){
            $assetRoot='mu-plugins/assets/';
            $file=WP_CONTENT_DIR.'/'.$assetRoot.'mad4b-package-supplier-admission-review-v1.js';
        }
        if(!is_readable($file))return;
        $tours=get_posts(['post_type'=>'tours-and-activities',
            'post_status'=>'publish','posts_per_page'=>500,
            'fields'=>'ids','orderby'=>'title','order'=>'ASC',
            'suppress_filters'=>true]);
        $rows=[];
        foreach($tours as $id){
            $id=(int)$id;
            $rows[]=['id'=>$id,'title'=>wp_strip_all_tags(
                html_entity_decode(get_the_title($id),ENT_QUOTES,'UTF-8'))];
        }
        $style=WP_CONTENT_DIR.'/'.$assetRoot.'mad4b-package-supplier-admission-review-v1.css';
        if(is_readable($style))
            wp_enqueue_style('mad4b-package-supplier-admission-review-v1',
                content_url($assetRoot.'mad4b-package-supplier-admission-review-v1.css'),
                [],(string)filemtime($style));
        // The Price Sources workspace and Tour Preview provide the ONE
        // selected Tour context; run after both registered UI modules.
        $deps=[];
        foreach(['mad4b-jetengine-functional-modes',
                 'mad4b-jetengine-published-tours'] as $handle)
            if(wp_script_is($handle,'registered')) $deps[]=$handle;
        wp_enqueue_script('mad4b-package-supplier-admission-review-v1',
            content_url($assetRoot.'mad4b-package-supplier-admission-review-v1.js'),
            $deps,(string)filemtime($file),true);
        wp_add_inline_script('mad4b-package-supplier-admission-review-v1',
            'window.MAD4BPackageSupplierAdmissionReview='.wp_json_encode([
                'url'=>admin_url('admin-ajax.php'),'action'=>self::AJAX,
                'nonce'=>wp_create_nonce(self::AJAX),'tours'=>$rows,
                'today'=>gmdate('Y-m-d'),
            ],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
    }

    /** Exact source-plan reconciliation. No inferred nights or stale saved stages. */
    public static function sourceStages(int $tour,$plan,$links):array|WP_Error {
        if(!is_array($plan)||!is_array($plan['stages']??null)||!is_array($links)||($links['schema']??null)!=='mad4b.package-stay-unit-program-bindings.v1'||(int)($links['tour_id']??0)!==$tour||!is_array($links['bindings']??null))return new WP_Error('stay_program_binding_missing');
        $digest=hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
        if(!is_string($links['source_plan_sha256']??null)||!hash_equals($digest,$links['source_plan_sha256']))return new WP_Error('stay_source_plan_binding_stale');
        if(!$plan['stages']||count($plan['stages'])>40||count($links['bindings'])!==count($plan['stages']))return new WP_Error('stay_source_stage_coverage_invalid');
        $byKey=[];foreach($links['bindings'] as $binding){$key=$binding['stage_key']??null;if(!is_string($key)||$key===''||isset($byKey[$key]))return new WP_Error('stay_source_stage_coverage_invalid');$byKey[$key]=$binding;}
        $out=[];$next=1;
        foreach($plan['stages'] as $stage){$key=$stage['stage_key']??null;$kind=$stage['lodging_kind']??null;$start=(int)($stage['source_day_start']??0);$nights=(int)($stage['nights']??0);
            if(!is_string($key)||!isset($byKey[$key])||!in_array($kind,['hotel','resort','cruise','sleeper_train'],true)||$start!==$next||$nights<1||$nights>30)return new WP_Error('stay_source_stage_coverage_invalid');
            $binding=$byKey[$key];unset($byKey[$key]);
            if(($binding['lodging_kind']??null)!==$kind||(int)($binding['source_day_start']??0)!==$start||(int)($binding['nights']??0)!==$nights)return new WP_Error('stay_source_stage_binding_mismatch');
            $out[]=array_replace($binding,['source_day_start'=>$start,'nights'=>$nights]);$next+=$nights;
        }
        if($byKey||$next!==(int)($plan['tour_days']??0)||$next-1!==(int)($plan['tour_nights']??0))return new WP_Error('stay_source_stage_coverage_invalid');
        return $out;
    }
    private static function receiptDate($value):bool {
        return is_string($value)&&preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
    }
    private static function receiptRowsValid($rows,?string $serviceDate=null):bool {
        if(!is_array($rows)||count($rows)>100)return false;
        foreach($rows as $id=>$receipt){
            if(!is_string($id)||!preg_match('/^[1-9][0-9]*:[0-9]+:[0-9]+$/D',$id)||!is_array($receipt)||!is_array($receipt['occupancy']??null))return false;
            $o=$receipt['occupancy'];foreach(['adults','children','infants'] as $f)if(!is_int($o[$f]??null)||$o[$f]<0)return false;
            if($id!==$o['adults'].':'.$o['children'].':'.$o['infants'])return false;
            if($serviceDate!==null&&($receipt['availability']['service_date']??null)!==$serviceDate)return false;
        }
        return true;
    }
    private static function legacyReceiptDate(array $receipt,?string $serviceDate):array|WP_Error {
        // Older incomplete records can still be inspected; the original gate checks stock and authority.
        $recorded=$receipt['availability']['service_date']??null;
        if($serviceDate!==null&&$recorded!==null&&$recorded!==$serviceDate)return new WP_Error('stay_dated_occupancy_receipt_missing');
        return $receipt;
    }
    /** Existing stage binding owns all receipts. A dated collection never falls back to a different date or legacy record. */
    public static function occupancyReceipt(array $stage,int $adults,int $children,int $infants,?string $serviceDate=null):array|WP_Error {
        $key=$adults.':'.$children.':'.$infants;
        if($serviceDate!==null&&!self::receiptDate($serviceDate))return new WP_Error('stay_receipt_service_date_invalid');
        if(array_key_exists('supplier_cost_receipts_by_service_date',$stage)){
            if($serviceDate===null)return new WP_Error('stay_receipt_service_date_required');
            $dates=$stage['supplier_cost_receipts_by_service_date'];
            if(!is_array($dates)||count($dates)>366)return new WP_Error('stay_dated_receipt_collection_invalid');
            $total=0;foreach($dates as $date=>$rows){
                if(!self::receiptDate($date)||!self::receiptRowsValid($rows,$date))return new WP_Error('stay_dated_receipt_collection_invalid');
                $total+=count($rows);if($total>2000)return new WP_Error('stay_dated_receipt_collection_invalid');
            }
            return $dates[$serviceDate][$key]??new WP_Error('stay_dated_occupancy_receipt_missing');
        }
        if(array_key_exists('supplier_cost_receipts_by_occupancy',$stage)){
            $rows=$stage['supplier_cost_receipts_by_occupancy'];
            if(!self::receiptRowsValid($rows))return new WP_Error('stay_occupancy_receipt_collection_invalid');
            if(isset($rows[$key]))return self::legacyReceiptDate($rows[$key],$serviceDate);
        }
        $receipt=$stage['supplier_cost_receipt']??null;
        if(is_array($receipt)&&($receipt['occupancy']['adults']??null)===$adults&&($receipt['occupancy']['children']??null)===$children&&($receipt['occupancy']['infants']??null)===$infants)return self::legacyReceiptDate($receipt,$serviceDate);
        return new WP_Error('stay_occupancy_receipt_missing');
    }
    /** Merge source evidence without silently hiding older, unscoped or conflicting receipts. */
    public static function receiptCollectionCandidate(array $stage,array $receipt,string $serviceDate):array|WP_Error {
        $o=$receipt['occupancy']??null;
        if(!is_array($o)||!self::receiptDate($serviceDate)||($receipt['availability']['service_date']??null)!==$serviceDate)return new WP_Error('stay_intake_dimensions_invalid');
        foreach(['adults','children','infants'] as $f)if(!is_int($o[$f]??null)||$o[$f]<0)return new WP_Error('stay_intake_dimensions_invalid');
        if($o['adults']<1)return new WP_Error('stay_intake_dimensions_invalid');
        $key=$o['adults'].':'.$o['children'].':'.$o['infants'];
        $dates=$stage['supplier_cost_receipts_by_service_date']??[];
        if(array_key_exists('supplier_cost_receipts_by_service_date',$stage)&&!is_array($stage['supplier_cost_receipts_by_service_date']))return new WP_Error('stay_dated_receipt_collection_invalid');
        // When transitioning from a legacy collection, preserve each exact dated slot first.
        if(!array_key_exists('supplier_cost_receipts_by_service_date',$stage)){
            $legacy=array_key_exists('supplier_cost_receipts_by_occupancy',$stage)?$stage['supplier_cost_receipts_by_occupancy']:[];
            if(!self::receiptRowsValid($legacy))return new WP_Error('stay_legacy_receipt_reconciliation_required');
            if(array_key_exists('supplier_cost_receipt',$stage)&&$stage['supplier_cost_receipt']!==null&&$stage['supplier_cost_receipt']!==[]){
                $old=$stage['supplier_cost_receipt'];$oldO=is_array($old)?($old['occupancy']??[]):[];
                foreach(['adults','children','infants'] as $f)if(!is_int($oldO[$f]??null)||$oldO[$f]<0)return new WP_Error('stay_legacy_receipt_reconciliation_required');
                $oldKey=$oldO['adults'].':'.$oldO['children'].':'.$oldO['infants'];
                if(!self::receiptRowsValid([$oldKey=>$old])||(isset($legacy[$oldKey])&&$legacy[$oldKey]!==$old))return new WP_Error('stay_legacy_receipt_reconciliation_required');
                $legacy[$oldKey]=$old;
            }
            foreach($legacy as $oldKey=>$old){$d=$old['availability']['service_date']??null;if(!self::receiptDate($d))return new WP_Error('stay_legacy_receipt_reconciliation_required');$dates[$d][$oldKey]=$old;}
        }
        if(isset($dates[$serviceDate])&&!is_array($dates[$serviceDate]))return new WP_Error('stay_dated_receipt_collection_invalid');
        if(isset($dates[$serviceDate][$key])&&$dates[$serviceDate][$key]!==$receipt)return new WP_Error('stay_receipt_slot_conflict_requires_review');
        $dates[$serviceDate][$key]=$receipt;$stage['supplier_cost_receipts_by_service_date']=$dates;
        $readback=self::occupancyReceipt($stage,$o['adults'],$o['children'],$o['infants'],$serviceDate);
        if(is_wp_error($readback)||$readback!==$receipt)return new WP_Error('stay_dated_receipt_collection_invalid');
        return $stage;
    }
    /** Prepare intake of an already-issued receipt. Never issue or sign one here. */
    public static function receiptIntakePreview(int $tour,int $tier,string $departure,string $stageKey,array $receipt):array|WP_Error {
        $result=self::receiptIntakePlan($tour,$tier,$departure,$stageKey,$receipt);
        return is_wp_error($result)?$result:$result['preview'];
    }
    /** Staff prepares a specific unsigned hotel receipt for separate commercial review/signing. */
    public static function receiptApprovalRequest(int $tour,int $tier,string $departure,string $stageKey,array $receipt):array|WP_Error {
        if(array_key_exists('commercial_approval',$receipt))return new WP_Error('commercial_receipt_already_has_approval');
        return self::receiptIntakePlan($tour,$tier,$departure,$stageKey,$receipt,true);
    }
    private static function receiptIntakePlan(int $tour,int $tier,string $departure,string $stageKey,array $receipt,bool $approvalRequest=false):array|WP_Error {
        if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('stay_intake_forbidden');
        $guard='MAD4B_Package_Stage_Rate_Guard_V1';
        if(!is_callable([$guard,'hotelReceiptReview'])||!is_callable([$guard,'nonHotelStageReview'])||!is_callable([$guard,'nonHotelAssignmentReview']))return new WP_Error('stay_intake_native_provider_missing');
        if($guard::canonicalTour($tour)!==$tour||$guard::canonicalTier($tier)!==$tier||!$guard::applies($tour)||!self::receiptDate($departure))return new WP_Error('stay_intake_source_scope_invalid');
        $plan=get_post_meta($tour,$guard::SOURCE,true);$links=get_post_meta($tour,self::LINK_META,true);
        if(get_post_meta($tour,$guard::SOURCE,false)!==[$plan]||get_post_meta($tour,self::LINK_META,false)!==[$links])return new WP_Error('stay_intake_storage_review_required');
        if(!is_array($plan)||($plan['schema']??null)!=='mad4b.package-accommodation-source-plan.v1')return new WP_Error('stay_intake_source_scope_invalid');
        $stages=self::sourceStages($tour,$plan,$links);if(is_wp_error($stages))return $stages;
        if(($links['checkout_ready']??false)!==false)return new WP_Error('stay_intake_source_scope_invalid');
        $saved=array_column($stages,null,'stage_key')[$stageKey]??null;$original=array_column($plan['stages'],null,'stage_key')[$stageKey]??null;
        if(!is_array($saved)||!is_array($original)||($receipt['tour_id']??null)!==$tour||($receipt['stage_key']??null)!==$stageKey||($receipt['kind']??null)!==$original['lodging_kind'])return new WP_Error('stay_intake_source_scope_invalid');
        $o=$receipt['occupancy']??[];$adults=$o['adults']??null;
        if(!in_array($adults,[1,2,3],true)||($o['children']??null)!==0||($o['infants']??null)!==0)return new WP_Error('stay_intake_cohort_not_supported');
        $service=(new DateTimeImmutable($departure,new DateTimeZone('UTC')))->modify('+'.($saved['source_day_start']-1).' days')->format('Y-m-d');
        $candidate=self::receiptCollectionCandidate($saved,$receipt,$service);if(is_wp_error($candidate))return $candidate;
        $cohort=[1=>'single',2=>'double',3=>'triple'][$adults];$kind=$original['lodging_kind'];
        if($approvalRequest&&!in_array($kind,['hotel','resort','sleeper_train','cruise'],true))return new WP_Error('commercial_receipt_request_kind_pending');
        if(in_array($kind,['hotel','resort'],true)){
            $property=(int)($saved['selected_property_id']??0);$units=array_values(array_map('absint',(array)($saved['bookable_unit_ids']??[])));
            if(!$property||!current_user_can('edit_post',$property)||!function_exists('BookingExperience'.chr(92).'tour_stay_source_property_eligible')||!\BookingExperience\tour_stay_source_property_eligible(0,$property,$tier))return new WP_Error('stay_intake_property_scope_invalid');
            $review=$guard::hotelReceiptReview($tour,$original,$candidate,$property,$units,$departure,$departure,$approvalRequest);$row=$review['cohorts'][$cohort]??[];
            $verified=($row['qualified']??false)===true;
        }else{
            $assignment=$guard::nonHotelAssignmentReview($tour,$tier,$original,$saved,$departure,$departure);
            if(!$assignment['verified'])return new WP_Error($assignment['blocker']??'stay_intake_assignment_unverified');
            $review=$guard::nonHotelStageReview($tour,$tier,$original,$candidate,$departure,$departure,$approvalRequest);$row=$review['cohorts'][$cohort]??[];
            $verified=($row['receipt_qualified']??false)===true&&($row['reference_cost_available']??false)===true;
            foreach($review['blockers']??[] as $blocker)if(str_starts_with($blocker,$cohort.':'))$verified=false;
        }
        if($approvalRequest){
            // Only an unsigned proposed receipt passing every non-signature check is exportable.
            // This branch never returns an intake preview or candidate for persistence.
            $ctx=$row['approval_context']??null;$blockers=$row['blockers']??$row['receipt_blockers']??[];
            if(in_array($kind,['sleeper_train','cruise'],true))foreach($review['blockers']??[] as $reason)if(str_starts_with($reason,$cohort.':')&&substr($reason,strlen($cohort)+1)!=='receipt_signed_authority_unverified')$blockers[]=substr($reason,strlen($cohort)+1);
            if(!is_array($ctx)||$blockers!==['receipt_signed_authority_unverified'])return new WP_Error('commercial_receipt_request_source_unqualified','Native source review failed',['blockers'=>$blockers]);
            if(in_array($kind,['sleeper_train','cruise'],true)){
                $rate=$receipt['rate_id']??0;if(!$rate||!current_user_can('edit_post',$rate))return new WP_Error('commercial_receipt_request_rate_forbidden');
            }else{
            $rate=$ctx['rate_id']??0;if(!$rate||!current_user_can('edit_post',$rate))return new WP_Error('commercial_receipt_request_rate_forbidden');
            $amount=$ctx['rate_amount']??'';
            if(!is_string($amount)||!preg_match('/^([0-9]{1,7})(?:\.([0-9]{1,2}))?$/D',$amount,$m))return new WP_Error('commercial_receipt_request_rate_precision_invalid');
            $minor=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
            // The original nightly rate is a unit amount in its declared basis, not a party subtotal.
            if($minor!==($receipt['cost_minor']??null))return new WP_Error('commercial_receipt_request_amount_mismatch');
            $board=get_term((int)($ctx['rate_board_term_id']??0),'board-type');
            if(!$board instanceof WP_Term||MAD4B_Package_Cost_Receipt_Gate_V1::boardCode($board->slug)!==($receipt['meal_plan']??null))return new WP_Error('commercial_receipt_request_board_mapping_required');
            }
            if(get_post_meta($tour,$guard::SOURCE,false)!==[$plan]||get_post_meta($tour,self::LINK_META,false)!==[$links])return new WP_Error('stay_intake_source_changed');
            $envelope=MAD4B_Package_Cost_Receipt_Gate_V1::unsignedApprovalEnvelope($receipt,$ctx);if(is_wp_error($envelope))return $envelope;
            return ['contract'=>'mad4b.commercial-receipt-signing-request.v1','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'stage_key'=>$stageKey,'cohort'=>$cohort,'requested_by'=>get_current_user_id(),'source_sha256'=>hash('sha256',wp_json_encode([$plan,$links])),'envelope'=>$envelope,'requires_signer_review'=>true,'saved'=>false,'receipt_verified'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
        }
        if(!$verified)return new WP_Error('stay_intake_receipt_unqualified','Original source receipt verification did not pass',['blockers'=>$row['blockers']??$row['receipt_blockers']??$review['blockers']??[]]);
        // Preview binds the exact original records, not an arbitrary client-supplied replacement.
        if(get_post_meta($tour,$guard::SOURCE,true)!==$plan||get_post_meta($tour,self::LINK_META,true)!==$links)return new WP_Error('stay_intake_source_changed');
        $next=$links;foreach($next['bindings'] as &$binding)if(($binding['stage_key']??null)===$stageKey){$binding['supplier_cost_receipts_by_service_date']=$candidate['supplier_cost_receipts_by_service_date'];break;}unset($binding);
        $out=['contract'=>'mad4b.supplier-receipt-intake-preview.v1','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'stage_key'=>$stageKey,'service_date'=>$service,'cohort'=>$cohort,'source_sha256'=>hash('sha256',wp_json_encode([$plan,$links])),'receipt_sha256'=>hash('sha256',wp_json_encode($receipt)),'next_binding_sha256'=>hash('sha256',wp_json_encode($next)),'verification_sha256'=>hash('sha256',wp_json_encode([$row,$assignment??null])),'unchanged'=>$next===$links,'receipt_verified'=>true,'commercially_approved'=>false,'checkout_ready'=>false];
        $out['preview_sha256']=hash('sha256',wp_json_encode($out));return ['preview'=>$out,'source'=>$plan,'previous'=>$links,'next'=>$next];
    }
    /** Persist only a freshly verified externally issued receipt, using the original binding field. */
    public static function receiptIntakeApply(int $tour,int $tier,string $departure,string $stageKey,array $receipt,string $expected):array|WP_Error {
        if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('stay_intake_forbidden');
        $lock='mad4b_package_receipt_intake_'.$tour;
        if(!add_option($lock,'locked','',false))return new WP_Error('stay_intake_busy');
        try {
            $prepared=self::receiptIntakePlan($tour,$tier,$departure,$stageKey,$receipt);if(is_wp_error($prepared))return $prepared;
            $preview=$prepared['preview'];if(!hash_equals($expected,$preview['preview_sha256']))return new WP_Error('stay_intake_preview_changed');
            $guard='MAD4B_Package_Stage_Rate_Guard_V1';
            if(get_post_status($tour)!=='publish'||get_post_meta($tour,$guard::SOURCE,false)!==[$prepared['source']]||get_post_meta($tour,self::LINK_META,false)!==[$prepared['previous']])return new WP_Error('stay_intake_source_changed');
            if(!$preview['unchanged']){
                $ok=update_post_meta($tour,self::LINK_META,wp_slash($prepared['next']),$prepared['previous']);
                if(!$ok||get_post_meta($tour,self::LINK_META,false)!==[$prepared['next']])return new WP_Error('stay_intake_readback_failed');
            }
            return ['status'=>$preview['unchanged']?'unchanged':'receipt_recorded','tour_id'=>$tour,'stage_key'=>$stageKey,'service_date'=>$preview['service_date'],'cohort'=>$preview['cohort'],'receipt_sha256'=>$preview['receipt_sha256'],'receipt_verified'=>true,'commercially_approved'=>false,'checkout_ready'=>false];
        }finally{delete_option($lock);}
    }
    /** Positive admission-only cost for one exact adult nationality cohort; no FX or retail fallback. */
    public static function entranceReceiptReview(int $tour,int $tier,string $departure,int $adults,string $nationality,array $receipt,bool $request=false):array|WP_Error {
        if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('entrance_receipt_forbidden');
        $guard=MAD4B_Package_Stage_Rate_Guard_V1::class;$daily=MAD4B_Daily_Cost_Components_V1::class;$entrance=MAD4B_Entrance_Source_Rates_V1::class;
        if(!is_callable([$guard,'canonicalTier'])||!is_callable([$daily,'source'])||!is_callable([$entrance,'resolve']))return new WP_Error('entrance_receipt_provider_missing');
        if($guard::canonicalTour($tour)!==$tour||$guard::canonicalTier($tier)!==$tier||!$guard::applies($tour)||$tier<1||!self::receiptDate($departure)||!in_array($adults,[1,2,3],true)||$entrance::nationality($nationality)===''||($request&&array_key_exists('commercial_approval',$receipt)))return new WP_Error('entrance_receipt_scope_invalid');
        $source=$daily::source($tour,0);if(is_wp_error($source))return $source;
        $program=(int)($source['program_id']??0);$record=$daily::current($tour,$program);
        if($program!==0||!is_string($record['source_hash']??null)||$record['source_hash']!==($source['source_hash']??null)||!is_array($record['rows']??null))return new WP_Error('entrance_receipt_itinerary_stale_or_program_unqualified');
        $key=$receipt['stage_key']??null;$rows=[];$seen=[];
        foreach($record['rows'] as $row){
            if(!is_array($row))return new WP_Error('entrance_receipt_daily_row_invalid');
            $v=$daily::normalize($row,$source);if(is_wp_error($v))return $v;
            if(isset($seen[$v['component_key']]))return new WP_Error('entrance_receipt_duplicate_component');
            $seen[$v['component_key']]=true;
            if($v['tier_id']&&$v['tier_id']!==$tier)continue;
            if($v['inclusion']==='included'&&$v['component_type']==='tickets'&&in_array($v['source_type'],['attraction','activity'],true))$rows[]=$v;
        }
        $selected=array_values(array_filter($rows,static fn($r)=>$r['component_key']===$key));
        if(count($selected)!==1)return new WP_Error('entrance_receipt_included_component_required');
        $row=$selected[0];$id=$row['source_ref'];$kind=$row['source_type'];$day=$row['day_key'];
        if($row['requirement']!=='required'||$row['quantity_source']!=='basis'||!$entrance::allowed($id)||$entrance::kind($id)!==$kind)return new WP_Error('entrance_receipt_source_unqualified');
        $canonical=static fn($ref,$type)=>(int)apply_filters('wpml_object_id',$ref,$type==='attraction'?'attractions':'tours-and-activities',false,'en')?:$ref;
        $identity=$canonical($id,$kind);
        foreach($rows as $r)if($r['component_key']!==$key&&$r['day_key']===$day&&$r['source_type']===$kind&&$canonical($r['source_ref'],$kind)===$identity)return new WP_Error('entrance_receipt_duplicate_daily_scope');
        $date=$entrance::serviceDate($departure,$source['days'][$day]??[]);$rate=$entrance::current($id);
        if(!$date||($rate['source_id']??null)!==$id||($rate['kind']??null)!==$kind||!is_array($rate['rows']??null))return new WP_Error('entrance_receipt_dated_source_missing');
        $currency=$receipt['currency']??null;
        $resolved=$entrance::resolve($rate['rows'],$kind,$date,['adults'=>$adults,'children'=>0,'infants'=>0,'nationality'=>$nationality,'currency'=>$currency],$row['source_row_key'],null);
        if(($resolved['status']??null)!=='entrance_reference_calculated'||count($resolved['lines']??[])!==1)return new WP_Error('entrance_receipt_exact_cost_required');
        $line=$resolved['lines'][0];$qty=$line['quantity']??null;$total=$line['source_total_minor']??null;
        if(!is_int($qty)||$qty<1||!is_int($total)||$total<1||$total%$qty!==0||($line['source_currency']??null)!==$currency||($line['target_total_minor']??null)!==$total)return new WP_Error('entrance_receipt_source_currency_or_cost_invalid');
        $basis=$line['visitor_category']==='group'?'per_group':'per_person';
        $supplier=MAD4B_Package_Company_Supplier_V1::resolve($tour,['lodging_kind'=>'entrance_admission','stage_key'=>$key],['selected_entrance_id'=>$id,'selected_entrance_kind'=>$kind]);
        if(!MAD4B_Package_Company_Supplier_V1::receiptIdentityMatches($receipt,$supplier))return new WP_Error('entrance_receipt_supplier_mismatch');
        $ctx=['tour_id'=>$tour,'stage_key'=>$key,'kind'=>'entrance_admission','currency'=>$currency,'service_date'=>$date,'last_service_date'=>$date,'adults'=>$adults,'children'=>0,'infants'=>0,'source_id'=>$id,'source_kind'=>$kind,'day_key'=>$day,'fee_key'=>$line['fee_key'],'nationality'=>$nationality,'visitor_category'=>$line['visitor_category'],'market_scope'=>$line['market_scope'],'basis'=>$basis,'quantity'=>$qty,'unit_cost_minor'=>intdiv($total,$qty)];
        $ctx['source_evidence_sha256']=hash('sha256',wp_json_encode([$tier,$departure,$source['source_hash'],$record,$row,$rate,$line,$supplier]));
        $gate=MAD4B_Package_Cost_Receipt_Gate_V1::class;$validation=$gate::validate($receipt,$ctx);
        if($request){
            if($validation['blockers']!==['receipt_signed_authority_unverified'])return new WP_Error('entrance_receipt_source_unqualified','Original entrance receipt validation failed',['blockers'=>$validation['blockers']]);
            $envelope=$gate::unsignedApprovalEnvelope($receipt,$ctx);if(is_wp_error($envelope))return $envelope;
            return ['contract'=>'mad4b.commercial-receipt-signing-request.v1','envelope'=>$envelope,'saved'=>false,'receipt_verified'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
        }
        if(!$validation['qualified'])return new WP_Error('entrance_receipt_source_unqualified','Original entrance receipt validation failed',['blockers'=>$validation['blockers']]);
        return ['contract'=>'mad4b.entrance-receipt-review.v1','stage_key'=>$key,'service_date'=>$date,'source_id'=>$id,'currency'=>$currency,'basis'=>$basis,'unit_cost_minor'=>intdiv($total,$qty),'quantity'=>$qty,'source_total_minor'=>$total,'receipt_verified'=>true,'receipt_sha256'=>hash('sha256',wp_json_encode($receipt)),'source_evidence_sha256'=>$ctx['source_evidence_sha256'],'saved'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
    }
    /** Recompute a standalone registry-owned daily service before requesting commercial approval. */
    public static function dailyServiceReceiptReview(int $tour,int $tier,string $departure,int $adults,string $nationality,array $receipt,bool $request=false):array|WP_Error {
        if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('daily_service_receipt_forbidden');
        $guard=MAD4B_Package_Stage_Rate_Guard_V1::class;$daily=MAD4B_Daily_Cost_Components_V1::class;$g=MAD4B_Generic_Cost_Composition_V1::class;
        if(!is_callable([$guard,'canonicalTier'])||!is_callable([$daily,'inspect'])||!is_callable([$g,'dailyAdmissions']))return new WP_Error('daily_service_provider_missing');
        if($guard::canonicalTour($tour)!==$tour||$guard::canonicalTier($tier)!==$tier||!$guard::applies($tour)||$tier<1||!self::receiptDate($departure)||!in_array($adults,[1,2,3],true)||!preg_match('/^[A-Z]{2}$/D',$nationality)||($request&&array_key_exists('commercial_approval',$receipt)))return new WP_Error('daily_service_receipt_scope_invalid');
        $currency=$receipt['currency']??null;if(!in_array($currency,$g::CUR,true))return new WP_Error('daily_service_currency_invalid');
        $options=['date'=>$departure,'currency'=>$currency,'tier_id'=>$tier,'adults'=>$adults,'children'=>0,'infants'=>0,'nationality'=>$nationality];
        $review=$daily::inspect($tour,$options,['snapshot'=>null]);if(is_wp_error($review))return $review;
        if(!$review['fresh']||($review['program_id']??null)!==0)return new WP_Error('daily_service_itinerary_stale');
        $key=$receipt['stage_key']??null;$rows=array_values(array_filter($review['rows'],static fn($r)=>($r['component_key']??null)===$key));
        if(count($rows)!==1)return new WP_Error('daily_service_component_missing_or_duplicate');
        $row=$rows[0];$ref=$row['registry_reference']??[];
        if(!str_starts_with($row['component_type']??'','registry:')||($row['requirement']??null)!=='required'||($row['inclusion']??null)!=='included'||($ref['source_kind']??null)!=='post_type'||($ref['source_type']??null)==='tours-and-activities')return new WP_Error('daily_service_standalone_post_required');
        // Reuse native overlap and quantity checks; never count native provider fields through registry aliases.
        $composed=$g::dailyAdmissions($review,$g::context($options),null);
        $lines=array_values(array_filter($composed['lines'],static fn($l)=>($l['line_key']??null)==='daily:service:'.$key));
        if(count($lines)!==1)return new WP_Error('daily_service_reference_unqualified');
        $line=$lines[0];$qty=$line['quantity'];$basis=$ref['basis'];$id=$ref['source_id'];
        $unit=$g::decimal($line['unit_amount']??null);
        if(!$unit||$unit%100!==0||!is_int($qty)||$qty<1||$line['source_currency']!==$currency||$line['source_total_minor']!==intdiv($unit,100)*$qty||$line['target_total_minor']!==$line['source_total_minor'])return new WP_Error('daily_service_exact_source_cost_required');
        $supplier=MAD4B_Package_Company_Supplier_V1::resolve($tour,['lodging_kind'=>'daily_service','stage_key'=>$key],['selected_daily_service_id'=>$id,'selected_daily_service_type'=>$ref['source_type']]);
        if(!MAD4B_Package_Company_Supplier_V1::receiptIdentityMatches($receipt,$supplier))return new WP_Error('daily_service_supplier_mismatch');
        $ctx=['tour_id'=>$tour,'stage_key'=>$key,'kind'=>'daily_service','currency'=>$currency,'service_date'=>$line['service_date'],'last_service_date'=>$line['service_date'],'adults'=>$adults,'children'=>0,'infants'=>0,'nationality'=>$nationality,'source_id'=>$id,'source_kind'=>$ref['source_kind'],'source_type'=>$ref['source_type'],'source_identity'=>$ref['identity'],'mapping_key'=>$ref['mapping_key'],'day_key'=>$row['day_key'],'basis'=>$basis,'quantity'=>$qty,'unit_cost_minor'=>intdiv($unit,100),'quantity_unit'=>['per_person'=>'person','per_group'=>'group','per_day'=>'day','per_item'=>'item'][$basis]];
        $ctx['source_evidence_sha256']=hash('sha256',wp_json_encode([$tier,$departure,$review['source_hash'],$review['revision'],$daily::current($tour,0),$row,$line,$supplier]));
        // Bind registry evidence from its exact native row into the supplier receipt context.
        $registry=MAD4B_Cost_Source_Registry_V1::class;
        if(!class_exists($registry,false))return new WP_Error('daily_service_cost_registry_unavailable');
        $mappingKey=(string)($ref['mapping_key']??'');$mapping=$registry::mappings()[$mappingKey]??null;
        if(!is_array($mapping)||($mapping['kind']??null)!==($ref['source_kind']??null)||($mapping['slug']??null)!==($ref['source_type']??null))
            return new WP_Error('daily_service_cost_mapping_identity_invalid');
        $candidateRows=$registry::rows($tour,'tours-and-activities');
        $sourceMatches=array_values(array_filter($candidateRows,static function($candidate)use($mappingKey,$id,$ref){
            $value=$candidate['value']??[];
            return ($candidate['source']??null)==='registry:'.$mappingKey
                &&(int)($value['entity_id']??0)===$id
                &&($value['row_key']??null)===($ref['source_row_key']??null);
        }));
        if(count($sourceMatches)!==1)return new WP_Error('daily_service_cost_source_evidence_ambiguous');
        $sourceValue=$sourceMatches[0]['value']??[];$evidenceQualification=$sourceValue['evidence']??null;
        $sourceEvidence=is_array($evidenceQualification)?($evidenceQualification['source_evidence']??null):null;
        if(!is_array($evidenceQualification)||!is_array($sourceEvidence))return new WP_Error('daily_service_cost_supplier_evidence_missing');
        $candidate=['entity_id'=>$id,'owner_id'=>$tour,'owner_type'=>'tours-and-activities',
            'row_key'=>$sourceValue['row_key']??null,'supplier_stage_key'=>$key,'amount'=>$sourceValue['amount']??null,
            'currency'=>$sourceValue['currency']??null,'basis'=>$sourceValue['basis']??null,
            'cost_role'=>$sourceValue['cost_role_raw']??null,
            'document_ref'=>$sourceEvidence['evidence_ref']??null,'document_sha256'=>$sourceEvidence['document_sha256']??null,
            'document_signature'=>$sourceEvidence['document_signature']??null,'document_key_id'=>$sourceEvidence['document_key_id']??null,
            'supplier_ref'=>$sourceEvidence['supplier_ref']??null,'valid_from'=>$sourceEvidence['valid_from']??null,
            'valid_to'=>$sourceEvidence['valid_to']??null,'service_date'=>$sourceEvidence['service_date']??null];
        $bound=MAD4B_Cost_Source_Qualification_V1::bindCommercialReceipt($receipt,$ctx,
            $mapping+['mapping_key'=>$mappingKey],$candidate,$evidenceQualification);
        if(is_wp_error($bound))return new WP_Error('daily_service_generic_supplier_evidence_unverified',
            'The registry source cannot enter the supplier receipt flow without independently verified supplier evidence and an exact signed cost claim.',
            ['source_error'=>$bound->get_error_code()]);
        $ctx=$bound['context'];
        $gate=MAD4B_Package_Cost_Receipt_Gate_V1::class;$validation=$gate::validate($receipt,$ctx);
        if($request){
            if($validation['blockers']!==['receipt_signed_authority_unverified'])return new WP_Error('daily_service_receipt_source_unqualified','Original service receipt validation failed',['blockers'=>$validation['blockers']]);
            $envelope=$gate::unsignedApprovalEnvelope($receipt,$ctx);if(is_wp_error($envelope))return $envelope;
            return ['contract'=>'mad4b.commercial-receipt-signing-request.v1','envelope'=>$envelope,'saved'=>false,'receipt_verified'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
        }
        if(!$validation['qualified'])return new WP_Error('daily_service_receipt_source_unqualified','Original service receipt validation failed',['blockers'=>$validation['blockers']]);
        return ['contract'=>'mad4b.daily-service-receipt-review.v1','stage_key'=>$key,'service_date'=>$ctx['service_date'],'source_id'=>$id,'currency'=>$currency,'basis'=>$basis,'unit_cost_minor'=>$ctx['unit_cost_minor'],'quantity'=>$qty,'source_total_minor'=>$line['source_total_minor'],'receipt_verified'=>true,'receipt_sha256'=>hash('sha256',wp_json_encode($receipt)),'source_evidence_sha256'=>$ctx['source_evidence_sha256'],'saved'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
    }
    /** The existing internal guide policy supplies the total trip cost; sign its exact reviewed service schedule. */
    public static function guideReceiptReview(int $tour,int $tier,string $departure,int $adults,string $nationality,array $receipt,bool $request=false):array|WP_Error {
        if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('guide_receipt_forbidden');
        $guard=MAD4B_Package_Stage_Rate_Guard_V1::class;$g=MAD4B_Generic_Cost_Composition_V1::class;$provider=MAD4B_Guide_Service_Composition_V1::class;
        if(!is_callable([$guard,'canonicalTier'])||!is_callable([$g,'nativeGuideEvidence'])||!is_callable([$provider,'saved']))return new WP_Error('guide_receipt_provider_missing');
        $language=$receipt['guide_language_id']??null;$count=$receipt['guide_count']??null;
        if($guard::canonicalTour($tour)!==$tour||$guard::canonicalTier($tier)!==$tier||!$guard::applies($tour)||$tier<1||!self::receiptDate($departure)||!in_array($adults,[1,2,3],true)||!preg_match('/^[A-Z]{2}$/D',$nationality)||!is_int($language)||$language<1||!is_int($count)||$count<1||$count>30||($request&&array_key_exists('commercial_approval',$receipt)))return new WP_Error('guide_receipt_scope_invalid');
        $stage='guide-'.$language.'-'.$count;
        $source=$provider::source($tour,0);if(is_wp_error($source))return $source;
        $record=$provider::saved($source);if(is_wp_error($record))return $record;
        $native=$g::nativeGuideEvidence($tour,$language,$count);if(is_wp_error($native))return $native;
        if(($native['status']??null)!=='native_internal_cost_verified'||$native['source_hash']!==($source['source_hash']??null)||$native['source_revision']!==($record['revision']??null)||!is_array($source['days']??null)||!is_array($record['statuses']??null)||($source['program_id']??0)!==0)return new WP_Error('guide_receipt_native_scope_unqualified');
        $dates=[];$full=0;$half=0;
        foreach($source['days'] as $key=>$day){
            $state=$record['statuses'][$key]??null;
            if(!in_array($state,['full_day','half_day','optional','none','not_required'],true))return new WP_Error('guide_receipt_days_unreviewed');
            if(!in_array($state,['full_day','half_day'],true))continue;
            $date=MAD4B_Entrance_Source_Rates_V1::serviceDate($departure,$day);
            if(!$date||isset($dates[$date]))return new WP_Error('guide_receipt_service_date_invalid');
            $dates[$date]=$state;
            if($state==='full_day')$full++;else $half++;
        }
        ksort($dates);$serviceDates=array_keys($dates);$factor=$record['half_day_factor']??null;
        if(!$serviceDates||($half&&(!is_numeric($factor)||(float)$factor<=0||(float)$factor>1))||abs($full+$half*(float)($factor??0)-(float)$native['effective_guide_days'])>0.000001)return new WP_Error('guide_receipt_schedule_cost_mismatch');
        $ctx=['tour_id'=>$tour,'stage_key'=>$stage,'kind'=>'guide_service','currency'=>'EGP','service_date'=>$serviceDates[0],'last_service_date'=>end($serviceDates),'adults'=>$adults,'children'=>0,'infants'=>0,'nationality'=>$nationality,'guide_language_id'=>$language,'guide_count'=>$count,'service_dates'=>$serviceDates,'native_cost_fingerprint'=>$native['cost_fingerprint'],'unit_cost_minor'=>$native['source_total_minor']];
        $ctx['source_evidence_sha256']=hash('sha256',wp_json_encode([$tier,$departure,$source,$record,$native,$dates]));
        $gate=MAD4B_Package_Cost_Receipt_Gate_V1::class;$validation=$gate::validate($receipt,$ctx);
        if($request){
            if($validation['blockers']!==['receipt_signed_authority_unverified'])return new WP_Error('guide_receipt_source_unqualified','Original guide receipt validation failed',['blockers'=>$validation['blockers']]);
            $env=$gate::unsignedApprovalEnvelope($receipt,$ctx);if(is_wp_error($env))return $env;
            return ['contract'=>'mad4b.commercial-receipt-signing-request.v1','envelope'=>$env,'saved'=>false,'receipt_verified'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
        }
        if(!$validation['qualified'])return new WP_Error('guide_receipt_source_unqualified','Original guide receipt validation failed',['blockers'=>$validation['blockers']]);
        return ['contract'=>'mad4b.guide-receipt-review.v1','stage_key'=>$stage,'service_date'=>$ctx['service_date'],'currency'=>'EGP','basis'=>'per_trip','unit_cost_minor'=>$ctx['unit_cost_minor'],'quantity'=>1,'source_total_minor'=>$ctx['unit_cost_minor'],'receipt_verified'=>true,'receipt_sha256'=>hash('sha256',wp_json_encode($receipt)),'source_evidence_sha256'=>$ctx['source_evidence_sha256'],'saved'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
    }
    private static function dailyReceiptReview(int $tour,int $tier,string $departure,int $adults,string $nationality,array $receipt):array|WP_Error {
        if(($receipt['kind']??null)==='guide_service')return self::guideReceiptReview($tour,$tier,$departure,$adults,$nationality,$receipt);
        return ($receipt['kind']??null)==='daily_service'?self::dailyServiceReceiptReview($tour,$tier,$departure,$adults,$nationality,$receipt):self::entranceReceiptReview($tour,$tier,$departure,$adults,$nationality,$receipt);
    }
    private static function entranceReceiptSlot(int $tour,int $tier,string $departure,int $adults,string $nationality,string $stage,string $kind='entrance_admission'):string {
        return MAD4B_Daily_Cost_Components_V1::RECEIPT_META_PREFIX.hash('sha256',wp_json_encode([$kind,$tour,$tier,$departure,$adults,$nationality,$stage]));
    }
    private static function entranceIntakePlan(int $tour,int $tier,string $departure,int $adults,string $nationality,array $receipt):array|WP_Error {
        $review=self::dailyReceiptReview($tour,$tier,$departure,$adults,$nationality,$receipt);
        if(is_wp_error($review))return $review;
        if(!isset($receipt['commercial_approval'])||!MAD4B_Package_Cost_Receipt_Gate_V1::commercialTrustStatus()['configured'])return new WP_Error('entrance_receipt_signed_authority_required');
        $slot=self::entranceReceiptSlot($tour,$tier,$departure,$adults,$nationality,$review['stage_key'],$receipt['kind']);
        $previous=get_post_meta($tour,$slot,false);
        if(!is_array($previous)||count($previous)>1||($previous&&!is_array($previous[0])))return new WP_Error('entrance_receipt_slot_conflict_requires_review');
        $unchanged=$previous===[$receipt];
        // A replacement is permitted only when the existing evidence is no longer valid.
        if($previous&&!$unchanged&&!is_wp_error(self::dailyReceiptReview($tour,$tier,$departure,$adults,$nationality,$previous[0])))return new WP_Error('entrance_receipt_active_conflict');
        $preview=array_replace($review,['contract'=>'mad4b.entrance-receipt-intake-preview.v1','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'adults'=>$adults,'nationality'=>$nationality,'unchanged'=>$unchanged,'replacement_required'=>(bool)$previous&&!$unchanged,'slot_sha256'=>hash('sha256',wp_json_encode([$slot,$previous]))]);
        $preview['preview_sha256']=hash('sha256',wp_json_encode($preview));
        return ['preview'=>$preview,'slot'=>$slot,'previous'=>$previous];
    }
    public static function entranceReceiptIntakePreview(int $tour,int $tier,string $departure,int $adults,string $nationality,array $receipt):array|WP_Error {
        $plan=self::entranceIntakePlan($tour,$tier,$departure,$adults,$nationality,$receipt);return is_wp_error($plan)?$plan:$plan['preview'];
    }
    public static function entranceReceiptIntakeApply(int $tour,int $tier,string $departure,int $adults,string $nationality,array $receipt,string $expected):array|WP_Error {
        if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities')return new WP_Error('entrance_receipt_intake_forbidden');
        global $wpdb;$lock='mad4b_daily_cost_'.get_current_blog_id().'_'.$tour;
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1)return new WP_Error('entrance_receipt_intake_busy');
        try{
            $plan=self::entranceIntakePlan($tour,$tier,$departure,$adults,$nationality,$receipt);if(is_wp_error($plan))return $plan;
            $preview=$plan['preview'];$slot=$plan['slot'];
            if(!hash_equals($expected,$preview['preview_sha256'])||get_post_meta($tour,$slot,false)!==$plan['previous'])return new WP_Error('entrance_receipt_intake_preview_changed');
            if(!$preview['unchanged']){
                $written=$plan['previous']?update_post_meta($tour,$slot,wp_slash($receipt),$plan['previous'][0]):add_post_meta($tour,$slot,wp_slash($receipt),true);
                if(!$written||get_post_meta($tour,$slot,false)!==[$receipt])return new WP_Error('entrance_receipt_intake_readback_failed');
            }
            $read=self::entranceReceiptIntakePreview($tour,$tier,$departure,$adults,$nationality,$receipt);
            if(is_wp_error($read)||!$read['unchanged'])return new WP_Error('entrance_receipt_postwrite_revalidation_failed');
            return array_replace($preview,['status'=>$preview['unchanged']?'unchanged':($preview['replacement_required']?'receipt_replaced':'receipt_recorded'),'saved'=>true,'commercially_approved'=>false,'checkout_ready'=>false]);
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    public static function verifiedEntranceReceiptReadback(int $tour,int $tier,string $departure,int $adults,string $nationality,string $stage,string $kind='entrance_admission'):array|WP_Error {
        if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||!class_exists('MAD4B_Daily_Cost_Components_V1',false))return new WP_Error('entrance_receipt_readback_forbidden');
        if(!in_array($kind,['entrance_admission','daily_service','guide_service'],true))return new WP_Error('daily_receipt_kind_invalid');
        $slot=self::entranceReceiptSlot($tour,$tier,$departure,$adults,$nationality,$stage,$kind);
        $rows=get_post_meta($tour,$slot,false);
        if(count($rows)!==1||!is_array($rows[0])||($rows[0]['stage_key']??null)!==$stage||($rows[0]['kind']??null)!==$kind)return new WP_Error('entrance_receipt_missing_or_ambiguous');
        $review=self::entranceReceiptIntakePreview($tour,$tier,$departure,$adults,$nationality,$rows[0]);if(is_wp_error($review))return $review;
        if(!$review['unchanged']||get_post_meta($tour,$slot,false)!==$rows)return new WP_Error('entrance_receipt_readback_changed');
        return array_replace($review,['saved'=>true]);
    }
    /** Exact native road transfer approval request/read-only verification; never writes a Tour Rate. */
    public static function roadReceiptReview(int $tour,int $tier,int $tourRate,string $departure,int $adults,int $bags,array $receipt,bool $request=false):array|WP_Error {
        if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||!current_user_can('edit_post',$tourRate)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('road_receipt_forbidden');
        $guard=MAD4B_Package_Stage_Rate_Guard_V1::class;
        if(!is_callable([$guard,'canonicalTour'])||!is_callable([$guard,'canonicalTier'])||$guard::canonicalTour($tour)!==$tour||$guard::canonicalTier($tier)!==$tier||!$guard::applies($tour)||$tier<1||!self::receiptDate($departure)||!in_array($adults,[1,2,3],true)||$bags<0||$bags>480||($request&&array_key_exists('commercial_approval',$receipt)))return new WP_Error('road_receipt_scope_invalid');
        $pre=MAD4B_Package_Commercial_Cost_Preflight_V1::class;$needs=MAD4B_Package_Transport_Needs_V2::class;
        if(!is_callable([$pre,'transportReference'])||!is_callable([$needs,'coverage'])||get_post_meta($tourRate,'related_program_term_id',true))return new WP_Error('road_receipt_provider_or_program_unqualified');
        $reference=$pre::transportReference($tour,$tier,$tourRate,['start_date'=>$departure,'adults'=>$adults,'children'=>0,'infants'=>0],$bags);
        $demand=$needs::inspect($tour,$tier,0,$departure);$coverage=$needs::coverage($demand,$reference);
        $stageKey=$receipt['stage_key']??null;
        if(!is_string($stageKey)||$stageKey==='')return new WP_Error('road_receipt_stage_missing');
        $lines=array_values(array_filter($reference['lines']??[],static fn($r)=>($r['stage_key']??null)===$stageKey));
        $inputs=array_values(array_filter($reference['selected_route_inputs']??[],static fn($r)=>($r['stage_key']??null)===$stageKey));
        $matches=array_values(array_filter($coverage['matches']??[],static fn($r)=>($r['stage_key']??null)===$stageKey));
        if(count($lines)!==1||count($inputs)!==1||count($matches)!==1)return new WP_Error('road_receipt_itinerary_match_required');
        $line=$lines[0];$input=$inputs[0];
        $rate=$line['transport_rate_id']??0;$source=$line['transportation_id']??0;$qty=$line['quantity_vehicles']??null;
        if(($line['fixed_route_provider']??null)!=='native_transport_rate'||($line['geographic_price_scope']??null)!=='exact'||!is_int($rate)||$rate<1||!current_user_can('edit_post',$rate)||!current_user_can('edit_post',$source)||!is_int($qty)||$qty<1||empty($input['route_line_id'])||empty($input['route_from_point'])||empty($input['route_to_point']))return new WP_Error('road_receipt_exact_dated_rate_required');
        $raw=get_post_meta($rate,'trans_cost_amount',true);
        if(!is_scalar($raw)||!preg_match('/^([0-9]{1,7})(?:\.([0-9]{1,2}))?$/D',(string)$raw,$m))return new WP_Error('road_receipt_unit_precision_invalid');
        $minor=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
        if($minor<1||$minor>intdiv(1000000000,$qty)||abs($minor/100-(float)$line['selected_unit_cost_egp'])>0.001||abs($minor*$qty/100-(float)$line['selected_line_cost_egp'])>0.001)return new WP_Error('road_receipt_cost_arithmetic_invalid');
        $supplier=MAD4B_Package_Company_Supplier_V1::resolve($tour,['lodging_kind'=>'road_transport','stage_key'=>$stageKey],['selected_transportation_id'=>$source,'supplier_cost_receipt'=>$receipt]);
        if(($receipt['rate_id']??null)!==$rate||!MAD4B_Package_Company_Supplier_V1::receiptIdentityMatches($receipt,$supplier))return new WP_Error('road_receipt_supplier_or_rate_mismatch');
        $ctx=['tour_id'=>$tour,'stage_key'=>$stageKey,'kind'=>'road_transport','currency'=>'EGP','service_date'=>$line['service_date'],'last_service_date'=>$line['service_date'],'adults'=>$adults,'children'=>0,'infants'=>0,'transportation_id'=>$source,'rate_id'=>$rate,'tour_rate_id'=>$tourRate,'vehicle'=>$line['vehicle'],'vehicle_count'=>$qty,'large_bags'=>$bags,'unit_cost_minor'=>$minor];
        foreach(['route_line_id','from_term_id','to_term_id','route_from_point','route_to_point'] as $f)$ctx[$f]=$input[$f]??null;
        $ctx['source_evidence_sha256']=hash('sha256',wp_json_encode([$tier,$departure,$demand['source_hash']??null,$matches[0],$input,$line,$supplier,$reference['receipt_sha256']??null]));
        $gate=MAD4B_Package_Cost_Receipt_Gate_V1::class;
        $validation=$gate::validate($receipt,$ctx);
        if($request){
            if($validation['blockers']!==['receipt_signed_authority_unverified'])return new WP_Error('road_receipt_source_unqualified','Original road receipt validation failed',['blockers'=>$validation['blockers']]);
            $envelope=$gate::unsignedApprovalEnvelope($receipt,$ctx);if(is_wp_error($envelope))return $envelope;
            return ['contract'=>'mad4b.commercial-receipt-signing-request.v1','envelope'=>$envelope,'saved'=>false,'receipt_verified'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
        }
        if(!$validation['qualified'])return new WP_Error('road_receipt_source_unqualified','Original road receipt validation failed',['blockers'=>$validation['blockers']]);
        return ['contract'=>'mad4b.road-receipt-review.v1','stage_key'=>$stageKey,'service_date'=>$ctx['service_date'],'currency'=>'EGP','unit_cost_minor'=>$minor,'quantity'=>$qty,'source_total_minor'=>$minor*$qty,'receipt_verified'=>true,'receipt_sha256'=>hash('sha256',wp_json_encode($receipt)),'source_evidence_sha256'=>$ctx['source_evidence_sha256'],'saved'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
    }
    private static function roadReceiptSlot(int $tour,int $tier,int $tourRate,string $departure,int $adults,int $bags,string $stage):string {
        return MAD4B_Transport_Package_Workflow_V1::RECEIPT_META_PREFIX.hash('sha256',wp_json_encode([$tour,$tier,$tourRate,$departure,$adults,$bags,$stage]));
    }
    private static function roadIntakePlan(int $tour,int $tier,int $tourRate,string $departure,int $adults,int $bags,array $receipt):array|WP_Error {
        $review=self::roadReceiptReview($tour,$tier,$tourRate,$departure,$adults,$bags,$receipt);
        if(is_wp_error($review))return $review;
        if(!isset($receipt['commercial_approval'])||!MAD4B_Package_Cost_Receipt_Gate_V1::commercialTrustStatus()['configured'])return new WP_Error('road_receipt_signed_authority_required');
        $slot=self::roadReceiptSlot($tour,$tier,$tourRate,$departure,$adults,$bags,$review['stage_key']);
        $previous=get_post_meta($tourRate,$slot,false);
        if(!is_array($previous)||count($previous)>1||($previous&&$previous!==[$receipt]))return new WP_Error('road_receipt_slot_conflict_requires_review');
        $preview=array_replace($review,['contract'=>'mad4b.road-receipt-intake-preview.v1','tour_id'=>$tour,'tier_id'=>$tier,'tour_rate_id'=>$tourRate,'departure'=>$departure,'adults'=>$adults,'large_bags'=>$bags,'unchanged'=>$previous===[$receipt],'slot_sha256'=>hash('sha256',wp_json_encode([$slot,$previous]))]);
        $preview['preview_sha256']=hash('sha256',wp_json_encode($preview));
        return ['preview'=>$preview,'slot'=>$slot,'previous'=>$previous];
    }
    public static function roadReceiptIntakePreview(int $tour,int $tier,int $tourRate,string $departure,int $adults,int $bags,array $receipt):array|WP_Error {
        $plan=self::roadIntakePlan($tour,$tier,$tourRate,$departure,$adults,$bags,$receipt);return is_wp_error($plan)?$plan:$plan['preview'];
    }
    public static function roadReceiptIntakeApply(int $tour,int $tier,int $tourRate,string $departure,int $adults,int $bags,array $receipt,string $expected):array|WP_Error {
        if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||!current_user_can('edit_post',$tourRate)||get_post_type($tourRate)!=='tour-rates')return new WP_Error('road_receipt_intake_forbidden');
        // Coordinate with the original transportation assignment writer.
        $lock='mad4b_transport_package_lock_'.$tourRate;
        if(!add_option($lock,'receipt_intake','',false))return new WP_Error('road_receipt_intake_busy');
        try{
            $plan=self::roadIntakePlan($tour,$tier,$tourRate,$departure,$adults,$bags,$receipt);if(is_wp_error($plan))return $plan;
            $preview=$plan['preview'];$slot=$plan['slot'];
            if(!hash_equals($expected,$preview['preview_sha256'])||get_post_meta($tourRate,$slot,false)!==$plan['previous'])return new WP_Error('road_receipt_intake_preview_changed');
            if(!$preview['unchanged']){
                if(!add_post_meta($tourRate,$slot,wp_slash($receipt),true)||get_post_meta($tourRate,$slot,false)!==[$receipt])return new WP_Error('road_receipt_intake_readback_failed');
            }
            return array_replace($preview,['status'=>$preview['unchanged']?'unchanged':'receipt_recorded','saved'=>true,'commercially_approved'=>false,'checkout_ready'=>false]);
        }finally{delete_option($lock);}
    }
    public static function verifiedRoadReceiptReadback(int $tour,int $tier,int $tourRate,string $departure,int $adults,int $bags,string $stage):array|WP_Error {
        if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||!current_user_can('edit_post',$tourRate)||get_post_type($tourRate)!=='tour-rates'||!class_exists('MAD4B_Transport_Package_Workflow_V1',false))return new WP_Error('road_receipt_readback_forbidden');
        $slot=self::roadReceiptSlot($tour,$tier,$tourRate,$departure,$adults,$bags,$stage);
        $rows=get_post_meta($tourRate,$slot,false);
        if(count($rows)!==1||!is_array($rows[0])||($rows[0]['stage_key']??null)!==$stage)return new WP_Error('road_receipt_missing_or_ambiguous');
        $review=self::roadReceiptIntakePreview($tour,$tier,$tourRate,$departure,$adults,$bags,$rows[0]);
        if(is_wp_error($review))return $review;
        if(!$review['unchanged']||get_post_meta($tourRate,$slot,false)!==$rows)return new WP_Error('road_receipt_readback_changed');
        return array_replace($review,['saved'=>true]);
    }
    /** Reuse native intake verification for an already persisted receipt, without issuing or writing. */
    public static function verifiedReceiptReadback(int $tour,int $tier,string $departure,string $stageKey,array $receipt):array|WP_Error {
        if($tier<1)return new WP_Error('stay_receipt_tier_required');
        $review=self::receiptIntakePreview($tour,$tier,$departure,$stageKey,$receipt);
        if(is_wp_error($review))return $review;
        if(($review['unchanged']??false)!==true||($review['receipt_verified']??false)!==true)return new WP_Error('stay_receipt_not_persisted');
        return ['receipt_verified'=>true,'stage_key'=>$stageKey,'service_date'=>$review['service_date'],'cohort'=>$review['cohort'],'currency'=>$receipt['currency'],'basis'=>$receipt['basis'],'unit_cost_minor'=>$receipt['cost_minor'],'receipt_sha256'=>$review['receipt_sha256'],'verification_sha256'=>$review['verification_sha256'],'commercially_approved'=>false,'checkout_ready'=>false];
    }
    public static function inspect(int $tour,string $date,string $currency='EGP',
        int $adults=2,int $children=0,int $infants=0,int $tier=0):array|WP_Error {
        if(!current_user_can('commerce_manage_pricing')||
            !current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour))
            return new WP_Error('package_admission_forbidden');
        if(get_post_type($tour)!=='tours-and-activities' ||
            get_post_status($tour)!=='publish')
            return new WP_Error('package_admission_tour_invalid');
        if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$m) ||
            !checkdate((int)$m[2],(int)$m[3],(int)$m[1]))
            return new WP_Error('package_admission_date_invalid');
        if(!in_array($currency,['EGP','USD','EUR','GBP'],true) ||
            $adults<1||$adults>30||$children<0||$children>30||$infants<0||$infants>20)
            return new WP_Error('package_admission_dimensions_invalid');
        $blockers=[];$report=[];
        $add=static function(string $code)use(&$blockers):void{$blockers[$code]=$code;};

        $links=get_post_meta($tour,self::LINK_META,true);
        $plan=get_post_meta($tour,'_mad4b_package_accommodation_source_plan_v1',true);
        $stages=self::sourceStages($tour,$plan,$links);$roomStages=[];
        if(is_wp_error($stages)){$add($stages->get_error_code());$stages=[];}
        if(is_array($links)&&($links['checkout_ready']??false)!==false){$add('stay_link_checkout_state_unexpected');$stages=[];}
        $cohortCounts=['single'=>0,'double'=>0,'triple'=>0];
        foreach(array_slice($stages,0,40) as $stage) {
            if(!is_array($stage))continue;
            $kind=(string)($stage['lodging_kind']??'');
            $price=(string)($stage['price_status']??'');
            $bookable=(array)($stage['bookable_unit_ids']??[]);
            // Lodging, sailing and sleeper seats require different native identities.
            $hasSelection=match($kind) {
                'hotel','resort'=>(int)($stage['selected_property_id']??0)>0,
                'cruise'=>(int)($stage['selected_vessel_id']??0)>0 &&
                    !empty($stage['cruise_program']) && !empty($stage['sailing_date']),
                'sleeper_train'=>(int)($stage['selected_train_id']??0)>0,
                default=>false,
            };
            $startDay=(int)($stage['source_day_start']??0);
            $nights=(int)($stage['nights']??0);
            $dateObj=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
            $stageDate=$dateObj&&$startDay>0?$dateObj->modify('+'.($startDay-1).' days'):null;
            $lastDate=$stageDate&&$nights>0?$stageDate->modify('+'.($nights-1).' days'):null;
            foreach(['single'=>1,'double'=>2,'triple'=>3] as $cohort=>$count)if(!is_wp_error(self::occupancyReceipt($stage,$count,0,0,$stageDate?$stageDate->format('Y-m-d'):'')))$cohortCounts[$cohort]++;
            $receipt=self::occupancyReceipt($stage,$adults,$children,$infants,$stageDate?$stageDate->format('Y-m-d'):'');
            if(is_wp_error($receipt)){$add($receipt->get_error_code());$receipt=null;}
            // The original supplier resolver must see the exact selected receipt's rate, not another cohort's rate.
            $stage['supplier_cost_receipt']=$receipt;
            $supplier=class_exists('MAD4B_Package_Company_Supplier_V1',false)
                ?MAD4B_Package_Company_Supplier_V1::resolve($tour,$stage,$stage)
                :['identity_resolved'=>false,'supplier_mode'=>'unresolved',
                   'identity_issue'=>'supplier_identity_provider_unavailable'];
            if(empty($supplier['identity_resolved']))$add('stage_supplier_identity_unresolved');
            $context=[
                'tour_id'=>$tour,'stage_key'=>(string)($stage['stage_key']??''),
                'kind'=>$kind,'currency'=>$currency,
                'service_date'=>$stageDate?$stageDate->format('Y-m-d'):'',
                'last_service_date'=>$lastDate?$lastDate->format('Y-m-d'):'',
                'adults'=>$adults,'children'=>$children,'infants'=>$infants,
                'property_id'=>(int)($stage['selected_property_id']??0),
                'unit_ids'=>$bookable,
                'vessel_id'=>(int)($stage['selected_vessel_id']??0),
                'cabin_unit_id'=>(int)($stage['selected_cabin_unit_id']??0),
                'cruise_program'=>$stage['cruise_program']??null,
                'train_id'=>(int)($stage['selected_train_id']??0),
                'train_number'=>(string)($stage['selected_train_number']??''),
            ];
            if($kind==='sleeper_train'){
                $segment=class_exists('MAD4B_Package_Stage_Sourcing_V1',false)
                    ?MAD4B_Package_Stage_Sourcing_V1::stageTrainSegment($tour,$stage)
                    :null;
                if(is_array($segment)){
                    $context['boarding_station_id']=(int)$segment['boarding_station_id'];
                    $context['arrival_station_id']=(int)$segment['arrival_station_id'];
                }
                // Standard is the class default, not a mandatory Unit/Cabin CPT assignment.
                $context['cabin_class']=(string)($stage['selected_train_cabin_class']??'')?:'Standard';
            }
            $verification=class_exists('MAD4B_Package_Cost_Receipt_Gate_V1',false)
                ?MAD4B_Package_Cost_Receipt_Gate_V1::validate($receipt,$context)
                :['qualified'=>false,'blockers'=>['cost_receipt_validator_missing']];
            $nativeReadback=null;
            // A scoped signed receipt must use the same full context as the original intake.
            // Do not compare its source currency to the display currency or imply FX approval.
            if(is_array($receipt)&&isset($receipt['commercial_approval'])){
                $nativeReadback=self::verifiedReceiptReadback($tour,$tier,$date,(string)($stage['stage_key']??''),$receipt);
                if(is_wp_error($nativeReadback)){
                    $details=$nativeReadback->get_error_data();
                    $verification=['qualified'=>false,'blockers'=>array_values(array_unique(array_merge([$nativeReadback->get_error_code()],is_array($details)?(array)($details['blockers']??[]):[])))];
                    $nativeReadback=null;
                }else{
                    $verification=['qualified'=>true,'blockers'=>[]];
                    // The native assignment already verified the exact sailing or rail sector.
                    $hasSelection=true;
                }
            }
            $supplierMatches=class_exists('MAD4B_Package_Company_Supplier_V1',false)
                && MAD4B_Package_Company_Supplier_V1::receiptIdentityMatches($receipt,$supplier);
            $approved=$hasSelection && ($verification['qualified']??false)===true
                && $supplierMatches;
            if(is_array($receipt) && !$supplierMatches)
                $add('stage_supplier_receipt_identity_mismatch');
            // A bookable selection and a value are never supplier proof by
            // themselves. Every stage also needs a live cost provider check.
            if(!$hasSelection)$add('stay_pricing_component_not_selected');
            if(!$approved)$add('stay_supplier_cost_receipt_missing');
            if(is_array($receipt))foreach((array)($verification['blockers']??[]) as $reason)
                $add('cost_receipt:'.$reason);
            $roomStages[]=[
                'stage_key'=>sanitize_key((string)($stage['stage_key']??'')),
                'kind'=>sanitize_key($kind),
                'nights'=>max(0,(int)($stage['nights']??0)),
                'price_status'=>$price,
                'bookable_unit_selection_present'=>count($bookable)>0 ||
                    (int)($stage['selected_cabin_unit_id']??0)>0,
                'pricing_component_identity_present'=>$hasSelection,
                'unit_selection_required'=>false,
                'supplier_cost_receipt_present'=>$approved,
                'supplier_cost_receipt_recorded'=>is_array($receipt),
                'supplier_resolution'=>$supplier,
                'supplier_receipt_identity_matches'=>$supplierMatches,
                'supplier_cost_receipt_qualified'=>$approved,
                'receipt_blockers'=>$verification['blockers']??['validator_missing'],
                'native_receipt_readback'=>$nativeReadback,
                'service_date'=>$context['service_date'],
                'last_service_date'=>$context['last_service_date'],
                'commercial_stage_approved'=>false,
            ];
        }
        $report['accommodation']=[
            'source'=>self::LINK_META,'binding_count'=>count($roomStages),
            'supplier_fallback_policy'=>'self_if_no_explicit_external_assignment',
            'stages'=>$roomStages,'source_is_editorial'=>true,
            'occupancy_receipt_presence'=>['expected_stages'=>count($stages),'recorded_by_cohort'=>$cohortCounts,'authority_verified_for_all_cohorts'=>false],
            'cost_qualified'=>false,
        ];

        $transport=class_exists('MAD4B_Transport_Self_Pricing_Controls_V1',false)
            ?MAD4B_Transport_Self_Pricing_Controls_V1::current():[];
        $role=$transport['price_role']??'';
        $source=class_exists('MAD4B_Transport_Self_Pricing_Controls_V1',false)
            ?MAD4B_Transport_Self_Pricing_Controls_V1::source():[];
        $component=null;
        if($role!=='self_cost')$add('transport_supplier_cost_role_missing');
        if(!$source)$add('transport_original_source_missing');
        // Original PDF vehicle_rates_unverified values and transportations
        // start_price are NOT certified tour route supplier cost evidence.
        $add('transport_route_cost_unapproved');
        $report['transportation']=[
            'source'=>'mad4b_transport_self_pricing_controls_v1',
            'source_role'=>$role,
            'currency'=>$transport['currency']??'',
            'original_pdf_source_present'=>(bool)$source,
            'approved_route_component_id'=>$component,
            'cost_qualified'=>false,
        ];

        $guide=class_exists('MAD4B_Guide_Service_Composition_V1',false)
            ?MAD4B_Guide_Service_Composition_V1::guide($tour,'english')
            :new WP_Error('guide_component_runtime_missing');
        $guideReady=self::guideEvidenceReady($guide);
        if(!$guideReady)$add(is_wp_error($guide)?
            'guide:'.$guide->get_error_code():'guide_cost_source_not_certified');
        $report['guide']=[
            'source'=>'mad4b-guide-service-composition-v1',
            'status'=>is_wp_error($guide)?$guide->get_error_code():
                ($guideReady?'internal_cost_verified':'source_not_ready'),
            'cost_qualified'=>$guideReady,
            'source_cost_egp'=>$guideReady?(float)$guide['cost']:null,
            'source_cost_fingerprint'=>$guideReady?(string)$guide['cost_fingerprint']:null,
            // No proof yet that this guide is excluded from saved retail price.
            'included_in_customer_price'=>null,
            'rate_inclusion_status'=>'unverified_tour_rate_evidence',
            'not_added_to_retail_price'=>true,
            'not_price_authority'=>true,
        ];

        $extra=class_exists('MAD4B_Extra_Readonly_Quote_Runtime_V1',false)
            ?MAD4B_Extra_Readonly_Quote_Runtime_V1::status():[];
        if(($extra['rate_eligibility_verified']??false)!==true)
            $add('extra_supplier_rate_not_certified');
        // Quote handlers are selling-price preview; not an extras COST proof.
        $report['extras']=[
            'source'=>'mad4b.extra-readonly-quote-runtime.v1',
            'runtime_status'=>$extra['status']??'not_loaded',
            'supplier_cost_authority'=>false,'cost_qualified'=>false,
        ];
        if($children>0||$infants>0)
            $add('child_infant_component_costs_not_certified');
        if($currency!=='EGP')$add('certified_fx_receipt_missing');
        $add('company_margin_tax_source_unapproved');
        $providers=['supplier_receipt_verifier_registered'=>has_filter('mad4b/package-cost-receipt/verify-authority')!==false,'approved_price_provider_registered'=>has_filter('mad4b/package_rate_generator/approved_price')!==false];
        if(!$providers['supplier_receipt_verifier_registered'])$add('supplier_receipt_authority_provider_missing');
        if(!$providers['approved_price_provider_registered'])$add('approved_price_composition_provider_missing');

        return [
            'contract'=>self::CONTRACT,
            'tour_id'=>$tour,'date'=>$date,'currency'=>$currency,
            'occupancy'=>['adults'=>$adults,'children'=>$children,'infants'=>$infants],
            'components'=>$report,'blockers'=>array_values($blockers),'provider_discovery'=>$providers,
            'source_state'=>'native_sources_reviewed_not_cost_qualified',
            'total_cost_minor'=>null,
            'rate_generation_ready'=>false,'checkout_ready'=>false,
            'customer_price_changed'=>false,
            'source_receipt_needed'=>true,
            'supplier_cost_provider_reverification_required'=>true,
        ];
    }
}
add_action('wp_ajax_'.MAD4B_Package_Supplier_Admission_V1::AJAX,
    [MAD4B_Package_Supplier_Admission_V1::class,'ajax']);
add_action('admin_enqueue_scripts',
    [MAD4B_Package_Supplier_Admission_V1::class,'enqueue'],80);
