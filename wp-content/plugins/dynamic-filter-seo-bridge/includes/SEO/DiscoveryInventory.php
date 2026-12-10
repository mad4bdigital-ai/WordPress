<?php
namespace DynamicFilterSEOBridge\SEO;

/** Durable derived inventory; rows do not confer publication authority. */
final class DiscoveryInventory {
    // Existing SQL schema; eligibility is valid until its scope/epoch changes.
    public const UNTIL_INVALIDATED=PHP_INT_MAX;
    private const STATE='0000000000000000000000000000000000000000000000000000000000000000';
    private const PAGE=200;
    private $db;
    private $table;
    private $exists=null;
    private $publicationExists=null;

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

    private function publicationTable():string{return $this->table.'_pub';}
    public function publicationAvailable():bool{
        if($this->publicationExists===null){
            $table=$this->publicationTable();
            if(strlen($table)>64)throw new \RuntimeException('invalid_publication_table_prefix');
            $found=$this->db->get_var($this->sql('SHOW TABLES LIKE %s',[$this->db->esc_like($table)]));
            $this->publicationExists=$found===$table;
        }
        return $this->publicationExists;
    }
    /** Called by the refresh worker, not public sitemap requests. */
    public function installPublicationIndex():void{
        if($this->publicationAvailable())return;
        $table=$this->publicationTable();
        $this->write("CREATE TABLE IF NOT EXISTS ".$table." (
            scope_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            signature_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            epoch_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            expires_at BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (scope_key,signature_key),
            KEY active_page (scope_key,epoch_key,signature_key,expires_at),
            KEY expiry (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4");
        $this->publicationExists=null;
        if(!$this->publicationAvailable())throw new \RuntimeException('publication_schema_unavailable');
    }
    public function recordEligibility(string $profile,string $revision,string $epoch,string $signature,int $expires,int $now):void{
        if(!$this->publicationAvailable())return;
        $table=$this->publicationTable();$scope=$this->scope($profile,$revision);
        $signatureKey=hash('sha256',strtolower($signature));
        if($expires<=$now){
            $this->write("DELETE FROM {$table} WHERE scope_key=%s AND signature_key=%s AND epoch_key=%s",[$scope,$signatureKey,$epoch]);
            return;
        }
        // Only discovered members may enter the shortlist. No duplicate URLs
        // created by repeated observations of the same signature.
        $this->write("INSERT INTO {$table} (scope_key,signature_key,epoch_key,expires_at)
            SELECT scope_key,signature_key,%s,%d FROM {$this->table}
            WHERE scope_key=%s AND signature_key=%s
            ON DUPLICATE KEY UPDATE epoch_key=VALUES(epoch_key),expires_at=VALUES(expires_at)",
            [$epoch,$expires,$scope,$signatureKey]);
    }
    /** A zero expiry is a settled negative decision, not a missing evaluation.
     * Reuse the existing index; no schema changes or additional queue. */
    public function pendingNativeBatch(string $profile,string $revision,string $epoch,int $size=200):array{
        if(!$this->available()||!$this->publicationAvailable())return [];
        $table=$this->publicationTable();
        $rows=$this->rows("SELECT d.payload FROM {$this->table} d
            LEFT JOIN {$table} p ON p.scope_key=d.scope_key AND p.signature_key=d.signature_key AND p.epoch_key=%s
            WHERE d.scope_key=%s AND d.signature_key<>%s
              AND (p.signature_key IS NULL OR (p.expires_at<>0 AND p.expires_at<>%d))
            ORDER BY d.signature_key ASC LIMIT %d",[$epoch,$this->scope($profile,$revision),self::STATE,self::UNTIL_INVALIDATED,max(1,min(self::PAGE,$size))]);
        return array_map(static fn($row)=>(string)$row['payload'],$rows);
    }
    public function recordNativeEvaluation(string $profile,string $revision,string $epoch,string $signature,bool $eligible):bool{
        if(!$this->publicationAvailable())return false;
        $table=$this->publicationTable();$scope=$this->scope($profile,$revision);
        $prior=$this->eligibilityExpiry($profile,$revision,$epoch,$signature)>time();
        $this->write("INSERT INTO {$table} (scope_key,signature_key,epoch_key,expires_at)
            SELECT scope_key,signature_key,%s,%d FROM {$this->table}
            WHERE scope_key=%s AND signature_key=%s AND signature_key<>%s
            ON DUPLICATE KEY UPDATE epoch_key=VALUES(epoch_key),expires_at=VALUES(expires_at)",
            [$epoch,$eligible?self::UNTIL_INVALIDATED:0,$scope,hash('sha256',strtolower($signature)),self::STATE]);
        return $prior!==$eligible;
    }
    /** Serialize native evaluation with targeted invalidation, never with HTTP. */
    private function nativeLockName():string{return 'dfsb_native_'.substr(hash('sha256',$this->table),0,40);}
    public function acquireNativeLock(int $seconds=0):bool{
        return (string)$this->db->get_var($this->sql('SELECT GET_LOCK(%s,%d)',[$this->nativeLockName(),max(0,$seconds)]))==='1';
    }
    public function releaseNativeLock():void{
        $this->db->get_var($this->sql('SELECT RELEASE_LOCK(%s)',[$this->nativeLockName()]));
    }
    /** Delete both accepted and rejected decisions for the exact taxonomy/slug.
     * Signature delimiters prevent prefix collisions; no PHP inventory scan. */
    public function invalidateNativeTerm(string $profile,string $revision,string $taxonomy,string $slug):void{
        if(!$this->available()||!$this->publicationAvailable())return;
        if($taxonomy===''||$slug===''||strpbrk($taxonomy.$slug,'|=')!==false)throw new \InvalidArgumentException('invalid_native_term');
        $table=$this->publicationTable();
        $this->write("DELETE p FROM {$table} p INNER JOIN {$this->table} d
            ON d.scope_key=p.scope_key AND d.signature_key=p.signature_key
            WHERE d.scope_key=%s AND LOCATE(%s,CONCAT('|',LOWER(d.payload),'|'))>0",
            [$this->scope($profile,$revision),'|'.strtolower($taxonomy).'='.strtolower($slug).'|']);
    }
    /** Reevaluate one profile without changing the eligibility epoch of others. */
    public function invalidateNativeProfile(string $profile,string $revision):void{
        if(!$this->publicationAvailable())return;
        $this->write("DELETE FROM ".$this->publicationTable()." WHERE scope_key=%s",[$this->scope($profile,$revision)]);
    }
    public function prunePublicationIndex(int $now):void{
        if(!$this->publicationAvailable())return;
        $table=$this->publicationTable();
        // Preserve negative decisions; remove legacy expirations and orphaned signatures in bounded work.
        $this->write("DELETE FROM {$table} WHERE expires_at>0 AND expires_at<=%d LIMIT 200",[$now]);
        $this->write("DELETE FROM {$table} WHERE NOT EXISTS (SELECT 1 FROM {$this->table} d WHERE d.scope_key={$table}.scope_key AND d.signature_key={$table}.signature_key) LIMIT 200");
    }
    private function publicationFrom():string{
        return " FROM ".$this->publicationTable()." p INNER JOIN {$this->table} d ON d.scope_key=p.scope_key AND d.signature_key=p.signature_key
            WHERE p.scope_key=%s AND p.epoch_key=%s AND p.expires_at>%d";
    }
    public function eligibleCount(string $profile,string $revision,string $epoch,int $now):int{
        if(!$this->available()||!$this->publicationAvailable())return 0;
        $rows=$this->rows("SELECT COUNT(*) AS total".$this->publicationFrom(),[$this->scope($profile,$revision),$epoch,$now]);
        return max(0,(int)($rows[0]['total']??0));
    }
    public function eligiblePageRows(string $profile,string $revision,string $epoch,int $now,int $offset,int $size):array{
        if(!$this->available()||!$this->publicationAvailable())return [];
        $rows=$this->rows("SELECT d.payload,p.expires_at".$this->publicationFrom()." ORDER BY p.signature_key ASC LIMIT %d OFFSET %d",
            [$this->scope($profile,$revision),$epoch,$now,max(1,min(1000,$size)),max(0,$offset)]);
        return array_map(static fn($r)=>['signature'=>(string)$r['payload'],'expires_at'=>(int)$r['expires_at']],$rows);
    }
    public function eligiblePage(string $profile,string $revision,string $epoch,int $now,int $offset,int $size):array{
        return array_column($this->eligiblePageRows($profile,$revision,$epoch,$now,$offset,$size),'signature');
    }
    /** Conditional cleanup: do not delete an entry renewed after page selection. */
    public function discardEligibility(string $profile,string $revision,string $epoch,string $signature,int $expectedExpiry):bool{
        if(!$this->publicationAvailable())return false;
        $table=$this->publicationTable();
        $affected=$this->db->query($this->sql("DELETE FROM {$table} WHERE scope_key=%s AND signature_key=%s AND epoch_key=%s AND expires_at=%d",
            [$this->scope($profile,$revision),hash('sha256',strtolower($signature)),$epoch,$expectedExpiry]));
        if($affected===false)throw new \RuntimeException('publication_index_repair_failed');
        return (int)$affected>0;
    }
    public function hasSignature(string $profile,string $revision,string $signature):bool{
        if(!$this->available()||$signature==='')return false;
        return (string)$this->db->get_var($this->sql("SELECT 1 FROM {$this->table} WHERE scope_key=%s AND signature_key=%s",
            [$this->scope($profile,$revision),hash('sha256',strtolower($signature))]))==='1';
    }
    public function eligibilityExpiry(string $profile,string $revision,string $epoch,string $signature):int{
        if(!$this->publicationAvailable())return 0;
        $table=$this->publicationTable();
        $rows=$this->rows("SELECT expires_at FROM {$table} WHERE scope_key=%s AND signature_key=%s AND epoch_key=%s",
            [$this->scope($profile,$revision),hash('sha256',strtolower($signature)),$epoch]);
        return (int)($rows[0]['expires_at']??0);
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
