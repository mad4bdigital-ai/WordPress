<?php
// Isolated diagnostic regression: no WordPress bootstrap, grants, or mutations.
$root = sys_get_temp_dir().'/mad4b-tree-fixture-'.bin2hex(random_bytes(8));
mkdir($root, 0700);
mkdir($root.'/sample', 0700);
define('ABSPATH', $root.'/');
define('WP_PLUGIN_DIR', $root);
require $argv[1] ?? dirname(__DIR__).'/wp-content/plugins/mad4b-provider-qualification-bridge/includes/class-mad4b-scp-provider-auto-qualification.php';
function check_observation($condition, $label) {
    if (!$condition) throw new RuntimeException($label);
    echo "PASS ".$label.PHP_EOL;
}
try {
    file_put_contents($root.'/sample/sample.php', "<?php\n// Version: 1.2.7\n");
    file_put_contents($root.'/sample/part.php', "<?php\n// A\n");
    $assessment = ['provider_id'=>'fixture','available'=>true,'artifact'=>[
        'installed_artifact_observation'=>[
            'contract'=>'mad4b.provider-installed-artifact.v1','bound'=>true,
            'state'=>'exact_active_plugin_observed','plugin_file'=>'sample/sample.php',
            'main_file_sha256'=>hash_file('sha256',$root.'/sample/sample.php')
        ]],
        'capabilities'=>[
            'read'=>['mounted_abilities'=>['fixture/read'],'risk'=>'read','structural_compatible'=>true],
            'write'=>['mounted_abilities'=>['fixture/write'],'risk'=>'write','structural_compatible'=>true,'artifact_authority_bound'=>false]
        ]
    ];
    $p = MAD4B_SCP_Provider_Auto_Qualification::plan($assessment);
    $t = $p['release_tree_observation'];
    check_observation($t['state']==='ACTIVE_PLUGIN_TREE_OBSERVED' && $t['file_count']===2,'complete_tree');
    $same = MAD4B_SCP_Provider_Auto_Qualification::plan($assessment);
    check_observation($same['release_tree_observation']['tree_sha256']===$t['tree_sha256'],'stable_identity');
    file_put_contents($root.'/sample/part.php', "<?php\n// B\n");
    $q = MAD4B_SCP_Provider_Auto_Qualification::plan($assessment);
    check_observation($q['release_tree_observation']['tree_sha256']!==$t['tree_sha256'],'same_version_content_change');
    check_observation($q['capabilities']===$p['capabilities'] && $q['runtime_authorized_by_this_plan']===false && $t['release_certified']===false && $t['installation_authorized']===false,'original_authority_unchanged');
    symlink($root.'/sample/part.php',$root.'/sample/alias.php');
    $r = MAD4B_SCP_Provider_Auto_Qualification::plan($assessment);
    check_observation($r['release_tree_observation']['state']==='ACTIVE_PLUGIN_TREE_UNAVAILABLE_OR_CHANGED','symlink_rejected');
    unlink($root.'/sample/alias.php');
    $assessment['artifact']['installed_artifact_observation']['main_file_sha256']=str_repeat('0',64);
    $r = MAD4B_SCP_Provider_Auto_Qualification::plan($assessment);
    check_observation($r['release_tree_observation']['state']==='ACTIVE_PLUGIN_TREE_UNAVAILABLE','identity_mismatch_rejected');
} finally {
    foreach (['alias.php','part.php','sample.php'] as $file) {
        if (file_exists($root.'/sample/'.$file)||is_link($root.'/sample/'.$file)) unlink($root.'/sample/'.$file);
    }
    rmdir($root.'/sample'); rmdir($root);
}
