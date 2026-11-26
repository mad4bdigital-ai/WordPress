<?php
declare(strict_types=1);
namespace Commerce\Composition;

/** Operator-only read projection of the existing unpriced Request Registry.
 * No new form, payment route, booking store, matching or inventory mutation.
 */
final class RequestSharingProjection
{
    public static function read(int $requestId):array|\WP_Error {
        $request=RequestReview::read($requestId);
        if(is_wp_error($request))return $request;
        if(($request['review_state']??null)==='rejected'||
            count($request['sources']??[])!==1)
            return new \WP_Error('sharing_request_inactive_or_ambiguous');
        $s=$request['sources'][0];
        $fid=$s['form_id'];$sid=$s['submission_id'];
        $verified=SubmissionProvenance::verify($sid,$fid);
        if(is_wp_error($verified))return $verified;
        $ctx=RequestAdvancePayments::submissionContext($fid,$sid);
        if(is_wp_error($ctx))return $ctx;
        if($ctx['source_id']!==$s['source_id']||!is_array($ctx['intent']??null))
            return new \WP_Error('sharing_request_source_unverified');
        if(!class_exists('Commerce_Operations_Intake_Source_Bridge'))
            return new \WP_Error('sharing_request_field_provider_missing');
        $counts=\Commerce_Operations_Intake_Source_Bridge::verified_mapping($fid);
        if(is_wp_error($counts))return $counts;
        $rate=$ctx['rate_id'];
        $mapping=get_post_meta($rate,'_commerce_shared_accommodation_fields_v1',true);
        if(!function_exists('BookingExperience\tour_stay_rate_plan'))
            return new \WP_Error('sharing_request_stage_provider_missing');
        $plan=\BookingExperience\tour_stay_rate_plan($rate);
        if(is_wp_error($plan))return $plan;
        global $wpdb;
        $raw=$wpdb->get_var($wpdb->prepare(
            "SELECT form_fields FROM {$wpdb->prefix}fluentform_forms WHERE id=%d AND status='published' LIMIT 1",$fid));
        $schema=is_string($raw)?json_decode($raw,true):null;
        $check=self::validateFormFields($mapping,$schema);
        if(is_wp_error($check))return $check;
        $receipt=self::savedChoice($rate,$fid,$ctx['data']);
        if(is_wp_error($receipt))return $receipt;
        if(is_array($receipt)){
            $current=self::captureChoice($rate,$fid,$ctx['data']);
            if(!$current||$current['mapping_digest']!==$receipt['mapping_digest']||
               $current['choice_digest']!==$receipt['choice_digest']||
               $current['classification']!==$receipt['classification'])
                return new \WP_Error('sharing_request_captured_choice_changed');
        }
        $q=self::project($ctx,$fid,$mapping,$counts,$plan);
        if(is_wp_error($q))return $q;
        return $q+['request_id'=>$requestId,'source_form_id'=>$fid,'source_submission_id'=>$sid,
            'request_review_revision'=>$request['revision'],'source_registry_read'=>true,'captured_choice_integrity_verified'=>is_array($receipt)];
    }
    /** Shared choices are inquiry-only until member-level commercial authority exists.
     * An explicit configured form must not default to private when its choice is missing.
     */
    private static function currentChoiceBlocker(int $rate,int $fid,array $data):?string {
        if($rate<1)return null;
        $mapping=get_post_meta($rate,'_commerce_shared_accommodation_fields_v1',true);
        if($mapping===''||$mapping===null)return null;
        if(!is_array($mapping)||($mapping['schema']??null)!==1||($mapping['form_id']??null)!==$fid||
           !is_array($mapping['fields']??null))
            return 'advance_sharing_mapping_unverified';
        $fields=$mapping['fields'];
        $names=['mode','consent','stage','rate','target_occupancy'];
        if(count($fields)!==count($names)||array_diff($names,array_keys($fields)))
            return 'advance_sharing_mapping_unverified';
        foreach($fields as $name)if(!is_string($name)||!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,119}$/D',$name))
            return 'advance_sharing_mapping_unverified';
        if(count(array_unique($fields))!==count($fields))return 'advance_sharing_mapping_unverified';
        $mode=$data[$fields['mode']]??null;$consent=$data[$fields['consent']]??null;
        if($mode==='shared'||$consent==='shared_opt_in')return 'advance_shared_accommodation_review_required';
        if(!in_array($mode,['private','same_booking'],true)||
            !in_array($consent,[null,'','no','private_only'],true))
            return 'advance_sharing_choice_unverified';
        // A private selection with populated shared-specific fields is ambiguous.
        foreach(['stage','rate','target_occupancy'] as $key)
            if(!in_array($data[$fields[$key]]??null,[null,'',0,'0'],true))
                return 'advance_sharing_choice_unverified';
        return null;
    }
    /** Capture only a bounded digest of the mapped answers; no contact data. */
    public static function captureChoice(int $rate,int $fid,array $data):?array {
        if($rate<1)return null;
        $mapping=get_post_meta($rate,'_commerce_shared_accommodation_fields_v1',true);
        if($mapping===''||$mapping===null)return null;
        $block=self::currentChoiceBlocker($rate,$fid,$data);
        $fields=is_array($mapping)?($mapping['fields']??null):null;
        $values=[];
        if(is_array($fields))foreach(['mode','consent','stage','rate','target_occupancy'] as $key){
            $name=$fields[$key]??null;
            $v=is_string($name)?($data[$name]??null):null;
            $values[$key]=is_scalar($v)&&strlen((string)$v)<=120?$v:($v===null?null:'invalid');
        }
        return ['schema'=>1,'form_id'=>$fid,'rate_id'=>$rate,
            'mapping_digest'=>hash('sha256',wp_json_encode($mapping)),
            'choice_digest'=>hash('sha256',wp_json_encode($values)),
            'classification'=>$block??'private_or_same_booking_declared',
            'consent_verified'=>false,'captured_utc'=>gmdate('c')];
    }
    /** Keyed roster fingerprint inside the existing source seal. Names stay in
     * the original submission, never copied to order metadata or a second store. */
    public static function rosterReceipt(int $fid,int $tour,int $rate,array $normalized):?array {
        $rows=$normalized['traveler_details']??null;$counts=$normalized['counts']??null;
        if(($normalized['source_form_id']??null)!==$fid||
            ($normalized['traveler_details_opt_in']??false)!==true||
            !is_array($counts)||!is_int($counts['adults']??null)||$counts['adults']<1||$counts['adults']>50||
            ($counts['children']??null)!==0||($counts['infants']??null)!==0||
            !is_array($rows)||!array_is_list($rows)||count($rows)!==$counts['adults']||
            ($normalized['dates']['flexible']??null)!==false)return null;
        foreach($rows as $r)if(!is_array($r)||!is_string($r['name']??null)||$r['name']==='')return null;
        return ['schema'=>1,'count'=>count($rows),'digest'=>hash_hmac('sha256',
            wp_json_encode(['sharing-roster-v1',$fid,$tour,$rate,$normalized['dates'],$counts,$rows]),wp_salt('secure_auth')),
            'identity_verified'=>false];
    }
    /** Issue random booking-local identifiers once, at native insertion.
     * Neither names nor browser-provided IDs determine the identifier.
     * A receipt is not proof of identity or a grant to move or charge anyone.
     */
    public static function issueRosterReceipt(int $fid,int $tour,int $rate,array $normalized):?array {
        $base=self::rosterReceipt($fid,$tour,$rate,$normalized);
        if($base===null)return null;
        $ids=[];
        try{
            for($i=0;$i<$base['count'];$i++)$ids[]=bin2hex(random_bytes(16));
        }catch(\Throwable $e){return null;}
        if(count(array_unique($ids))!==count($ids))return null;
        return ['schema'=>2,'count'=>$base['count'],'digest'=>$base['digest'],
            'member_ids'=>$ids,'identity_verified'=>false];
    }
    /** Revalidate a stored v1 or v2 receipt without issuing new identifiers. */
    public static function verifyRosterReceipt(int $fid,int $tour,int $rate,array $normalized,array $receipt):?array {
        $base=self::rosterReceipt($fid,$tour,$rate,$normalized);
        if($base===null)return null;
        if(($receipt['schema']??null)===1)return $receipt===$base?['member_ids'=>[],'persistent'=>false]:null;
        if(($receipt['schema']??null)!==2||count($receipt)!==5||
            ($receipt['count']??null)!==$base['count']||($receipt['identity_verified']??null)!==false||
            !is_string($receipt['digest']??null)||!hash_equals($base['digest'],$receipt['digest']))return null;
        $ids=$receipt['member_ids']??null;
        if(!is_array($ids)||!array_is_list($ids)||count($ids)!==$base['count'])return null;
        foreach($ids as $id)if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))return null;
        if(count(array_unique($ids))!==count($ids))return null;
        return ['member_ids'=>$ids,'persistent'=>true];
    }
    public static function savedChoice(int $rate,int $fid,array $data):array|\WP_Error|null {
        $raw=$data['_shared_tour_booking_intent_v2']??null;
        if(!is_array($raw)||!array_key_exists('sharing_choice_receipt',$raw))return null;
        $intent=RequestAdvancePayments::verifySavedIntent($data,$fid);
        $receipt=$intent['sharing_choice_receipt']??null;
        if(!is_array($receipt)||($receipt['schema']??null)!==1||
            ($receipt['form_id']??null)!==$fid||($receipt['rate_id']??null)!==$rate||
            ($intent['rate_id']??null)!==$rate||($receipt['consent_verified']??null)!==false||
            !is_string($receipt['classification']??null)||
            !is_string($receipt['mapping_digest']??null)||!is_string($receipt['choice_digest']??null))
            return new \WP_Error('advance_sharing_evidence_invalid');
        return $receipt;
    }
    public static function paymentBlocker(int $rate,int $fid,array $data):?string {
        $saved=self::savedChoice($rate,$fid,$data);
        if(is_wp_error($saved))return $saved->get_error_code();
        if(is_array($saved)){
            // A signed shared/review classification is never erased by current mapping changes.
            if($saved['classification']!=='private_or_same_booking_declared')
                return 'advance_shared_accommodation_review_required';
            $current=self::captureChoice($rate,$fid,$data);
            if(!$current||$current['mapping_digest']!==$saved['mapping_digest']||
               $current['choice_digest']!==$saved['choice_digest']||
               $current['classification']!==$saved['classification'])
                return 'advance_sharing_evidence_changed';
        }
        return self::currentChoiceBlocker($rate,$fid,$data);
    }
    public static function validateFormFields($mapping,$schema):true|\WP_Error {
        if(!is_array($mapping)||!is_array($mapping['fields']??null)||
            !is_array($schema)||!is_array($schema['fields']??null))return new \WP_Error('sharing_request_form_schema_unavailable');
        $types=[];
        $walk=static function($rows)use(&$walk,&$types){
            foreach((array)$rows as $node){
                if(!is_array($node))continue;
                $name=$node['attributes']['name']??null;$element=$node['element']??null;
                if(is_string($name)&&is_string($element))$types[$name]=isset($types[$name])?'ambiguous':$element;
                foreach(['fields','columns'] as $child)if(isset($node[$child]))$walk($node[$child]);
            }
        };
        $walk($schema['fields']);
        foreach(['mode','consent','stage','rate','target_occupancy'] as $key){
            $name=$mapping['fields'][$key]??null;
            if(!is_string($name)||!in_array($types[$name]??null,['input_radio','select','input_number'],true)||
               (in_array($key,['mode','consent','stage'],true)&&$types[$name]==='input_number'))
                return new \WP_Error('sharing_request_form_field_changed');
        }
        return true;
    }
    /** Pure projection of already retrieved source context. Not proof of its provenance. */
    public static function project(array $ctx,int $fid,$mapping,array $counts,array $plan):array|\WP_Error {
        $i=$ctx['intent']??null;$data=$ctx['data']??null;
        $tour=$ctx['source_id']??null;$rate=$ctx['rate_id']??null;
        if(!is_int($tour)||$tour<1||!is_int($rate)||$rate<1||!is_array($i)||!is_array($data)||
            ($i['tour_id']??null)!==$tour||($i['rate_id']??null)!==$rate||
            ($i['source_form_id']??null)!==$fid||($i['checkout_ready']??null)!==false||
            ($i['accommodation_applicable']??null)!==true)
            return new \WP_Error('sharing_request_context_invalid');
        if(!is_array($mapping)||($mapping['schema']??null)!==1||($mapping['form_id']??null)!==$fid||
            !is_array($mapping['fields']??null)||array_diff(array_keys($mapping),['schema','form_id','fields']))
            return new \WP_Error('sharing_request_mapping_missing');
        $fields=$mapping['fields'];$names=['mode','consent','stage','rate','target_occupancy'];
        if(count($fields)!==count($names)||array_diff($names,array_keys($fields)))
            return new \WP_Error('sharing_request_mapping_invalid');
        $used=[];
        foreach($names as $k){
            $field=$fields[$k];if(!is_string($field)||!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,119}$/D',$field)||isset($used[$field]))
                return new \WP_Error('sharing_request_mapping_invalid');
            $used[$field]=true;
        }
        if(($data[$fields['mode']]??null)!=='shared'||($data[$fields['consent']]??null)!=='shared_opt_in')
            return new \WP_Error('sharing_request_not_opted_in');
        $int=static function($v,int $min,int $max):?int {
            if((!is_int($v)&&!is_string($v))||!preg_match('/^(0|[1-9][0-9]*)$/D',(string)$v))return null;
            $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
            return $n===false?null:$n;
        };
        $party=[];
        foreach(['adults','children','infants'] as $k){
            $field=$counts[$k]??null;
            if(!is_string($field)||isset($used[$field]))return new \WP_Error('sharing_request_party_mapping_invalid');
            $used[$field]=true;
            $party[$k]=$int($data[$field]??null,$k==='adults'?1:0,50);
            if($party[$k]===null)return new \WP_Error('sharing_request_party_invalid');
        }
        if($party['children']||$party['infants'])return new \WP_Error('sharing_request_adult_only');
        $day=$i['travel_date']??null;
        $date=is_string($day)?\DateTimeImmutable::createFromFormat('!Y-m-d',$day,new \DateTimeZone('UTC')):false;
        if(!$date||$date->format('Y-m-d')!==$day||
            ($plan['tour_id']??null)!==$tour||($plan['rate_id']??null)!==$rate||
            ($plan['mode']??null)!=='multi_stage'||!is_array($plan['stages']??null))
            return new \WP_Error('sharing_request_stage_plan_invalid');
        $key=$data[$fields['stage']]??null;
        if(!is_string($key)||!preg_match('/^[a-z0-9_-]{2,45}$/D',$key))return new \WP_Error('sharing_request_stage_invalid');
        $matches=array_values(array_filter($plan['stages'],static fn($s)=>is_array($s)&&($s['key']??null)===$key));
        if(count($matches)!==1||($matches[0]['traveler_group']??null)!=='all')
            return new \WP_Error('sharing_request_stage_unlinked_or_split_party');
        $stage=$matches[0];$offset=$stage['day_offset']??null;$nights=$stage['nights']??null;
        if(!is_int($offset)||$offset<0||$offset>365||!is_int($nights)||$nights<1||$nights>90||
            !is_array($stage['properties']??null))return new \WP_Error('sharing_request_stage_dates_invalid');
        $unitRate=$int($data[$fields['rate']]??null,1,PHP_INT_MAX);
        $target=$int($data[$fields['target_occupancy']]??null,2,50);
        if(!$unitRate||!$target||!function_exists('abk_accommodation_sharing_preview'))
            return new \WP_Error('sharing_request_offer_or_provider_missing');
        $q=\abk_accommodation_sharing_preview(['rate_id'=>$unitRate,
            'checkin'=>$date->modify('+'.$offset.' days')->format('Y-m-d'),
            'checkout'=>$date->modify('+'.($offset+$nights).' days')->format('Y-m-d'),
            'adults'=>$party['adults'],'children'=>0,'infants'=>0,
            'sharing'=>['mode'=>'shared','consent'=>true,'target_occupancy'=>$target]]);
        if(is_wp_error($q))return $q;
        if(!in_array($q['property_id'],$stage['properties'],true))
            return new \WP_Error('sharing_request_property_not_in_stage');
        // No customer answers or identifying information returned.
        return ['contract'=>'commerce.request-sharing.projection.v1','tour_id'=>$tour,'tour_rate_id'=>$rate,
            'departure_date'=>$day,'stage_key'=>$key,'preview'=>$q,
            'source_fields_digest'=>hash('sha256',wp_json_encode([$fields,$party,$key,$unitRate,$target,$day])),
            'saved_choice_declared'=>true,'consent_verified'=>false,'adult_identity_verified'=>false,
            'matching_verified'=>false,'checkout_authority'=>false,'cart_authority'=>false,
            'commercially_approved'=>false,'projection_only'=>true];
    }
}
