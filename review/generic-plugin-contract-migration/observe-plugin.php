<?php
/** Read-only WordPress plugin observation for migration review; not Original313. */
defined('ABSPATH') || exit;
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$slug = $args[0] ?? '';
if (!is_string($slug) || !preg_match('/^[a-z0-9][a-z0-9-]{1,79}$/D',$slug)) throw new RuntimeException('PLUGIN_SLUG_INVALID');
$root = realpath(WP_PLUGIN_DIR);
if ($root === false) throw new RuntimeException('PLUGIN_ROOT_UNAVAILABLE');
$base = $root . '/' . $slug;
$entry = $base . '/' . $slug . '.php';
if (is_link($base) || (file_exists($base) && realpath($base) !== $base)) throw new RuntimeException('PLUGIN_PATH_UNSAFE');
$scan = static function () use ($base,$slug): array {
    if (!is_dir($base)) return [];
    $files=[]; $count=0; $bytes=0;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $item) {
        if (++$count>768 || $item->isLink() || (!$item->isDir() && !$item->isFile())) throw new RuntimeException('PLUGIN_TREE_UNSAFE_OR_OVERSIZE');
        if ($item->isDir()) continue;
        $path=$item->getPathname();
        $rel=substr($path,strlen($base)+1);
        if (!preg_match('#^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*$#D',$rel)) throw new RuntimeException('PLUGIN_ENTRY_INVALID');
        clearstatcache(true,$path);
        $pre=lstat($path);
        if (!$pre || ($pre['mode'] & 0170000)!==0100000 || $pre['size']>16*1024*1024 || ($bytes+=$pre['size'])>64*1024*1024) throw new RuntimeException('PLUGIN_FILE_LIMIT');
        $sha=hash_file('sha256',$path);
        clearstatcache(true,$path);
        $post=lstat($path);
        if (!$post || $sha===false || $pre['ino']!==$post['ino'] || $pre['size']!==$post['size'] || $pre['mtime']!==$post['mtime']) throw new RuntimeException('PLUGIN_FILE_CHANGED');
        $files[$slug.'/'.$rel]=$sha;
    }
    ksort($files,SORT_STRING);
    return $files;
};
$files=$scan();
if (is_dir($base) && !is_file($entry)) throw new RuntimeException('PLUGIN_ENTRY_MISSING');
$version=is_file($entry)?(string)(get_plugin_data($entry,false,false)['Version']??''):'';
$status=is_file($entry)?(is_plugin_active($slug.'/'.$slug.'.php')?'active':'inactive'):'not_installed';
if ($files!==$scan()) throw new RuntimeException('PLUGIN_TREE_CHANGED');
if (is_file($entry) && hash_file('sha256',$entry)!==($files[$slug.'/'.$slug.'.php']??null)) throw new RuntimeException('PLUGIN_ENTRY_CHANGED');
echo wp_json_encode([
    'contract'=>'mad4b.generic-plugin-wordpress-observation.v1',
    'site_uuid'=>class_exists('MAD4B_SCP_Site_Profile')?MAD4B_SCP_Site_Profile::site_uuid():'',
    'canonical_origin'=>rtrim((string)get_option('home',''),'/'),
    'environment'=>wp_get_environment_type(),
    'plugin_slug'=>$slug,'version'=>$version,'status'=>$status,
    'plugin_directory_exists'=>is_dir($base),'file_hashes'=>(object)$files,
    'observation_only'=>true,'original_313_certified'=>false
],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
