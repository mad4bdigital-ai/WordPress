<?php
/** Shared path preparation. Existing caller selects modules; no activation or operation authority. */
defined('ABSPATH') || exit;
final class MAD4B_Runtime_Load_Plan_V1 {
    private static function basename_valid($name): bool {
        return is_string($name) && preg_match('/^[a-zA-Z0-9._-]+\.php$/D',$name)===1;
    }
    public static function ordered(array $entries, array $defer): array {
        $plan=[];
        foreach($entries as $item){
            if(!is_array($item)||count($item)!==2)throw new RuntimeException('MAD4B_MODULE_RECORD_INVALID');
            [$name,$relative]=$item;
            if(!self::basename_valid($name))throw new RuntimeException('MAD4B_MODULE_BASENAME_INVALID');
            if(isset($defer[$name]))continue;
            if($relative===null)$path=WPMU_PLUGIN_DIR.'/'.$name;
            else{
                if(!is_string($relative)||!preg_match('~^mad4b-(?:commerce|platform)/modules/[a-z-]+/[a-zA-Z0-9._-]+\.php$~D',$relative))
                    throw new RuntimeException('MAD4B_PLUGIN_MODULE_PATH_INVALID');
                $legacy=WPMU_PLUGIN_DIR.'/'.$name;
                $path=is_file($legacy)?$legacy:WP_CONTENT_DIR.'/plugins/'.$relative;
            }
            if(!is_file($path)||!is_readable($path))throw new RuntimeException('MAD4B_ORDERED_MODULE_MISSING:'.$name);
            $plan[]=$path;
        }
        return $plan;
    }
    // Preserve the original portable order and optional-file semantics. This
    // never treats a canonical map entry or mere installation as tenant consent.
    public static function portable(array $names): array {
        $plan=[];$seen=[];
        foreach($names as $name){
            if(!self::basename_valid($name)||isset($seen[$name]))throw new RuntimeException('MAD4B_PORTABLE_MODULE_RECORD_INVALID');
            $seen[$name]=true;
            $file=WPMU_PLUGIN_DIR.'/portable-modules/'.$name;
            if(is_file($file)&&is_readable($file))$plan[]=$file;
        }
        return $plan;
    }
    /**
     * Prepare an exact-byte path replacement for an already selected portable
     * module. Caller supplies independently reviewed source digests; this is
     * not a release grant, feature decision or installation operation.
     * Not called by either live loader.
     */
    public static function portable_transition(array $names, array $entries, array $manifest, array $reviewed): array {
        if(!class_exists('MAD4B_MU_Map_Contract_V1',false)
            || !MAD4B_MU_Map_Contract_V1::verify($entries,$manifest))
            throw new RuntimeException('MAD4B_TRANSITION_MAP_INVALID');
        $index=array_column($entries,1,0);
        $original=self::portable($names);
        $selected=array_fill_keys($names,true);
        $present=array_fill_keys(array_map('basename',$original),true);
        $included=array_fill_keys(get_included_files(),true);
        $replacements=[];
        foreach($reviewed as $name=>$digest){
            if(!self::basename_valid($name)||!isset($selected[$name],$present[$name],$index[$name])
                || !is_string($digest)||preg_match('/^[a-f0-9]{64}$/D',$digest)!==1)
                throw new RuntimeException('MAD4B_TRANSITION_NOT_SELECTED');
            $relative=$index[$name];
            if(!str_starts_with($relative,'mad4b-platform/modules/')||basename($relative)!==$name)
                throw new RuntimeException('MAD4B_TRANSITION_OWNER_INVALID');
            $legacy=WPMU_PLUGIN_DIR.'/portable-modules/'.$name;
            $canonical=WP_CONTENT_DIR.'/plugins/'.$relative;
            if(file_exists(WPMU_PLUGIN_DIR.'/'.$name)||is_link(WPMU_PLUGIN_DIR.'/'.$name)
                ||is_link($legacy)||is_link($canonical)
                ||!is_file($canonical)||!is_readable($canonical)
                ||realpath($legacy)!==$legacy||realpath($canonical)!==$canonical)
                throw new RuntimeException('MAD4B_TRANSITION_PATH_CONFLICT');
            if(isset($included[$legacy])||isset($included[$canonical]))
                throw new RuntimeException('MAD4B_TRANSITION_ALREADY_LOADED');
            $a=hash_file('sha256',$legacy);$b=hash_file('sha256',$canonical);
            if(!is_string($a)||!is_string($b)||!hash_equals($digest,$a)||!hash_equals($digest,$b))
                throw new RuntimeException('MAD4B_TRANSITION_DIGEST_MISMATCH');
            $replacements[$legacy]=$canonical;
        }
        return array_map(static fn($path)=>$replacements[$path]??$path,$original);
    }
}
