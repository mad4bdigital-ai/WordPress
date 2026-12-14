<?php
defined('ABSPATH') || exit;

final class MAD4B_Adaptive_Listing_Media {
    private static $mode = 'observe';
    private static bool $registered=false;
    public static function register() {
        if(self::$registered)return;
        self::$registered=true;
        if (function_exists('mad4b_policy_register_provider')) {
            mad4b_policy_register_provider('listing-media', [
                'label'=>'Listing Media Loading', 'policy_id'=>'media.loading.adaptive',
                'allowed_scopes'=>['company'], 'fields'=>['mode'=>['type'=>'enum',
                    'options'=>['adaptive'=>'Adaptive loading','observe'=>'Diagnostics only','off'=>'Off']]],
            ]);
        }
        require_once __DIR__ . '/diagnostics.php';
        add_action('rest_api_init', [MAD4B_Listing_Media_Diagnostics::class, 'route']);
        add_action('elementor/frontend/container/before_render', [self::class, 'mark']);
        add_action('elementor/frontend/widget/before_render', [self::class, 'mark']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue'], 115);
        add_filter('script_loader_tag', [self::class, 'tag'], 10, 2);
    }
    public static function mark($element) {
        $settings = $element->get_data('settings');
        $source = $settings['background_image'] ?? [];
        $dynamic = $settings['__dynamic__']['background_image'] ?? '';
        // Only an actual JetEngine term-image declaration can recover a
        // destination background. Do not infer media from a widget ID.
        $binding=self::term_image_binding($dynamic);
        if ($binding && function_exists('jet_engine')) {
            $data=jet_engine()->listings->data ?? null;
            $term=is_object($data) && is_callable([$data,'get_current_object']) ? $data->get_current_object() : null;
            if ($term instanceof WP_Term && $term->taxonomy===$binding['taxonomy']) {
                $url=get_term_meta($term->term_id,$binding['meta_field'],true);
                if (is_numeric($url)) $url=wp_get_attachment_image_url((int)$url,'medium_large');
                $uploads=wp_get_upload_dir();
                if (is_string($url) && !empty($uploads['baseurl']) && str_starts_with($url,trailingslashit($uploads['baseurl']))
                    && wp_parse_url($url,PHP_URL_HOST)===wp_parse_url(home_url(),PHP_URL_HOST)) {
                    $element->add_render_attribute('_wrapper','data-mad4b-source',esc_url_raw($url));
                    $element->add_render_attribute('_wrapper','data-mad4b-media','background');
                    $element->add_render_attribute('_wrapper','data-mad4b-media-critical','1');
                    return;
                }
            }
        }
        if (empty($source['id']) && empty($source['url']) && !$dynamic) return;
        $element->add_render_attribute('_wrapper', 'data-mad4b-media', 'background');
    }
    public static function term_image_binding($dynamic): ?array {
        if(!is_string($dynamic) || !preg_match('/\bname="jet-term-image"/',$dynamic)
            || !preg_match('/\bsettings="([^"]+)"/',$dynamic,$match))return null;
        $settings=json_decode(rawurldecode($match[1]),true);
        if(!is_array($settings) || ($settings['taxonomy']??null)!=='destinations'
            || ($settings['meta_field']??null)!=='featured_image')return null;
        return ['taxonomy'=>'destinations','meta_field'=>'featured_image'];
    }
    public static function enqueue() {
        if (!function_exists('jet_engine') || !did_action('elementor/loaded') || is_admin() || is_preview() || is_feed() || (!is_front_page() && !is_tax('destinations') && !is_post_type_archive('tours-and-activities'))) return;
        if (function_exists('mad4b_policy_resolve')) {
            $decision=mad4b_policy_resolve('media.loading.adaptive',
                ['component'=>'listing-media','device'=>wp_is_mobile()?'mobile':'desktop',
                 'language'=>determine_locale()], ['mode'=>'observe']);
            self::$mode=$decision['values']['mode']??'observe';
            if(!in_array(self::$mode,['adaptive','observe','off'],true))self::$mode='observe';
        }
        if (self::$mode==='off') return;
        $file = __DIR__ . '/runtime.js';
        wp_enqueue_script('mad4b-adaptive-media', plugins_url('runtime.js', __FILE__), [], (string)filemtime($file), true);
    }
    public static function tag($tag, $handle) {
        return $handle === 'mad4b-adaptive-media' ? str_replace('<script ', '<script data-media-endpoint="'.esc_url(rest_url('mad4b-media/v1/observations')).'" data-media-mode="'.esc_attr(self::$mode).'" data-no-optimize="1" data-no-defer="1" ', $tag) : $tag;
    }
}
add_action('init', [MAD4B_Adaptive_Listing_Media::class, 'register']);
