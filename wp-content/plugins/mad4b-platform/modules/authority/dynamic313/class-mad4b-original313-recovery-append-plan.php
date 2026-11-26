<?php
/** Typed receipt storage plan; not a verifier, executor, or enrollment. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-receipt-recovery-storage-transition.php';
final class MAD4B_Original313_Recovery_Append_Plan_V1 {
    private static function canonical($v) {
        if(!is_array($v))return $v;
        if(!array_is_list($v))ksort($v,SORT_STRING);
        foreach($v as $k=>$item)$v[$k]=self::canonical($item);
        return $v;
    }
    public static function certificate(array $proof,array $verified,int $epoch):array {
        foreach(['job_id','original_job_id','operation_id','plan_sha256','readback_sha256'] as $key)
            if(!is_string($proof[$key]??null)||($verified[$key]??null)!==$proof[$key])
                throw new RuntimeException('RECOVERY_APPEND_PLAN_BINDING_MISMATCH');
        if(($verified['verified']??null)!==true
            ||$proof['operation_id']!=='company.code.release.receipt.reconcile'
            ||!preg_match('/^[a-f0-9]{32}$/D',$proof['job_id'])
            ||!preg_match('/^[a-f0-9]{32}$/D',$proof['original_job_id'])
            ||$proof['job_id']===$proof['original_job_id']||$epoch<1)
            throw new RuntimeException('RECOVERY_APPEND_PLAN_BINDING_MISMATCH');
        foreach(['plan_sha256','readback_sha256'] as $key)
            if(!preg_match('/^[a-f0-9]{64}$/D',$proof[$key]))
                throw new RuntimeException('RECOVERY_APPEND_PLAN_BINDING_MISMATCH');
        $encoded=wp_json_encode(self::canonical($proof),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_LINE_TERMINATORS);
        if(!is_string($encoded)||$encoded===''||strlen($encoded)>12000)
            throw new RuntimeException('RECOVERY_APPEND_PLAN_PROOF_INVALID');
        return [
            'contract'=>'mad4b.original313.independent-receipt-recovery-certificate.v1',
            'state'=>'CENTRAL_RECOVERY_RECEIPT_INDEPENDENTLY_CERTIFIED',
            'new_job_id'=>$proof['job_id'],'original_job_id'=>$proof['original_job_id'],
            'operation_id'=>$proof['operation_id'],'plan_sha256'=>$proof['plan_sha256'],
            'readback_sha256'=>$proof['readback_sha256'],'independent_proof_sha256'=>hash('sha256',$encoded),
            'recorded_at'=>gmdate('c',$epoch),'original_313_timely_apply_certified'=>false,
            'historical_reconciliation_only'=>true,'code_reapplied'=>false,
            'production_mutation'=>false,'schema_ddl_performed'=>false
        ];
    }
    /** Preserve the actual persisted timestamp for exact replay, never invent one. */
    public static function existing_certificate(array $expected,$existing):bool {
        if(!is_array($existing)||!is_string($existing['recorded_at']??null))return false;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:sP',$existing['recorded_at']);
        if(!$date||$date->getTimestamp()<1||gmdate('c',$date->getTimestamp())!==$existing['recorded_at'])return false;
        $expected['recorded_at']=$existing['recorded_at'];
        return $expected===$existing;
    }
    /** Internal candidate plan over exact byte-level rows. Caller must independently verify authority. */
    public static function prepare(string $phase,array $proof,array $verified,array $observed,int $epoch):array {
        $certificate=self::certificate($proof,$verified,$epoch);
        if(!in_array($phase,['proof_ingest','certificate_append'],true))
            throw new RuntimeException('RECOVERY_STORAGE_PHASE_INVALID');
        $proofRow=['bytes'=>serialize($proof),'autoload'=>'off'];
        $role=$phase==='proof_ingest'?'proof':'certificate';
        if($phase==='certificate_append'&&($observed['proof']??null)!==$proofRow)
            throw new RuntimeException('RECOVERY_APPEND_PLAN_STORED_PROOF_MISMATCH');
        $row=$phase==='proof_ingest'?$proofRow:['bytes'=>serialize($certificate),'autoload'=>'off'];
        if($role==='certificate'&&is_array($observed[$role]??null)){
            $saved=$observed[$role];
            if(($saved['autoload']??null)!=='off'||!is_string($saved['bytes']??null)||strlen($saved['bytes'])>16384)
                throw new RuntimeException('RECOVERY_APPEND_PLAN_CONFLICT');
            // Only accept canonical serialized arrays with the exact certificate fields.
            $existing=@unserialize($saved['bytes'],['allowed_classes'=>false,'max_depth'=>4]);
            if(!self::existing_certificate($certificate,$existing)||serialize($existing)!==$saved['bytes'])
                throw new RuntimeException('RECOVERY_APPEND_PLAN_CONFLICT');
            $row=$saved;
        }
        $before=$observed;$before[$role]=null;
        $after=$before;$after[$role]=$row;
        $review=MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::review_governance($proof,$phase,$before,$after,$observed);
        if($review['state']==='CONFLICT_OR_PARTIAL')throw new RuntimeException('RECOVERY_APPEND_PLAN_CONFLICT');
        return ['before'=>$before,'after'=>$after,'review'=>$review];
    }
}
