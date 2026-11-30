<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Read-only dependency and certification impact projection.
 *
 * Combines WordPress RequiresPlugins edges with governed provider and add-on
 * certification state. It never mutates plugins or recertifies providers.
 */
final class MAD4B_SCP_Dependency_Impact_Graph {
	const CONTRACT = 'mad4b.dependency-impact-graph.v1';

	public static function boot() {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_ability' ), 33 );
	}

	public static function register_ability() {
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/dependency-impact' ) ) ) return;
		wp_register_ability( 'mad4b/dependency-impact', array(
			'label' => 'Inspect Plugin Dependency Impact',
			'description' => 'Read-only graph of WordPress plugin dependents and governed certification impact for a target plugin/provider.',
			'category' => 'mad4b-read',
			'execute_callback' => array( __CLASS__, 'inspect' ),
			'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
			'input_schema' => array(
				'type' => 'object',
				'properties' => array(
					'plugin' => array( 'type' => 'string', 'maxLength' => 191 ),
					'provider_id' => array( 'type' => 'string', 'maxLength' => 64 ),
					'include_runtime_declarations' => array( 'type' => 'boolean' ),
				),
				'additionalProperties' => false,
			),
			'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
			'meta' => array(
				'public' => false,
				'show_in_rest' => false,
				'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ),
				'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
			),
		) );
	}

	private static function normalize_plugin( $plugin ) {
		$plugin = ltrim( wp_normalize_path( sanitize_text_field( (string) $plugin ) ), '/' );
		return false !== strpos( $plugin, '..' ) ? '' : $plugin;
	}

	private static function slug( $plugin ) {
		$plugin = self::normalize_plugin( $plugin );
		$dir = dirname( $plugin );
		return sanitize_key( '.' !== $dir && '' !== $dir ? basename( $dir ) : basename( $plugin, '.php' ) );
	}

