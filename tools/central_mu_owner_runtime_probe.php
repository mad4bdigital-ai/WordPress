<?php
/** Read-only runtime owner probe; execute inside an already bootstrapped WordPress context. */
if (!defined('ABSPATH')) { fwrite(STDERR, "WORDPRESS_BOOT_REQUIRED\n"); exit(2); }
$map = [
 '426-mad4b-contact-form-delivery.php' => 'MAD4B_Company_Contact_Delivery',
 '431-mad4b-contact-premium-fields.php' => 'MAD4B_Contact_Premium_Fields',
 'mad4b-page-dependency-cache.php' => 'MAD4B_Page_Dependency_Cache',
 'mad4b-secondary-listing-lazy.php' => 'mad4b_secondary_grid_lazy_eligible',
];
$rows=[];
foreach ($map as $mu=>$symbol) {
 $isClass=str_starts_with($symbol,'MAD4B_');
 $loaded=$isClass?class_exists($symbol,false):function_exists($symbol);
 $reflection=$loaded?($isClass?new ReflectionClass($symbol):new ReflectionFunction($symbol)):null;
 $file=$reflection?$reflection->getFileName():null;
 $canonical=$file?realpath($file):false;
 $muPath=defined('WPMU_PLUGIN_DIR')?realpath(WPMU_PLUGIN_DIR.'/'.$mu):false;
 $rows[]=['mu_file'=>$mu,'symbol'=>$symbol,'loaded'=>$loaded,
   'owner'=>!$canonical?'not_loaded':($muPath&&$canonical===$muPath?'mu':
     (str_contains($canonical,'/wp-content/plugins/')?'native_plugin':'external')),
   'source_file'=>$canonical?:null,'retirement_authorized'=>false];
}
echo json_encode(['schema'=>'central-mu-runtime-owner.v1','rows'=>$rows,'retirement_authorized'=>0],JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT)."\n";
