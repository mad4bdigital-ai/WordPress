<?php
/** Read-only localization of native index drift. No repair authority. */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Native_Index_Reconciliation {
    public const CONTRACT='mad4b.native-index-reconciliation-plan.v1';

    private static function positive($v):?int {
        if(!is_int($v)&&(!is_string($v)||!preg_match('/^[1-9][0-9]*$/D',$v)))return null;
        $id=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        return $id===false?null:$id;
    }
    private static function incomplete(string $reason):array {
        return ['contract'=>self::CONTRACT,'state'=>'UNRESOLVED','reason'=>$reason,
            'complete'=>false,'candidate_objects'=>0,'missing_rows'=>0,'extra_rows'=>0,'duplicate_rows'=>0,
            'execution_ready'=>false,'authorizing'=>false,'mutation_granted'=>false];
    }

    /** Internal, explicit taxonomy audit. Native table identity is resolved
     * from the loaded provider, never from caller-supplied SQL or table names.
     * A plan identifies candidate objects, not permission to rewrite them. */
    public static function plan_taxonomy(array $context,array $budget):array {
        try {
            if(($context['type']??null)!=='post'||!is_array($context['queried_ids']??null)||
                !is_array($context['indexing_data']['tax_query']??null)||
                !$context['indexing_data']['tax_query'])return self::incomplete('native_taxonomy_scope_unavailable');
            foreach(['objects','options','rows'] as $field)
                if(!is_int($budget[$field]??null)||$budget[$field]<1||$budget[$field]===PHP_INT_MAX)
                    return self::incomplete('invalid_audit_budget');
            if(!function_exists('jet_smart_filters')||!class_exists('Jet_Smart_Filters_DB')||
                !class_exists('Jet_Smart_Filters_Indexer_Manager'))return self::incomplete('native_indexer_unavailable');
            $manager=jet_smart_filters()->indexer??null;
            if(!($manager instanceof Jet_Smart_Filters_Indexer_Manager)||$manager->is_indexer_enabled!==true)
                return self::incomplete('native_indexer_unavailable');
            $table=Jet_Smart_Filters_DB::get_table_full_name('indexer');
            if(!is_string($table)||!preg_match('/^[a-zA-Z0-9_]+$/D',$table)||$manager->table_name!==$table)
                return self::incomplete('native_table_identity_unqualified');
            $ids=[];$types=[];$options=[];$terms=[];$n=0;
            foreach($context['queried_ids'] as $value){
                $id=self::positive($value);
                if($id===null)return self::incomplete('ambiguous_object_scope');
                $ids[$id]=$id;
                if(count($ids)>$budget['objects'])return self::incomplete('object_budget_exceeded');
            }
            if(!$ids||array_values($ids)===[1])return self::incomplete('ambiguous_object_scope');
            foreach((array)$manager->indexed_post_types as $type){
                if(!is_string($type)||!is_post_type_viewable($type))return self::incomplete('post_type_not_qualified');
                $types[$type]=$type;
            }
            if(!$types)return self::incomplete('post_type_not_qualified');
            // Native item_key is shared by taxonomy and metadata grouping.
            // Reject overlapping authored keys rather than assign ambiguous rows.
            if(array_diff(array_keys($context['indexing_data']),['tax_query','meta_query']))
                return self::incomplete('unsupported_index_source');
            $meta=$context['indexing_data']['meta_query']??[];
            if(!is_array($meta))return self::incomplete('ambiguous_meta_scope');
            foreach(array_keys($meta) as $key){
                if(!is_string($key)||!preg_match('/^[a-z0-9_-]+(?:[|]range)?$/D',$key))
                    return self::incomplete('ambiguous_meta_scope');
                $base=str_ends_with($key,'|range')?substr($key,0,-6):$key;
                if(array_key_exists($base,$context['indexing_data']['tax_query']))
                    return self::incomplete('shared_native_index_key');
            }
            foreach($context['indexing_data']['tax_query'] as $tax=>$values){
                if(!is_string($tax)||!preg_match('/^[a-z0-9_-]{1,50}$/D',$tax)||
                    !is_taxonomy_viewable($tax)||!is_array($values)||!$values)
                    return self::incomplete('taxonomy_not_qualified');
                foreach($values as $value){
                    $id=self::positive($value);
                    if($id===null)return self::incomplete('unsupported_term_identity');
                    if(isset($options[$tax][$id]))continue;
                    if(++$n>$budget['options'])return self::incomplete('option_budget_exceeded');
                    $options[$tax][$id]=true;$terms[$id]=$id;
                }
            }
            ksort($ids,SORT_NUMERIC);ksort($types,SORT_STRING);
            ksort($terms,SORT_NUMERIC);ksort($options,SORT_STRING);
            foreach($options as &$values)ksort($values,SORT_NUMERIC);
            unset($values);
            global $wpdb;
            if(!is_object($wpdb)||!empty($wpdb->last_error))return self::incomplete('native_database_error');
            $ph=static fn($a,$t)=>implode(',',array_fill(0,count($a),$t));
            $ip=$ph($ids,'%d');$tp=$ph($types,'%s');$xp=$ph($options,'%s');$vp=$ph($terms,'%d');
            $scope_args=array_merge(array_values($ids),array_values($types));
            $scope_sql=$wpdb->prepare("SELECT ID AS item_id FROM {$wpdb->posts}
                WHERE ID IN ($ip) AND post_type IN ($tp) AND post_status='publish' AND post_password=''", $scope_args);
            if(!is_string($scope_sql))return self::incomplete('source_query_unavailable');
            $scope=$wpdb->get_results($scope_sql,ARRAY_A);
            if(!is_array($scope)||!empty($wpdb->last_error)||count($scope)!==count($ids))
                return self::incomplete('public_object_scope_not_verified');
            $qualified=[];
            foreach($scope as $row){
                $id=self::positive($row['item_id']??null);
                if($id===null||!isset($ids[$id])||isset($qualified[$id]))
                    return self::incomplete('public_object_scope_not_verified');
                $qualified[$id]=true;
            }
            $args=array_merge(array_values($ids),array_keys($options),array_values($terms));
            // Public published source relationships only. No source metadata
            // or index rows from other objects, taxonomies or options.
            $source="SELECT p.ID AS item_id, tt.taxonomy AS item_key, tt.term_id AS item_value
                FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID
                INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id
                WHERE p.ID IN ($ip) AND p.post_type IN ($tp) AND p.post_status='publish' AND p.post_password=''
                AND tt.taxonomy IN ($xp) AND tt.term_id IN ($vp) LIMIT %d";
            $source_args=array_merge(array_values($ids),array_values($types),array_keys($options),array_values($terms),[$budget['rows']+1]);
            $actual="SELECT item_id,item_key,item_value FROM `{$table}`
                WHERE type='post' AND item_query='tax_query' AND item_id IN ($ip)
                AND item_key IN ($xp) AND item_value IN ($vp) LIMIT %d";
            $source_sql=$wpdb->prepare($source,$source_args);
            $actual_sql=$wpdb->prepare($actual,array_merge($args,[$budget['rows']+1]));
            if(!is_string($source_sql)||!is_string($actual_sql))return self::incomplete('source_query_unavailable');
            $expected_rows=$wpdb->get_results($source_sql,ARRAY_A);
            if(!is_array($expected_rows)||!empty($wpdb->last_error))return self::incomplete('source_database_error');
            if(count($expected_rows)>$budget['rows'])return self::incomplete('row_budget_exceeded');
            $actual_rows=$wpdb->get_results($actual_sql,ARRAY_A);
            if(!is_array($actual_rows)||!empty($wpdb->last_error))return self::incomplete('index_database_error');
            if(count($actual_rows)>$budget['rows']-count($expected_rows))return self::incomplete('row_budget_exceeded');
            $sets=[];
            foreach([$expected_rows,$actual_rows] as $which=>$rows){
                $set=[];
                foreach($rows as $row){
                    $object=self::positive($row['item_id']??null);$tax=$row['item_key']??null;$term=self::positive($row['item_value']??null);
                    if($object===null||!isset($ids[$object])||!is_string($tax)||$term===null)
                        return self::incomplete('unqualified_index_row');
                    // IN predicates produce a cross-product; ignore only
                    // valid but unauthored tax/term combinations.
                    if(!isset($options[$tax])||!isset($terms[$term]))return self::incomplete('foreign_index_row');
                    if(!isset($options[$tax][$term]))continue;
                    $key=$tax.':'.$term;
                    $set[$object][$key]=($set[$object][$key]??0)+1;
                    if($which===0&&$set[$object][$key]!==1)return self::incomplete('ambiguous_source_rows');
                }
                ksort($set,SORT_NUMERIC);
                foreach($set as &$rows_by_key)ksort($rows_by_key,SORT_STRING);
                unset($rows_by_key);
                $sets[]=$set;
            }
            [$expected,$observed]=$sets;
            $missing=0;$extra=0;$duplicates=0;$candidates=[];
            foreach($ids as $id){
                $e=$expected[$id]??[];$a=$observed[$id]??[];
                $m=0;$x=0;$d=0;
                foreach($e as $key=>$count)if(!isset($a[$key]))$m++;
                foreach($a as $key=>$count){
                    if(!isset($e[$key]))$x++;
                    $d+=max(0,$count-1);
                }
                if($m||$x||$d)$candidates[$id]=['missing'=>$m,'extra'=>$x,'duplicates'=>$d];
                $missing+=$m;$extra+=$x;$duplicates+=$d;
            }
            ksort($candidates,SORT_NUMERIC);
            // Revision binds exact source and index row multisets, not just
            // aggregate counts. Internal plan only, never a mutation token.
            $revision=hash('sha256',serialize([$options,$ids,$types,$expected,$observed]));
            return ['contract'=>self::CONTRACT,'state'=>$candidates?'CANDIDATES_LOCALIZED':'NO_ROW_DRIFT',
                'complete'=>true,'source_scope'=>'direct_public_post_taxonomy_rows','revision'=>$revision,
                'candidate_objects'=>count($candidates),'missing_rows'=>$missing,'extra_rows'=>$extra,'duplicate_rows'=>$duplicates,
                'candidates'=>$candidates,'native_method'=>'post_updated',
                'next_step'=>$candidates?'qualify_complete_object_index_before_repair':'verify_native_aggregate_calculation',
                'requires_full_object_scope'=>true,'snapshot_atomic'=>false,'requires_revalidation'=>true,'execution_ready'=>false,'authorizing'=>false,'mutation_granted'=>false];
        }catch(Throwable $e){return self::incomplete('localization_unavailable');}
    }

    /**
     * Internal preflight of the complete native post_updated() write scope.
     * Uses the manager's actual global definitions, not the visible filter
     * subset. Does not invoke remove_single_data/add_single_data/post_updated.
     * Native filters_data() may configure its database session, but this
     * preflight never changes persisted index or source records.
     */
    public static function qualify_full_object_scope(array $context,array $previous,array $budget):array {
        try {
            $fresh=self::plan_taxonomy($context,$budget);
            if(($fresh['state']??null)!=='CANDIDATES_LOCALIZED'||
                ($previous['contract']??null)!==self::CONTRACT||
                !is_string($previous['revision']??null)||
                !hash_equals($fresh['revision'],$previous['revision']))
                return self::incomplete('localization_revision_not_current');
            $projection=self::project_objects($context,array_keys($fresh['candidates']),$budget,$fresh['revision']);
            if(($projection['state']??null)==='FULL_OBJECT_SCOPE_PROJECTED'&&
                !$projection['missing_rows']&&!$projection['extra_rows']&&!$projection['duplicate_rows']&&!$projection['numeric_drift_rows'])
                return self::incomplete('localized_drift_no_longer_observed');
            return $projection;
        }catch(Throwable $e){return self::incomplete('complete_object_scope_unavailable');}
    }

    /** Independently recompute exact source and index row sets for fixed IDs.
     * Used both before native execution and for readback after the drift is gone. */
    private static function project_objects(array $context,array $objects,array $budget,string $localization_revision):array {
        try {
            if(!$objects||count($objects)>($budget['objects']??0))return self::incomplete('object_budget_exceeded');
            foreach(['objects','options','rows'] as $field)
                if(!is_int($budget[$field]??null)||$budget[$field]<1||$budget[$field]===PHP_INT_MAX)
                    return self::incomplete('invalid_audit_budget');
            $ids=[];
            foreach($objects as $id){
                if(!is_int($id)||$id<1||isset($ids[$id]))return self::incomplete('ambiguous_object_scope');
                $ids[$id]=true;
            }
            sort($objects,SORT_NUMERIC);
            $manager=jet_smart_filters()->indexer??null;
            if(!($manager instanceof Jet_Smart_Filters_Indexer_Manager)||$manager->is_indexer_enabled!==true)
                return self::incomplete('native_indexer_unavailable');
            if(!is_callable([$manager,'filters_data'])||!is_callable([$manager,'post_updated']))
                return self::incomplete('native_object_reindex_unavailable');
            // The native writer may append arbitrary provider-specific rows.
            // No generic complete-scope assertion is justified in that case.
            if(!function_exists('has_filter')||has_filter('jet-smart-filters/indexer/single-item-data')!==false||
                has_filter('jet-smart-filters/indexer/get-post-meta')!==false)
                return self::incomplete('custom_index_writer_not_qualified');
            $definitions=$manager->filters_data();
            $schema=self::object_schema($definitions,$budget['options']);
            if($schema===null)return self::incomplete('global_index_definition_not_qualified');
            foreach(array_keys($context['indexing_data']['tax_query']) as $tax)
                if(!isset($schema['tax'][$tax]))return self::incomplete('localized_taxonomy_not_in_global_definition');
            global $wpdb;
            if(!is_object($wpdb)||!empty($wpdb->last_error))return self::incomplete('native_database_error');
            $table=Jet_Smart_Filters_DB::get_table_full_name('indexer');
            if($table!==$manager->table_name||!is_string($table)||!preg_match('/^[a-zA-Z0-9_]+$/D',$table))
                return self::incomplete('native_table_identity_unqualified');
            $ph=implode(',',array_fill(0,count($objects),'%d'));
            $sql=$wpdb->prepare("SELECT item_id,item_query,item_key,item_value,item_value_num FROM `{$table}`
                WHERE type='post' AND item_id IN ($ph) LIMIT %d",array_merge($objects,[$budget['rows']+1]));
            $rows=is_string($sql)?$wpdb->get_results($sql,ARRAY_A):null;
            if(!is_array($rows)||!empty($wpdb->last_error))return self::incomplete('complete_index_read_unavailable');
            if(count($rows)>$budget['rows'])return self::incomplete('row_budget_exceeded');
            $observed=[];$expected=[];$post_types=[];$numeric_drift=[];$numeric_rows=[];$remaining=$budget['rows']-count($rows);
            foreach($rows as $row){
                $id=self::positive($row['item_id']??null);
                $kind=$row['item_query']??null;$key=$row['item_key']??null;$value=$row['item_value']??null;
                if($id===null||!isset($ids[$id])||!is_string($key)||
                    !in_array($kind,['tax_query','meta_query'],true))return self::incomplete('unknown_object_index_row');
                if($kind==='tax_query'){
                    if(!isset($schema['tax'][$key])||self::positive($value)===null)
                        return self::incomplete('unknown_object_index_row');
                }elseif(!isset($schema['meta'][$key])||self::object_token($value)===null)
                    return self::incomplete('unknown_object_index_row');
                $number=self::expected_numeric((string)$value);
                if($number===false||!array_key_exists('item_value_num',$row))
                    return self::incomplete('numeric_index_representation_not_qualified');
                $identity=serialize([$kind,$key,(string)$value]);
                $observed[$id][$identity]=($observed[$id][$identity]??0)+1;
                $actual_number=$row['item_value_num'];
                if($actual_number!==null&&(!is_string($actual_number)||!preg_match('/^-?[0-9]{1,14}[.][0-9]{6}$/D',$actual_number)))
                    return self::incomplete('numeric_index_representation_not_qualified');
                $numeric_key=serialize([$identity,$actual_number]);
                $numeric_rows[$id][$numeric_key]=($numeric_rows[$id][$numeric_key]??0)+1;
                if($actual_number!==$number)$numeric_drift[$id]=($numeric_drift[$id]??0)+1;
            }
            foreach($objects as $id){
                $post=get_post($id);
                if(!($post instanceof WP_Post)||$post->ID!==$id||$post->post_status!=='publish'||
                    $post->post_password!==''||!in_array($post->post_type,$manager->indexed_post_types,true)||
                    !is_post_type_viewable($post->post_type))return self::incomplete('public_object_scope_not_verified');
                $post_types[$id]=$post->post_type;
                $projection=[];
                if($schema['tax']){
                    $terms=wp_get_post_terms($id,array_keys($schema['tax']));
                    if(!is_array($terms))return self::incomplete('native_term_scope_unavailable');
                    if(count($terms)>$remaining)return self::incomplete('row_budget_exceeded');
                    foreach($terms as $term){
                        if(!($term instanceof WP_Term)||!isset($schema['tax'][$term->taxonomy])||
                            self::positive($term->term_id)===null)return self::incomplete('native_term_scope_unavailable');
                        $projection[serialize(['tax_query',$term->taxonomy,(string)$term->term_id])]=1;
                    }
                }
                foreach($schema['meta'] as $key=>$rule){
                    $values=get_post_meta($id,$key,false);
                    if(!is_array($values))return self::incomplete('metadata_scope_unavailable');
                    if(count($values)>$remaining)return self::incomplete('row_budget_exceeded');
                    $remaining-=count($values);
                    // The writer's scalar/first-value and full-index semantics
                    // can diverge for multirow, serialized or coerced values.
                    $values=array_values(array_filter($values,static fn($v)=>$v!==''&&$v!==null&&$v!==false));
                    if(count($values)>1)return self::incomplete('multiple_metadata_rows_not_qualified');
                    if(!$values)continue;
                    $token=self::object_token($values[0]);
                    if($token===null)return self::incomplete('metadata_representation_not_qualified');
                    if($rule['mode']==='range'){
                        if(!preg_match('/^(0|-?[1-9][0-9]*)$/D',$token)||!is_numeric($token))
                            return self::incomplete('metadata_range_not_qualified');
                        $number=filter_var($token,FILTER_VALIDATE_INT);
                        if($number===false||abs((float)$number)>9007199254740991)
                            return self::incomplete('metadata_range_not_qualified');
                        if($number<$rule['min']||$number>$rule['max'])continue;
                    }elseif($rule['values']&&!isset($rule['values'][$token]))continue;
                    $projection[serialize(['meta_query',$key,$token])]=1;
                }
                if(count($projection)>$remaining)return self::incomplete('row_budget_exceeded');
                $remaining-=count($projection);
                ksort($projection,SORT_STRING);
                $expected[$id]=$projection;
            }
            // Detect provider definition changes during preflight. The data
            // snapshot is not atomic and must be refreshed by any executor.
            $after=self::object_schema($manager->filters_data(),$budget['options']);
            if($after!==$schema)return self::incomplete('global_index_definition_changed');
            $delta=[];$missing=0;$extra=0;$duplicates=0;$numeric=0;
            foreach($objects as $id){
                $e=$expected[$id];$a=$observed[$id]??[];
                ksort($a,SORT_STRING);$observed[$id]=$a;
                $m=count(array_diff_key($e,$a));$x=count(array_diff_key($a,$e));$d=0;
                foreach($a as $count)$d+=max(0,$count-1);
                $delta[$id]=['missing'=>$m,'extra'=>$x,'duplicates'=>$d,'numeric_drift'=>$numeric_drift[$id]??0];
                $numeric+=$numeric_drift[$id]??0;
                $missing+=$m;$extra+=$x;$duplicates+=$d;
            }
            foreach($expected as $projection)foreach(array_keys($projection) as $identity){
                // Identities are produced locally from validated scalar values.
                $parts=unserialize($identity,['allowed_classes'=>false]);
                if(self::expected_numeric($parts[2])===false)return self::incomplete('numeric_index_representation_not_qualified');
            }
            ksort($numeric_rows,SORT_NUMERIC);
            foreach($numeric_rows as &$row_set)ksort($row_set,SORT_STRING);
            unset($row_set);
            ksort($numeric_drift,SORT_NUMERIC);
            // Cache impact includes previous indexed memberships, even when
            // those terms are no longer assigned to the source post.
            $dependencies=[];
            foreach($objects as $id){
                $type=$post_types[$id];
                if(!preg_match('/^[a-z0-9_-]+$/D',$type))
                    return self::incomplete('cache_dependency_identity_unqualified');
                $dependencies['post:'.$id]=true;
                $dependencies['query_pt:'.$type]=true;
                foreach(array_keys(($expected[$id]??[])+($observed[$id]??[])) as $identity){
                    $parts=unserialize($identity,['allowed_classes'=>false]);
                    if($parts[0]!=='tax_query')continue;
                    $dependencies['term:'.$parts[1].':'.$parts[2]]=true;
                    $dependencies['query_tax:'.$parts[1].':'.$parts[2]]=true;
                    $dependencies['query_taxonomy:'.$parts[1]]=true;
                }
            }
            // A zero-result query or empty filter can still change.
            foreach(array_keys($schema['tax']) as $tax)
                $dependencies['query_taxonomy:'.$tax]=true;
            $dependencies=array_keys($dependencies);sort($dependencies,SORT_STRING);
            $source_revision=hash('sha256',serialize([$table,$schema,$post_types,$expected]));
            return ['contract'=>self::CONTRACT,'state'=>'FULL_OBJECT_SCOPE_PROJECTED','complete'=>true,
                'source_scope'=>'native_global_post_index_definition','candidate_objects'=>count($objects),
                'missing_rows'=>$missing,'extra_rows'=>$extra,'duplicate_rows'=>$duplicates,'numeric_drift_rows'=>$numeric,'candidates'=>$delta,
                'localization_revision'=>$localization_revision,'source_revision'=>$source_revision,
                'revision'=>hash('sha256',serialize([$source_revision,$observed,$numeric_rows,$localization_revision,$dependencies])),
                'cache_dependencies'=>$dependencies,
                'next_step'=>'revalidate_scope_and_qualify_native_execution','native_method'=>'post_updated',
                'requires_full_object_scope'=>false,'snapshot_atomic'=>false,'requires_revalidation'=>true,
                'execution_ready'=>false,'authorizing'=>false,'mutation_granted'=>false];
        }catch(Throwable $e){return self::incomplete('complete_object_scope_unavailable');}
    }

    /** DECIMAL(20,6) is the installed native schema. Only exact
     * canonical integers inside its representable range are qualified. */
    private static function expected_numeric(string $value):string|false|null {
        if(!is_numeric($value))return null;
        if(!preg_match('/^(0|-?[1-9][0-9]{0,13})$/D',$value))return false;
        return $value.'.000000';
    }

    /** A readback compares the original source projection, not the old
     * mismatch count. No external authorization or closure is implied. */
    public static function verify_full_object_scope(array $context,array $baseline,array $budget):array {
        try {
            if(($baseline['contract']??null)!==self::CONTRACT||
                ($baseline['state']??null)!=='FULL_OBJECT_SCOPE_PROJECTED'||
                !is_array($baseline['candidates']??null)||!$baseline['candidates']||
                !is_string($baseline['source_revision']??null)||!preg_match('/^[a-f0-9]{64}$/D',$baseline['source_revision'])||
                !is_string($baseline['localization_revision']??null)||!preg_match('/^[a-f0-9]{64}$/D',$baseline['localization_revision']))
                return self::incomplete('baseline_projection_unqualified');
            $after=self::project_objects($context,array_keys($baseline['candidates']),$budget,$baseline['localization_revision']);
            if(($after['state']??null)!=='FULL_OBJECT_SCOPE_PROJECTED')return $after;
            $stable=hash_equals($baseline['source_revision'],$after['source_revision']);
            $equal=!$after['missing_rows']&&!$after['extra_rows']&&!$after['duplicate_rows']&&!$after['numeric_drift_rows'];
            return ['contract'=>self::CONTRACT,'state'=>!$stable?'SOURCE_CHANGED':($equal?'INDEX_READBACK_MATCHED':'INDEX_READBACK_DIFFERS'),
                'complete'=>true,'source_stable'=>$stable,'index_rows_verified'=>$stable&&$equal,
                'candidate_objects'=>$after['candidate_objects'],'missing_rows'=>$after['missing_rows'],
                'extra_rows'=>$after['extra_rows'],'duplicate_rows'=>$after['duplicate_rows'],'numeric_drift_rows'=>$after['numeric_drift_rows'],
                'snapshot_atomic'=>false,'certifies_live_behavior'=>false,'execution_ready'=>false,'authorizing'=>false,'mutation_granted'=>false];
        }catch(Throwable $e){return self::incomplete('readback_unavailable');}
    }

    /**
     * Read-only post-repair impact handoff for the existing Cache Lifecycle
     * owner. Baseline is internal pre-write evidence, not an external token.
     * Never treats absent graph edges or successful index readback as closure.
     */
    public static function plan_verified_cache_impact(array $context,array $baseline,array $budget):array {
        $base=['contract'=>'mad4b.native-index-cache-impact.v1','state'=>'UNRESOLVED',
            'index_rows_verified'=>false,'coverage_complete'=>false,
            'cache_invalidated'=>false,'browser_verified'=>false,'authorizing'=>false];
        $readback=self::verify_full_object_scope($context,$baseline,$budget);
        if(($readback['state']??null)!=='INDEX_READBACK_MATCHED'||empty($readback['index_rows_verified']))
            return array_replace($base,['reason'=>'index_readback_not_verified']);
        $before=$baseline['cache_dependencies']??null;
        if(!is_array($before)||!array_is_list($before)||!$before)
            return array_replace($base,['reason'=>'prewrite_dependency_evidence_missing']);
        $after=self::project_objects($context,array_keys($baseline['candidates']),$budget,$baseline['localization_revision']);
        if(($after['state']??null)!=='FULL_OBJECT_SCOPE_PROJECTED'||
            !hash_equals($baseline['source_revision'],$after['source_revision'])||
            $after['missing_rows']||$after['extra_rows']||$after['duplicate_rows']||$after['numeric_drift_rows'])
            return array_replace($base,['reason'=>'index_changed_during_impact_discovery']);
        $limit=$budget['dependencies']??1000;
        if(!is_int($limit)||$limit<1)return array_replace($base,['reason'=>'invalid_dependency_budget']);
        $deps=[];
        foreach(array_merge($before,$after['cache_dependencies']) as $dep){
            if(!is_string($dep)||!preg_match('/^(?:post:[1-9][0-9]*|query_pt:[a-z0-9_-]+|query_taxonomy:[a-z0-9_-]+|(?:term|query_tax):[a-z0-9_-]+:[1-9][0-9]*)$/D',$dep))
                return array_replace($base,['reason'=>'unqualified_dependency']);
            $deps[$dep]=true;
            if(count($deps)>$limit)return array_replace($base,['reason'=>'dependency_budget_exceeded']);
        }
        $consumer_inventory=null;
        if(isset($budget['consumer_inventory'])&&is_array($budget['consumer_inventory'])){
            try{
                if(!class_exists('MAD4B_SCP_Resource_Dependencies',false))
                    require_once __DIR__.'/class-mad4b-scp-resource-dependencies.php';
                $consumer_inventory=MAD4B_SCP_Resource_Dependencies::discover_index_filter_consumers($budget['consumer_inventory']);
            }catch(Throwable $e){$consumer_inventory=['state'=>'UNRESOLVED','reason'=>'consumer_discovery_unavailable'];}
            foreach($consumer_inventory['dependencies']??[] as $dep){
                if(!is_string($dep)||!preg_match('/^(?:post|template|listing):[1-9][0-9]*$/D',$dep))
                    return array_replace($base,['reason'=>'unqualified_consumer_dependency']);
                $deps[$dep]=true;
                if(count($deps)>$limit)return array_replace($base,['reason'=>'dependency_budget_exceeded']);
            }
        }
        $observed_routes=null;
        if(class_exists('MAD4B_SCP_Presentation_Browser_Evidence_V1',false)){
            $route_limit=$budget['observed_routes']??100;
            if(!is_int($route_limit)||$route_limit<1)return array_replace($base,['reason'=>'invalid_route_budget']);
            try{
                $observed_routes=MAD4B_SCP_Presentation_Browser_Evidence_V1::observed_filter_route_candidates($route_limit);
            }catch(Throwable $e){$observed_routes=null;}
        }
        $deps=array_keys($deps);sort($deps,SORT_STRING);
        $graph_available=false;
        try{
            $graph_available=class_exists('MAD4B_Page_Dependency_Cache',false)&&
                is_callable(['MAD4B_Page_Dependency_Cache','impact_census'])&&
                is_callable(['MAD4B_Page_Dependency_Cache','ready'])&&
                MAD4B_Page_Dependency_Cache::ready();
        }catch(Throwable $e){}
        $census_budget=$budget['censuses']??min(100,count($deps));
        if(!is_int($census_budget)||$census_budget<1)
            return array_replace($base,['reason'=>'invalid_census_budget']);
        $censuses=[];$unknown=0;$observed=0;$attempted=0;
        foreach($deps as $dep){
            // The current census API supports post/type/term keys but not
            // query_tax or query_taxonomy. Keep these as impact hints.
            if(!$graph_available||$attempted>=$census_budget||!preg_match('/^(?:post:|query_pt:|term:|template:|listing:)/D',$dep)){$unknown++;continue;}
            $attempted++;
            try{
                $receipt=MAD4B_Page_Dependency_Cache::impact_census($dep);
                if(($receipt['status']??null)!=='ok'||!is_int($receipt['total_nodes']??null)||
                    $receipt['total_nodes']<0){$unknown++;continue;}
                if(empty($receipt['all_nodes_proven_complete']))$unknown++;
                $observed++;
                $censuses[$dep]=['nodes'=>$receipt['total_nodes'],'complete'=>!empty($receipt['all_nodes_proven_complete'])];
            }catch(Throwable $e){$unknown++;}
        }
        return array_replace($base,['state'=>'IMPACT_PLANNED','index_rows_verified'=>true,
            'dependencies'=>$deps,'dependency_count'=>count($deps),'graph_available'=>$graph_available,
            'observed_dependency_count'=>$observed,'unknown_dependency_count'=>$unknown,'censuses'=>$censuses,
            'consumer_inventory'=>$consumer_inventory,'observed_filter_routes'=>$observed_routes,
            'requires_filter_consumer_discovery'=>true,'requires_browser_recheck'=>true,
            'next_step'=>'submit_to_existing_cache_lifecycle_and_recheck_owner']);
    }

    private static function object_token($v):?string {
        if(!is_string($v)&&!is_int($v))return null;
        $v=(string)$v;
        if(!preg_match('/^[a-z0-9_-]{1,100}$/D',$v))return null;
        if(is_numeric($v)&&(!preg_match('/^(0|-?[1-9][0-9]*)$/D',$v)||
            filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>-9007199254740991,'max_range'=>9007199254740991]])===false))return null;
        return $v;
    }

    /** Only native taxonomy and unambiguous normal/integer-range metadata
     * are projected. Unknown, alias, serialized and shared keys need adapters. */
    private static function object_schema($definition,int $limit):?array {
        if(!is_array($definition)||array_diff(array_keys($definition),['tax_query','meta_query'])||
            !is_array($definition['tax_query']??null)||!is_array($definition['meta_query']??null))return null;
        $tax=[];$meta=[];$count=0;
        foreach($definition['tax_query'] as $key){
            if(!is_string($key)||!preg_match('/^[a-z0-9_-]{1,50}$/D',$key)||!is_taxonomy_viewable($key))return null;
            if(!isset($tax[$key])&&++$count>$limit)return null;
            $tax[$key]=true;
        }
        foreach($definition['meta_query'] as $mode=>$fields){
            if(!is_array($fields))return null;
            if(!$fields)continue;
            if(!in_array($mode,['normal','range'],true))return null;
            foreach($fields as $key=>$values){
                if(!is_string($key)||!preg_match('/^[a-z0-9_-]{1,50}$/D',$key)||
                    isset($tax[$key])||isset($meta[$key])||!is_array($values)||++$count>$limit)return null;
                if($mode==='range'){
                    $min=$values['min']??null;$max=$values['max']??null;
                    if(!is_int($min)||!is_int($max)||$min>$max||
                        abs((float)$min)>9007199254740991||abs((float)$max)>9007199254740991)return null;
                    $meta[$key]=['mode'=>'range','min'=>$min,'max'=>$max];
                }else{
                    $tokens=[];
                    foreach($values as $value){
                        $token=self::object_token($value);
                        if($token===null)return null;
                        if(!isset($tokens[$token])&&++$count>$limit)return null;
                        $tokens[$token]=true;
                    }
                    ksort($tokens,SORT_STRING);
                    $meta[$key]=['mode'=>'normal','values'=>$tokens];
                }
            }
        }
        if(!$tax&&!$meta)return null;
        ksort($tax,SORT_STRING);ksort($meta,SORT_STRING);
        return ['tax'=>$tax,'meta'=>$meta];
    }

    /** Only non-identifying summary fields may be sent to a diagnostics ledger. */
    public static function summary(array $plan):array {
        return array_intersect_key($plan,array_flip(['contract','state','reason','complete','source_scope',
            'candidate_objects','missing_rows','extra_rows','duplicate_rows','numeric_drift_rows','next_step',
            'requires_full_object_scope','snapshot_atomic','requires_revalidation','execution_ready','authorizing','mutation_granted']));
    }
}
