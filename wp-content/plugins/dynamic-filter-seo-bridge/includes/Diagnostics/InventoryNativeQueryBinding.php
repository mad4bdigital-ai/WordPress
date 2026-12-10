<?php
namespace DynamicFilterSEOBridge\Diagnostics;

require_once dirname(__DIR__).'/Identifiers/QueryId.php';

use DynamicFilterSEOBridge\Identifiers\QueryId;

/** Shared topology binding decision; native objects and snapshots are adapters. */
final class InventoryNativeQueryBinding {
    private static function failure(string $reason,array $evidence=[],int $count=0):array{
        return ['resolved'=>false,'reason'=>$reason,'evidence'=>$evidence,'match_count'=>$count];
    }

    private static function types($values):array{
        $out=[];
        foreach((array)$values as $value){
            if(!is_scalar($value))continue;
            $key=sanitize_key((string)$value);
            if($key==='any')return [];
            if($key!=='')$out[$key]=true;
        }
        $out=array_keys($out);sort($out,SORT_STRING);return $out;
    }

    /** Adapter lookup returns resolved, reason, internal_query_id, custom_query_id,
     * type, post_types, query and source. No storage or WordPress queries here. */
    public static function resolveTopology(string $provider,string $providerId,array $topology,array $direct,callable $lookup):array{
        if($provider!=='jet-engine'||$providerId==='')return self::failure('unsupported_provider');
        if(($direct['reason']??'')!=='query_identity_not_found')return self::failure((string)($direct['reason']??'query_identity_inventory_unavailable'));
        if(empty($topology['available'])||!empty($topology['truncated'])||!empty($topology['bindings_truncated'])||!empty($topology['query_surfaces_truncated']))
            return self::failure('topology_inventory_pending_or_incomplete');
        $matches=[];$blocked=[];
        foreach((array)($topology['bindings']??[]) as $binding){
            if(!is_array($binding)||sanitize_key((string)($binding['provider']??''))!==$provider||QueryId::normalize($binding['provider_query_id']??'')!==$providerId)continue;
            if(($binding['status']??'')!=='verified'){$blocked[]=$binding;continue;}
            $internal=(string)($binding['query_builder_internal_id']??'');
            if(!preg_match('/^[1-9][0-9]*$/D',$internal))return self::failure('topology_internal_binding_unverified',[$binding]);
            $matches[$internal][]=$binding;
        }
        if(count($matches)>1)return self::failure('topology_binding_ambiguous',array_merge(...array_values($matches)),count($matches));
        if($blocked)return self::failure((string)($blocked[0]['reason']??'topology_binding_blocked'),$blocked);
        if(!$matches)return self::failure('topology_binding_not_found');
        $internal=(string)array_key_first($matches);$bindings=reset($matches);
        $custom=QueryId::normalize($bindings[0]['query_builder_custom_query_id']??'');
        $documents=[];
        foreach($bindings as $binding){
            if(!array_key_exists('query_builder_custom_query_id',$binding)||QueryId::normalize($binding['query_builder_custom_query_id'])!==$custom)
                return self::failure('topology_binding_ambiguous',$bindings,1);
            foreach((array)($binding['template_ids']??[]) as $id)$documents[(int)$id]=true;
        }
        if($custom===''){
            if(($topology['native_internal_binding_revision']??null)!==1)return self::failure('topology_internal_binding_unverified',$bindings,1);
            $correlated=false;
            foreach((array)($topology['query_surfaces']??[]) as $surface){
                if(is_array($surface)&&isset($documents[(int)($surface['template_id']??0)])&&($surface['content_provider']??'')===$provider
                    &&QueryId::normalize($surface['query_id']??'')===$providerId&&strpos((string)($surface['widget_type']??''),'jet-smart-filters-')===0){$correlated=true;break;}
            }
            if(!$correlated)return self::failure('topology_internal_filter_unbound',$bindings,1);
        }
        $identity=$lookup($custom===''?$internal:$custom,$custom==='');
        if(empty($identity['resolved']))return self::failure((string)($identity['reason']??'query_identity_inventory_unavailable'),$bindings,(int)($identity['match_count']??0));
        $types=self::types($identity['post_types']??[]);
        $reason=$custom===''?'topology_internal_identity_changed':'topology_identity_changed';
        if((string)($identity['internal_query_id']??'')!==$internal||($identity['custom_query_id']??null)!==$custom||($identity['type']??'')!=='posts'||!$types)
            return self::failure($reason,$bindings,1);
        foreach($bindings as $binding){
            if(($binding['query_type']??'')!=='posts'||self::types($binding['post_types']??[])!==$types)return self::failure($reason,$bindings,1);
        }
        return ['resolved'=>true,'reason'=>'resolved','identity'=>$identity,'source'=>$custom===''?'elementor_runtime_topology_internal':'elementor_runtime_topology','evidence'=>$bindings,'match_count'=>1];
    }

    /** Snapshot adapter. Keep the legacy native-only entry point for consumers. */
    public static function resolve(string $provider,string $providerId,array $route,array $builder,array $topology):array{
        $result=self::resolveSnapshotTopology($provider,$providerId,$route,$builder,$topology);
        return !empty($result['resolved'])&&$result['source']==='elementor_runtime_topology_internal'?$result:[];
    }

    public static function resolveSnapshotTopology(string $provider,string $providerId,array $route,array $builder,array $topology):array{
        if(QueryId::normalize($route['query_builder_query_id']??'')!=='')return self::failure('explicit_custom_id_present');
        if(empty($builder['identity_index_complete']))return self::failure('query_identity_inventory_unavailable');
        $records=(array)($builder['identity_index']??[]);
        $lookup=static function(string $id,bool $internal)use($records):array{
            $rows=[];
            foreach($records as $row){
                if(!is_array($row))continue;
                if(($internal?(string)($row['id']??''):QueryId::normalize($row['custom_query_id']??''))===$id)$rows[]=$row;
            }
            $count=count($rows);
            if($count!==1)return ['resolved'=>false,'reason'=>$count?'query_identity_ambiguous':'query_identity_not_found','match_count'=>$count];
            $row=$rows[0];
            return ['resolved'=>true,'reason'=>'resolved','internal_query_id'=>(string)($row['id']??''),'custom_query_id'=>QueryId::normalize($row['custom_query_id']??''),'type'=>$row['type']??'',
                'post_types'=>!empty($row['post_type_bounded'])?($row['post_types']??[]):[],'query'=>$row,'source'=>'inventory_snapshot','match_count'=>1];
        };
        $result=self::resolveTopology($provider,$providerId,$topology,$lookup($providerId,false),$lookup);
        if(empty($result['resolved']))return $result;
        $identity=$result['identity'];
        return ['resolved'=>true,'query_builder_query_id'=>$identity['custom_query_id'],'query_builder_internal_id'=>$identity['internal_query_id'],
            'source'=>$result['source'],'query'=>$identity['query'],'details'=>['topology_evidence'=>array_slice($result['evidence'],0,5)],'authorizing'=>false];
    }
}
