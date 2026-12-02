<?php
/** Independent, opt-in source comparison for native post taxonomy and metadata indexes. */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Native_Index_Calculation {
    public const CONTRACT='mad4b.native-index-source-comparison.v1';

    public static function register():void {
        add_filter('jet-smart-filters/filters/indexed-data',[self::class,'observe'],PHP_INT_MAX,2);
    }

    /** Observe only the native calculation that already ran; never change its result. */
    public static function observe($indexed,$context) {
        try {
            if(!function_exists('is_admin')||is_admin()||is_user_logged_in()||
                !did_action('wp')||!is_array($context)||
                apply_filters('mad4b_presentation_observe_native_index_calculation',false)!==true)return $indexed;
            $manager=jet_smart_filters()->indexer??null;
            if(!is_object($manager)||($manager->is_indexer_enabled??false)!==true)return $indexed;
            $budget=apply_filters('mad4b_presentation_native_index_audit_budget',['objects'=>1000,'options'=>1000,'values'=>5000,'rows'=>10000]);
            if(!is_array($budget))return $indexed;
            $receipt=self::compare($indexed,$context,$manager->indexed_post_types??null,$budget);
            do_action('mad4b_presentation_native_index_calculation_observed',$receipt);
            // Aggregate parity can conceal swapped membership. Localization is
            // independently opt-in, and only its bounded summary is exported.
            if(class_exists('MAD4B_SCP_Native_Index_Reconciliation')&&
                apply_filters('mad4b_presentation_localize_native_index_drift',false)===true&&
                !empty($context['indexing_data']['tax_query'])){
                $plan=MAD4B_SCP_Native_Index_Reconciliation::plan_taxonomy($context,$budget);
                do_action('mad4b_presentation_native_index_reconciliation_observed',
                    MAD4B_SCP_Native_Index_Reconciliation::summary($plan));
            }
        }catch(Throwable $e) {
            // The independent audit must never interrupt the native provider.
        }
        return $indexed;
    }

    private static function id($value):?int {
        if(!is_int($value)&&(!is_string($value)||!preg_match('/^[1-9][0-9]*$/D',$value)))return null;
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        return $id===false?null:$id;
    }
    private static function count_value($value):?int {
        if($value===0||$value==='0')return 0;
        return self::id($value);
    }
    private static function unresolved(string $reason):array {
        return ['contract'=>self::CONTRACT,'state'=>'UNRESOLVED','reason'=>$reason,
            'options'=>0,'matched'=>0,'mismatched'=>0,'source'=>'direct_post_term_relationships',
            'certifies_query_membership'=>false,'certifies_index_calculation'=>false,'authorizing'=>false];
    }

    /** Compare the native query's reported ID scope, not a reconstructed query.
     * Direct relationships match the vendor's taxonomy index writer. Descendant
     * aggregation, custom index rows, and the native query's membership are
     * independent semantics and must not be inferred from this result. */
    public static function compare($indexed,$context,$types,array $budget):array {
        try {
            if(!is_array($indexed)||!is_array($context)||($context['type']??null)!=='post'||
                !is_array($context['indexing_data']??null)||!is_array($context['queried_ids']??null)||
                !is_array($types)||!$types)return self::unresolved('native_scope_unavailable');
            $object_limit=$budget['objects']??null;$option_limit=$budget['options']??null;
            if(!is_int($object_limit)||$object_limit<1||!is_int($option_limit)||$option_limit<1)
                return self::unresolved('invalid_audit_budget');
            $definitions=$context['indexing_data'];
            $kind=array_keys($definitions);
            if(!$kind||array_diff($kind,['tax_query','meta_query'])||array_diff(array_keys($indexed),$kind))
                return self::unresolved('unsupported_index_source');
            foreach($definitions as $fields)
                if(!is_array($fields)||!$fields)return self::unresolved('unsupported_index_source');
            // Validate the shared native object scope before dispatching subgroups.

            $ids=[];
            foreach($context['queried_ids'] as $value){
                $id=self::id($value);
                if($id===null)return self::unresolved('native_empty_or_invalid_scope');
                $ids[$id]=$id;
                if(count($ids)>$object_limit)return self::unresolved('object_budget_exceeded');
            }
            // Native wp_parse_id_list() can normalize its -1 empty sentinel to 1.
            if(!$ids||array_values($ids)===[1])return self::unresolved('native_empty_or_ambiguous_scope');
            $post_types=[];
            foreach($types as $type){
                if(!is_string($type)||!preg_match('/^[a-z0-9_-]+$/D',$type)||
                    !function_exists('is_post_type_viewable')||!is_post_type_viewable($type))
                    return self::unresolved('post_type_not_qualified');
                $post_types[$type]=$type;
            }
            if(count($kind)>1||count($definitions['meta_query']??[])>1)
                return self::compare_composite($indexed,$context,$post_types,$budget);
            if($kind===['meta_query'])
                return self::compare_metadata($indexed,$definitions['meta_query'],$ids,$post_types,$budget);
            $options=[];$term_ids=[];$n=0;
            $native=$indexed['tax_query']??[];
            if(!is_array($native))return self::unresolved('invalid_native_counts');
            foreach($definitions['tax_query'] as $tax=>$values){
                if(!is_string($tax)||!preg_match('/^[a-z0-9_-]+$/D',$tax)||
                    !function_exists('is_taxonomy_viewable')||!is_taxonomy_viewable($tax)||!is_array($values)||!$values)
                    return self::unresolved('taxonomy_not_qualified');
                foreach($values as $value){
                    $id=self::id($value);
                    if($id===null)return self::unresolved('unsupported_term_identity');
                    if(isset($options[$tax][$id]))continue;
                    if(++$n>$option_limit)return self::unresolved('option_budget_exceeded');
                    $options[$tax][$id]=0;
                    $term_ids[$id]=$id;
                }
            }
            if(!$n)return self::unresolved('no_qualified_options');
            foreach($native as $tax=>$counts){
                if(!isset($options[$tax])||!is_array($counts))return self::unresolved('native_option_scope_differs');
                foreach($counts as $term=>$count){
                    if(!isset($options[$tax][$term])||self::count_value($count)===null)
                        return self::unresolved('invalid_native_counts');
                }
            }
            global $wpdb;
            if(!is_object($wpdb)||!empty($wpdb->last_error))return self::unresolved('native_database_error');
            $placeholders=static fn(array $a,string $token)=>implode(',',array_fill(0,count($a),$token));
            $ip=$placeholders($ids,'%d');$tp=$placeholders($post_types,'%s');
            $xp=$placeholders($options,'%s');$vp=$placeholders($term_ids,'%d');
            $sql="SELECT tt.taxonomy AS taxonomy, tt.term_id AS term_id, COUNT(DISTINCT p.ID) AS total
                FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID
                INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id
                WHERE p.ID IN ($ip) AND p.post_type IN ($tp) AND p.post_status='publish'
                AND tt.taxonomy IN ($xp) AND tt.term_id IN ($vp)
                GROUP BY tt.taxonomy,tt.term_id";
            $prepared=$wpdb->prepare($sql,array_merge(array_values($ids),array_values($post_types),array_keys($options),array_values($term_ids)));
            if(!is_string($prepared)||$prepared==='')return self::unresolved('source_query_unavailable');
            $rows=$wpdb->get_results($prepared,ARRAY_A);
            if(!is_array($rows)||!empty($wpdb->last_error))return self::unresolved('source_database_error');
            $seen=[];
            foreach($rows as $row){
                $tax=$row['taxonomy']??null;$id=self::id($row['term_id']??null);$count=self::count_value($row['total']??null);
                if(!is_string($tax)||$id===null||$count===null||$count>count($ids))
                    return self::unresolved('invalid_source_result');
                // The SQL cross-product may include valid tax/term pairs not requested.
                if(!isset($options[$tax][$id]))continue;
                if(isset($seen[$tax][$id]))return self::unresolved('ambiguous_source_result');
                $seen[$tax][$id]=true;$options[$tax][$id]=$count;
            }
            $matched=0;$mismatched=0;
            foreach($options as $tax=>$counts){
                foreach($counts as $id=>$expected){
                    $actual=self::count_value($native[$tax][$id]??0);
                    if($actual===$expected)$matched++;else $mismatched++;
                }
            }
            return ['contract'=>self::CONTRACT,'state'=>$mismatched?'SOURCE_DIFFERS':'SOURCE_MATCHED',
                'options'=>$n,'matched'=>$matched,'mismatched'=>$mismatched,'source'=>'direct_post_term_relationships',
                'certifies_query_membership'=>false,'certifies_index_calculation'=>false,'authorizing'=>false];
        }catch(Throwable $e){return self::unresolved('source_comparison_unavailable');}
    }

    /** The native SQL groups item_key/item_value across query types. Split
     * only disjoint base keys; collisions cannot be attributed independently.
     * Count all authored options against one budget, and share the metadata
     * value-group budget across the actual number of eligible sources. */
    private static function compare_composite(array $indexed,array $context,array $types,array $budget):array {
        $definitions=$context['indexing_data'];
        $groups=[];$owners=[];$option_total=0;$meta_groups=0;
        $unresolved=static fn(string $reason)=>array_replace(self::unresolved($reason),['source'=>'composite_native_index_sources']);
        foreach($definitions as $kind=>$fields){
            if(isset($indexed[$kind])&&!is_array($indexed[$kind]))return $unresolved('invalid_native_counts');
            foreach($fields as $definition=>$values){
                if(!is_string($definition)||!is_array($values)||!$values)
                    return $unresolved('unqualified_composite_definition');
                $key=$kind==='meta_query'&&str_ends_with($definition,'|range')?substr($definition,0,-6):$definition;
                // Comma aliases and case-folding can overlap other groups.
                if(!preg_match('/^[a-z0-9_-]{1,128}$/D',$key))
                    return $unresolved('ambiguous_composite_key');
                $count=count($values);
                if($count>$budget['options']-$option_total)return $unresolved('option_budget_exceeded');
                $option_total+=$count;
                $groups[]=['kind'=>$kind,'definition'=>$definition,'key'=>$key,'values'=>$values];
                $owners[$key]=($owners[$key]??0)+1;
                if($kind==='meta_query')$meta_groups++;
            }
            foreach(array_keys($indexed[$kind]??[]) as $key){
                if(!is_string($key)||!array_key_exists($key,$owners))
                    return $unresolved('native_option_scope_differs');
                $defined=false;
                foreach($groups as $group)
                    if($group['kind']===$kind&&$group['key']===$key){$defined=true;break;}
                if(!$defined)return $unresolved('native_option_scope_differs');
            }
        }
        $value_limit=$budget['values']??5000;
        if(!is_int($value_limit)||$value_limit<1)return $unresolved('invalid_value_budget');
        $meta_share=$meta_groups?intdiv($value_limit,$meta_groups):0;
        $matched=0;$mismatched=0;$qualified=0;$unknown=0;$collisions=0;
        foreach($groups as $group){
            if($owners[$group['key']]!==1){$unknown++;$collisions++;continue;}
            if($group['kind']==='meta_query'&&$meta_share<1){$unknown++;continue;}
            $child=$context;
            $child['indexing_data']=[$group['kind']=>[$group['definition']=>$group['values']]];
            $native=[];
            if(array_key_exists($group['key'],$indexed[$group['kind']]??[]))
                $native[$group['kind']]=[$group['key']=>$indexed[$group['kind']][$group['key']]];
            $child_budget=array_replace($budget,['options'=>count($group['values']),'values'=>$meta_share]);
            $result=self::compare($native,$child,$types,$child_budget);
            if(!in_array($result['state'],['SOURCE_MATCHED','SOURCE_DIFFERS'],true)){$unknown++;continue;}
            $qualified++;
            $matched+=$result['matched'];$mismatched+=$result['mismatched'];
        }
        return ['contract'=>self::CONTRACT,'source'=>'composite_native_index_sources',
            'state'=>$unknown?($qualified?'SOURCE_PARTIAL':'UNRESOLVED'):($mismatched?'SOURCE_DIFFERS':'SOURCE_MATCHED'),
            'complete'=>$unknown===0,'groups'=>count($groups),'qualified_groups'=>$qualified,
            'unresolved_groups'=>$unknown,'colliding_groups'=>$collisions,
            'options'=>$matched+$mismatched,'matched'=>$matched,'mismatched'=>$mismatched,
            'certifies_query_membership'=>false,'certifies_index_calculation'=>false,'authorizing'=>false];
    }

    /** Canonical scalar values only: no SQL collation, loose numeric matching,
     * serialized fields or provider-specific transformations are assumed. */
    private static function scalar_token($value):?string {
        if(!is_int($value)&&!is_string($value))return null;
        $value=(string)$value;
        if(strlen($value)>128||!preg_match('/^[a-z0-9_-]+$/D',$value))return null;
        if(is_numeric($value)&&self::integer_token($value)===null)return null;
        return $value;
    }
    private static function integer_token($value):?int {
        if(!is_int($value)&&!is_string($value))return null;
        if(!preg_match('/^(0|-?[1-9][0-9]*)$/D',(string)$value))return null;
        $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>-9007199254740991,'max_range'=>9007199254740991]]);
        return $n===false?null:$n;
    }
    /** The installed provider builds integer range endpoints. Decimal source
     * values are qualified only when precision safely preserves those boundaries. */
    private static function range_number($value):int|float|null {
        $integer=self::integer_token($value);
        if($integer!==null)return $integer;
        if(!is_string($value)||!preg_match('/^-?(0|[1-9][0-9]{0,8})[.][0-9]{1,6}$/D',$value))return null;
        $number=(float)$value;
        return is_finite($number)?$number:null;
    }

    /** Decode only a canonical flat string array. No objects, references,
     * nested arrays, arbitrary bytes, or executable serialization types. */
    private static function flat_options($raw):?array {
        if(!is_string($raw)||strlen($raw)>65536||
            !preg_match('/^a:[0-9]{1,3}:\{(?:(?:i:[0-9]+;|s:[0-9]+:"[a-z0-9_-]+";)s:[0-9]+:"[a-z0-9_-]+";)*\}$/D',$raw))return null;
        $data=@unserialize($raw,['allowed_classes'=>false,'max_depth'=>2]);
        if(!is_array($data)||count($data)>250||serialize($data)!==$raw)return null;
        $list=array_is_list($data);$tokens=[];
        foreach($data as $key=>$value){
            if(!is_string($value))return null;
            if($list){
                // The vendor reserves these strings for checkbox maps.
                if(in_array($value,['true','false'],true))return null;
                $token=self::scalar_token($value);
            }else{
                if(!is_string($key)||!in_array($value,['true','false'],true))return null;
                if($value==='false')continue;
                $token=self::scalar_token($key);
            }
            if($token===null||isset($tokens[$token]))return null;
            $tokens[$token]=true;
        }
        return array_keys($tokens);
    }

    private static function meta_unresolved(string $reason):array {
        return array_replace(self::unresolved($reason),['source'=>'direct_post_metadata']);
    }

    /** Single-key scalar or integer-range scopes, without touching the index.
     * Count native source rows, not just distinct objects: range buckets can
     * include multiple values of one object. Identical duplicate rows are
     * unqualified because full and incremental indexing treat them differently. */
    private static function compare_metadata(array $indexed,array $definitions,array $ids,array $types,array $budget):array {
        if(count($definitions)!==1)return self::meta_unresolved('multiple_meta_keys_not_qualified');
        $definition=array_key_first($definitions);
        $range=is_string($definition)&&str_ends_with($definition,'|range');
        $key=$range?substr($definition,0,-6):$definition;
        if(!is_string($key)||!preg_match('/^[a-z0-9_-]{1,128}$/D',$key))
            return self::meta_unresolved('unsupported_meta_key');
        $values=$definitions[$definition];
        if(!is_array($values)||!$values)return self::meta_unresolved('no_qualified_options');
        $options=[];$bounds=[];
        foreach($values as $label=>$value){
            if($range){
                if(!is_array($value)||!array_key_exists('min',$value)||!array_key_exists('max',$value))
                    return self::meta_unresolved('invalid_range_definition');
                $min=self::integer_token($value['min']);$max=self::integer_token($value['max']);
                if($min===null||$max===null||$min>$max||(string)$label!==$min.'_'.$max)
                    return self::meta_unresolved('unsupported_range_definition');
                $token=(string)$label;$bounds[$token]=[$min,$max];
            }else{
                $token=self::scalar_token($value);
                if($token===null)return self::meta_unresolved('unsupported_scalar_option');
            }
            $options[$token]=0;
            if(count($options)>$budget['options'])return self::meta_unresolved('option_budget_exceeded');
        }
        $native=$indexed['meta_query']??[];
        if(!is_array($native)||array_diff(array_keys($native),[$key])||
            (isset($native[$key])&&!is_array($native[$key])))return self::meta_unresolved('native_option_scope_differs');
        $counts=$native[$key]??[];
        foreach($counts as $token=>$count){
            if(!array_key_exists($token,$options)||self::count_value($count)===null)
                return self::meta_unresolved('invalid_native_counts');
        }
        $limit=$budget['values']??5000;
        if(!is_int($limit)||$limit<1||$limit===PHP_INT_MAX)return self::meta_unresolved('invalid_value_budget');
        global $wpdb;
        if(!is_object($wpdb)||!empty($wpdb->last_error))return self::meta_unresolved('native_database_error');
        $ip=implode(',',array_fill(0,count($ids),'%d'));
        $tp=implode(',',array_fill(0,count($types),'%s'));
        // Keep original scalar spellings for qualification, even when database
        // collation would group values together. No user-supplied SQL fragments.
        $sql="SELECT BINARY pm.meta_key AS meta_key, BINARY pm.meta_value AS meta_value,
            COUNT(*) AS total, COUNT(DISTINCT p.ID) AS objects
            FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID
            WHERE p.ID IN ($ip) AND p.post_type IN ($tp) AND p.post_status='publish'
            AND pm.meta_key=%s AND pm.meta_value<>'' AND pm.meta_value IS NOT NULL
            GROUP BY BINARY pm.meta_key,BINARY pm.meta_value LIMIT %d";
        $prepared=$wpdb->prepare($sql,array_merge(array_values($ids),array_values($types),[$key,$limit+1]));
        if(!is_string($prepared)||$prepared==='')return self::meta_unresolved('source_query_unavailable');
        $rows=$wpdb->get_results($prepared,ARRAY_A);
        if(!is_array($rows)||!empty($wpdb->last_error))return self::meta_unresolved('source_database_error');
        if(count($rows)>$limit)return self::meta_unresolved('value_budget_exceeded');
        $seen=[];$representation=null;$decimal=false;$serialized_rows=0;
        foreach($rows as $row){
            $value=$row['meta_value']??null;
            $total=self::count_value($row['total']??null);
            $objects=self::count_value($row['objects']??null);
            if(($row['meta_key']??null)!==$key||$total===null||$objects===null||
                $total<1||$objects<1||$objects>count($ids)||$total!==$objects)
                return self::meta_unresolved('ambiguous_metadata_rows');
            if(!is_string($value)&&!is_int($value))return self::meta_unresolved('unsupported_or_ambiguous_source_value');
            $raw=(string)$value;
            if(isset($seen[$raw]))return self::meta_unresolved('unsupported_or_ambiguous_source_value');
            $seen[$raw]=true;
            if($range){
                $number=self::range_number($value);
                if($number===null)return self::meta_unresolved('unsupported_range_source');
                if(is_float($number))$decimal=true;
                foreach($bounds as $bucket=>[$min,$max]){
                    if($number>=$min&&$number<=$max){
                        if($options[$bucket]>PHP_INT_MAX-$total)return self::meta_unresolved('source_count_overflow');
                        $options[$bucket]+=$total;
                    }
                }
            }else{
                $token=self::scalar_token($value);
                $flat=$token===null?self::flat_options($value):null;
                $mode=$token!==null?'scalar':($flat!==null?'serialized':null);
                if($mode===null||($representation!==null&&$representation!==$mode))
                    return self::meta_unresolved('mixed_or_unsupported_metadata_representation');
                $representation=$mode;
                if($mode==='serialized'){
                    $serialized_rows+=$total;
                    if($serialized_rows>count($ids))return self::meta_unresolved('multiple_serialized_rows_per_object_possible');
                    foreach($flat as $option){
                        if(!array_key_exists($option,$options))continue;
                        // The same option in distinct serialized groups may
                        // belong to one object: do not guess incremental dedup.
                        if($options[$option]!==0)return self::meta_unresolved('serialized_option_overlap_unqualified');
                        $options[$option]=$total;
                    }
                }elseif(array_key_exists($token,$options))$options[$token]=$total;
            }
        }
        $matched=0;$mismatched=0;
        foreach($options as $token=>$expected){
            if(self::count_value($counts[$token]??0)===$expected)$matched++;else $mismatched++;
        }
        return ['contract'=>self::CONTRACT,'state'=>$mismatched?'SOURCE_DIFFERS':'SOURCE_MATCHED',
            'options'=>count($options),'matched'=>$matched,'mismatched'=>$mismatched,
            'source'=>$range?($decimal?'direct_post_metadata_decimal_values_in_integer_ranges':'direct_post_metadata_integer_range'):($representation==='serialized'?'direct_post_metadata_flat_serialized':'direct_post_metadata_scalar'),
            'certifies_query_membership'=>false,'certifies_index_calculation'=>false,'authorizing'=>false];
    }

}
