<?php
/**
 * Plugin Name: MAD4B Versioned Static Delivery
 * Description: Serve prebuilt, source-verified JS and optional AVIF logo derivatives; never compile during HTML rendering.
 * Version: 1.2.1
 */
defined('ABSPATH') || exit;

final class MAD4B_Versioned_Static_Delivery {
    private const DIR = 'mu-plugins/assets/mad4b-static-js';
    private static function manifest(): array {
        static $entries = null;
        if ($entries !== null) return $entries;
        $path = WP_CONTENT_DIR.'/'.self::DIR.'/manifest.json';
        if (!is_file($path) || !is_readable($path) || is_link($path)
            || filesize($path)>131072) return $entries=[];
        $v = json_decode((string)file_get_contents($path),true);
        return $entries=(is_array($v)&&($v['schema']??0)===1 && is_array($v['assets']??null))
            ? $v['assets'] : [];
    }
    private static function file_for(string $handle): ?string {
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,119}$/D',$handle)) return null;
        $list = self::manifest();
        if (!isset($list[$handle]) || !is_array($list[$handle])) return null;
        $entry=$list[$handle];
        $relative=$entry['source_relative']??null;
        if (!is_string($relative)
            || !preg_match('/^[a-zA-Z0-9_-]+(?:\/[a-zA-Z0-9_.-]+)+\.js$/D',$relative)
            || str_contains($relative,'..')) return null;
        // The same static-release contract can own native MU assets as well
        // as ordinary plugin assets. Root is from a controlled catalog.
        $source_root=$entry['source_root']??'plugins';
        if (!in_array($source_root,['plugins','mu-plugins'],true))return null;
        $root_dir=$source_root==='mu-plugins' ? WP_CONTENT_DIR.'/mu-plugins' : WP_PLUGIN_DIR;
        $pluginRoot=realpath($root_dir);
        $source=realpath($root_dir.'/'.$relative);
        // Some central environments expose MU assets through a symlink into
        // the enrolled mad4b-platform plugin tree. Accept that *only* when
        // realpath remains inside the actual WordPress plugins directory.
        $linked_plugin_root=$source_root==='mu-plugins' ? realpath(WP_PLUGIN_DIR) : false;
        $owned=($pluginRoot && $source && str_starts_with($source,$pluginRoot.'/'))
            || ($linked_plugin_root && $source && str_starts_with($source,$linked_plugin_root.'/'));
        if (!$owned || !is_file($source) || !is_readable($source)) return null;
        $filename=$entry['file']??null;
        if (!is_string($filename)||!preg_match('/^[a-z0-9-]+\.[a-f0-9]{12}\.[a-f0-9]{12}\.min\.js$/D',$filename))return null;
        $hash=$entry['source_sha256']??'';
        if (!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))return null;
        clearstatcache(true,$source);
        $mtime=@filemtime($source);
        $size=@filesize($source);
        if ($mtime===false||$size===false || (int)$mtime!==(int)($entry['source_mtime']??-1)
            || (int)$size!==(int)($entry['source_size']??-1))return null;
        $compiled=WP_CONTENT_DIR.'/'.self::DIR.'/'.$filename;
        if (!is_file($compiled)||!is_readable($compiled)||is_link($compiled))return null;
        $minSize=@filesize($compiled);
        $compiledHash=$entry['min_sha256']??null;
        if (!is_string($compiledHash)||!preg_match('/^[a-f0-9]{64}$/D',$compiledHash)
            || !str_contains($filename,'.'.substr($hash,0,12).'.'.substr($compiledHash,0,12).'.min.js')
            || $minSize===false || $minSize!==(int)($entry['min_size']??-1)
            || $minSize>=$size)return null;
        // Hashes are verified by the off-request readback provider. Front-end
        // checks only immutable revision, source mtime and size (no hot I/O hash).
        return $filename;
    }
    public static function script_src($src,$handle) {
        if (!is_string($src)||!is_string($handle))return $src;
        // A handle alone is not enough. A plugin may later move it to a CDN,
        // or replace the file with a different release asset under the same ID.
        $entry=self::manifest()[$handle]??null;
        if(!is_array($entry)||!is_string($entry['source_relative']??null))return $src;
        $relative=$entry['source_relative'];
        $source_root=$entry['source_root']??'plugins';
        if (!in_array($source_root,['plugins','mu-plugins'],true))return $src;
        $expected=wp_parse_url($source_root==='mu-plugins'
            ? content_url('/mu-plugins/'.$relative) : plugins_url($relative));
        $actual=wp_parse_url($src);
        if(!is_array($expected)||!is_array($actual)
            || strtolower((string)($expected['host']??''))!==strtolower((string)($actual['host']??''))
            || (string)($expected['path']??'')!==(string)($actual['path']??''))return $src;
        $filename=self::file_for($handle);
        if ($filename===null)return $src; // fail open to original JS when bundle is stale
        $scheme=(string)($actual['scheme']??'');
        if ($scheme!=='http'&&$scheme!=='https')$scheme=is_ssl()?'https':'http';
        return set_url_scheme(content_url('/'.self::DIR.'/'.$filename),$scheme);
    }
    public static function exclusion($excludes): array {
        if (!is_array($excludes))$excludes=[];
        // Both scripts are order-sensitive and must stay standalone, even
        // after their URLs move to the optimized directory.
        $excludes[]='mu-plugins/assets/mad4b-static-js/';
        return array_values(array_unique($excludes));
    }
    public static function picture_brand($html,$widget) {
        if (!is_string($html) || !is_front_page() || !is_object($widget)
            || !method_exists($widget,'get_name')||$widget->get_name()!=='image'
            || !str_contains($html,'-mad4b-160.webp') || !class_exists('WP_HTML_Tag_Processor'))
            return $html;
        if (!preg_match('/<img\b[^>]*>/i',$html,$match,PREG_OFFSET_CAPTURE))return $html;
        $img=$match[0][0];
        $parser=new WP_HTML_Tag_Processor($img);
        if (!$parser->next_tag('img'))return $html;
        $src=(string)$parser->get_attribute('src');
        $url=wp_parse_url($src);
        if (!is_array($url)||strtolower((string)($url['host']??''))!==strtolower((string)wp_parse_url(home_url(),PHP_URL_HOST)))return $html;
        $path=(string)($url['path']??'');
        if (!str_starts_with($path,'/wp-content/uploads/company-brands/')
           || !str_ends_with($path,'-mad4b-160.webp'))return $html;
        $avif160=substr($path,0,-5).'.avif';
        $avif220=str_replace('-mad4b-160.avif','-mad4b-220.avif',$avif160);
        $webp220=str_replace('-mad4b-160.webp','-mad4b-220.webp',$path);
        $files=[$avif160,$avif220,$path,$webp220];
        foreach($files as $f) {
            $full=ABSPATH.ltrim($f,'/');
            if (!is_file($full)||!is_readable($full))return $html;
        }
        if (filemtime(ABSPATH.ltrim($avif160,'/'))<filemtime(ABSPATH.ltrim($path,'/'))
          ||filemtime(ABSPATH.ltrim($avif220,'/'))<filemtime(ABSPATH.ltrim($webp220,'/')))
          return $html; // stale derivative
        $sizes=(string)$parser->get_attribute('sizes');
        if ($sizes==='')$sizes='(max-width: 767px) 74px, 110px';
        $scheme=is_ssl()?'https':'http';
        $sitehost=(string)$url['host'];
        $origin=$scheme.'://'.$sitehost;
        $source='<source type="image/avif" srcset="'.
          esc_url($origin.$avif160).' 160w, '.esc_url($origin.$avif220).' 220w" sizes="'.esc_attr($sizes).'">';
        $picture='<picture class="mad4b-brand-responsive-picture">'.$source.$img.'</picture>';
        return substr_replace($html,$picture,$match[0][1],strlen($img));
    }
    public static function verify(): array {
        $out=[];
        foreach(array_keys(self::manifest()) as $handle){
            $f=self::file_for($handle);
            $out[$handle]=['ready'=>$f!==null,'file'=>$f];
        }
        return $out;
    }
}
add_filter('script_loader_src',['MAD4B_Versioned_Static_Delivery','script_src'],1500,2);
add_filter('litespeed_optimize_js_excludes',['MAD4B_Versioned_Static_Delivery','exclusion'],10020,1);
add_filter('elementor/widget/render_content',['MAD4B_Versioned_Static_Delivery','picture_brand'],130,2);
