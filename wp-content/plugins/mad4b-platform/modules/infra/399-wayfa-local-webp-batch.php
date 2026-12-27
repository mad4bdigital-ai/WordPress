<?php
/**
 * Plugin Name: Wayfa — Local WebP Backfill
 * Version: 1.0.0
 * Description: Bounded local attachment conversion with the installed
 * Converter for Media native Imagick hook, without QUIC.cloud.
 */
defined('ABSPATH')||exit;
function wayfa_local_webp_batch() {
    if(!class_exists('MAD4B_Site_Runtime_Context')||!MAD4B_Site_Runtime_Context::matches_option_host('mad4b_local_webp_allowed_hosts',false))return;
    if(!has_action('webpc_convert_attachment'))return;
    if(get_transient('wayfa_local_webp_batch_running'))return;
    set_transient('wayfa_local_webp_batch_running',1,6*MINUTE_IN_SECONDS);
    $started=microtime(true);
    try {
        global $wpdb;
        $key='wayfa_local_webp_backfill_cursor_v1';
        $cursor=get_option($key,null);
        if($cursor===null) {
            $cursor=(int)$wpdb->get_var("SELECT MAX(ID)+1 FROM {$wpdb->posts} WHERE post_type='attachment'");
        }
        $cursor=(int)$cursor;
        $base=realpath(wp_upload_dir()['basedir']);
        $output=WP_CONTENT_DIR.'/uploads-webpc/uploads/';
        $seen=0;$converted=0;$skipped=0;$files=0;
        $last=$cursor;
        while($seen<12 && microtime(true)-$started<32){
            $ids=$wpdb->get_col($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND post_status='inherit' AND post_mime_type IN ('image/jpeg','image/png') AND ID<%d ORDER BY ID DESC LIMIT %d",
                $cursor, 12-$seen
            ));
            if(!$ids){$last=0;break;}
            foreach($ids as $id){
                $id=(int)$id;$last=$id;$cursor=$id;$seen++;
                $rel=(string)get_post_meta($id,'_wp_attached_file',true);
                $src=get_attached_file($id);
                $safe= $rel && $src && $base &&
                   (str_starts_with((string)realpath($src),$base.'/')) &&
                   preg_match('/\.(?:jpe?g|png)$/i',$src) &&
                   is_readable($src);
                if(!$safe){$skipped++;continue;}
                $size=filesize($src);
                // Keep memory/CPU bounded on production; preserve originals.
                if($size>4500000 || $size<1500){$skipped++;continue;}
                $dest=$output.$rel.'.webp';
                if(is_file($dest)){ $skipped++;continue; }
                do_action('webpc_convert_attachment',$id,false,82);
                clearstatcache(true,$dest);
                if(is_file($dest) && filesize($dest)>100){$converted++;$files++;}
                else $skipped++;
                if($seen>=12 || microtime(true)-$started>=32)break;
            }
        }
        update_option($key,$last,false);
        $receipt=[
            'ran_at'=>gmdate('c'),'visited'=>$seen,'converted_attachments'=>$converted,
            'skipped'=>$skipped,'cursor'=>$last,'complete'=>($last===0),
            'duration_seconds'=>round(microtime(true)-$started,2),
            'native_hook'=>'webpc_convert_attachment'
        ];
        update_option('wayfa_local_webp_last_receipt_v1',$receipt,false);
        error_log('WAYFA_LOCAL_WEBP '.wp_json_encode($receipt,JSON_UNESCAPED_SLASHES));
    } finally {
        delete_transient('wayfa_local_webp_batch_running');
    }
}
add_action('wayfa_local_webp_batch','wayfa_local_webp_batch',10,0);
add_filter('cron_schedules',static function($s){
    $s['wayfa_local_webp_5min']=[
        'interval'=>300,'display'=>'Wayfa local WebP conversion every 5 minutes'];
    return $s;
});
add_action('init',static function(){
    if(!class_exists('MAD4B_Site_Runtime_Context')||!MAD4B_Site_Runtime_Context::matches_option_host('mad4b_local_webp_allowed_hosts',false))return;
    if(!wp_next_scheduled('wayfa_local_webp_batch')){
        wp_schedule_event(time()+120,'wayfa_local_webp_5min','wayfa_local_webp_batch');
    }
},21);
