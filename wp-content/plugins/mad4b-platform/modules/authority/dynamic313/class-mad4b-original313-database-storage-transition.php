<?php
/** Exact storage transition planner. No database connection or execution authority. */
defined('ABSPATH') || exit;
final class MAD4B_Original313_Database_Storage_Transition_V1 {
    const CONTRACT='mad4b.database.original313-storage-transition.v1';
    const KEYS=['job','claim','pending','finish'];
    private static function validate(array $rows):void {
        if(array_keys($rows)!==self::KEYS)throw new RuntimeException('DATABASE_STORAGE_SCOPE_INVALID');
        foreach($rows as $row){
            if($row===null)continue;
            if(!is_array($row)||array_keys($row)!==['bytes','autoload']
                ||!is_string($row['bytes'])||strlen($row['bytes'])>1048576
                ||!in_array($row['autoload'],['yes','no','on','off','auto','auto-on','auto-off'],true))
                throw new RuntimeException('DATABASE_STORAGE_ROW_INVALID');
        }
    }
    public static function review(array $before,array $after,array $observed):array {
        self::validate($before);self::validate($after);self::validate($observed);
        foreach(['job','claim','pending'] as $k)
            if($before[$k]===null||$after[$k]===null||$before[$k]['autoload']!==$after[$k]['autoload'])
                throw new RuntimeException('DATABASE_STORAGE_EXISTING_ROW_REQUIRED');
        if($before['finish']!==null||$after['finish']===null||$after['finish']['autoload']!=='off'
            ||$before['claim']!==$after['claim']||$before['job']===$after['job']||$before['pending']===$after['pending'])
            throw new RuntimeException('DATABASE_STORAGE_TRANSITION_INVALID');
        $state=$observed===$after?'ALREADY_MATCHED':($observed===$before?'EXACT_PREIMAGE':'CONFLICT_OR_PARTIAL');
        $digest=static function($rows){
            $out=[];
            foreach($rows as $k=>$v)$out[$k]=$v===null?null:['value_sha256'=>hash('sha256',$v['bytes']),'autoload'=>$v['autoload']];
            return $out;
        };
        return ['contract'=>self::CONTRACT,'state'=>$state,'before'=>$digest($before),
                'after'=>$digest($after),'observed'=>$digest($observed),'authorizing'=>false,
                'central_receipt_created'=>false,'original_313_certified'=>false,'mutation_performed'=>false];
    }
}
