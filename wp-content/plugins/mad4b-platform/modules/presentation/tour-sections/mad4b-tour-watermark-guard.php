<?php
/**
 * Plugin Name: MAD4B Tour Watermark Evidence Guard
 * Description: Evidence-based detection and reversible omission of suspected competitor-watermarked tour images, leaving original media unchanged.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

final class MAD4B_Tour_Watermark_Guard_V1 {
    const CONTRACT = 'mad4b.tour-watermark-evidence.v1';
    // SHA-256 of observed watermarked photos, not of a site's URLs.
    private const CONFIRMED_SHA = [
        '57944f3c7c02879dc63988221c2cb785388ab4e97eda4ba195865e9106e67667',
    ];
    private static array $memo = [];
    public static function inspect(int $id):array {
        if(isset(self::$memo[$id]))return self::$memo[$id];
        $result=['contract'=>self::CONTRACT,'attachment_id'=>$id,'status'=>'unknown',
                 'public_eligible'=>true,'evidence'=>[], 'review_required'=>false];
        if($id<1 || get_post_type($id)!=='attachment' || !wp_attachment_is_image($id))
            return self::$memo[$id]=array_merge($result,['status'=>'not_image','public_eligible'=>false]);
        $file=(string)get_attached_file($id);
        $name=mb_strtolower(basename($file).' '.get_the_title($id).' '.
             (string)get_post_meta($id,'_wp_attachment_image_alt',true),'UTF-8');
        $review=(array)get_post_meta($id,'_mad4b_watermark_visual_review_v1',true);
        // An editor can clear an ambiguous visual candidate by binding the
        // decision to exact file bytes. This never overrides confirmed
        // watermark evidence or grants usage rights.
        if(($review['status']??'')==='clean_verified'
           && !empty($review['reviewer'])&&!empty($review['at'])
           && preg_match('/^[a-f0-9]{64}$/D',(string)($review['sha256']??''))
           && $file && is_file($file)){
            $actual=hash_file('sha256',$file);
            $proof_now=(array)get_option('mad4b_watermark_visual_evidence_v1',[]);
            if(hash_equals((string)$review['sha256'],$actual)
               && !isset($proof_now['by_sha256'][$actual])
               && !in_array($actual,self::CONFIRMED_SHA,true))
               return self::$memo[$id]=array_merge($result,[
                   'status'=>'clean_verified','public_eligible'=>true,
                   'review_required'=>false,
                   'evidence'=>['manual_visual_clearance_sha256_bound'],
                   'human_rights_approved'=>false
               ]);
        }
        // Read ONLY the already-processed metadata. No image decode, similarity
        // search, SHA hashing, cron scheduling or writes during HTML rendering.
        $fingerprint=(array)get_post_meta($id,'_mad4b_watermark_fingerprint_v1',true);
        $fp_verdict=(array)($fingerprint['verdict']??[]);
        $fp_status=(string)($fp_verdict['status']??'');
        if($fp_status==='pending_scan'){
            $policy=(string)get_option('mad4b_public_watermark_filter_mode','review');
            return self::$memo[$id]=array_merge($result,[
                'status'=>'suspected','public_eligible'=>$policy!=='strict',
                'review_required'=>true,'evidence'=>['new_image_async_visual_scan_pending']
            ]);
        }
        if(in_array($fp_status,['confirmed_byte_duplicate','similarity_review',
                                'new_external_visual_review_pending'],true)){
            $file_unchanged=$file&&is_file($file)
                &&(int)($fingerprint['file_mtime']??0)===(int)@filemtime($file)
                &&(int)($fingerprint['file_size']??0)===(int)@filesize($file);
            if($file_unchanged){
                if($fp_status==='confirmed_byte_duplicate'){
                    $proof=(array)get_option('mad4b_watermark_visual_evidence_v1',[]);
                    $known=(string)($fingerprint['file_sha256']??'');
                    if(($proof['by_sha256'][$known]['status']??'')==='visually_confirmed')
                        return self::$memo[$id]=array_merge($result,[
                            'status'=>'confirmed','public_eligible'=>false,
                            'review_required'=>true,
                            'evidence'=>['async_exact_byte_sha256_match'],
                            'human_rights_approved'=>false
                        ]);
                }
                if(in_array($fp_status,['similarity_review',
                   'new_external_visual_review_pending'],true)){
                    $policy=(string)get_option('mad4b_public_watermark_filter_mode','review');
                    $is_similar=$fp_status==='similarity_review';
                    return self::$memo[$id]=array_merge($result,[
                        'status'=>'suspected',
                        'public_eligible'=>$policy!=='strict','review_required'=>true,
                        'evidence'=>[$is_similar?'async_perceptual_match_requires_visual_review':
                           'new_external_photo_visual_review_pending'],
                        'candidate'=>(array)($fp_verdict['candidate']??[]),
                        'human_rights_approved'=>false,
                        'watermark_confirmed'=>false
                    ]);
                }
            }else{
                // A replaced file must never inherit a clearance/verdict.
                // With strict tour-gallery policy fail closed pending a new async scan.
                $policy=(string)get_option('mad4b_public_watermark_filter_mode','review');
                return self::$memo[$id]=array_merge($result,[
                    'status'=>'suspected','public_eligible'=>$policy!=='strict',
                    'review_required'=>true,
                    'evidence'=>['fingerprint_stale_replaced_file_review_required']
                ]);
            }
        }
        // Exact-byte visual evidence, reviewed from contact sheets, is
        // distinct from legal clearance and human editorial review.
        // This is site-local, audit-backed, and invalid if a file changes.
        $proof=(array)get_option('mad4b_watermark_visual_evidence_v1',[]);
        $verified_id_sha=(string)($proof['by_attachment_id'][(string)$id]??'');
        $known_id=preg_match('/^[a-f0-9]{64}$/D',$verified_id_sha)===1;
        // A single physical image can have multiple WordPress attachment IDs
        // (WPML media duplicates). Check the signed-by-content fingerprint
        // for every marked clone, not just its first attachment ID.
        $filename_hint=str_contains($name,'branded_')
            || str_contains($name,'watermark') || str_contains($name,'dona tours')
            || str_contains($name,'dona-tours');
        if(($known_id||$filename_hint) && $file && is_file($file)){
            $actual=hash_file('sha256',$file);
            $row=$proof['by_sha256'][$actual]??[];
            if((!$known_id||hash_equals($verified_id_sha,$actual))
               && is_array($row) && ($row['status']??'')==='visually_confirmed')
                return self::$memo[$id]=array_merge($result,[
                    'status'=>'confirmed','public_eligible'=>false,
                    'review_required'=>true,'evidence'=>['direct_visual_contact_sheet',
                    'immutable_sha256_match'],'visible_brand'=>sanitize_text_field((string)($row['brand']??'')),
                    'human_rights_approved'=>false]);
            if($known_id&&!hash_equals($verified_id_sha,$actual)){
                $result['evidence'][]='visual_evidence_invalidated_file_changed';
                $result['review_required']=true;
            }
        }
        // The manual review must also be tied to immutable bytes: editing
        // an image cannot inherit clearance or a stale confirmed verdict.
        if(($review['status']??'')==='confirmed'
           && !empty($review['reviewer']) && !empty($review['at'])
           && preg_match('/^[a-f0-9]{64}$/D',(string)($review['sha256']??''))
           && $file && is_file($file)
           && hash_equals((string)$review['sha256'],hash_file('sha256',$file)))
            return self::$memo[$id]=array_merge($result,['status'=>'confirmed','public_eligible'=>false,
                'review_required'=>true,'evidence'=>['hash_bound_manual_visual_review']]);
        // Filename is an editorial warning, NOT visual proof of a logo.
        // For public tour galleries we prefer omitting suspect imported assets
        // over displaying a competitor brand on a customer's journey.
        if(preg_match('/(?:^|[\/_.\s-])branded[_-]|(?:^|[\/_.\s-])watermark(?:ed)?(?:[_.\s-]|$)/iu',$name))
            $result['evidence'][]='filename_branding_hint';
        if(preg_match('/\bdona[\s_-]*tours\b/iu',$name))
            $result['evidence'][]='third_party_supplier_name_in_media';
        $result['review_required']=count($result['evidence'])>0;
        if($file && is_file($file) && $result['review_required']){
            $sha=hash_file('sha256',$file);
            if(in_array($sha,self::CONFIRMED_SHA,true)){
                $result['evidence'][]='visual_reference_confirmed_sha256';
                $result['status']='confirmed';
            }
        }
        if($result['status']!=='confirmed' && $result['review_required'])
            $result['status']='suspected';
        // Explicit visual clearance is tied to the immutable file bytes.
        // A later replacement invalidates the clearance automatically.
        // Never allow a clearance to override a screenshot-confirmed hash.
        if(($review['status']??'')==='clean_verified'
           && !empty($review['reviewer'])&&!empty($review['at'])
           && preg_match('/^[a-f0-9]{64}$/D',(string)($review['sha256']??''))
           && $file && is_file($file)){
            $actual=hash_file('sha256',$file);
            if(hash_equals((string)$review['sha256'],$actual)
               && !in_array($actual,self::CONFIRMED_SHA,true)){
                return self::$memo[$id]=array_merge($result,[
                   'status'=>'clean_verified','public_eligible'=>true,
                   'review_required'=>false,'evidence'=>['visual_clearance_bound_to_sha256']
                ]);
            }
        }
        // Do not use ambiguous filenames as a reason to delete files.
        // Opt-in policy blocks them only in the public story/UAEL gallery
        // until editors can verify the image is free of watermarks.
        $policy=(string)get_option('mad4b_public_watermark_filter_mode','review');
        $result['public_eligible']=!($result['status']==='confirmed'
            || ($result['status']==='suspected' && $policy==='strict'));
        return self::$memo[$id]=$result;
    }
    public static function approved_for_public(int $id):bool{
        return !empty(self::inspect($id)['public_eligible']);
    }
}
