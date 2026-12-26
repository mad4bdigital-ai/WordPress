<?php
/**
 * Plugin Name: MAD4B Watermark Risk Catalog
 * Description: Bounded, site-local editorial review queue for suspicious branded media. No image editing, copying, or deleting.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Watermark_Risk_Catalog_V1 {
 const KEY='mad4b_watermark_risk_catalog_v1';
 const CONTRACT='mad4b.media-watermark-risk.v1';
 public static function scan(int $limit=500):array {
    global $wpdb;
    $limit=max(1,min(1500,$limit));
    // Filename/title/alt heuristics provide candidates, never a claim that
    // every visible watermark has been detected.
    $rows=$wpdb->get_results($wpdb->prepare(
      "SELECT p.ID,pm.meta_value file,p.post_title
       FROM {$wpdb->posts} p
       JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key=%s
       WHERE p.post_type=%s AND p.post_mime_type LIKE %s AND
       (LOWER(pm.meta_value) LIKE %s OR LOWER(pm.meta_value) LIKE %s
        OR LOWER(pm.meta_value) LIKE %s OR LOWER(p.post_title) LIKE %s
        OR EXISTS(SELECT 1 FROM {$wpdb->postmeta} a WHERE a.post_id=p.ID
          AND a.meta_key=%s AND (LOWER(a.meta_value) LIKE %s OR LOWER(a.meta_value) LIKE %s)))
       ORDER BY p.ID ASC LIMIT %d",
      '_wp_attached_file','attachment','image/%',
      '%branded_%','%watermark%','%dona%','%branded_%',
      '_wp_attachment_image_alt','%dona tours%','%watermark%',
      $limit+1
    ),ARRAY_A);
    if(!is_array($rows)||$wpdb->last_error){
        return ['contract'=>self::CONTRACT,'ok'=>false,'error'=>'media_catalog_query_failed',
                'prior_record_kept'=>true];
    }
    // A media file can carry a visible photographer/competitor watermark
    // without any filename hint. Include the evidence-backed attachment
    // IDs in the same editorial queue, not only metadata keyword matches.
    $proof=(array)get_option('mad4b_watermark_visual_evidence_v1',[]);
    $proof_ids=array_values(array_unique(array_filter(array_map('absint',
        array_keys((array)($proof['by_attachment_id']??[]))))));
    if($proof_ids){
        $placeholders=implode(',',array_fill(0,count($proof_ids),'%d'));
        $query=$wpdb->prepare(
          "SELECT p.ID, pm.meta_value file,p.post_title
             FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm
               ON pm.post_id=p.ID AND pm.meta_key=%s
            WHERE p.post_type=%s AND p.ID IN ($placeholders)",
          ...array_merge(['_wp_attached_file','attachment'],$proof_ids));
        $additional=$wpdb->get_results($query,ARRAY_A);
        if(!is_array($additional)||$wpdb->last_error)
            return ['contract'=>self::CONTRACT,'ok'=>false,
                'error'=>'visual_evidence_catalog_query_failed',
                'prior_record_kept'=>true];
        $seen_ids=array_fill_keys(array_map('intval',array_column($rows,'ID')),true);
        foreach($additional as $item){
            $id=(int)($item['ID']??0);
            if($id && !isset($seen_ids[$id])){$rows[]=$item;$seen_ids[$id]=true;}
        }
        usort($rows,static fn($a,$b)=>(int)$a['ID']<=>(int)$b['ID']);
    }
    // Re-encoded images may have neutral filenames, yet match reviewed
    // watermark assets perceptually. Bring asynchronous review candidates
    // into the same bounded content-readiness/Media Library ledger.
    $near=$wpdb->get_results($wpdb->prepare(
        "SELECT p.ID, files.meta_value file,p.post_title
         FROM {$wpdb->posts} p
         JOIN {$wpdb->postmeta} fp ON fp.post_id=p.ID AND fp.meta_key=%s
         JOIN {$wpdb->postmeta} files ON files.post_id=p.ID AND files.meta_key=%s
         WHERE p.post_type=%s AND p.post_mime_type LIKE %s
         AND (fp.meta_value LIKE %s OR fp.meta_value LIKE %s OR fp.meta_value LIKE %s)
         ORDER BY p.ID DESC LIMIT %d",
         '_mad4b_watermark_fingerprint_v1','_wp_attached_file','attachment',
         'image/%','%similarity_review%','%confirmed_byte_duplicate%',
         '%new_external_visual_review_pending%',$limit+1
    ),ARRAY_A);
    if(!is_array($near)||$wpdb->last_error)
        return ['contract'=>self::CONTRACT,'ok'=>false,
            'error'=>'visual_fingerprint_catalog_query_failed',
            'prior_record_kept'=>true];
    $existing=array_fill_keys(array_map('intval',array_column($rows,'ID')),true);
    foreach($near as $candidate){
        $id=(int)$candidate['ID'];
        if($id>0&&!isset($existing[$id])){$rows[]=$candidate;$existing[$id]=true;}
    }
    usort($rows,static fn($a,$b)=>(int)$a['ID']<=>(int)$b['ID']);
    $complete=count($rows)<=$limit;
    if(!$complete)$rows=array_slice($rows,0,$limit);
    $items=[];$statuses=[];$unique=[];
    foreach($rows as $row){
        $id=(int)$row['ID'];
        if(!class_exists('MAD4B_Tour_Watermark_Guard_V1',false))continue;
        $verdict=MAD4B_Tour_Watermark_Guard_V1::inspect($id);
        if(!($verdict['review_required']??false))continue;
        $path=(string)($row['file']??'');
        $statuses[$verdict['status']]=($statuses[$verdict['status']]??0)+1;
        $unique[$path]=true;
        $items[]=[
          'attachment_id'=>$id,'title'=>mb_substr(wp_strip_all_tags((string)$row['post_title']),0,130),
          'relative_file'=>$path,'status'=>$verdict['status'],
          'public_eligible'=>$verdict['public_eligible'],
          'evidence'=>$verdict['evidence'],
          'review_required'=>true,'human_visual_review_complete'=>false,
          'auto_delete_authorized'=>false
        ];
    }
    $state=['contract'=>self::CONTRACT,'ok'=>true,'scanned_at_utc'=>gmdate('c'),
       'complete'=>$complete,'attachment_records'=>count($items),
       'unique_physical_file_paths'=>count($unique),'statuses'=>$statuses,
       'items'=>$items,
       'detection_scope'=>'filename_title_alt_verified_hash_and_manual_review',
       'visual_watermarks_without_metadata_may_be_missed'=>true,
       'note'=>'Review suspected assets visually and confirm media rights; no source media was deleted'];
    update_option(self::KEY,$state,false);
    return $state;
 }
 public static function cli($args,$assoc):void {
    $mode=(string)($args[0]??'status');
    if($mode==='scan'){
        $data=self::scan((int)($assoc['limit']??500));
        WP_CLI::line(wp_json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
        return;
    }
    if($mode==='status'){
        WP_CLI::line(wp_json_encode(get_option(self::KEY,[]),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
        return;
    }
    WP_CLI::error('Usage: wp mad4b watermark scan [--limit=500] | status');
 }
 public static function scheduled():void {
    $last=(array)get_option(self::KEY,[]);
    $previous=strtotime((string)($last['scanned_at_utc']??''))?:0;
    if(time()-$previous<6*HOUR_IN_SECONDS)return;
    self::scan(500);
 }
 public static function notice():void {
    if(!current_user_can('upload_files'))return;
    global $pagenow;
    $page=isset($_GET['page'])&&is_scalar($_GET['page'])?sanitize_key((string)$_GET['page']):'';
    if($pagenow!=='upload.php'&&$page!=='mad4b-content-readiness-alerts')return;
    $state=(array)get_option(self::KEY,[]);
    $n=(int)($state['unique_physical_file_paths']??0);
    if($n<1)return;
    echo '<div class="notice notice-warning"><p>';
    printf(esc_html__('MAD4B Media Review: %d distinct photo files are flagged for third-party branding / possible watermarks. Suspected is not confirmed; no original media was deleted.','mad4b'),$n);
    echo '</p></div>';
 }
}
if(defined('WP_CLI')&&WP_CLI) WP_CLI::add_command('mad4b watermark',[MAD4B_Watermark_Risk_Catalog_V1::class,'cli']);
add_action('mad4b_tour_photo_quality_scan',[MAD4B_Watermark_Risk_Catalog_V1::class,'scheduled'],85);
add_action('admin_notices',[MAD4B_Watermark_Risk_Catalog_V1::class,'notice'],37);
