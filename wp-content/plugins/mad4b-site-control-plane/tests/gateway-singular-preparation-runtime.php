<?php
/** Isolated input normalization regression; stop before any authority preparation. */
define('ABSPATH', __DIR__);
class WP_Error {
    public $code; public $message; function __construct($code,$message){$this->code=$code;$this->message=$message;}
}
class ObservedAbility extends Exception {}
class MAD4B_SCP_Capability_Descriptor_Registry {
    static function describe($name) { throw new ObservedAbility($name); }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-unified-capability-gateway.php';
function expect_input($input,$expected) {
    try {
        $result=MAD4B_SCP_Unified_Capability_Gateway::prepare($input);
        $actual=$result instanceof WP_Error ? $result->code : 'unexpected_result';
    } catch (ObservedAbility $e) { $actual=$e->getMessage(); }
    if ($actual!==$expected) throw new Exception('Expected '.$expected.'; got '.$actual);
}
expect_input(['ability_name'=>'mad4b/read-test'],'mad4b/read-test');
expect_input(['ability_names'=>['mad4b/batch'],'ability_name'=>'mad4b/ignored'],'mad4b/batch');
expect_input(['ability_names'=>[],'ability_name'=>'mad4b/ignored'],'mad4b_capability_gateway_abilities_required');
expect_input(['ability_name'=>str_repeat('a',181)],'mad4b_capability_gateway_abilities_required');
expect_input(['ability_name'=>['mad4b/read-test']],'mad4b_capability_gateway_abilities_required');
expect_input(['ability_name'=>'  '],'mad4b_capability_gateway_abilities_required');
expect_input(['ability_names'=>array_map('strval',range(1,17))],'mad4b_capability_gateway_prepare_too_large');
echo "PASS: 7 isolated normalization checks; no authority execution\n";
