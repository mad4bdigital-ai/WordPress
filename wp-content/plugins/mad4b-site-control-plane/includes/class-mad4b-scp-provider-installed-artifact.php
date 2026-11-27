<?php
defined('ABSPATH') || exit;
/**
 * Demand-time evidence from the exact ACTIVE WordPress provider plugin.
 * Runtime identity is observed evidence, NOT a certified vendor package,
 * behavioral proof, delegated permission or implicit write approval.
 */
final class MAD4B_SCP_Provider_Installed_Artifact {
    const CONTRACT = 'mad4b.provider-installed-artifact.v1';
    const MAX_CANDIDATES = 8;
    /** Explicit demand-time regular-file observation; not an atomic snapshot or a grant. */
    public static function content_identity(array $observation):array {
        $out=['state'=>'unresolved','content_sha256'=>'','file_count'=>0,'authorizing'=>false];
        $file=$observation['plugin_file']??'';
        if(($observation['bound']??false)!==true||!defined('WP_PLUGIN_DIR')||
            !is_string($file)||!preg_match('#^[a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+\.php$#D',$file)||
            str_contains($file,'..'))return $out;
        $root=realpath(WP_PLUGIN_DIR);$dir=WP_PLUGIN_DIR.'/'.dirname($file);
        if(!$root||is_link($dir)||realpath($dir)!==$root.DIRECTORY_SEPARATOR.dirname($file))return $out;
        $main=$dir.'/'.basename($file);
        if(is_link($main)||!is_file($main)||!hash_equals((string)($observation['main_file_sha256']??''),(string)hash_file('sha256',$main)))return $out;
        try{
            $rows=[];$bytes=0;$entries=0;
            $iter=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST);
            foreach($iter as $entry){
                if(++$entries>20000||$entry->isLink())return $out;
                if($entry->isDir())continue;
                if(!$entry->isFile()||!$entry->isReadable())return $out;
                $path=$entry->getPathname();$relative=substr($path,strlen($dir)+1);
                if(strpbrk($relative,"\t\r\n\\")!==false||isset($rows[$relative]))return $out;
                clearstatcache(true,$path);$before=lstat($path);
                if(!$before||($before['mode']&0170000)!==0100000||($bytes+=$before['size'])>536870912)return $out;
                $sha=hash_file('sha256',$path);clearstatcache(true,$path);$after=lstat($path);
                if(!$sha||!$after)return $out;
                foreach(['dev','ino','mode','size','mtime','ctime'] as $key)
                    if($before[$key]!==$after[$key])return $out;
                $rows[$relative]=$sha."\t".$before['size'];
            }
            if(($rows[basename($file)]??'')!==$observation['main_file_sha256']."\t".filesize($main))return $out;
            ksort($rows,SORT_STRING);$context=hash_init('sha256');
            foreach($rows as $name=>$row)hash_update($context,$name."\t".$row."\n");
            return array_replace($out,['state'=>'regular_file_contents_observed','content_sha256'=>hash_final($context),
                'file_count'=>count($rows)]);
        }catch(Throwable $e){return $out;}
    }

    /** Observe the centrally owned solution targets, not entire vendor packages.
     * Catalog is local release source, never caller-selected file paths. */
    public static function managed_solution_inventory():array {
        $out=['contract'=>'mad4b.managed-solution-runtime-inventory.v1','state'=>'catalog_unavailable',
            'catalog_sha256'=>null,'solutions'=>[],'read_only'=>true,'authorizing'=>false,
            'runtime_acceptance_verified'=>false,'mutation_performed'=>false];
        if(!defined('MAD4B_SCP_DIR')||!defined('WP_PLUGIN_DIR'))return $out;
        $path=MAD4B_SCP_DIR.'config/managed-compatibility-solutions.json';
        if(!is_file($path)||is_link($path)||!is_readable($path)||filesize($path)>262144)return $out;
        $raw=file_get_contents($path);
        if(!is_string($raw))return $out;
        $catalog=json_decode($raw,true);
        if(!is_array($catalog)||($catalog['contract']??null)!=='mad4b.staging-vendor-repair-recipes.v1'
          ||!is_array($catalog['solutions']??null)||count($catalog['solutions'])>100
          ||!is_array($catalog['patches']??null)||count($catalog['patches'])>200)return $out;
        $root=realpath(WP_PLUGIN_DIR);
        if(!$root)return $out;
        $providers=[];$rows=[];$cache=[];
        foreach($catalog['solutions'] as $id=>$solution){
            $provider=$solution['provider']??null;
            if(!is_string($id)||!preg_match('/^[a-z0-9]+[.][a-z0-9-]+$/D',$id)
                ||!is_string($provider)||!preg_match('/^[a-z0-9-]{1,64}$/D',$provider)
                ||!is_int($solution['revision']??null)||$solution['revision']<1
                ||($solution['owner']??null)!=='mad4b'
                ||!in_array($solution['preferred_delivery']??null,['managed_patch','wordpress_hook'],true))return $out;
            if(!isset($providers[$provider]))
                $providers[$provider]=self::observe($provider,[],null,['plugin_file'=>$provider.'/'.$provider.'.php']);
            $obs=$providers[$provider];$files=[];
            foreach($catalog['patches'] as $patch){
                if(($patch['solution_id']??null)!==$id)continue;
                $relative=$patch['entry']??null;
                if(!is_string($relative)||($patch['plugin']??null)!==$provider)return $out;
                if(str_starts_with($relative,$provider.'/'))$relative=substr($relative,strlen($provider)+1);
                if(!preg_match('#^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*$#D',$relative)||str_contains($relative,'..'))return $out;
                $key=$provider.'/'.$relative;
                if(!array_key_exists($key,$cache)){
                    $digest=null;
                    $full=WP_PLUGIN_DIR.'/'.$key;
                    if($obs['bound']===true&&realpath($full)===$root.DIRECTORY_SEPARATOR.$key
                      &&!is_link($full)&&is_file($full)&&is_readable($full)&&filesize($full)<=4194304){
                        clearstatcache(true,$full);$before=lstat($full);$hash=hash_file('sha256',$full);
                        clearstatcache(true,$full);$after=lstat($full);
                        if($before&&$after&&$hash&&$before['ino']===$after['ino']&&$before['size']===$after['size']
                           &&$before['mtime']===$after['mtime']&&$before['ctime']===$after['ctime'])$digest=$hash;
                    }
                    $cache[$key]=$digest;
                }
                $files[$relative]=$cache[$key];
            }
            ksort($files,SORT_STRING);
            $hook=null;
            if($solution['preferred_delivery']==='wordpress_hook'){
                $name=$solution['native_hook']??null;$callback=$solution['native_callback']??null;
                $hook=is_string($name)&&is_string($callback)&&function_exists('has_filter')
                    &&is_callable($callback)&&has_filter($name,$callback)!==false;
            }
            $rows[]=['solution_id'=>$id,'revision'=>$solution['revision'],'provider'=>$provider,
                'installed_version'=>$obs['installed_version'],'provider_active_bound'=>$obs['bound'],
                'main_file_sha256'=>$obs['main_file_sha256'],'files'=>$files,'native_hook_registered'=>$hook,
                'runtime_acceptance_verified'=>false];
        }
        return array_replace($out,['state'=>'local_runtime_observed','catalog_sha256'=>hash('sha256',$raw),'solutions'=>$rows]);
    }

    public static function observe($provider, array $declaration, $adapter = null, array $contract = array()) {
        $provider = sanitize_key((string)$provider);
        $candidates = array();
        if(!empty($contract['plugin_file'])) $candidates[]=(string)$contract['plugin_file'];
        foreach((array)($contract['components']??array()) as $component) {
            if(is_array($component) && !empty($component['plugin_file']))
                $candidates[]=(string)$component['plugin_file'];
        }
        foreach((array)($declaration['artifact_plugin_files']??array()) as $candidate) {
            if(is_string($candidate)) $candidates[]=$candidate;
        }
        $candidates=array_values(array_unique($candidates));
        $result=array(
            'contract'=>self::CONTRACT, 'provider'=>$provider,
            'state'=>'not_resolved','bound'=>false,'plugin_file'=>'',
            'installed_version'=>'','main_file_sha256'=>'',
            'artifact_fingerprint'=>'','source'=>'wordpress_active_plugin_header',
            'runtime_identity_only'=>true,'external_package_certified'=>false,
            'behavioral_verified'=>false,'rollback_verified'=>false,
            'write_authorized'=>false,'mutation_performed'=>false,
        );
        if(!$candidates || count($candidates)>self::MAX_CANDIDATES
            || !defined('WP_PLUGIN_DIR')) return $result;
        if(!function_exists('get_plugins')) {
            if(!defined('ABSPATH') || !is_file(ABSPATH.'wp-admin/includes/plugin.php'))return $result;
            require_once ABSPATH.'wp-admin/includes/plugin.php';
        }
        $known=get_plugins();
        $active=(array)get_option('active_plugins',array());
        $root=realpath(WP_PLUGIN_DIR);
        if(!$root)return $result;
        $matches=array();
        foreach($candidates as $file) {
            $file=str_replace('\\','/',$file);
            if(!preg_match('#^[a-zA-Z0-9_./-]{3,180}$#D',$file)
                || str_contains($file,'..') || str_starts_with($file,'/')
                || !isset($known[$file]) || !in_array($file,$active,true))continue;
            $full=realpath(WP_PLUGIN_DIR.'/'.$file);
            if(!$full || !str_starts_with($full,$root.DIRECTORY_SEPARATOR)
                || !is_file($full) || !is_readable($full))continue;
            $version=trim((string)($known[$file]['Version']??''));
            $sha=hash_file('sha256',$full);
            if(!$version || !is_string($sha) || !preg_match('/^[a-f0-9]{64}$/D',$sha))continue;
            $matches[]=array('plugin_file'=>$file,'installed_version'=>$version,
                'main_file_sha256'=>$sha);
        }
        // More than one candidate needs a declared composite contract and its
        // independent runtime integrity. Do not choose a provider arbitrarily.
        if(count($matches)!==1)return $result;
        $m=$matches[0];
        $adapter_version=is_object($adapter)&&method_exists($adapter,'runtime_version')
            ?trim((string)$adapter->runtime_version()):'';
        if($adapter_version && !hash_equals($adapter_version,$m['installed_version'])) {
            $result['state']='adapter_version_mismatch';
            return $result;
        }
        $result=array_merge($result,$m);
        $result['bound']=true;
        $result['state']='exact_active_plugin_observed';
        $result['artifact_fingerprint']=hash('sha256',wp_json_encode(array(
            self::CONTRACT,$provider,$m['plugin_file'],$m['installed_version'],$m['main_file_sha256']
        ),JSON_UNESCAPED_SLASHES));
        return $result;
    }
}
