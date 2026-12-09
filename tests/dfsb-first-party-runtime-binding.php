<?php
require_once dirname(__DIR__) . '/wp-content/plugins/dynamic-filter-seo-bridge/includes/Diagnostics/BuildIdentity.php';
use DynamicFilterSEOBridge\Diagnostics\BuildIdentity;
function check($result, $message) {
    if (!$result) { throw new RuntimeException($message); }
}
$match = new ReflectionMethod(BuildIdentity::class, 'matchesFirstPartyBinding');
$source = str_repeat('a', 40);
$tree = str_repeat('b', 40);
$embedded = str_repeat('c', 64);
$manifest = str_repeat('d', 64);
$archive = str_repeat('e', 64);
$identity = ['valid'=>true, 'installed_content_valid'=>true, 'provenance_complete'=>true,
    'exact_build_reason'=>'ok','git_sha'=>$source,'tree_sha'=>$tree,'plugin_version'=>'0.4.20',
    'embedded_identity_sha256'=>$embedded,'installed_content_manifest_sha256'=>$manifest,
    'installed_content_file_count'=>8,'package_provenance_present'=>false];
$binding = ['contract'=>'mad4b.first-party-repository-verdict-binding.v1',
    'repository'=>'mad4bdigital-ai/WordPress','plugin'=>'dynamic-filter-seo-bridge',
    'source_sha'=>$source,'tree_sha'=>$tree,'version'=>'0.4.20',
    'embedded_identity_sha256'=>$embedded,'installed_manifest_sha256'=>$manifest,
    'archive_sha256'=>$archive,'repository_verdict_sha256'=>str_repeat('f',64),
    'repository_verdict_run_id'=>1,'critical_check_count'=>1,'installed_file_count'=>8,
    'review_only'=>true,'authorizing'=>false];
check($match->invoke(null,$identity,$binding), 'exact verified binding not accepted');
foreach (['source_sha','tree_sha','version','embedded_identity_sha256','installed_manifest_sha256',
    'installed_file_count','repository','plugin','repository_verdict_run_id','critical_check_count',
    'archive_sha256','repository_verdict_sha256','contract'] as $field) {
    $wrong=$binding; $wrong[$field]='mismatch';
    check(!$match->invoke(null,$identity,$wrong), 'accepted mismatch: '.$field);
}
foreach (['valid','installed_content_valid','provenance_complete'] as $field) {
    $wrong=$identity; $wrong[$field]=false;
    check(!$match->invoke(null,$wrong,$binding),'accepted invalid installed state: '.$field);
}
$wrong=$identity; $wrong['package_provenance_present']=true;
$wrong['package_provenance_valid']=true; $wrong['package_sha256']=str_repeat('1',64);
check(!$match->invoke(null,$wrong,$binding),'contradictory receipt accepted');
$wrong['package_sha256']=$archive;
check($match->invoke(null,$wrong,$binding),'matching detached receipt refused');
$wrong=$binding; $wrong['authorizing']=true;
check(!$match->invoke(null,$identity,$wrong),'authority assertion accepted');
$pathCheck=new ReflectionMethod(BuildIdentity::class,'trustedBindingPath');
$tmp=tempnam(sys_get_temp_dir(),'dfsb-binding-');
try {
    file_put_contents($tmp,json_encode($binding));
    chmod($tmp,0666);
    check(!$pathCheck->invoke(null,$tmp),'web-writable file accepted');
    chmod($tmp,0644);
    check(!$pathCheck->invoke(null,$tmp),'file under writable temp directory accepted');
    check(!$pathCheck->invoke(null,$tmp.'.missing'),'missing file accepted');
} finally { unlink($tmp); }
echo "DFSB_FIRST_PARTY_RUNTIME_BINDING: PASS\n";
