<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MAD4B_SCP_Acceptance_Runner {
	const CONTRACT = 'mad4b.acceptance-run.v1';
	private $registry;
	private $planner;
	private $reducer;

	public function __construct( MAD4B_SCP_Acceptance_Provider_Registry $registry, MAD4B_SCP_Acceptance_Planner $planner, MAD4B_SCP_Acceptance_Verdict_Reducer $reducer ) {
		$this->registry = $registry;
		$this->planner = $planner;
		$this->reducer = $reducer;
	}

	public function run( $input ) {
		$plan = $this->planner->plan( $input );
		if ( 'ready' !== (string) ( isset( $plan['state'] ) ? $plan['state'] : '' ) ) return $this->blocked_from_plan( $plan );
		$provider = $this->registry->resolve( $plan['provider_id'] );
		if ( ! $provider ) return $this->blocked_from_plan( $plan, array( 'provider_unavailable_after_plan' ) );
        if($provider['contract']!==$plan['provider_contract'])return $this->blocked_from_plan($plan,array('provider_contract_changed_after_plan'));
        $profile_sha=$plan['provider_plan']['profile_sha256']??null;
        if(array_key_exists('profile_sha256',$plan['provider_plan'])&&(!is_string($profile_sha)||!preg_match('/^[a-f0-9]{64}$/D',$profile_sha)))return $this->blocked_from_plan($plan,array('provider_plan_profile_digest_invalid'));
		$request = array( 'profile_id' => $plan['profile_id'], 'suite' => $plan['suite'] );
        $before=$this->observation_snapshot($provider['run_callback']);
        try { $evidence = call_user_func( $provider['run_callback'], $request ); }
        catch ( Throwable $error ) { return $this->blocked_from_plan( $plan, array( 'provider_run_exception' ), $this->callback_observation($before,$this->observation_snapshot($provider['run_callback'])) ); }
        $observation=$this->callback_observation($before,$this->observation_snapshot($provider['run_callback']));
		if ( ! is_array( $evidence ) ) return $this->blocked_from_plan( $plan, array( 'provider_evidence_invalid' ), $observation );
		$authority_violation = $this->authority_violation( $evidence );
		if ( $authority_violation ) return $this->blocked_from_plan( $plan, $authority_violation, $observation );
		if ( $provider['provider_id'] !== $this->clean_id( isset( $evidence['provider_id'] ) ? $evidence['provider_id'] : '' ) ) return $this->blocked_from_plan( $plan, array( 'provider_evidence_identity_mismatch' ), $observation );
		if ( $provider['contract'] !== (string) ( isset( $evidence['contract'] ) ? $evidence['contract'] : '' ) ) return $this->blocked_from_plan( $plan, array( 'provider_evidence_contract_mismatch' ), $observation );
		if ( $plan['profile_id'] !== $this->clean_id( isset( $evidence['profile_id'] ) ? $evidence['profile_id'] : '' ) ) return $this->blocked_from_plan( $plan, array( 'provider_evidence_profile_mismatch' ), $observation );
		$evidence_digest = isset( $evidence['plan_digest'] ) ? strtolower( (string) $evidence['plan_digest'] ) : '';
		if ( '' !== (string) $plan['plan_digest'] && ! hash_equals( (string) $plan['plan_digest'], $evidence_digest ) ) return $this->blocked_from_plan( $plan, array( 'provider_evidence_plan_mismatch' ), $observation );
        if($profile_sha!==null&&($evidence['profile_sha256']??null)!==$profile_sha)return $this->blocked_from_plan($plan,array('provider_evidence_profile_digest_mismatch'),$observation);
		// The requested suite comes from the trusted plan, not provider evidence.
		$evidence['requested_suite'] = $plan['suite'];
		$result = $this->reducer->reduce( $evidence );
		return array(
			'contract' => self::CONTRACT,
			'provider_id' => $provider['provider_id'],
			'provider_contract' => $provider['contract'],
			'profile_id' => $plan['profile_id'],
			'suite' => $plan['suite'],
			'plan_digest' => isset( $plan['plan_digest'] ) ? $plan['plan_digest'] : '',
			'provider_evidence' => $evidence,
            'callback_observation'=>$observation,
            'observation_coverage'=>$this->observation_coverage($plan,$observation,$result['overall_evidence_status']??'UNKNOWN'),
			'result' => $result,
			'authority' => $this->authority(),
			'effects' => $this->effects(),
			'authorizing' => false,
			'read_only' => true,
		);
	}

    /** A descriptive envelope; never an independent receipt or permission decision. */
    private function observation_coverage(array $plan,$observation,$result_state) {
        $rows=array('database_counter'=>($observation['state']??null)==='native_counter_delta_observed',
            'sql_shape'=>($observation['query_log_observation']['state']??null)==='matching_logged_row_delta',
            'http_events'=>($observation['http_event_observation']['state']??null)==='native_action_counter_delta_observed',
            'callback_source'=>in_array($observation['source_file_observation']['state']??null,array('source_content_match','source_content_changed'),true));
        $signals=array();
        if(($observation['query_log_observation']['shape_counts']['write_shaped']??0)>0)$signals[]='write_shaped_sql_observed';
        if(($observation['http_event_observation']['event_count']??0)>0)$signals[]='http_debug_events_observed';
        if(in_array($observation['source_file_observation']['state']??null,array('source_content_changed','source_identity_changed'),true))$signals[]='callback_source_change_observed';
        $profile=$plan['provider_plan']['profile_sha256']??null;
        $profile=is_string($profile)&&preg_match('/^[a-f0-9]{64}$/D',$profile)?$profile:null;
        $out=array('contract'=>'mad4b.acceptance-observation-coverage.v1','scope'=>'provider_run_callback_only',
            'provider_id'=>$plan['provider_id']??'','provider_contract'=>$plan['provider_contract']??'',
            'profile_id'=>$plan['profile_id']??'','planned_profile_sha256'=>$profile,'suite'=>$plan['suite']??'',
            'plan_digest'=>$plan['plan_digest']??'','acceptance_evidence_status'=>$result_state,
            'state'=>is_array($observation)?'SCOPED_OBSERVATIONS_ONLY':'CALLBACK_NOT_OBSERVED',
            'observation_sources'=>$rows,'observed_source_count'=>count(array_filter($rows)),
            'observation_source_count'=>count($rows),'signals'=>$signals,
            'conformance_gaps'=>array('independent_database_effect_observation_missing','independent_external_effect_observation_missing','independent_filesystem_effect_observation_missing','exact_ability_artifact_and_output_binding_missing','independent_signed_receipt_missing'),
            'independent_effect_observation_verified'=>false,'conformance_receipt_eligible'=>false,'authorizing'=>false);
        return $out;
    }

    /** Passive native wpdb counter only. No query logging or effect proof. */
    private function query_counter_snapshot() {
        global $wpdb;
        if(!is_object($wpdb)||!isset($wpdb->num_queries)||!is_int($wpdb->num_queries)||$wpdb->num_queries<0)return null;
        return array('object'=>$wpdb,'count'=>$wpdb->num_queries,'log'=>$this->query_log_snapshot($wpdb));
    }

    /** Inspect only pre-existing native query rows, with bounded work and no SQL output. */
    private function query_log_snapshot($wpdb) {
        if(!isset($wpdb->queries)||!is_array($wpdb->queries)||count($wpdb->queries)>400)return null;
        $hashes=array();$shapes=array();$bytes=0;
        foreach($wpdb->queries as $row){
            if(!is_array($row)||!is_string($row[0]??null))return null;
            $sql=$row[0];$bytes+=strlen($sql);if($bytes>1048576)return null;
            $hashes[]=hash('sha256',$sql);
            $shape='unknown';
            if(preg_match('/^\s*([A-Za-z]+)\b/',$sql,$m)){
                $verb=strtoupper($m[1]);
                if(in_array($verb,array('INSERT','UPDATE','DELETE','REPLACE','CREATE','ALTER','DROP','TRUNCATE','RENAME'),true))$shape='write_shaped';
                elseif(in_array($verb,array('SELECT','SHOW','DESCRIBE','DESC','EXPLAIN'),true))$shape='read_shaped';
            }
            $shapes[]=$shape;
        }
        return array('hashes'=>$hashes,'shapes'=>$shapes);
    }

    private function query_log_window($before,$after,$delta) {
        $out=array('state'=>'log_unavailable_or_outside_budget','scope'=>'native_logged_sql_shape_only','matched_row_count'=>null,'shape_counts'=>null,'raw_sql_returned'=>false,'effect_absence_proven'=>false);
        if(!is_array($before)||!is_array($after))return $out;
        $n=count($before['hashes']);$m=count($after['hashes']);
        if($m-$n!==$delta||array_slice($after['hashes'],0,$n)!==$before['hashes']){$out['state']='log_continuity_or_count_mismatch';return $out;}
        $counts=array('read_shaped'=>0,'write_shaped'=>0,'unknown'=>0);
        foreach(array_slice($after['shapes'],$n) as $shape)++$counts[$shape];
        $out['state']='matching_logged_row_delta';$out['matched_row_count']=$delta;$out['shape_counts']=$counts;
        return $out;
    }

    /** Native action counts describe hook activity, not successful network requests. */
    private function observation_snapshot($callback) {
        $http=null;
        if(function_exists('did_action')){
            $count=did_action('http_api_debug');
            if(is_int($count)&&$count>=0)$http=$count;
        }
        return array('db'=>$this->query_counter_snapshot(),'http'=>$http,'source'=>$this->callback_source_snapshot($callback));
    }

    /** Compare only the reflected callback source on disk, not the loaded code or filesystem. */
    private function callback_source_snapshot($callback) {
        if(!defined('WP_PLUGIN_DIR'))return null;
        try{$reflection=new ReflectionFunction(Closure::fromCallable($callback));$file=$reflection->getFileName();}catch(Throwable $e){return null;}
        if(!is_string($file))return null;
        clearstatcache(true,$file);
        $root=realpath(WP_PLUGIN_DIR);$path=realpath($file);
        if(!$root||!$path||strpos($path,$root.DIRECTORY_SEPARATOR)!==0||!is_file($path)||!is_readable($path))return null;
        $size=filesize($path);if(!is_int($size)||$size<0||$size>1048576)return null;
        $stream=@fopen($path,'rb');if(!$stream)return null;
        try{$stat=fstat($stream);if(!is_array($stat)||($stat['mode']&0170000)!==0100000||$stat['size']!==$size)return null;
            $bytes=stream_get_contents($stream,1048577);$end=fstat($stream);
            if(!is_string($bytes)||strlen($bytes)!==$size||!is_array($end)||$stat['size']!==$end['size']||$stat['mtime']!==$end['mtime']||$stat['ctime']!==$end['ctime'])return null;
            return array('path'=>$path,'device'=>$stat['dev'],'inode'=>$stat['ino'],'sha256'=>hash('sha256',$bytes));
        }finally{fclose($stream);}
    }

    private function callback_source_window($before,$after) {
        $out=array('scope'=>'reflected_callback_source_file_on_disk_only','state'=>'source_unavailable_or_outside_budget','source_file_count'=>null,'source_content_changed'=>null,'filesystem_effect_count'=>null,'effect_absence_proven'=>false,'authorizing'=>false);
        if(!is_array($before)||!is_array($after))return $out;
        if($before['path']!==$after['path']||$before['device']!==$after['device']||$before['inode']!==$after['inode']){$out['state']='source_identity_changed';return $out;}
        $out['source_file_count']=1;$out['source_content_changed']=!hash_equals($before['sha256'],$after['sha256']);
        $out['state']=$out['source_content_changed']?'source_content_changed':'source_content_match';
        return $out;
    }

    private function http_event_window($before,$after) {
        $out=array('scope'=>'wordpress_http_api_debug_events_only','state'=>'counter_unavailable',
            'event_count'=>null,'network_request_count'=>null,'external_effect_count'=>null,
            'direct_transports_observed'=>false,'effect_absence_proven'=>false,'authorizing'=>false);
        if(!is_int($before)||!is_int($after))return $out;
        if($after<$before){$out['state']='counter_continuity_lost';return $out;}
        $out['state']='native_action_counter_delta_observed';$out['event_count']=$after-$before;
        return $out;
    }

    private function callback_observation($before,$after) {
        $out=array('scope'=>'provider_run_callback_only','state'=>'counter_unavailable','db_query_count'=>null,
            'db_write_count'=>null,'external_effect_count'=>null,'filesystem_effect_count'=>null,
            'effect_absence_proven'=>false,'authorizing'=>false);
        $out['http_event_observation']=$this->http_event_window($before['http']??null,$after['http']??null);
        $out['source_file_observation']=$this->callback_source_window($before['source']??null,$after['source']??null);
        $before=$before['db']??null;$after=$after['db']??null;
        if(!is_array($before)||!is_array($after))return $out;
        if($before['object']!==$after['object']||$after['count']<$before['count']){$out['state']='counter_identity_or_continuity_lost';return $out;}
        $out['state']='native_counter_delta_observed';$out['db_query_count']=$after['count']-$before['count'];
        $out['query_log_observation']=$this->query_log_window($before['log'],$after['log'],$out['db_query_count']);
        return $out;
    }

	private function authority_violation( array $evidence ) {
		$reasons = array();
		$authority = isset( $evidence['authority'] ) && is_array( $evidence['authority'] ) ? $evidence['authority'] : array();
		foreach ( array( 'authorizing', 'persistent_mutation', 'profile_mutation', 'seo_publication', 'production_activation' ) as $key ) {
			if ( ! array_key_exists( $key, $authority ) || false !== $authority[ $key ] ) $reasons[] = 'provider_authority_violation:' . $key;
		}
		$effects = isset( $evidence['effects'] ) && is_array( $evidence['effects'] ) ? $evidence['effects'] : array();
		foreach ( array( 'business_state_mutation', 'authority_mutation', 'seo_mutation', 'profile_mutation', 'observational_persistence' ) as $key ) {
			if ( ! array_key_exists( $key, $effects ) || false !== $effects[ $key ] ) $reasons[] = 'provider_effect_violation:' . $key;
		}
		return $reasons;
	}

	private function blocked_from_plan( array $plan, array $extra = array(), $observation = null ) {
		$reasons = array_values( array_unique( array_merge( isset( $plan['blocking_reasons'] ) && is_array( $plan['blocking_reasons'] ) ? $plan['blocking_reasons'] : array(), $extra ) ) );
		$evidence = array(
			'verdict' => 'BLOCKED',
			'classification' => 'acceptance_execution_blocked',
			'verification' => array( 'semantic_parity_verified' => false, 'browser_runtime_parity_verified' => false, 'verified_through' => 'none' ),
			'tests' => array( 'acceptance_plan' => 'BLOCKED' ),
			'blocking_reasons' => $reasons,
			'defect_reasons' => array(),
			'incomplete_evidence' => array( 'browser_runtime_not_observed' ),
		);
		return array(
			'contract' => self::CONTRACT,
			'provider_id' => isset( $plan['provider_id'] ) ? $plan['provider_id'] : '',
			'provider_contract' => isset( $plan['provider_contract'] ) ? $plan['provider_contract'] : '',
			'profile_id' => isset( $plan['profile_id'] ) ? $plan['profile_id'] : '',
			'suite' => isset( $plan['suite'] ) ? $plan['suite'] : 'semantic',
			'plan_digest' => isset( $plan['plan_digest'] ) ? $plan['plan_digest'] : '',
			'provider_evidence' => array(),
            'callback_observation'=>$observation,
            'observation_coverage'=>$this->observation_coverage($plan,$observation,'BLOCKED'),
			'result' => $this->reducer->reduce( array_merge( $evidence, array( 'requested_suite' => (string) ( $plan['suite'] ?? 'unknown' ) ) ) ),
			'authority' => $this->authority(),
			'effects' => $this->effects(),
			'authorizing' => false,
			'read_only' => true,
		);
	}

	private function authority() { return array( 'authorizing' => false, 'persistent_mutation' => false, 'profile_mutation' => false, 'seo_publication' => false, 'production_activation' => false ); }
	private function effects() { return array( 'business_state_mutation' => false, 'authority_mutation' => false, 'seo_mutation' => false, 'profile_mutation' => false, 'observational_persistence' => false ); }
	private function clean_id( $value ) { $value = strtolower( trim( (string) $value ) ); return preg_match( '/^[a-z0-9][a-z0-9._\-]{0,63}$/', $value ) ? $value : ''; }
}
