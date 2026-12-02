<?php
/** Bounded, observational effect receipts. No SQL text or callback IDs exported. */
final class MAD4B_Architecture_Runtime_Effects {
    private array $sql=[];
    private array $before=[];
    private bool $active=false;
    private bool $truncated=false;
    private bool $hookIncomplete=false;
    private int $total=0;
    public function __construct(private MAD4B_Architecture_Runtime_Stack $stack){}
    public static function classifySQL(string $sql):string{
        // Deliberately conservative: a verb is not proof of side-effect freedom.
        if(strlen($sql)>1048576)return 'UNRESOLVED';
        if(preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i',$sql))return 'MUTATION_VERB';
        if(preg_match('/^\s*(CREATE|ALTER|DROP|TRUNCATE|RENAME|GRANT|REVOKE|LOAD)\b/i',$sql))return 'SCHEMA_OR_ADMIN_VERB';
        if(preg_match('/^\s*(CALL|SET|LOCK|UNLOCK|BEGIN|START|COMMIT|ROLLBACK|SAVEPOINT|RELEASE)\b/i',$sql))return 'CONTROL_OR_SESSION_VERB';
        if(preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)){
            if(preg_match('/\b(INTO\s+(OUTFILE|DUMPFILE)|FOR\s+UPDATE|LOCK\s+IN\s+SHARE\s+MODE|GET_LOCK\s*\(|RELEASE_LOCK\s*\()|;\s*\S/i',$sql))return 'UNRESOLVED';
            return 'READ_VERB';
        }
        return 'UNRESOLVED';
    }
    private function hookInventory(array $filters):array{
        $out=[];$count=0;
        foreach($filters as $hook=>$object){
            if(!is_object($object)||!is_array($object->callbacks??null)){$this->hookIncomplete=true;continue;}
            foreach($object->callbacks as $priority=>$entries)foreach($entries as $id=>$entry){
                if(++$count>20000){$this->hookIncomplete=true;return $out;}
                // IDs are private in-memory comparison keys only.
                $key=hash('sha256',serialize([$hook,$priority,$id]));
                $out[$key]=(int)($entry['accepted_args']??0);
            }
        }
        return $out;
    }
    public function begin(array $filters):void{
        if($this->active)return;
        $this->before=$this->hookInventory($filters);$this->active=true;
    }
    public function observeSQL(string $sql,array $frames,string $driverResult='UNKNOWN'):void{
        if(!$this->active)return;
        if($this->total>=2000){$this->truncated=true;return;}
        $this->total++;
        $kind=self::classifySQL($sql);
        $driverResult=in_array($driverResult,['RESULT','SUCCESS_FLAG','FAILURE_FLAG'],true)?$driverResult:'UNKNOWN';
        // Bind the nearest observed provider callable, not the query arguments.
        $sample=$this->stack->capture($frames);
        $nearest=$sample['frames'][0]??null;
        $source=$nearest?array_intersect_key($nearest,array_flip(['path','blob','symbol'])):null;
        $key=json_encode([$kind,$driverResult,$source]);
        if(!isset($this->sql[$key])){
            if(count($this->sql)>=250){$this->truncated=true;return;}
            $this->sql[$key]=['kind'=>$kind,'driver_result'=>$driverResult,'source'=>$source,'count'=>0];
        }
        $this->sql[$key]['count']++;
    }
    public function finish(array $filters):array{
        if(!$this->active)throw new LogicException('observation not started');
        $after=$this->hookInventory($filters);
        $changed=0;
        foreach(array_intersect_key($after,$this->before) as $key=>$value)if($value!==$this->before[$key])$changed++;
        return ['sql'=>['total'=>$this->total,'groups'=>array_values($this->sql),'truncated'=>$this->truncated,
                'lane'=>'wpdb_post_driver_log','certifies_commit'=>false],
            'hooks'=>['before'=>count($this->before),'after'=>count($after),'added'=>count(array_diff_key($after,$this->before)),
                'removed'=>count(array_diff_key($this->before,$after)),'changed'=>$changed,'complete'=>!$this->hookIncomplete,
                'certifies_full_history'=>false],
            'coverage_complete'=>false,'authorizing'=>false,'read_only_certified'=>false];
    }
}
