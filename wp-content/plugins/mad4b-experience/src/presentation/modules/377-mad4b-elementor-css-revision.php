<?php
/** Version native Elementor post styles by content digest to avoid stale CDN CSS. */
defined('ABSPATH') || exit;
add_filter('style_loader_src', static function ($src, $handle) {
    if (!is_string($src) || $src === '') {
        return $src;
    }
    $flags = get_option(MAD4B_Presentation_Experience::OPTION, []);
    if (is_array($flags) && array_key_exists('elementor-css-revision', $flags) && !$flags['elementor-css-revision']) {
        return $src;
    }
    $path = wp_parse_url($src, PHP_URL_PATH);
    if (!is_string($path) || !preg_match('~/elementor/css/(post-[0-9]+\.css)$~D', $path, $matches)) {
        return $src;
    }
    $upload = wp_upload_dir(null, false);
    if (!is_array($upload) || empty($upload['basedir'])) {
        return $src;
    }
    $local = trailingslashit($upload['basedir']) . 'elementor/css/' . $matches[1];
    if (!is_file($local)) {
        return $src;
    }
    static $digests = [];
    $stat = @stat($local);
    if (!is_array($stat)) {
        return $src;
    }
    $key = $local . ':' . $stat['mtime'] . ':' . $stat['size'];
    if (!isset($digests[$key])) {
        $sha = @hash_file('sha256', $local);
        if (!is_string($sha)) {
            return $src;
        }
        $digests[$key] = substr($sha, 0, 12);
    }
    return add_query_arg('mad4b_css_revision', $digests[$key], $src);
}, 9999, 2);
