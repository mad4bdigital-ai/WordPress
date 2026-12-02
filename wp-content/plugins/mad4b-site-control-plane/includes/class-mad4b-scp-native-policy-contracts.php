<?php
/** Declarative native policy contracts. Discovery does not grant qualification. */
defined('ABSPATH') || exit;
final class MAD4B_SCP_Native_Policy_Contracts {
    private const BUILTIN=[
        'service_channel_visibility.v1'=>['lane'=>'transformation','identity'=>'public_posts','projection'=>'ordered_keep'],
        'recommendation_audience_visibility.v1'=>['lane'=>'transformation','identity'=>'public_posts','projection'=>'ordered_keep'],
        'destination_featured_tour_eligibility.v1'=>['lane'=>'transformation','identity'=>'destination_terms','projection'=>'ordered_keep'],
        'destination_demand_order.v1'=>['lane'=>'transformation','identity'=>'destination_terms','projection'=>'stable_descending_score'],
        'destination_related_scope.v1'=>['lane'=>'provider_scope','identity'=>'destination_terms','projection'=>'include_intersection'],
        'tour_destination_ancestor_scope.v1'=>['lane'=>'provider_scope','identity'=>'destination_terms','projection'=>'include_intersection'],
        'home_destination_include.v1'=>['lane'=>'wp_scope','identity'=>'destination_terms','projection'=>'include_intersection'],
        'service_post_type_scope.v1'=>['lane'=>'wp_scope','identity'=>'public_posts','projection'=>'type_subsequence'],
    ];
    private static array $extensions=[];
    private static bool $frozen=false;

    /** Trusted in-process declaration before observation begins. No callbacks,
     * external configuration, arbitrary projections or changes to core contracts. */
    public static function register(string $id,array $descriptor):bool {
        if(self::$frozen||strlen($id)>128||!preg_match('/^[a-z][a-z0-9_.-]*\.v[1-9][0-9]*$/D',$id)||
            isset(self::BUILTIN[$id])||isset(self::$extensions[$id])||count(self::$extensions)>=128)return false;
        $keys=array_keys($descriptor);sort($keys);
        if($keys!==['identity','lane','projection'])return false;
        $lane=$descriptor['lane'];$kind=$descriptor['identity'];$projection=$descriptor['projection'];
        $valid=false;
        if($lane==='transformation'){
            $valid=in_array($kind,['public_posts','destination_terms'],true)&&
                in_array($projection,['ordered_keep','stable_descending_score'],true);
        }elseif($lane==='provider_scope'){
            $valid=$kind==='destination_terms'&&$projection==='include_intersection';
        }elseif($lane==='wp_scope'){
            $valid=($kind==='destination_terms'&&$projection==='include_intersection')||
                ($kind==='public_posts'&&$projection==='type_subsequence');
        }
        if(!$valid)return false;
        self::$extensions[$id]=['lane'=>$lane,'identity'=>$kind,'projection'=>$projection];
        return true;
    }
    public static function freeze():void {self::$frozen=true;}
    public static function lookup($id,string $lane):?array {
        if(!is_string($id))return null;
        $row=self::BUILTIN[$id]??self::$extensions[$id]??null;
        return $row!==null&&$row['lane']===$lane?$row:null;
    }
    public static function inventory():array {
        return ['contract'=>'mad4b.native-policy-qualification-descriptors.v1',
            'frozen'=>self::$frozen,'contracts'=>self::BUILTIN+self::$extensions,
            'ownership_certified'=>false,'authorizing'=>false];
    }
    /** Wire v1 remains limited to its existing interoperable identifiers. */
    public static function browser_post_chain(array $stages):?array {
        if(!$stages||count($stages)>2)return null;
        $out=[];
        foreach($stages as $stage){
            $id=$stage['policy']??null;
            if(!in_array($id,['service_channel_visibility.v1','recommendation_audience_visibility.v1'],true))return null;
            $out[]=substr($id,0,-3);
        }
        return count(array_unique($out))===count($out)?$out:null;
    }
}
