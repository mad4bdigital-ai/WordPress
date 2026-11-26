<?php
/** Source-only byte-level review of historical receipt storage. No I/O or authority. */
defined('ABSPATH') || exit;
final class MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1 {
    const CONTRACT='mad4b.original313.receipt-recovery-storage-transition.v1';
    const KEYS=['trust','job','claim','pending','historical_job','proof','certificate'];
    private static function validate(array $rows):void {
        if(array_keys($rows)!==self::KEYS)
            throw new RuntimeException('RECOVERY_STORAGE_SCOPE_INVALID');
        foreach($rows as $row){
            if($row===null)continue;
            if(!is_array($row)||array_keys($row)!==['bytes','autoload']
                ||!is_string($row['bytes'])||strlen($row['bytes'])>1048576
                ||!in_array($row['autoload'],['yes','no','on','off','auto','auto-on','auto-off'],true))
                throw new RuntimeException('RECOVERY_STORAGE_ROW_INVALID');
        }
    }
    /** Exactly one append per phase; all surrounding records remain immutable. */
    public static function review(string $phase,array $before,array $after,array $observed):array {
        if(!in_array($phase,['proof_ingest','certificate_append'],true))
            throw new RuntimeException('RECOVERY_STORAGE_PHASE_INVALID');
        self::validate($before);self::validate($after);self::validate($observed);
        $append=$phase==='proof_ingest'?'proof':'certificate';
        foreach(self::KEYS as $k){
            if($k===$append)continue;
            if($before[$k]!==$after[$k])
                throw new RuntimeException('RECOVERY_STORAGE_IMMUTABLE_ROW_CHANGED');
        }
        foreach(['trust','job','claim','pending','historical_job'] as $k){
            if($before[$k]===null)
                throw new RuntimeException('RECOVERY_STORAGE_REQUIRED_ROW_MISSING');
        }
        if($before[$append]!==null||$after[$append]===null
            ||$after[$append]['autoload']!=='off'
            ||($phase==='proof_ingest'&&$before['certificate']!==null)
            ||($phase==='certificate_append'&&($before['proof']===null||$before['proof']['autoload']!=='off')))
            throw new RuntimeException('RECOVERY_STORAGE_APPEND_INVALID');
        $state=$observed===$after?'ALREADY_MATCHED':($observed===$before?'EXACT_PREIMAGE':'CONFLICT_OR_PARTIAL');
        $digest=static function($rows){
            $out=[];
            foreach($rows as $k=>$v)$out[$k]=$v===null?null:['value_sha256'=>hash('sha256',$v['bytes']),'autoload'=>$v['autoload']];
            return $out;
        };
        return ['contract'=>self::CONTRACT,'phase'=>$phase,'state'=>$state,'append_role'=>$append,
            'before'=>$digest($before),'after'=>$digest($after),'observed'=>$digest($observed),
            'atomic_commit_verified'=>false,'independent_readback_verified'=>false,
            'authorizing'=>false,'original_313_certified'=>false,'recovery_certificate_issued'=>false,'mutation_performed'=>false];
    }
}
