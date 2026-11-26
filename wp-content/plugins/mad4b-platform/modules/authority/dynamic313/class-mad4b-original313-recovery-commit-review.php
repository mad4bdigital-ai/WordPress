<?php
/** Pure comparison of pre-attempt expectations and cache-independent readback.
 * An observed postimage is not proof of who committed it, or fresh authority.
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-receipt-recovery-storage-transition.php';
final class MAD4B_Original313_Recovery_Commit_Review_V1 {
    private static function observation(array $names,array $read):void {
        if(($read['scope_sha256']??null)!==hash('sha256',json_encode($names,JSON_THROW_ON_ERROR))
            ||($read['cache_used']??null)!==false||($read['writer_topology_verified']??null)!==true
            ||($read['authorizing']??null)!==false||($read['mutation_performed']??null)!==false
            ||!is_string($read['writer_server_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$read['writer_server_sha256'])
            ||!is_array($read['rows']??null)||array_keys($read['rows'])!==array_keys($names))
            throw new RuntimeException('RECOVERY_COMMIT_READBACK_SCOPE_INVALID');
        foreach($read['rows'] as $row)
            if($row!==null&&(!is_array($row)||array_keys($row)!==['value_sha256','autoload']
                ||!is_string($row['value_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$row['value_sha256'])
                ||!in_array($row['autoload'],['yes','no','on','off','auto','auto-on','auto-off'],true)))
                throw new RuntimeException('RECOVERY_COMMIT_READBACK_ROW_INVALID');
    }
    /** Capture before dispatch; never reconstruct an expectation from post-attempt data. */
    public static function capture(array $proof,string $phase,array $names,array $plan,array $pre):array {
        self::observation($names,$pre);
        $r=MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::review_governance($proof,$phase,$plan['before'],$plan['after'],$plan['before']);
        if(array_keys($r['before'])!==array_keys($names)||count(array_unique($names))!==count($names)
            ||($pre['rows']!==$r['before']&&$pre['rows']!==$r['after']))
            throw new RuntimeException('RECOVERY_COMMIT_PREATTEMPT_MISMATCH');
        return ['contract'=>'mad4b.original313.recovery-commit-expectation.v1','phase'=>$phase,
            'scope_sha256'=>$pre['scope_sha256'],'writer_server_sha256'=>$pre['writer_server_sha256'],
            'before'=>$r['before'],'after'=>$r['after'],'authorizing'=>false];
    }
    public static function review(array $proof,string $phase,array $names,array $plan,array $expected,?array $read):array {
        $r=MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::review_governance($proof,$phase,$plan['before'],$plan['after'],$plan['before']);
        if(($expected['contract']??null)!=='mad4b.original313.recovery-commit-expectation.v1'
            ||($expected['phase']??null)!==$phase||($expected['scope_sha256']??null)!==hash('sha256',json_encode($names,JSON_THROW_ON_ERROR))
            ||($expected['before']??null)!==$r['before']||($expected['after']??null)!==$r['after']
            ||array_keys($r['before'])!==array_keys($names)||($expected['authorizing']??null)!==false)
            throw new RuntimeException('RECOVERY_COMMIT_EXPECTATION_CHANGED');
        return self::review_persisted($proof,$phase,$names,$expected,$read);
    }
    /** Reconcile a persisted digest-only expectation without rebuilding a write plan. */
    public static function review_persisted(array $proof,string $phase,array $names,array $expected,?array $read):array {
        $keys=array_merge(MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::AUTHORITY_KEYS,
            array_keys(MAD4B_Original313_Recovery_Governance_Review_V1::names($proof)));
        $scope=hash('sha256',json_encode($names,JSON_THROW_ON_ERROR));
        if(array_keys($names)!==$keys||count(array_unique($names))!==count($names)
            ||!in_array($phase,['proof_ingest','certificate_append'],true)
            ||array_keys($expected)!==['contract','phase','scope_sha256','writer_server_sha256','before','after','authorizing']
            ||$expected['contract']!=='mad4b.original313.recovery-commit-expectation.v1'
            ||$expected['phase']!==$phase||$expected['scope_sha256']!==$scope||$expected['authorizing']!==false)
            throw new RuntimeException('RECOVERY_COMMIT_EXPECTATION_CHANGED');
        foreach(['before','after'] as $k){
            self::observation($names,['scope_sha256'=>$scope,'writer_server_sha256'=>$expected['writer_server_sha256'],
                'cache_used'=>false,'writer_topology_verified'=>true,'authorizing'=>false,'mutation_performed'=>false,'rows'=>$expected[$k]]);
        }
        $role=$phase==='proof_ingest'?'proof':'certificate';
        $before=$expected['before'];$after=$expected['after'];
        if($before[$role]!==null||($after[$role]['autoload']??null)!=='off'
            ||($phase==='proof_ingest'&&$before['certificate']!==null)
            ||($phase==='certificate_append'&&($before['proof']['autoload']??null)!=='off'))
            throw new RuntimeException('RECOVERY_COMMIT_EXPECTATION_CHANGED');
        foreach($keys as $k){
            if($k!==$role&&$before[$k]!==$after[$k])throw new RuntimeException('RECOVERY_COMMIT_EXPECTATION_CHANGED');
            if(in_array($k,MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::AUTHORITY_KEYS,true)
                &&!in_array($k,['proof','certificate'],true)&&$before[$k]===null)
                throw new RuntimeException('RECOVERY_COMMIT_EXPECTATION_CHANGED');
        }
        $state='READBACK_UNAVAILABLE_HOLD';
        if($read!==null){
            self::observation($names,$read);
            $state=$read['writer_server_sha256']!==$expected['writer_server_sha256']?'WRITER_CHANGED_HOLD':
                ($read['rows']===$after?'EXACT_POSTIMAGE_OBSERVED':
                ($read['rows']===$before?'EXACT_PREIMAGE_OBSERVED_HOLD':'CONFLICT_OR_PARTIAL_HOLD'));
        }
        return ['state'=>$state,'postimage_observed'=>$state==='EXACT_POSTIMAGE_OBSERVED',
            'commit_attribution_verified'=>false,'retry_allowed'=>false,
            'fresh_authority_required'=>true,'original_313_certified'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
