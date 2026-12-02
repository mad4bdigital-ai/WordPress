<?php
/** Content revision for local authored and generated frontend assets. */
defined('ABSPATH') || exit;
function mad4b_experience_local_asset_revision($src, $handle = '') {
    if (!is_string($src) || $src === '') return $src;
    $flags = get_option(MAD4B_Presentation_Experience::OPTION, []);
    if (is_array($flags) && array_key_exists('elementor-css-revision', $flags) && !$flags['elementor-css-revision']) return $src;
    $url = wp_parse_url($src);
    if (!is_array($url) || empty($url['path']) || !preg_match('~\.(?:css|js)$~iD', $url['path'])) return $src;
    if (isset($url['scheme']) && !in_array(strtolower($url['scheme']), ['http','https'], true)) return $src;
    $roots = [[plugins_url(), WP_PLUGIN_DIR], [content_url('/themes'), WP_CONTENT_DIR.'/themes']];
    $upload = wp_upload_dir(null, false);
    if (!empty($upload['baseurl']) && !empty($upload['basedir'])) {
        $roots[] = [rtrim($upload['baseurl'],'/').'/elementor', rtrim($upload['basedir'],'/').'/elementor'];
    }
    foreach ($roots as [$base_url,$base_dir]) {
        $base = wp_parse_url($base_url);
        if (!is_array($base) || empty($base['host'])) continue;
        if (isset($url['host']) && strcasecmp($url['host'],$base['host']) !== 0) continue;
        if (isset($url['host']) && ($url['port']??null)!==($base['port']??null)) continue;
        $prefix = rtrim($base['path']??'','/').'/';
        if (!str_starts_with($url['path'],$prefix)) continue;
        $rel = rawurldecode(substr($url['path'],strlen($prefix)));
        if ($rel==='' || str_contains($rel,chr(0)) || str_contains($rel,chr(92)) || in_array('..',explode('/',$rel),true)) return $src;
        $root = realpath($base_dir);
        $local = realpath($base_dir.'/'.$rel);
        if (!$root || !$local || !str_starts_with($local,$root.DIRECTORY_SEPARATOR) || !is_file($local) || !is_readable($local)) continue;
        static $digests = [];
        $stat = @stat($local);
        if (!is_array($stat)) return $src;
        $key = $local.':'.$stat['mtime'].':'.$stat['ctime'].':'.$stat['size'];
        if (!isset($digests[$key])) {
            $sha = @hash_file('sha256',$local);
            if (!is_string($sha)) return $src;
            $digests[$key] = substr($sha,0,12);
        }
        return add_query_arg('mad4b_css_revision',$digests[$key],$src);
    }
    return $src;
}
add_filter('style_loader_src','mad4b_experience_local_asset_revision',9999,2);
add_filter('script_loader_src','mad4b_experience_local_asset_revision',9999,2);
