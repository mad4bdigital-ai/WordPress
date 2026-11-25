<?php
/** Fixed native declaration observation. Never invoke installers or migrations. */
// Parse a narrow PHP declaration grammar as text. Never evaluate accessor code.
function mad4b_static_declaration_tokens(string $text): string {
    $out='';
    foreach(token_get_all('<?php '.$text) as $token){
        if(is_array($token)){
            if(in_array($token[0],[T_OPEN_TAG,T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))continue;
            $out.=$token[1];
        }else $out.=$token;
    }
    return $out;
}
function mad4b_static_declaration_names(string $method,string $helper=''): ?array {
    $m=mad4b_static_declaration_tokens($method);
    $prefix='';
    if($helper!==''){
        $h=mad4b_static_declaration_tokens($helper);
        if(!preg_match('~^privatestaticfunctiontable\(\$suffix\)\{global\$wpdb;return\$wpdb->prefix\.\x27([A-Za-z0-9_]+)\x27\.\$suffix;\}$~D',$h,$match))return null;
        $prefix=$match[1];
    }
    if(!preg_match('~^publicstaticfunction(?:tables|names)\(\)\{(?:global\$wpdb;)?return(array\((.*)\)|\[(.*)\]);\}$~D',$m,$match))return null;
    $body=$match[2]!==''?$match[2]:($match[3]??'');
    if($body==='')return null;
    $pattern=$helper===''?
        '~^\x27([A-Za-z0-9_]+)\x27=>\$wpdb->prefix\.\x27([A-Za-z0-9_]+)\x27(?:,|$)~':
        '~^\x27([A-Za-z0-9_]+)\x27=>self::table\(\x27([A-Za-z0-9_]+)\x27\)(?:,|$)~';
    $out=[];$keys=[];
    while($body!==''){
        if(!preg_match($pattern,$body,$row)||isset($keys[$row[1]]))return null;
        $keys[$row[1]]=true;$out[]=$prefix.$row[2];$body=substr($body,strlen($row[0]));
    }
    if(count($out)!==count(array_unique($out)))return null;
    sort($out,SORT_STRING);
    return $out;
}
function mad4b_static_method_text(ReflectionMethod $r,array $lines,string $file): ?string {
    if($r->getFileName()!==$file||!$r->isStatic()||$r->getStartLine()<1||$r->getEndLine()<$r->getStartLine())return null;
    return implode('',array_slice($lines,$r->getStartLine()-1,$r->getEndLine()-$r->getStartLine()+1));
}
// END STATIC DECLARATION HELPERS
global $wpdb;
require_once ABSPATH.'wp-admin/includes/plugin.php';
$plugins=get_plugins();
$providers=[];
$register=static function($id,$component,$method,$names,$file,$extra=[])use(&$providers,$plugins,$wpdb){
    if(!is_array($names)||!is_string($file)||!is_file($file))return;
    $tables=[];
    foreach($names as $name){
        if(!is_string($name)||strpos($name,$wpdb->prefix)!==0||!preg_match('/^[A-Za-z0-9_]+$/D',$name))return;
        $tables[]=substr($name,strlen($wpdb->prefix));
    }
    $tables=array_values(array_unique($tables));sort($tables,SORT_STRING);
    $entries=[];
    foreach($plugins as $key=>$plugin){
        if(dirname($key)===$component)$entries[]=['plugin_file'=>$key,'version'=>$plugin['Version'],'active'=>is_plugin_active($key)];
    }
    $providers[]=array_merge(['provider'=>$id,'component'=>$component,'method'=>$method,'tables'=>$tables,
        'source_sha256'=>hash_file('sha256',$file),'plugin_entries'=>$entries,
        'declaration_observed'=>true,'migration_executed'=>false],$extra);
};
if(is_callable([$wpdb,'tables'])){
    $names=array_values(array_filter($wpdb->tables('all'),static fn($t)=>is_string($t)&&strpos($t,$wpdb->prefix)===0));
    $register('wordpress-core','wordpress-core','wpdb::tables',$names,(new ReflectionClass($wpdb))->getFileName());
}
// Known native declaration locations only. Parse static grammar, never call
// a plugin accessor or installer. Whole-file drift remains separately visible.
$pins=['MAD4B_SCP_Schema'=>'83eb202eff1fc6f1e79655d47b261c2c8ec97d03f7c8bded1c9ab299e884ba88','MAD4B_SCP_Local_OAuth_Store'=>'4a2be730db9f15a4a11de4f29757c04c1b1a8ddab2585dea35eacb5752d2d6cf','MAD4B_Hub_Canonical_Store'=>'0095419a31d50d9eb8a57f1492dbf65a7dc6f5ec0427545fc1e3909339d5fb19','MAD4B_Tenant_Sparse_Store'=>'a02038d453faec5a674141bb8fc714a4a5362e9f1de6dd3ff0381d6dcef38f0e'];
foreach([
    ['MAD4B_SCP_Schema','tables','mad4b-site-control-plane'],
    ['MAD4B_SCP_Local_OAuth_Store','tables','mad4b-site-control-plane'],
    ['MAD4B_Hub_Canonical_Store','tables','mad4b-content-hub'],
    ['MAD4B_Tenant_Sparse_Store','names','mad4b-tenant-sync']
] as [$class,$method,$component]){
    if(!class_exists($class,false)||!is_callable([$class,$method]))continue;
    $r=new ReflectionMethod($class,$method);
    $file=$r->getFileName();
    $root=realpath(WP_PLUGIN_DIR.'/'.$component);
    if(!$root||!is_string($file)||!str_starts_with($file,$root.'/')||!$r->isStatic()||$r->getNumberOfRequiredParameters()!==0)continue;
    $before=hash_file('sha256',$file);
    $lines=file($file);
    if(!is_array($lines))continue;
    $body=mad4b_static_method_text($r,$lines,$file);
    $helper='';
    if($class==='MAD4B_Tenant_Sparse_Store'){
        if(!method_exists($class,'table'))continue;
        $helper=mad4b_static_method_text(new ReflectionMethod($class,'table'),$lines,$file);
    }
    $after=hash_file('sha256',$file);
    $names=$body!==null&&$helper!==null&&$before===$after?mad4b_static_declaration_names($body,$helper):null;
    if($names===null){
        $providers[]=['provider'=>$class,'component'=>$component,'method'=>$method,
            'tables'=>[],'source_sha256'=>$after,'plugin_entries'=>[],
            'declaration_observed'=>false,'migration_executed'=>false,
            'reason'=>'STATIC_DECLARATION_UNSUPPORTED_OR_SOURCE_CHANGED'];
        continue;
    }
    $register($class,$component,$method,array_map(static fn($n)=>$wpdb->prefix.$n,$names),$file,[
        'observation_kind'=>'static_declaration_grammar',
        'declaration_sha256'=>hash('sha256',mad4b_static_declaration_tokens($body).'|'.mad4b_static_declaration_tokens($helper)),
        'reviewed_full_source_matches'=>$after===$pins[$class],
        'accessor_executed'=>false,
        'migration_authority_verified'=>false
    ]);
}
echo wp_json_encode(['contract'=>'mad4b.database.native-declarations.v1',
    'site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'origin'=>untrailingslashit(home_url()),
    'environment'=>wp_get_environment_type(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),
    'providers'=>$providers,'read_only'=>true,'authorizing'=>false]);
