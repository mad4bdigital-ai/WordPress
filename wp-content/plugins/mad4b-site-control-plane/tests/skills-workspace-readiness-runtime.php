<?php
/* Hermetic behavioral coverage: local authoring is independent of managed catalog readiness. */
define('ABSPATH', __DIR__.'/');
require_once __DIR__.'/../includes/class-mad4b-scp-skills-admin-ui.php';
$cases = [
 [['editor_enabled'=>true,'storage_writable'=>true,'catalog_enabled'=>false],[], 'ready','not_enabled'],
 [['editor_enabled'=>true,'storage_writable'=>false,'catalog_enabled'=>true],['ready'=>false], 'storage_unavailable','verification_required'],
 [['editor_enabled'=>false,'storage_writable'=>true,'catalog_enabled'=>true],['ready'=>true,'build_identity_current'=>true], 'disabled','verified'],
 [['editor_enabled'=>true,'storage_writable'=>true,'catalog_enabled'=>true],['ready'=>true,'build_identity_current'=>false], 'ready','verification_required'],
];
foreach ($cases as [$status,$certificate,$local,$managed]) {
 $result=MAD4B_SCP_Skills_Admin_UI::workspace_readiness($status,$certificate);
 if($result['local_authoring']!==$local||$result['managed_catalog']!==$managed||$result['authorizing']!==false)throw new RuntimeException('Skills workspace policy regression');
}
echo "PASS Skills workspace independent runtime (4 cases)\n";
