<?php
defined('ABSPATH') || exit;

final class MAD4B_Listing_Media_Diagnostics {
    const SOURCE = 'mad4b-listing-media';
    public static function route() {
        register_rest_route('mad4b-media/v1', '/observations', [
            'methods' => 'POST', 'permission_callback' => '__return_true',
            'callback' => [self::class, 'receive'],
        ]);
    }
    public static function receive($request) {
        $origin = get_http_origin();
        if ($origin !== untrailingslashit(home_url()) || strlen($request->get_body()) > 2048)
            return new WP_Error('media_observation_rejected', '', ['status'=>403]);
        // Observations are short-lived hints. Use shared object cache for a bounded intake.
        if (!wp_using_ext_object_cache()) return new WP_REST_Response(null, 204);
        $bucket = intdiv(time(), 60);
        $group = 'mad4b_media_observations';
        wp_cache_add('quota_'.$bucket, 0, $group, 120);
        $quota = wp_cache_incr('quota_'.$bucket, 1, $group);
        if (!$quota || $quota > 24) return new WP_REST_Response(null, 429);
        $rows = $request->get_json_params();
        if (!is_array($rows) || count($rows)>8) return new WP_REST_Response(null, 400);
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['widget']??null) ||
                !preg_match('/^[a-z0-9]{1,12}$/D',$row['widget']) ||
                !in_array($row['code']??'', ['media_asset_failed','media_background_unresolved'],true)) continue;
            $doc = absint($row['template']??0);
            if (!$doc || get_post_type($doc)!=='jet-engine' || get_post_status($doc)!=='publish') continue;
            $elements=json_decode((string)get_post_meta($doc,'_elementor_data',true),true);
            $widget=$row['widget'];
            if (is_array($elements) && self::source_fault($elements,$widget) &&
                !in_array($widget,get_post_meta($doc,'_mad4b_media_verified_widgets'),true)) {
                add_post_meta($doc,'_mad4b_media_verified_widgets',$widget);
            }
        }
        return new WP_REST_Response(null,204);
    }
    public static function source_fault($elements, $widget) {
        foreach ((array)$elements as $el) {
            if (!is_array($el)) continue;
            if (($el['id']??'') === $widget) {
                $settings=$el['settings']??[];
                foreach (['image','background_image'] as $key) {
                    if (!empty($settings['__dynamic__'][$key])) continue;
                    $id=absint($settings[$key]['id']??0);
                    if (!$id) continue;
                    if (get_post_type($id)!=='attachment' || get_post_status($id)==='trash')
                        return ['id'=>$id,'code'=>'media_missing_reference','label'=>'unavailable attachment'];
                    $uploads=wp_get_upload_dir();
                    $relative=get_post_meta($id,'_wp_attached_file',true);
                    if (!is_string($relative) || !preg_match('~^\d{4}/\d{2}/[a-zA-Z0-9._-]+$~D',$relative)) continue;
                    $expected=trailingslashit($uploads['baseurl']).$relative;
                    if (wp_parse_url($expected,PHP_URL_HOST)!==wp_parse_url(home_url(),PHP_URL_HOST)
                        || wp_get_attachment_url($id)!==$expected) continue;
                    $path=trailingslashit($uploads['basedir']).$relative;
                    if (is_dir(dirname($path)) && !file_exists($path))
                        return ['id'=>$id,'code'=>'media_local_file_missing','label'=>'missing local upload for attachment'];
                }
                return 0;
            }
            $id=self::source_fault($el['elements']??[], $widget);
            if ($id) return $id;
        }
        return 0;
    }
    public static function browser_readback() {
        // Legacy browser receipts bind one historical company/template/widget.
        // Native sites require their own independently qualified receipt.
        return null;
    }
    public static function verification_evidence() {
        return ['contract'=>'mad4b.media.verification.v1','state'=>'no_current_readback','diagnostic_only'=>true];
    }
    /** Snapshot QA readbacks outside the Content Readiness issue ledger. */
    public static function reconcile_verification_readback() {
        $e=self::verification_evidence();
        if (!in_array($e['state']??'', ['controlled_css_recovery_passed',
                'live_background_missing','inconclusive'],true)) return false;
        $key=hash('sha256',($e['source_sha256']??'').'|'.($e['observed_at']??0).'|'.$e['state']);
        $rows=(array)get_option('mad4b_media_verification_receipts_v1',[]);
        if (isset($rows[$key])) return $key;
        $rows[$key]=$e;
        $rows=array_slice($rows,-20,null,true);
        update_option('mad4b_media_verification_receipts_v1',$rows,false);
        return isset(((array)get_option('mad4b_media_verification_receipts_v1',[]))[$key]) ? $key : false;
    }
    public static function verification_history_summary() {
        $rows=(array)get_option('mad4b_media_verification_receipts_v1',[]);
        $last=end($rows);
        return [
            'contract'=>'mad4b.media.verification-history.v1',
            'count'=>count($rows),
            'latest'=>is_array($last)?$last:null,
            'read_only'=>true,
            'incident_ledger_separate'=>true,
        ];
    }

    public static function discover() {
        $issues=[]; $docs=[];
        $ids=get_posts(['post_type'=>'jet-engine','post_status'=>'publish','fields'=>'ids',
            'posts_per_page'=>-1,'meta_key'=>'_mad4b_media_verified_widgets','suppress_filters'=>true]);
        foreach ($ids as $id) {
            foreach (get_post_meta($id,'_mad4b_media_verified_widgets') as $widget) $docs[$id][$widget]=true;
        }
        foreach ($docs as $doc=>$widgets) {
            if (get_post_type($doc)!=='jet-engine' || get_post_status($doc)!=='publish') continue;
            $elements=json_decode((string)get_post_meta($doc,'_elementor_data',true),true);
            if (!is_array($elements)) continue;
            foreach (array_keys($widgets) as $widget) {
                $widget=(string)$widget;
                $asset=self::source_fault($elements,$widget);
                if (!$asset) continue;
                $code=$asset['code'].'_'.$widget;
                $issues[]=['id'=>hash('sha256',get_current_blog_id().'|jet-engine|'.$doc.'|'.$code),
                    'source'=>self::SOURCE,'post_type'=>'jet-engine','object_id'=>$doc,'code'=>$code,
                    'severity'=>'medium','label'=>sprintf('Listing widget %s: %s #%d',$widget,$asset['label'],$asset['id'])];
            }
        }
        return $issues;
    }
}
