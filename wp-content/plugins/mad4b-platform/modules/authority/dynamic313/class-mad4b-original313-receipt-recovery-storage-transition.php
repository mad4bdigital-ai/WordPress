<?php
/** Source-only byte-level review of historical receipt storage. No I/O or authority. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-recovery-governance-review.php';
final class MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1 {
    const CONTRACT='mad4b.original313.receipt-recovery-storage-transition.v1';
    const KEYS=['trust','job','claim','pending','historical_job','proof','certificate'];
    const AUTHORITY_KEYS=['trust','job','claim','pending','historical_job','proof','certificate',
        'broker_public_key','original_request','original_grant','original_transport','original_consumed_claim'];
    private static function validate(array $rows,array $keys):void {
        if(array_keys($rows)!==$keys)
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
        return self::review_scope($phase,$before,$after,$observed,self::KEYS);
    }
    /** Full direct authority storage scope. No downgrade to the legacy seven rows. */
    public static function review_authority(string $phase,array $before,array $after,array $observed):array {
        return self::review_scope($phase,$before,$after,$observed,self::AUTHORITY_KEYS);
    }
    /** Compare the full direct authority and observed governance option scope.
     * Missing governance observations are preserved as null, not treated as enrollment.
     */
    public static function review_governance(array $proof,string $phase,array $before,array $after,array $observed):array {
        $keys=array_merge(self::AUTHORITY_KEYS,array_keys(MAD4B_Original313_Recovery_Governance_Review_V1::names($proof)));
        return self::review_scope($phase,$before,$after,$observed,$keys);
    }
    /** Exact linked scope, reconstructed from immutable parent bytes.
     * Pure comparison only; no dispatch, transaction or authority is asserted.
     */
    public static function review_linked(array $proof,array $job,string $phase,array $names,array $before,array $after,array $observed):array {
        require_once __DIR__.'/class-mad4b-original313-linked-authority-review.php';
        if(MAD4B_Original313_Linked_Authority_Review_V1::names_from_preimage($proof,$job,$before)!==$names)
            throw new RuntimeException('LINKED_PREIMAGE_SCOPE_MISMATCH');
        return self::review_scope($phase,$before,$after,$observed,array_keys($names))
            +['linked_scope_verified'=>true,'scope_sha256'=>hash('sha256',json_encode($names,JSON_THROW_ON_ERROR)),
              'transaction_bound'=>false];
    }
    private static function review_scope(string $phase,array $before,array $after,array $observed,array $keys):array {
        if(!in_array($phase,['proof_ingest','certificate_append'],true))
            throw new RuntimeException('RECOVERY_STORAGE_PHASE_INVALID');
        self::validate($before,$keys);self::validate($after,$keys);self::validate($observed,$keys);
        $append=$phase==='proof_ingest'?'proof':'certificate';
        foreach($keys as $k){
            if($k===$append)continue;
            if($before[$k]!==$after[$k])
                throw new RuntimeException('RECOVERY_STORAGE_IMMUTABLE_ROW_CHANGED');
        }
        foreach(array_diff(array_intersect($keys,self::AUTHORITY_KEYS),['proof','certificate']) as $k){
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
            'direct_authority_scope'=>count($keys)>=count(self::AUTHORITY_KEYS),'governance_option_scope'=>count($keys)>count(self::AUTHORITY_KEYS),'governance_dependencies_complete'=>false,
            'before'=>$digest($before),'after'=>$digest($after),'observed'=>$digest($observed),
            'atomic_commit_verified'=>false,'independent_readback_verified'=>false,
            'authorizing'=>false,'original_313_certified'=>false,'recovery_certificate_issued'=>false,'mutation_performed'=>false];
    }
}
