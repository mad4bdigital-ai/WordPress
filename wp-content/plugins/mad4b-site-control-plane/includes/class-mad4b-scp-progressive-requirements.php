<?php
/**
 * Adaptive prerequisite scheduling for any explicitly registered operation.
 *
 * This is NOT a security-policy downgrade engine: hard trust, artifacts,
 * ownership, exact approval, production fences and rollback are never waived.
 * It reduces unnecessary repeated work using fresh canonical observations,
 * separates preparation from effects and never calls a generic executor.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class MAD4B_SCP_Progressive_Requirements {
	const CONTRACT = 'mad4b.progressive-requirements.v1';
	const PLAN_ABILITY = 'mad4b/progressive-requirements-plan';
	const DISCOVER_ABILITY = 'mad4b/progressive-requirements-discover';
	const LINK_ABILITY = 'mad4b/progressive-requirements-link';
	const MAX_GATES = 96;
	const MAX_ATTEMPT = 12;
	const MAX_EXTERNAL_HANDOFFS = 16;
	private static $providers = array();

	/** Register an operation from trusted PHP, never an MCP input callback. */
	public static function register_provider( $id, $callback ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9._-]{1,79}$/D', $id ) ||
			! is_callable( $callback ) || isset( self::$providers[ $id ] ) ) return false;
		self::$providers[ $id ] = $callback;
		return true;
	}

	public static function boot() {
		if ( ! class_exists( 'MAD4B_SCP_Progressive_Operation_Discovery', false ) )
			require_once __DIR__ . '/class-mad4b-scp-progressive-operation-discovery.php';
		self::register_provider( 'wordpress.selected_head', array( __CLASS__, 'selected_head' ) );
		self::register_provider( 'context.brand_core', array( __CLASS__, 'brand_core' ) );
		self::register_provider( 'registry.operation', array( __CLASS__, 'registered_operation' ) );
		self::register_provider( 'registry.ability', array( __CLASS__, 'registered_ability' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 39 );
	}

	private static function schema() {
		return array( 'type' => 'object', 'additionalProperties' => false,
			'required' => array( 'operation_id', 'mode' ), 'properties' => array(
				'operation_id' => array( 'type'=>'string', 'pattern'=>'^[a-z][a-z0-9._-]{1,79}$' ),
				'mode' => array( 'type'=>'string', 'enum'=>array( 'detached', 'linked' ) ),
				'attempt' => array( 'type'=>'integer', 'minimum'=>1, 'maximum'=>self::MAX_ATTEMPT ),
				'candidate_source' => array( 'type'=>'object', 'additionalProperties'=>false,
					'properties'=>array(
						'repository'=>array( 'type'=>'string', 'maxLength'=>140 ),
						'type'=>array( 'type'=>'string', 'enum'=>array('pull_request','branch','commit') ),
						'reference'=>array( 'type'=>'string', 'maxLength'=>120 ) ) ),
				'reason' => array( 'type'=>'string', 'maxLength'=>500 ),
				'target_operation_id'=>array('type'=>'string','maxLength'=>120),
				'target_ability_name'=>array('type'=>'string','maxLength'=>191),
				'intent'=>array('type'=>'string','maxLength'=>160),
				'limit'=>array('type'=>'integer','minimum'=>1,'maximum'=>50),
				'offset'=>array('type'=>'integer','minimum'=>0),
			) );
	}
	public static function register_abilities() {
		if ( ! function_exists('wp_register_ability') ) return;
		foreach ( array(
			array( self::DISCOVER_ABILITY, 'Discover Canonical Operations and Planner Variables Automatically', 'discover', true ),
			array( self::PLAN_ABILITY, 'Plan Adaptive Requirements Without Weakening Trust', 'plan', true ),
			array( self::LINK_ABILITY, 'Create Governed Pending Linked Work Handoff', 'link', false ),
		) as $item ) {
			if ( function_exists('wp_has_ability') && wp_has_ability($item[0]) ) continue;
			$schema = self::schema();
			if ( self::DISCOVER_ABILITY === $item[0] ) {
				$schema['required'] = array();
				$schema['properties'] = array(
					'intent' => array( 'type' => 'string', 'maxLength' => 160 ),
					'operation_id' => array( 'type' => 'string', 'maxLength' => 120 ),
					'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => MAD4B_SCP_Progressive_Operation_Discovery::MAX_PAGE_SIZE ),
					'offset' => array( 'type' => 'integer', 'minimum' => 0 ),
					'include_descriptor' => array('type'=>'boolean'),
					'include_routing' => array('type'=>'boolean'),
					'federated' => array('type'=>'boolean'),
					'identity' => array('type'=>'string','minLength'=>1,'maxLength'=>512),
					'group_by' => array('type'=>'string','enum'=>MAD4B_SCP_Progressive_Operation_Discovery::facet_fields()),
					'hierarchy' => array('type'=>'array','minItems'=>1,'maxItems'=>count(MAD4B_SCP_Progressive_Operation_Discovery::facet_fields()),'uniqueItems'=>true,'items'=>array('type'=>'string','enum'=>MAD4B_SCP_Progressive_Operation_Discovery::facet_fields())),
					'primary_filters' => array('type'=>'object','additionalProperties'=>false,'properties'=>array_fill_keys(MAD4B_SCP_Progressive_Operation_Discovery::facet_fields(),array('type'=>'string','maxLength'=>160))),
					'filters' => array('type'=>'object','additionalProperties'=>false,'properties'=>array_fill_keys(
						MAD4B_SCP_Progressive_Operation_Discovery::facet_fields(), array('type'=>'string','maxLength'=>160))),
				);
			}
			if ( ! $item[3] ) {
				$schema['required'][] = 'expected_plan_sha256';
				$schema['required'][] = 'confirmation';
				$schema['properties']['expected_plan_sha256'] = array('type'=>'string','pattern'=>'^[a-f0-9]{64}$');
				$schema['properties']['confirmation'] = array('type'=>'string',
					'enum'=>array('QUEUE EXACT GOVERNED WORK HANDOFF'));
			}
			wp_register_ability( $item[0], array(
				'label'=>$item[1],
				'description'=>'Adaptive prerequisites, idempotent proof reuse and optional governed handoff. No automated executor or policy downgrade.',
				'category'=>$item[3]?'mad4b-read':'mad4b-admin',
				'execute_callback'=>array(__CLASS__,$item[2]),
				'permission_callback'=>$item[3] ?
					array('MAD4B_SCP_Policy','can_read'):array(__CLASS__,'can_link'),
				'input_schema'=>$schema,
				'output_schema'=>array('type'=>'object','additionalProperties'=>true),
				'meta'=>array('public'=>false,'show_in_rest'=>false,
					'mcp'=>array('public'=>false,'type'=>'tool','surface'=>$item[3]?'read':'admin'),
					'annotations'=>array('readonly'=>$item[3],'destructive'=>!$item[3],'idempotent'=>$item[3])),
			));
		}
	}
	/** Enumerate the live registry and registered provider contracts; no execution. */
	public static function discover( $input = array() ) {
		if ( ! is_array( $input ) || array_diff( array_keys( $input ),
			array( 'intent', 'limit', 'offset', 'operation_id', 'filters', 'group_by', 'include_descriptor', 'hierarchy', 'primary_filters', 'federated', 'identity', 'include_routing' ) ) )
			return new WP_Error( 'mad4b_progressive_discovery_invalid',
				'Only bounded discovery intent and pagination may be supplied.' );
        // Internal PHP callers must observe the same bounded discovery
        // contract as the registered Ability. Reject invalid values before
        // enumerating providers or requesting any descriptor evidence.
        foreach (array('intent'=>160,'operation_id'=>120,'identity'=>512) as $key=>$max) {
            if (array_key_exists($key,$input) &&
                (!is_string($input[$key]) || strlen($input[$key])>$max || preg_match('//u',$input[$key])!==1))
                return new WP_Error('mad4b_progressive_discovery_invalid','Invalid discovery text input.');
        }
        foreach (array('include_descriptor','include_routing','federated') as $key) {
            if (array_key_exists($key,$input) && !is_bool($input[$key]))
                return new WP_Error('mad4b_progressive_discovery_invalid','Discovery flags must be boolean.');
        }
        if ((array_key_exists('offset',$input) && (!is_int($input['offset']) || $input['offset']<0))
            || (array_key_exists('limit',$input) && (!is_int($input['limit']) || $input['limit']<1
                || $input['limit']>MAD4B_SCP_Progressive_Operation_Discovery::MAX_PAGE_SIZE)))
            return new WP_Error('mad4b_progressive_discovery_invalid','Invalid discovery page bounds.');
		$fields=MAD4B_SCP_Progressive_Operation_Discovery::facet_fields();
		$filters=$input['filters']??array();$group=$input['group_by']??'';
		if(!is_array($filters)||array_diff(array_keys($filters),$fields)||!is_string($group)||($group!==''&&!in_array($group,$fields,true)))
			return new WP_Error('mad4b_progressive_filter_invalid','Invalid catalog classification filter.');
		$primary=$input['primary_filters']??array();
		if(!is_array($primary)||array_diff(array_keys($primary),$fields)) return new WP_Error('mad4b_progressive_filter_invalid','Invalid primary facet.');
		foreach($primary as $value) if(!is_string($value)||strlen($value)>160) return new WP_Error('mad4b_progressive_filter_invalid','Invalid primary facet value.');
		$hierarchy=$input['hierarchy']??array();
		if(!is_array($hierarchy)||array_values($hierarchy)!==$hierarchy||count($hierarchy)>count($fields)||($hierarchy&&$group!==''))
			return new WP_Error('mad4b_progressive_hierarchy_invalid','Select a unique ordered hierarchy or a single grouping.');
		foreach($hierarchy as $field) if(!is_string($field)||!in_array($field,$fields,true))
			return new WP_Error('mad4b_progressive_hierarchy_invalid','Unknown hierarchy dimension.');
		if(count(array_unique($hierarchy))!==count($hierarchy))
			return new WP_Error('mad4b_progressive_hierarchy_invalid','Duplicate hierarchy dimension.');
		foreach($filters as $value) if(!is_string($value)||strlen($value)>160)
			return new WP_Error('mad4b_progressive_filter_invalid','Invalid catalog classification value.');
        $identity=$input['identity']??'';
        if(!is_string($identity)||strlen($identity)>512||($identity!==''&&true!==($input['federated']??false)))
            return new WP_Error('mad4b_progressive_identity_invalid','Exact identity lookup requires federated discovery.');
        $routing=true===($input['include_routing']??false);
        $batch_routing=$routing&&$identity===''&&true===($input['federated']??false)&&
            ($filters['source']??'')==='company_router_operations';
        if($routing&&((!$batch_routing&&$identity==='')||$group!==''||$hierarchy))
            return new WP_Error('mad4b_progressive_routing_identity_required','Routing preview requires exact identity or the original company operation source, without grouping.');
		$catalog = MAD4B_SCP_Progressive_Operation_Discovery::catalog( self::$providers );
		if ( is_wp_error( $catalog ) ) return $catalog;
		if (true===($input['federated']??false)) $catalog=MAD4B_SCP_Progressive_Operation_Discovery::federated_catalog($catalog);
		$query = (string) ( $input['intent'] ?? $input['operation_id'] ?? '' );
		$result = MAD4B_SCP_Progressive_Operation_Discovery::select(
			$catalog, $query, $input['limit'] ?? null, $input['offset'] ?? 0, $filters, $group, $hierarchy, $primary, $identity );
        $routing_counts=array();
        $scope_previews=array();$scope_preview_requests=0;
        $routing_transports=array();
        $routing_epochs=array();
        $qualification_counts=array();
        $admission=null;
        $provider_review=true===($input['federated']??false)&&true===($input['include_descriptor']??false)
            &&class_exists('MAD4B_SCP_Policy',false)&&MAD4B_SCP_Policy::can_admin()===true;
        $provider_cert_cache=array();
        if(true===($input['federated']??false)&&($routing||true===($input['include_descriptor']??false))
            &&class_exists('MAD4B_SCP_Policy',false)&&MAD4B_SCP_Policy::can_admin()===true
            &&class_exists('MAD4B_SCP_Servers',false)&&class_exists('MAD4B_SCP_Server_Registration_Evidence',false)){
            try{$admission=MAD4B_SCP_Servers::registration_status();}catch(Throwable $e){}
        }
		foreach ( $result['results'] as &$row ) {
            if ( '' !== $group || $hierarchy ) continue;
            if(is_array($admission)){
                $reference=isset($row['target_ability_name'])?'target_ability':(isset($row['related_ability'])?
                    (($row['capability_family']??'')==='company_site_operations'?'planning_interface':'related_ability'):'declared_executor');
                $exact=$row['target_ability_name']??$row['related_ability']??$row['executor']??'';
                if(is_string($exact)&&$exact!==''){
                    $row['catalog_admission_evidence']=MAD4B_SCP_Server_Registration_Evidence::observe_ability_admission($exact,$admission);
                    $row['catalog_admission_reference']=array('ability_name'=>$exact,'relation'=>$reference,
                        'operation_admission_proven'=>false,'authorizing'=>false);
                }
            }
            if(!empty($row['discovery_only'])){
                if($provider_review&&($row['capability_family']??'')==='runtime_adapter_declarations')
                    $row['provider_certification_evidence']=self::provider_certification_observation($row,$provider_cert_cache);
                if($routing){
                    $row['routing_preview']=self::routing_preview($row,null,$scope_previews,$scope_preview_requests);
                    if($batch_routing){
                        $plan=$row['routing_preview']['original_route_plan']??array();
                        $state=$plan['state']??'ORIGINAL_ROUTER_PREFLIGHT_REQUIRED';
                        $routing_counts[$state]=($routing_counts[$state]??0)+1;
                        $lane=$plan['transport_candidate']??'none';
                        $routing_transports[$lane]=($routing_transports[$lane]??0)+1;
                        $qualification=$row['routing_preview']['qualification_order']['state']??'NO_PROVIDER_CANDIDATE';
                        $qualification_counts[$qualification]=($qualification_counts[$qualification]??0)+1;

                        if(is_int($plan['projection_expires_epoch']??null))
                            $routing_epochs[$plan['projection_expires_epoch']]=true;
                    }
                }
                continue;
            }
            $descriptor=null;
			if ($routing||true===($input['include_descriptor']??false)) {
				$name=(string)($row['executor']??'');
				$row['descriptor_evidence']=array('state'=>'UNAVAILABLE','authorizing'=>false);
				if($name!==''&&class_exists('MAD4B_SCP_Capability_Descriptor_Registry',false)) try {
					$d=MAD4B_SCP_Capability_Descriptor_Registry::describe($name);
					if(is_array($d)&&($d['ability_name']??'')===$name&&($d['authority_snapshot_is_grant']??null)===false) {
                    $descriptor=$d;
						$row['descriptor_evidence']=array('state'=>'STRUCTURAL_DESCRIPTOR_OBSERVED','execution_provider'=>$d['execution_provider']??'','execution_lane'=>$d['execution_lane']??'','descriptor_sha256'=>$d['descriptor_sha256']??'','authorizing'=>false);
                    $row['descriptor_evidence']['ability_name']=$name;
                    foreach(array('input_schema_sha256','classification_sha256') as $field){
                        $value=$d[$field]??null;
                        $row['descriptor_evidence'][$field]=is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)?$value:null;
                    }
                    $row['descriptor_evidence']['functional_equivalence_proven']=false;
                    $row['descriptor_evidence']['operation_admission_proven']=false;
                }
				} catch(Throwable $e) {}
			}
            if($routing)$row['routing_preview']=self::routing_preview($row,$descriptor,$scope_previews,$scope_preview_requests);
			$row['planner_inputs'] = MAD4B_SCP_Progressive_Operation_Discovery::planner_variables(
				(string) ( $row['planner'] ?? '' ) );
		}
		unset( $row );
        if($routing&&$scope_preview_requests>0) $result['scope_preflight_observation']=array(
            'scope'=>'current_request_returned_page','representation_count'=>$scope_preview_requests,
            'unique_scope_operation_count'=>count($scope_previews),
            'reused_preview_count'=>$scope_preview_requests-count($scope_previews),
            'authorizing'=>false,'execution_performed'=>false);
        if($batch_routing){
            $result['auto_selection']=null;$result['unambiguous']=false;
            ksort($routing_counts);ksort($routing_transports);ksort($qualification_counts);
            $result['routing_matrix']=array('scope'=>'returned_page','match_count'=>$result['match_count'],
                'evaluated_count'=>array_sum($routing_counts),'state_counts'=>$routing_counts,
                'transport_candidate_counts'=>$routing_transports,'qualification_state_counts'=>$qualification_counts,'complete_for_query'=>array_sum($routing_counts)===$result['match_count'],
                'projection_expiry_count'=>count($routing_epochs),'authorizing'=>false,
                'execution_performed'=>false,'operation_admission_required'=>true);
        }
        if(true===($input['federated']??false)&&($routing||true===($input['include_descriptor']??false))&&$group===''&&!$hierarchy)
            $result['provider_qualification_matrix']=self::provider_qualification_matrix($result['results'],$result['match_count']);
		$result['canonical_registry_sha256'] = $catalog['catalog_sha256'];
		if(isset($catalog['source_coverage'])) { $result['source_coverage']=$catalog['source_coverage'];$result['complete_external_coverage_proven']=false; }
		if(isset($catalog['identity_graph'])) $result['identity_graph']=$catalog['identity_graph'];
        $context=defined('WP_CLI')&&WP_CLI?'wp_cli':'wordpress_request';
        $isolation=array();
        if(class_exists('MAD4B_SCP_MCP_Request_Scope',false))try{
            $scope=MAD4B_SCP_MCP_Request_Scope::status();
            if(($scope['current_request_is_protocol_hotpath']??false)===true)$context='mcp_protocol_hotpath';
            foreach(array('protocol_core_rest_isolation_evaluated','protocol_external_rest_isolation_evaluated',
                'protocol_external_rest_callbacks_removed_count','protocol_external_rest_scan_truncated') as $key)
                if(isset($scope[$key])&&(is_bool($scope[$key])||is_int($scope[$key])))$isolation[$key]=$scope[$key];
        }catch(Throwable $e){}
        $result['catalog_observation']=array('context'=>$context,'scope'=>'current_runtime_request',
            'cross_context_completeness_proven'=>false,'isolation_observation'=>$isolation,
            'authorizing'=>false);
        if($context==='mcp_protocol_hotpath'&&true===($input['federated']??false)&&
            class_exists('MAD4B_Company_Environment_Registry_V2',false)&&MAD4B_Company_Environment_Registry_V2::admin()){
            $path='/run/mad4b-native-abilities/wpcli-catalog-context.json';
            $record=null;
            if(is_file($path)&&!is_link($path)&&is_readable($path)&&fileowner($path)===0&&(fileperms($path)&0022)===0)
                $record=json_decode(file_get_contents($path),true);
            $result['catalog_observation']['wp_cli_comparison']=self::compare_context_observation($catalog['operations'],$record);
        }
		$result['read_only'] = true;
		$result['authorizing'] = false;
		return $result;
	}

    /** Read only the original certification engine for exact reviewed policy references. */
    private static function provider_certification_observation(array $row,array &$cache):array {
        $out=array('state'=>'NO_EXACT_POLICY_REFERENCE','capabilities'=>array(),
            'functional_equivalence_proven'=>false,'operation_admission_proven'=>false,'authorizing'=>false);
        if(($row['provider_policy_state']??'')!=='REVIEWED_POLICY_OVERLAY')return $out;
        foreach($row['provider_policy_references']??array() as $ref){
            $provider=$ref['provider_id'];$cap=$ref['capability_id'];$ability=$row['related_ability'];
            $key=serialize(array($provider,$cap,$ability));
            if(!array_key_exists($key,$cache)){
                $item=$ref+array('ability'=>$ability,'state'=>'ORIGINAL_CERTIFICATION_UNAVAILABLE','authorizing'=>false);
                try{
                    $result=MAD4B_SCP_Provider_Compatibility_Certification::capability_certification($ref+array('ability'=>$ability));
                    $c=$result['capabilities'][$cap]??null;
                    if(($result['contract']??'')==='mad4b.provider-capability-certification-result.v1'&&
                        ($result['provider_id']??'')===$provider&&($result['authorizing']??null)===false&&
                        ($result['read_only']??null)===true&&is_array($c)&&($c['capability_id']??'')===$cap&&
                        in_array($ability,$c['abilities']??array(),true)){
                        $item['state']='ORIGINAL_CERTIFICATION_OBSERVED';
                        foreach(array('certification_level','certification_source','activation_stage','risk') as $field){
                            $v=$c[$field]??null;$item[$field]=is_string($v)&&preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$v)?$v:null;
                        }
                        foreach(array('structural_compatible','artifact_authority_bound','read_eligible','write_eligible') as $field)
                            $item[$field]=is_bool($c[$field]??null)?$c[$field]:null;
                        foreach(array('behavioral_verified','rollback_verified') as $field)
                            $item[$field]=is_bool($c['behavioral_evidence'][$field]??null)?$c['behavioral_evidence'][$field]:null;
                        foreach(array('capability_contract_digest'=>$c['capability_contract_digest']??null,
                            'runtime_artifact_fingerprint'=>$result['artifact']['runtime_artifact_fingerprint']??null) as $field=>$v)
                            $item[$field]=is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)?$v:null;
                        $item['behavioral_receipt_observation']=self::behavioral_receipt_observation($item,$c['behavioral_evidence']??null);
                    }
                }catch(Throwable $e){}
                $cache[$key]=$item;
            }
            $out['capabilities'][]=$cache[$key];
        }
        if($out['capabilities'])$out['state']='EXACT_POLICY_REFERENCES_EVALUATED';
        return $out;
    }

    /** The original public receipt is capability-scoped, not an exact operation or parity receipt. */
    private static function behavioral_receipt_observation(array $item,$evidence):array {
        $out=array('state'=>'NOT_OBSERVED','scope'=>'provider_capability_artifact_contract',
            'exact_ability_effect_proven'=>false,'cross_provider_parity_proven'=>false,'authorizing'=>false);
        if(!is_array($evidence)||($evidence['contract']??'')!=='mad4b.provider-behavioral-evidence.v1')return $out;
        if(($evidence['authorizing']??null)!==false||($evidence['activation_granted']??null)!==false||
            ($evidence['mutation_granted']??null)!==false||($evidence['provider_id']??null)!==$item['provider_id']||
            ($evidence['capability_id']??null)!==$item['capability_id']){
            $out['state']='EVIDENCE_SCOPE_MISMATCH';return $out;
        }
        $state=$evidence['state']??'';
        if(in_array($state,array('not_applicable','artifact_authority_required','blocked','missing','unverified'),true)){
            $out['state']=strtoupper($state);return $out;
        }
        $receipt=$evidence['accepted_receipt']??null;
        $artifact=$item['runtime_artifact_fingerprint']??null;$contract=$item['capability_contract_digest']??null;
        if($state!=='verified'||!is_string($artifact)||!is_string($contract)||
            ($evidence['artifact_fingerprint']??null)!==$artifact||($evidence['capability_contract_digest']??null)!==$contract||
            ($evidence['behavioral_verified']??null)!==true||!is_array($receipt)||
            ($receipt['behavioral_verified']??null)!==true||!is_bool($receipt['rollback_verified']??null)||
            ($evidence['rollback_verified']??null)!==$receipt['rollback_verified']||
            !is_string($receipt['evidence_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$receipt['evidence_digest'])||
            !is_int($receipt['issued_at']??null)||!is_int($receipt['expires_at']??null)||
            $receipt['issued_at']<=0||$receipt['issued_at']>time()+60||$receipt['expires_at']<=$receipt['issued_at']){
            $out['state']='EVIDENCE_SCOPE_MISMATCH';return $out;
        }
        if($receipt['expires_at']<time()){$out['state']='EXPIRED';return $out;}
        $out['state']='ORIGINAL_CAPABILITY_RECEIPT_OBSERVED';
        foreach(array('evidence_digest','issued_at','expires_at','rollback_verified') as $field)$out[$field]=$receipt[$field];
        return $out;
    }

    /** Summarize existing evidence, never promote a representation to an executor.
     * Counts describe returned catalog rows, not unique providers or operations.
     * Keep admission observations partitioned by exact reference role and server.
     */
    private static function provider_qualification_matrix(array $rows,int $matched):array {
        $out=array('scope'=>'returned_page','match_count'=>$matched,'evaluated_count'=>count($rows),
            'complete_for_query'=>count($rows)===$matched,'source_counts'=>array(),
            'descriptor_state_counts'=>array(),'routing_state_counts'=>array(),
            'company_preflight_state_counts'=>array(),'admission_reference_counts'=>array(),
            'admission_server_state_counts_by_reference'=>array(),
            'functional_equivalence_proven'=>false,'operation_admission_proven'=>false,
            'authorizing'=>false,'execution_performed'=>false);
        $certifications=array();$cert_reviewed_rows=0;$cert_reference_count=0;
        $increment=static function(array &$counts,$state){
            if(!is_string($state)||!preg_match('/^[a-zA-Z0-9_.-]{1,160}$/D',$state))$state='UNRECOGNIZED';
            $counts[$state]=($counts[$state]??0)+1;
        };
        foreach($rows as $row){
            $increment($out['source_counts'],$row['capability_family']??'UNOBSERVED');
            $increment($out['descriptor_state_counts'],$row['descriptor_evidence']['state']??
                (!empty($row['discovery_only'])?'DISCOVERY_ONLY':'NOT_OBSERVED'));
            $increment($out['routing_state_counts'],$row['routing_preview']['state']??'NOT_OBSERVED');
            if(isset($row['routing_preview']['qualification_order']['state']))
                $increment($out['company_preflight_state_counts'],$row['routing_preview']['qualification_order']['state']);
            if(isset($row['provider_certification_evidence'])){
                ++$cert_reviewed_rows;
                foreach($row['provider_certification_evidence']['capabilities'] as $c){
                    ++$cert_reference_count;
                    $key=serialize(array($c['provider_id'],$c['capability_id'],$c['ability']));
                    $certifications[$key]=$c;
                }
            }
            $reference=$row['catalog_admission_reference']['relation']??'NOT_OBSERVED';
            $increment($out['admission_reference_counts'],$reference);
            if(!in_array($reference,array('target_ability','declared_executor','planning_interface','related_ability'),true))continue;
            foreach($row['catalog_admission_evidence']['servers']??array() as $server=>$evidence){
                if(!is_string($server)||!preg_match('/^mad4b-[a-z0-9-]+$/D',$server)||!is_array($evidence))continue;
                if(!isset($out['admission_server_state_counts_by_reference'][$reference][$server]))
                    $out['admission_server_state_counts_by_reference'][$reference][$server]=array();
                $increment($out['admission_server_state_counts_by_reference'][$reference][$server],$evidence['state']??'UNOBSERVED');
            }
        }
        foreach(array('source_counts','descriptor_state_counts','routing_state_counts','company_preflight_state_counts','admission_reference_counts') as $field)ksort($out[$field]);
        // Count exact reviewed tuples once, rather than counting duplicate adapter rows.
        // A common capability label only forms a comparison group, never equivalence.
        if($cert_reviewed_rows>0){
            $cert=array('reviewed_row_count'=>$cert_reviewed_rows,'reference_count'=>$cert_reference_count,
                'unique_reference_count'=>count($certifications),'state_counts'=>array(),
                'certification_level_counts'=>array(),'activation_stage_counts'=>array(),
                'behavioral_receipt_state_counts'=>array(),
                'capability_label_groups'=>array(),'functional_equivalence_proven'=>false,'authorizing'=>false);
            $groups=array();
            foreach($certifications as $c){
                $increment($cert['state_counts'],$c['state']);
                $increment($cert['certification_level_counts'],$c['certification_level']??'UNOBSERVED');
                $increment($cert['activation_stage_counts'],$c['activation_stage']??'UNOBSERVED');
                $increment($cert['behavioral_receipt_state_counts'],$c['behavioral_receipt_observation']['state']??'NOT_OBSERVED');
                $cap=$c['capability_id'];
                if(!isset($groups[$cap]))$groups[$cap]=array('providers'=>array(),'reference_count'=>0,'observed_count'=>0,'contract_digests'=>array());
                $g=&$groups[$cap];$g['providers'][$c['provider_id']]=true;++$g['reference_count'];
                if($c['state']==='ORIGINAL_CERTIFICATION_OBSERVED'){
                    ++$g['observed_count'];
                    if(is_string($c['capability_contract_digest']??null))$g['contract_digests'][$c['capability_contract_digest']]=true;
                }
                unset($g);
            }
            ksort($groups);
            foreach($groups as $cap=>$g){
                $providers=array_keys($g['providers']);sort($providers,SORT_STRING);
                $cert['capability_label_groups'][]=array('capability_id'=>$cap,'provider_ids'=>$providers,
                    'reference_count'=>$g['reference_count'],'observed_count'=>$g['observed_count'],
                    'distinct_observed_contract_digest_count'=>count($g['contract_digests']),
                    'functional_equivalence_proven'=>false);
            }
            foreach(array('state_counts','certification_level_counts','activation_stage_counts','behavioral_receipt_state_counts') as $field)ksort($cert[$field]);
            $out['provider_certification_summary']=$cert;
        }
        ksort($out['admission_server_state_counts_by_reference']);
        foreach($out['admission_server_state_counts_by_reference'] as &$servers){ksort($servers);foreach($servers as &$states)ksort($states);unset($states);}unset($servers);
        return $out;
    }

    /** Compare opaque exact identity hashes; do not expose isolated routes or grant access. */
    public static function compare_context_observation(array $rows,$record){
        $out=array('state'=>'UNAVAILABLE','authorizing'=>false,'cross_context_completeness_proven'=>false);
        if(!is_array($record)||($record['contract']??'')!=='mad4b.catalog-context-observation.v1'||
            ($record['context']??'')!=='wp_cli'||($record['authorizing']??null)!==false||
            ($record['state']??'')!=='OBSERVED'||!is_int($record['observed_at']??null)||
            !is_array($record['identities']??null))return $out;
        if($record['observed_at']>time()+60||time()-$record['observed_at']>1200){
            $out['state']='STALE_OBSERVATION';return $out;
        }
        $current=array('wordpress_abilities_runtime'=>array(),'rest_routes'=>array());
        foreach($rows as $row){
            $source=$row['capability_family']??'';
            if(isset($current[$source])&&is_string($row['id']??null))$current[$source][hash('sha256',$row['id'])]=true;
        }
        $summary=array();
        foreach($current as $source=>$now){
            $ids=$record['identities'][$source]??null;
            if(!is_array($ids)||array_values($ids)!==$ids)return $out;
            $prior=array();
            foreach($ids as $id){
                if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)||isset($prior[$id]))return $out;
                $prior[$id]=true;
            }
            $summary[$source]=array('wp_cli_count'=>count($prior),'current_count'=>count($now),
                'shared_count'=>count(array_intersect_key($prior,$now)),
                'wp_cli_only_count'=>count(array_diff_key($prior,$now)),
                'current_only_count'=>count(array_diff_key($now,$prior)),
                'union_count'=>count($prior+$now));
        }
        $out['state']='EXACT_IDENTITY_COMPARISON';$out['observed_at']=$record['observed_at'];$out['sources']=$summary;
        return $out;
    }

    /** Historical receipts are never current operation admission. */
    private static function site_receipt_observation(array $scope){
        $path='/run/mad4b-native-abilities/site-operation-receipts.json';
        if(!is_file($path)||is_link($path)||!is_readable($path)||fileowner($path)!==0||(fileperms($path)&0022)!==0)return null;
        return self::site_receipt_summary($scope,json_decode(file_get_contents($path),true));
    }
    public static function site_receipt_summary(array $scope,$record){
        if(!is_array($record)||($record['contract']??'')!=='mad4b.site-operation-receipt-observation.v1'||
            ($record['state']??'')!=='OBSERVED_HISTORICAL_RECEIPTS'||($record['authorizing']??null)!==false||
            ($record['current_execution_proven']??null)!==false||!is_int($record['observed_at']??null)||
            $record['observed_at']>time()+60||time()-$record['observed_at']>1200)return null;
        if(!is_string($scope['site_uuid']??null)||!preg_match('/^[a-f0-9-]{36}$/D',$scope['site_uuid']))return null;
        $key=$scope['company'].':'.$scope['environment'].':'.$scope['capability'].':'.$scope['site_uuid'];
        $row=$record['scopes'][$key]??array('counts'=>array(),'matched_states'=>array());
        $out=array('state'=>'HISTORICAL_RECEIPT_OBSERVATION','authorizing'=>false,
            'current_execution_proven'=>false,'observed_at'=>$record['observed_at']);
        foreach(array('counts','matched_states') as $field){
            if(!is_array($row[$field]??null))return null;
            $out[$field]=array();
            foreach($row[$field] as $name=>$count){
                if(!is_string($name)||!preg_match('/^[A-Z_]{1,80}$/D',$name)||!is_int($count)||$count<0)return null;
                $out[$field][$name]=$count;
            }
        }
        return $out;
    }

    /** Original provider planning is descriptive, not a request, receipt or permission. */
    private static function company_site_provider_preview(array $scope) {
        if(!class_exists('MAD4B_Company_Site_Operations_V1',false)||
            !MAD4B_Company_Site_Operations_V1::owner())return null;
        $op=$scope['capability'];
        if(!isset(MAD4B_Company_Site_Operations_V1::OPERATIONS[$op]))return null;
        $out=array('state'=>'ORIGINAL_PROVIDER_PLAN_UNAVAILABLE','provider'=>'company_site_operations',
            'operation'=>$op,'authorizing'=>false,'execution_performed'=>false);
        try{
            $p=MAD4B_Company_Site_Operations_V1::plan($scope['company'],$scope['environment'],$op);
            if(!is_array($p)||($p['contract']??'')!=='mad4b.company.site-operations.v1.plan'||
                ($p['company_code']??'')!==$scope['company']||($p['environment']??'')!==$scope['environment']||
                ($p['operation']??'')!==$op||($p['operation_registered']??null)!==true||
                ($p['central_execution_authorized']??null)!==false||($p['effect_executed']??null)!==false||
                ($p['credentials_returned']??null)!==false)return $out;
            $out['state']=$p['state']??'ORIGINAL_PROVIDER_PLAN_UNAVAILABLE';
            $out['requires_independent_host_local_wpcli_identity']=($p['requires_independent_host_local_wpcli_identity']??null)===true;
            $out['requires_original_site_policy']=($p['requires_original_site_policy']??null)===true;
            $out['host_local_preflight_candidate']=($p['host_local_operation_eligible_for_preflight']??null)===true;
            $out['receipt_claim']=$p['receipt_claim']??null;
            $history=self::site_receipt_observation($scope+array('site_uuid'=>$p['site_uuid']??null));
            if($history!==null)$out['historical_receipts']=$history;
        }catch(Throwable $e){}
        return $out;
    }

    /** Only exact operation mappings. A central planning observation is not execution admission. */
    private static function company_original_route_preview(array $scope) {
        $out=array('state'=>'EXACT_OPERATION_MAPPING_REQUIRED','authorizing'=>false,
            'execution_performed'=>false,'transport_candidate'=>null);
        $cap=$scope['capability'];
        if(!class_exists('MAD4B_Company_Central_Preferred_Router_V1',false)) {
            $out['state']='ORIGINAL_ROUTER_UNAVAILABLE';return $out;
        }
        try {
            if(!MAD4B_Company_Central_Preferred_Router_V1::permitted()){
                $out['state']='SOURCE_PERMISSION_REQUIRED';return $out;
            }
            // Identity read is the only alias from the environment registry.
            // Other capabilities must match a declared operation exactly.
            $op=$cap==='identity.read'?'site.identity.read':$cap;
            $declared=MAD4B_Company_Central_Preferred_Router_V1::ALLOWED_OPERATIONS;
            if(!isset($declared[$op]))return $out;
            $plan=MAD4B_Company_Central_Preferred_Router_V1::plan_for($scope['company'],$scope['environment'],$op);
            if(is_wp_error($plan)||!is_array($plan)){
                $out['state']='ORIGINAL_ROUTER_PREFLIGHT_REQUIRED';
                if(is_wp_error($plan)){
                    $code=$plan->get_error_code();
                    if(is_string($code)&&preg_match('/^mad4b_company_preferred_router_[a-z0-9_]{1,100}$/D',$code))
                        $out['original_error_code']=$code;
                }
                return $out;
            }
            if(($plan['contract']??'')!=='mad4b.company-central-preferred-router.v1.plan'||
                ($plan['company_id']??'')!==$scope['company']||($plan['environment']??'')!==$scope['environment']||
                ($plan['operation']??'')!==$op||($plan['operation_class']??'')!==$declared[$op]||
                ($plan['write_execution_authorized']??null)!==false||
                ($plan['original_operation_executed']??null)!==false||
                ($plan['original_313_receipt_issued']??null)!==false){
                $out['state']='ORIGINAL_ROUTER_EVIDENCE_MISMATCH';return $out;
            }
            $out['state']=$plan['state']??'ORIGINAL_ROUTER_PREFLIGHT_REQUIRED';
            $out['operation']=$op;
            $out['operation_class']=$declared[$op];
            $out['transport_candidate']=$plan['selected_transport']??null;
            $out['route_blocker']=$plan['route_blocker']??null;
            $binding=$plan['local_binding_candidate']??null;
            if(is_array($binding)&&($binding['authorizing']??null)===false)$out['local_binding_candidate']=$binding;
            $out['projection_expires_epoch']=$plan['projection_expires_epoch']??null;
            $out['requires_original_admission']=true;
        }catch(Throwable $e){$out['state']='ORIGINAL_ROUTER_PREFLIGHT_REQUIRED';$out['transport_candidate']=null;}
        return $out;
    }

    /** Order preflight candidates only. Historical evidence never admits dispatch. */
    public static function company_qualification_order(array $route,$site_plan){
        $out=array('state'=>'NO_PROVIDER_CANDIDATE','preferred_preflight_provider'=>null,
            'candidates'=>array(),'authorizing'=>false,'execution_performed'=>false,
            'fresh_operation_admission_required'=>true);
        $route_safe=($route['authorizing']??null)===false&&($route['execution_performed']??null)===false;
        $route_ready=in_array($route['state']??'',array('ROUTE_READY_REQUIRES_ORIGINAL_READ_ADMISSION','TRANSPORT_READY_WRITE_AUTHORITY_REQUIRED'),true);
        $transport=is_string($route['transport_candidate']??null)&&$route['transport_candidate']!=='';
        $expiry=$route['projection_expires_epoch']??null;
        $fresh=$expiry===null||(is_int($expiry)&&$expiry>=time());
        $route_reason=!$route_safe?'INVALID_NONAUTHORIZING_EVIDENCE':(!$fresh?'EXPIRED_OR_INVALID_ROUTE_PROJECTION':
            (!$route_ready?'ORIGINAL_ROUTE_NOT_READY':(!$transport?'TRANSPORT_CANDIDATE_MISSING':'PREFLIGHT_CANDIDATE')));
        $out['provider_observations']=array('original_company_router'=>array('qualification_state'=>$route_reason,
            'original_state'=>$route['state']??'UNOBSERVED','original_error_code'=>$route['original_error_code']??null,
            'authorizing'=>false));
        if($route_reason==='PREFLIGHT_CANDIDATE'){
            $out['candidates'][]=array('provider'=>'original_company_router','transport_candidate'=>$route['transport_candidate'],
                'basis'=>'ORIGINAL_ROUTE_PLAN','authorizing'=>false);
        }
        $site_safe=is_array($site_plan)&&($site_plan['authorizing']??null)===false&&($site_plan['execution_performed']??null)===false&&
            ($site_plan['provider']??'')==='company_site_operations';
        $site_ready=$site_safe&&($site_plan['state']??'')==='ENROLLED_TARGET_REQUIRES_INDEPENDENT_HOST_LOCAL_READBACK';
        $site_proofs=$site_ready&&($site_plan['host_local_preflight_candidate']??null)===true&&
            ($site_plan['requires_independent_host_local_wpcli_identity']??null)===true&&($site_plan['requires_original_site_policy']??null)===true;
        $site_reason=$site_plan===null?'PROVIDER_PLAN_NOT_OBSERVED':(!$site_safe?'INVALID_NONAUTHORIZING_EVIDENCE':
            (!$site_ready?'ORIGINAL_SITE_PROVIDER_NOT_READY':(!$site_proofs?'SITE_PREFLIGHT_REQUIREMENTS_INCOMPLETE':'PREFLIGHT_CANDIDATE')));
        $out['provider_observations']['company_site_operations']=array('qualification_state'=>$site_reason,
            'original_state'=>is_array($site_plan)?($site_plan['state']??'UNOBSERVED'):'UNOBSERVED','authorizing'=>false);
        if($site_proofs){
            $h=$site_plan['historical_receipts']??array();
            $matched=($h['state']??'')==='HISTORICAL_RECEIPT_OBSERVATION'&&($h['authorizing']??null)===false&&
                ($h['current_execution_proven']??null)===false&&is_int($h['observed_at']??null)&&
                $h['observed_at']<=time()+60&&time()-$h['observed_at']<=1200&&
                is_int($h['matched_states']['COMPLETED']??null)&&$h['matched_states']['COMPLETED']>0;
            $out['candidates'][]=array('provider'=>'company_site_operations','transport_candidate'=>null,
                'basis'=>$matched?'MATCHED_HISTORICAL_COMPLETION':'ORIGINAL_SITE_PROVIDER_PLAN','authorizing'=>false);
        }
        if(!$out['candidates'])return $out;
        $first=$out['candidates'][0];
        $out['preferred_preflight_provider']=$first['provider'];
        $out['state']=$first['basis']==='ORIGINAL_ROUTE_PLAN'?'ORIGINAL_ROUTE_PREFLIGHT_CANDIDATE':
            ($first['basis']==='MATCHED_HISTORICAL_COMPLETION'?'SITE_PROVIDER_WITH_MATCHED_HISTORY':'SITE_PROVIDER_PREFLIGHT_REQUIRED');
        return $out;
    }

    /** Structural dispatch and current-request transport evidence are separate.
     * This preview never prepares an execution receipt or evaluates a target's permission.
     */
    private static function routing_preview(array $row,$descriptor,array &$scope_previews,int &$scope_preview_requests) {
        $out=array('state'=>'DESCRIPTOR_UNAVAILABLE','authorizing'=>false,'execution_performed'=>false,
            'selected_transport'=>null,'exact_dispatch_revalidation_required'=>true);
        if(!empty($row['discovery_only'])) {
            $out['state']='DISCOVERY_ONLY';
            if(in_array($row['capability_family']??'',array('company_environments','company_router_operations','company_site_operations'),true)){
                $out['state']='COMPANY_SCOPE_REQUIRES_EXACT_OPERATION_PROOF';
                $out['scope']=array('company'=>$row['company_id'],'environment'=>$row['environment'],
                    'capability'=>$row['scope_capability']);
                $out['connection_state']=$row['connection_state'];
                $out['candidate_reported']=$row['candidate_reported']===true;
                $out['channel_observations']=$row['scope_channel_observations']??array();
                $out['remote_site_queried']=false;
                // Reuse descriptive plans only within this discover invocation.
                // The exact company/environment/operation tuple is the key;
                // row-specific connection and candidate observations stay separate.
                $key=serialize($out['scope']);
                ++$scope_preview_requests;
                if(!array_key_exists($key,$scope_previews)){
                    $route=self::company_original_route_preview($out['scope']);
                    $site=self::company_site_provider_preview($out['scope']);
                    $scope_previews[$key]=array('original_route_plan'=>$route,
                        'site_plan'=>$site,'qualification_order'=>self::company_qualification_order($route,$site));
                }
                $shared=$scope_previews[$key];
                $out['original_route_plan']=$shared['original_route_plan'];
                if($shared['site_plan']!==null)$out['site_operation_provider_plan']=$shared['site_plan'];
                $out['qualification_order']=$shared['qualification_order'];
            }
            return $out;
        }
        if(!is_array($descriptor)||!class_exists('MAD4B_SCP_Unified_Capability_Gateway',false)||
            !class_exists('MAD4B_SCP_Capability_Transport_Routing',false))return $out;
        try {
            $dispatch=MAD4B_SCP_Unified_Capability_Gateway::describe_execution($descriptor);
            $out['dispatch_state']=$dispatch['state']??'blocked';
            $out['dispatch_blocker']=$dispatch['blocker']??'';
            $out['dispatch_tool']=$dispatch['dispatch_tool']??null;
            $out['execution_lane']=$descriptor['execution_lane']??'';
            if($out['dispatch_state']!=='governed_dispatch'){
                $out['state']='DISPATCH_NOT_READY';return $out;
            }
            if($out['execution_lane']!=='read'||($descriptor['readonly']??null)!==true){
                $out['state']='EXACT_EXECUTION_PROOF_REQUIRED';return $out;
            }
            $request=MAD4B_SCP_Capability_Transport_Routing::current_request();
            // Only the existing authenticated MCP request observation is used here.
            // Other transports need their own exact evidence at preparation time.
            $choice=MAD4B_SCP_Capability_Transport_Routing::choose('read',array(
                'http_read_authenticated'=>($request['http_mcp_authenticated_current_request']??null)===true));
            $out['state']=$choice['status']??'HOLD_NO_VERIFIED_TRANSPORT';
            $out['selected_transport']=$choice['selected_transport']??null;
            $out['ranked_channels']=$choice['ranked_channels']??array();
            $out['transport_observation_only']=true;
        }catch(Throwable $e){$out['state']='ROUTING_OBSERVATION_UNAVAILABLE';$out['selected_transport']=null;}
        return $out;
    }

	/** A blocker is always a non-waivable gate unless registered by source as advisory. */
	private static function gate( $name, $ready, $policy, $phase, $dependencies = array() ) {
		return array('id'=>$name, 'ready'=>(bool)$ready,'policy'=>$policy,
			'phase'=>$phase,'dependencies'=>$dependencies);
	}
	public static function selected_head( array $input ) {
		if ( ! class_exists('MAD4B_SCP_Selected_Head_Update',false) )
			return new WP_Error('mad4b_progressive_selected_head_unavailable','Source selector unavailable.');
		$source=$input['candidate_source']??null;
		if ( ! is_array($source) || count(array_intersect(
			array('repository','type','reference'),array_keys($source)))!==3 )
			return new WP_Error('mad4b_progressive_source_required','An exact selected-head source is required.');
		$plan=MAD4B_SCP_Selected_Head_Update::plan(array(
			'candidate_source'=>$source,
			'reason'=>(string)($input['reason']??'Staging progress and exact conditional assessment'),
		));
		if ( is_wp_error($plan) ) return $plan;
		$sha=(string)($plan['source']['resolved_sha']??'');
		if ( 1!==preg_match('/^[a-f0-9]{40}$/D',$sha) )
			return new WP_Error('mad4b_progressive_source_not_verified','Exact immutable HEAD not confirmed.');
		$blockers=array_values(array_unique((array)($plan['blockers']??array())));
		$mapped=array();
		foreach($blockers as $b) {
			if(!is_string($b)||!preg_match('/^[a-z][a-z0-9_]{1,99}$/D',$b))
				return new WP_Error('mad4b_progressive_unrecognized_blocker','Unsafe unrecognized gate format.');
			$mapped[]=self::gate($b,false,'hard','before_effect');
		}
		// A package install is a one-time effect per immutable source identity,
		// NEVER a per-attempt requirement. No claimed previous success is used.
		$installed = false;
		$installed_evidence_mode = 'unverified';
		// Runtime package integrity is independent of the currently active
		// ChatGPT MCP session. Confirm the exact installed source and every
		// packaged file BEFORE turning a repeated install into a read-only no-op.
		if ( class_exists( 'MAD4B_SCP_Live_Acceptance_Observer', false ) &&
			method_exists( 'MAD4B_SCP_Live_Acceptance_Observer', 'build_provenance_status' ) ) {
			$runtime = MAD4B_SCP_Live_Acceptance_Observer::build_provenance_status();
			$target_sha = $sha;
			$installed = is_array( $runtime )
				&& ! empty( $runtime['runtime_manifest_match'] )
				&& empty( $runtime['stale'] )
				&& ! empty( $runtime['manifest_valid'] )
				&& hash_equals( $target_sha, (string) ( $runtime['source_commit_sha'] ?? '' ) )
				&& 1 === preg_match( '/^[a-f0-9]{64}$/D', (string) ( $runtime['build_fingerprint'] ?? '' ) )
				&& 1 === preg_match( '/^[a-f0-9]{64}$/D', (string) ( $runtime['package_manifest_digest'] ?? '' ) )
				&& '' !== (string) ( $runtime['artifact_identity'] ?? '' );
			if ( $installed ) $installed_evidence_mode = 'verified_live_runtime_package_files';
		}
		$mapped[]=self::gate('exact_package_proof',!empty($plan['package_identity']) &&
			!in_array('mad4b_selected_head_certified_artifact_unavailable',$blockers,true),
			'hard','before_effect');
		$mapped[]=self::gate('fresh_exact_host_authority',!in_array('exact_staging_binding_required',$blockers,true),
			'hard','before_effect');
		$mapped[]=self::gate('explicit_operation_opt_in',!in_array('selected_head_opt_in_disabled',$blockers,true),
			'hard','before_effect');
		$mapped[]=self::gate('installed_exact_head_readback',$installed,'postcondition','after_effect',
			array('exact_package_proof'));
		return array('operation_identity'=>$sha,'canonical_observation_digest'=>(string)($plan['plan_sha256']??''),
			'canonical_ready'=>!empty($plan['eligible']), 'conditions'=>$mapped,
			'effect_ability'=>MAD4B_SCP_Selected_Head_Update::APPLY_ABILITY,
			'effect_kind'=>'exact_head_install_if_not_already_installed',
			'effect_per_attempt'=>false,'package_recreation_per_attempt'=>false,
			'install_per_attempt'=>false,'already_installed_exact_head_readback'=>$installed,
			'installed_evidence_mode'=>$installed_evidence_mode,'canonical_blockers'=>$blockers,
			'operation_family'=>'plugin_install',
			'current_package_identity_readback_required'=>true);
	}
	public static function brand_core( array $input ) {
		if ( ! class_exists('MAD4B_SCP_Context_Authority',false) )
			return new WP_Error('mad4b_progressive_context_unavailable','Original Context Authority unavailable.');
		$coverage=MAD4B_SCP_Context_Authority::brand_core_coverage();
		if(!is_array($coverage))return new WP_Error('mad4b_progressive_context_invalid','Canonical coverage unavailable.');
		$gates=array();
		foreach(array('brand_strategy','tone_of_voice','editorial_guidelines') as $name)
			$gates[]=self::gate('brand_core.'.$name,
				!empty($coverage['coverage'][$name]['ready']) &&
					empty($coverage['coverage'][$name]['conflict']),'hard','before_effect');
		$state=class_exists('MAD4B_SCP_Context_Authority',false)
			? MAD4B_SCP_Context_Authority::status():array();
		$quarantine=!empty($state['quarantined_source_record_count']) ||
			!empty($state['quarantined_asset_record_count']);
		$gates[]=self::gate('no_unresolved_foreign_context',$quarantine?false:true,
			'hard','before_effect');
		return array('operation_identity'=>(string)($coverage['authority_manifest_fingerprint']??''),
			'canonical_observation_digest'=>(string)($coverage['context_fingerprint']??''),
			'canonical_ready'=>!empty($coverage['ready'])&&!$quarantine,
			'conditions'=>$gates,'effect_ability'=>'context/brand-core-control-loop',
			'effect_kind'=>'review_restore_existing_context_first',
			'effect_per_attempt'=>false,'install_per_attempt'=>false,
			'package_recreation_per_attempt'=>false,'operation_family'=>'brand_context');
	}
	/**
	 * Any operation in the governed canonical registry can participate.
	 * Planner/executor names come from the registry, never the MCP caller.
	 * Descriptor presence does NOT prove that prerequisites are satisfied.
	 */
	public static function registered_operation( array $input ) {
		if ( ! class_exists('MAD4B_SCP_Operation_Registry',false) )
			return new WP_Error('mad4b_progressive_registry_unavailable',
				'Canonical operation registry is not mounted.');
		$id=(string)($input['target_operation_id']??'');
		if(!preg_match('/^[a-z][a-z0-9._-]{1,119}$/D',$id))
			return new WP_Error('mad4b_progressive_exact_operation_required',
				'Use the registered exact operation id; arbitrary callbacks are never accepted.');
		$inventory=MAD4B_SCP_Operation_Registry::status();
		if(!is_array($inventory)||!is_array($inventory['operations']??null))
			return new WP_Error('mad4b_progressive_live_catalog_missing','Current mounted operation catalog is unavailable.');
		$verified=false;
		foreach($inventory['operations'] as $candidate) {
			if(!is_array($candidate)||($candidate['id']??'')!==$id)continue;
			$verified=!empty($candidate['descriptor_binding_ready']) &&
				true===($candidate['planner_registered']??false) &&
				true===($candidate['executor_registered']??false);
			break;
		}
		if(!$verified)
			return new WP_Error('mad4b_progressive_operation_unready',
				'Canonical planner and executor are not currently registered with verified descriptors.');
		$row=MAD4B_SCP_Operation_Registry::operation($id);
		if(is_wp_error($row))return $row;
		if(!is_array($row)||empty($row['descriptor_binding_ready']))
			return new WP_Error('mad4b_progressive_descriptor_unverified',
				'Planner and executor descriptors require canonical binding.');
		$planner=(string)($row['planner']??'');
		if(!preg_match('#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D',$planner))
			return new WP_Error('mad4b_progressive_planner_invalid',
				'Registered operation planner does not map to a recognized Ability.');
		if ( ! class_exists('MAD4B_SCP_Operation_Pipeline',false) )
			return new WP_Error('mad4b_progressive_pipeline_unavailable',
				'Canonical declarative pipeline compiler is not mounted.');
		$pipeline=MAD4B_SCP_Operation_Pipeline::compile(array('operation'=>$id));
		if(is_wp_error($pipeline))return $pipeline;
		if(!is_array($pipeline)||($pipeline['operation_id']??'')!==$id ||
			!is_array($pipeline['stages']??null))
			return new WP_Error('mad4b_progressive_pipeline_identity_mismatch',
				'Declarative compiled operation does not match selected registered descriptor.');
		$dynamic_gates=array();
		foreach($pipeline['stages'] as $stage) {
			if(!is_array($stage)||empty($stage['enabled']))continue;
			$name=preg_replace('/[^a-z0-9._-]/','_',strtolower((string)($stage['id']??'')));
			if(''===$name)continue;
			$post=in_array((string)($stage['type']??''),array('verify','readback','reconcile','compensate'),true);
			$required=!empty($stage['required']);
			$dynamic_gates[]=self::gate('pipeline.'.$name,
				true===($stage['ability_registered']??false),
				$required?'hard':'advisory',$post?'after_effect':'before_effect');
		}
		if(count($dynamic_gates)>self::MAX_GATES-5)
			return new WP_Error('mad4b_progressive_stage_limit_exceeded',
				'Registered operation has too many dynamic stages for bounded safe planning.');
		$digest=hash('sha256',json_encode(array(
			'pipeline_sha256'=>$pipeline['pipeline_sha256']??'',
			'catalog_sha256'=>$pipeline['registry_catalog_sha256']??'',
			'registered_executor'=>$row['executor']??'',
			'id'=>$id,'planner'=>$planner,
			'executor'=>$row['executor']??'',
			'descriptor_bindings'=>$row['capability_descriptor_bindings']??array(),
		),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
		return array(
			'operation_identity'=>$digest,
			'canonical_observation_digest'=>$digest,
			'canonical_ready'=>false,
			'conditions'=>array_merge($dynamic_gates,array(
				self::gate('registered_descriptor_verified',true,'hard','before_effect'),
				self::gate('exact_planner_result_verified',false,'hard','before_effect'),
				self::gate('operation_native_requirements_satisfied',false,'hard','before_effect'),
				self::gate('separate_authorized_executor_approval',false,'hard','before_effect'),
				self::gate('independent_effect_postcondition',false,'postcondition','after_effect')
			)),
			'effect_ability'=>$planner,
			'effect_kind'=>'request_registered_planner_then_governed_executor',
			'effect_per_attempt'=>false,
			'install_per_attempt'=>false,
			'package_recreation_per_attempt'=>false,
			'operation_family'=>'registered_operation',
			'registered_executor' => (string)($row['executor']??''),
			'registered_operation_id'=>$id,
		);
	}

	/**
	 * Any WordPress registered Ability can be discovered without a new static
	 * adapter. Its ORIGINAL schema and original execution policy are the
	 * authority; this observation never calls execute() or escalates rights.
	 */
	public static function registered_ability( array $input ) {
		$name=(string)($input['target_ability_name']??'');
		if(!preg_match('#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D',$name) ||
			0===strpos($name,'mad4b/progressive-requirements-'))
			return new WP_Error('mad4b_progressive_ability_name_invalid',
				'Exact separately registered native Ability required.');
		if(!function_exists('wp_get_ability'))
			return new WP_Error('mad4b_progressive_ability_registry_missing',
				'Native WordPress Abilities registry unavailable.');
		$ability=wp_get_ability($name);
		if(!is_object($ability)||!method_exists($ability,'get_input_schema'))
			return new WP_Error('mad4b_progressive_ability_unregistered',
				'Runtime Ability is not registered with an introspectable schema.');
		$schema=$ability->get_input_schema();
		if(!is_array($schema))
			return new WP_Error('mad4b_progressive_ability_schema_invalid',
				'Native Ability schema is invalid and cannot be dynamically bound.');
		$meta=method_exists($ability,'get_meta')?$ability->get_meta():array();
		$annotations=is_array($meta) && is_array($meta['annotations']??null)
			? $meta['annotations']:array();
		$readonly=true===($annotations['readonly']??false);
		$json=function_exists('wp_json_encode')?
			wp_json_encode(array('ability'=>$name,'schema'=>$schema,
				'declared_readonly'=>$readonly),
				JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):
			json_encode(array('ability'=>$name,'schema'=>$schema,
				'declared_readonly'=>$readonly),
				JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
		if(!is_string($json)||''===$json||strlen($json)>131072)
			return new WP_Error('mad4b_progressive_ability_schema_unbounded',
				'Registered ability schema is too large to safely bind.');
		$digest=hash('sha256',$json);
		return array(
			'operation_identity'=>$digest,
			'canonical_observation_digest'=>$digest,
			'canonical_ready'=>false,
			'conditions'=>array(
				self::gate('native_ability_registered',true,'hard','before_effect'),
				self::gate('native_input_schema_bound',true,'hard','before_effect'),
				self::gate('original_plugin_permission_verified',false,'hard','before_effect'),
				self::gate('exact_native_plan_accepted',false,'hard','before_effect'),
				self::gate('separate_effect_approval',false,'hard','before_effect'),
				self::gate('native_postcondition_verified',false,'postcondition','after_effect'),
			),
			'effect_ability'=>$name,
			'effect_kind'=>$readonly?'original_governed_read':'original_governed_write',
			'original_native_ability'=>$name,
			'declared_readonly'=>$readonly,
			'ability_schema_sha256'=>$digest,
			'effect_per_attempt'=>false,
			'install_per_attempt'=>false,
			'package_recreation_per_attempt'=>false,
			'operation_family'=>'runtime_registered_ability',
		);
	}

	/** Pure reducer for tests and future trusted operation providers. */
	public static function decide( array $observation, $mode='detached', $attempt=1,
		$site_identity='', $operation_id='' ) {
		$mode='linked'===$mode?'linked':'detached';
		$attempt=(int)$attempt;
		$conditions=$observation['conditions']??array();
		$errors=array();
		if(!is_array($conditions)||count($conditions)>self::MAX_GATES||
			$attempt<1||$attempt>self::MAX_ATTEMPT)$errors[]='unbounded_or_invalid_conditions';
		$ids=array();$rows=array();$pending=array();$per_attempt=array();
		foreach(array_slice(is_array($conditions)?$conditions:array(),0,self::MAX_GATES) as $item){
			if(!is_array($item)||!is_string($item['id']??null)||
				!preg_match('/^[a-z][a-z0-9._-]{1,99}$/D',(string)($item['id']??''))) {
				$errors[]='invalid_condition';continue;
			}
			$id=$item['id'];if(isset($ids[$id])){$errors[]='duplicate_condition';continue;}
			$ids[$id]=true;
			$policy=(string)($item['policy']??'hard');
			$phase=(string)($item['phase']??'before_effect');
			if(!in_array($policy,array('hard','revalidatable','advisory','postcondition'),true)
				||!in_array($phase,array('before_effect','after_effect'),true)) {
				$errors[]='unsupported_policy_or_phase';$policy='hard';$phase='before_effect';
			}
			$ready=true===($item['ready']??false);
			$dependencies=$item['dependencies']??array();
			if(!is_array($dependencies)||count($dependencies)>24){$errors[]='dependencies_invalid';$dependencies=array();}
			$row=array('id'=>$id,'policy'=>$policy,'phase'=>$phase,
				'currently_verified'=>$ready,'dependencies'=>$dependencies,
				'waived'=>false,'automatically_authorized'=>false,
				'requirement'=>'recheck_exact_authority_before_effect');
			if('advisory'===$policy) $row['requirement']='optional_advisory_can_defer';
			if('revalidatable'===$policy)$row['requirement']='reuse_if_source_unchanged_else_revalidate';
			if('postcondition'===$policy)$row['requirement']='verify_after_effect_once';
			if(!$ready){
				if('before_effect'===$phase&&'advisory'!==$policy)$pending[]=$id;
				if('before_effect'===$phase&&'advisory'===$policy)$row['deferred']=true;
				if('after_effect'===$phase)$per_attempt[]=$id;
			}
			$rows[]=$row;
		}
		foreach($rows as $row)foreach($row['dependencies'] as $dep)
			if(!is_string($dep)||!isset($ids[$dep])||$dep===$row['id'])
				$errors[]='invalid_condition_dependency';
		$identity=(string)($observation['operation_identity']??'');
		$server_digest=(string)($observation['canonical_observation_digest']??'');
		if(''===$site_identity||''===$operation_id||''===$identity||''===$server_digest)
			$errors[]='canonical_identity_missing';
		$errors=array_values(array_unique($errors));
		$preconditions_ready=empty($errors)&&!$pending&&!empty($observation['canonical_ready']);
		$no_reinstall='plugin_install'===($observation['operation_family']??'')&&
			!empty($observation['already_installed_exact_head_readback']);
		$effect_ability=(string)($observation['effect_ability']??'');
		$handoff_possible='linked'===$mode&&!$no_reinstall&&!$errors&&''!==$effect_ability&&
			(bool)preg_match('#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D',$effect_ability);
		$out=array(
			'contract'=>self::CONTRACT,'state'=>$errors?'INTEGRITY_BLOCKED':
				($no_reinstall?'ALREADY_CURRENT_READBACK':
					($preconditions_ready?'CONDITIONS_SATISFIED':'REMEDIATION_REQUIRED')),
			'operation_id'=>$operation_id,'operation_identity'=>$identity,
			'site_identity_sha256'=>hash('sha256',$site_identity),
			'canonical_observation_digest'=>$server_digest,'mode'=>$mode,'attempt'=>$attempt,
			'requirements'=>$rows,'remaining_hard_requirements'=>$pending,
			'pending_postconditions'=>$per_attempt,
			'diagnostic_errors'=>$errors,'canonical_ready'=>!empty($observation['canonical_ready']),
			'conditions_satisfied'=>$preconditions_ready,
			'effect_kind'=>(string)($observation['effect_kind']??''),
			'effect_ability'=>$effect_ability,'effect_connected'=>$handoff_possible,
			'linked_handoff_may_be_queued'=>$handoff_possible,
			'external_effect_performed'=>false,'authorization_granted'=>false,
			'install_per_retry'=>false,'package_recreation_per_retry'=>false,
			'already_installed_exact_head_verified'=>$no_reinstall,
			'skip_duplicate_install'=>$no_reinstall,
			'next_action'=>$errors?'inspect_canonical_condition_integrity':
				($no_reinstall?'verify_existing_postconditions_only':
					($pending?'remediate_only_unresolved_conditions':
						($preconditions_ready?'prepare_separate_exact_approved_effect':'inspect_current_source_evidence'))),
			'policy_downgrade_permitted'=>false,
			'production_mutation_authorized'=>false,'breakglass_authorized'=>false,
			'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false,
		);
		$out['plan_sha256']=hash('sha256',json_encode($out,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
		return $out;
	}
	private static function exact_site_identity() {
		$site=class_exists('MAD4B_SCP_Site_Profile',false) ?
			MAD4B_SCP_Site_Profile::status():array();
		$environment=is_array($site)?
			(string)($site['environment']??$site['configured_environment']??''):'';
		if(!is_array($site)||empty($site['configured'])||empty($site['origin_match'])||
			empty($site['environment_match'])||
			!in_array($environment,array('staging','development','production','local'),true) ||
			!preg_match('/^[a-f0-9-]{36}$/D',(string)($site['site_uuid']??'')) ||
			!preg_match('/^[a-f0-9]{64}$/D',(string)($site['profile_digest']??'')))
			return '';
		return (string)$site['site_uuid'].'|'.(string)$site['profile_digest'].'|'.$environment;
	}
	public static function plan( $input=array() ) {
		if(!is_array($input))return new WP_Error('mad4b_progressive_invalid_input','Object required.');
		$allowed=array('operation_id','mode','attempt','candidate_source','reason','target_operation_id','target_ability_name','intent','limit','offset');
		if(array_diff(array_keys($input),$allowed))
			return new WP_Error('mad4b_progressive_unknown_input','Unknown dynamic input is not executable.');
		$operation=(string)($input['operation_id']??'auto');
		$mode=(string)($input['mode']??'detached');
		$attempt=(int)($input['attempt']??1);
		if ( 'auto' === $operation ) {
			$intent=trim((string)($input['intent']??''));
			if ( '' === $intent )
				return new WP_Error('mad4b_progressive_auto_intent_required',
					'Describe an operation or use its exact registered identifier.');
			$matched=self::discover(array('intent'=>$intent,'limit'=>50));
			if(is_wp_error($matched))return $matched;
			if(1!==(int)$matched['match_count'] ||
				!is_array($matched['auto_selection']??null))
				return new WP_Error('mad4b_progressive_auto_ambiguous',
					'Automatic selection was not unique. Inspect discovered alternatives.',
					array('candidate_count'=>$matched['match_count']));
			$selected=$matched['auto_selection'];
			if(empty($selected['available']))
				return new WP_Error('mad4b_progressive_auto_unready',
					'Registered planner and executor descriptors must first be proven.');
			$operation=(string)$selected['selector'];
			if('registry.operation'===$operation)
				$input['target_operation_id']=(string)$selected['target_operation_id'];
			if('registry.ability'===$operation)
				$input['target_ability_name']=(string)$selected['target_ability_name'];
		}
		if(!in_array($mode,array('detached','linked'),true)
			||!isset(self::$providers[$operation])||$attempt<1||$attempt>self::MAX_ATTEMPT)
			return new WP_Error('mad4b_progressive_unregistered_operation',
				'Operation, mode or retry budget unavailable.');
		$site=self::exact_site_identity();
		if(''===$site)
			return new WP_Error('mad4b_progressive_site_identity_required',
				'Exact enrolled site identity required for portable read planning.');
		if('linked'===$mode && false===strpos($site,'|staging'))
			return new WP_Error('mad4b_progressive_link_staging_only',
				'Effectful linked planning remains restricted to governed Staging.');
		$observed=call_user_func(self::$providers[$operation],$input);
		if(is_wp_error($observed))return $observed;
		if(!is_array($observed))
			return new WP_Error('mad4b_progressive_provider_invalid','Trusted source provider must return a structured observation.');
		$decision=self::decide($observed,$mode,$attempt,$site,
			'registry.operation'===$operation ?
				$operation.':'.(string)($input['target_operation_id']??'') : $operation);
		$decision['resolved_provider']=$operation;
		$decision['resolved_operation_id']=(string)($input['target_operation_id']??$operation);
		$decision['resolved_target_operation_id']=(string)($input['target_operation_id']??'');
		$decision['resolved_target_ability_name']=(string)($input['target_ability_name']??'');
		$decision['planner_inputs']=MAD4B_SCP_Progressive_Operation_Discovery::planner_variables(
			(string)($observed['effect_ability']??''));
		return $decision;
	}
	/** No arbitrary callback dispatch: linked mode only persists a governed handoff. */
	public static function can_link( $input=null ) {
		$site=class_exists('MAD4B_SCP_Site_Profile',false)?
			MAD4B_SCP_Site_Profile::status():array();
		if(!is_array($site)||
			'staging'!==(string)($site['environment']??$site['configured_environment']??'') ||
			''===self::exact_site_identity())
			return new WP_Error('mad4b_progressive_link_staging_only',
				'Generic read-only observation is portable; linked mutation requests remain Staging-only.');
		if(!class_exists('MAD4B_SCP_Policy',false)||!MAD4B_SCP_Policy::can_admin($input)
			||!MAD4B_SCP_Policy::can_mutate())
			return new WP_Error('mad4b_progressive_admin_required','Governed administrator mutation authority required.');
		if(!class_exists('MAD4B_SCP_Authorization',false))
			return new WP_Error('mad4b_progressive_authorization_missing','No central mutation authority.');
		return MAD4B_SCP_Authorization::authorize_mutation(self::LINK_ABILITY,
			'mad4b-admin','core',is_array($input)?$input:array());
	}
	public static function link( $input=array() ) {
		if(!is_array($input) || 'linked'!==($input['mode']??'') ||
			'QUEUE EXACT GOVERNED WORK HANDOFF'!==($input['confirmation']??''))
			return new WP_Error('mad4b_progressive_confirmation_required','Approved linked handoff input required.');
		$site_identity=self::exact_site_identity();
		if(''===$site_identity || false===strpos($site_identity,'|staging'))
			return new WP_Error('mad4b_progressive_link_staging_only',
				'The read-only dynamic catalog is portable but this mutation handoff is Staging-only.');
		$expected=(string)($input['expected_plan_sha256']??'');
		$plan_input=$input;unset($plan_input['expected_plan_sha256'],$plan_input['confirmation']);
		$plan=self::plan($plan_input);
		if(is_wp_error($plan))return $plan;
		if(!preg_match('/^[a-f0-9]{64}$/D',$expected)
			||!hash_equals($plan['plan_sha256'],$expected)
			||empty($plan['linked_handoff_may_be_queued']))
			return new WP_Error('mad4b_progressive_handoff_stale','Only a fresh exact linked plan may be queued.');
		if(!class_exists('MAD4B_SCP_Audit',false))
			return new WP_Error('mad4b_progressive_audit_required','Independent audit unavailable.');
		$audit=MAD4B_SCP_Audit::storage_status();
		if(!is_array($audit)||empty($audit['ready']))
			return new WP_Error('mad4b_progressive_audit_unready','Audit must be ready before handoff.');
		$bound_key=hash('sha256',$plan['operation_id'].'|'.$plan['operation_identity'].'|'.$plan['site_identity_sha256']);
		$key='mad4b_scp_progressive_handoff_'.substr($bound_key,0,24);
		$record=array('contract'=>'mad4b.progressive-linked-handoff.v1',
			'plan_sha256'=>$plan['plan_sha256'],
			'operation_id'=>$plan['operation_id'],
			'operation_identity'=>$plan['operation_identity'],
			'site_identity_sha256'=>$plan['site_identity_sha256'],
			'effect_ability'=>$plan['effect_ability'],
			'remaining_hard_requirements'=>$plan['remaining_hard_requirements'],
			'state'=>'pending_separate_effect_approval','queued_at'=>time(),
			'execution_authorized'=>false,'production_allowed'=>false);
		if(!function_exists('add_option')||!add_option($key,$record,'','no')) {
			$existing=function_exists('get_option')?get_option($key,array()):array();
			if(!is_array($existing) ||
				($existing['operation_identity']??'')!==$plan['operation_identity'] ||
				($existing['site_identity_sha256']??'')!==$plan['site_identity_sha256'])
				return new WP_Error('mad4b_progressive_handoff_conflict','Another exact operation owns this handoff.');
			return array('state'=>($existing['plan_sha256']??'')===$plan['plan_sha256']?
					'already_queued':'queued_plan_stale_reconciliation_required',
				'plan_sha256'=>(string)($existing['plan_sha256']??''),
				'current_plan_sha256'=>$plan['plan_sha256'],
				'fresh_governed_approval_required_for_effect'=>true,
				'effect_executed'=>false,'mutation_performed'=>false);
		}
		$audit_result=MAD4B_SCP_Audit::record('mad4b/progressive-handoff',
			array('plan_sha256'=>$plan['plan_sha256'],'operation'=>$plan['operation_id'],
				'effect_ability'=>$plan['effect_ability'],
				'pending_requirements_count'=>count($plan['remaining_hard_requirements']),
				'performed_under_separate_mutation_authority'=>true),'ok');
		if(is_wp_error($audit_result)||false===$audit_result){
			if(function_exists('delete_option'))delete_option($key);
			return new WP_Error('mad4b_progressive_handoff_audit_failed','Handoff rolled back after failed audit.');
		}
		return array('contract'=>'mad4b.progressive-linked-handoff.v1',
			'state'=>'pending_separate_effect_approval',
			'plan_sha256'=>$plan['plan_sha256'],
			'condition_waivers_granted'=>0,'effect_executed'=>false,
			'pending_handoff_recorded'=>true,'mutation_performed'=>true,
			'requires_fresh_governed_effect_approval'=>true,
			'production_mutation_authorized'=>false);
	}
}
