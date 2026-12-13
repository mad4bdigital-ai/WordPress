<?php
/** Read-only counters: exact SQL shape, output parity and fresh/fallback reads. */
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
final class MAD4B_SCP_Schema {
    public static function tables() {
        return array('agents'=>'test_agents','subjects'=>'test_subjects','grants'=>'test_grants');
    }
}
final class CountsFixtureDB {
    public $agents=array();
    public $subjects=array();
    public $grants=array();
    public $combined_calls=0;
    public $scalar_calls=0;
    public $mode='normal';
    public function values() {
        $enabled=static function($rows){return count(array_filter($rows,static function($s){return 'enabled'===$s;}));};
        $wild=count(array_filter($this->grants,static function($name){return null!==$name&&(strpos($name,'*')!==false||strpos($name,'?')!==false);}));
        return array('enabled_agents'=>$enabled($this->agents),'enabled_subjects'=>$enabled($this->subjects),'grants'=>count($this->grants),'wildcard_grants'=>$wild);
    }
    public function get_row($sql,$mode) {
        ++$this->combined_calls;
        $expected="SELECT (SELECT COUNT(*) FROM test_agents WHERE status='enabled') AS enabled_agents, (SELECT COUNT(*) FROM test_subjects WHERE status='enabled') AS enabled_subjects, g.grants, g.wildcard_grants FROM (SELECT COUNT(*) AS grants, COUNT(CASE WHEN ability_name LIKE '%*%' OR ability_name LIKE '%?%' THEN 1 END) AS wildcard_grants FROM test_grants) g";
        if($sql!==$expected||ARRAY_A!==$mode)throw new RuntimeException('unexpected SQL');
        if('error'===$this->mode)return null;
        $row=array_map('strval',$this->values());
        if('partial'===$this->mode)unset($row['wildcard_grants']);
        return $row;
    }
    public function get_var($sql) {
        ++$this->scalar_calls;
        $map=array("SELECT COUNT(*) FROM test_agents WHERE status='enabled'"=>'enabled_agents',"SELECT COUNT(*) FROM test_subjects WHERE status='enabled'"=>'enabled_subjects',"SELECT COUNT(*) FROM test_grants"=>'grants',"SELECT COUNT(*) FROM test_grants WHERE ability_name LIKE '%*%' OR ability_name LIKE '%?%'"=>'wildcard_grants');
        if(!isset($map[$sql]))throw new RuntimeException('unexpected fallback SQL');
        if('error'===$this->mode&&'enabled_subjects'===$map[$sql])return null;
        return (string)$this->values()[$map[$sql]];
    }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-agent-registry.php';
$wpdb=new CountsFixtureDB();
function verify_counts($expected,$combined,$scalar) {
    global $wpdb;
    $wpdb->combined_calls=$wpdb->scalar_calls=0;
    if(MAD4B_SCP_Agent_Registry::counts()!==$expected||$wpdb->combined_calls!==$combined||$wpdb->scalar_calls!==$scalar)throw new RuntimeException('counter parity or query count failed');
}
verify_counts(array('enabled_agents'=>0,'enabled_subjects'=>0,'grants'=>0,'wildcard_grants'=>0),1,0);
$wpdb->agents=array('enabled','disabled','enabled');
$wpdb->subjects=array('enabled','disabled');
$wpdb->grants=array('mad4b/read','mad4b/*','x?y','*?',null);
verify_counts(array('enabled_agents'=>2,'enabled_subjects'=>1,'grants'=>5,'wildcard_grants'=>3),1,0);
$wpdb->grants=array('mad4b/read','x_y','x%y');
verify_counts(array('enabled_agents'=>2,'enabled_subjects'=>1,'grants'=>3,'wildcard_grants'=>0),1,0);
$wpdb->grants[]='*?';
$wpdb->mode='partial';
verify_counts(array('enabled_agents'=>2,'enabled_subjects'=>1,'grants'=>4,'wildcard_grants'=>1),1,4);
$wpdb->mode='error';
verify_counts(array('enabled_agents'=>2,'enabled_subjects'=>0,'grants'=>4,'wildcard_grants'=>1),1,4);
$wpdb->mode='normal';
verify_counts(array('enabled_agents'=>2,'enabled_subjects'=>1,'grants'=>4,'wildcard_grants'=>1),1,0);
echo "AUTHORITY_REGISTRY_COUNTS: PASS (6 cases; normal queries 4 to 1)\n";
