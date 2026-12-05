<?php
/** Resolve the existing Commerce-owned selection asset pairs as one cohort. */
defined('ABSPATH') || exit;
function mad4b_listing_selection_assets(string $kind): array {
    $groups=[
        'listing'=>['options.js','options.css'],
        'component'=>['components.lifecycle-2.0.0-20261111.js','components.css'],
    ];
    $files=$groups[$kind]??[];
    if(!$files)return [];
    $relative='legacy-mu-tree/listing-option-selection-assets/';
    $owner=WP_PLUGIN_DIR.'/mad4b-commerce/mad4b-commerce.php';
    $native=dirname($owner).'/'.$relative;
    $present=false;
    foreach($files as $file)if(file_exists($native.$file)||is_link($native.$file))$present=true;
    if(!$present&&!defined('WPMU_PLUGIN_DIR'))return [];
    $dir=$present?$native:WPMU_PLUGIN_DIR.'/listing-option-selection-assets/';
    $out=[];
    foreach($files as $file){
        $path=$dir.$file;
        if(!is_file($path)||!is_readable($path)||is_link($path))return [];
        $digest=hash_file('sha256',$path);
        if($digest===false)return [];
        $out[pathinfo($file,PATHINFO_EXTENSION)]=[
            'url'=>$present?plugins_url($relative.$file,$owner):content_url('mu-plugins/listing-option-selection-assets/'.$file),
            'version'=>$digest,
        ];
    }
    return $out;
}
