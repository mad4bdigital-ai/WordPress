<?php
/** Read-only discovery of physical dependencies referenced by original typed records. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-receipt-recovery-readback.php';
final class MAD4B_Original313_Linked_Authority_Review_V1 {
    /** Resolve only the three original parent record families, never arbitrary pointers. */
    private static function graph(array $base,array $proof,array $parents):array {
        $names=$base;$edges=[];$issues=[];
        $intake=MAD4B_Central_SSH_Command_Intake_V1::class;
        foreach(['native_company_slot','native_host_receipt','native_principal_slot'] as $role){
            $r=$parents[$role]??null;
            if(!is_array($r)){$issues[$role]='PARENT_MISSING';continue;}
            if($role==='native_principal_slot'){
                $valid=($r['principal']??null)==='vps-native:srv2030908'&&($r['host_id']??null)==='srv2030908';
            }else{
                $valid=($r['company']??null)===$proof['company']&&($r['environment']??null)===$proof['environment']
                    &&($r['site_uuid']??null)===($proof['site_uuid']??null);
                if($role==='native_company_slot')$valid=$valid&&($r['canonical_origin']??null)===($proof['origin']??null);
            }
            if(!$valid){$issues[$role]='PARENT_SCOPE_MISMATCH';continue;}
            foreach(['grant_id','transport_id'] as $field){
                if(!is_string($r[$field]??null)||!preg_match('/^[a-f0-9]{32}$/D',$r[$field])){
                    $issues[$role]='PARENT_REFERENCE_INVALID';continue 2;
                }
            }
            foreach(['grant'=>$intake::PREFIX,'transport'=>$intake::TRANSPORT_PREFIX] as $kind=>$prefix){
                $physical=$prefix.$r[$kind.'_id'];
                $canonical=array_search($physical,$names,true);
                if($canonical===false){$canonical=$role.'_'.$kind;$names[$canonical]=$physical;}
                $edges[$role][$kind]=$canonical;
            }
        }
        if(isset($edges['native_company_slot'],$edges['native_host_receipt'])
            &&$edges['native_company_slot']!==$edges['native_host_receipt'])
            $issues['native_host_receipt']='COMPANY_RECEIPT_PAIR_MISMATCH';
        return ['names'=>$names,'edges'=>$edges,'issues'=>$issues];
    }
    /** Reconstruct typed names from an exact byte preimage, without WordPress caches.
     * A caller must separately establish that the rows are locked and authentic.
     */
    public static function names_from_preimage(array $proof,array $job,array $rows):array {
        $base=MAD4B_Original313_Receipt_Recovery_Readback_V1::governance_names($proof,$job);
        $parents=[];
        foreach(['native_company_slot','native_host_receipt','native_principal_slot'] as $role){
            $bytes=$rows[$role]['bytes']??null;
            if(!is_string($bytes)||strlen($bytes)>65536)
                throw new RuntimeException('LINKED_PREIMAGE_PARENT_UNAVAILABLE');
            $r=@unserialize($bytes,['allowed_classes'=>false,'max_depth'=>2]);
            if(!is_array($r)||count($r)>64)
                throw new RuntimeException('LINKED_PREIMAGE_PARENT_INVALID');
            foreach($r as $v)if($v!==null&&!is_scalar($v))
                throw new RuntimeException('LINKED_PREIMAGE_PARENT_INVALID');
            if(serialize($r)!==$bytes)throw new RuntimeException('LINKED_PREIMAGE_PARENT_INVALID');
            $parents[$role]=$r;
        }
        $graph=self::graph($base,$proof,$parents);
        if($graph['issues']||count($graph['names'])>32||array_keys($rows)!==array_keys($graph['names']))
            throw new RuntimeException('LINKED_PREIMAGE_SCOPE_MISMATCH');
        foreach($graph['edges'] as $pair)
            foreach($pair as $role)if($rows[$role]===null)
                throw new RuntimeException('LINKED_PREIMAGE_DEPENDENCY_MISSING');
        return $graph['names'];
    }
    /** Every parent value used to resolve a pointer must match its stored bytes. */
    public static function observe(array $proof,array $job):array {
        return self::capture($proof,$job,false)['observation'];
    }
    /** Internal typed snapshot handoff; physical names are not a public API. */
    public static function capture_full(array $proof,array $job):array {
        return self::capture($proof,$job,true);
    }
    private static function capture(array $proof,array $job,bool $full):array {
        $scope=MAD4B_Original313_Receipt_Recovery_Readback_V1::governance_names($proof,$job);
        $base=$full?$scope:array_intersect_key($scope,array_flip(['original_grant','original_transport','native_host_receipt','native_company_slot','native_principal_slot']));
        $reader=MAD4B_Original313_Option_Storage_Readback_V1::class;
        $first=$reader::observe($base);
        $parents=[];
        foreach(['native_company_slot','native_host_receipt','native_principal_slot'] as $role){
            $r=get_option($base[$role],false);
            if($r===false&&$first['rows'][$role]===null){$parents[$role]=null;continue;}
            if(!is_array($r)||count($r)>64)throw new RuntimeException('LINKED_PARENT_VIEW_UNQUALIFIED');
            foreach($r as $v)if($v!==null&&!is_scalar($v))throw new RuntimeException('LINKED_PARENT_VIEW_UNQUALIFIED');
            $bytes=serialize($r);
            if(strlen($bytes)>65536||hash('sha256',$bytes)!==($first['rows'][$role]['value_sha256']??null))
                throw new RuntimeException('LINKED_PARENT_STORAGE_MISMATCH');
            $parents[$role]=$r;
        }
        $graph=self::graph($base,$proof,$parents);
        if(count($graph['names'])>32)throw new RuntimeException('LINKED_AUTHORITY_SCOPE_CAPACITY_HOLD');
        $linked=$reader::observe($graph['names']);
        $last=$reader::observe($base);
        if($first!==$last||$first['rows']!==array_intersect_key($linked['rows'],$base)
            ||$first['writer_server_sha256']!==$linked['writer_server_sha256']
            ||$first['writer_connection_sha256']!==$linked['writer_connection_sha256'])
            throw new RuntimeException('LINKED_AUTHORITY_STORAGE_CHANGED');
        $missing=[];
        foreach($linked['rows'] as $role=>$row)
            if($row===null&&(!$full||!in_array($role,['proof','certificate','legacy_profile'],true)))$missing[]=$role;
        return ['names'=>$graph['names'],'observation'=>['contract'=>'mad4b.original313.linked-authority-observation.v1',
            'state'=>($missing||$graph['issues'])?'LINKED_DEPENDENCIES_INCOMPLETE':'LINKED_DEPENDENCIES_OBSERVED',
            'physical_count'=>count($graph['names']),'edges'=>$graph['edges'],'issues'=>$graph['issues'],'missing_roles'=>$missing,
            'scope_sha256'=>$linked['scope_sha256'],'rows'=>$linked['rows'],
            'writer_server_sha256'=>$linked['writer_server_sha256'],'writer_connection_sha256'=>$linked['writer_connection_sha256'],
            'complete_dependency_graph'=>false,'transaction_bound'=>false,'authorizing'=>false,'mutation_performed'=>false]];
    }
}
