<?php
/**
 * Plugin Name: MAD4B Watermark Visual Fingerprint Intake
 * Description: Async fingerprint and review candidate discovery for newly uploaded/changed local media; no sync image transforms or automated rights decisions.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Watermark_Visual_Fingerprint_V1 {
    const HOOK = 'mad4b_watermark_fingerprint_attachment_v1';
    const REF_KEY = 'mad4b_watermark_visual_fingerprint_refs_v1';
    const META = '_mad4b_watermark_fingerprint_v1';
    const CURSOR = 'mad4b_watermark_fingerprint_backfill_cursor_v1';
    const CRON = 'mad4b_watermark_fingerprint_hourly_v1';
    private static array $memo = [];
    public static function features():array {
        return ['contract'=>'mad4b.media.visual-fingerprint.v1','auto_delete'=>false,
            'auto_license'=>false,'automatic_visual_proof'=>false,
            'similarity_requires_editorial_review'=>true,'per_event_max'=>1,
            'hourly_backfill_limit'=>8];
    }
    private static function local_file(int $id):string{
        if($id<1||get_post_type($id)!=='attachment'||!wp_attachment_is_image($id))return '';
        $file=(string)get_attached_file($id);
        $dirs=wp_get_upload_dir();
        $root=realpath((string)($dirs['basedir']??''));
        $real=$file!==''?realpath($file):false;
        if(!$root||!$real||!str_starts_with($real,$root.DIRECTORY_SEPARATOR)
           ||!is_file($real)||!is_readable($real))return '';
        $bytes=filesize($real);
        if(!$bytes||$bytes>15728640)return '';
        $dim=@getimagesize($real);
        if(!is_array($dim)||empty($dim[0])||empty($dim[1])||
           $dim[0]>9000||$dim[1]>9000||$dim[0]*$dim[1]>26000000)return '';
        return $real;
    }
    private static function bitmap(\Imagick $im,int $w,int $h):array{
        $copy=clone $im;
        $copy->setImageColorspace(\Imagick::COLORSPACE_GRAY);
        $copy->resizeImage($w,$h,\Imagick::FILTER_TRIANGLE,1,false);
        $px=$copy->exportImagePixels(0,0,$w,$h,'I',\Imagick::PIXEL_CHAR);
        $copy->clear();
        return is_array($px)?array_map('intval',$px):[];
    }
    public static function fingerprint_file(string $file):array {
        if(!class_exists('\Imagick',false) && !class_exists('\Imagick'))return ['status'=>'imagick_unavailable'];
        try{
            $im=new \Imagick();
            $im->readImage($file.'[0]');
            $w=$im->getImageWidth();$h=$im->getImageHeight();
            if(!$w||!$h||$w*$h>26000000)throw new \RuntimeException('dimensions_too_large');
            $d=self::bitmap($im,9,8);
            $a=self::bitmap($im,8,8);
            $im->clear();
            if(count($d)!==72||count($a)!==64)return ['status'=>'pixel_read_failed'];
            $dh='';for($y=0;$y<8;$y++)for($x=0;$x<8;$x++)
                $dh.=$d[$y*9+$x]>$d[$y*9+$x+1]?'1':'0';
            $mean=array_sum($a)/64;
            $ah='';foreach($a as $pix)$ah.=$pix>=$mean?'1':'0';
            return ['status'=>'ready','sha256'=>hash_file('sha256',$file),
                'dhash'=>self::bits_to_hex($dh),'ahash'=>self::bits_to_hex($ah),
                'width'=>$w,'height'=>$h];
        }catch(\Throwable $e){
            return ['status'=>'fingerprint_failed'];
        }
    }
    private static function bits_to_hex(string $bits):string{
        $out='';foreach(str_split($bits,4)as $bits4)$out.=dechex(bindec($bits4));
        return $out;
    }
    private static function distance(string $a,string $b):int {
        if(strlen($a)!==16||strlen($b)!==16)return 65;
        static $bits=['0'=>0,'1'=>1,'2'=>1,'3'=>2,'4'=>1,'5'=>2,'6'=>2,'7'=>3,
            '8'=>1,'9'=>2,'a'=>2,'b'=>3,'c'=>2,'d'=>3,'e'=>3,'f'=>4];
        $distance=0;
        for($i=0;$i<16;$i++)$distance+=$bits[dechex(hexdec($a[$i])^hexdec($b[$i]))];
        return $distance;
    }
    public static function refresh_references():array{
        $proof=(array)get_option('mad4b_watermark_visual_evidence_v1',[]);
        $ids=(array)($proof['by_attachment_id']??[]);
        $references=[];$failed=0;
        foreach($ids as $id=>$expected){
            $id=(int)$id;$file=self::local_file($id);
            if(!$file||!preg_match('/^[a-f0-9]{64}$/D',(string)$expected)||
                !hash_equals((string)$expected,hash_file('sha256',$file))){$failed++;continue;}
            if(isset($references[$expected]))continue;
            $fp=self::fingerprint_file($file);
            if(($fp['status']??'')!=='ready'){$failed++;continue;}
            $references[$expected]=[
                'sha256'=>$fp['sha256'],'dhash'=>$fp['dhash'],
                'ahash'=>$fp['ahash'],'width'=>$fp['width'],'height'=>$fp['height']
            ];
        }
        // No automatic approval even for matching known images. This index
        // only detects candidates without touching the original file.
        $index=['contract'=>'mad4b.media.visual-fingerprint-index.v1',
            'built_utc'=>gmdate('c'),'refs'=>array_values($references),
            'visual_source_sha256'=>array_keys((array)($proof['by_sha256']??[])),
            'attachment_refs_checked'=>count($ids),'skipped'=>$failed];
        update_option(self::REF_KEY,$index,false);
        return ['references'=>count($references),'skipped'=>$failed,
            'confirmed_signatures'=>count((array)($proof['by_sha256']??[]))];
    }
    public static function classify_fingerprint(array $fingerprint):array {
        if(($fingerprint['status']??'')!=='ready')return ['status'=>'not_ready'];
        $proof=(array)get_option('mad4b_watermark_visual_evidence_v1',[]);
        $sha=(string)($fingerprint['sha256']??'');
        if(isset($proof['by_sha256'][$sha])
            && ($proof['by_sha256'][$sha]['status']??'')==='visually_confirmed')
            return ['status'=>'confirmed_byte_duplicate','matched_sha256'=>$sha,'public_eligible'=>false,
                'evidence'=>'existing_human_viewed_contact_sheet_sha256'];
        $index=(array)get_option(self::REF_KEY,[]);
        $best=null;$score=200;
        foreach((array)($index['refs']??[])as $r){
            $ratio1=(float)($fingerprint['width']??0)/max(1,(float)($fingerprint['height']??1));
            $ratio2=(float)($r['width']??0)/max(1,(float)($r['height']??1));
            if($ratio1<=0||$ratio2<=0||abs(log($ratio1/$ratio2))>0.04)continue;
            $dd=self::distance((string)($fingerprint['dhash']??''),(string)($r['dhash']??''));
            $ad=self::distance((string)($fingerprint['ahash']??''),(string)($r['ahash']??''));
            if($dd<=7 && $ad<=8 && ($dd+$ad)<$score){
                $score=$dd+$ad;$best=['source_sha256'=>(string)$r['sha256'],
                    'dhash_distance'=>$dd,'ahash_distance'=>$ad];
            }
        }
        if($best!==null)return ['status'=>'similarity_review','public_eligible'=>false,
            'evidence'=>'perceptual_similarity_not_visual_watermark_proof',
            'candidate'=>$best];
        return ['status'=>'no_known_visual_match','public_eligible'=>true,
            'evidence'=>'hash_similarity_exhausted_not_watermark_clearance'];
    }
    private static function imported_origin(int $id):bool {
        foreach(['_mad4b_import_source_url','_mad4b_source_media_origin_v1',
          '_mad4b_remote_media_source_sha256','_mad4b_remote_media_manifest_sha256'] as $key){
           $v=get_post_meta($id,$key,true);
           if(is_string($v)&&trim($v)!=='')return true;
        }
        return false;
    }
    // A new external source with no known watermark match is not visually
    // cleared. Keep it in the review queue; do not claim a watermark exists.
    public static function external_policy(array $verdict,bool $fresh,bool $external):array {
        if($fresh && $external
            &&($verdict['status']??'')==='no_known_visual_match')
            return ['status'=>'new_external_visual_review_pending',
              'public_eligible'=>false,
              'evidence'=>'unseen_new_external_image_requires_visual_review',
              'automatic_licensing'=>false,'watermark_confirmed'=>false];
        return $verdict;
    }
    public static function process(int $id):array {
        $file=self::local_file($id);
        if(!$file)return ['attachment_id'=>$id,'status'=>'not_eligible'];
        $sha=hash_file('sha256',$file);
        $old=get_post_meta($id,self::META,true);
        $external=self::imported_origin($id);
        $new_upload=is_array($old)
            &&(!empty($old['pending_at_utc'])||!empty($old['new_upload_enrolled']));
        $index=(array)get_option(self::REF_KEY,[]);
        $revision=hash('sha256',implode('|',array_map(
            static fn($r)=>(string)($r['sha256']??''),(array)($index['refs']??[])))
            .'|'.implode('|',(array)($index['visual_source_sha256']??[])));
        if(is_array($old) && ($old['file_sha256']??'')===$sha
           && ($old['reference_revision']??'')===$revision
           && (bool)($old['external_source_detected']??false)===$external
           && !empty($old['processed_utc']))return ['attachment_id'=>$id,
                'status'=>'already_processed','verdict'=>$old['verdict']['status']??''];
        $fp=self::fingerprint_file($file);
        if(($fp['status']??'')!=='ready')return ['attachment_id'=>$id,'status'=>$fp['status']??'failed'];
        $verdict=self::external_policy(self::classify_fingerprint($fp),
            $new_upload,$external);
        $state=['contract'=>'mad4b.media.visual-fingerprint.v1',
            'file_sha256'=>$sha,'processed_utc'=>gmdate('c'),
            'new_upload_enrolled'=>$new_upload,
            'external_source_detected'=>$external,
            'file_mtime'=>(int)filemtime($file),'file_size'=>(int)filesize($file),
            'reference_revision'=>$revision,
            'fingerprint'=>['dhash'=>$fp['dhash'],'ahash'=>$fp['ahash'],
                'width'=>$fp['width'],'height'=>$fp['height']],
            'verdict'=>$verdict,'auto_license'=>false,'auto_delete'=>false];
        update_post_meta($id,self::META,$state);
        self::$memo[$id]=$state;
        return ['attachment_id'=>$id,'status'=>'processed',
            'verdict'=>$verdict['status']??'unknown'];
    }
    public static function schedule(int $id):void {
        if($id<1||get_post_type($id)!=='attachment'||!wp_attachment_is_image($id))return;
        // The only synchronous operation is a tiny pending flag. Actual
        // image processing is deferred, never done during upload or HTML.
        $current=get_post_meta($id,self::META,true);
        if(!is_array($current)||!$current)
            update_post_meta($id,self::META,['contract'=>'mad4b.media.visual-fingerprint.v1',
                'verdict'=>['status'=>'pending_scan'],'pending_at_utc'=>gmdate('c')]);
        if(!wp_next_scheduled(self::HOOK,[$id]))
            wp_schedule_single_event(time()+45,self::HOOK,[$id]);
    }
    public static function changed_meta($meta_id,$id,$key,$value):void{
        if(in_array((string)$key,['_wp_attached_file','_wp_attachment_metadata',
          '_mad4b_import_source_url','_mad4b_source_media_origin_v1',
          '_mad4b_remote_media_source_sha256','_mad4b_remote_media_manifest_sha256'],true))
            self::schedule((int)$id);
    }
    public static function scan_batch(int $limit=8):array {
        $limit=max(1,min(12,$limit));
        global $wpdb;
        $cursor=(int)get_option(self::CURSOR,0);
        if(!$cursor)$cursor=(int)$wpdb->get_var("SELECT MAX(ID)+1 FROM {$wpdb->posts} WHERE post_type='attachment'");
        $ids=$wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_mime_type LIKE %s
             AND ID<%d ORDER BY ID DESC LIMIT %d",'attachment','image/%',$cursor,$limit));
        $out=[];foreach($ids as $id){
            $id=(int)$id;$out[]=self::process($id);
        }
        if($ids)update_option(self::CURSOR,min(array_map('intval',$ids)),false);
        return ['processed'=>count($ids),'next_cursor'=>get_option(self::CURSOR,0),
            'results'=>$out,'bounded'=>true];
    }
    public static function hourly():void{
        // Controlled image processing in cron only, never during HTML render.
        self::scan_batch(8);
    }
    public static function cli($args,$assoc):void {
        $mode=(string)($args[0]??'status');
        $result=match($mode){
            'refresh-refs'=>self::refresh_references(),
            'scan'=>self::scan_batch((int)($assoc['limit']??8)),
            'inspect'=>self::process(absint($args[1]??0)),
            'status'=>['features'=>self::features(),
                'reference_count'=>count((array)(get_option(self::REF_KEY,[])['refs']??[])),
                'cursor'=>get_option(self::CURSOR,0)],
            default=>null
        };
        if($result===null)WP_CLI::error('Usage: wp mad4b watermark-fingerprint status|refresh-refs|scan|inspect ID');
        WP_CLI::line(wp_json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
}
add_action('add_attachment',[MAD4B_Watermark_Visual_Fingerprint_V1::class,'schedule'],45,1);
add_action('updated_post_meta',[MAD4B_Watermark_Visual_Fingerprint_V1::class,'changed_meta'],45,4);
add_action('added_post_meta',[MAD4B_Watermark_Visual_Fingerprint_V1::class,'changed_meta'],45,4);
add_action(MAD4B_Watermark_Visual_Fingerprint_V1::HOOK,
    [MAD4B_Watermark_Visual_Fingerprint_V1::class,'process'],10,1);
add_action(MAD4B_Watermark_Visual_Fingerprint_V1::CRON,
    [MAD4B_Watermark_Visual_Fingerprint_V1::class,'hourly'],10,0);
add_action('admin_init',static function(){
    if(!wp_next_scheduled(MAD4B_Watermark_Visual_Fingerprint_V1::CRON))
        wp_schedule_event(time()+1200,'hourly',MAD4B_Watermark_Visual_Fingerprint_V1::CRON);
});
add_action('updated_option',static function($option,$old,$new){
    if($option!=='mad4b_watermark_visual_evidence_v1')return;
    if(!wp_next_scheduled('mad4b_watermark_fingerprint_refresh_refs_v1'))
        wp_schedule_single_event(time()+65,'mad4b_watermark_fingerprint_refresh_refs_v1');
},40,3);
add_action('mad4b_watermark_fingerprint_refresh_refs_v1',
    [MAD4B_Watermark_Visual_Fingerprint_V1::class,'refresh_references'],10,0);
if(defined('WP_CLI')&&WP_CLI)
    WP_CLI::add_command('mad4b watermark-fingerprint',
        [MAD4B_Watermark_Visual_Fingerprint_V1::class,'cli']);
