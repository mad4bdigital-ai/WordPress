<?php
/** Verify that ability discovery, registration, and rollback declarations agree. */
if ( PHP_SAPI !== 'cli' ) exit(2);
define('ABSPATH', __DIR__ . '/');
class MAD4B_SCP_Adapter_Base {
    protected function add_ability($name, $label, $method, $permission, $schema=null, $surface='read', $readonly=true, ...$rest) {
        $GLOBALS['registered'][$name] = ['surface'=>$surface, 'readonly'=>$readonly];
    }
    protected function schema(array $properties, array $required=[]) {return ['properties'=>$properties, 'required'=>$required];}
    protected function json_value_schema(){return ['type'=>['string','number','boolean','array','object','null']];}
    protected function reversible_contract_for($name){return '';} 
}
require dirname(__DIR__) . '/includes/adapters/class-mad4b-scp-full-content-operations-adapter.php';
$adapter=new MAD4B_SCP_Full_Content_Operations_Adapter();
$adapter->register_abilities();
$inventory=$adapter->ability_names();
$declared=[];
foreach ($inventory as $surface=>$names) foreach($names as $name) {
    if(isset($declared[$name])) throw new RuntimeException('Duplicate inventory: '.$name);
    $declared[$name]=$surface;
}
$registered=$GLOBALS['registered']??[];
foreach($registered as $name=>$definition) {
    if(!isset($declared[$name]) || $declared[$name]!==$definition['surface']) throw new RuntimeException('Registration missing/misclassified in inventory: '.$name);
}
foreach($declared as $name=>$surface) if(!isset($registered[$name])) throw new RuntimeException('Inventory missing registration: '.$name);
$contracts=$adapter->reversible_contracts();
foreach($registered as $name=>$definition) if(!$definition['readonly'] && empty($contracts[$name])) throw new RuntimeException('Mutation missing reversible contract: '.$name);
foreach($contracts as $name=>$contract) if(!isset($registered[$name]) || $registered[$name]['readonly']) throw new RuntimeException('Rollback contract not bound to mutation: '.$name);
echo 'PASS '.count($registered).' abilities have registration/inventory/surface parity and reversible mutation contracts'.PHP_EOL;