	private static function infer_provider_id( $plugin ) {
		$plugin = self::normalize_plugin( $plugin );
		if ( '' === $plugin ) return '';
		$path = defined( 'MAD4B_SCP_DIR' ) ? MAD4B_SCP_DIR . 'config/certified-providers.json' : '';
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) || is_link( $path ) ) return '';
		$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$providers = is_array( $data ) && isset( $data['providers'] ) && is_array( $data['providers'] ) ? $data['providers'] : array();
		foreach ( $providers as $provider_id => $row ) {
			if ( ! is_array( $row ) || empty( $row['plugin_file'] ) ) continue;
			if ( $plugin === self::normalize_plugin( (string) $row['plugin_file'] ) ) return sanitize_key( (string) $provider_id );
		}
		return '';
	}

    /** Extra inventory only; keep the existing approval impact projection
     * unchanged for callers which do not explicitly request it. */
    private static function runtime_observation($plugin,$provider,array $plugins):array {
        $out=['contract'=>'mad4b.runtime-dependency-observation.v1',
            'plugin_selector'=>$plugin,'provider_selector'=>$provider,
            'plugin_header_dependents'=>[],'ambiguous_dependency_slugs'=>[],
            'provider_ids'=>[],'adapter_declarations'=>[],'provider_manifests'=>[],
            'adapter_state'=>'UNAVAILABLE','manifest_state'=>'UNAVAILABLE',
            'artifact_mapping_state'=>'UNAVAILABLE','complete_dependency_graph'=>false,
            'execution_authorized'=>false,'authorizing'=>false];
        $index=[];$reverse=[];
        foreach($plugins as $file=>$headers){
            if(!is_string($file)||!is_array($headers)||!preg_match('#^(?:[A-Za-z0-9_.-]+/)?[A-Za-z0-9_.-]+\.php$#D',$file))continue;
            $slug=self::slug($file);if($slug==='')continue;
            $index[$slug][]=$file;
            $raw=$headers['RequiresPlugins']??'';
            if(!is_string($raw))continue;
            foreach(array_unique(array_map('trim',explode(',',$raw))) as $dep){
                if(!preg_match('/^[a-z0-9][a-z0-9-]*$/D',$dep))continue;
                $reverse[$dep][$file]=$slug;
            }
        }
        // A missing provider may still have installed consumers. Traverse
        // reverse header edges once per slug; cycles cannot replay a node.
        if($plugin!==''){
            $root=self::slug($plugin);$queue=[[$root,0]];$seen=[$root=>true];$rows=[];$ambiguous=[];
            for($i=0;$i<count($queue);$i++){
                [$slug,$depth]=$queue[$i];
                if(count($index[$slug]??[])>1){$ambiguous[$slug]=true;continue;}
                foreach($reverse[$slug]??[] as $file=>$child){
                    if($file===$plugin)continue;
                    if(!isset($rows[$file]))$rows[$file]=['plugin_file'=>$file,'distance'=>$depth+1,'required_slug'=>$slug,
                        'active'=>function_exists('is_plugin_active')?true===is_plugin_active($file):null,
                        'network_active'=>function_exists('is_plugin_active_for_network')?true===is_plugin_active_for_network($file):null];
                    if(!isset($seen[$child])){$seen[$child]=true;$queue[]=[$child,$depth+1];}
                }
            }
            ksort($rows,SORT_STRING);ksort($ambiguous,SORT_STRING);
            $out['plugin_header_dependents']=array_values($rows);
            $out['ambiguous_dependency_slugs']=array_keys($ambiguous);
        }
        // A provider key is not a plugin slug. Only exact artifact mappings
        // from the original compatibility catalog can connect the identities.
        $ids=[];if($provider!=='')$ids[$provider]=true;
        $path=defined('MAD4B_SCP_DIR')?MAD4B_SCP_DIR.'config/provider-capability-contracts.json':'';
        if($path!==''&&is_file($path)&&!is_link($path)&&is_readable($path)){
            $catalog=json_decode((string)file_get_contents($path),true);
            if(is_array($catalog)&&($catalog['contract']??null)==='mad4b.provider-capability-contracts.v1'
                &&is_array($catalog['providers']??null)){
                $out['artifact_mapping_state']='OBSERVED';
                foreach($catalog['providers'] as $id=>$row){
                    if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$id)||!is_array($row))continue;
                    if($plugin!==''&&in_array($plugin,(array)($row['artifact_plugin_files']??[]),true))$ids[$id]=true;
                }
            }
        }
        ksort($ids,SORT_STRING);$out['provider_ids']=array_keys($ids);
        if(!$ids)return $out;
        if(class_exists('MAD4B_SCP_Provider_Compatibility_Certification',false)){
            try{
                $graph=MAD4B_SCP_Provider_Compatibility_Certification::runtime_candidate_graph();
                if(is_array($graph)&&($graph['contract']??null)==='mad4b.provider-runtime-candidate-graph.v1'
                    &&($graph['authorizing']??null)===false&&is_array($graph['candidates']??null)){
                    $out['adapter_state']='OBSERVED_DECLARATIONS';$rows=[];
                    foreach($graph['candidates'] as $row){
                        if(!is_array($row)||($row['authorizing']??null)!==false||
                            !is_string($row['provider_key']??null)||!is_string($row['adapter_id']??null)||!is_string($row['ability']??null)){
                            $out['adapter_state']='PARTIAL_OR_REJECTED';continue;
                        }
                        $matched=isset($ids[$row['provider_key']]);
                        foreach((array)($row['policy_matches']??[]) as $match)
                            if(is_array($match)&&is_string($match['provider_id']??null)&&isset($ids[$match['provider_id']]))$matched=true;
                        if(!$matched)continue;
                        $key=$row['adapter_id'].'|'.$row['provider_key'].'|'.$row['ability'];
                        $rows[$key]=['adapter_id'=>$row['adapter_id'],'provider_key'=>$row['provider_key'],'ability'=>$row['ability'],
                            'registered_now'=>function_exists('wp_has_ability')?true===wp_has_ability($row['ability']):null,'authorizing'=>false];
                    }
                    ksort($rows,SORT_STRING);$out['adapter_declarations']=array_values($rows);
                }
            }catch(Throwable $e){$out['adapter_state']='UNAVAILABLE';}
        }
        if(class_exists('MAD4B_SCP_Dynamic_Provider_Contract',false)){
            try{
                $m=MAD4B_SCP_Dynamic_Provider_Contract::observe();
                if(is_array($m)&&($m['authorizing']??null)===false&&is_array($m['manifests']??null)){
                    $out['manifest_state']=$m['state']??'UNAVAILABLE';$rows=[];
                    foreach($m['manifests'] as $row){
                        if(!is_array($row)||($row['manifest_presence_authorizes']??null)!==false||
                            !is_string($row['provider_id']??null)||!is_string($row['existing_registry_identity']??null))continue;
                        if(!isset($ids[$row['provider_id']])&&!isset($ids[$row['existing_registry_identity']]))continue;
                        $rows[$row['provider_id']]=['provider_id'=>$row['provider_id'],'existing_registry_identity'=>$row['existing_registry_identity'],
                            'implementation_version'=>$row['implementation_version']??'','supports'=>$row['supports']??[],'authorizing'=>false];
                    }
                    ksort($rows,SORT_STRING);$out['provider_manifests']=array_values($rows);
                }
            }catch(Throwable $e){$out['manifest_state']='UNAVAILABLE';}
        }
        return $out;
    }

	public static function inspect( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$plugin = self::normalize_plugin( isset( $input['plugin'] ) ? $input['plugin'] : '' );
		$provider_id = sanitize_key( isset( $input['provider_id'] ) ? (string) $input['provider_id'] : '' );
		$provider_inferred = false;
		if ( '' === $provider_id && '' !== $plugin ) {
			$provider_id = self::infer_provider_id( $plugin );
			$provider_inferred = '' !== $provider_id;
		}
		if ( ! function_exists( 'get_plugins' ) ) require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = get_plugins();
		$dependents = array();
		$requires = array();
		if ( '' !== $plugin && isset( $plugins[ $plugin ] ) ) {
			$headers = is_array( $plugins[ $plugin ] ) ? $plugins[ $plugin ] : array();
			$raw = isset( $headers['RequiresPlugins'] ) ? (string) $headers['RequiresPlugins'] : '';
			$requires = array_values( array_unique( array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', $raw ) ) ) ) ) );
			$target_slug = self::slug( $plugin );
			foreach ( $plugins as $file => $candidate_headers ) {
				if ( $file === $plugin ) continue;
				$raw_candidate = is_array( $candidate_headers ) && isset( $candidate_headers['RequiresPlugins'] ) ? (string) $candidate_headers['RequiresPlugins'] : '';
				$deps = array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', $raw_candidate ) ) ) );
				if ( in_array( $target_slug, $deps, true ) ) $dependents[] = array(
					'plugin' => $file,
					'name' => isset( $candidate_headers['Name'] ) ? sanitize_text_field( (string) $candidate_headers['Name'] ) : $file,
					'active' => function_exists( 'is_plugin_active' ) ? (bool) is_plugin_active( $file ) : null,
				);
			}
		}

		$provider_status = array();
		if ( '' !== $provider_id && class_exists( 'MAD4B_SCP_Provider_Contracts' ) ) {
			$provider_status = MAD4B_SCP_Provider_Contracts::runtime_status( $provider_id );
			if ( ! is_array( $provider_status ) ) $provider_status = array();
		}
		$addon_status = class_exists( 'MAD4B_SCP_Addon_Registry' ) ? MAD4B_SCP_Addon_Registry::status() : array();
		$affected_addons = array();
		foreach ( isset( $addon_status['addons'] ) && is_array( $addon_status['addons'] ) ? $addon_status['addons'] : array() as $row ) {
			if ( ! is_array( $row ) ) continue;
			$row_provider = isset( $row['pair']['provider_id'] ) ? sanitize_key( (string) $row['pair']['provider_id'] ) : '';
			if ( '' !== $provider_id && $row_provider === $provider_id ) $affected_addons[] = array(
				'addon_id' => isset( $row['addon_id'] ) ? (string) $row['addon_id'] : '',
				'state' => isset( $row['state'] ) ? (string) $row['state'] : '',
				'certified' => ! empty( $row['certified'] ),
				'pair_fingerprint' => isset( $row['pair_fingerprint'] ) ? (string) $row['pair_fingerprint'] : '',
			);
		}

        // Source candidates are dependencies to review, not certified pairs.
        $pending_addons=array();
        foreach ((array)($addon_status['pending_candidate_observations']??array()) as $row) {
            if(!is_array($row)||($row['authorizing']??null)!==false)continue;
            $base_match=$provider_id!==''&&$provider_id===($row['base_provider_id']??null);
            $file_match=$plugin!==''&&($plugin===($row['base_provider_plugin_file']??null)||$plugin===($row['plugin_file']??null));
            if(!$base_match&&!$file_match)continue;
            $pending_addons[]=array('addon_id'=>$row['addon_id'],'state'=>$row['runtime_state']??'unverified',
                'certified'=>false,'execution_eligible'=>false,'authorizing'=>false);
        }
		$impact_reasons = array();
		if ( $dependents ) $impact_reasons[] = 'wordpress_dependents_present';
		if ( $affected_addons ) $impact_reasons[] = 'certified_addon_pairs_require_revalidation';
        if ($pending_addons) $impact_reasons[]='pending_addon_source_requires_review';
		if ( '' !== $provider_id && ! empty( $provider_status ) ) $impact_reasons[] = 'provider_runtime_contract_may_require_recertification';

		$result = array(
			'contract' => self::CONTRACT,
			'plugin' => $plugin,
			'provider_id' => $provider_id,
			'provider_id_inferred' => $provider_inferred,
			'wordpress_requires' => $requires,
			'wordpress_dependents' => $dependents,
			'provider_status' => $provider_status,
			'affected_addons' => $affected_addons,
            'affected_pending_addons'=>$pending_addons,
            'pending_addon_review_required'=>!empty($pending_addons),
			'certification_revalidation_required' => ! empty( $affected_addons ) || ( '' !== $provider_id && ! empty( $provider_status ) ),
			'impact_reasons' => $impact_reasons,
			'mutation_performed' => false,
			'authority_created' => false,
		);
        if (($input['include_runtime_declarations']??null)===true)
            $result['runtime_dependency_observation']=self::runtime_observation($plugin,$provider_id,is_array($plugins)?$plugins:[]);
        return $result;
	}
}
