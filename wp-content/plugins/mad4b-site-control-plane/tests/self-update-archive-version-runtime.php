<?php
/** Read-only archive verifier regression: canonical and legacy version fields. */
define('ABSPATH', __DIR__);
class WP_Error {
    public $code; public $message; public $data;
    public function __construct($code, $message='', $data=[]) {
        $this->code=$code; $this->message=$message; $this->data=$data;
    }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-self-update.php';
function version_check($condition,$message) {
    if (!$condition) { fwrite(STDERR,$message.PHP_EOL); exit(1); }
}
$verify=new ReflectionMethod(MAD4B_SCP_Self_Update::class,'verify_archive');
if (PHP_VERSION_ID < 80100) $verify->setAccessible(true);
$target=['version'=>'0.4.130','source_commit_sha'=>str_repeat('1',40),
    'build_fingerprint'=>str_repeat('2',64),'package_manifest_digest'=>str_repeat('3',64)];
$base=['contract'=>'mad4b.build-provenance.v1']+array_diff_key($target,['version'=>true]);
$cases=[
    'canonical match'=>[['control_plane_version'=>'0.4.130'],true],
    'canonical mismatch'=>[['control_plane_version'=>'0.4.129'],false],
    'canonical wrong type'=>[['control_plane_version'=>130],false],
    'legacy match'=>[['version'=>'0.4.130'],true],
    'legacy mismatch'=>[['version'=>'0.4.129'],false],
    'conflicting aliases'=>[['control_plane_version'=>'0.4.130','version'=>'0.4.129'],false],
];
foreach($cases as $name=>[$fields,$expected]) {
    $path=tempnam(sys_get_temp_dir(),'mad4b-archive-version-');
    try {
        $z=new ZipArchive();
        version_check($z->open($path,ZipArchive::OVERWRITE)===true,'fixture ZIP failed');
        $z->addFromString('mad4b-site-control-plane/mad4b-site-control-plane.php','<?php /* fixture */');
        $z->addFromString('mad4b-site-control-plane/MAD4B-BUILD-PROVENANCE.json',json_encode($base+$fields));
        $z->close();
        $actual=$verify->invoke(null,$path,$target+['archive_sha256'=>hash_file('sha256',$path)]);
        version_check($expected?is_array($actual):($actual instanceof WP_Error&&$actual->code==='mad4b_self_update_provenance_version_mismatch'),$name);
    } finally { unlink($path); }
}
echo 'PASS: '.count($cases).' archive version checks'.PHP_EOL;
