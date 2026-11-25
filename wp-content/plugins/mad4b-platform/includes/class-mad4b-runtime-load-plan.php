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
}
