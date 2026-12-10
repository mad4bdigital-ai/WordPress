<?php
namespace DynamicFilterSEOBridge\Diagnostics;

require_once dirname(__DIR__).'/Identifiers/QueryId.php';

use DynamicFilterSEOBridge\Identifiers\QueryId;

/** Snapshot-only projection of the native internal binding contract. */
final class InventoryNativeQueryBinding {
    public static function resolve(string $provider,string $providerId,array $route,array $builder,array $topology):array{
        if($provider!=='jet-engine'||$providerId===''||QueryId::normalize($route['query_builder_query_id']??'')!=='')return [];
        if(empty($builder['identity_index_complete'])||empty($topology['available'])||($topology['native_internal_binding_revision']??null)!==1
            ||!empty($topology['truncated'])||!empty($topology['bindings_truncated'])||!empty($topology['query_surfaces_truncated']))return [];
        $records=(array)($builder['identity_index']??[]);
        foreach($records as $row){
            if(!is_array($row))continue;
            if(QueryId::normalize($row['custom_query_id']??'')===$providerId)return [];
        }
        $matches=[];
        foreach((array)($topology['bindings']??[]) as $binding){
            if(!is_array($binding)||($binding['provider']??'')!==$provider||QueryId::normalize($binding['provider_query_id']??'')!==$providerId)continue;
            if(($binding['status']??'')!=='verified'||($binding['query_builder_custom_query_id']??null)!=='')return [];
            $internal=(string)($binding['query_builder_internal_id']??'');
            if(!preg_match('/^[1-9][0-9]*$/D',$internal))return [];
            $matches[$internal][]=$binding;
        }
        if(count($matches)!==1)return [];
        $internal=(string)array_key_first($matches);$bindings=reset($matches);
        $documents=[];
        foreach($bindings as $binding)foreach((array)($binding['template_ids']??[]) as $id)$documents[(int)$id]=true;
        $correlated=false;
        foreach((array)($topology['query_surfaces']??[]) as $surface){
            if(isset($documents[(int)($surface['template_id']??0)])&&($surface['content_provider']??'')===$provider
                &&QueryId::normalize($surface['query_id']??'')===$providerId
                &&strpos((string)($surface['widget_type']??''),'jet-smart-filters-')===0){$correlated=true;break;}
        }
        if(!$correlated)return [];
        $rows=array_values(array_filter($records,static fn($row)=>is_array($row)&&(string)($row['id']??'')===$internal));
        if(count($rows)!==1)return [];
        $query=$rows[0];
        if(($query['custom_query_id']??null)!==''||($query['type']??'')!=='posts'||empty($query['post_type_bounded']))return [];
        $types=array_values(array_unique((array)($query['post_types']??[])));sort($types,SORT_STRING);
        if(!$types||in_array('any',$types,true))return [];
        foreach($bindings as $binding){
            $observed=array_values(array_unique((array)($binding['post_types']??[])));sort($observed,SORT_STRING);
            if(($binding['query_type']??'')!=='posts'||$observed!==$types)return [];
        }
        return ['resolved'=>true,'query_builder_query_id'=>'','query_builder_internal_id'=>$internal,
            'source'=>'elementor_runtime_topology_internal','query'=>$query,'details'=>['topology_evidence'=>array_slice($bindings,0,5)],'authorizing'=>false];
    }
}
