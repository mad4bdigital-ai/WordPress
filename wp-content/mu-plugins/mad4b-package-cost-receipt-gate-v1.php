<?php
/**
 * Plugin Name: MAD4B Package Cost Receipt Gate
 * Version: 1.0.0
 * Description: Fail-closed source cost admission (date, currency, occupancy, availability, identity, authority).
 * This plugin NEVER creates, signs or approves supplier receipts.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Package_Cost_Receipt_Gate_V1', false)) {
final class MAD4B_Package_Cost_Receipt_Gate_V1 {
    public const CONTRACT = 'mad4b.supplier-cost-receipt.v1';
    private const CURRENCIES = ['EGP','USD','EUR','GBP'];
    private const KIND_BASIS = [
        'hotel'=>['per_room_night','per_person_night'],
        'resort'=>['per_room_night','per_person_night'],
        'cruise'=>['per_cabin_night','per_person_night'],
        'sleeper_train'=>['per_cabin_trip','per_person_trip'],
        'road_transport'=>['per_vehicle'],
        'entrance_admission'=>['per_person','per_group'],
        'daily_service'=>['per_person','per_group','per_day','per_item'],
        'guide_service'=>['per_trip'],
    ];
    /** Native board taxonomy uses descriptive slugs; receipt contract uses commercial codes. */
    public static function boardCode($slug):?string {
        if(!is_string($slug))return null;
        $codes=['room-only'=>'RO','bed-breakfast'=>'BB','half-board'=>'HB','full-board'=>'FB','all-inclusive'=>'AI',
            'ro'=>'RO','bb'=>'BB','hb'=>'HB','fb'=>'FB','ai'=>'AI','sai'=>'SAI'];
        return $codes[$slug]??null;
    }
    public static function validate($receipt, array $context):array {
        $errors=[];
        $fail=static function(string $code)use(&$errors):void { $errors[$code]=$code; };
        if (!is_array($receipt)) return ['qualified'=>false,'blockers'=>['receipt_missing'],'contract'=>self::CONTRACT];
        if (($receipt['contract']??null)!==self::CONTRACT || ($receipt['status']??null)!=='approved') $fail('receipt_not_approved');
        $kind=(string)($context['kind']??'');
        if (!isset(self::KIND_BASIS[$kind]) || ($receipt['kind']??'')!==$kind ||
            !in_array($receipt['basis']??'',self::KIND_BASIS[$kind]??[],true)) $fail('receipt_kind_or_basis_invalid');
        $tour=(int)($context['tour_id']??0);
        $key=(string)($context['stage_key']??'');
        if ($tour<=0 || $key==='' ||
            (int)($receipt['tour_id']??0)!==$tour || ($receipt['stage_key']??'')!==$key) $fail('receipt_wrong_tour_or_stage');
        $currency=(string)($context['currency']??'');
        if (!in_array($currency,self::CURRENCIES,true) ||
            ($receipt['currency']??'')!==$currency) $fail('receipt_currency_mismatch_or_unverified_fx');
        $amount=$receipt['cost_minor']??null;
        if (!is_int($amount) || $amount<1 || $amount>1000000000 || ($receipt['amount_role']??'')!=='supplier_cost_not_retail')
            $fail('receipt_cost_amount_not_verified');
        // A Self operator is permitted only with real documentary cost, never a guessed fallback.
        $mode=(string)($receipt['supplier_mode']??'');
        if (!in_array($mode,['self','external'],true) || !is_string($receipt['supplier_ref']??null) ||
            trim((string)$receipt['supplier_ref'])==='') $fail('receipt_supplier_identity_missing');
        if ($mode==='self' && ($receipt['cost_method']??'')!=='documented_actual')
            $fail('self_supplier_actual_cost_document_missing');
        if (($receipt['cost_method']??'')==='estimate' || ($receipt['source_is_estimate']??true)!==false)
            $fail('receipt_estimate_not_admissible');
        $sha=(string)($receipt['source_document_sha256']??'');
        if (!preg_match('/^[a-f0-9]{64}$/D',$sha) ||
            !is_string($receipt['source_document_ref']??null) ||
            trim((string)$receipt['source_document_ref'])==='' ||
            !in_array($receipt['source_document_kind']??'',['contract','supplier_invoice','actual_cost_record'],true))
            $fail('receipt_document_evidence_missing');
        $date=self::date((string)($context['service_date']??''));
        $last=self::date((string)($context['last_service_date']??''));
        $from=self::date((string)($receipt['valid_from']??''));
        $until=self::date((string)($receipt['valid_to']??''));
        if (!$date||!$last||!$from||!$until ||
            $last<$date || $from>$date || $until<$last)
            $fail('receipt_service_date_not_covered');
        $qty=['adults','children','infants'];
        $pax=$receipt['occupancy']??null;
        if (!is_array($pax)) $fail('receipt_occupancy_missing');
        else foreach($qty as $field) {
            if (!isset($pax[$field])||!is_int($pax[$field]) ||
                $pax[$field] !== (int)($context[$field]??-1))
                $fail('receipt_occupancy_mismatch');
        }
        $unitId=(int)($receipt['unit_id']??0);
        if ($kind==='hotel'||$kind==='resort') {
            $map=function_exists('abk_entity_map')?abk_entity_map():null;
            if(is_wp_error($map))$fail('receipt_native_entity_map_invalid');
            $propertyType=is_array($map)?$map['property_post_type']:'properties';
            $unitType=is_array($map)?$map['unit_post_type']:'units';
            if ((int)($receipt['property_id']??0)<1 ||
                (int)($receipt['property_id']??0)!==(int)($context['property_id']??0) ||
                get_post_type((int)($receipt['property_id']??0))!==$propertyType ||
                ($unitId>0&&(get_post_type($unitId)!==$unitType||
                !in_array($unitId,array_map('intval',(array)($context['unit_ids']??[])),true))))
                $fail('receipt_room_property_unit_mismatch');
            if (!in_array($receipt['meal_plan']??null,['BB','HB','FB','AI','SAI','RO'],true))
                $fail('receipt_meal_plan_missing');
            // A valid signature is not permission to reinterpret the original rate's meal plan.
            if(isset($receipt['commercial_approval'])&&array_key_exists('rate_board_term_id',$context)){
                $board=get_term((int)$context['rate_board_term_id'],'board-type');
                $code=$board instanceof WP_Term?self::boardCode($board->slug):null;
                if($code===null||$code!==($receipt['meal_plan']??null))$fail('receipt_native_board_mismatch');
            }
        } elseif ($kind==='cruise') {
            if ((int)($receipt['vessel_id']??0)<1 ||
                (int)($receipt['vessel_id']??0)!==(int)($context['vessel_id']??0) ||
                ((int)($receipt['cabin_unit_id']??0)>0 && (
                    (int)($receipt['cabin_unit_id']??0)!==(int)($context['cabin_unit_id']??0)||
                    get_post_type((int)$receipt['cabin_unit_id'])!=='units')) ||
                get_post_type((int)($receipt['vessel_id']??0))!=='properties' ||
                empty($context['cruise_program']) ||
                ($receipt['cruise_program']??null)!==$context['cruise_program'] ||
                ($receipt['sailing_date']??null)!==$context['service_date'])
                $fail('receipt_cruise_program_cabin_or_departure_missing');
        } elseif ($kind==='guide_service') {
            foreach(['guide_language_id','guide_count','nationality','service_dates','native_cost_fingerprint'] as $field)
                if(!isset($context[$field])||($receipt[$field]??null)!==$context[$field])$fail('receipt_guide_scope_mismatch');
            if($mode!=='self'||($receipt['cost_minor']??null)!==($context['unit_cost_minor']??null))$fail('receipt_guide_internal_cost_mismatch');
            if(($receipt['availability']['quantity_unit']??null)!=='guide'||($receipt['availability']['service_dates']??null)!==($context['service_dates']??null)||!is_int($receipt['availability']['available_quantity']??null)||$receipt['availability']['available_quantity']<($context['guide_count']??PHP_INT_MAX))$fail('receipt_guide_full_schedule_availability_unverified');
        } elseif ($kind==='daily_service') {
            foreach(['source_id','source_kind','source_type','source_identity','mapping_key','day_key','service_date','basis','quantity','nationality'] as $field)
                if(!isset($context[$field])||($receipt[$field]??null)!==$context[$field])$fail('receipt_daily_service_scope_mismatch');
            if(($receipt['cost_minor']??null)!==($context['unit_cost_minor']??null)||get_post_status((int)($context['source_id']??0))!=='publish')$fail('receipt_daily_service_cost_mismatch');
            if(($receipt['availability']['quantity_unit']??null)!==($context['quantity_unit']??null)||!is_int($receipt['availability']['available_quantity']??null)||$receipt['availability']['available_quantity']<($context['quantity']??PHP_INT_MAX))$fail('receipt_daily_service_stock_unverified');
        } elseif ($kind==='entrance_admission') {
            foreach(['source_id','source_kind','day_key','fee_key','nationality','visitor_category','market_scope','basis','service_date','quantity'] as $field)
                if(!isset($context[$field])||($receipt[$field]??null)!==$context[$field])$fail('receipt_entrance_scope_mismatch');
            if(($receipt['cost_minor']??null)!==($context['unit_cost_minor']??null)||get_post_status((int)($context['source_id']??0))!=='publish')$fail('receipt_entrance_dated_cost_mismatch');
            if(($receipt['availability']['quantity_unit']??null)!==($context['basis']==='per_group'?'group':'person')||!is_int($receipt['availability']['available_quantity']??null)||$receipt['availability']['available_quantity']<($context['quantity']??PHP_INT_MAX))$fail('receipt_entrance_availability_unverified');
        } elseif ($kind==='road_transport') {
            foreach(['transportation_id','rate_id','tour_rate_id','route_line_id','vehicle','from_term_id','to_term_id','route_from_point','route_to_point','vehicle_count','large_bags'] as $field)
                if(!isset($context[$field])||($receipt[$field]??null)!==$context[$field])$fail('receipt_road_route_or_party_mismatch');
            if(($receipt['service_date']??null)!==$context['service_date']||get_post_type((int)($context['transportation_id']??0))!=='transportations'||get_post_type((int)($context['rate_id']??0))!=='transport-rates'||($receipt['cost_minor']??null)!==($context['unit_cost_minor']??null))$fail('receipt_road_dated_cost_mismatch');
            if(($receipt['availability']['quantity_unit']??null)!=='vehicle'||!is_int($receipt['availability']['available_quantity']??null)||$receipt['availability']['available_quantity']<($context['vehicle_count']??PHP_INT_MAX))$fail('receipt_road_vehicle_stock_unverified');
        } elseif ($kind==='sleeper_train') {
            $train=(int)($receipt['train_id']??0);
            if ($train<1 || $train!==(int)($context['train_id']??0) ||
                !in_array((string)($receipt['cabin_class']??''),['Standard','Elite'],true) ||
                ($receipt['cabin_class']??'')!==($context['cabin_class']??'') ||
                ($receipt['service_date']??null)!==$context['service_date'])
                $fail('receipt_train_or_cabin_mismatch');
            if (get_post_type($train)!=='transportations' ||
                (string)get_post_meta($train,'trans_train_number',true)!==(string)($context['train_number']??''))
                $fail('receipt_train_identity_invalid');
            // The booked leg must match the original stage itinerary and its
            // native, source-owned proposal. A train's first station is NOT
            // necessarily the passenger's boarding station (e.g. 87 from Luxor).
            $boarding=(int)($receipt['boarding_station_id']??0);
            $arrival=(int)($receipt['arrival_station_id']??0);
            if ($boarding<=0 || $arrival<=0 ||
                $boarding===$arrival ||
                $boarding!==(int)($context['boarding_station_id']??0) ||
                $arrival!==(int)($context['arrival_station_id']??0))
                $fail('receipt_train_stage_segment_unverified');
            $fromStops=[];$toStops=[];
            foreach((array)get_post_meta($train,'trans_train_stops',true) as $stop){
                if(!is_array($stop))continue;
                $id=(int)($stop['station_id']??0);
                $order=$stop['sort_num']??null;
                $time=(string)($stop['time']??'');
                if($id<1 || !is_numeric($order) || (int)$order<1 ||
                   !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time) ||
                   get_post_type($id)!=='stations' || get_post_status($id)!=='publish')
                    continue;
                $entry=['order'=>(int)$order,'time'=>$time];
                if($id===$boarding)$fromStops[]=$entry;
                if($id===$arrival)$toStops[]=$entry;
            }
            if(count($fromStops)!==1 || count($toStops)!==1 ||
               ($fromStops[0]['order']??PHP_INT_MAX)>=($toStops[0]['order']??0))
                $fail('receipt_train_stop_order_invalid');
            if(count($fromStops)!==1 || count($toStops)!==1 ||
               ($receipt['departure_time']??'')!==($fromStops[0]['time']??null) ||
               ($receipt['arrival_time']??'')!==($toStops[0]['time']??null))
                $fail('receipt_train_timetable_invalid');
        }
        $stock=$receipt['availability']??null;
        $now=time();
        if (!is_array($stock) || ($stock['status']??'')!=='confirmed' ||
            ($stock['service_date']??'')!==($context['service_date']??'') ||
            !is_int($stock['available_quantity']??null) || $stock['available_quantity']<1 ||
            !is_string($stock['source_ref']??null) || trim($stock['source_ref'])==='' ||
            !is_string($stock['checked_at']??null) || !is_string($stock['expires_at']??null) ||
            !($checked=strtotime($stock['checked_at'])) ||
            !($expires=strtotime($stock['expires_at'])) ||
            $checked>$now+300 || $checked<$now-172800 || $expires<=$now)
            $fail('receipt_availability_not_verified_or_expired');
        // Approval identity does not imply cryptographic authority. The Original trust provider
        // must explicitly verify a signed, tenant-scoped approval; default is DENY.
        if (!isset($receipt['approval_ref']) || !is_string($receipt['approval_ref']) ||
            trim($receipt['approval_ref'])==='') $fail('receipt_approval_reference_missing');
        if (($context['requires_generic_cost_source_evidence']??false)===true
            && (!class_exists('MAD4B_Cost_Source_Qualification_V1',false)
                || !MAD4B_Cost_Source_Qualification_V1::verifyCommercialReceiptBinding($receipt,$context)))
            $fail('receipt_generic_cost_evidence_binding_invalid');
        $trusted=apply_filters('mad4b/package-cost-receipt/verify-authority',false,$receipt,$context);
        if ($trusted!==true) $fail('receipt_signed_authority_unverified');
        return ['qualified'=>!$errors,'blockers'=>array_values($errors),'contract'=>self::CONTRACT];
    }
    public const APPROVAL_CONTRACT='mad4b.commercial-supplier-receipt-approval.v1';
    /** Only explicit, site-local commercial trust configuration; never use Host/Broker keys. */
    private static function commercialTrust():?array {
        if(!defined('MAD4B_COMMERCIAL_RECEIPT_TRUST_V1')||!function_exists('sodium_crypto_sign_verify_detached'))return null;
        $t=constant('MAD4B_COMMERCIAL_RECEIPT_TRUST_V1');
        if(!is_array($t)||($t['contract']??null)!=='mad4b.commercial-receipt-trust.v1'||($t['tenant']??null)!==home_url('/')||!is_string($t['key_id']??null)||!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$t['key_id'])||!is_string($t['public_key_b64']??null))return null;
        $key=base64_decode($t['public_key_b64'],true);if(!is_string($key)||strlen($key)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES)return null;
        return ['tenant'=>$t['tenant'],'key_id'=>$t['key_id'],'key'=>$key];
    }
    public static function commercialTrustStatus():array {
        $t=self::commercialTrust();return ['contract'=>self::APPROVAL_CONTRACT,'configured'=>$t!==null,'key_id'=>$t['key_id']??null,'signing_supported'=>false];
    }
    private static function canonical($value) {
        if(is_array($value)){if(!array_is_list($value))ksort($value,SORT_STRING);foreach($value as &$v)$v=self::canonical($v);unset($v);return $value;}
        if(is_string($value)||is_int($value)||is_bool($value)||$value===null)return $value;
        throw new InvalidArgumentException('commercial_receipt_noncanonical_value');
    }
    private static function digest($value):?string {
        try{$raw=wp_json_encode(self::canonical($value),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);return is_string($raw)?hash('sha256',$raw):null;}catch(InvalidArgumentException $e){return null;}
    }
    /** Exact signed receipt + live native source context. No private key in WordPress. */
    public static function approvalMessage(array $receipt,array $context,array $proof):?string {
        $keys=array_keys($proof);sort($keys,SORT_STRING);$required=['contract','context_sha256','expires_epoch','issued_epoch','key_id','receipt_sha256','tenant'];sort($required,SORT_STRING);
        if($keys!==$required||($proof['contract']??null)!==self::APPROVAL_CONTRACT||!is_string($proof['tenant']??null)||!is_string($proof['key_id']??null)||!is_int($proof['issued_epoch']??null)||!is_int($proof['expires_epoch']??null)||!is_string($proof['receipt_sha256']??null)||!is_string($proof['context_sha256']??null))return null;
        if(!is_string($context['source_evidence_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$context['source_evidence_sha256']))return null;
        unset($receipt['commercial_approval']);$rd=self::digest($receipt);$cd=self::digest($context);
        if($rd===null||$cd===null||!hash_equals($rd,$proof['receipt_sha256'])||!hash_equals($cd,$proof['context_sha256']))return null;
        $raw=wp_json_encode(self::canonical($proof),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);return is_string($raw)?self::APPROVAL_CONTRACT."\n".$raw:null;
    }
    /** Unsigned material for a configured commercial signer. This never grants authority. */
    public static function unsignedApprovalEnvelope(array $receipt,array $context):array|WP_Error {
        $t=self::commercialTrust();if(!$t)return new WP_Error('commercial_receipt_trust_not_configured');
        if(array_key_exists('commercial_approval',$receipt))return new WP_Error('commercial_receipt_already_has_approval');
        $now=time();$stockExpiry=strtotime((string)($receipt['availability']['expires_at']??''));
        if(!$stockExpiry||$stockExpiry<=$now)return new WP_Error('commercial_receipt_stock_expired');
        $proof=['contract'=>self::APPROVAL_CONTRACT,'tenant'=>$t['tenant'],'key_id'=>$t['key_id'],'issued_epoch'=>$now,'expires_epoch'=>min($now+600,$stockExpiry),'receipt_sha256'=>self::digest($receipt),'context_sha256'=>self::digest($context)];
        $msg=self::approvalMessage($receipt,$context,$proof);if($msg===null)return new WP_Error('commercial_receipt_context_invalid');
        return ['proof'=>$proof,'message'=>$msg,'message_sha256'=>hash('sha256',$msg),'receipt'=>$receipt,'context'=>$context,'signed'=>false,'commercially_approved'=>false];
    }
    /** Separate evidence subject, same configured commercial verifier. No synthetic stock receipt. */
    public static function unsignedCoverageEnvelope(array $statement,array $context):array|WP_Error {
        $t=self::commercialTrust();if(!$t)return new WP_Error('commercial_receipt_trust_not_configured');
        if(!in_array([($statement['contract']??null),($context['kind']??null)],[['mad4b.package-coverage-review.v1','package_coverage'],['mad4b.package-fx-review.v1','package_fx'],['mad4b.package-scoped-price-review.v1','package_scoped_price']],true)||array_key_exists('commercial_approval',$statement))return new WP_Error('commercial_coverage_subject_invalid');
        $now=time();
        $proof=['contract'=>self::APPROVAL_CONTRACT,'tenant'=>$t['tenant'],'key_id'=>$t['key_id'],'issued_epoch'=>$now,'expires_epoch'=>$now+600,'receipt_sha256'=>self::digest($statement),'context_sha256'=>self::digest($context)];
        $msg=self::approvalMessage($statement,$context,$proof);if($msg===null)return new WP_Error('commercial_receipt_context_invalid');
        return ['proof'=>$proof,'message'=>$msg,'message_sha256'=>hash('sha256',$msg),'statement'=>$statement,'context'=>$context,'signed'=>false,'commercially_approved'=>false];
    }
    public static function verifyCommercialApproval($trusted,$receipt,array $context):bool {
        $t=self::commercialTrust();if(!$t||!is_array($receipt)||!is_array($receipt['commercial_approval']??null))return false;
        $p=$receipt['commercial_approval'];$sig=$p['signature_b64']??null;unset($p['signature_b64']);
        if(!is_string($sig)||($p['tenant']??null)!==$t['tenant']||($p['key_id']??null)!==$t['key_id']||!is_int($p['issued_epoch']??null)||!is_int($p['expires_epoch']??null))return false;
        $now=time();if($p['issued_epoch']>$now+60||$p['expires_epoch']<=$now||$p['expires_epoch']<=$p['issued_epoch']||$p['expires_epoch']>$p['issued_epoch']+172800)return false;
        $signature=base64_decode($sig,true);if(!is_string($signature)||strlen($signature)!==SODIUM_CRYPTO_SIGN_BYTES)return false;
        $msg=self::approvalMessage($receipt,$context,$p);return is_string($msg)&&sodium_crypto_sign_verify_detached($signature,$msg,$t['key']);
    }
    public static function registerCommercialVerifier():void {
        if(self::commercialTrust()!==null)add_filter('mad4b/package-cost-receipt/verify-authority',[self::class,'verifyCommercialApproval'],100,3);
    }
    private static function date(string $date):?string {
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))return null;
        $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
        return $parsed && $parsed->format('Y-m-d')===$date?$date:null;
    }
}
add_action('init',[MAD4B_Package_Cost_Receipt_Gate_V1::class,'registerCommercialVerifier'],1);
}
