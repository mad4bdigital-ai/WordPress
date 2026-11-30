<?php
/**
 * Discover dynamic registered operations, planner variables and dependencies.
 * Never guesses an executor, invokes a mutation, adopts a plugin callback or
 * authorizes a future step. Pure matching is independently testable.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MAD4B_SCP_Progressive_Operation_Discovery {
	const CONTRACT = 'mad4b.progressive-operation-discovery.v1';
	const MAX_PAGE_SIZE = 100;
	const MAX_VARIABLES = 80;

	private static function normalize( $value ) {
		$value = is_string( $value ) ? trim( str_replace( '/', '.', $value ) ) : '';
		$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
		$safe = preg_replace( '/[^\\p{L}\\p{N}_.-]+/u', ' ', $value );
		return is_string( $safe ) ? substr( $safe, 0, 160 ) : '';
	}

	public static function facet_fields() {
		return array('family','semantic_family','provider','namespace','adapter','capability','function','category','source','provider_basis','classification_basis','company','environment','rest_method','rest_namespace','rest_resource','rest_leaf','resource_kind','target_scope','source_family','plan_contract','command_format','manifest_execution_state','worker_index_state','central305_state','wpcli313_state','provider_setup_state','registration_state');
	}
	private static function provider_index() {
		$index=array();
		if (!class_exists('MAD4B_SCP_Provider_Compatibility_Certification',false)) return $index;
		try {
			$graph=MAD4B_SCP_Provider_Compatibility_Certification::runtime_candidate_graph();
			if (($graph['contract']??'')!=='mad4b.provider-runtime-candidate-graph.v1' || ($graph['authorizing']??null)!==false) return $index;
			foreach ($graph['candidates']??array() as $candidate) {
				$name=$candidate['ability']??null;
				if (!is_string($name)||($candidate['authorizing']??null)!==false) continue;
				foreach (array('provider_key'=>'providers','adapter_id'=>'adapters') as $from=>$to) {
					$v=$candidate[$from]??'';
					if (is_string($v)&&preg_match('/^[a-z0-9_-]{1,160}$/D',$v)) $index[$name][$to][$v]=$v;
				}
				if (($candidate['policy_state']??'')==='REVIEWED_POLICY_OVERLAY') foreach ($candidate['policy_matches']??array() as $match) {
					$v=$match['capability_id']??'';
					if (is_string($v)&&preg_match('/^[a-z0-9_.-]{1,160}$/D',$v)) $index[$name]['capabilities'][$v]=$v;
				}
			}
		} catch (Throwable $e) { return array(); }
		foreach ($index as &$row) foreach ($row as &$values) { $values=array_values($values);sort($values,SORT_STRING); }
		unset($row,$values);
		return $index;
	}
	private static function single_tag(array $values,$fallback='unclassified') {
		return count($values)===1?$values[0]:($values?'multiple':$fallback);
	}

	// Classification is descriptive, never a provider admission or authority decision.
	private static function tags( array $row ) {
		$name = (string) ( $row['target_ability_name'] ?? $row['related_ability'] ?? $row['id'] ?? '' );
		$parts = explode( '/', $name, 2 );
		$namespace = count( $parts ) === 2 ? $parts[0] : '';
		// Canonical operations have a separate executor identity. An exact
		// declared ability namespace is descriptive even if not yet registered.
		$executor=(string)($row['executor']??'');
		if($namespace===''&&preg_match('#^([a-z][a-z0-9._-]*)/[a-z][a-z0-9._-]+$#D',$executor,$m)) $namespace=$m[1];

		$tokens = preg_split( '/[._-]+/', end( $parts ), -1, PREG_SPLIT_NO_EMPTY );
		$evidence=$row['provider_declarations']??array();
		$providers=$evidence['providers']??array();$adapters=$evidence['adapters']??array();$caps=$evidence['capabilities']??array();
		$semantic=array_values(array_unique(array_map(static function($cap){return explode('.',$cap,2)[0];},$caps)));
		$kind=$row['kind']??'';
		$canonical=($row['capability_family']??'')==='canonical_operation_registry' && $kind!=='';
		return array(
			'family' => $tokens[0] ?? 'unclassified',
			'semantic_family' => self::single_tag($semantic,$canonical?$kind:($tokens[0]??'unclassified')),
			'namespace' => $namespace!==''?$namespace:'unclassified',
			'adapter' => self::single_tag($adapters),
			'capability' => self::single_tag($caps),
			'provider' => self::single_tag($providers,$namespace!==''?$namespace:'unclassified'),
			'function' => $tokens ? end( $tokens ) : 'unclassified',
			'category' => (string) ( $row['registered_category'] ?? $row['kind'] ?? 'unclassified' ),
			'source' => (string) ( $row['capability_family'] ?? 'unclassified' ),
			'provider_basis' => $providers?'runtime_adapter_declaration':($namespace!==''?'ability_namespace_not_verified_provider':'unclassified'),
			'classification_basis' => $caps?'reviewed_capability_policy_overlay':($canonical?'canonical_target_kind':'runtime_identity_and_category'),
		);
	}

	// Preserve every declared membership instead of hiding ambiguous providers
	// in a single "multiple" bucket when a client drills down.
	private static function matches_facet(array $row,array $tags,$field,$value) {
		if (($tags[$field]??null)===$value) return true;
		if($field==='rest_method') return in_array($value,$row['rest_methods']??array(),true);
		$map=array('provider'=>'providers','adapter'=>'adapters','capability'=>'capabilities');
		if(isset($map[$field])) return in_array($value,$row['provider_declarations'][$map[$field]]??array(),true);
		if($field==='semantic_family') foreach($row['provider_declarations']['capabilities']??array() as $cap)
			if(explode('.',$cap,2)[0]===$value) return true;
		return false;
	}

	/** Read the indexed local route declarations, not callbacks or live responses. */
	private static function indexed_rest_rows(array $routes, array $namespaces = array()) {
		$items=array();$methods_count=0;
        // Only original namespace declarations establish the resource boundary.
        $namespaces=array_values(array_filter($namespaces,static function($ns){
            return is_string($ns)&&strlen($ns)<=160&&preg_match('#^[a-zA-Z0-9._-]+(?:/[a-zA-Z0-9._-]+)*$#D',$ns);
        }));
        usort($namespaces,static function($a,$b){return strlen($b)<=>strlen($a) ?: strcmp($a,$b);});
        $exposed=array();
        if(function_exists('wp_get_abilities')) foreach(wp_get_abilities() as $ability){
            if(!is_object($ability)||!method_exists($ability,'get_name')||!method_exists($ability,'get_meta'))continue;
            $meta=$ability->get_meta();$name=$ability->get_name();
            if(($meta['show_in_rest']??false)===true&&is_string($name))$exposed[$name]=true;
        }

		foreach($routes as $route=>$handlers) {
			if(!is_string($route)||strlen($route)>2048||strpos($route,'/')!==0||!is_array($handlers)) continue;
			$methods=array();
			$bindings=array();
			foreach($handlers as $handler) {
				if(!is_array($handler)||($handler['show_in_index']??false)!==true||!is_array($handler['methods']??null))continue;
                $callback=$handler['callback']??null;
                $permission=$handler['permission_callback']??null;
                if(is_array($callback)&&is_object($callback[0]??null)&&is_array($permission)&&
                    ($permission[0]??null)===$callback[0]&&
                    get_class($callback[0])==='WP_REST_Abilities_V1_Run_Controller'&&
                    ($callback[1]??'')==='execute_ability'&&($permission[1]??'')==='check_ability_permissions'&&
                    strpos($route,'/wp-abilities/v1/abilities/')===0&&substr($route,-4)==='/run'){
                    foreach($exposed as $name=>$unused){
                        if(!preg_match('#^[a-z0-9-]+/[a-z0-9-]+$#D',$name))continue;
                        $concrete='/wp-abilities/v1/abilities/'.$name.'/run';
                        if(preg_match('~^'.str_replace('~','\~',$route).'$~D',$concrete,$match)===1&&($match['name']??'')===$name)
                            $bindings[$name]=$name;
                    }
                }
				foreach($handler['methods'] as $method=>$enabled)
					if(is_string($method)&&$enabled&&preg_match('/^[A-Z]{1,20}$/D',$method))$methods[$method]=$method;
			}
			if(!$methods)continue;
			$methods=array_values($methods);sort($methods,SORT_STRING);$methods_count+=count($methods);
			$namespace=explode('/',ltrim($route,'/'),2)[0];
            $rest_namespace=$rest_resource=$rest_leaf='unclassified';
            foreach($namespaces as $ns){
                $prefix='/'.$ns;
                if($route!==$prefix&&strpos($route,$prefix.'/')!==0)continue;
                $rest_namespace=$ns;
                $relative=ltrim(substr($route,strlen($prefix)),'/');
                $segments=explode('/',$relative);
                if(preg_match('/^[a-zA-Z0-9._-]{1,160}$/D',$segments[0]))$rest_resource=$segments[0];
                // A regex route is still indexed, but never guess its leaf semantics.
                if(count($segments)>1&&preg_match('#^[a-zA-Z0-9._-]+(?:/[a-zA-Z0-9._-]+)*$#D',$relative)&&strlen(end($segments))<=160)$rest_leaf=end($segments);
                break;
            }
			$items[]=array('id'=>'rest:'.hash('sha256',$route),'source_identity'=>$route,'selector'=>'','planner'=>'','executor'=>'',
				'kind'=>'rest_route_metadata','capability_family'=>'rest_routes','available'=>false,'capability_verified'=>false,'discovery_only'=>true,
				'rest_methods'=>$methods,'supports'=>$methods,'callbacks_executed'=>false,'permission_evaluated'=>false,
				'rest_ability_names'=>array_values($bindings),
				'classification_overrides'=>array('family'=>'rest','semantic_family'=>$namespace?:'unclassified','namespace'=>$namespace?:'unclassified',
					'function'=>'rest_route','rest_method'=>self::single_tag($methods),'rest_namespace'=>$rest_namespace,'rest_resource'=>$rest_resource,'rest_leaf'=>$rest_leaf,'classification_basis'=>'wordpress_indexed_route_declaration'));
		}
		return array('rows'=>$items,'method_count'=>$methods_count);
	}
	/** Company declarations remain administrative inventory, not fleet attestation. */
	private static function company_capability_rows(array $companies) {
		$items=array();$scopes=array();$invalid=0;
		foreach($companies as $id=>$company) {
			if(!is_string($id)||!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$id)||!is_array($company)||($company['company_id']??null)!==$id){++$invalid;continue;}
			foreach($company['environments']??array() as $env=>$entry) {
				if(!is_string($env)||!preg_match('/^[a-z][a-z0-9_-]{1,47}$/D',$env)||!is_array($entry)||($entry['company_id']??null)!==$id||($entry['environment']??null)!==$env){++$invalid;continue;}
				$scopes[$id.':'.$env]=true;
            // Project only descriptive states from the original registry.
            // Do not copy credentials, grants or caller-provided transport proofs.
            $channels=array();
            foreach($entry['authorized_connections']??array() as $channel=>$connection){
                if(!is_string($channel)||!preg_match('/^[a-z][a-z0-9_]{1,63}$/D',$channel)||!is_array($connection))continue;
                $status=$connection['state']??'';
                if(is_string($status)&&preg_match('/^[a-zA-Z0-9_.-]{1,160}$/D',$status))
                    $channels[$channel]=array('state'=>$status,'execution_proof_observed'=>false);
            }

				foreach($entry['capabilities']??array() as $cap=>$state) {
					if(!is_string($cap)||!preg_match('/^[a-z0-9_.-]{1,160}$/D',$cap)||!is_array($state)){++$invalid;continue;}
					$key=$id.':'.$env.':'.$cap;
					$items[]=array('id'=>'company:'.$key,'source_identity'=>$key,'selector'=>'','planner'=>'','executor'=>'',
						'kind'=>'company_capability_metadata','capability_family'=>'company_environments','available'=>false,'capability_verified'=>false,'discovery_only'=>true,
						'company_id'=>$id,'environment'=>$env,'candidate_reported'=>($state['candidate_available']??null)===true,
						'connection_state'=>(string)($entry['connection_state']??''),'remote_site_queried'=>false,
                    'scope_channel_observations'=>$channels,'scope_capability'=>$cap,
						'classification_overrides'=>array('family'=>'company','semantic_family'=>explode('.',$cap,2)[0],'capability'=>$cap,
							'company'=>$id,'environment'=>$env,'classification_basis'=>'central_company_registry_declaration'));
				}
			}
		}
		return array('rows'=>$items,'scope_count'=>count($scopes),'invalid_count'=>$invalid);
	}

    /** Project exact operation declarations, not a capability grant or a route decision. */
    private static function company_router_rows(array $company_rows) {
        $out=array('state'=>'UNAVAILABLE','rows'=>array(),'invalid_count'=>0);
        if(!class_exists('MAD4B_Company_Central_Preferred_Router_V1',false))return $out;
        if(!MAD4B_Company_Central_Preferred_Router_V1::permitted()){
            $out['state']='SOURCE_PERMISSION_REQUIRED';return $out;
        }
        $scopes=array();
        foreach($company_rows as $row)$scopes[$row['company_id'].':'.$row['environment']]=$row;
        foreach(MAD4B_Company_Central_Preferred_Router_V1::ALLOWED_OPERATIONS as $op=>$effect){
            if(!is_string($op)||!preg_match('/^[a-z0-9_.-]{1,160}$/D',$op)||!in_array($effect,array('read','write'),true)){
                $out['invalid_count']++;continue;
            }
            foreach($scopes as $key=>$scope){
                $id=$key.':'.$op;
                $out['rows'][]=array('id'=>'company-operation:'.$id,'source_identity'=>$id,
                    'selector'=>'','planner'=>'','executor'=>'','kind'=>'company_operation_declaration',
                    'capability_family'=>'company_router_operations','available'=>false,'capability_verified'=>false,
                    'discovery_only'=>true,'company_id'=>$scope['company_id'],'environment'=>$scope['environment'],
                    'scope_capability'=>$op,'operation_class'=>$effect,'candidate_reported'=>false,
                    'connection_state'=>$scope['connection_state'],'scope_channel_observations'=>$scope['scope_channel_observations'],
                    'remote_site_queried'=>false,'classification_overrides'=>array('family'=>'company',
                    'semantic_family'=>explode('.',$op,2)[0],'capability'=>$op,'function'=>$effect,
                    'company'=>$scope['company_id'],'environment'=>$scope['environment'],
                    'classification_basis'=>'original_company_router_declaration'));
            }
        }
        $out['state']=$out['invalid_count']?'PARTIAL_INVALID_ROWS':'OBSERVED_ORIGINAL_ROUTER_DECLARATIONS';
        return $out;
    }

    /** Independent site operation provider declarations are not transport readiness. */
    private static function company_site_operation_rows(array $company_rows) {
        $out=array('state'=>'UNAVAILABLE','rows'=>array(),'invalid_count'=>0);
        if(!class_exists('MAD4B_Company_Site_Operations_V1',false))return $out;
        if(!MAD4B_Company_Site_Operations_V1::owner()){
            $out['state']='SOURCE_PERMISSION_REQUIRED';return $out;
        }
        $scopes=array();
        foreach($company_rows as $row)$scopes[$row['company_id'].':'.$row['environment']]=$row;
        foreach(MAD4B_Company_Site_Operations_V1::OPERATIONS as $op=>$label){
            if(!is_string($op)||!preg_match('/^[a-z0-9_.-]{1,160}$/D',$op)||!is_string($label)){
                $out['invalid_count']++;continue;
            }
            foreach($scopes as $key=>$scope){
                $id=$key.':'.$op;
                $out['rows'][]=array('id'=>'company-site-operation:'.$id,'source_identity'=>$id,
                    'selector'=>'','planner'=>'','executor'=>'','kind'=>'company_site_operation_declaration',
                    'capability_family'=>'company_site_operations','available'=>false,'capability_verified'=>false,
                    'discovery_only'=>true,'company_id'=>$scope['company_id'],'environment'=>$scope['environment'],
                    'scope_capability'=>$op,'candidate_reported'=>false,'related_ability'=>'mad4b/company-site-operation-plan',
                    'connection_state'=>$scope['connection_state'],'scope_channel_observations'=>$scope['scope_channel_observations'],
                    'remote_site_queried'=>false,'classification_overrides'=>array('family'=>'company',
                    'semantic_family'=>explode('.',$op,2)[0],'capability'=>$op,'function'=>'site_operation',
                    'company'=>$scope['company_id'],'environment'=>$scope['environment'],
                    'provider'=>'company_site_operations','provider_basis'=>'original_company_site_operations_declaration',
                    'classification_basis'=>'original_company_site_operations_declaration'));
            }
        }
        $out['state']=$out['invalid_count']?'PARTIAL_INVALID_ROWS':'OBSERVED_ORIGINAL_SITE_OPERATION_DECLARATIONS';
        return $out;
    }

	/** Identity edges are exact registered references, not equivalence or grants. */
	private static function attach_identity_edges(array $items) {
		$registered=array();
		foreach($items as $row) if(($row['capability_family']??'')==='wordpress_abilities_runtime' && is_string($row['target_ability_name']??null))
			$registered[$row['target_ability_name']]=$row['id'];
		$counts=array();$unresolved=0;$linked=0;
		$missing_by_requirement=array('optional'=>0,'required'=>0,'unspecified'=>0);
		$incoming=array();
		foreach($items as &$row){
			$refs=array();
			if(($row['capability_family']??'')==='canonical_operation_registry')$refs=array('declared_planner'=>$row['planner']??'','declared_executor'=>$row['executor']??'');
			elseif(in_array($row['capability_family']??'',array('remote_operation_parity','runtime_adapter_declarations'),true))$refs=array('declared_ability'=>$row['related_ability']??'');
            elseif(($row['capability_family']??'')==='company_site_operations')
                $refs=array('declared_planning_interface'=>$row['related_ability']??'');
			$edges=array();
            $references=array();
            foreach($refs as $kind=>$name)$references[]=array($kind,$name);
            if(($row['capability_family']??'')==='rest_routes')
                foreach($row['rest_ability_names']??array() as $name)$references[]=array('declared_rest_ability',$name);
            foreach($references as $reference){
                list($kind,$name)=$reference;

				if(!is_string($name)||!preg_match('#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D',$name))continue;
				$target=$registered[$name]??null;
				$edges[]=array('relation'=>$kind,'ability_name'=>$name,'target_id'=>$target,'state'=>$target===null?'UNRESOLVED':'EXACT_LOCAL_REGISTRATION','authorizing'=>false);
				if($target===null){
					++$unresolved;
					$requirement=$row['required_runtime']??null;
					$classification=$requirement===false?'optional':($requirement===true?'required':'unspecified');
					++$missing_by_requirement[$classification];
					$edges[count($edges)-1]['runtime_requirement']=$classification;
				}else{
                    ++$linked;$counts[$kind]=($counts[$kind]??0)+1;
                    $incoming[$target][]=array('source_id'=>$row['id'],'relation'=>$kind,'authorizing'=>false);
                }
			}
			if($edges)$row['identity_edges']=$edges;
		}
		unset($row);
        foreach($items as &$row) if(isset($incoming[$row['id']])) $row['incoming_identity_edges']=$incoming[$row['id']];
        unset($row);
		return array('rows'=>$items,'reverse_indexed_identity_count'=>count($incoming),'registered_identity_count'=>count($registered),'resolved_edge_count'=>$linked,'unresolved_edge_count'=>$unresolved,'unresolved_by_requirement'=>$missing_by_requirement,'relation_counts'=>$counts,'equivalence_inferred'=>false,'authorizing'=>false);
	}
	private static function adapter_declaration_rows() {
		$out=array('state'=>'UNAVAILABLE','rows'=>array(),'invalid_count'=>0);
		if(!class_exists('MAD4B_SCP_Provider_Compatibility_Certification',false))return $out;
		try {
			$graph=MAD4B_SCP_Provider_Compatibility_Certification::runtime_candidate_graph();
			if(($graph['contract']??'')!=='mad4b.provider-runtime-candidate-graph.v1'||($graph['authorizing']??null)!==false||!is_array($graph['candidates']??null))return $out;
			$seen=array();$invalid=0;
			foreach($graph['candidates'] as $row){
				$name=$row['ability']??'';$adapter=$row['adapter_id']??'';$provider=$row['provider_key']??'';
				if(($row['authorizing']??null)!==false||!is_string($name)||!preg_match('#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D',$name)||!is_string($adapter)||!preg_match('/^[a-z0-9_-]{1,160}$/D',$adapter)||!is_string($provider)||!preg_match('/^[a-z0-9_-]{1,160}$/D',$provider)){++$invalid;continue;}
				$key=$adapter.':'.$name;
				if(isset($seen[$key])){++$invalid;continue;}$seen[$key]=true;
				$caps=array();$policy_refs=array();
				if(($row['policy_state']??'')==='REVIEWED_POLICY_OVERLAY')foreach($row['policy_matches']??array() as $match){
					$cap=$match['capability_id']??'';
					if(is_string($cap)&&preg_match('/^[a-z0-9_.-]{1,160}$/D',$cap)){
                        $caps[$cap]=$cap;$pid=$match['provider_id']??null;
                        if(is_string($pid)&&preg_match('/^[a-z0-9_-]{1,160}$/D',$pid))
                            $policy_refs[$pid.':'.$cap]=array('provider_id'=>$pid,'capability_id'=>$cap);
                    }
				}
				$out['rows'][]=array('id'=>'adapter:'.$key,'source_identity'=>$key,'selector'=>'','planner'=>'','executor'=>'',
					'kind'=>'runtime_adapter_metadata','capability_family'=>'runtime_adapter_declarations','available'=>false,'capability_verified'=>false,'discovery_only'=>true,
					'related_ability'=>$name,'provider_declarations'=>array('providers'=>array($provider),'adapters'=>array($adapter),'capabilities'=>array_values($caps)),
					'provider_policy_state'=>(string)($row['policy_state']??''),'provider_policy_references'=>array_values($policy_refs),'supports'=>array_values(array_filter((array)($row['surfaces']??array()),'is_string')),
					'classification_overrides'=>array('family'=>'adapter','namespace'=>explode('/',$name,2)[0],'function'=>'provider_declaration'));
			}
			$out['state']=$invalid?'PARTIAL_INVALID_ROWS':'OBSERVED_RUNTIME_DECLARATIONS';$out['invalid_count']=$invalid;
		}catch(Throwable $e){return array('state'=>'UNAVAILABLE','rows'=>array(),'invalid_count'=>0);}
		return $out;
	}

	private static function native_host_observation() {
        $empty=array('state'=>'UNAVAILABLE','rows'=>array());
        $path='/run/mad4b-native-abilities/native-host-catalog.json';
        if(!is_file($path)||is_link($path)||!is_readable($path)||fileowner($path)!==0||(fileperms($path)&0022)!==0)return $empty;
        $raw=file_get_contents($path);
        if(!is_string($raw))return $empty;
        return self::native_host_rows(json_decode($raw,true));
    }

    /** Narrow Company Manager inventory view of the existing native catalog.
     * Same validated projection and freshness checks as federated discovery.
     */
    public static function native_operation_catalog():array {
        if(!class_exists('MAD4B_SCP_Policy',false)||MAD4B_SCP_Policy::can_admin()!==true
            ||MAD4B_SCP_Policy::can_read()!==true)
            return ['state'=>'SOURCE_PERMISSION_REQUIRED','operations'=>[],'authorizing'=>false];
        $host=self::native_host_observation();
        return ['state'=>$host['state'],'operations'=>$host['rows'],'observed_at'=>$host['observed_at']??null,
            'candidate_state'=>$host['candidate_state']??'UNAVAILABLE','candidate_count'=>$host['candidate_count']??0,
            'candidate_source_state'=>$host['candidate_source_state']??'UNAVAILABLE',
            'registered_count'=>$host['registered_count']??0,'authorizing'=>false];
    }

    /** A single release-oriented discovery view; never selects a write route.
     * Lexical matches are advisory discovery, not an execution classification.
     */
    public static function release_metadata_rows(array $native,array $registered,array $routes):array {
        $rows=$routes;
        foreach(array_merge($native,$registered) as $row){
            if(!is_array($row))continue;
            $identity=$row['source_identity']??$row['target_ability_name']??$row['id']??null;
            $family=$row['declared_release_family']??null;
            $declared=is_string($family)&&preg_match('/^[a-z][a-z0-9_-]{1,79}$/D',$family);
            if(!is_string($identity)||(!$declared&&!preg_match('/(?:^|[.\/_-])(?:release|update|upgrade|package|deployment)(?:$|[.\/_-])/i',$identity)))continue;
            $tags=self::tags($row);
            $row['available']=false;$row['capability_verified']=false;$row['discovery_only']=true;
            $row['authorizing']=false;$row['selector']='';$row['planner']='';$row['executor']='';
            $row['classification_overrides']=array_replace($tags,$row['classification_overrides']??[],
                ['semantic_family'=>'release','classification_basis'=>$declared?'runtime_release_family_declaration':'release_identity_token_discovery']);
            if($declared)$row['classification_overrides']['family']=$family;
            $rows[]=$row;
        }
        usort($rows,static fn($a,$b)=>strcmp($a['id'],$b['id']));
        return $rows;
    }

    /** Describe existing repository declarations, not provider certificates. */
    public static function release_source_rows(array $sources):array {
        $rows=[];
        foreach($sources as $id=>$source){
            if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$id)||!is_array($source)||($source['id']??null)!==$id)continue;
            $state=$source['review_state']??'';
            if(!in_array($state,['source_reviewed_artifact_pending','source_reviewed_artifact_certified','legacy_retirement_pending'],true))continue;
            $provider=$source['provider_id']??'';
            if(!is_string($provider)||!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$provider))continue;
            $sha=$source['candidate_source_commit_sha']??'';$version=$source['candidate_artifact_version']??'';
            if(!is_string($sha)||!preg_match('/^[a-f0-9]{40}$/D',$sha)||!is_string($version)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9.+_-]{0,79}$/D',$version))continue;
            $rows[]=['id'=>'release-source:'.$id,'source_identity'=>$id,'selector'=>'','planner'=>'','executor'=>'',
                'related_ability'=>'mad4b/plugin-deployment-certification-plan','kind'=>'release_source_declaration',
                'capability_family'=>'release_reviewed_sources','available'=>false,'capability_verified'=>false,'discovery_only'=>true,'authorizing'=>false,
                'source_observation'=>['source_id'=>$id,'candidate_source_commit_sha'=>$sha,'candidate_artifact_version'=>$version,'review_state'=>$state],
                'classification_overrides'=>['family'=>'release_sources','semantic_family'=>'release','provider'=>$provider,'provider_basis'=>'repository_source_declaration',
                    'source_family'=>'cross_plugin_sources','target_scope'=>'wordpress','provider_setup_state'=>$state,'classification_basis'=>'source_declaration_only']];
        }
        return $rows;
    }

    public static function release_operation_catalog():array {
        $native=self::native_operation_catalog();
        if($native['state']==='SOURCE_PERMISSION_REQUIRED')return $native;
        $environment=function_exists('wp_get_environment_type')?wp_get_environment_type():'unknown';
        $routes=[];$route_state='UNAVAILABLE';
        if(class_exists('MAD4B_SCP_Provider_Contracts',false)){
            require_once __DIR__.'/class-mad4b-scp-package-route-resolver.php';
            $providers=MAD4B_SCP_Provider_Contracts::all();
            if(is_array($providers)){
                $routes=MAD4B_SCP_Package_Route_Resolver::inventory($environment,$providers);
                $route_state=$providers?'DECLARATIONS_OBSERVED':'PROVIDER_REGISTRY_EMPTY_OR_UNAVAILABLE';
            }
        }
        $sources=[];$source_state='UNAVAILABLE';
        if(class_exists('MAD4B_SCP_Cross_Plugin_Deployment',false)){
            $declared=MAD4B_SCP_Cross_Plugin_Deployment::sources();
            $source_state=$declared?'DECLARATIONS_OBSERVED':'SOURCE_REGISTRY_EMPTY_OR_UNAVAILABLE';
            $sources=self::release_source_rows($declared);
        }
        $local=self::catalog();
        $registered=is_array($local)?($local['operations']??[]):[];
        $native['operations']=self::release_metadata_rows($native['operations'],$registered,array_merge($routes,$sources));
        $native['release_source_coverage']=['native_registry'=>$native['state'],
            'local_registry'=>is_array($local)?'OBSERVED':'UNAVAILABLE','package_routes'=>$route_state,
            'package_route_count'=>count($routes),'reviewed_sources'=>$source_state,'reviewed_source_count'=>count($sources)];
        $native['release_discovery_complete']=false;
        $native['authorizing']=false;
        return $native;
    }

    /** Index explicit bindings from actual registered read descriptors once.
     * Schema acceptance is advisory, not proof of behavioral coverage or admission.
     */
    private static function resource_ability_bindings(array $families):array {
        $out=[];$registered=[];
        if(!function_exists('wp_get_abilities'))return $out;
        $abilities=wp_get_abilities();
        if(!is_array($abilities))return $out;
        foreach($abilities as $ability){
            if(!is_object($ability)||!is_callable([$ability,'get_name'])||!is_callable([$ability,'get_meta'])
                ||!is_callable([$ability,'get_input_schema']))continue;
            $name=$ability->get_name();$meta=$ability->get_meta();$schema=$ability->get_input_schema();
            if(!is_string($name)||!preg_match('#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D',$name)
                ||!is_array($meta)||!is_array($schema))continue;
            // Ambiguous repeated registry identities are never linked.
            if(isset($registered[$name])){$registered[$name]=null;continue;}
            if(array_key_exists($name,$registered))continue;
            $registered[$name]=[$meta,$schema];
        }
        foreach($registered as $name=>$entry){
            if($entry===null)continue;
            [$meta,$schema]=$entry;$binding=$meta['resource_catalog_binding']??null;
            if(($meta['annotations']['readonly']??null)!==true||($meta['mcp']['surface']??null)!=='read'
                ||!is_array($binding)||($binding['contract']??null)!=='mad4b.resource-ability-binding.v1')continue;
            $role=$binding['role']??null;$scope=$binding['family_scope']??null;$parameter=$binding['family_parameter']??null;
            if(!is_string($role)||!preg_match('/^[a-z][a-z0-9_]{1,63}$/D',$role)
                ||!is_string($parameter)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$parameter)
                ||!in_array($scope,['registry','schema_enum'],true))continue;
            $prop=$schema['properties'][$parameter]??null;
            if(($schema['type']??null)!=='object'||!is_array($prop)||($prop['type']??null)!=='string'
                ||!is_array($schema['required']??null)||!in_array($parameter,$schema['required'],true))continue;
            // Do not guess additional schema constraints.
            if(array_diff(array_keys($prop),['type','enum','description','title']))continue;
            $enum=$prop['enum']??null;
            if($scope==='schema_enum'&&(!is_array($enum)||!$enum||count(array_filter($enum,'is_string'))!==count($enum)))continue;
            if($scope==='registry'&&array_key_exists('enum',$prop))continue;
            foreach($families as $family){
                if($scope==='schema_enum'&&!in_array($family,$enum,true))continue;
                $out[$family][]=['ability'=>$name,'role'=>$role,'family_parameter'=>$parameter,
                    'binding_basis'=>$scope==='registry'?'declared_registry_parameter':'declared_schema_enum',
                    'registration_observed'=>true,'capability_verified'=>false,'authorizing'=>false];
            }
        }
        foreach($out as &$links)usort($links,static fn($a,$b)=>strcmp($a['ability'],$b['ability']));unset($links);
        return $out;
    }

    /** Generic descriptive extension point, never an executable operation provider. */
    private static function resource_evidence_observations(array $existing):array {
        $empty=['state'=>'HOST_REVIEW_UNAVAILABLE','rows'=>[],'authorizing'=>false];
        if(!function_exists('apply_filters'))return $empty;
        try{$providers=apply_filters('mad4b_scp_resource_evidence_observations',[]);}
        catch(Throwable $e){return $empty;}
        if(!is_array($providers)||count($providers)>64)return $empty;
        $rows=[];$seen=array_fill_keys($existing,true);$commits=[];
        foreach($providers as $provider){
            if(!is_array($provider)||($provider['authorizing']??null)!==false
                ||!is_array($provider['rows']??null))return $empty;
            if(($provider['state']??null)==='HOST_REVIEW_UNAVAILABLE'&&!$provider['rows'])continue;
            if(($provider['state']??null)!=='HISTORICAL_REVIEW_OBSERVED'
                ||($provider['fresh_live_observation']??null)!==false
                ||!is_string($provider['evidence_source_commit']??null)
                ||!preg_match('/^[a-f0-9]{40}$/D',$provider['evidence_source_commit']))return $empty;
            $commits[$provider['evidence_source_commit']]=true;
            foreach($provider['rows'] as $row){
                if(!is_array($row)||!is_string($row['id']??null)||$row['id']===''||isset($seen[$row['id']])
                    ||($row['authorizing']??null)!==false||($row['available']??null)!==false
                    ||($row['capability_verified']??null)!==false||($row['discovery_only']??null)!==true
                    ||($row['selector']??null)!==''||($row['planner']??null)!==''||($row['executor']??null)!==''
                    ||count($rows)>=4096)return $empty;
                $seen[$row['id']]=true;$rows[]=$row;
            }
        }
        if(!$commits)return $empty;
        return ['state'=>'HISTORICAL_REVIEW_OBSERVED','rows'=>$rows,'authorizing'=>false,
            'evidence_source_commit'=>count($commits)===1?key($commits):null];
    }

    /** Original resource-family declarations in the existing discovery surface.
     * No resource inventory callback or remote target read; historical evidence is descriptive.
     */
    public static function resource_operation_catalog():array {
        $base=['state'=>'RESOURCE_REGISTRY_UNAVAILABLE','operations'=>[],'authorizing'=>false,
            'resource_discovery_complete'=>false,'unified_host_review_observed'=>false];
        if(!class_exists('MAD4B_SCP_Policy',false)||MAD4B_SCP_Policy::can_admin()!==true
            ||MAD4B_SCP_Policy::can_read()!==true)return array_replace($base,['state'=>'SOURCE_PERMISSION_REQUIRED']);
        if(!class_exists('MAD4B_SCP_Resource_Registry',false)||!is_callable(['MAD4B_SCP_Resource_Registry','discover']))return $base;
        try{$source=MAD4B_SCP_Resource_Registry::discover();}catch(Throwable $e){return $base;}
        if(!is_array($source)||($source['contract']??null)!=='mad4b.resource-registry.v1'
            ||($source['authorizing']??null)!==false||!is_array($source['families']??null))return $base;
        $rows=[];$seen=[];
        foreach($source['families'] as $family){
            if(!is_array($family)||($family['write_qualified']??null)!==false)return $base;
            $id=$family['family']??null;$provider=$family['provider']??null;$storage=$family['storage']??null;
            if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$id)
                ||!is_string($provider)||!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$provider)
                ||!is_string($storage)||!preg_match('/^[a-z][a-z0-9_-]{0,95}$/D',$storage)||isset($seen[$id]))return $base;
            $seen[$id]=true;
            $rows[]=['id'=>'resource-family:'.$id,'source_identity'=>$id,'selector'=>'','planner'=>'','executor'=>'',
                'kind'=>'resource_family_declaration','capability_family'=>'native_resource_registry',
                'available'=>false,'capability_verified'=>false,'discovery_only'=>true,'authorizing'=>false,
                'mutation_discovery'=>$family['mutation_discovery']??null,
                'physical_storage_observation'=>$family['physical_storage_observation']??null,
                'action_store_observation'=>$family['action_store_observation']??null,
                'classification_overrides'=>['family'=>$id,'semantic_family'=>'resource','provider'=>$provider,
                    'resource_kind'=>$id,'source_family'=>$storage,'target_scope'=>'current_site_only',
                    'provider_basis'=>'native_resource_declaration','classification_basis'=>'source_declaration_only']];
        }
        $bindings=self::resource_ability_bindings(array_keys($seen));
        $linked=0;
        foreach($rows as &$row){
            $links=$bindings[$row['source_identity']]??[];
            $row['registered_resource_operations']=$links;
            $row['supports']=array_column($links,'ability');
            $row['operation_binding_state']=$links?'REGISTERED_DESCRIPTOR_REFERENCES':'NO_BINDING_OBSERVED';
            $linked+=(int)(bool)$links;
        }unset($row);
        $family_count=count($rows);
        $physical_observed=count(array_filter($rows,static fn($r)=>($r['physical_storage_observation']['physical_target_count']??0)>0));
        $mutation_observed=count(array_filter($rows,static fn($r)=>($r['mutation_discovery']['state']??null)==='LOADED_CANDIDATE_SYMBOLS_OBSERVED'));
        $host=self::resource_evidence_observations(array_column($rows,'id'));
        $rows=array_merge($rows,$host['rows']);
        usort($rows,static fn($a,$b)=>strcmp($a['id'],$b['id']));
        return array_replace($base,['state'=>'RESOURCE_FAMILIES_OBSERVED','operations'=>$rows,
            'unified_host_review_observed'=>$host['state']==='HISTORICAL_REVIEW_OBSERVED',
            'resource_source_coverage'=>['scope'=>'current_site_only','family_count'=>$family_count,
                'families_with_registered_bindings'=>$linked,
                'families_with_mutation_symbols'=>$mutation_observed,
                'families_with_physical_targets'=>$physical_observed,'mutation_qualification_complete'=>false,
                'conflict_count'=>count((array)($source['conflicts']??[])),
                'invalid_declarations'=>(int)($source['invalid_declarations']??0),
                'registry_sha256'=>$source['registry_sha256']??null,
                'host_review_state'=>$host['state'],'host_evidence_row_count'=>count($host['rows']),
                'host_evidence_source_commit'=>$host['evidence_source_commit']??null]]);
    }

    /** Aggregate observed setup facts, not a dispatch or authorization decision. */
    private static function native_setup_review($id,$metadata,$central,$finalizer,$recovery) {
        $format=$metadata['command_format']??null;
        $lane='unobserved';$state='unknown';$blockers=array();
        if($id==='company.code.release.receipt.reconcile'){
            $lane='receipt_only_313';$state=$recovery['state']??'unknown';
        }elseif($format==='wpcli.argv.json.v1'){
            $lane='wpcli_313';$state=$finalizer['state']??'unknown';
        }elseif(in_array($format,array('host.source.ref.v1','host.anchor.ref.v2'),true)){
            $lane='central305_host';$state=$central['state']??'unknown';
        }
        if(($metadata['execution_enabled']??null)===false)$blockers[]='manifest_declared_disabled';
        if(in_array($state,array('not_enrolled_in_wpcli_finalizer','schema_mismatch','enrolled_not_ready',
                'status_api_unavailable','setup_not_ready','profile_not_registered','profile_contract_mismatch',
                'provider_readback_not_admitted'),true))$blockers[]=$state;
        $status=$blockers?'observed_setup_blocker':
            (in_array($state,array('setup_ready','provider_readback_admitted'),true)?'observed_setup_positive':'setup_evidence_incomplete');
        return array('contract'=>'mad4b.native-provider-setup-review.v1','state'=>$status,
            'observed_lane'=>$lane,'lane_state'=>$state,'observed_blockers'=>$blockers,
            'complete_execution_readiness_verified'=>false,'target_authority_verified'=>false,
            'exact_job_authority_required'=>true,'authorizing'=>false);
    }

    /** Consume a descriptive projection only; it is not a trust store. */
    public static function native_host_rows($record) {
        $empty=array('state'=>'INVALID_OBSERVATION','rows'=>array());
        if(!is_array($record)||($record['contract']??'')!=='mad4b.native-host-catalog-observation.v1'||
            ($record['authorizing']??null)!==false||($record['execution_performed']??null)!==false||
            !is_int($record['observed_at']??null)||!is_array($record['operations']??null)||
            ($record['count']??null)!==count($record['operations']))return $empty;
        if($record['observed_at']>time()+60||time()-$record['observed_at']>1200)return array('state'=>'STALE_OBSERVATION','rows'=>array());
        if(($record['state']??'')==='SOURCE_UNAVAILABLE')return array('state'=>'SOURCE_UNAVAILABLE','rows'=>array());
        if(($record['state']??'')!=='OBSERVED_FIRST_PARTY_REGISTRY')return $empty;
        $pins=null;
        if(array_key_exists('public_trust_pin_observation',$record)){
            $pins=$record['public_trust_pin_observation'];
            $roles=array('host_source_312','host_anchor_312','database_312','independent_313');
            if(!is_array($pins)||count($pins)!==count($roles)||array_diff($roles,array_keys($pins)))return $empty;
            foreach($pins as $state)if(!in_array($state,array('unknown','public_pin_present','public_pin_absent'),true))return $empty;
        }
        $items=array();$seen=array();
        foreach($record['operations'] as $row){
            $id=$row['operation_id']??'';$provider=$row['provider']??'';$version=$row['version']??null;
            if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_.-]{2,79}$/D',$id)||isset($seen[$id])||
                !is_string($provider)||!preg_match('/^[a-z0-9_.-]{1,96}$/D',$provider)||!is_int($version)||$version<1)return $empty;
            $metadata=null;
            if(array_key_exists('manifest_metadata',$row)){
                $metadata=$row['manifest_metadata'];
                $fields=array('resource_kind','target_scope','source_family','plan_contract','command_format','execution_enabled','manifest_sha256');
                if(!is_array($metadata)||count($metadata)!==count($fields)||array_diff($fields,array_keys($metadata)))return $empty;
                foreach(array_slice($fields,0,5) as $key){
                    $v=$metadata[$key];
                    if($v!==null&&(!is_string($v)||!preg_match('/^[a-zA-Z0-9_.:-]{1,120}$/D',$v)))return $empty;
                }
                if(($metadata['execution_enabled']!==null&&!is_bool($metadata['execution_enabled']))||
                    !is_string($metadata['manifest_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$metadata['manifest_sha256']))return $empty;
            }
            $typed_tags=array();
            foreach(array('resource_kind','target_scope','source_family','plan_contract','command_format') as $field)
                $typed_tags[$field]=$metadata[$field]??'unknown';
            $enabled=$metadata['execution_enabled']??null;
            $typed_tags['manifest_execution_state']=$enabled===true?'declared_enabled':($enabled===false?'declared_disabled':'unknown');
            $worker=null;
            if(array_key_exists('worker_index_observation',$row)){
                $worker=$row['worker_index_observation'];
                if(!is_array($worker)||count($worker)!==4||($worker['contract']??null)!=='mad4b.native-worker-index-observation.v1'||
                    ($worker['authorizing']??null)!==false||$metadata===null||
                    ($worker['manifest_sha256']??null)!==$metadata['manifest_sha256']||
                    !is_int($worker['indexed_command_count']??null)||$worker['indexed_command_count']<0)return $empty;
            }
            $typed_tags['worker_index_state']=$worker===null?'unknown':($worker['indexed_command_count']>0?'indexed_commands_observed':'no_indexed_commands_observed');
            $central=null;
            if(array_key_exists('central305_observation',$row)){
                $central=$row['central305_observation'];
                if(!is_array($central)||count($central)!==4||($central['contract']??null)!=='mad4b.native-central305-observation.v1'||
                    ($central['authorizing']??null)!==false||$metadata===null||
                    ($central['manifest_sha256']??null)!==$metadata['manifest_sha256']||
                    !in_array($central['state']??null,array('profile_not_registered','profile_contract_mismatch','provider_readback_not_admitted','provider_readback_admitted'),true))return $empty;
            }
            $typed_tags['central305_state']=$central['state']??'unknown';
            $finalizer=null;
            if(array_key_exists('wpcli313_observation',$row)){
                $finalizer=$row['wpcli313_observation'];
                if(!is_array($finalizer)||count($finalizer)!==4||($finalizer['contract']??null)!=='mad4b.native-wpcli313-observation.v1'||
                    ($finalizer['authorizing']??null)!==false||$metadata===null||
                    ($finalizer['manifest_sha256']??null)!==$metadata['manifest_sha256']||
                    !in_array($finalizer['state']??null,array('not_enrolled_in_wpcli_finalizer','schema_mismatch','enrolled_not_ready','setup_ready','not_observed'),true))return $empty;
                if($metadata['command_format']!=='wpcli.argv.json.v1'&&$finalizer['state']!=='not_observed')return $empty;
            }
            $typed_tags['wpcli313_state']=$finalizer['state']??'unknown';
            $recovery=null;
            if(array_key_exists('receipt_recovery313_observation',$row)){
                $recovery=$row['receipt_recovery313_observation'];
                if($id!=='company.code.release.receipt.reconcile'||$metadata===null||
                    !is_array($recovery)||count($recovery)!==4||
                    ($recovery['contract']??null)!=='mad4b.native-receipt-recovery313-observation.v1'||
                    ($recovery['authorizing']??null)!==false||
                    ($recovery['manifest_sha256']??null)!==$metadata['manifest_sha256']||
                    !in_array($recovery['state']??null,array('status_api_unavailable','setup_not_ready','setup_ready'),true))return $empty;
            }
            $setup=self::native_setup_review($id,$metadata,$central,$finalizer,$recovery);
            $typed_tags['provider_setup_state']=$setup['state'];
            $seen[$id]=true;
            $items[]=array('id'=>'native-host:'.$id,'source_identity'=>$id,'selector'=>'','planner'=>'','executor'=>'',
                'kind'=>'native_host_operation_metadata','capability_family'=>'native_host_registry',
                'available'=>false,'capability_verified'=>false,'discovery_only'=>true,'provider_version'=>$version,'manifest_metadata'=>$metadata,'worker_index_observation'=>$worker,'central305_observation'=>$central,'wpcli313_observation'=>$finalizer,'receipt_recovery313_observation'=>$recovery,'provider_setup_review'=>$setup,
                'classification_overrides'=>array_merge($typed_tags,array('family'=>'native-host','provider'=>$provider,
                    'provider_basis'=>'first_party_host_registry_observation','semantic_family'=>explode('.',$id,2)[0],
                    'classification_basis'=>'first_party_host_registry_observation')));
        }
        // Candidates are metadata, not members of the enrolled operation registry.
        // A malformed candidate must not erase the existing registered inventory.
        foreach($items as &$item)$item['classification_overrides']['registration_state']='REGISTERED';
        unset($item);
        $candidate_state='NOT_OBSERVED';$candidate_rows=array();
        $candidate_source=$record['candidate_source_state']??'NOT_OBSERVED';
        if(!in_array($candidate_source,array('NOT_OBSERVED','UNAVAILABLE','INVALID_OR_CHANGED','OBSERVED'),true))
            $candidate_source='INVALID_OR_CHANGED';
        if($candidate_source==='OBSERVED'&&!array_key_exists('resource_candidates',$record))$candidate_source='INVALID_OR_CHANGED';
        if(array_key_exists('resource_candidates',$record)&&!in_array($candidate_source,array('OBSERVED','NOT_OBSERVED'),true))$candidate_state='INVALID_CANDIDATES';
        if(array_key_exists('resource_candidates',$record)&&in_array($candidate_source,array('NOT_OBSERVED','OBSERVED'),true)){
            $candidate_state='INVALID_CANDIDATES';
            $candidates=$record['resource_candidates'];$candidate_seen=$seen;$valid=true;
            if(!is_array($candidates)||!array_is_list($candidates)||count($candidates)>128)$valid=false;
            else foreach($candidates as $candidate){
                $fields=array('operation_id','resource_kind','target_scope','plan_contract','candidate_sha256','qualification_state',
                    'registration_state','execution_enabled','certified','execution_ready','authorizing');
                if(!is_array($candidate)||count($candidate)!==count($fields)||array_diff($fields,array_keys($candidate))){$valid=false;break;}
                $id=$candidate['operation_id'];
                if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_.-]{2,79}$/D',$id)||isset($candidate_seen[$id])
                    ||$candidate['registration_state']!=='DISCOVERED'
                    ||$candidate['qualification_state']!=='TYPED_DESCRIPTOR_VALID_SOURCE_AND_EXECUTOR_REVIEW_REQUIRED'
                    ||!is_string($candidate['candidate_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$candidate['candidate_sha256'])){$valid=false;break;}
                foreach(array('execution_enabled','certified','execution_ready','authorizing') as $flag)
                    if($candidate[$flag]!==false){$valid=false;break 2;}
                foreach(array('resource_kind','target_scope','plan_contract') as $key)
                    if(!is_string($candidate[$key])||!preg_match('/^[a-zA-Z0-9_.:-]{1,120}$/D',$candidate[$key])){$valid=false;break 2;}
                $candidate_seen[$id]=true;
                $candidate_rows[]=array('id'=>'native-candidate:'.$id,'source_identity'=>$id,'selector'=>'','planner'=>'','executor'=>'',
                    'kind'=>'native_resource_candidate_metadata','capability_family'=>'native_resource_candidates',
                    'available'=>false,'capability_verified'=>false,'discovery_only'=>true,'authorizing'=>false,
                    'candidate_observation'=>$candidate,
                    'classification_overrides'=>array('family'=>'native-candidate','semantic_family'=>explode('.',$id,2)[0],
                        'resource_kind'=>$candidate['resource_kind'],'target_scope'=>$candidate['target_scope'],'plan_contract'=>$candidate['plan_contract'],
                        'registration_state'=>'DISCOVERED','manifest_execution_state'=>'declared_disabled',
                        'provider_setup_state'=>'candidate_review_required','classification_basis'=>'typed_candidate_observation'));
            }
            if($valid){$candidate_state='OBSERVED';$items=array_merge($items,$candidate_rows);}
            else $candidate_rows=array();
        }
        return array('state'=>'OBSERVED_FIRST_PARTY_REGISTRY','rows'=>$items,'observed_at'=>$record['observed_at'],'public_trust_pin_observation'=>$pins,
            'candidate_state'=>$candidate_state,'candidate_source_state'=>$candidate_source,'candidate_count'=>count($candidate_rows),'registered_count'=>count($seen));
    }

	/** Metadata projection only. Never promote a supplemental record to a planner. */
    /** Administrative census of registry entries omitted by the filtered WP API.
     * Keep these as observations, not selectable planners, descriptors or mounts.
     * Ordinary read callers retain exactly the filtered WordPress visibility.
     */
    private static function raw_registration_gaps(array $items) {
        $out=array('state'=>'SOURCE_PERMISSION_REQUIRED','rows'=>array(),'authorizing'=>false);
        if (!class_exists('MAD4B_SCP_Policy',false) || MAD4B_SCP_Policy::can_admin()!==true) return $out;
        $out['state']='RAW_REGISTRY_UNAVAILABLE';
        if (!class_exists('WP_Abilities_Registry',false) || !method_exists('WP_Abilities_Registry','get_instance')) return $out;
        try {
            $registry=WP_Abilities_Registry::get_instance();
            if (!is_object($registry) || !method_exists($registry,'get_all_registered')) return $out;
            $raw=$registry->get_all_registered();
            if (!is_array($raw)) return $out;
            $visible=array();
            foreach($items as $row) if (($row['capability_family']??null)==='wordpress_abilities_runtime')
                $visible[$row['target_ability_name']]=true;
            $seen=array();$invalid=0;$shared=0;
            foreach($raw as $key=>$ability) {
                if (!is_string($key)||!preg_match('#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D',$key)
                    ||!is_object($ability)||!method_exists($ability,'get_name')||$ability->get_name()!==$key) {++$invalid;continue;}
                $seen[$key]=true;
                if(isset($visible[$key])) {++$shared;continue;}
                $out['rows'][]=array('id'=>'registration-gap:'.hash('sha256',$key),'source_identity'=>$key,
                    'target_ability_name'=>$key,'selector'=>'','planner'=>'','executor'=>'',
                    'kind'=>'raw_registration_observation','capability_family'=>'wordpress_ability_registration_gaps',
                    'available'=>false,'capability_verified'=>false,'discovery_only'=>true,
                    'registration_visibility'=>'RAW_ONLY','native_execution_policy_required'=>true,'authorizing'=>false,
                    'classification_overrides'=>array('classification_basis'=>'raw_registry_not_filtered_projection'));
            }
            $out['state']=$invalid?'PARTIAL_INVALID_ROWS':'OBSERVED_RAW_REGISTRY';
            $out['raw_count']=count($raw);$out['valid_raw_count']=count($seen);$out['invalid_count']=$invalid;
            $out['shared_count']=$shared;$out['filtered_only_count']=count(array_diff_key($visible,$seen));
        } catch(Throwable $e) { $out=array('state'=>'RAW_REGISTRY_OBSERVATION_FAILED','rows'=>array(),'authorizing'=>false); }
        return $out;
    }

	public static function federated_catalog(array $catalog) {
		$items=$catalog['operations']??array();
		$coverage=array();
		foreach($items as $item){
			$source=$item['capability_family']??'unclassified';
			$coverage[$source]=array('state'=>'OBSERVED_LOCAL_REGISTRY','count'=>($coverage[$source]['count']??0)+1);
		}
		$gaps=self::raw_registration_gaps($items);
		$items=array_merge($items,$gaps['rows']);
		$gaps['count']=count($gaps['rows']);unset($gaps['rows']);
		$coverage['wordpress_ability_registration_gaps']=$gaps;
		$coverage['managed_skills']=array('state'=>'UNAVAILABLE','count'=>0);
		if(class_exists('MAD4B_SCP_Skill_Registry',false)) try {
			$skills=MAD4B_SCP_Skill_Registry::list_skills();
			if(is_array($skills)){
				$seen=array();$invalid=0;
				foreach($skills as $skill){
					$id=$skill['logical_id']??'';
					if(!is_string($id)||!preg_match('/^[a-z0-9_.:-]{1,240}$/D',$id)||isset($seen[$id])){++$invalid;continue;}
					$seen[$id]=true;
					$items[]=array('id'=>'skill:'.$id,'source_identity'=>$id,'selector'=>'','planner'=>'','executor'=>'',
						'kind'=>'managed_skill','capability_family'=>'managed_skills','available'=>false,'capability_verified'=>false,
						'discovery_only'=>true,'skill_enabled'=>($skill['enabled']??false)===true,
						'registered_category'=>(string)($skill['level']??''),'supports'=>array((string)($skill['target']??''),(string)($skill['name']??'')),
						'classification_overrides'=>array('semantic_family'=>'managed_skill','function'=>'guidance'));
				}
				$coverage['managed_skills']=array('state'=>$invalid?'PARTIAL_INVALID_ROWS':'OBSERVED_LOCAL_REGISTRY','count'=>count($seen),'invalid_count'=>$invalid);
			}
		} catch(Throwable $e) {}
		$coverage['remote_operation_parity']=array('state'=>'UNAVAILABLE','count'=>0);
		if(class_exists('MAD4B_SCP_Remote_Operation_Parity',false)) try {
			$remote=MAD4B_SCP_Remote_Operation_Parity::status();
			if(is_array($remote)&&is_array($remote['operations']??null)){
				$seen=array();$invalid=0;
				foreach($remote['operations'] as $row){
					$id=$row['operation_id']??'';
					if(!is_string($id)||!preg_match('/^[a-z0-9_.-]{1,160}$/D',$id)||isset($seen[$id])){++$invalid;continue;}
					$seen[$id]=true;
					$provider=(string)($row['provider']??'');$feature=(string)($row['feature_id']??'');
					$tags=array_values(array_filter((array)($row['capability_tags']??array()),'is_string'));
					$items[]=array('id'=>'remote:'.$id,'source_identity'=>$id,'selector'=>'','planner'=>'','executor'=>'',
						'kind'=>'remote_operation_metadata','capability_family'=>'remote_operation_parity','available'=>false,'capability_verified'=>false,'discovery_only'=>true,
						'remote_parity_reported'=>($row['remote_parity_ready']??null)===true,'related_ability'=>(string)($row['remote_ability']??''),
						'registered_category'=>(string)($row['authority_surface']??''),'supports'=>$tags,
						'classification_overrides'=>array('provider'=>$provider?:'unclassified','provider_basis'=>'remote_registry_declaration','semantic_family'=>$feature?:'unclassified'));
				}
				$rejected=(int)($remote['rejected_registration_count']??0);
				$coverage['remote_operation_parity']=array('state'=>($invalid||$rejected)?'PARTIAL_OR_REJECTED':'OBSERVED_LOCAL_REGISTRY','count'=>count($seen),'invalid_count'=>$invalid,'rejected_count'=>$rejected,'complete_external_coverage_proven'=>false);
			}
		} catch(Throwable $e) {}
		$coverage['rest_routes']=array('state'=>'UNAVAILABLE','count'=>0);
		if(function_exists('rest_get_server')) try {
			$server=rest_get_server();$routes=$server->get_routes();
			if(is_array($routes)){
				$namespaces=method_exists($server,'get_namespaces')?$server->get_namespaces():array();
				$rest=self::indexed_rest_rows($routes,is_array($namespaces)?$namespaces:array());$items=array_merge($items,$rest['rows']);
				$coverage['rest_routes']=array('state'=>'OBSERVED_INDEXED_ROUTES','count'=>count($rest['rows']),
					'registry_route_count'=>count($routes),'method_count'=>$rest['method_count'],'non_indexed_routes_excluded'=>true,'callbacks_executed'=>false);
			}
		} catch(Throwable $e) {}
		$coverage['company_environments']=array('state'=>'UNAVAILABLE','count'=>0);
        $coverage['company_router_operations']=array('state'=>'UNAVAILABLE','count'=>0);
        $coverage['company_site_operations']=array('state'=>'UNAVAILABLE','count'=>0);
		if(class_exists('MAD4B_Company_Environment_Registry_V2',false)) try {
			if(MAD4B_Company_Environment_Registry_V2::admin()!==true) {
				$coverage['company_environments']['state']='SOURCE_PERMISSION_REQUIRED';
                $coverage['company_router_operations']['state']='SOURCE_PERMISSION_REQUIRED';
                $coverage['company_site_operations']['state']='SOURCE_PERMISSION_REQUIRED';
			} else {
				$company=self::company_capability_rows(MAD4B_Company_Environment_Registry_V2::discover());
				$items=array_merge($items,$company['rows']);
                $router=self::company_router_rows($company['rows']);
                $items=array_merge($items,$router['rows']);
                $site_ops=self::company_site_operation_rows($company['rows']);
                $items=array_merge($items,$site_ops['rows']);
                $coverage['company_site_operations']=array('state'=>$site_ops['state'],'count'=>count($site_ops['rows']),
                    'invalid_count'=>$site_ops['invalid_count'],'authorizing'=>false);

                $coverage['company_router_operations']=array('state'=>$router['state'],'count'=>count($router['rows']),
                    'invalid_count'=>$router['invalid_count'],'authorizing'=>false);

				$coverage['company_environments']=array('state'=>$company['invalid_count']?'PARTIAL_INVALID_ROWS':'OBSERVED_CENTRAL_DECLARATIONS',
					'count'=>count($company['rows']),'scope_count'=>$company['scope_count'],'invalid_count'=>$company['invalid_count'],'remote_sites_queried'=>false);
			}
		} catch(Throwable $e) {}
		$adapter=self::adapter_declaration_rows();
		$items=array_merge($items,$adapter['rows']);
		$coverage['runtime_adapter_declarations']=array('state'=>$adapter['state'],'count'=>count($adapter['rows']),'invalid_count'=>$adapter['invalid_count']);
        // Reuse the native resource registry projection on the existing
        // federated discovery surface. Its rows are observation-only.
        $resources=self::resource_operation_catalog();
        $items=array_merge($items,$resources['operations']);
        $coverage['native_resource_registry']=array_merge(
            $resources['resource_source_coverage']??array(),
            array('state'=>$resources['state'],'count'=>count($resources['operations']),
                'authorizing'=>false,'discovery_only'=>true));
        // Declarations describe provider intent, not verified executable abilities.
        $coverage['dynamic_provider_manifests']=array('state'=>'UNAVAILABLE','count'=>0,'authorizing'=>false);
        if(class_exists('MAD4B_SCP_Dynamic_Provider_Contract',false)) {
            $observed=MAD4B_SCP_Dynamic_Provider_Contract::observe();
            $declared=$observed['manifests'];unset($observed['manifests']);
            $observed['count']=count($declared);$observed['capability_count']=0;
            foreach($declared as $manifest) {
                $provider=$manifest['provider_id'];
                foreach($manifest['supports'] as $capability) {
                    ++$observed['capability_count'];
                    $items[]=array('id'=>'provider-manifest:'.hash('sha256',$provider.':'.$capability),
                        'source_identity'=>$capability,'selector'=>'','planner'=>'','executor'=>'',
                        'kind'=>'provider_manifest_declaration','capability_family'=>'dynamic_provider_manifests',
                        'available'=>false,'capability_verified'=>false,'discovery_only'=>true,'authorizing'=>false,
                        'supports'=>array($capability),'provider_implementation_version'=>$manifest['implementation_version'],
                        'classification_overrides'=>array('provider'=>$provider,'provider_basis'=>'provider_manifest_declaration','semantic_family'=>$capability));
                }
            }
            $coverage['dynamic_provider_manifests']=$observed;
        }
		$coverage['host_authorized_external_federation']=array('state'=>'EXTERNAL_ATTESTATION_REQUIRED','count'=>0,'complete_external_coverage_proven'=>false);
		// A local handshake observer is evidence of our own MCP endpoint only.
		// Never use it to fabricate external connector tool rows.
		if(class_exists('MAD4B_SCP_External_Handshake_Evidence',false))try{
			$e=MAD4B_SCP_External_Handshake_Evidence::status();
			$coverage['host_authorized_external_federation']['local_endpoint_handshake_verified']=is_array($e)&&($e['verified']??null)===true;
		}catch(Throwable $e){}
        $host=self::native_host_observation();
        $items=array_merge($items,$host['rows']);
        $coverage['native_host_registry']=array('state'=>$host['state'],'count'=>count($host['rows']),
            'observed_at'=>$host['observed_at']??null,'public_trust_pin_observation'=>$host['public_trust_pin_observation']??null,
            'registered_count'=>$host['registered_count']??0,'candidate_count'=>$host['candidate_count']??0,
            'candidate_source_state'=>$host['candidate_source_state']??'UNAVAILABLE','authorizing'=>false);
		$graph=self::attach_identity_edges($items);$items=$graph['rows'];unset($graph['rows']);
		$catalog['identity_graph']=$graph;
		usort($items,static function($a,$b){return strcmp($a['id'],$b['id']);});
		$catalog['operations']=$items;$catalog['count']=count($items);$catalog['source_coverage']=$coverage;
		$catalog['complete_external_coverage_proven']=false;
		return $catalog;
	}

	/** The catalog is the authority; no caller-controlled definitions allowed. */
    /** Project only the original filtered registration's explicit storage and rollback contract.
     * API cardinality requirements are not physical table or target observations.
     */
    private static function registered_metadata_storage($meta):?array {
        if(!is_array($meta)||($meta['annotations']['readonly']??null)!==false)return null;
        $d=$meta['metadata_storage_contract']??null;$rollback=$meta['mcp']['mad4b_reversible_contract']??null;
        if(!is_array($d)||($d['contract']??null)!=='mad4b.metadata-storage-declaration.v1'||
            ($d['api']??null)!=='wordpress_post_meta'||($d['cardinality']??null)!=='zero_or_one_row_per_key'||
            !in_array($d['scope']??null,['single_key','fixed_key_group'],true)||
            !is_string($rollback)||!preg_match('/^mad4b\.rollback\.[a-z0-9._-]+\.v[0-9]+$/D',$rollback)||
            ($d['rollback_contract']??null)!==$rollback)return null;
        return array('state'=>'REGISTERED_STORAGE_CONTRACT_OBSERVED','api'=>$d['api'],
            'cardinality_requirement'=>$d['cardinality'],'scope'=>$d['scope'],'rollback_contract'=>$rollback,
            'physical_storage_verified'=>false,'target_cardinality_verified'=>false,'mutation_qualified'=>false,'authorizing'=>false);
    }

    /** Validate the original explicit selector declaration, never infer
     * operation semantics from a similar name or input schema alone. */
    private static function registered_impact_binding($meta,$schema):?array {
        $storage=self::registered_metadata_storage($meta);
        $b=$meta['resource_impact_binding']??null;
        if(is_array($b)&&($b['selector_kind']??null)==='taxonomy_membership')
            return self::registered_membership_impact($meta,$schema,$b);
        if(is_array($b)&&in_array($b['selector_kind']??null,['post_creation','term_creation'],true))
            return self::registered_creation_impact($meta,$schema,$b);
        if(is_array($b)&&($b['selector_kind']??null)==='bundle_creation')
            return self::registered_bundle_impact($meta,$schema,$b);
        if(!$storage||!is_array($b)||count($b)!==($storage['scope']==='single_key'?5:6)||
            ($b['contract']??null)!=='mad4b.resource-impact-binding.v1'||($b['resource_type']??null)!=='wordpress.post'||
            ($b['selector_kind']??null)!=='post_meta'||!is_array($schema)||($schema['type']??null)!=='object')return null;
        $id=$b['id_parameter']??null;$key=$b['key_parameter']??null;
        if(!is_string($id)||!is_string($key)||$id===$key||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$id)||
            !preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$key)||!is_array($schema['required']??null)||
            !in_array($id,$schema['required'],true)||!in_array($key,$schema['required'],true)||
            ($schema['properties'][$id]['type']??null)!=='integer')return null;
        $group=$storage['scope']==='fixed_key_group';
        if(($schema['properties'][$key]['type']??null)!==($group?'object':'string'))return null;
        if($group){
            $map=$b['field_map']??null;
            if(!is_array($map)||!$map||count($map)>32||array_is_list($map))return null;
            foreach($map as $alias=>$physical)
                if(!is_string($alias)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$alias)||
                    !is_string($physical)||!preg_match('/^[A-Za-z0-9_-]{1,191}$/D',$physical))return null;
            if(count(array_unique($map))!==count($map))return null;
        }elseif(array_key_exists('field_map',$b))return null;
        return $b+['id_schema'=>$schema['properties'][$id],'key_schema'=>$schema['properties'][$key],
            'registration_sha256'=>hash('sha256',serialize([$storage,$b,$schema])),
            'authorizing'=>false,'execution_ready'=>false];
    }
    private static function registered_membership_impact($meta,$schema,array $b):?array {
        $rollback=$meta['mcp']['mad4b_reversible_contract']??null;
        if(count($b)!==8||($meta['annotations']['readonly']??null)!==false||
            !is_string($rollback)||!preg_match('/^mad4b\.rollback\.[a-z0-9._-]+\.v[0-9]+$/D',$rollback)||
            ($b['contract']??null)!=='mad4b.resource-impact-binding.v1'||($b['resource_type']??null)!=='wordpress.post'||
            !is_array($schema)||($schema['type']??null)!=='object'||!is_array($schema['required']??null))return null;
        $kinds=['id_parameter'=>'integer','taxonomy_parameter'=>'string','terms_parameter'=>'array','expected_parameter'=>'array','append_parameter'=>'boolean'];
        $fields=[];
        foreach($kinds as $role=>$kind){
            $p=$b[$role]??null;
            if(!is_string($p)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$p)||isset($fields[$p])||
                ($schema['properties'][$p]['type']??null)!==$kind||
                ($role!=='append_parameter'&&!in_array($p,$schema['required'],true)))return null;
            $f=$schema['properties'][$p];
            if($kind==='array'&&(($f['items']['type']??null)!=='integer'||($f['uniqueItems']??null)!==true||
                !is_int($f['maxItems']??null)||$f['maxItems']<1||$f['maxItems']>100))return null;
            $fields[$p]=$f;
        }
        return $b+['selector_schemas'=>$fields,'registration_sha256'=>hash('sha256',serialize([$rollback,$b,$schema])),
            'authorizing'=>false,'execution_ready'=>false];
    }
    private static function registered_creation_impact($meta,$schema,array $b):?array {
        $rollback=$meta['mcp']['mad4b_reversible_contract']??null;$p=$b['type_parameter']??null;$term=$b['selector_kind']==='term_creation';
        if(count($b)!==6||($meta['annotations']['readonly']??null)!==false||
            !is_string($rollback)||!preg_match('/^mad4b\.rollback\.[a-z0-9._-]+\.v[0-9]+$/D',$rollback)||
            ($b['contract']??null)!=='mad4b.resource-impact-binding.v1'||($b['resource_type']??null)!==($term?'wordpress.term':'wordpress.post')||
            ($b['target_kind']??null)!==($term?'term-create':'post-create')||!is_string($b['binding_meta_key']??null)||
            !preg_match('/^_mad4b_[a-z0-9_]{1,100}$/D',$b['binding_meta_key'])||
            !is_string($p)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$p)||!is_array($schema)||
            ($schema['type']??null)!=='object'||!is_array($schema['required']??null)||
            !in_array($p,$schema['required'],true)||($schema['properties'][$p]['type']??null)!=='string')return null;
        return $b+['type_schema'=>$schema['properties'][$p],'registration_sha256'=>hash('sha256',serialize([$rollback,$b,$schema])),
            'authorizing'=>false,'execution_ready'=>false];
    }
    private static function registered_bundle_impact($meta,$schema,array $b):?array {
        $rollback=$meta['mcp']['mad4b_reversible_contract']??null;
        if(count($b)!==7||($meta['annotations']['readonly']??null)!==false||
            !is_string($rollback)||!preg_match('/^mad4b\.rollback\.[a-z0-9._-]+\.v[0-9]+$/D',$rollback)||
            ($b['contract']??null)!=='mad4b.resource-impact-binding.v1'||($b['resource_type']??null)!=='wordpress.post'||
            !is_string($b['binding_meta_key']??null)||!preg_match('/^_mad4b_[a-z0-9_]{1,100}$/D',$b['binding_meta_key'])||
            !is_string($b['bundle_contract']??null)||!preg_match('/^mad4b\.[a-z0-9._-]+\.v[0-9]+$/D',$b['bundle_contract'])||
            !is_array($schema)||($schema['type']??null)!=='object'||!is_array($schema['required']??null))return null;
        $p=$b['bundle_parameter']??null;$status=$b['status_parameter']??null;
        if(!is_string($p)||!is_string($status)||$p===$status||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$p)||
            !preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$status)||!in_array($p,$schema['required'],true)||
            ($schema['properties'][$p]['type']??null)!=='object'||($schema['properties'][$status]['type']??null)!=='string')return null;
        return $b+['status_schema'=>$schema['properties'][$status],'registration_sha256'=>hash('sha256',serialize([$rollback,$b,$schema])),
            'authorizing'=>false,'execution_ready'=>false];
    }
    public static function observe_registered_impact(string $name):?array {
        if(!current_user_can('manage_options')||!function_exists('wp_get_abilities'))return null;
        $all=wp_get_abilities();$a=$all[$name]??null;
        if(!is_object($a)||!is_callable([$a,'get_name'])||$a->get_name()!==$name||
            !is_callable([$a,'get_meta'])||!is_callable([$a,'get_input_schema']))return null;
        return self::registered_impact_binding($a->get_meta(),$a->get_input_schema());
    }

    /** Type-level references only: never infer a repair from a digest. */
    public static function observe_existing_resource_review_bindings():array {
        if(!current_user_can('manage_options')||!function_exists('wp_get_abilities'))return [];
        $all=wp_get_abilities();$rows=[];
        if(!is_array($all)||count($all)>4096)return [];
        foreach($all as $name=>$ability){
            if(!is_string($name)||!is_object($ability)||!is_callable([$ability,'get_name'])||$ability->get_name()!==$name||
                !is_callable([$ability,'get_meta'])||!is_callable([$ability,'get_input_schema']))continue;
            $binding=self::registered_impact_binding($ability->get_meta(),$ability->get_input_schema());
            if(!$binding||!in_array($binding['selector_kind'],['post_meta','taxonomy_membership'],true))continue;
            $rows[$name]=['ability'=>$name,'resource_type'=>$binding['resource_type'],'selector_kind'=>$binding['selector_kind'],
                'registration_sha256'=>$binding['registration_sha256'],'target_match_verified'=>false,
                'repair_qualified'=>false,'authorizing'=>false];
        }
        ksort($rows,SORT_STRING);return array_values($rows);
    }
    /** Resolve exact selector references, not a writer or a value. */
    public static function observe_meta_field_review_bindings(int $id,string $key):array {
        $rows=[];
        foreach(self::observe_existing_resource_review_bindings() as $ref){
            if($ref['selector_kind']!=='post_meta')continue;
            $b=self::observe_registered_impact($ref['ability']);
            if(!$b||$b['registration_sha256']!==$ref['registration_sha256']||
                is_wp_error(rest_validate_value_from_schema($id,$b['id_schema'],$b['id_parameter'])))continue;
            if(isset($b['field_map'])){
                $alias=array_search($key,$b['field_map'],true);
                if($alias===false)continue;
                $selection=[$alias];
            }else{
                if(is_wp_error(rest_validate_value_from_schema($key,$b['key_schema'],$b['key_parameter'])))continue;
                $selection=$key;
            }
            $rows[]=$ref+['identity_selectors'=>[$b['id_parameter']=>$id,$b['key_parameter']=>$selection],
                'field_selector_matched'=>true,'physical_routing_verified'=>false,'desired_value_verified'=>false];
        }
        return $rows;
    }
    /** Source-declared parameter roles, checked against the original schema.
     * No provider qualification, permission decision or input construction. */
    private static function registered_meta_input_roles($meta,$schema,array $binding):?array {
        $r=$meta['metadata_input_roles']??null;
        if(isset($binding['field_map'])||!is_array($r)||count($r)!==7||($r['contract']??null)!=='mad4b.metadata-input-roles.v1'||
            !in_array($r['effect']??null,['set','delete'],true)||($r['hash_contract']??null)!=='sha256_wp_json_encode_value')return null;
        $props=$schema['properties']??[];$required=$schema['required']??[];
        $seen=[$binding['id_parameter'],$binding['key_parameter']];
        foreach(['value_parameter','expected_value_sha256_parameter','existence_parameter','create_parameter'] as $role){
            if(!array_key_exists($role,$r))return null;
            $p=$r[$role];if($p===null)continue;
            if(!is_string($p)||in_array($p,$seen,true)||!is_array($props[$p]??null))return null;
            $seen[]=$p;
        }
        $v=$r['value_parameter'];$h=$r['expected_value_sha256_parameter'];$e=$r['existence_parameter'];$c=$r['create_parameter'];
        if(($r['effect']==='set')!==($v!==null)||($v!==null&&(!in_array($v,$required,true)||is_wp_error(rest_validate_value_from_schema('fixture',$props[$v],$v))))||
            $h===null||($props[$h]['type']??null)!=='string'||is_wp_error(rest_validate_value_from_schema(str_repeat('a',64),$props[$h],$h))||
            ($e===null&&$c===null)||($e!==null&&(($props[$e]['type']??null)!=='boolean'||!in_array($e,$required,true)))||
            ($c!==null&&(($props[$c]['type']??null)!=='boolean'||($props[$c]['default']??null)!==false||$r['effect']!=='set'))||
            array_diff($required,$seen))return null;
        return $r+['roles_sha256'=>hash('sha256',serialize([$binding['registration_sha256'],$r])),'runtime_semantics_verified'=>false,'authorizing'=>false];
    }
    /** Describe registered input requirements without constructing mutation input.
     * Parameter names and requiredness are not proof of write semantics. */
    public static function observe_meta_field_input_shapes(int $id,string $key):array {
        $out=['contract'=>'mad4b.meta-field-input-shape-review.v1','state'=>'INPUT_SHAPES_UNAVAILABLE',
            'authorizing'=>false,'execution_ready'=>false,'value_semantics_verified'=>false,'operations'=>[]];
        if($id<1||!current_user_can('manage_options')||!current_user_can('read_post',$id)||
            !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,190}$/D',$key)||
            !is_callable(['MAD4B_SCP_Policy','is_sensitive_database_column'])||MAD4B_SCP_Policy::is_sensitive_database_column($key))return $out;
        $refs=self::observe_meta_field_review_bindings($id,$key);$all=wp_get_abilities();$rows=[];
        foreach($refs as $ref){
            $name=$ref['ability'];$a=$all[$name]??null;
            if(!is_object($a)||!is_callable([$a,'get_meta'])||!is_callable([$a,'get_input_schema']))return $out;
            $schema=$a->get_input_schema();$b=self::registered_impact_binding($a->get_meta(),$schema);
            if(!$b||$b['registration_sha256']!==$ref['registration_sha256'])return $out;
            $props=$schema['properties']??null;$required=$schema['required']??null;
            if(!is_array($props)||count($props)>64||!is_array($required)||!array_is_list($required))return $out;
            foreach($props as $p=>$shape)if(!is_string($p)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$p)||!is_array($shape))return $out;
            foreach($required as $p)if(!is_string($p)||!isset($props[$p]))return $out;
            if(count($required)!==count(array_unique($required)))return $out;
            $selectorNames=[$b['id_parameter'],$b['key_parameter']];
            $missing=array_values(array_diff($required,$selectorNames));
            $optional=array_values(array_diff(array_keys($props),$required,$selectorNames));
            sort($missing,SORT_STRING);sort($optional,SORT_STRING);
            $rows[]=['ability'=>$name,'registration_sha256'=>$b['registration_sha256'],
                'input_schema_sha256'=>hash('sha256',serialize($schema)),
                'selector_scope'=>isset($b['field_map'])?'fixed_key_group':'single_key',
                'identity_parameters'=>$selectorNames,'required_nonidentity_parameters'=>$missing,
                'optional_nonidentity_parameters'=>$optional,'additional_properties_allowed'=>($schema['additionalProperties']??true)!==false,
                'declared_input_roles'=>self::registered_meta_input_roles($a->get_meta(),$schema,$b),
                'repair_input_generated'=>false,'authorizing'=>false];
        }
        if($refs!==self::observe_meta_field_review_bindings($id,$key)){$out['state']='REGISTRATION_CHANGED';return $out;}
        $fresh=wp_get_abilities();
        foreach($rows as $row){
            $a=$fresh[$row['ability']]??null;
            if(!is_object($a)||!is_callable([$a,'get_meta'])||!is_callable([$a,'get_input_schema'])){$out['state']='REGISTRATION_CHANGED';return $out;}
            $schema=$a->get_input_schema();$meta=$a->get_meta();$binding=self::registered_impact_binding($meta,$schema);
            if(!$binding||$binding['registration_sha256']!==$row['registration_sha256']||
                self::registered_meta_input_roles($meta,$schema,$binding)!==$row['declared_input_roles']){$out['state']='REGISTRATION_CHANGED';return $out;}
        }
        $out['state']=$rows?'REGISTERED_INPUT_SHAPES_OBSERVED':'NO_REGISTERED_INPUT_SHAPES';$out['operations']=$rows;
        $out['review_sha256']=hash('sha256',serialize($out));return $out;
    }
	public static function catalog( $internal = array() ) {
		if ( ! class_exists( 'MAD4B_SCP_Operation_Registry', false ) )
			return new WP_Error( 'mad4b_progressive_operation_registry_unavailable',
				'Canonical operation registry is not enrolled.' );
		$registry = MAD4B_SCP_Operation_Registry::status();
		if ( ! is_array( $registry ) || ! isset( $registry['operations'] ) ||
			! is_array( $registry['operations'] ) )
			return new WP_Error( 'mad4b_progressive_operation_registry_invalid',
				'Registry metadata unavailable or incomplete.' );
		$items = array();
		$provider_index=self::provider_index();
		foreach ( $registry['operations'] as $item ) {
			if ( ! is_array( $item ) ) continue;
			$id = (string) ( $item['id'] ?? '' );
			if ( ! preg_match( '/^[a-z][a-z0-9._-]{1,119}$/D', $id ) )
				continue;
			$planner = (string) ( $item['planner'] ?? '' );
			$executor = (string) ( $item['executor'] ?? '' );
			$ready = ! empty( $item['descriptor_binding_ready'] )
				&& true === ( $item['planner_registered'] ?? false )
				&& true === ( $item['executor_registered'] ?? false );
			$items[] = array(
				'id' => $id,
				'selector' => 'registry.operation',
				'target_operation_id' => $id,
				'planner' => $planner,
				'executor' => $executor,
				'provider_declarations' => $provider_index[$executor]??array(),
				'kind' => (string) ( $item['target_kind'] ?? '' ),
				'available' => $ready,
				'capability_verified' => $ready,
				'required_runtime' => is_bool($item['required_runtime']??null)?$item['required_runtime']:null,
				'capability_family' => 'canonical_operation_registry',
				'supports' => array_values( array_slice(
					is_array( $item['supports'] ?? null ) ? $item['supports'] : array(), 0, 20 ) ),
			);
		}
		// WordPress Abilities API is a second dynamic discovery surface.
		// Registered does NOT mean independently certified for mutation.
		if ( function_exists( 'wp_get_abilities' ) ) {
			$abilities = wp_get_abilities();
			if ( is_array( $abilities ) ) foreach ( $abilities as $key => $ability ) {
				if ( ! is_object( $ability ) ) continue;
				$name = method_exists( $ability, 'get_name' )
					? (string) $ability->get_name() : ( is_string( $key ) ? $key : '' );
				if ( ! preg_match( '#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D', $name ) )
					continue;
				$self_observer = 0 === strpos( $name, 'mad4b/progressive-requirements-' );
				$meta = method_exists( $ability, 'get_meta' ) ? $ability->get_meta() : array();
				$annotations = is_array( $meta ) &&
					is_array( $meta['annotations'] ?? null ) ? $meta['annotations'] : array();
				$items[] = array(
					'id' => 'ability.' . str_replace( '/', '.', $name ),
					'selector' => $self_observer ? '' : 'registry.ability',
					'target_operation_id' => '',
					'target_ability_name' => $name,
					'planner' => $name,
					'executor' => $name,
					'provider_declarations' => $provider_index[$name]??array(),
					'kind' => 'runtime_registered_ability',
					'available' => !$self_observer && method_exists( $ability, 'get_input_schema' ),
				'discovery_only' => $self_observer,
				'registration_visibility' => 'FILTERED_WP_API',
					'capability_verified' => false,
					'capability_family' => 'wordpress_abilities_runtime',
					'registered_category' => method_exists( $ability, 'get_category' ) ? (string) $ability->get_category() : 'unclassified',
				'declared_readonly' => true === ( $annotations['readonly'] ?? false ),
					'declared_release_family' => is_string($meta['release_family']??null)&&preg_match('/^[a-z][a-z0-9_-]{1,79}$/D',$meta['release_family'])?$meta['release_family']:null,
					'native_execution_policy_required' => true,
					'metadata_storage_observation' => self::registered_metadata_storage($meta),
					'resource_impact_binding' => self::registered_impact_binding($meta,method_exists($ability,'get_input_schema')?$ability->get_input_schema():null),
					'supports' => array(),
				);
			}
		}
		foreach ( $internal as $id => $callback ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9._-]{1,79}$/D', $id ) )
				continue;
			$items[] = array(
				'id' => $id,
				'selector' => $id,
				'target_operation_id' => '',
				'planner' => '',
				'executor' => '',
				'kind' => 'source_registered_observer',
				'available' => is_callable( $callback ),
				'capability_verified' => is_callable( $callback ),
				'capability_family' => 'trusted_builtin_provider',
				'supports' => array(),
			);
		}
		usort( $items, static function ( $a, $b ) {
			return strcmp( $a['id'], $b['id'] );
		} );
		return array(
			'contract' => self::CONTRACT,
			'catalog_sha256' => (string) ( $registry['catalog_sha256'] ?? '' ),
			'operations' => $items,
			'count' => count( $items ),
			'provider_metadata_only' => true,
			'read_only' => true,
			'autorizing' => false, // Legacy spelling retained for existing consumers.
			'authorizing' => false,
			'mutation_performed' => false,
		);
	}

	/** Deterministic matching. An ambiguous match is never silently chosen. */
	public static function select( array $catalog, $query, $limit = null, $offset = 0, array $filters = array(), $group_by = '', array $hierarchy = array(), array $primary_filters = array(), $identity = '' ) {
		$q = self::normalize( str_replace( '/', '.', (string) $query ) );
		$terms = preg_split( '/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY );
		$offset = max( 0, (int) $offset );
		$explicit = null !== $limit;
		// Explicit page size remains a ceiling, not an inventory budget.
		$limit = $explicit ? max( 1, min( self::MAX_PAGE_SIZE, (int) $limit ) ) : self::MAX_PAGE_SIZE;
		$page = array(); $groups = array(); $paths = array(); $match_count = 0; $first_match = null;
		foreach ( $catalog['operations'] ?? array() as $row ) {
			if ( ! is_array( $row ) ) continue;
        if ($identity !== '') {
            $references = array($row['id'] ?? '', $row['target_ability_name'] ?? '', $row['source_identity'] ?? '');
            foreach ($row['identity_edges'] ?? array() as $edge) {
                $references[] = $edge['ability_name'] ?? '';
                $references[] = $edge['target_id'] ?? '';
            }
            foreach ($row['incoming_identity_edges'] ?? array() as $edge)
                $references[] = $edge['source_id'] ?? '';
            if (!in_array($identity, $references, true)) continue;
        }
			$tags = self::tags( $row );
			if(!empty($row['discovery_only'])) $tags=array_replace($tags,$row['classification_overrides']??array());
			$tags+=array_fill_keys(self::facet_fields(),'unclassified');
			foreach($primary_filters as $field=>$value) if(($tags[$field]??null)!==$value) continue 2;
			foreach ( $filters as $field => $value ) {
				if ( !self::matches_facet($row,$tags,$field,$value) ) continue 2;
			}
			$fields = array( $row['id'] ?? '', $row['planner'] ?? '', $row['executor'] ?? '', $row['kind'] ?? '', $row['source_identity']??'', $row['related_ability']??'' );
			$fields = array_merge( $fields, array_values( $tags ), $row['provider_declarations']['providers']??array(), $row['provider_declarations']['adapters']??array(), $row['provider_declarations']['capabilities']??array(), is_array( $row['supports'] ?? null ) ? $row['supports'] : array() );
			$haystack = implode( ' ', array_map( array( __CLASS__, 'normalize' ), $fields ) );
			foreach ( $terms as $term ) if ( strpos( $haystack, $term ) === false ) continue 2;
			$row['classification'] = $tags;
			if ( 0 === $match_count ) $first_match = $row;
			if ( $hierarchy ) {
				$path=array();foreach($hierarchy as $field)$path[$field]=$tags[$field]??'unclassified';
				$key=json_encode($path,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
				if(!is_string($key)) $key='{}';
				$paths[$key]=$path;$groups[$key]=($groups[$key]??0)+1;
			} elseif ( '' !== $group_by ) {
				$key = $tags[$group_by] ?? 'unclassified';
				$groups[$key] = ( $groups[$key] ?? 0 ) + 1;
			} elseif ( $match_count >= $offset && count( $page ) < $limit ) $page[] = $row;
			++$match_count;
		}
		$total = $match_count;
		if ( '' !== $group_by || $hierarchy ) {
			ksort( $groups, SORT_STRING ); $total = count( $groups );
			foreach ( array_slice( $groups, $offset, $limit, true ) as $key => $count ) {
				$dimensions = $hierarchy ? $paths[$key] : array( $group_by => (string) $key );
				$heading = $hierarchy ? array( 'path' => $dimensions ) : array( 'group' => (string) $key );
				$page[] = $heading + array(
					'operation_count' => $count,
					'drilldown_identity' => $identity,
					'drilldown_filters' => $filters,
					'drilldown_primary_filters' => array_merge( $primary_filters, $dimensions ),
				);
			}
		}
		// Adapt to search breadth. A broad browse returns a compact page; a
		// focused search can return more. The remaining matches stay discoverable.
		if ( ! $explicit ) {
			$limit = min( $limit, $total <= 20 ? max( 1, $total ) : ( $total <= 100 ? 40 : 25 ) );
			$page = array_slice( $page, 0, $limit );
		}
		return array(
			'contract' => self::CONTRACT,
			'query' => $q, 'filters' => $filters, 'group_by' => $group_by, 'hierarchy'=>$hierarchy,'primary_filters'=>$primary_filters,'identity'=>$identity,
			'match_count' => $match_count, 'group_count' => ('' !== $group_by || $hierarchy) ? $total : null,
			'count' => count( $page ), 'page_size' => $limit, 'adaptive_page_size' => ! $explicit,
			'results' => $page,
			'next_offset' => $offset < $total && $total - $offset > count( $page ) ? $offset + count( $page ) : null,
			'unambiguous' => $identity === '' && '' === $group_by && !$hierarchy && 1 === $match_count && empty($first_match['discovery_only']),
			'auto_selection' => $identity === '' && '' === $group_by && !$hierarchy && 1 === $match_count && empty($first_match['discovery_only']) ? $first_match : null,
			'ambiguous_selection_rejected' => $match_count > 1,
			'executor_invoked' => false, 'read_only' => true, 'mutation_performed' => false,
		);
	}

	/** Read declared planner inputs, but never interpret or execute any values. */
	public static function planner_variables( $planner ) {
		$empty = array( 'schema_available' => false, 'variables' => array(),
			'exact_planner_input_required' => true, 'values_exposed' => false );
		if ( ! is_string( $planner ) ||
			! preg_match( '#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D', $planner ) ||
			! function_exists( 'wp_get_ability' ) ) return $empty;
		$ability = wp_get_ability( $planner );
		if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_input_schema' ) )
			return $empty;
		$schema = $ability->get_input_schema();
		if ( ! is_array( $schema ) || ! is_array( $schema['properties'] ?? null ) ||
			count( $schema['properties'] ) > self::MAX_VARIABLES )
			return $empty;
		$required = is_array( $schema['required'] ?? null ) ? $schema['required'] : array();
		$variables = array();
		foreach ( $schema['properties'] as $name => $property ) {
			if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z_][a-zA-Z0-9_-]{0,79}$/D', $name ) )
				continue;
			$variables[] = array(
				'name' => $name,
				'type' => is_array( $property ) && is_string( $property['type'] ?? null )
					? (string) $property['type'] : 'unknown',
				'required' => in_array( $name, $required, true ),
				'input_schema_source' => 'registered_planner',
				'value' => null,
			);
		}
		return array( 'schema_available' => true, 'variables' => $variables,
			'exact_planner_input_required' => true, 'values_exposed' => false );
	}
}
