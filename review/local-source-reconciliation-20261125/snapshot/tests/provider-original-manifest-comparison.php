<?php
// Isolated regression for original exact-version manifest comparison.
$root=sys_get_temp_dir().'/mad4b-manifest-fixture-'.bin2hex(random_bytes(8));
mkdir($root,0700); mkdir($root.'/sample',0700);
define('ABSPATH',$root.'/'); define('WP_PLUGIN_DIR',$root);
final class MAD4B_SCP_Provider_Contracts {
    public static $contracts=[];
    public static function get_for_version($provider,$version) {
        return self::$contracts[$provider][$version] ?? [];
    }
}
require $argv[1] ?? dirname(__DIR__).'/wp-content/plugins/mad4b-provider-qualification-bridge/includes/class-mad4b-scp-provider-auto-qualification.php';
function verify_case($ok,$label) {
    if (!$ok) throw new RuntimeException($label);
    echo 'PASS '.$label.PHP_EOL;
}
try {
    file_put_contents($root.'/sample/sample.php',"<?php\n// Version: 1.2.7\n");
    file_put_contents($root.'/sample/part.php',"<?php\n// A\n");
    $main=hash_file('sha256',$root.'/sample/sample.php');
    $part=hash_file('sha256',$root.'/sample/part.php');
    $a=['provider_id'=>'fixture','available'=>true,'artifact'=>['installed_artifact_observation'=>[
        'contract'=>'mad4b.provider-installed-artifact.v1','bound'=>true,
        'state'=>'exact_active_plugin_observed','plugin_file'=>'sample/sample.php',
        'installed_version'=>'1.2.7','main_file_sha256'=>$main]],
        'capabilities'=>['write'=>['mounted_abilities'=>['fixture/write'],'risk'=>'write','structural_compatible'=>true,'artifact_authority_bound'=>false]]];
    $read=static function() use (&$a) {
        return MAD4B_SCP_Provider_Auto_Qualification::plan($a);
    };
    $base=['version'=>'1.2.7','plugin_file'=>'sample/sample.php','critical_files'=>['sample.php'=>$main,'part.php'=>$part]];
    MAD4B_SCP_Provider_Contracts::$contracts=['fixture'=>['1.2.5'=>array_replace($base,['version'=>'1.2.5'])]];
    $p=$read(); $t=$p['release_tree_observation'];
    verify_case($t['source_tree_comparison']==='ORIGINAL_EXACT_VERSION_REFERENCE_MISSING','no_old_version_fallback');
    MAD4B_SCP_Provider_Contracts::$contracts['fixture']['1.2.7']=$base;
    $q=$read(); $c=$q['release_tree_observation']['original_manifest_comparison'];
    verify_case($c['state']==='ORIGINAL_MANIFEST_FULL_TREE_MATCH' && $c['full_tree_match'] && $c['matched_count']===2,'full_manifest_matches');
    verify_case(!$c['source_git_commit_verified'] && !$c['authorizing'] && $q['capabilities']===$p['capabilities'] && !$q['runtime_authorized_by_this_plan'],'no_authority_inference');
    MAD4B_SCP_Provider_Contracts::$contracts['fixture']['1.2.7']['critical_files']=['sample.php'=>$main];
    $c=$read()['release_tree_observation']['original_manifest_comparison'];
    verify_case($c['state']==='ORIGINAL_CRITICAL_FILES_MATCH_PARTIAL_COVERAGE' && !$c['full_tree_match'] && $c['uncovered_count']===1,'partial_not_full');
    MAD4B_SCP_Provider_Contracts::$contracts['fixture']['1.2.7']=$base;
    file_put_contents($root.'/sample/part.php',"<?php\n// B\n");
    $c=$read()['release_tree_observation']['original_manifest_comparison'];
    verify_case($c['state']==='ORIGINAL_MANIFEST_CONTENT_DRIFT' && $c['mismatched_count']===1,'same_version_content_drift');
    unlink($root.'/sample/part.php');
    $c=$read()['release_tree_observation']['original_manifest_comparison'];
    verify_case($c['missing_count']===1 && !$c['full_tree_match'],'missing_file');
    MAD4B_SCP_Provider_Contracts::$contracts['fixture']['1.2.7']['critical_files']=['../other.php'=>$main];
    verify_case($read()['release_tree_observation']['source_tree_comparison']==='ORIGINAL_MANIFEST_INVALID','invalid_manifest');
    MAD4B_SCP_Provider_Contracts::$contracts['fixture']['1.2.7']=array_replace($base,['plugin_file'=>'other/other.php']);
    verify_case($read()['release_tree_observation']['source_tree_comparison']==='ORIGINAL_EXACT_VERSION_REFERENCE_MISSING','wrong_plugin_rejected');
} finally {
    foreach (['sample.php','part.php'] as $f) if (is_file($root.'/sample/'.$f)) unlink($root.'/sample/'.$f);
    rmdir($root.'/sample'); rmdir($root);
}
