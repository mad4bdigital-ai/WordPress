<?php
/** Shared local media providers. Independent of frontend, Commerce or Central. */
defined('ABSPATH') || exit;
final class MAD4B_Local_Media_Integrity_Loader_V1 {
    public static function boot(): array {
        $result=[];
        foreach ([
            'MAD4B_Gallery_Resolution_Engine_V1'=>'mad4b-gallery-resolution-engine.php',
            'MAD4B_Media_Visual_Lineage_V1'=>'mad4b-media-visual-lineage-v1.php',
        ] as $symbol=>$file) {
            if (class_exists($symbol,false)) {$result[$symbol]='existing_owner';continue;}
            if (!is_readable(__DIR__.'/'.$file)) {$result[$symbol]='file_missing';continue;}
            require_once __DIR__.'/'.$file;
            $result[$symbol]=class_exists($symbol,false)?'loaded':'symbol_missing_after_load';
        }
        return $result;
    }
}
