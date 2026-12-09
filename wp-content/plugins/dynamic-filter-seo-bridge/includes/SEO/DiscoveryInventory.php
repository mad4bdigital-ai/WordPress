<?php
namespace DynamicFilterSEOBridge\SEO;

/** Durable derived inventory; rows do not confer publication authority. */
final class DiscoveryInventory {
    private const STATE='0000000000000000000000000000000000000000000000000000000000000000';
    private const PAGE=200;
    private $db;
    private $table;
    private $exists=null;

    public function __construct($db){
        $prefix=(string)($db->prefix??'');
        if(!preg_match('/^[A-Za-z0-9_]+$/D',$prefix)||strlen($prefix.'dfsb_discovery')>64)throw new \RuntimeException('invalid_discovery_table_prefix');
        $this->db=$db;$this->table=$prefix.'dfsb_discovery';
    }
    private function scope(string $profile,string $revision):string{return hash('sha256',$profile."\0".$revision);}
    private function profile(string $id):string{return hash('sha256',$id);}
    private function sql(string $sql,array $args=[]):string{
        return $args?$this->db->prepare($sql,$args):$sql;
    }
    private function write(string $sql,array $args=[]):void{
        if($this->db->query($this->sql($sql,$args))===false)throw new \RuntimeException('discovery_database_write_failed');
    }
    private function rows(string $sql,array $args=[]):array{
        $rows=$this->db->get_results($this->sql($sql,$args),'ARRAY_A');
        if(!is_array($rows)||!empty($this->db->last_error))throw new \RuntimeException('discovery_database_read_failed');
        return $rows;
    }
    public function available():bool{
        if($this->exists===null){
            $found=$this->db->get_var($this->sql('SHOW TABLES LIKE %s',[$this->db->esc_like($this->table)]));
            $this->exists=$found===$this->table;
        }
        return $this->exists;
    }
    private function install():void{
        if($this->available())return;
        $this->write("CREATE TABLE IF NOT EXISTS `{$this->table}` (
            scope_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            profile_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            signature_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            cycle_id BIGINT UNSIGNED NOT NULL,
            payload LONGTEXT NOT NULL,
            PRIMARY KEY (scope_key,signature_key),
            KEY profile_scope (profile_key,scope_key),
            KEY scope_cycle (scope_key,cycle_id)
        ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4");
        $this->exists=null;
        if(!$this->available())throw new \RuntimeException('discovery_schema_unavailable');
    }
    public function state(string $profile,string $revision):?array{
        if(!$this->available())return null;
        $rows=$this->rows("SELECT payload FROM `{$this->table}` WHERE scope_key=%s AND signature_key=%s",[$this->scope($profile,$revision),self::STATE]);
        if(!$rows)return null;
        $state=json_decode($rows[0]['payload'],true);
        if(!is_array($state)||!is_int($state['window']??null)||!is_int($state['cycle']??null))throw new \RuntimeException('invalid_discovery_state');
        return $state;
    }
    private function insertRows(string $scope,string $profile,int $cycle,array $signatures):void{
        foreach(array_chunk($signatures,self::PAGE) as $batch){
            $values=[];$args=[];
            foreach($batch as $signature){
                if(!is_string($signature)||$signature==='')continue;
                $values[]='(%s,%s,%s,%d,%s)';
                array_push($args,$scope,$profile,hash('sha256',strtolower($signature)),$cycle,$signature);
            }
            if($values)$this->write("INSERT INTO `{$this->table}` (scope_key,profile_key,signature_key,cycle_id,payload) VALUES ".implode(',',$values)." ON DUPLICATE KEY UPDATE cycle_id=VALUES(cycle_id),payload=VALUES(payload)",$args);
        }
    }
    /** Acquire a native connection-scoped lock; advance cursor atomically with rows. */
    public function advance(string $profile,string $revision,callable $discover,array $legacy=[]):bool{
        $lock='dfsb_'.substr(hash('sha256',$this->table),0,40);
        if((string)$this->db->get_var($this->sql('SELECT GET_LOCK(%s,0)',[$lock]))!=='1')return false;
        $transaction=false;
        try{
            $this->install();
            $scope=$this->scope($profile,$revision);$profileKey=$this->profile($profile);
            $prior=$this->state($profile,$revision);
            $state=$prior??['window'=>0,'cycle'=>1,'completed_cycle'=>false];
            [$batch,$more]=$discover($state['window']);
            if(!is_array($batch)||!is_bool($more))throw new \RuntimeException('invalid_discovery_batch');
            $this->write('START TRANSACTION');$transaction=true;
            // Import previous transient only once; a successful full scan reconciles it.
            if($prior===null)$this->insertRows($scope,$profileKey,0,$legacy);
            $this->insertRows($scope,$profileKey,$state['cycle'],$batch);
            if(!$more){
                $this->write("DELETE FROM `{$this->table}` WHERE scope_key=%s AND signature_key<>%s AND cycle_id<>%d",[$scope,self::STATE,$state['cycle']]);
                $this->write("DELETE FROM `{$this->table}` WHERE profile_key=%s AND scope_key<>%s",[$profileKey,$scope]);
            }
            $next=['window'=>$more?$state['window']+1:0,'cycle'=>$more?$state['cycle']:$state['cycle']+1,'completed_cycle'=>!$more,'refresh_after'=>(string)($state['refresh_after']??self::STATE),'browser_after'=>(string)($state['browser_after']??self::STATE)];
            $this->write("INSERT INTO `{$this->table}` (scope_key,profile_key,signature_key,cycle_id,payload) VALUES (%s,%s,%s,%d,%s) ON DUPLICATE KEY UPDATE cycle_id=VALUES(cycle_id),payload=VALUES(payload)",[$scope,$profileKey,self::STATE,$next['cycle'],json_encode($next)]);
            $this->write('COMMIT');$transaction=false;
            return true;
        }finally{
            if($transaction)$this->db->query('ROLLBACK');
            $this->db->get_var($this->sql('SELECT RELEASE_LOCK(%s)',[$lock]));
        }
    }
    public function candidateCount(string $profile,string $revision):int{
        if(!$this->available())return 0;
        $rows=$this->rows("SELECT COUNT(*) AS total FROM {$this->table} WHERE scope_key=%s AND signature_key<>%s",[$this->scope($profile,$revision),self::STATE]);
        return max(0,(int)($rows[0]['total']??0));
    }

    /** Claim a rotating slice for real HTTP observation, not publication.
     * Share the discovery lock so a concurrent rescan cannot overwrite the
     * visit cursor. Never hold a DB lock while making network requests. */
    public function claimRefreshBatch(string $profile,string $revision,int $size=3,bool $browser=false):array{
        $cursor=$browser?'browser_after':'refresh_after';
        if(!$this->available())return [];
        $size=max(1,min(self::PAGE,$size));
        $lock='dfsb_'.substr(hash('sha256',$this->table),0,40);
        if((string)$this->db->get_var($this->sql('SELECT GET_LOCK(%s,0)',[$lock]))!=='1')return [];
        try{
            $state=$this->state($profile,$revision);
            if($state===null)return [];
            $scope=$this->scope($profile,$revision);
            $after=(string)($state[$cursor]??self::STATE);
            if(!preg_match('/^[a-f0-9]{64}$/D',$after))$after=self::STATE;
            $rows=$this->rows("SELECT signature_key,payload FROM {$this->table} WHERE scope_key=%s AND signature_key>%s ORDER BY signature_key ASC LIMIT %d",[$scope,$after,$size]);
            if(!$rows && $after!==self::STATE){
                $rows=$this->rows("SELECT signature_key,payload FROM {$this->table} WHERE scope_key=%s AND signature_key>%s ORDER BY signature_key ASC LIMIT %d",[$scope,self::STATE,$size]);
            }
            $state[$cursor]=count($rows)===$size?(string)$rows[count($rows)-1]['signature_key']:self::STATE;
            $this->write("UPDATE {$this->table} SET payload=%s WHERE scope_key=%s AND signature_key=%s",[json_encode($state),$scope,self::STATE]);
            return array_map(static fn($row)=>(string)$row['payload'],$rows);
        }finally{
            $this->db->get_var($this->sql('SELECT RELEASE_LOCK(%s)',[$lock]));
        }
    }

    /** Keyset paging: never fetch the whole inventory into PHP. */
    public function signatures(string $profile,string $revision):\Generator{
        if(!$this->available())return;
        $scope=$this->scope($profile,$revision);$after=self::STATE;
        while(true){
            $rows=$this->rows("SELECT signature_key,payload FROM `{$this->table}` WHERE scope_key=%s AND signature_key>%s ORDER BY signature_key ASC LIMIT %d",[$scope,$after,self::PAGE]);
            if(!$rows)return;
            foreach($rows as $row){$after=$row['signature_key'];yield (string)$row['payload'];}
            if(count($rows)<self::PAGE)return;
        }
    }
}
