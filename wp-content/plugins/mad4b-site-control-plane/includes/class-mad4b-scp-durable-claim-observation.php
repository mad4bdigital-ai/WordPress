<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Read-only exact claim observation; never grants execution authority. */
final class MAD4B_SCP_Durable_Claim_Observation {
	/** Read-only observation of an exact completed claim. Never claim,
	 * reclaim, replay, or certify the outcome from local hashes alone. */
	public static function observe_completed_result(string $scope,string $key,string $request,int $epoch,string $sha) {
		global $wpdb;
		$hold=static fn()=>new WP_Error('mad4b_completed_result_unavailable','Exact completed result is unavailable or inconsistent.');
		if(!current_user_can('manage_options')||!preg_match('/^[a-f0-9]{64}$/D',$scope)||
			!preg_match('/^[a-f0-9]{64}$/D',$request)||!preg_match('/^[a-f0-9]{64}$/D',$sha)||
			!preg_match('/^[A-Za-z0-9_.:-]{1,191}$/D',$key)||$epoch<1)return $hold();
		$guard='MAD4B_SCP_Database_Transaction_Guard';
		if($guard::assert_no_external_transaction()!==true)return $hold();
		$t=MAD4B_SCP_Schema::tables();
		$lease=MAD4B_SCP_Durable_DB_Boundary::begin_owned_transaction('durable_completed_result_observation',['idempotency']);
		if(is_wp_error($lease))return $lease;
		$result=null;$closed=false;
		try{
			$read=static function()use($wpdb,$t,$scope,$key,$request,$epoch,$sha){
				$rows=$wpdb->get_results($wpdb->prepare("SELECT scope_key,idempotency_key,request_sha256,claim_epoch,status,result_sha256,CASE WHEN OCTET_LENGTH(result_json)<=262144 THEN result_json ELSE NULL END AS result_json FROM {$t['idempotency']} WHERE scope_key=%s AND idempotency_key=%s LIMIT 2",$scope,$key),ARRAY_A);
				if($wpdb->last_error||!is_array($rows)||count($rows)!==1)return null;
				$r=$rows[0];
				if($r['scope_key']!==$scope||$r['idempotency_key']!==$key||$r['request_sha256']!==$request||
					(int)$r['claim_epoch']!==$epoch||$r['status']!=='completed'||$r['result_sha256']!==$sha||
					!is_string($r['result_json'])||!hash_equals($sha,hash('sha256',$r['result_json'])))return null;
				return $r;
			};
			$row=$read();
			if($row!==null&&$row===$read()&&!is_wp_error($guard::observe_owned_transaction($lease))){
				$decoded=json_decode($row['result_json'],true,128);
				if(is_array($decoded)&&JSON_ERROR_NONE===json_last_error())$result=$decoded;
			}
		}catch(Throwable $e){$result=null;}
		finally{$closed=$guard::rollback($lease)===true;}
		if(!$closed||$result===null)return $hold();
		return ['contract'=>'mad4b.completed-result-observation.v1','scope_key'=>$scope,'idempotency_key'=>$key,
			'request_sha256'=>$request,'claim_epoch'=>$epoch,'result_sha256'=>$sha,'result'=>$result,
			'authorizing'=>false,'execution_ready'=>false,'snapshot_certified'=>false];
	}

	/** Read-only exact pending claim review; not an admission, restore
	 * epoch proof or certified provider postcondition. */
	public static function observe_pending_claim(string $scope,string $key,string $request,int $epoch):array {
		global $wpdb;
		$out=['contract'=>'mad4b.pending-claim-observation.v1','state'=>'PENDING_CLAIM_UNAVAILABLE','authorizing'=>false,'execution_ready'=>false];
		if(!current_user_can('manage_options')||!preg_match('/^[a-f0-9]{64}$/D',$scope)||!preg_match('/^[a-f0-9]{64}$/D',$request)||
			!preg_match('/^[A-Za-z0-9_.:-]{1,191}$/D',$key)||$epoch<1)return $out;
		$guard='MAD4B_SCP_Database_Transaction_Guard';
		if($guard::assert_no_external_transaction()!==true)return $out;
		$topology=MAD4B_SCP_Database_Topology::assert_write_ready(true);
		if(is_wp_error($topology)||is_wp_error($guard::assert_storage(['idempotency'],true)))return $out;
		$t=MAD4B_SCP_Schema::tables();
		$read=static function()use($wpdb,$t,$scope,$key,$request,$epoch){
			$rows=$wpdb->get_results($wpdb->prepare("SELECT id,scope_key,idempotency_key,request_sha256,claim_epoch,status,result_sha256,reconciliation_ref,expires_at,updated_at,OCTET_LENGTH(result_json) AS result_bytes,CASE WHEN OCTET_LENGTH(result_json)<=262144 THEN result_json ELSE NULL END AS result_json FROM {$t['idempotency']} WHERE scope_key=%s AND idempotency_key=%s LIMIT 2",$scope,$key),ARRAY_A);
			if($wpdb->last_error||!is_array($rows)||count($rows)!==1)return null;
			$r=$rows[0];
			if($r['scope_key']!==$scope||$r['idempotency_key']!==$key||$r['request_sha256']!==$request||(int)$r['claim_epoch']!==$epoch||$r['status']!=='pending')return null;
			if($r['result_bytes']!==null&&(int)$r['result_bytes']>262144)return null;
			if($r['result_json']===null ? $r['result_sha256']!=='' : !hash_equals($r['result_sha256'],hash('sha256',$r['result_json'])))return null;
			return $r;
		};
		$row=$read();
		if($row===null||$row!==$read()||is_wp_error(MAD4B_SCP_Database_Topology::assert_same_writer($topology))||$guard::assert_no_external_transaction()!==true)return $out;
		return array_replace($out,['state'=>'PENDING_CLAIM_OBSERVED','scope_key'=>$scope,'idempotency_key'=>$key,'request_sha256'=>$request,'claim_epoch'=>$epoch,'claim_row_sha256'=>hash('sha256',serialize($row))]);
	}

}
