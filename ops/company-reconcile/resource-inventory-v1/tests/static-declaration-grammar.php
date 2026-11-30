<?php
$src=file_get_contents(dirname(__DIR__).'/database-provider-read.php');
$helpers=explode('// END STATIC DECLARATION HELPERS',$src,2)[0];
eval(substr($helpers,5));
$cases=[
 ["public static function tables(){global \$wpdb;return array('a'=>\$wpdb->prefix.'one','b'=>\$wpdb->prefix.'two',);}",'', ['one','two']],
 ["public static function names(){return ['x'=>self::table('maps')];}","private static function table(\$suffix){global \$wpdb;return \$wpdb->prefix.'tenant_'.\$suffix;}",['tenant_maps']],
 ["public static function tables(){global \$wpdb;danger();return ['a'=>\$wpdb->prefix.'one'];}",'',null],
 ["public static function tables(){global \$wpdb;return ['a'=>\$wpdb->prefix.'one','a'=>\$wpdb->prefix.'two'];}",'',null],
 ["public static function tables(){global \$wpdb;return ['a'=>\$wpdb->prefix.'one','b'=>\$wpdb->prefix.'one'];}",'',null],
 ["public static function names(){return ['x'=>self::table('maps')];}","private static function table(\$suffix){global \$wpdb;danger();return \$wpdb->prefix.'tenant_'.\$suffix;}",null],
 ["public static function tables(){global \$wpdb;return ['a'=>\$wpdb->prefix.'one'.\$suffix];}",'',null],
 ["public static function tables(){global \$wpdb;return ['a'=>\$wpdb->prefix.'one'];} evil();",'',null],
];
foreach($cases as $i=>[$body,$helper,$expected]){
    if(mad4b_static_declaration_names($body,$helper)!==$expected){fwrite(STDERR,"failed case ".$i."\n");exit(1);}
}
echo count($cases)." static grammar cases passed\n";
