<?php
require __DIR__.'/presentation-native-index-reconciliation-hermetic.php';
if(!class_exists("MAD4B_Page_Dependency_Cache",false)){
class MAD4B_Page_Dependency_Cache {
    public static $calls=[];
    public static function ready(){return true;}
    public static function impact_census($key){
        self::$calls[]=$key;
        if(str_starts_with($key,'query_pt:'))return ['status'=>'ok','total_nodes'=>0,'all_nodes_proven_complete'=>false];
        return ['status'=>'ok','total_nodes'=>2,'all_nodes_proven_complete'=>true];
    }
}
}
$r=$c::plan_verified_cache_impact($context,$impact_baseline,$wide);
expect($r['graph_available']&&$r['observed_dependency_count']>0&&$r['unknown_dependency_count']>0,'existing graph census used; unknown consumers retained');
expect(!$r['coverage_complete']&&!$r['cache_invalidated'],'observed graph matches are not complete coverage or purge');
MAD4B_Page_Dependency_Cache::$calls=[];
$r=$c::plan_verified_cache_impact($context,$impact_baseline,$wide+['censuses'=>2]);
expect(count(MAD4B_Page_Dependency_Cache::$calls)===2&&$r['unknown_dependency_count']>0,'bounded graph census');
echo "PRESENTATION_NATIVE_INDEX_GRAPH_HANDOFF: PASS existing census, zero matches, incomplete coverage and bounded lookups\n";
