<?php
/**
 * Plugin Name: MAD4B Company Exact Resource Evidence
 * Description: Strict read-only, authenticated target resource evidence; no original authority or mutation.
 * Version: 1.0.8
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Company_Exact_Resource_Evidence_V1',false)) {
final class MAD4B_Company_Exact_Resource_Evidence_V1 {
    public const CONTRACT='mad4b.company-repair.resource-observation.v1';
    private static function hold(string $reason):array {
        return [
            'contract'=>self::CONTRACT,'state'=>'EXACT_RESOURCE_READBACK_HOLD',
            'reason'=>$reason,'original_313_signed'=>false,
            'original_312_signed'=>false,'mutation_performed'=>false,
            'native_job_created'=>false
        ];
    }
    private static function hash($value):string {
        $encoded=wp_json_encode($value,
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if(!is_string($encoded))
            throw new UnexpectedValueException('resource_snapshot_encoding_failed');
        return hash('sha256',$encoded);
    }
    private static function identity():array {
        if(!class_exists('MAD4B_SCP_Site_Profile',false)
            ||!is_callable(['MAD4B_SCP_Site_Profile','profile'])
            ||!is_callable(['MAD4B_SCP_Site_Profile','status']))
            return ['state'=>'SITE_PROFILE_PROVIDER_NOT_AVAILABLE'];
        $profile=MAD4B_SCP_Site_Profile::profile();
        $status=MAD4B_SCP_Site_Profile::status();
        $uuid=$profile['site_uuid']??null;
        $origin=untrailingslashit(home_url('/'));
        $environment=wp_get_environment_type();
        $valid=wp_is_uuid($uuid)
            &&$origin===($profile['canonical_origin']??null)
            &&$environment===($profile['environment']??null)
            &&($status['configured']??false)===true
            &&($status['origin_match']??false)===true
            &&($status['environment_match']??false)===true
            &&($status['deployment_binding_match']??false)===true
            &&($status['site_uuid']??null)===$uuid
            &&in_array($environment,['staging','production'],true)
            &&str_starts_with($origin,'https://');
        return $valid?[
            'state'=>'SITE_PROFILE_EXACT_MATCH','site_uuid'=>$uuid,
            'canonical_origin'=>$origin,'environment'=>$environment
        ]:['state'=>'SITE_PROFILE_IDENTITY_NOT_VERIFIED'];
    }
    private static function privateDigest():string {
        // No raw company configuration, email, credential, webhook, license,
        // WPML tokens, or customer/order data may be returned.
        $keys=['blogname','woocommerce_currency',
            'rank_math_titles_options','sitepress_settings',
            'mad4b_company_brand_kit','mad4b_age_collection_policy_v1',
            'mad4b_age_occupancy_policy_product_types_v1'];
        $hashes=[];
        foreach($keys as $key) {
            $value=get_option($key,null);
            $hashes[$key]=$value===null?null:self::hash($value);
        }
        return self::hash($hashes);
    }
    private static function postSnapshot(string $id):array {
        if(!preg_match('/^[1-9][0-9]{0,9}$/D',$id))
            return self::hold('POST_ID_NOT_NUMERIC');
        $post=get_post((int)$id);
        if(!$post instanceof WP_Post)return self::hold('POST_NOT_FOUND');
        $type=(string)$post->post_type;
        $typeObject=get_post_type_object($type);
        if(!$typeObject ||!$typeObject->public
            ||in_array($type,['shop_order','shop_order_refund','shop_coupon',
                'fluentform','fluentform_submissions','attachment'],true))
            return self::hold('POST_TYPE_NOT_IN_PUBLIC_CONTENT_SCOPE');
        $raw=get_post_meta($post->ID);
        $taxonomies=get_object_taxonomies($type,'names');
        if(count($taxonomies)>50)return self::hold('POST_TAXONOMY_SET_TOO_LARGE');
        $terms=[];
        foreach($taxonomies as $tax) {
            if(!taxonomy_exists($tax))continue;
            $ids=wp_get_object_terms($post->ID,$tax,['fields'=>'ids']);
            if(is_wp_error($ids))return self::hold('POST_TERM_READBACK_FAILED');
            $ids=array_map('intval',$ids);sort($ids,SORT_NUMERIC);
            $terms[$tax]=$ids;
        }
        return self::postFacts($post,$raw,$terms);
    }
    private static function postFacts(object $post,$raw,array $terms):array {
        $type=(string)$post->post_type;
        $postFields=[
            'id'=>(int)$post->ID,'type'=>$type,'status'=>(string)$post->post_status,
            'slug'=>(string)$post->post_name,'parent'=>(int)$post->post_parent,
            'title_sha256'=>hash('sha256',(string)$post->post_title),
            'body_sha256'=>hash('sha256',(string)$post->post_content),
            'excerpt_sha256'=>hash('sha256',(string)$post->post_excerpt),
            'modified_gmt'=>(string)$post->post_modified_gmt
        ];
        if(!is_array($raw)||count($raw)>450)return self::hold('POST_METADATA_TOO_LARGE');
        $meta=[];
        foreach($raw as $key=>$value) {
            if(!is_string($key)||strlen($key)>191||!is_array($value))
                return self::hold('POST_METADATA_UNSTRUCTURED');
            $meta[$key]=self::hash($value);
        }
        ksort($meta,SORT_STRING);
        ksort($terms,SORT_STRING);
        $manifest=['post'=>$postFields,'meta_keys_sha256'=>$meta,'taxonomy_term_ids'=>$terms];
        $before=['post'=>$postFields,'metadata_and_terms_sha256'=>self::hash([
            $meta,$terms])];
        return [
            'ownership_scope'=>in_array($type,['elementor_library'],true)
                ?'shared_definition':'tenant_owned',
            'before_sha256'=>self::hash($before),
            'resource_manifest_sha256'=>self::hash($manifest),
            'metadata_key_count'=>count($meta),
            'taxonomy_count'=>count($terms),
        ];
    }
    /** Exact physical observation, only for an already owned transaction.
     * No WordPress object-cache reads or writes for resource payloads.
     * Native filters can change logical semantics: parity must be qualified
     * separately before an executor is permitted to consume this reader.
     */
    private static function ownedPostFacts(string $id):array {
        global $wpdb;
        if(!preg_match('/^[1-9][0-9]{0,9}$/D',$id))return self::hold('POST_ID_NOT_NUMERIC');
        $post=$wpdb->get_row($wpdb->prepare(
            "SELECT ID,post_type,post_status,post_name,post_parent,post_title,post_content,post_excerpt,post_modified_gmt FROM {$wpdb->posts} WHERE ID=%d",(int)$id));
        if($wpdb->last_error||!is_object($post))return self::hold('POST_NOT_FOUND');
        $type=(string)$post->post_type;$obj=get_post_type_object($type);
        if(!$obj||!$obj->public||in_array($type,['shop_order','shop_order_refund','shop_coupon','fluentform','fluentform_submissions','attachment'],true))
            return self::hold('POST_TYPE_NOT_IN_PUBLIC_CONTENT_SCOPE');
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id LIMIT 451",(int)$id),ARRAY_A);
        if($wpdb->last_error||!is_array($rows)||count($rows)>450)return self::hold('POST_METADATA_TOO_LARGE_OR_UNAVAILABLE');
        $raw=[];
        foreach($rows as $row){
            if(!is_string($row['meta_key']??null)||!is_string($row['meta_value']??null))
                return self::hold('POST_METADATA_UNSTRUCTURED');
            $raw[$row['meta_key']][]=$row['meta_value'];
        }
        $taxonomies=get_object_taxonomies($type,'names');
        if(count($taxonomies)>50)return self::hold('POST_TAXONOMY_SET_TOO_LARGE');
        $terms=[];foreach($taxonomies as $tax)if(taxonomy_exists($tax))$terms[$tax]=[];
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT tt.taxonomy,t.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id=tt.term_id WHERE tr.object_id=%d LIMIT 201",(int)$id),ARRAY_A);
        if($wpdb->last_error||!is_array($rows)||count($rows)>200)return self::hold('POST_TERM_READBACK_FAILED');
        foreach($rows as $row)if(array_key_exists($row['taxonomy'],$terms))$terms[$row['taxonomy']][]=(int)$row['term_id'];
        foreach($terms as &$ids)sort($ids,SORT_NUMERIC);unset($ids);
        return self::postFacts($post,$raw,$terms);
    }
    private static function ownedPreservationDigest():string {
        global $wpdb;
        $hashes=[];
        foreach(['blogname','woocommerce_currency','rank_math_titles_options','sitepress_settings',
            'mad4b_company_brand_kit','mad4b_age_collection_policy_v1','mad4b_age_occupancy_policy_product_types_v1'] as $key){
            $rows=$wpdb->get_results($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s LIMIT 2",$key),ARRAY_A);
            if($wpdb->last_error||!is_array($rows)||count($rows)>1)throw new RuntimeException('OPTION_READ_FAILED');
            $v=$rows[0]['option_value']??null;
            if($v!==null&&!is_string($v))throw new RuntimeException('OPTION_VALUE_INVALID');
            // Preserve ordinary WP scalar/array option semantics. Reject object
            // graphs rather than instantiating arbitrary classes from storage.
            if(is_string($v)&&is_serialized($v)){
                $v=unserialize(trim($v),['allowed_classes'=>false,'max_depth'=>64]);
                if($v===false&&trim($rows[0]['option_value'])!=='b:0;')throw new RuntimeException('OPTION_ENCODING_INVALID');
                $check=static function($x,$depth=0)use(&$check){
                    if($depth>64||is_object($x)||is_resource($x))throw new RuntimeException('OPTION_ENCODING_UNSUPPORTED');
                    if(is_array($x))foreach($x as $child)$check($child,$depth+1);
                };$check($v);
            }
            $hashes[$key]=$v===null?null:self::hash($v);
        }
        return self::hash($hashes);
    }
    public static function inspect_owned_post(string $id,array $lease):array {
        return self::inspect_owned_resource('wordpress.post',$id,$lease);
    }
    private static function inspect_owned_resource(string $type,string $id,array $lease):array {
        $guard='MAD4B_SCP_Database_Transaction_Guard';
        if(!current_user_can('manage_options')||!is_callable([$guard,'observe_owned_transaction'])||
            is_wp_error($guard::observe_owned_transaction($lease)))return self::hold('OWNED_TRANSACTION_REQUIRED');
        $identity=self::identity();
        if(($identity['state']??null)!=='SITE_PROFILE_EXACT_MATCH')return self::hold('EXACT_SITE_IDENTITY_NOT_VERIFIED');
        try{
            $preservation=self::ownedPreservationDigest();
            $read=static fn()=>match($type){'wordpress.post'=>self::ownedPostFacts($id),'wordpress.term'=>self::ownedTermFacts($id),'jetengine.cct'=>is_callable(['MAD4B_SCP_Resource_Registry','inspect_owned_cct_row'])?MAD4B_SCP_Resource_Registry::inspect_owned_cct_row($id,$lease):self::hold('CCT_READER_UNAVAILABLE'),'jetengine.relation'=>is_callable(['MAD4B_SCP_Resource_Registry','inspect_owned_relation'])?MAD4B_SCP_Resource_Registry::inspect_owned_relation($id,$lease):self::hold('RELATION_READER_UNAVAILABLE'),'jetengine.custom_post_meta'=>is_callable(['MAD4B_SCP_Resource_Registry','inspect_owned_custom_post_meta'])?MAD4B_SCP_Resource_Registry::inspect_owned_custom_post_meta($id,$lease):self::hold('CUSTOM_META_READER_UNAVAILABLE'),default=>self::hold('RESOURCE_TYPE_NOT_DECLARED')};
            $facts=$read();
            if(($facts['state']??null)==='EXACT_RESOURCE_READBACK_HOLD')return $facts;
            $second=$read();
            if($facts!==$second||$preservation!==self::ownedPreservationDigest()||
                is_wp_error($guard::observe_owned_transaction($lease)))return self::hold('OWNED_RESOURCE_OR_WRITER_CHANGED');
        }catch(Throwable $e){return self::hold('OWNED_RESOURCE_READBACK_FAILED');}
        return ['contract'=>self::CONTRACT,'state'=>'EXACT_RESOURCE_READ_ONLY_OBSERVED',
            'observation_level'=>'OWNED_TRANSACTION_PHYSICAL_READ_ONLY','site_uuid'=>$identity['site_uuid'],
            'canonical_origin'=>$identity['canonical_origin'],'environment'=>$identity['environment'],
            'resource_type'=>$type,'resource_id'=>$id,'resource_key'=>$type.':'.$id,
            'ownership_scope'=>$facts['ownership_scope'],'before_sha256'=>$facts['before_sha256'],
            'resource_manifest_sha256'=>$facts['resource_manifest_sha256'],'company_preservation_sha256'=>$preservation,
            'raw_sensitive_metadata_emitted'=>false,'authorizing'=>false,'mutation_performed'=>false,
            'original_313_signed'=>false,'original_312_signed'=>false,'native_job_created'=>false,
            'native_filter_parity_certified'=>false];
    }
    /** Observe a committed physical sample using the original reader and
     * transaction guard. Never reset shared caches or accept a caller lease.
     */
    public static function observe_committed_post(string $id):array {
        $out=['contract'=>'mad4b.resource-committed-post-observation.v1','state'=>'READBACK_UNAVAILABLE',
            'authorizing'=>false,'mutation_performed'=>false,'causal_effect_verified'=>false];
        $guard='MAD4B_SCP_Database_Transaction_Guard';
        if(!current_user_can('manage_options')||!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||
            !is_callable([$guard,'assert_no_external_transaction'])||$guard::assert_no_external_transaction()!==true)
            return $out;
        $schema='MAD4B_SCP_Schema';
        if(!is_callable([$schema,'wordpress_resource_storage_status']))return $out;
        $before=$schema::wordpress_resource_storage_status();
        if(empty($before['ready']))return $out;
        $lease=$guard::begin('resource_committed_observation',['outbox'],true);
        if(is_wp_error($lease))return $out;
        $facts=null;$closed=false;
        try{
            $facts=self::inspect_owned_post($id,$lease);
            $after=$schema::wordpress_resource_storage_status();
            if(empty($after['ready'])||$before['observation_sha256']!==$after['observation_sha256'])$facts=null;
        }catch(Throwable $e){$facts=null;}
        finally{$closed=$guard::rollback($lease)===true;}
        if(!$closed){$out['state']='READBACK_TRANSACTION_UNCERTAIN';return $out;}
        if(($facts['state']??null)!=='EXACT_RESOURCE_READ_ONLY_OBSERVED')return $out;
        $out['state']='PHYSICAL_SAMPLE_OBSERVED';
        foreach(['site_uuid','canonical_origin','environment','resource_key','ownership_scope',
            'before_sha256','resource_manifest_sha256','company_preservation_sha256'] as $key)$out[$key]=$facts[$key];
        $out['observation_sha256']=self::hash($out);
        return $out;
    }
    /** Bounded repeated physical samples in one original owned transaction.
     * Not a certified snapshot across isolation modes or ABA changes.
     */
    public static function observe_committed_post_set(array $ids):array {
        $out=['contract'=>'mad4b.resource-committed-post-set-observation.v1','state'=>'READBACK_UNAVAILABLE',
            'authorizing'=>false,'mutation_performed'=>false,'causal_effect_verified'=>false,'snapshot_certified'=>false];
        $guard='MAD4B_SCP_Database_Transaction_Guard';$schema='MAD4B_SCP_Schema';
        if(!current_user_can('manage_options')||!array_is_list($ids)||!$ids||count($ids)>20||
            !is_callable([$guard,'assert_no_external_transaction'])||$guard::assert_no_external_transaction()!==true||
            !is_callable([$schema,'wordpress_resource_storage_status']))return $out;
        foreach($ids as $id)if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,9}$/D',$id))return $out;
        if(count(array_unique($ids))!==count($ids))return $out;
        sort($ids,SORT_STRING);
        $before=$schema::wordpress_resource_storage_status();if(empty($before['ready']))return $out;
        $lease=$guard::begin('resource_committed_set_observation',['outbox'],true);
        if(is_wp_error($lease))return $out;
        $rows=[];$closed=false;
        try{
            $sample=static function()use($ids,$lease){
                $rows=[];
                foreach($ids as $id){
                    $r=self::inspect_owned_post($id,$lease);
                    if(($r['state']??null)!=='EXACT_RESOURCE_READ_ONLY_OBSERVED')return [];
                    $rows[]=$r;
                }
                return $rows;
            };
            $rows=$sample();
            if($rows!==$sample())$rows=[];
            foreach($rows as $r)foreach(['site_uuid','canonical_origin','environment','company_preservation_sha256'] as $key)
                if($r[$key]!==$rows[0][$key]){$rows=[];break 2;}
            $after=$schema::wordpress_resource_storage_status();
            if(empty($after['ready'])||$before['observation_sha256']!==$after['observation_sha256'])$rows=[];
        }catch(Throwable $e){$rows=[];}
        finally{$closed=$guard::rollback($lease)===true;}
        if(!$closed){$out['state']='READBACK_TRANSACTION_UNCERTAIN';return $out;}
        if(count($rows)!==count($ids))return $out;
        $out['state']='PHYSICAL_SET_SAMPLE_OBSERVED';$out['resources']=$rows;
        $out['observation_sha256']=self::hash($out);
        return $out;
    }
    /** Mixed reader dispatch limited to explicitly implemented native types.
     * The old post-only reader/contract stays unchanged.
     */
    public static function observe_committed_resource_set(array $members):array {
        $out=['contract'=>'mad4b.resource-committed-typed-set-observation.v1','state'=>'READBACK_UNAVAILABLE',
            'authorizing'=>false,'mutation_performed'=>false,'causal_effect_verified'=>false,'snapshot_certified'=>false];
        $guard='MAD4B_SCP_Database_Transaction_Guard';$schema='MAD4B_SCP_Schema';
        if(!current_user_can('manage_options')||!array_is_list($members)||!$members||count($members)>20||
            !is_callable([$guard,'assert_no_external_transaction'])||$guard::assert_no_external_transaction()!==true||
            !is_callable([$schema,'wordpress_term_resource_storage_status']))return $out;
        $index=[];$hasTerm=false;
        foreach($members as $m){
            if(!is_array($m)||count($m)!==2||!in_array($m['resource_type']??null,['wordpress.post','wordpress.term','jetengine.cct','jetengine.relation','jetengine.custom_post_meta'],true)||
                !is_string($m['resource_id']??null)||!preg_match($m['resource_type']==='jetengine.cct'?'/^[a-z0-9_-]{1,80}:[1-9][0-9]{0,9}:[1-9][0-9]{0,9}$/D':($m['resource_type']==='jetengine.relation'?'/^[1-9][0-9]{0,9}:[1-9][0-9]{0,9}:[1-9][0-9]{0,9}$/D':($m['resource_type']==='jetengine.custom_post_meta'?'/^[a-z0-9_-]{1,20}:[1-9][0-9]{0,9}$/D':'/^[1-9][0-9]{0,9}$/D')),$m['resource_id']))return $out;
            $key=$m['resource_type'].':'.$m['resource_id'];if(isset($index[$key]))return $out;
            $index[$key]=$m;$hasTerm=$hasTerm||$m['resource_type']==='wordpress.term';
        }
        ksort($index,SORT_STRING);
        $storage=static fn()=>$hasTerm?$schema::wordpress_term_resource_storage_status():$schema::wordpress_resource_storage_status();
        $before=$storage();if(empty($before['ready']))return $out;
        $lease=$guard::begin('resource_committed_typed_set',['outbox'],true);
        if(is_wp_error($lease))return $out;
        $rows=[];$closed=false;
        try{
            $read=static function()use($index,$lease){
                $rows=[];
                foreach($index as $m){
                    $r=self::inspect_owned_resource($m['resource_type'],$m['resource_id'],$lease);
                    if(($r['state']??null)!=='EXACT_RESOURCE_READ_ONLY_OBSERVED')return [];
                    $rows[]=$r;
                }
                return $rows;
            };
            $rows=$read();if($rows!==$read())$rows=[];
            foreach($rows as $r)foreach(['site_uuid','canonical_origin','environment','company_preservation_sha256'] as $key)
                if($r[$key]!==$rows[0][$key]){$rows=[];break 2;}
            $after=$storage();
            if(empty($after['ready'])||$before['observation_sha256']!==$after['observation_sha256'])$rows=[];
        }catch(Throwable $e){$rows=[];}
        finally{$closed=$guard::rollback($lease)===true;}
        if(!$closed){$out['state']='READBACK_TRANSACTION_UNCERTAIN';return $out;}
        if(count($rows)!==count($index))return $out;
        $out['state']='PHYSICAL_SET_SAMPLE_OBSERVED';$out['resources']=$rows;
        $out['observation_sha256']=self::hash($out);return $out;
    }
    /** Advisory, request-scoped parity observation. Never use a matching
     * sample as a grant or as proof that arbitrary filters are invariant.
     * Native reads occur only outside our transaction, never after a write
     * in an open transaction. No hooks are removed or replaced.
     */
    public static function observe_native_post_parity(string $id):array {
        $out=['contract'=>'mad4b.resource-native-physical-parity.v1',
            'resource_id'=>$id,'matched'=>false,'differences'=>[],
            'authorizing'=>false,'mutation_performed'=>false,
            'native_filter_parity_certified'=>false];
        $guard='MAD4B_SCP_Database_Transaction_Guard';
        if(!current_user_can('manage_options')||!is_callable([$guard,'observe_owned_transaction'])||
            !preg_match('/^[1-9][0-9]{0,9}$/D',$id)||
            $guard::assert_no_external_transaction()!==true)
            return $out+['state'=>'PARITY_PRECONDITION_HOLD'];
        $native=self::inspect('wordpress.post',$id);
        if(($native['state']??null)!=='EXACT_RESOURCE_READ_ONLY_OBSERVED')
            return $out+['state'=>'PARITY_NATIVE_UNAVAILABLE'];
        $lease=$guard::begin('resource_reader_parity',['outbox'],true);
        if(is_wp_error($lease))return $out+['state'=>'PARITY_TRANSACTION_UNAVAILABLE'];
        $physical=null;$closed=false;
        try{$physical=self::inspect_owned_post($id,$lease);}
        catch(Throwable $e){}
        finally{$closed=$guard::rollback($lease)===true;}
        if(!$closed)return $out+['state'=>'PARITY_TRANSACTION_OUTCOME_UNCERTAIN'];
        if(($physical['state']??null)!=='EXACT_RESOURCE_READ_ONLY_OBSERVED')
            return $out+['state'=>'PARITY_PHYSICAL_UNAVAILABLE'];
        $after=self::inspect('wordpress.post',$id);
        if(($after['state']??null)!=='EXACT_RESOURCE_READ_ONLY_OBSERVED')
            return $out+['state'=>'PARITY_NATIVE_UNAVAILABLE'];
        foreach(['site_uuid','canonical_origin','environment','resource_key','ownership_scope',
            'before_sha256','resource_manifest_sha256','company_preservation_sha256'] as $key){
            if(!isset($native[$key],$physical[$key],$after[$key])||
               $native[$key]!==$physical[$key]||$native[$key]!==$after[$key])$out['differences'][]=$key;
        }
        $out['matched']=!$out['differences'];
        $out['state']=$out['matched']?'OBSERVED_PARITY_SAMPLE_MATCH':'OBSERVED_PARITY_MISMATCH';
        $out['sample_sha256']=self::hash($out);
        return $out;
    }
    private static function termSnapshot(string $id):array {
        if(!preg_match('/^[1-9][0-9]{0,9}$/D',$id))
            return self::hold('TERM_ID_NOT_NUMERIC');
        $term=get_term((int)$id);
        if(is_wp_error($term)||!$term instanceof WP_Term)
            return self::hold('TERM_NOT_FOUND');
        if(!taxonomy_exists($term->taxonomy))
            return self::hold('TAXONOMY_NOT_REGISTERED');
        $raw=get_term_meta($term->term_id);
        if(!is_array($raw)||count($raw)>200)return self::hold('TERM_META_TOO_LARGE');
        return self::termFacts($term,$raw);
    }
    private static function ownedTermFacts(string $id):array {
        global $wpdb;
        if(!preg_match('/^[1-9][0-9]{0,9}$/D',$id))return self::hold('TERM_ID_NOT_NUMERIC');
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT t.term_id,t.name,t.slug,tt.taxonomy,tt.parent,tt.description FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE t.term_id=%d LIMIT 2",(int)$id));
        if($wpdb->last_error||!is_array($rows)||count($rows)!==1||!taxonomy_exists($rows[0]->taxonomy))return self::hold('TERM_NOT_UNIQUE_OR_REGISTERED');
        $term=$rows[0];$term->term_id=(int)$term->term_id;
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT meta_key,meta_value FROM {$wpdb->termmeta} WHERE term_id=%d ORDER BY meta_id LIMIT 201",(int)$id),ARRAY_A);
        if($wpdb->last_error||!is_array($rows)||count($rows)>200)return self::hold('TERM_META_TOO_LARGE_OR_UNAVAILABLE');
        $raw=[];
        foreach($rows as $row){
            if(!is_string($row['meta_key']??null)||!is_string($row['meta_value']??null))return self::hold('TERM_META_UNSTRUCTURED');
            $raw[$row['meta_key']][]=$row['meta_value'];
        }
        return self::termFacts($term,$raw);
    }
    private static function termFacts(object $term,array $raw):array {
        $meta=[];
        foreach($raw as $key=>$value){
            if(!is_string($key)||strlen($key)>191||!is_array($value))
                return self::hold('TERM_META_UNSTRUCTURED');
            $meta[$key]=self::hash($value);
        }
        ksort($meta,SORT_STRING);
        $manifest=[
            'id'=>$term->term_id,'taxonomy'=>$term->taxonomy,
            'parent'=>(int)$term->parent,'slug'=>$term->slug,
            'name_sha256'=>hash('sha256',(string)$term->name),
            'description_sha256'=>hash('sha256',(string)$term->description),
            'meta_keys_sha256'=>$meta
        ];
        return [
            'ownership_scope'=>'tenant_owned',
            'before_sha256'=>self::hash($manifest),
            'resource_manifest_sha256'=>self::hash($manifest),
            'metadata_key_count'=>count($meta),
        ];
    }
    private static function pluginSnapshot(string $id):array {
        // Identified by simple directory slug only, never a caller file path.
        if(!preg_match('/^[a-z][a-z0-9-]{2,62}$/D',$id))
            return self::hold('PLUGIN_SLUG_INVALID');
        $active=(array)get_option('active_plugins',[]);
        $entries=[];
        foreach($active as $entry) {
            if(!is_string($entry)||!str_starts_with($entry,$id.'/')
                ||!preg_match('~^[a-z0-9-]+/[a-z0-9._-]+[.]php$~D',$entry))
                continue;
            $file=realpath(WP_PLUGIN_DIR.'/'.$entry);
            $root=realpath(WP_PLUGIN_DIR);
            if(!$file||!$root||!str_starts_with($file,$root.'/')
                ||is_link(WP_PLUGIN_DIR.'/'.$entry)||!is_file($file))
                return self::hold('PLUGIN_ENTRYPOINT_NOT_TRUSTED');
            $digest=hash_file('sha256',$file);
            if(!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))
                return self::hold('PLUGIN_ENTRYPOINT_HASH_UNREADABLE');
            $entries[$entry]=$digest;
        }
        ksort($entries,SORT_STRING);
        if(!$entries)return self::hold('PLUGIN_ACTIVE_ENTRYPOINT_NOT_FOUND');
        return [
            'ownership_scope'=>'site_generated',
            'before_sha256'=>self::hash($entries),
            'resource_manifest_sha256'=>self::hash($entries),
            'entrypoint_count'=>count($entries),
            'plugin_directory_not_fully_hashed'=>true
        ];
    }
    public static function inspect(string $resourceType,string $resourceId):array {
        if(!current_user_can('manage_options'))
            return self::hold('ADMINISTRATOR_REQUIRED');
        $identity=self::identity();
        if(($identity['state']??null)!=='SITE_PROFILE_EXACT_MATCH')
            return self::hold('EXACT_SITE_IDENTITY_NOT_VERIFIED');
        if(!is_string($resourceId)||strlen($resourceId)>128)
            return self::hold('RESOURCE_IDENTIFIER_INVALID');
        try {
        $preservationBefore=self::privateDigest();
        $reader=static fn()=>match($resourceType) {
            'wordpress.post'=>self::postSnapshot($resourceId),
            'wordpress.term'=>self::termSnapshot($resourceId),
            'wordpress.plugin'=>self::pluginSnapshot($resourceId),
            default=>self::hold('RESOURCE_TYPE_NOT_DECLARED')
        };
        // A read can straddle a simultaneous Elementor, taxonomy, pricing or
        // company-option edit. Two stable resource and ownership digests are
        // required; this is advisory consistency, NOT a SQL snapshot or 313.
        $facts=$reader();
        if(($facts['state']??null)==='EXACT_RESOURCE_READBACK_HOLD')
            return $facts;
        $second=$reader();
        if(($second['state']??null)==='EXACT_RESOURCE_READBACK_HOLD')
            return $second;
        $preservationAfter=self::privateDigest();
        if(($facts['before_sha256']??null)!==($second['before_sha256']??null)
           ||($facts['resource_manifest_sha256']??null)!==
               ($second['resource_manifest_sha256']??null)
           ||$preservationBefore!==$preservationAfter)
            return self::hold('RESOURCE_OR_COMPANY_CHANGED_DURING_READBACK');
        $now=time();
        }catch(Throwable $error){
            return self::hold('RESOURCE_READBACK_ENCODING_OR_INTERNAL_FAILURE');
        }
        return [
            'contract'=>self::CONTRACT,
            'state'=>'EXACT_RESOURCE_READ_ONLY_OBSERVED',
            'observation_level'=>'TARGET_WORDPRESS_AUTHENTICATED_READ_ONLY',
            'site_uuid'=>$identity['site_uuid'],
            'canonical_origin'=>$identity['canonical_origin'],
            'environment'=>$identity['environment'],
            'resource_type'=>$resourceType,'resource_id'=>$resourceId,
            'resource_key'=>$resourceType.':'.$resourceId,
            'ownership_scope'=>$facts['ownership_scope'],
            'before_sha256'=>$facts['before_sha256'],
            'resource_manifest_sha256'=>$facts['resource_manifest_sha256'],
            'company_preservation_sha256'=>$preservationAfter,
            'observed_epoch'=>$now,
            'source_of_evidence'=>'LOCAL_ADMINISTRATOR_WORDPRESS_READ_ONLY',
            'raw_sensitive_metadata_emitted'=>false,
            'resource_sample_counts'=>array_intersect_key($facts,array_flip([
                'metadata_key_count','taxonomy_count','entrypoint_count'])),
            'original_313_signed'=>false,
            'original_312_signed'=>false,
            'mutation_performed'=>false,
            'native_job_created'=>false
        ];
    }
    public static function rest():void {
        register_rest_route('mad4b/v1','/company-reconcile/resource-evidence',[
            'methods'=>'GET',
            'permission_callback'=>static fn()=>current_user_can('manage_options'),
            'callback'=>static function(WP_REST_Request $request){
                $row=self::inspect((string)$request->get_param('resource_type'),
                    (string)$request->get_param('resource_id'));
                $response=rest_ensure_response($row);
                $response->header('Cache-Control','private, no-store, max-age=0');
                return $response;
            }
        ]);
    }
    public static function cli(array $args,array $assoc):void {
        if(count($args)!==1||($args[0]??'')!=='inspect'
            ||array_diff(array_keys($assoc),['type','id']))
            WP_CLI::error('RESOURCE_EVIDENCE_INSPECT_ONLY');
        $row=self::inspect((string)($assoc['type']??''),
             (string)($assoc['id']??''));
        WP_CLI::line(wp_json_encode($row,JSON_UNESCAPED_SLASHES|
            JSON_UNESCAPED_UNICODE));
    }
    public static function boot():void {
        add_action('rest_api_init',[__CLASS__,'rest'],35);
        if(defined('WP_CLI')&&WP_CLI&&class_exists('WP_CLI'))
            WP_CLI::add_command('mad4b resource-evidence',[__CLASS__,'cli']);
    }
}
MAD4B_Company_Exact_Resource_Evidence_V1::boot();
}
