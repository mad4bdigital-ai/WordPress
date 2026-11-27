<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Passive resource registry. Provider bindings are trusted PHP declarations, never request-supplied callbacks. */
final class MAD4B_SCP_Resource_Registry {
	private static function digest( $value ) { return hash( 'sha256', serialize( $value ) ); }
	private static function decoded( $value ) {
		if ( is_string( $value ) && is_serialized( $value ) ) $value = unserialize( $value, array( 'allowed_classes' => false ) );
		return is_array( $value ) ? $value : array();
	}
	private static function native_rows( $data ) {
		$out = array();
		foreach ( $data->get_raw() as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['id'] ) ) continue;
			$labels = self::decoded( $row['labels'] ?? null );
			$args = self::decoded( $row['args'] ?? null );
			$subtype = $args['query_type'] ?? $args['object_type'] ?? $args['storage_type'] ?? $args['type'] ?? '';
			$out[] = array( 'id' => (string) $row['id'], 'slug' => (string) ( $row['slug'] ?? '' ), 'name' => (string) ( $labels['name'] ?? $args['name'] ?? '' ), 'subtype' => is_string( $subtype ) ? $subtype : '', 'definition_sha256' => self::digest( $row ) );
		}
		return $out;
	}
	private static function posts( $post_type, $entry = null ) {
		$posts = get_posts( array( 'post_type' => $post_type, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => true, 'update_post_meta_cache' => true, 'update_post_term_cache' => false ) );
		$out = array();
		foreach ( $posts as $post ) {
			$meta = get_post_meta( $post->ID );
			$type = $meta['_entry_type'][0] ?? 'listing';
			if ( null !== $entry && $entry !== $type ) continue;
			if ( ! current_user_can( 'read_post', $post->ID ) ) continue;
			unset( $meta['_edit_lock'], $meta['_edit_last'] );
			ksort( $meta, SORT_STRING );
			// No raw post/meta values returned; hash includes design and settings, not edit locks.
			$out[] = array( 'id' => (string) $post->ID, 'slug' => $post->post_name, 'name' => $post->post_title, 'subtype' => (string) ( null === $entry ? ( 'elementor_library' === $post_type ? ( $meta['_elementor_template_type'][0] ?? '' ) : ( $meta['_filter_type'][0] ?? '' ) ) : $entry ), 'status' => $post->post_status, 'definition_sha256' => self::digest( array( $post->post_title, $post->post_name, $post->post_status, $post->post_content, $meta ) ) );
		}
		return $out;
	}
	private static function setting_rows( array $settings ) {
		$out = array();
		foreach ( $settings as $key => $value ) {
			if ( ! is_string( $key ) || preg_match( '/(?:password|secret|token|credential|private.key|api.key|nonce|session)/i', $key ) ) continue;
			// Inventory exposes names and shapes only, not values or per-secret hashes.
			$out[] = array( 'id' => $key, 'slug' => $key, 'name' => $key, 'subtype' => gettype( $value ), 'definition_sha256' => null );
		}
		return $out;
	}
	/** Observe loaded implementation symbols only. No callbacks, file contents
	 * or absolute paths are returned. Names are candidate signals, not proof
	 * of a physical write, transaction ownership or permission.
	 */
	private static function mutation_observation( array $d ): array {
		$rows = array(); $owners = array(); $errors = 0;
		$record = static function( ReflectionFunctionAbstract $m ) use ( &$rows, &$errors ) {
			try {
				$file = $m->getFileName();
				if ( ! is_string( $file ) || ! is_file( $file ) || filesize( $file ) > 4194304 ) { ++$errors; return; }
				$sha = hash_file( 'sha256', $file );
				if ( ! is_string( $sha ) ) { ++$errors; return; }
				$name = $m instanceof ReflectionMethod ? $m->getDeclaringClass()->getName() . '::' . $m->getName() : $m->getName();
				$rows[$name] = array( 'symbol' => $name, 'source_sha256' => $sha,
					'parameter_count' => $m->getNumberOfParameters(), 'required_parameter_count' => $m->getNumberOfRequiredParameters() );
			} catch ( Throwable $e ) { ++$errors; }
		};
		$owner = $d['native_mutation_owner'] ?? null;
		if ( is_object( $owner ) ) {
			try {
				$r = new ReflectionObject( $owner );
				$owners[] = $r->getName();
				foreach ( $r->getMethods( ReflectionMethod::IS_PUBLIC ) as $m ) {
					if ( $m->isAbstract() || ! preg_match( '/^(?:add|insert|update|delete|remove|save|create|write|set|replace)(?:_|[A-Z]|$)/', $m->getName() ) ) continue;
					$record( $m );
				}
			} catch ( Throwable $e ) { ++$errors; }
		}
		if ( ( $d['storage'] ?? '' ) === 'wordpress_post_and_meta' ) {
			foreach ( array( 'wp_insert_post', 'wp_update_post', 'wp_delete_post', 'add_post_meta', 'update_post_meta', 'delete_post_meta', 'update_metadata_by_mid', 'delete_metadata_by_mid' ) as $fn ) {
				if ( function_exists( $fn ) ) $record( new ReflectionFunction( $fn ) );
			}
		}
		ksort( $rows, SORT_STRING );
		$truncated = count( $rows ) > 64;
		$out = array( 'contract' => 'mad4b.resource-mutation-discovery.v1',
			'state' => $rows ? 'LOADED_CANDIDATE_SYMBOLS_OBSERVED' : 'NO_MUTATION_SYMBOL_OBSERVED',
			'owners' => $owners, 'symbols' => array_values( array_slice( $rows, 0, 64, true ) ),
			'symbol_count' => count( $rows ), 'truncated' => $truncated, 'observation_errors' => $errors,
			'physical_storage_verified' => false, 'generation_binding_qualified' => false,
			'transactional_writer_qualified' => false, 'authorizing' => false );
		$out['observation_sha256'] = self::digest( $out );
		return $out;
	}
	/** Internal exact core postmeta row and sibling-set observation. No raw values,
	 * locks, mutation or inference that metadata filters use this physical store.
	 * Caller must own the original transaction; this is not an executor or CAS.
	 */
	public static function inspect_owned_post_meta_row(int $postId,string $key,int $metaId,array $lease):array {
		global $wpdb;
		$hold=['state'=>'EXACT_RESOURCE_READBACK_HOLD','authorizing'=>false];
		$guard='MAD4B_SCP_Database_Transaction_Guard';
		if($postId<1||$metaId<1||!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,190}$/D',$key)||
			!current_user_can('manage_options')||!current_user_can('read_post',$postId)||
			!is_callable(['MAD4B_SCP_Policy','is_sensitive_database_column'])||MAD4B_SCP_Policy::is_sensitive_database_column($key)||
			!is_callable([$guard,'observe_owned_transaction'])||is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
		try {
			if(!is_callable(['MAD4B_SCP_Schema','wordpress_resource_storage_status']))return $hold;
			$storage=MAD4B_SCP_Schema::wordpress_resource_storage_status();
			if(empty($storage['ready']))return $hold;
			$post=$wpdb->get_row($wpdb->prepare("SELECT ID,post_type FROM {$wpdb->posts} WHERE ID=%d",$postId),ARRAY_A);
			if($wpdb->last_error||(string)($post['ID']??'')!==(string)$postId)return $hold;
			$type=$post['post_type']??'';$definition=get_post_type_object($type);
			if(!$definition||!$definition->public||in_array($type,['shop_order','shop_order_refund','shop_coupon','fluentform','fluentform_submissions','attachment'],true))return $hold;
			// Use native collation for the candidate set, then reject aliases with
			// nonidentical key bytes. SQL hashes avoid loading value payloads.
			$rows=$wpdb->get_results($wpdb->prepare("SELECT meta_id,post_id,meta_key,OCTET_LENGTH(meta_value) AS value_bytes,SHA2(meta_value,256) AS value_digest FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id LIMIT 451",$postId,$key),ARRAY_A);
			if($wpdb->last_error||!is_array($rows)||!$rows||count($rows)>450)return $hold;
			$set=[];$selected=null;$bytes=0;
			foreach($rows as $row){
				$mid=(string)($row['meta_id']??'');$n=(string)($row['value_bytes']??'');$hash=$row['value_digest']??null;
				if(!preg_match('/^[1-9][0-9]{0,19}$/D',$mid)||(string)($row['post_id']??'')!==(string)$postId||($row['meta_key']??null)!==$key||
					!preg_match('/^[0-9]{1,7}$/D',$n)||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||isset($set[$mid]))return $hold;
				$bytes+=(int)$n;if($bytes>2097152)return $hold;
				$set[$mid]=[$mid,$n,$hash];if($mid===(string)$metaId)$selected=$set[$mid];
			}
			if($selected===null||is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
			$identity=['contract'=>'mad4b.wordpress-postmeta-row.v1','site'=>home_url('/'),'blog_id'=>get_current_blog_id(),
				'table'=>$wpdb->postmeta,'post_id'=>(string)$postId,'post_type'=>$type,'meta_key'=>$key];
			$others=$set;unset($others[$metaId]);
			return ['state'=>'EXACT_POST_META_ROW_OBSERVED','identity_sha256'=>self::digest([$identity,(string)$metaId]),
				'row_state_sha256'=>self::digest([$identity,$selected]),'sibling_set_sha256'=>self::digest([$identity,array_values($set)]),
				'other_rows_sha256'=>self::digest([$identity,array_values($others)]),
				'row_count'=>count($set),'physical_storage_verified'=>true,'field_routing_verified'=>false,
				'lock_verified'=>false,'mutation_qualified'=>false,'authorizing'=>false];
		}catch(Throwable $e){return $hold;}
	}
	/** Observe the exact existing physical row using the original reader.
	 * A row sample is not proof of native metadata routing or authority. */
	public static function observe_post_meta_row(int $postId,string $key,int $metaId):array {
		$out=['contract'=>'mad4b.post-meta-row-sample.v1','state'=>'READBACK_UNAVAILABLE','authorizing'=>false];
		$guard='MAD4B_SCP_Database_Transaction_Guard';
		if(!current_user_can('manage_options')||!is_callable([$guard,'assert_no_external_transaction'])||
			$guard::assert_no_external_transaction()!==true)return $out;
		$lease=$guard::begin('post_meta_row_review',['outbox'],true);
		if(is_wp_error($lease))return $out;
		$sample=null;$closed=false;
		try{
			$read=static fn()=>self::inspect_owned_post_meta_row($postId,$key,$metaId,$lease);
			$sample=$read();if($sample!==$read())$sample=null;
		}catch(Throwable $e){$sample=null;}
		finally{$closed=$guard::rollback($lease)===true;}
		if(!$closed||($sample['state']??null)!=='EXACT_POST_META_ROW_OBSERVED')return $out;
		$out['state']='PHYSICAL_ROW_SAMPLE_OBSERVED';
		$out['post_id']=$postId;$out['key']=$key;$out['meta_id']=$metaId;$out['row']=$sample;
		$out['observation_sha256']=hash('sha256',serialize($out));return $out;
	}
	private static function reviewable_metadata_key($key):bool {
		return is_string($key)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,190}$/D',$key)&&
			is_callable(['MAD4B_SCP_Policy','is_sensitive_database_column'])&&!MAD4B_SCP_Policy::is_sensitive_database_column($key);
	}
	/** Enumerate safe physical field groups, without reading native values
	 * or inferring which metadata filter routes a write. */
	public static function observe_post_field_inventory(int $postId):array {
		return self::observe_post_field_inventory_internal($postId);
	}
	private static function observe_post_field_inventory_internal(int $postId,?array $parity=null):array {
		global $wpdb;
		$out=['contract'=>'mad4b.post-field-inventory.v1','state'=>'READBACK_UNAVAILABLE','authorizing'=>false,
			'field_routing_verified'=>false,'snapshot_certified'=>false];
		$guard='MAD4B_SCP_Database_Transaction_Guard';$schema='MAD4B_SCP_Schema';
		if($postId<1||!current_user_can('manage_options')||!current_user_can('read_post',$postId)||
			!is_callable(['MAD4B_SCP_Policy','is_sensitive_database_column'])||
			!is_callable([$guard,'assert_no_external_transaction'])||$guard::assert_no_external_transaction()!==true)return $out;
		$before=$schema::wordpress_resource_storage_status();if(empty($before['ready']))return $out;
		$lease=$guard::begin('post_field_inventory',['outbox'],true);if(is_wp_error($lease))return $out;
		$sample=null;$closed=false;
		try{
			$read=static function()use($wpdb,$postId,$lease,$guard,$parity){
				$p=$wpdb->get_row($wpdb->prepare("SELECT ID,post_type FROM {$wpdb->posts} WHERE ID=%d",$postId),ARRAY_A);
				$type=$p['post_type']??null;$def=is_string($type)?get_post_type_object($type):null;
				if($wpdb->last_error||(string)($p['ID']??'')!==(string)$postId||!$def||!$def->public||
					in_array($type,['shop_order','shop_order_refund','shop_coupon','fluentform','fluentform_submissions','attachment'],true))return null;
				$rows=$wpdb->get_results($wpdb->prepare("SELECT meta_id,meta_key FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id LIMIT 451",$postId),ARRAY_A);
				if($wpdb->last_error||!is_array($rows)||count($rows)>450)return null;
				$groups=[];$excluded=0;
				foreach($rows as $r){
					if(!self::reviewable_metadata_key($key=$r['meta_key'])){++$excluded;continue;}
					$groups[$key][]=(string)$r['meta_id'];
				}
				if(count($groups)>64)return null;
				$fields=[];
				foreach($groups as $key=>$ids){
					if(!is_string($key)||!preg_match('/^[1-9][0-9]{0,17}$/D',$ids[0]))return null;
					$f=self::inspect_owned_post_meta_row($postId,$key,(int)$ids[0],$lease);
					if(($f['state']??null)!=='EXACT_POST_META_ROW_OBSERVED'||$f['row_count']!==count($ids))return null;
					$fields['postmeta:'.$key]=['field'=>$key,'storage'=>'wordpress_postmeta','row_count'=>$f['row_count'],
						'state_sha256'=>$f['sibling_set_sha256'],'first_row_identity_sha256'=>$f['identity_sha256']];
				}
				$ownerState=null;$owner=self::native_custom_post_owner($type,$ownerState);$customIdentity=null;$customExcluded=0;
				if($owner){
					$f=self::inspect_owned_custom_post_meta($type.':'.$postId,$lease,null,true,$parity);
					if(!isset($f['field_inventory']))return null;
					$inv=$f['field_inventory'];$customIdentity=$inv['storage_identity_sha256'];$customExcluded=$inv['excluded_field_count'];
					foreach($inv['fields'] as $key=>$v){
						$fields['custom:'.$key]=['field'=>$key,'storage'=>'jetengine_custom_post_meta']+$v;
					}
				}elseif($ownerState!=='NO_NATIVE_OWNER_OBSERVED')return null;
				$comparison=null;
				if($parity!==null){
					$key=$parity['key'];$core=$fields['postmeta:'.$key]??null;$custom=$fields['custom:'.$key]??null;
					if($core&&$custom)$comparison=['state'=>'MULTIPLE_STORAGE_LOCATIONS_REVIEW'];
					elseif($custom)$comparison=['state'=>isset($f['scalar_parity'])?($f['scalar_parity']?'SCALAR_VALUE_MATCH':'SCALAR_VALUE_DRIFT'):'SCALAR_VALUE_UNQUALIFIED',
						'storage'=>'jetengine_custom_post_meta'];
					elseif($core&&$core['row_count']===1){
						$raw=$wpdb->get_var($wpdb->prepare("SELECT CASE WHEN OCTET_LENGTH(meta_value)<=262144 THEN meta_value ELSE NULL END FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s AND BINARY meta_key=BINARY %s LIMIT 1",$postId,$key,$key));
						if($wpdb->last_error)return null;
						$match=self::scalar_metadata_parity($raw,$parity['value']);
						$comparison=['state'=>$match===null?'SCALAR_VALUE_UNQUALIFIED':($match?'SCALAR_VALUE_MATCH':'SCALAR_VALUE_DRIFT'),'storage'=>'wordpress_postmeta'];
					}else $comparison=['state'=>$core?'MULTI_ROW_REVIEW_REQUIRED':'FIELD_NOT_OBSERVED'];
				}
				ksort($fields,SORT_STRING);
				return is_wp_error($guard::observe_owned_transaction($lease))?null:[
					'post_type'=>$type,'identity_sha256'=>self::digest([home_url('/'),get_current_blog_id(),$wpdb->posts,$postId,$type]),
					'custom_storage_identity_sha256'=>$customIdentity,'owner_state'=>$ownerState,'fields'=>$fields,
					'excluded_postmeta_rows'=>$excluded,'excluded_custom_fields'=>$customExcluded]+($parity!==null?['scalar_comparison'=>$comparison]:[]);
			};
			$sample=$read();if($sample!==$read())$sample=null;
			$after=$schema::wordpress_resource_storage_status();
			if(empty($after['ready'])||$after['observation_sha256']!==$before['observation_sha256'])$sample=null;
		}catch(Throwable $e){$sample=null;}
		finally{$closed=$guard::rollback($lease)===true;}
		if(!$closed||$sample===null)return $out;
		$out['state']='PHYSICAL_FIELD_INVENTORY_OBSERVED';$out['post_id']=$postId;
		$out+=$sample;$out['observation_sha256']=hash('sha256',serialize($out));return $out;
	}
	/** Restrict comparison to bounded plain strings. Serialized values,
	 * NULL and unsupported native cardinality remain unqualified. */
	private static function scalar_metadata_parity($raw,string $native):?bool {
		if(!is_string($raw)||strlen($raw)>262144||is_serialized($raw)||strlen($native)>262144||is_serialized($native))return null;
		return $raw===$native;
	}
	public static function observe_native_field_parity(int $postId,string $key):array {
		$out=['contract'=>'mad4b.native-field-parity.v1','state'=>'READBACK_UNAVAILABLE',
			'authorizing'=>false,'execution_ready'=>false,'field_routing_verified'=>false,
			'write_routing_verified'=>false,'native_filter_parity_certified'=>false,'snapshot_certified'=>false];
		$guard='MAD4B_SCP_Database_Transaction_Guard';
		if($postId<1||!current_user_can('manage_options')||!current_user_can('read_post',$postId)||
			!self::reviewable_metadata_key($key)||!is_callable([$guard,'assert_no_external_transaction'])||
			$guard::assert_no_external_transaction()!==true)return $out;
		try{
			$read=static function()use($postId,$key){
				$exists=metadata_exists('post',$postId,$key);$rows=get_post_meta($postId,$key,false);$value=get_post_meta($postId,$key,true);
				if($exists!==true||!is_array($rows)||count($rows)!==1||!is_string($value)||
					reset($rows)!==$value||strlen($value)>262144||is_serialized($value))return null;
				return ['key'=>$key,'value'=>$value];
			};
			$native=$read();
			if($native===null){$out['state']='NATIVE_SINGLE_SCALAR_UNAVAILABLE';return $out;}
			$physical=self::observe_post_field_inventory_internal($postId,$native);
			if(($physical['state']??null)!=='PHYSICAL_FIELD_INVENTORY_OBSERVED')return $out;
			if($native!==$read()||$physical!==self::observe_post_field_inventory_internal($postId,$native)){
				$out['state']='READBACK_CHANGED';return $out;
			}
			$c=$physical['scalar_comparison'];
			$out['state']=$c['state'];$out['storage']=$c['storage']??null;
			$out['physical_observation_sha256']=$physical['observation_sha256'];
			$inventory=$physical;unset($inventory['scalar_comparison'],$inventory['observation_sha256']);
			$out['inventory_observation_sha256']=hash('sha256',serialize($inventory));
			$out['observed_scalar_match']=$c['state']==='SCALAR_VALUE_MATCH';
			if($out['observed_scalar_match']){
				$slot=($c['storage']==='wordpress_postmeta'?'postmeta:':'custom:').$key;
				$f=$physical['fields'][$slot];
				$out['resource_identity_sha256']=$physical['identity_sha256'];
				$out['storage_row_identity_sha256']=$c['storage']==='wordpress_postmeta'?$f['first_row_identity_sha256']:$physical['custom_storage_identity_sha256'];
				$out['field_state_sha256']=$f['state_sha256'];
				$out['native_state_sha256']=hash('sha256',wp_json_encode(['exists'=>true,'value'=>$native['value']],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
				$out['native_value_sha256']=hash('sha256',wp_json_encode($native['value']));
				$out['native_target_fingerprint']=hash('sha256',serialize(['mad4b.native-scalar-target.v1',$postId,$key,$out['storage'],$out['resource_identity_sha256'],$out['storage_row_identity_sha256']]));
			}

			$out['post_id']=$postId;$out['field']=$key;
			return $out;
		}catch(Throwable $e){return $out;}
	}
	/** Recheck an exact previously observed preimage inside the caller's owned
	 * transaction. Matching bytes are not a lock, grant or execution receipt.
	 */
	public static function compare_owned_post_meta_row(int $postId,string $key,int $metaId,array $lease,array $expected):array {
		$out=['state'=>'EXPECTED_PREIMAGE_INVALID','lock_verified'=>false,'mutation_qualified'=>false,'authorizing'=>false];
		$keys=['identity_sha256','row_state_sha256','sibling_set_sha256'];
		foreach($keys as $k)if(!is_string($expected[$k]??null)||!preg_match('/^[a-f0-9]{64}$/D',$expected[$k]))return $out;
		$observed=self::inspect_owned_post_meta_row($postId,$key,$metaId,$lease);
		$out['state']='EXACT_RESOURCE_READBACK_HOLD';
		if(($observed['state']??null)!=='EXACT_POST_META_ROW_OBSERVED')return $out;
		$out['state']='PREIMAGE_MISMATCH';$out['differences']=[];
		foreach($keys as $k)if(!hash_equals($expected[$k],$observed[$k]))$out['differences'][]=$k;
		if(!$out['differences'])$out['state']='EXACT_PREIMAGE_MATCH';
		return $out;
	}
	/** Exact registered CCT physical row, only inside an original owned
	 * transaction. No native CRUD, cache fill or arbitrary table input.
	 */
	public static function inspect_owned_cct_row(string $id,array $lease):array {
		global $wpdb;
		$hold=['state'=>'EXACT_RESOURCE_READBACK_HOLD','authorizing'=>false];
		$guard='MAD4B_SCP_Database_Transaction_Guard';
		if(!current_user_can('manage_options')||!preg_match('/^([a-z0-9_-]{1,80}):([1-9][0-9]{0,9}):([1-9][0-9]{0,9})$/D',$id,$m)||
			!is_callable([$guard,'observe_owned_transaction'])||is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
		try{
			$module='Jet_Engine\\Modules\\Custom_Content_Types\\Module';
			if(!class_exists($module,false))return $hold;
			$manager=$module::instance()->manager??null;
			if(!is_object($manager)||get_class($manager)!=='Jet_Engine\\Modules\\Custom_Content_Types\\Manager')return $hold;
			$f=$manager->get_content_types($m[1]);
			if(!is_object($f)||get_class($f)!=='Jet_Engine\\Modules\\Custom_Content_Types\\Factory'||
				(string)$f->type_id!==$m[2]||($f->args['slug']??null)!==$m[1])return $hold;
			$db=$f->db;
			if(!is_object($db)||get_class($db)!=='Jet_Engine\\Modules\\Custom_Content_Types\\DB'||
				(new ReflectionMethod($db,'table'))->getDeclaringClass()->getName()!=='Jet_Engine_Base_DB')return $hold;
			$spec=self::native_jet_row_storage($db);
			if($spec===null)return $hold;
			extract($spec,EXTR_SKIP);
			$rows=$wpdb->get_results($wpdb->prepare("SELECT {$projection} FROM `{$table}` WHERE `_ID`=%d AND ({$length})<=2097152 LIMIT 2",(int)$m[3]),ARRAY_A);
			if($wpdb->last_error||!is_array($rows)||count($rows)!==1||(string)$rows[0]['_ID']!==$m[3]||
				is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
			foreach($rows[0] as $v)if($v!==null&&!is_string($v))return $hold;
			$manifest=['contract'=>'mad4b.jetengine.cct-physical-row.v1','identity'=>$id,'table'=>$table,
				'definition_sha256'=>self::digest([$f->args,$f->fields,$db->schema]),'columns_sha256'=>self::digest($columnSpec),
				'row_sha256'=>self::digest($rows[0])];
			$digest=self::digest($manifest);
			return ['ownership_scope'=>'unclassified','before_sha256'=>$digest,'resource_manifest_sha256'=>$digest];
		}catch(Throwable $e){return $hold;}
	}
	/** Shared physical table observation for exact native JetEngine DB objects. */
	private static function native_jet_row_storage($db,string $pk='_ID'):?array {
		global $wpdb;
		$table=$db->table();
		if(!is_string($table)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$table)||!str_starts_with($table,$wpdb->prefix)||$wpdb->prefix==='')return null;
		$status=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$table),ARRAY_A);
		if($wpdb->last_error||($status['Name']??null)!==$table||strtolower($status['Engine']??'')!=='innodb')return null;
		$cols=$wpdb->get_results("SHOW FULL COLUMNS FROM `{$table}`",ARRAY_A);
		if($wpdb->last_error||!is_array($cols)||!$cols||count($cols)>200)return null;
		$names=[];$columnSpec=[];
		foreach($cols as $c){
			$name=$c['Field']??null;
			if(!is_string($name)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$name)||isset($columnSpec[$name]))return null;
			$names[]=$name;$columnSpec[$name]=$c;
		}
		$indexes=$wpdb->get_results("SHOW INDEX FROM `{$table}`",ARRAY_A);
		if($wpdb->last_error||!is_array($indexes))return null;
		$primary=array_values(array_filter($indexes,static fn($i)=>($i['Key_name']??null)==='PRIMARY'));
		if(count($primary)!==1||$primary[0]['Column_name']!==$pk||(string)$primary[0]['Non_unique']!=='0'||
			$primary[0]['Sub_part']!==null||strtoupper($primary[0]['Index_type'])!=='BTREE'||
			strtoupper($primary[0]['Ignored']??'NO')!=='NO'||strtoupper($primary[0]['Visible']??'YES')!=='YES'||
			!preg_match('/^(?:bigint|int|mediumint)(?:\([0-9]+\))?(?: unsigned)?$/D',strtolower($columnSpec[$pk]['Type']??''))||
			($columnSpec[$pk]['Null']??null)!=='NO')return null;
		sort($names,SORT_STRING);ksort($columnSpec,SORT_STRING);
		$projection=implode(',',array_map(static fn($n)=>'`'.$n.'`',$names));
		$length=implode('+',array_map(static fn($n)=>'COALESCE(OCTET_LENGTH(`'.$n.'`),0)',$names));
		return compact('table','columnSpec','projection','length','indexes');
	}
	/** Observe a single exact edge and its bounded metadata multiset.
	 * The relation discriminator is required even for dedicated stores.
	 */
	public static function inspect_owned_relation(string $id,array $lease):array {
		global $wpdb;
		$hold=['state'=>'EXACT_RESOURCE_READBACK_HOLD','authorizing'=>false];
		$guard='MAD4B_SCP_Database_Transaction_Guard';
		if(!current_user_can('manage_options')||!preg_match('/^([1-9][0-9]{0,9}):([1-9][0-9]{0,9}):([1-9][0-9]{0,9})$/D',$id,$m)||
			!function_exists('jet_engine')||!is_callable([$guard,'observe_owned_transaction'])||
			is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
		try{
			$manager=jet_engine()->relations??null;
			if(!is_object($manager)||get_class($manager)!=='Jet_Engine\\Relations\\Manager')return $hold;
			$active=$manager->get_active_relations();
			$rel=$active[(int)$m[1]]??null;
			if(!is_object($rel)||get_class($rel)!=='Jet_Engine\\Relations\\Relation'||(string)$rel->get_id()!==$m[1])return $hold;
			$manifest=['contract'=>'mad4b.jetengine.relation-edge.v1','identity'=>$id,'definition_sha256'=>self::digest($rel->get_args())];
			$tables=[];
			foreach(['edge'=>$rel->db,'meta'=>$rel->meta_db] as $role=>$db){
				if(!is_object($db)||get_class($db)!=='Jet_Engine\\Relations\\Storage\\DB'||
					(new ReflectionMethod($db,'table'))->getDeclaringClass()->getName()!=='Jet_Engine_Base_DB')return $hold;
				$spec=self::native_jet_row_storage($db);
				if($spec===null||in_array($spec['table'],$tables,true))return $hold;
				$tables[]=$table=$spec['table'];
				$c=$spec['columnSpec'];
				$required=['rel_id','parent_object_id','child_object_id'];
				if($role==='meta')$required=array_merge($required,['meta_key','meta_value']);
				foreach($required as $key)if(!isset($c[$key]))return $hold;
				if(!preg_match('/^varchar\([0-9]+\)$/D',strtolower($c['rel_id']['Type'])))return $hold;
				foreach(['parent_object_id','child_object_id'] as $key)
					if(!preg_match('/^bigint(?:\([0-9]+\))?(?: unsigned)?$/D',strtolower($c[$key]['Type'])))return $hold;
				// Require a native leading parent or relation+parent lookup index.
				$usable=false;$groups=[];
				foreach($spec['indexes'] as $idx)$groups[$idx['Key_name']][(int)$idx['Seq_in_index']]=$idx;
				$valid=static fn($i,$name)=>is_array($i)&&($i['Column_name']??null)===$name&&
					$i['Sub_part']===null&&strtoupper($i['Index_type'])==='BTREE'&&
					strtoupper($i['Ignored']??'NO')==='NO'&&strtoupper($i['Visible']??'YES')==='YES';
				foreach($groups as $idx)if($valid($idx[1]??null,'parent_object_id')||
					($valid($idx[1]??null,'rel_id')&&$valid($idx[2]??null,'parent_object_id')))$usable=true;
				if(!$usable)return $hold;
				$where=$wpdb->prepare('rel_id=%s AND BINARY rel_id=BINARY %s AND parent_object_id=%d AND child_object_id=%d',$m[1],$m[1],(int)$m[2],(int)$m[3]);
				$limit=$role==='edge'?2:101;
				// Bound the result size without silently excluding an oversized row.
				$length=$spec['length'];$projection=[];
				foreach(array_keys($c) as $name)$projection[]="CASE WHEN ({$length})<=32768 THEN `{$name}` ELSE NULL END AS `{$name}`";
				$select=implode(',',$projection);
				$rows=$wpdb->get_results("SELECT {$select} FROM `{$table}` WHERE {$where} ORDER BY `_ID` LIMIT {$limit}",ARRAY_A);
				if($wpdb->last_error||!is_array($rows)||($role==='edge'?count($rows)!==1:count($rows)>100))return $hold;
				foreach($rows as $row){
					if(!isset($row['_ID'])||(string)$row['rel_id']!==$m[1]||(string)$row['parent_object_id']!==$m[2]||(string)$row['child_object_id']!==$m[3])return $hold;
					foreach($row as $v)if($v!==null&&!is_string($v))return $hold;
				}
				$manifest[$role]=['table'=>$table,'columns_sha256'=>self::digest($c),'rows_sha256'=>self::digest($rows)];
			}
			if(is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
			$digest=self::digest($manifest);
			return ['ownership_scope'=>'unclassified','before_sha256'=>$digest,'resource_manifest_sha256'=>$digest];
		}catch(Throwable $e){return $hold;}
	}
	/** Find exact already-bound native post metadata storage in both hooks.
	 * Non-post object membership uses external filters and is not qualified.
	 */
	private static function native_custom_post_owner(string $slug,?string &$state=null):?object {
		global $wp_filter;
		$owners=[];$visited=0;$state='OWNER_UNCONFIRMED';
		foreach(['get_post_metadata','update_post_metadata'] as $hook){
			$matches=[];$h=$wp_filter[$hook]??null;
			if($h instanceof WP_Hook)foreach($h->callbacks as $group)foreach($group as $entry){
				if(++$visited>500){$state='HOOK_LIMIT';return null;}
				$cb=$entry['function']??null;if(!$cb instanceof Closure)continue;
				$o=(new ReflectionFunction($cb))->getClosureThis();
				if(is_object($o)&&get_class($o)==='Jet_Engine\\CPT\\Custom_Tables\\Meta_Storage'&&
					$o->object_type==='post'&&$o->object_slug===$slug)$matches[spl_object_id($o)]=$o;
			}
			$owners[]=$matches;
		}
		if(!$owners[0]&&!$owners[1]){$state='NO_NATIVE_OWNER_OBSERVED';return null;}
		if(count($owners[0])!==1||count($owners[1])!==1||reset($owners[0])!==reset($owners[1]))return null;
		$state='EXACT_NATIVE_OWNER_OBSERVED';return reset($owners[0]);
	}

	/** A registered instance is only a candidate; bind the field-set declaration
	 * to the same native read/write owner used by exact physical readback.
	 * Never infer field routing or disclose field values from hook membership.
	 */
	private static function native_post_meta_binding_observation(object $instance,string $slug):array {
		$out=['state'=>'READ_WRITE_OWNER_UNCONFIRMED','field_count'=>null,'fields_sha256'=>null,
			'physical_row_verified'=>false,'field_routing_verified'=>false,'authorizing'=>false];
		if(self::native_custom_post_owner($slug)!==$instance)return $out;
		$out['state']='FIELD_DECLARATION_UNCONFIRMED';
		$fields=$instance->fields??null;
		if(!is_array($fields)||!$fields||count($fields)>198)return $out;
		$keys=[];
		foreach($fields as $field){
			if(!is_string($field)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$field)||in_array($field,['meta_ID','object_ID'],true)||isset($keys[$field]))return $out;
			$keys[$field]=true;
		}
		ksort($keys,SORT_STRING);
		$out['state']='MATCHING_NATIVE_OWNER_FIELD_DECLARATION';
		$out['field_count']=count($keys);$out['fields_sha256']=self::digest($keys);
		return $out;
	}
    /** Describe exact native storage and cache maintenance prerequisites. This
     * observation neither selects an executable writer nor grants authority. */
    public static function observe_scalar_writer_requirements(int $postId,string $field):array {
        $out=['contract'=>'mad4b.native-scalar-writer-requirements.v1','state'=>'STORAGE_UNQUALIFIED',
            'authorizing'=>false,'execution_ready'=>false,'atomic_writer_certified'=>false,'cache_invalidation_certified'=>false];
        $p=self::observe_native_field_parity($postId,$field);
        if(($p['state']??null)!=='SCALAR_VALUE_MATCH')return $out;
        try {
            $storage=$p['storage'];$type=get_post_type($postId);
            if(!is_string($type))return $out;
            $requirements=static function()use($storage,$type,$field){
                if($storage==='wordpress_postmeta')return ['cache_group'=>'post_meta','cache_maintenance_symbols'=>['wp_cache_delete'],'row_cardinality_lock_required'=>true,'range_lock_minimum_isolation'=>'REPEATABLE READ'];
                if($storage!=='jetengine_custom_post_meta')return null;
                $owner=self::native_custom_post_owner($type);
                if(!$owner||!in_array($field,$owner->fields,true))return null;
                $decl=self::native_post_meta_binding_observation($owner,$type);
                if($decl['state']!=='MATCHING_NATIVE_OWNER_FIELD_DECLARATION')return null;
                $db=$owner->db;$spec=self::native_jet_row_storage($db,'meta_ID');
                if(!$spec||!isset($spec['columnSpec'][$field]))return null;
                $unique=[];
                foreach($spec['indexes'] as $index)if((string)$index['Non_unique']==='0')$unique[$index['Key_name']][]=$index;
                $one=false;
                foreach($unique as $group)if(count($group)===1&&$group[0]['Column_name']==='object_ID'&&$group[0]['Sub_part']===null&&strtoupper($group[0]['Index_type'])==='BTREE'&&strtoupper($group[0]['Ignored']??'NO')==='NO'&&strtoupper($group[0]['Visible']??'YES')==='YES')$one=true;
                return ['owner_fields_sha256'=>$decl['fields_sha256'],'column_schema_sha256'=>self::digest($spec['columnSpec'][$field]),
                    'storage_schema_sha256'=>self::digest([$spec['table'],$spec['columnSpec'],$spec['indexes']]),
                    'cache_group'=>'jet_engine_custom_tables','cache_maintenance_symbols'=>['get_cache_key','reset_found_items_cache','wp_cache_delete'],
                    'cache_symbols_available'=>is_callable([$owner,'get_cache_key'])&&is_callable([$db,'reset_found_items_cache'])&&function_exists('wp_cache_delete'),
                    'unique_object_index_observed'=>$one,'row_cardinality_lock_required'=>!$one,
                    'range_lock_minimum_isolation'=>$one?null:'REPEATABLE READ'];
            };
            $r=$requirements();if($r===null||$r!==$requirements()||$p!==self::observe_native_field_parity($postId,$field))return $out;
            $out['state']='NATIVE_WRITER_REQUIREMENTS_OBSERVED';$out['storage']=$storage;$out['post_id']=$postId;$out['field']=$field;
            $out['native_target_fingerprint']=$p['native_target_fingerprint'];$out['requirements']=$r;
            $out['review_sha256']=self::digest($out);return $out;
        }catch(Throwable $e){return $out;}
    }
    /** Only the exact installed native custom metadata filters may be replaced
     * by the bounded scalar path. Unknown interceptors require separate parity. */
    private static function native_custom_update_chain_matches(object $owner,string $field,string $postType):bool {
        global $wp_filter;
        $hook=$wp_filter['update_post_metadata']??null;
        if(!$hook instanceof WP_Hook)return false;
        $matches=0;$seen=0;
        foreach($hook->callbacks as $priority=>$group)foreach($group as $entry){
            if(++$seen>500)return false;
            $cb=$entry['function']??null;
            // This original observer is a pass-through except for the relation field.
            // Never omit its old-target side effect for that field or any unknown filter.
            if($cb===['MAD4B_Cache_Lifecycle_V1','observe_previous_related_tour']&&$priority===10&&($entry['accepted_args']??null)===3){
                if($field==='related_tour_id')return false;
                continue;
            }
            // Reviewed WooCommerce observer: for bounded text outside product
            // records neither its product-cache deletion nor float rewrite applies.
            if($cb===['WC_Post_Data','update_post_metadata']&&$priority===10&&($entry['accepted_args']??null)===5){
                if(in_array($postType,['product','product_variation','shop_order','shop_order_refund','shop_coupon'],true))return false;
                $method=new ReflectionMethod('WC_Post_Data','update_post_metadata');$file=$method->getFileName();
                if(!$method->isStatic()||!is_string($file)||hash_file('sha256',$file)!=='a74bfa9157bea491533077592c63e23e0d199e00d0b5670925bc1001a1d730e6')return false;
                continue;
            }
            if(!$cb instanceof Closure)return false;
            $ref=new ReflectionFunction($cb);$bound=$ref->getClosureThis();
            if(!is_object($bound)||get_class($bound)!==get_class($owner)||$bound->object_type!=='post')return false;
            $method=new ReflectionMethod($bound,'hook_crud_handlers');
            if($ref->getFileName()!==$method->getFileName()||$ref->getStartLine()<$method->getStartLine()||$ref->getEndLine()>$method->getEndLine())return false;
            if($bound===$owner)++$matches;
        }
        return $matches===1;
    }
    /** Resolve an existing custom cache intent without using cached field values.
     * The internal owner is returned only after a successful owned read and
     * rollback; this observation grants no permission to execute a mutation. */
    public static function observe_custom_cache_intent_target(array $intent,?object &$owner=null):array {
        $owner=null;$out=['state'=>'CUSTOM_CACHE_TARGET_UNQUALIFIED','authorizing'=>false];
        $id=$intent['post_id']??null;$type=$intent['post_type']??null;$field=$intent['field']??null;
        if(!is_int($id)||$id<1||!is_string($type)||!preg_match('/^[a-z0-9_-]{1,20}$/D',$type)||
           !is_string($field)||!self::reviewable_metadata_key($field)||!current_user_can('manage_options')||!current_user_can('read_post',$id)||!current_user_can('edit_post',$id))return $out;
        foreach(['storage_row_identity_sha256','resource_identity_sha256','cache_key_sha256'] as $k)
            if(!is_string($intent[$k]??null)||!preg_match('/^[a-f0-9]{64}$/D',$intent[$k]))return $out;
        $g='MAD4B_SCP_Database_Transaction_Guard';
        if(!is_callable([$g,'begin']))return $out;
        $lease=$g::begin('custom_cache_intent_review',['outbox'],true,'REPEATABLE READ');
        if(is_wp_error($lease))return $out;
        $candidate=null;$matched=false;
        try{
            $read=self::inspect_owned_custom_post_meta($type.':'.$id,$lease,$field,true,null,true);
            $lock=$read['range_lock_observation']??[];
            $candidate=self::native_custom_post_owner($type);
            $matched=($lock['state']??null)==='INDEXED_LOCKING_READ_COMPLETED'&&isset($read['field_inventory']['fields'][$field])&&
                $candidate!==null&&is_callable([$candidate,'get_cache_key'])&&is_callable([$candidate->db,'reset_found_items_cache'])&&
                ($lock['storage_row_identity_sha256']??null)===$intent['storage_row_identity_sha256']&&
                ($lock['resource_identity_sha256']??null)===$intent['resource_identity_sha256']&&
                ($lock['custom_cache_key_sha256']??null)===$intent['cache_key_sha256']&&
                hash('sha256',$candidate->get_cache_key($id))===$intent['cache_key_sha256']&&!is_wp_error($g::observe_owned_transaction($lease));
        }catch(Throwable $e){$matched=false;}
        finally{$closed=$g::rollback($lease);}
        if($closed!==true||!$matched||self::native_custom_post_owner($type)!==$candidate)return $out;
        $owner=$candidate;
        return ['state'=>'CUSTOM_CACHE_TARGET_MATCH','cache_key_sha256'=>$intent['cache_key_sha256'],'storage_row_identity_sha256'=>$intent['storage_row_identity_sha256'],'authorizing'=>false];
    }
	/** Exact native custom post metadata row (not merged WP meta). */
	public static function inspect_owned_custom_post_meta(string $id,array $lease,?string $field=null,bool $inventory=false,?array $parity=null,bool $lock=false,?array &$internalTarget=null):array {
        $internalTarget=null;
		global $wpdb;
		$hold=['state'=>'EXACT_RESOURCE_READBACK_HOLD','authorizing'=>false];
		$guard='MAD4B_SCP_Database_Transaction_Guard';
		if($field!==null&&!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$field))return $hold;
		if($lock&&($field===null||!self::reviewable_metadata_key($field)||($lease['requested_isolation']??null)!=='REPEATABLE READ'))return $hold;
		if(!current_user_can('manage_options')||!preg_match('/^([a-z0-9_-]{1,20}):([1-9][0-9]{0,9})$/D',$id,$m)||
			!is_callable([$guard,'observe_owned_transaction'])||is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
		try{
			$o=self::native_custom_post_owner($m[1]);
			if(!$o||!post_type_exists($m[1])||!is_array($o->fields)||!$o->fields||count($o->fields)>198)return $hold;
            // Protect the resource identity and the ordinary metadata namespace
            // before taking the custom-table range lock. No mutation is performed.
            $coreIndex=null;
            if($lock){
                if(!current_user_can('read_post',(int)$m[2])||!is_callable(['MAD4B_SCP_Schema','wordpress_resource_storage_status'])||empty(MAD4B_SCP_Schema::wordpress_resource_storage_status()['ready']))return $hold;
                $indexes=$wpdb->get_results("SHOW INDEX FROM `{$wpdb->postmeta}`",ARRAY_A);
                if($wpdb->last_error||!is_array($indexes))return $hold;
                foreach($indexes as $i)if((int)$i['Seq_in_index']===1&&$i['Column_name']==='post_id'&&$i['Sub_part']===null&&
                    strtoupper($i['Index_type'])==='BTREE'&&strtoupper($i['Ignored']??'NO')==='NO'&&strtoupper($i['Visible']??'YES')==='YES'&&
                    is_string($i['Key_name'])&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$i['Key_name'])){$coreIndex=$i['Key_name'];break;}
                if($coreIndex===null)return $hold;
            }
            $post=$wpdb->get_row($wpdb->prepare("SELECT ID,post_type FROM {$wpdb->posts} WHERE ID=%d".($lock?' FOR UPDATE':''),(int)$m[2]),ARRAY_A);
			if($wpdb->last_error||($post['post_type']??null)!==$m[1]||(string)($post['ID']??'')!==$m[2])return $hold;
			$db=$o->db;
			if(!is_object($db)||get_class($db)!=='Jet_Engine\\CPT\\Custom_Tables\\DB'||
				(new ReflectionMethod($db,'table'))->getDeclaringClass()->getName()!=='Jet_Engine_Base_DB')return $hold;
			$spec=self::native_jet_row_storage($db,'meta_ID');
			if(!$spec)return $hold;
			$table=$spec['table'];$c=$spec['columnSpec'];
			if(!preg_match('/^bigint(?:\([0-9]+\))?(?: unsigned)?$/D',strtolower($c['object_ID']['Type']??'')))return $hold;
			$fields=[];
			foreach($o->fields as $f){
				if(!is_string($f)||!isset($c[$f])||in_array($f,['meta_ID','object_ID'],true)||isset($fields[$f]))return $hold;
				$fields[$f]=true;
			}
			if($field!==null&&!isset($fields[$field]))return $hold;
            if($lock){
                // Native collation is intentional: even a case alias is an overlapping store.
                $shadow=$wpdb->get_results($wpdb->prepare("SELECT meta_id FROM `{$wpdb->postmeta}` FORCE INDEX (`{$coreIndex}`) WHERE post_id=%d AND meta_key=%s LIMIT 1 FOR UPDATE",(int)$m[2],$field),ARRAY_A);
                if($wpdb->last_error||!is_array($shadow)||$shadow||is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
            }
			$lookup=false;$lockIndex=null;
			foreach($spec['indexes'] as $i)if((int)$i['Seq_in_index']===1&&$i['Column_name']==='object_ID'&&$i['Sub_part']===null&&
				strtoupper($i['Index_type'])==='BTREE'&&strtoupper($i['Ignored']??'NO')==='NO'&&strtoupper($i['Visible']??'YES')==='YES'){
				$lookup=true;if(is_string($i['Key_name'])&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$i['Key_name']))$lockIndex=$i['Key_name'];
			}
			if(!$lookup||($lock&&$lockIndex===null))return $hold;
			$length=$spec['length'];$projection=[];
			foreach(array_keys($c) as $name)$projection[]="CASE WHEN ({$length})<=2097152 THEN `{$name}` ELSE NULL END AS `{$name}`";
			$select=implode(',',$projection);
			$indexHint=$lock?' FORCE INDEX (`'.$lockIndex.'`)':'';
			$lockingClause=$lock?' FOR UPDATE':'';
			$rows=$wpdb->get_results($wpdb->prepare("SELECT {$select} FROM `{$table}`{$indexHint} WHERE object_ID=%d ORDER BY meta_ID LIMIT 2{$lockingClause}",(int)$m[2]),ARRAY_A);
			if($wpdb->last_error||!is_array($rows)||count($rows)!==1||!isset($rows[0]['meta_ID'])||(string)$rows[0]['object_ID']!==$m[2]||
				is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
			foreach($rows[0] as $v)if($v!==null&&!is_string($v))return $hold;
			ksort($fields,SORT_STRING);
			$digest=self::digest(['contract'=>'mad4b.jetengine.custom-post-meta-row.v1','identity'=>$id,'table'=>$table,
				'fields_sha256'=>self::digest($fields),'schema_sha256'=>self::digest([$db->schema,$c]),'row_sha256'=>self::digest($rows[0])]);
			$out=['ownership_scope'=>'unclassified','before_sha256'=>$digest,'resource_manifest_sha256'=>$digest];
			// Optional exact field evidence is bound to the same full-row sample.
			// A column exists in this native store; API routing and write parity
			// remain separate evidence. Never return a raw value or field-value hash.
			if($field!==null){
				if(!array_key_exists($field,$rows[0])||self::native_custom_post_owner($m[1])!==$o)return $hold;
				$out['field_storage_observation']=['state'=>'DECLARED_PHYSICAL_COLUMN_OBSERVED',
					'field'=>$field,'fields_sha256'=>self::digest($fields),'column_schema_sha256'=>self::digest($c[$field]),
					'row_cardinality'=>1,'physical_row_verified'=>true,'field_routing_verified'=>false,
					'mutation_qualified'=>false,'authorizing'=>false];
			}
			if($inventory){
				if(!is_callable(['MAD4B_SCP_Policy','is_sensitive_database_column'])||self::native_custom_post_owner($m[1])!==$o)return $hold;
				$visible=[];$excluded=0;
				foreach(array_keys($fields) as $f){
					if(!self::reviewable_metadata_key($f)){++$excluded;continue;}
					$visible[$f]=['state_sha256'=>self::digest([$id,$table,$f,$rows[0][$f]]),'row_count'=>1];
				}
				$out['field_inventory']=['fields'=>$visible,'excluded_field_count'=>$excluded,
					'storage_identity_sha256'=>self::digest([$id,$table,$fields,$db->schema,$c,(string)$rows[0]['meta_ID']])];
			}
			if($lock){
				if(self::native_custom_post_owner($m[1])!==$o||is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
				$out['range_lock_observation']=['state'=>'INDEXED_LOCKING_READ_COMPLETED','requested_isolation'=>'REPEATABLE READ',
					'storage_row_identity_sha256'=>self::digest([$id,$table,$fields,$db->schema,$c,(string)$rows[0]['meta_ID']]),
					'index_sha256'=>self::digest($lockIndex),'core_index_sha256'=>self::digest($coreIndex),
                    'core_shadow_absent_under_lock'=>true,'post_identity_locking_read'=>true,
                    'resource_identity_sha256'=>self::digest([home_url('/'),get_current_blog_id(),$wpdb->posts,(int)$m[2],$m[1]]),
                    'row_count'=>1,'authorizing'=>false,'mutation_qualified'=>false];
                if(is_callable([$o,'get_cache_key'])){
                    $cacheKey=$o->get_cache_key((int)$m[2]);
                    if(is_string($cacheKey)&&strlen($cacheKey)<=200&&preg_match('/^[A-Za-z0-9_]+$/D',$cacheKey))
                        $out['range_lock_observation']['custom_cache_key_sha256']=hash('sha256',$cacheKey);
                }
			}
			if($inventory&&$parity!==null&&self::reviewable_metadata_key($parity['key']??null)&&
				isset($fields[$parity['key']])&&is_string($parity['value']??null)){
				$out['scalar_parity']=self::scalar_metadata_parity($rows[0][$parity['key']],$parity['value']);
			}
            // Do not replace an unknown metadata filter chain with physical SQL.
            $knownUpdateChain=$lock&&$field!==null&&self::native_custom_update_chain_matches($o,$field,$m[1]);
            // Internal PHP-only locator, not part of the observation or MCP result.
            if($lock&&$knownUpdateChain&&$field!==null&&($parity['key']??null)===$field&&($out['scalar_parity']??null)===true&&
                current_user_can('edit_post',(int)$m[2])&&preg_match('/^[1-9][0-9]{0,17}$/D',(string)$rows[0]['meta_ID'])&&
                preg_match('/^(?:tinytext|text|mediumtext|longtext|varchar\([0-9]+\))$/D',strtolower($c[$field]['Type']??''))&&empty($c[$field]['Extra'])&&
                is_callable([$o,'get_cache_key'])&&is_callable([$db,'reset_found_items_cache'])){
                $other=$rows[0];unset($other[$field]);
                $internalTarget=['table'=>$table,'meta_id'=>(int)$rows[0]['meta_ID'],'owner'=>$o,'db'=>$db,'other_columns_sha256'=>self::digest($other)];
            }
			return $out;
		}catch(Throwable $e){return $hold;}
	}
	/** Direct, local post dependencies. Candidate membership is not a
	 * prediction of what a mutation will actually change.
	 */
	/** Resolve the exact native endpoint declaration without invoking its
	 * extension callbacks or confusing numeric IDs across stores. */
	private static function native_endpoint(string $decl,string $id,array $lease):?array {
		global $wpdb;
		if(!preg_match('/^[1-9][0-9]{0,9}$/D',$id))return null;
		if(preg_match('/^posts::([a-z0-9_-]{1,20})$/D',$decl,$m)){
			$r=$wpdb->get_row($wpdb->prepare("SELECT ID,post_type FROM {$wpdb->posts} WHERE ID=%d",(int)$id),ARRAY_A);
			if($wpdb->last_error||(string)($r['ID']??'')!==$id||($r['post_type']??null)!==$m[1]||!post_type_exists($m[1]))return null;
			return ['resource_type'=>'wordpress.post','resource_id'=>$id];
		}
		if(preg_match('/^terms::([a-z0-9_-]{1,32})$/D',$decl,$m)){
			$r=$wpdb->get_results($wpdb->prepare("SELECT t.term_id,tt.taxonomy FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON t.term_id=tt.term_id WHERE t.term_id=%d LIMIT 2",(int)$id),ARRAY_A);
			if($wpdb->last_error||!is_array($r)||count($r)!==1||(string)$r[0]['term_id']!==$id||$r[0]['taxonomy']!==$m[1]||!taxonomy_exists($m[1]))return null;
			return ['resource_type'=>'wordpress.term','resource_id'=>$id];
		}
		if(preg_match('/^cct::([a-z0-9_-]{1,80})$/D',$decl,$m)){
			$module='Jet_Engine\\Modules\\Custom_Content_Types\\Module';
			if(!class_exists($module,false))return null;
			$manager=$module::instance()->manager??null;
			if(!is_object($manager)||get_class($manager)!=='Jet_Engine\\Modules\\Custom_Content_Types\\Manager')return null;
			$f=$manager->get_content_types($m[1]);
			if(!is_object($f)||get_class($f)!=='Jet_Engine\\Modules\\Custom_Content_Types\\Factory')return null;
			$key=$m[1].':'.$f->type_id.':'.$id;
			$r=self::inspect_owned_cct_row($key,$lease);
			if(!isset($r['before_sha256']))return null;
			return ['resource_type'=>'jetengine.cct','resource_id'=>$key];
		}
		return null;
	}
	public static function inspect_owned_post_dependencies(string $id,array $lease,bool $endpoints=false):array {
		return self::inspect_owned_instance_dependencies('wordpress.post',$id,$lease,$endpoints,false);
	}
	public static function inspect_owned_typed_dependencies(string $type,string $id,array $lease):array {
		return self::inspect_owned_instance_dependencies($type,$id,$lease,true,true);
	}
	private static function inspect_owned_instance_dependencies(string $type,string $id,array $lease,bool $endpoints,bool $typed):array {
		global $wpdb,$wp_filter;
		$guard='MAD4B_SCP_Database_Transaction_Guard';
		$hold=['state'=>'READBACK_UNAVAILABLE','authorizing'=>false];
		if(!current_user_can('manage_options')||!in_array($type,['wordpress.post','wordpress.term','jetengine.cct'],true)||!preg_match($type==='jetengine.cct'?'/^[a-z0-9_-]{1,80}:[1-9][0-9]{0,9}:[1-9][0-9]{0,9}$/D':'/^[1-9][0-9]{0,9}$/D',$id)||
			!is_callable([$guard,'observe_owned_transaction'])||is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
		try{
			$numeric=$id;$decl=null;
			if($type==='wordpress.post'){
			$post=$wpdb->get_row($wpdb->prepare("SELECT ID,post_type FROM {$wpdb->posts} WHERE ID=%d",(int)$id),ARRAY_A);
			if($wpdb->last_error||(string)($post['ID']??'')!==$id||!post_type_exists($post['post_type']??''))return $hold;
			$slug=$post['post_type'];$decl='posts::'.$slug;
			}elseif($type==='wordpress.term'){
				$rows=$wpdb->get_results($wpdb->prepare("SELECT taxonomy FROM {$wpdb->term_taxonomy} WHERE term_id=%d LIMIT 2",(int)$id),ARRAY_A);
				if($wpdb->last_error||!is_array($rows)||count($rows)!==1)return $hold;
				$decl='terms::'.$rows[0]['taxonomy'];
			}else{
				[$slug,$def,$numeric]=explode(':',$id);$decl='cct::'.$slug;
			}
			$root=self::native_endpoint($decl,$numeric,$lease);
			if($root!==['resource_type'=>$type,'resource_id'=>$id])return $hold;
			$nodes=[];$blockers=[];
			$add=static function($type,$key,$reason)use(&$nodes,&$blockers){
				$k=$type.':'.$key;
				if(isset($nodes[$k]))return;
				if(count($nodes)>=20){$blockers['candidate_limit']=true;return;}
				$nodes[$k]=['resource_type'=>$type,'resource_id'=>$key,'basis'=>$reason];
			};
			$add($type,$id,'root');
			if($type==='wordpress.post'){
			$terms=$wpdb->get_results($wpdb->prepare(
				"SELECT tt.term_id,tt.taxonomy FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE tr.object_id=%d ORDER BY tr.term_taxonomy_id LIMIT 21",(int)$id),ARRAY_A);
			if($wpdb->last_error||!is_array($terms))return $hold;
			if(count($terms)>20)$blockers['taxonomy_limit']=true;
			foreach(array_slice($terms,0,20) as $t){
				if(!taxonomy_exists($t['taxonomy'])||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$t['term_id'])){$blockers['taxonomy_unresolved']=true;continue;}
				$add('wordpress.term',(string)$t['term_id'],'physical_taxonomy_membership');
			}
			$customSeen=false;$visited=0;
			foreach(['get_post_metadata','update_post_metadata'] as $hook){
				$h=$wp_filter[$hook]??null;if(!$h instanceof WP_Hook)continue;
				foreach($h->callbacks as $group)foreach($group as $entry){
					if(++$visited>500){$blockers['metadata_hook_limit']=true;break 3;}
					$cb=$entry['function']??null;if(!$cb instanceof Closure)continue;
					$o=(new ReflectionFunction($cb))->getClosureThis();
					if(is_object($o)&&get_class($o)==='Jet_Engine\\CPT\\Custom_Tables\\Meta_Storage'&&$o->object_type==='post'&&$o->object_slug===$slug)$customSeen=true;
				}
			}
			if($customSeen){
				if(self::native_custom_post_owner($slug)===null)$blockers['custom_owner_ambiguous']=true;
				else{
					$key=$slug.':'.$id;$add('jetengine.custom_post_meta',$key,'registered_native_metadata_storage');
					$sample=self::inspect_owned_custom_post_meta($key,$lease);
					if(!isset($sample['before_sha256']))$blockers['custom_row_unverified']=true;
				}
			}
			}
			$manager=function_exists('jet_engine')?jet_engine()->relations??null:null;
			if(is_object($manager)&&get_class($manager)==='Jet_Engine\\Relations\\Manager'){
				$active=$manager->get_active_relations();$checked=0;
				foreach($active as $rid=>$rel){
					if(++$checked>32){$blockers['relation_definition_limit']=true;break;}
					if(!is_object($rel)||get_class($rel)!=='Jet_Engine\\Relations\\Relation'||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$rid)||(string)$rel->get_id()!==(string)$rid){$blockers['relation_definition_unresolved']=true;continue;}
					$roles=[];
					foreach(['parent','child'] as $side)if($rel->get_args($side.'_object')===$decl)$roles[]=$side;
					if(!$roles)continue;
					$db=$rel->db;
					if(!is_object($db)||get_class($db)!=='Jet_Engine\\Relations\\Storage\\DB'||(new ReflectionMethod($db,'table'))->getDeclaringClass()->getName()!=='Jet_Engine_Base_DB'){$blockers['relation_storage_unverified']=true;continue;}
					$spec=self::native_jet_row_storage($db);
					if(!$spec||!isset($spec['columnSpec']['rel_id'],$spec['columnSpec']['parent_object_id'],$spec['columnSpec']['child_object_id'])){$blockers['relation_storage_unverified']=true;continue;}
					$table=$spec['table'];
					foreach($roles as $side){
						$column=$side.'_object_id';$groups=[];
						foreach($spec['indexes'] as $idx)$groups[$idx['Key_name']][(int)$idx['Seq_in_index']]=$idx;
						$valid=static fn($i,$name)=>is_array($i)&&($i['Column_name']??null)===$name&&$i['Sub_part']===null&&strtoupper($i['Index_type'])==='BTREE'&&strtoupper($i['Ignored']??'NO')==='NO'&&strtoupper($i['Visible']??'YES')==='YES';
						$indexed=false;foreach($groups as $ix)if($valid($ix[1]??null,$column)||($valid($ix[1]??null,'rel_id')&&$valid($ix[2]??null,$column)))$indexed=true;
						if(!$indexed){$blockers['relation_lookup_unverified']=true;continue;}
						$rows=$wpdb->get_results($wpdb->prepare("SELECT parent_object_id,child_object_id FROM `{$table}` WHERE rel_id=%s AND BINARY rel_id=BINARY %s AND `{$column}`=%d ORDER BY `_ID` LIMIT 21",(string)$rid,(string)$rid,(int)$numeric),ARRAY_A);
						if($wpdb->last_error||!is_array($rows)){$blockers['relation_read_unavailable']=true;continue;}
						if(count($rows)>20)$blockers['relation_edge_limit']=true;
						$seen=[];
						foreach(array_slice($rows,0,20) as $row){
							$p=(string)$row['parent_object_id'];$c=(string)$row['child_object_id'];
							if(!preg_match('/^[1-9][0-9]{0,9}$/D',$p)||!preg_match('/^[1-9][0-9]{0,9}$/D',$c)){$blockers['relation_endpoint_unresolved']=true;continue;}
							$key=$rid.':'.$p.':'.$c;
							if(isset($seen[$key]))$blockers['duplicate_relation_edge']=true;
							$seen[$key]=true;$add('jetengine.relation',$key,'physical_relation_membership');
							if($endpoints){
								$other=$side==='parent'?$c:$p;
								$peerDecl=$rel->get_args(($side==='parent'?'child':'parent').'_object');
								if(!is_string($peerDecl)||!preg_match($typed?'/^(?:posts|terms|cct)::[a-z0-9_-]+$/D':'/^posts::[a-z0-9_-]+$/D',$peerDecl)){$blockers['endpoint_provider_unqualified']=true;continue;}
								$peer=self::native_endpoint($peerDecl,$other,$lease);
								if(!$peer){$blockers['endpoint_identity_unverified']=true;continue;}
								$add($peer['resource_type'],$peer['resource_id'],'physical_relation_endpoint');
							}

						}
					}
				}
			}else $blockers['native_relation_registry_unavailable']=true;
			if(is_wp_error($guard::observe_owned_transaction($lease)))return $hold;
			ksort($nodes,SORT_STRING);ksort($blockers,SORT_STRING);
			return ['state'=>'DIRECT_CANDIDATES_OBSERVED','root'=>$type.':'.$id,'members'=>array_values($nodes),
				'blockers'=>array_keys($blockers),'authorizing'=>false,'effect_closure_verified'=>false,'recursive'=>false]+($typed?['root_declaration'=>$decl]:[]);
		}catch(Throwable $e){return $hold;}
	}
	/** Observe already registered row-store objects. No lazy storage creation,
	 * schema setup, metadata callback invocation or record reads.
	 */
	private static function instance_targets( array $d, callable $add ): array {
		global $wp_filter;
		$seen = array(); $truncated = false; $errors = 0;
		if ( ($d['provider'] ?? '') !== 'jetengine' || ! function_exists( 'jet_engine' ) )
			return array( 'instances' => 0, 'truncated' => false, 'errors' => 0 );
		$bind = static function( $db, $expected, $role, $selector ) use ( $add, &$errors ) {
			if ( ! is_object( $db ) || get_class( $db ) !== $expected ) { ++$errors; return; }
			try {
				$m = new ReflectionMethod( $db, 'table' );
				if ( $m->getDeclaringClass()->getName() !== 'Jet_Engine_Base_DB' ) { ++$errors; return; }
				$add( $db->table(), $role, $selector );
			} catch ( Throwable $e ) { ++$errors; }
		};
		$accept = static function( $key ) use ( &$seen, &$truncated ) {
			if ( isset( $seen[$key] ) ) return false;
			if ( count( $seen ) >= 100 ) { $truncated = true; return false; }
			$seen[$key] = true; return true;
		};
		try {
			$kind = $d['family'] ?? '';
			if ( $kind === 'content_type' ) {
				$module = 'Jet_Engine\\Modules\\Custom_Content_Types\\Module';
				if ( class_exists( $module, false ) ) {
					$manager = $module::instance()->manager ?? null;
					if ( is_object( $manager ) && get_class( $manager ) === 'Jet_Engine\\Modules\\Custom_Content_Types\\Manager' )
						foreach ( $manager->get_content_types() as $slug => $instance ) {
							if ( ! is_object( $instance ) || get_class( $instance ) !== 'Jet_Engine\\Modules\\Custom_Content_Types\\Factory' ||
								! is_string( $slug ) || ! preg_match( '/^[a-z0-9_-]{1,100}$/D', $slug ) ) { ++$errors; continue; }
							if ( ! $accept( $slug ) ) continue;
							$bind( $instance->db, 'Jet_Engine\\Modules\\Custom_Content_Types\\DB', 'content_rows', array( 'instance' => $slug, 'definition_id' => (string) $instance->type_id ) );
						}
				}
			} elseif ( $kind === 'relation' ) {
				$manager = jet_engine()->relations ?? null;
				if ( is_object( $manager ) && get_class( $manager ) === 'Jet_Engine\\Relations\\Manager' )
					foreach ( $manager->get_active_relations() as $id => $instance ) {
						if ( ! is_object( $instance ) || get_class( $instance ) !== 'Jet_Engine\\Relations\\Relation' ||
							! ctype_digit( (string) $id ) || (string) $instance->get_id() !== (string) $id ) { ++$errors; continue; }
						if ( ! $accept( (string) $id ) ) continue;
						$selector = array( 'relation_id' => (string) $id );
						$bind( $instance->db, 'Jet_Engine\\Relations\\Storage\\DB', 'relation_edges', $selector );
						$bind( $instance->meta_db, 'Jet_Engine\\Relations\\Storage\\DB', 'relation_metadata', $selector );
					}
			} elseif ( $kind === 'post_type' || $kind === 'meta_box' ) {
				// A registered native metadata hook proves a storage object is
				// attached, but not that all fields or writes route through it.
				$visited = 0;
				foreach ( array( 'post', 'term', 'user' ) as $type ) {
					$hook = $wp_filter['update_'.$type.'_metadata'] ?? null;
					if ( ! is_object( $hook ) || ! is_a( $hook, 'WP_Hook' ) ) continue;
					foreach ( $hook->callbacks as $group ) foreach ( $group as $entry ) {
						if ( ++$visited > 500 ) { $truncated = true; break 3; }
						$cb = $entry['function'] ?? null;
						if ( ! $cb instanceof Closure ) continue;
						$instance = (new ReflectionFunction( $cb ))->getClosureThis();
						if ( ! is_object( $instance ) || get_class( $instance ) !== 'Jet_Engine\\CPT\\Custom_Tables\\Meta_Storage' ) continue;
						$slug = $instance->object_slug ?? null;
						if ( $instance->object_type !== $type || ! is_string( $slug ) || ! preg_match( '/^[a-z0-9_-]{1,100}$/D', $slug ) ) { ++$errors; continue; }
						if ( ($kind === 'post_type') !== ($type === 'post') ) continue;
						if ( ! $accept( (string) spl_object_id( $instance ) ) ) continue;
						$selector = array( 'object_type' => $type, 'object_slug' => $slug );
						if ( 'post' === $type ) $selector['binding_observation'] = self::native_post_meta_binding_observation($instance,$slug);
						$bind( $instance->db, 'Jet_Engine\\CPT\\Custom_Tables\\DB', 'custom_metadata_rows', $selector );
					}
				}
			}
		} catch ( Throwable $e ) { ++$errors; }
		return array( 'instances' => count( $seen ), 'truncated' => $truncated, 'errors' => $errors );
	}
	/** Normalize caller-observed effect events. Pure, no registration or
	 * execution. Observed statement attempts are not committed effects.
	 * Hook names are not evidence of successful external delivery.
	 */
	public static function summarize_effect_observation( array $events ): array {
		$tables=array(); $hooks=array(); $external=array(); $deferred=array(); $invalid=0;
		$truncated=count($events)>4096;
		foreach(array_slice($events,0,4096) as $event){
			if(!is_array($event)||count($event)!==2||!is_string($event['kind']??null)||!is_string($event['name']??null)){++$invalid;continue;}
			$kind=$event['kind'];$name=$event['name'];
			if($kind==='table'&&preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$name))$tables[$name]=($tables[$name]??0)+1;
			elseif($kind==='hook'&&preg_match('/^[a-zA-Z0-9_\/-]{1,120}$/D',$name))$hooks[$name]=($hooks[$name]??0)+1;
			elseif($kind==='external'&&in_array($name,array('mail_attempt','http_attempt'),true))$external[$name]=($external[$name]??0)+1;
			elseif($kind==='deferred'&&in_array($name,array(
				'as_stored','as_before_execute','as_begin_execute','as_after_execute','as_failed_execution','as_execution_ignored','as_canceled',
				'cron_schedule_filter','cron_unschedule_filter','cron_callback_entered','cron_callback_returned'),true))
				$deferred[$name]=($deferred[$name]??0)+1;
			else ++$invalid;
		}
		foreach(array(&$tables,&$hooks,&$external,&$deferred) as &$group)ksort($group,SORT_STRING);unset($group);
		$out=array('contract'=>'mad4b.resource-effect-observation.v1','basis'=>'caller_observed_attempts',
			'tables'=>$tables,'hooks'=>$hooks,'external_attempts'=>$external,'deferred_signals'=>$deferred,'deferred_completion_verified'=>false,'invalid_events'=>$invalid,
			'truncated'=>$truncated,'committed_effects_verified'=>false,'effect_closure_verified'=>false,'authorizing'=>false);
		$out['observation_sha256']=self::digest($out);
		return $out;
	}
	/** Internal administrator readback of an exact native DB-backed action.
	 * Do not invoke HybridStore fetch (which can migrate), claim, or execute.
	 * A physical row observation is not a proof of callback/business effects.
	 */
	public static function observe_deferred_action(int $id, ?string $expected=null):array {
		global $wpdb;
		$out=array('contract'=>'mad4b.deferred-action-physical-observation.v1','state'=>'READBACK_UNAVAILABLE',
			'authorizing'=>false,'effect_verified'=>false,'retry_authorized'=>false);
		if(!current_user_can('manage_options')||$id<1||
			($expected!==null&&!preg_match('/^[a-f0-9]{64}$/D',$expected))||
			!class_exists('ActionScheduler',false)||!ActionScheduler::is_initialized())return $out;
		$table=$wpdb->actionscheduler_actions??null;
		if(!is_string($table)||$table!==$wpdb->prefix.'actionscheduler_actions'||!preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$table))return $out;
		$connection=static function()use($wpdb){
			$r=$wpdb->get_row('SELECT CONNECTION_ID() AS cid, @@in_transaction AS tx, @@autocommit AS ac',ARRAY_A);
			return is_array($r)&&!$wpdb->last_error&&(string)$r['tx']==='0'&&(string)$r['ac']==='1'?(string)$r['cid']:null;
		};
		$cid=$connection();if($cid===null)return $out;
		$rows=$wpdb->get_results($wpdb->prepare(
			"SELECT action_id,hook,status,scheduled_date_gmt,group_id,args,extended_args,attempts,claim_id FROM {$table} WHERE action_id=%d LIMIT 2",$id),ARRAY_A);
		if($wpdb->last_error||!is_array($rows)||count($rows)>1||$connection()!==$cid)return $out;
		if(!$rows){$out['state']='PHYSICAL_ROW_NOT_OBSERVED';return $out;}
		$row=$rows[0];
		if((string)$row['action_id']!==(string)$id||!in_array($row['status'],array('pending','in-progress','complete','failed','canceled'),true))return $out;
		$identity=self::digest(array('contract'=>'mad4b.deferred-action-row-identity.v1','site'=>home_url('/'),'blog_id'=>get_current_blog_id(),
			'table'=>$table,'action_id'=>(string)$id,'hook'=>$row['hook'],'group_id'=>(string)$row['group_id'],
			'scheduled_date_gmt'=>$row['scheduled_date_gmt'],'args'=>$row['args'],'extended_args'=>$row['extended_args']));
		if($expected!==null&&!hash_equals($expected,$identity)){$out['state']='IDENTITY_MISMATCH';return $out;}
		$out['state']='PHYSICAL_ROW_OBSERVED';$out['job_identity_sha256']=$identity;
		$out['scheduler_status']=$row['status'];$out['identity_matches_expected']=$expected!==null;
		$out['attempts']=(int)$row['attempts'];$out['claimed']=(string)$row['claim_id']!=='0';
		$out['observation_sha256']=self::digest($out);
		return $out;
	}
	/** Observe the provider selection filter without constructing arbitrary
	 * stores. The result is a selection candidate, not an execution receipt.
	 */
	private static function commerce_selection( array $d, callable $add ): array {
		global $wpdb;
		$out = array( 'state'=>'RUNTIME_NOT_OBSERVED', 'selected'=>array(),
			'selection_instantiated'=>false, 'effect_closure_verified'=>false, 'authorizing'=>false );
		if ( ($d['provider']??'') !== 'woocommerce' || ($d['family']??'') !== 'commerce_data_store' ||
			! function_exists( 'wc_get_container' ) || ! function_exists( 'did_action' ) || ! did_action( 'woocommerce_init' ) ) return $out;
		$entries = $d['native_action_store_entries'] ?? array();
		$hpos = 'Automattic\\WooCommerce\\Internal\\DataStores\\Orders\\OrdersTableDataStore';
		foreach ( array( 'product', 'order' ) as $id ) {
			if ( ! isset( $entries[$id] ) ) continue;
			try {
				$store = apply_filters( 'woocommerce_'.$id.'_data_store', $entries[$id] );
				$class = is_object( $store ) ? get_class( $store ) : $store;
				if ( ! is_string( $class ) || ! preg_match( '/^[a-zA-Z_][a-zA-Z0-9_\\\\]{0,199}$/D', $class ) ) continue;
				$mode = 'UNMAPPED_STORE';
				if ( $id === 'product' && $class === 'WC_Product_Data_Store_CPT' ) {
					$mode = 'PRODUCT_CPT';
					$add( $wpdb->posts ?? null, 'product_primary', array( 'store'=>$id ) );
					$add( $wpdb->postmeta ?? null, 'product_metadata', array( 'store'=>$id ) );
				} elseif ( $id === 'order' && $class === 'WC_Order_Data_Store_CPT' ) {
					$mode = 'ORDER_CPT';
					$add( $wpdb->posts ?? null, 'order_primary', array( 'store'=>$id ) );
					$add( $wpdb->postmeta ?? null, 'order_metadata', array( 'store'=>$id ) );
				} elseif ( $id === 'order' && is_object( $store ) && $class === $hpos ) {
					$mode = 'ORDER_HPOS';
					foreach ( $store->get_all_table_names() as $table ) $add( $table, 'order_hpos_table', array( 'store'=>$id ) );
				}
				$out['selected'][] = array( 'id'=>$id, 'class'=>$class, 'mode'=>$mode,
					'returned_object'=>is_object($store), 'physical_effects_verified'=>false );
			} catch ( Throwable $e ) {
				$out['selected'][] = array( 'id'=>$id, 'mode'=>'SELECTION_UNAVAILABLE', 'physical_effects_verified'=>false );
			}
		}
		$out['state'] = $out['selected'] ? 'NATIVE_SELECTION_FILTER_OBSERVED' : 'RUNTIME_NOT_OBSERVED';
		return $out;
	}
	/** Map only known native storage interfaces; never accept a request
	 * supplied SQL identifier, execute a mutation, or read option values.
	 * Physical existence/engine is not proof of mutation effect closure.
	 */
	private static function physical_storage_observation( array $d, array &$memo ): array {
		global $wpdb;
		$targets = array();
		$owner = $d['native_mutation_owner'] ?? null;
		$add = static function( $table, $role, $selector = null ) use ( &$targets, $wpdb ) {
			if ( ! is_string( $table ) || ! is_object( $wpdb ) || ! is_string( $wpdb->prefix ?? null ) ||
				$wpdb->prefix === '' || ! str_starts_with( $table, $wpdb->prefix ) ||
				! preg_match( '/^[A-Za-z0-9_]{1,64}$/D', $table ) ) return;
			$targets[] = array( 'table' => substr( $table, strlen( $wpdb->prefix ) ), 'role' => $role, 'selector' => $selector, '_native_table' => $table );
		};
		if ( is_object( $wpdb ) ) {
			if ( ( $d['storage'] ?? '' ) === 'wordpress_post_and_meta' ) {
				$add( $wpdb->posts ?? null, 'post_definition' );
				$add( $wpdb->postmeta ?? null, 'metadata' );
			}
			if ( ( $d['provider'] ?? '' ) === 'jetengine' && is_object( $owner ) &&
				is_a( $owner, 'Jet_Engine_Base_Data', false ) ) {
				// Public native data properties; only the known native DB
				// table-name resolver is called, not an extension callback.
				$props = get_object_vars( $owner );
				$db = $props['db'] ?? null;
				$key = $props['table'] ?? null;
				if ( is_object( $db ) && get_class( $db ) === 'Jet_Engine_DB' && is_string( $key ) &&
					preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $key ) ) {
					$selector = array();
					foreach ( (array) ( $props['query_args'] ?? array() ) as $k => $v )
						if ( $k === 'status' && is_string( $v ) && preg_match( '/^[a-z0-9_-]{1,64}$/D', $v ) ) $selector[$k] = $v;
					$add( $db->tables( $key, 'name' ), 'native_definition', $selector );
				}
				foreach ( array( 'option_name', 'replaced_option_name' ) as $prop ) {
					$key = $props[$prop] ?? null;
					if ( is_string( $key ) && preg_match( '/^jet_engine_[a-z0-9_]{1,100}$/D', $key ) )
						$add( $wpdb->options ?? null, $prop === 'option_name' ? 'declared_option' : 'migration_marker', array( 'option_name' => $key ) );
				}
			}
		}
		$instances = self::instance_targets( $d, $add );
		$commerce = self::commerce_selection( $d, $add );
		foreach ( $targets as &$t ) {
			$table = $t['_native_table']; unset( $t['_native_table'] );
			if ( ! array_key_exists( $table, $memo ) ) {
				$row = null;
				if ( count( $memo ) < 64 && is_callable( array( $wpdb, 'get_row' ) ) && is_callable( array( $wpdb, 'prepare' ) ) ) {
					$row = $wpdb->get_row( $wpdb->prepare(
						'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY %s', $table ), ARRAY_A );
				}
				$memo[$table] = is_array( $row ) && ! $wpdb->last_error && ( $row['TABLE_NAME'] ?? null ) === $table ?
					array( 'state' => 'TABLE_OBSERVED', 'engine' => strtolower( (string) ( $row['ENGINE'] ?? '' ) ) ) :
					array( 'state' => 'TABLE_UNCONFIRMED', 'engine' => null );
			}
			$t += $memo[$table];
		} unset( $t );
		$out = array( 'contract' => 'mad4b.resource-physical-storage-observation.v1',
			'state' => $targets ? 'DECLARED_STORAGE_TARGETS_OBSERVED' : 'NO_STORAGE_TARGET_OBSERVED',
			'targets' => $targets, 'instance_observation' => $instances, 'commerce_selection' => $commerce, 'physical_target_count' => count( array_filter( $targets, static fn( $t ) => $t['state'] === 'TABLE_OBSERVED' ) ),
			'mutation_effects_verified' => false, 'storage_closure_verified' => false, 'authorizing' => false );
		$out['observation_sha256'] = self::digest( $out );
		return $out;
	}
	/** Registration evidence only. Do not instantiate Woo stores, clone
	 * form actions or invoke their handlers. No form settings or order data.
	 */
	private static function action_store_observation( array $d ): array {
		$rows = array(); $errors = 0; $truncated = false;
		$kind = $d['family'] ?? '';
		$entries = $d['native_action_store_entries'] ?? array();
		if ( ! is_array( $entries ) ) { $entries = array(); ++$errors; }
		foreach ( $entries as $id => $entry ) {
			if ( count( $rows ) >= 100 ) { $truncated = true; break; }
			if ( ! is_string( $id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $id ) ) { ++$errors; continue; }
			$class = is_object( $entry ) ? get_class( $entry ) : $entry;
			if ( ! is_string( $class ) || ! preg_match( '/^[a-zA-Z_][a-zA-Z0-9_\\\\]{0,199}$/D', $class ) ) { ++$errors; continue; }
			$row = array( 'id' => $id, 'class' => $class, 'loaded' => class_exists( $class, false ),
				'source_sha256' => null, 'entrypoints' => array(), 'effect_hints' => array(),
				'effect_closure_verified' => false, 'authorizing' => false );
			if ( $row['loaded'] ) {
				try {
					$r = new ReflectionClass( $class ); $file = $r->getFileName();
					if ( is_string( $file ) && is_file( $file ) && filesize( $file ) <= 4194304 ) $row['source_sha256'] = hash_file( 'sha256', $file );
					foreach ( $kind === 'form_action' ? array( 'do_action' ) : array( 'create', 'update', 'delete', 'read' ) as $method ) {
						if ( ! $r->hasMethod( $method ) ) continue;
						$m = $r->getMethod( $method );
						if ( ! $m->isPublic() || $m->isAbstract() ) continue;
						$row['entrypoints'][] = $m->getDeclaringClass()->getName().'::'.$method;
					}
				} catch ( Throwable $e ) { ++$errors; }
			}
			// Semantic hints from registered names only; never use for admission.
			$label = strtolower( $id );
			if ( preg_match( '/(?:email|mail|webhook|notification|subscribe|mailchimp)/', $label ) ) $row['effect_hints'][] = 'possible_external_delivery';
			if ( preg_match( '/(?:payment|gateway|refund|order|checkout)/', $label ) ) $row['effect_hints'][] = 'possible_commercial_effect';
			if ( preg_match( '/(?:insert|update|delete|register|record|product|customer|post|relation)/', $label ) ) $row['effect_hints'][] = 'possible_resource_mutation';
			$row['effect_hints'][] = 'unverified_transitive_effects';
			$rows[$id] = $row;
		}
		ksort( $rows, SORT_STRING );
		$out = array( 'contract' => 'mad4b.resource-action-store-observation.v1',
			'state' => $rows ? 'REGISTRATION_CANDIDATES_OBSERVED' : 'NO_REGISTRATION_CANDIDATE_OBSERVED',
			'basis' => $d['native_action_store_basis'] ?? 'none', 'entries' => array_values( $rows ),
			'count' => count( $rows ), 'errors' => $errors, 'truncated' => $truncated,
			'selected_runtime_store_verified' => false, 'mutation_effects_verified' => false, 'authorizing' => false );
		$out['observation_sha256'] = self::digest( $out );
		return $out;
	}
	private static function action_store_declarations(): array {
		$list = array();
		if ( function_exists( 'jet_form_builder' ) ) {
			try {
				$manager = jet_form_builder()->actions ?? null;
				if ( is_object( $manager ) && get_class( $manager ) === 'Jet_Form_Builder\\Actions\\Manager' ) {
					$entries = $manager->get_actions();
					if ( is_array( $entries ) ) {
						$d = self::declaration( 'form_action', 'jetformbuilder', 'runtime_action_registry', static function() { return array(); }, array(), 'registration_only' );
						$d['native_action_store_entries'] = $entries;
						$d['native_action_store_basis'] = 'registered_action_objects';
						$list[] = $d;
					}
				}
			} catch ( Throwable $e ) { /* no unsupported fallback */ }
		}
		if ( class_exists( 'WC_Data_Store', false ) ) {
			try {
				$r = new ReflectionClass( 'WC_Data_Store' );
				$defaults = $r->getDefaultProperties()['stores'] ?? null;
				if ( is_array( $defaults ) ) {
					// Original Woo registration filter, not the per-object resolver
					// (which may instantiate stores or load container services).
					$entries = apply_filters( 'woocommerce_data_stores', $defaults );
					if ( is_array( $entries ) ) {
						$d = self::declaration( 'commerce_data_store', 'woocommerce', 'runtime_data_store_registry', static function() { return array(); }, array(), 'registration_only' );
						$d['native_action_store_entries'] = $entries;
						$d['native_action_store_basis'] = 'filtered_store_declarations';
						$list[] = $d;
					}
				}
			} catch ( Throwable $e ) { /* no unsupported fallback */ }
		}
		return $list;
	}
	private static function declaration( $family, $provider, $storage, $reader, array $types = array(), $coverage = 'definition_digest', $owner = null ) {
		return array( 'family' => $family, 'provider' => $provider, 'storage' => $storage, 'reader' => $reader, 'registered_types' => array_values( $types ), 'coverage' => $coverage, 'native_mutation_owner' => $owner );
	}
	private static function declarations() {
		$list = array();
		if ( function_exists( 'jet_engine' ) ) {
			$j = jet_engine();
			foreach ( array( 'post_type'=>'cpt', 'taxonomy'=>'taxonomies', 'meta_box'=>'meta_boxes', 'options_page'=>'options_pages', 'relation'=>'relations', 'glossary'=>'glossaries' ) as $kind => $property ) {
				$data = $j->$property->data ?? null;
				if ( is_object( $data ) && is_callable( array( $data, 'get_raw' ) ) ) $list[] = self::declaration( $kind, 'jetengine', 'meta_box' === $kind ? 'shared_option' : 'native_definition_table', static function() use ( $data ) { return self::native_rows( $data ); }, array(), 'definition_digest', $data );
			}
			$cct = 'Jet_Engine\\Modules\\Custom_Content_Types\\Module';
			if ( class_exists( $cct, false ) && isset( $cct::instance()->manager->data ) ) {
				$data = $cct::instance()->manager->data;
				$list[] = self::declaration( 'content_type', 'jetengine', 'native_definition_table_and_columns', static function() use ( $data ) { return self::native_rows( $data ); }, array(), 'definition_digest', $data );
			}
			$q = 'Jet_Engine\\Query_Builder\\Manager';
			if ( class_exists( $q, false ) && isset( $q::instance()->data, $q::instance()->editor ) ) {
				$query = $q::instance();
				$list[] = self::declaration( 'query', 'jetengine', 'native_definition_table', static function() use ( $query ) { return self::native_rows( $query->data ); }, array_keys( $query->editor->get_types() ), 'definition_digest', $query->data );
			}
			$stores = 'Jet_Engine\\Modules\\Data_Stores\\Module';
			if ( class_exists( $stores, false ) && isset( $stores::instance()->data ) ) {
				$data = $stores::instance()->data;
				$list[] = self::declaration( 'data_store', 'jetengine', 'native_definition_table', static function() use ( $data ) { return self::native_rows( $data ); }, array(), 'definition_digest', $data );
			}
			if ( isset( $j->listings->post_type ) ) {
				$post_type = $j->listings->post_type->slug();
				$list[] = self::declaration( 'listing', 'jetengine', 'wordpress_post_and_meta', static function() use ( $post_type ) { return self::posts( $post_type, 'listing' ); } );
				if ( isset( $j->listings->components->registry ) ) $list[] = self::declaration( 'component', 'jetengine', 'wordpress_post_and_meta', static function() use ( $post_type ) { return self::posts( $post_type, 'component' ); } );
			}
			if ( isset( $j->misc_settings ) ) $list[] = self::declaration( 'jetengine_setting', 'jetengine', 'native_misc_settings', static function() use ( $j ) { return self::setting_rows( $j->misc_settings->get_settings() ); }, array(), 'keys_and_types_only' );
			if ( isset( $j->modules ) ) $list[] = self::declaration( 'jetengine_module', 'jetengine', 'native_active_modules', static function() use ( $j ) {
				$out = array(); $active = array();
				foreach ( $j->modules->get_active_modules() as $key => $value ) {
					$id = is_int( $key ) ? $value : $key;
					if ( is_string( $id ) ) $active[$id] = is_int( $key ) || filter_var( $value, FILTER_VALIDATE_BOOLEAN );
				}
				foreach ( $j->modules->get_all_modules_for_js() as $module ) {
					$id = $module['value']; $enabled = $active[$id] ?? false;
					$out[] = array( 'id' => $id, 'slug' => $id, 'name' => $module['label'], 'subtype' => 'module', 'status' => $enabled ? 'active' : 'inactive', 'definition_sha256' => self::digest( array( $id, $enabled ) ) );
					unset( $active[$id] );
				}
				foreach ( $active as $id => $enabled ) $out[] = array( 'id' => $id, 'slug' => $id, 'name' => $id, 'subtype' => 'unresolved_module', 'status' => $enabled ? 'active' : 'inactive', 'definition_sha256' => self::digest( array( $id, $enabled ) ) );
				return $out;
			} );
		}
		if ( function_exists( 'jet_smart_filters' ) ) {
			$f = jet_smart_filters();
			if ( isset( $f->post_type, $f->filter_types, $f->providers ) ) {
				$post_type = $f->post_type->slug();
				$d = self::declaration( 'smart_filter', 'jetsmartfilters', 'wordpress_post_and_meta', static function() use ( $post_type ) { return self::posts( $post_type ); }, array_keys( $f->filter_types->get_filter_types() ) );
				$d['registered_providers'] = array_keys( $f->providers->get_providers() );
				$list[] = $d;
			}
		}
		if ( class_exists( 'Elementor\\Plugin', false ) && post_type_exists( 'elementor_library' ) ) {
			$list[] = self::declaration( 'elementor_template', 'elementor', 'wordpress_post_and_meta', static function() { return self::posts( 'elementor_library' ); } );
		}
		return apply_filters( 'mad4b_scp_resource_family_declarations', array_merge( $list, self::action_store_declarations() ) );
	}
	private static function observe() {
		$families = array(); $conflicts = array(); $invalid = 0;
		foreach ( (array) self::declarations() as $d ) {
			if ( ! is_array( $d ) || ! is_string( $d['family'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $d['family'] ) || ! is_string( $d['provider'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $d['provider'] ) || ! is_string( $d['storage'] ?? null ) || ! is_callable( $d['reader'] ?? null ) ) { ++$invalid; continue; }
			$id = $d['family'];
			if ( isset( $families[$id] ) || isset( $conflicts[$id] ) ) { unset( $families[$id] ); $conflicts[$id] = true; continue; }
			$families[$id] = $d;
		}
		ksort( $families, SORT_STRING );
		return array( 'families' => $families, 'conflicts' => array_keys( $conflicts ), 'invalid' => $invalid );
	}
	public static function discover() {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'resource_access_denied', 'Administrator permission required.' );
		$o = self::observe(); $items = array(); $physical_memo = array();
		foreach ( $o['families'] as $id => $d ) {
			$mutation = self::mutation_observation( $d );
			$physical = self::physical_storage_observation( $d, $physical_memo );
			$actions = isset( $d['native_action_store_entries'] ) ? self::action_store_observation( $d ) : null;
			$d = array_intersect_key( $d, array_flip( array( 'family', 'provider', 'storage', 'registered_types', 'registered_providers', 'coverage' ) ) );
			$d['mutation_discovery'] = $mutation;
			$d['physical_storage_observation'] = $physical;
			if ( $actions !== null ) $d['action_store_observation'] = $actions;
			$d['write_qualified'] = false;
			$items[] = $d;
		}
		return array( 'contract' => 'mad4b.resource-registry.v1', 'families' => $items, 'conflicts' => $o['conflicts'], 'invalid_declarations' => $o['invalid'], 'registry_sha256' => self::digest( $items ), 'authorizing' => false );
	}
	public static function inventory( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'resource_access_denied', 'Administrator permission required.' );
		$o = self::observe(); $id = $input['family'] ?? '';
		if ( ! is_string( $id ) || ! isset( $o['families'][$id] ) ) return new WP_Error( 'resource_family_unavailable', 'Native resource family unavailable or ambiguous.' );
		try {
			$d = $o['families'][$id];
			if ( isset( $d['native_action_store_entries'] ) ) {
				$obs = self::action_store_observation( $d );
				if ( $obs['truncated'] || $obs['errors'] ) return new WP_Error( 'resource_registration_inventory_incomplete', 'Registration observation is incomplete.' );
				$rows = array_map( static fn( $r ) => array( 'id'=>$r['id'], 'slug'=>$r['id'], 'name'=>$r['id'], 'subtype'=>$r['class'], 'definition_sha256'=>$r['source_sha256'] ), $obs['entries'] );
			} else $rows = call_user_func( $d['reader'] );
		}
		catch ( Throwable $e ) { return new WP_Error( 'resource_reader_failed', 'Native resource inventory failed.' ); }
		if ( ! is_array( $rows ) ) return new WP_Error( 'resource_inventory_invalid', 'Provider did not return an inventory.' );
		$unique = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) || ! is_string( $r['id'] ?? null ) || $r['id'] === '' || isset( $unique[$r['id']] ) ) return new WP_Error( 'resource_identity_conflict', 'Missing or duplicate native resource identity.' );
			// Only the public inventory contract may leave the reader.
			$unique[$r['id']] = array_intersect_key( $r, array_flip( array( 'id', 'slug', 'name', 'subtype', 'status', 'definition_sha256' ) ) );
		}
		ksort( $unique, SORT_STRING ); $rows = array_values( $unique );
		$sha = self::digest( $rows );
		$offset = $input['offset'] ?? 0; $limit = $input['limit'] ?? 50;
		if ( ! is_int( $offset ) || $offset < 0 || ! is_int( $limit ) || $limit < 1 || $limit > 200 ) return new WP_Error( 'resource_page_invalid', 'Invalid inventory page.' );
		if ( $offset > 0 && ( ! is_string( $input['snapshot_sha256'] ?? null ) || ! hash_equals( $sha, $input['snapshot_sha256'] ) ) ) return new WP_Error( 'resource_snapshot_stale', 'Refresh inventory after a resource changed.' );
		$page = array_slice( $rows, $offset, $limit );
		return array( 'family' => $id, 'total' => count( $rows ), 'items' => $page, 'snapshot_sha256' => $sha, 'next_offset' => $offset + count( $page ) < count( $rows ) ? $offset + count( $page ) : null, 'write_qualified' => false );
	}
}
