<?php
/** Disposable fixture only: synthetic option names, no live broker records. */
if(PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture'||
 DB_HOST!=='localhost:/fixture-socket/db.sock'||file_exists(ABSPATH.'wp-config.php'))
 throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
require_once __DIR__.'/class-mad4b-original313-receipt-recovery-storage-transition.php';
function recovery_names(){
 return array_combine(MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::AUTHORITY_KEYS,
 array_map(fn($k)=>'fixture_history_'.$k,MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::AUTHORITY_KEYS));
}
function recovery_expected(){
 $row=fn($v,$a='off')=>['bytes'=>maybe_serialize($v),'autoload'=>$a];
 $a=[];
 foreach(recovery_names() as $k=>$name)$a[$k]=in_array($k,['proof','certificate'],true)?null:$row(['fixture'=>$k],$k==='job'?'on':'off');
 $b=$a;$b['proof']=$row(['fixture'=>'proof']);
 $c=$b;$c['certificate']=$row(['fixture'=>'certificate']);
 return [$a,$b,$c];
}
function recovery_raw($db,$lock=false){
 return MAD4B_Fixture_Native_Transaction::rows($db,recovery_names(),$lock);
}

function recovery_append($phase,$before,$after,$inject=false,$observe_wait=false){
 return MAD4B_Fixture_Native_Transaction::run(recovery_names(),$after,function($db,$observed)use($phase,$before,$after,$inject,$observe_wait){
   $review=MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::review_authority($phase,$before,$after,$observed);
   if($review['state']==='CONFLICT_OR_PARTIAL')throw new RuntimeException('FIXTURE_RECOVERY_CONFLICT');
   if($review['state']==='EXACT_PREIMAGE'){
    MAD4B_Fixture_Native_Transaction::apply($db,recovery_names(),$before,$after);
    if($inject)throw new RuntimeException('FIXTURE_RECOVERY_ROLLBACK');
    if($observe_wait){
     echo "GATE_READY=history_holder_locked\n";flush();
     $deadline=microtime(true)+12;
     do{
      $wait=$db->query('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id=w.blocking_trx_id WHERE t.trx_mysql_thread_id=CONNECTION_ID()')->fetch_row();
      if((int)$wait[0]===1)break;
      usleep(200000);
     }while(microtime(true)<$deadline);
     ck((int)$wait[0]===1,'history engine observed concurrent lock wait');
    }
   }
   return $review['state'];
 });
}

function recovery_phase($phase){
 [$a,$b,$c]=recovery_expected();$names=recovery_names();
 if($phase==='history_seed'){
  foreach($a as $k=>$v)if($v!==null)ck(add_option($names[$k],['fixture'=>$k],'',$v['autoload']==='on'),'history seed '.$k);
  ck(get_option($names['proof'],false)===false&&get_option($names['certificate'],false)===false,'history negative cache primed');
 }elseif($phase==='history_commit'){
  try{recovery_append('proof_ingest',$a,$b,true);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
  catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_RECOVERY_ROLLBACK','history proof rollback');}
  $db=connection();ck(recovery_raw($db)===$a,'history exact rollback');$db->close();
  $db=connection();
  $grant=$names['original_grant'];
  $st=$db->prepare('UPDATE fixture_options SET option_value=? WHERE option_name=?');
  $revoked=serialize(['fixture'=>'revoked']);
  $st->bind_param('ss',$revoked,$grant);$st->execute();$st->close();
  try{
   recovery_append('proof_ingest',$a,$b);
   throw new RuntimeException('EXPECTED_FAILURE_MISSING');
  }catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_RECOVERY_CONFLICT','changed grant denies proof append');}
  $drift=recovery_raw($db);
  ck($drift['proof']===null&&$drift['original_grant']['bytes']===$revoked,'grant drift preserved and proof absent');
  $st=$db->prepare('UPDATE fixture_options SET option_value=? WHERE option_name=?');
  $original=$a['original_grant']['bytes'];
  $st->bind_param('ss',$original,$grant);$st->execute();$st->close();$db->close();
  ck(recovery_append('proof_ingest',$a,$b)==='COMMITTED','history proof committed');
  ck(recovery_append('proof_ingest',$a,$b)==='ALREADY_MATCHED','history proof exact replay');
  ck(get_option($names['proof'],false)===false,'history stale proof negative cache after commit');
 }elseif($phase==='history_holder'){
  ck(recovery_append('certificate_append',$b,$c,false,true)==='COMMITTED','history first writer committed');
 }elseif($phase==='history_contender'){
  ck(recovery_append('certificate_append',$b,$c)==='ALREADY_MATCHED','history second writer recognized committed certificate');
  ck(get_option($names['certificate'],false)===false,'history stale negative cache after commit');
 }elseif($phase==='history_readback'){
  $probe=['probe'=>'fixture_commit_ack_probe'];$empty=['probe'=>null];$written=['probe'=>['bytes'=>'fixture-only','autoload'=>'off']];
  $attempts=0;
  try{
   MAD4B_Fixture_Native_Transaction::run($probe,$written,function($db,$observed)use($probe,$empty,$written,&$attempts){
    $attempts++;
    ck($observed===$empty,'ambiguous commit fixture exact preimage');
    MAD4B_Fixture_Native_Transaction::apply($db,$probe,$empty,$written);
    return 'EXACT_PREIMAGE';
   },true);
   throw new RuntimeException('EXPECTED_FAILURE_MISSING');
  }catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_COMMIT_UNCERTAIN_RECONCILE','missing commit acknowledgement requires reconciliation');}
  $db=connection();
  ck($attempts===1&&MAD4B_Fixture_Native_Transaction::rows($db,$probe)===$written,'independent readback resolves committed state without retry');
  $db->query("DELETE FROM fixture_options WHERE option_name='fixture_commit_ack_probe'");
  $db->close();
  $db=connection();ck(recovery_raw($db)===$c,'history independent bytes all twelve rows');
  try{MAD4B_Fixture_Native_Transaction::apply($db,$names,$c,$c);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
  catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_ATOMIC_TRANSACTION_REQUIRED','shared atomic adapter rejects absent transaction');}
  $db->query("INSERT INTO fixture_options(option_name,option_value,autoload) VALUES ('Fixture_Alias_Probe','test','off'),('fixture_size_probe',REPEAT('a',1048577),'off')");
  try{
   foreach(['fixture_alias_probe','fixture_size_probe'] as $name){
    try{MAD4B_Fixture_Native_Transaction::rows($db,['probe'=>$name]);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
    catch(RuntimeException $e){ck($e->getMessage()==='ORIGINAL313_ATOMIC_ROW_IDENTITY_OR_SIZE_MISMATCH','source atomic reader rejects '.$name);}
   }
   try{MAD4B_Fixture_Native_Transaction::rows($db,['probe'=>'fixture_size_probe'],true);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_ATOMIC_TRANSACTION_REQUIRED','source atomic lock requires active transaction');}
  }finally{$db->query("DELETE FROM fixture_options WHERE option_name IN ('Fixture_Alias_Probe','fixture_size_probe')");}

  $db->close();
  require __DIR__.'/class-mad4b-original313-option-storage-preflight.php';
  require __DIR__.'/class-mad4b-original313-receipt-only-finalizer.php';
  require __DIR__.'/broker-diagnostic.php';
  require __DIR__.'/class-mad4b-original313-receipt-recovery-readback.php';
  $meta=MAD4B_Original313_Option_Storage_Preflight_V1::observe();
  ck($meta['state']==='STORAGE_METADATA_MATCHED'&&$meta['innodb_base_table']&&$meta['column_contract_matched']&&$meta['full_unique_name_index'],'options physical schema matched');
  ck(!$meta['operational_transaction_ready']&&!$meta['authorizing']&&!$meta['dedicated_transaction_session_verified'],'metadata cannot authorize transaction');
  require __DIR__.'/class-mad4b-original313-dedicated-session-review.php';
  $profile=MAD4B_Original313_Dedicated_Session_Review_V1::connection_profile();
  ck($profile['transport']==='explicit_local_unix_socket'&&!$profile['connection_established']&&!$profile['authorizing'],'native endpoint profile without connection');
  $resolver=MAD4B_Original313_Database_Endpoint_Resolver_V1::class;
  foreach([
   ['127.0.0.1:3307','loopback_tcp_ipv4','local_tcp_policy_required',3307],
   ['[::1]:3306','loopback_tcp_ipv6','local_tcp_policy_required',3306],
   ['::1','loopback_tcp_ipv6','local_tcp_policy_required',null],
   ['192.0.2.10:3306','network_tcp_ipv4','network_tls_policy_required',3306],
   ['[2001:db8::1]:3307','network_tcp_ipv6','network_tls_policy_required',3307],
   ['db.fixture.invalid','network_tcp_dns','network_tls_policy_required',null],
   ['localhost:3306','implicit_localhost','socket_resolution_required',3306]
  ] as [$value,$transport,$policy,$port]){
   $endpoint=$resolver::resolve($value);
   ck($endpoint['transport']===$transport&&$endpoint['policy']===$policy&&$endpoint['port']===$port&&!$endpoint['authorizing'],'endpoint classification '.$transport);
  }
  foreach(['p:localhost:/fixture-socket/db.sock','db.fixture.invalid:65536','db.fixture.invalid:0','db.fixture.invalid:3306junk','[::g]:3306','127.0.0.999','db fixture.invalid'] as $invalid){
   try{$resolver::resolve($invalid);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='OPTION_SESSION_TRANSPORT_NOT_QUALIFIED','malformed or persistent endpoint denied');}
  }
  $session=MAD4B_Original313_Dedicated_Session_Review_V1::observe();
  ck($session['state']==='DEDICATED_READ_SESSION_MATCHED'&&$session['distinct_session_verified']&&$session['same_observed_server_verified'],'dedicated connection from WordPress configuration');
  ck($session['visible_trigger_count']===0&&!$session['trigger_visibility_complete']&&!$session['trigger_policy_verified'],'trigger absence not inferred from visible metadata');
  ck(!$session['operational_transaction_ready']&&!$session['authorizing']&&!$session['mutation_performed'],'dedicated observation cannot authorize transaction');
  ck($session['read_only_transaction_verified']&&$session['same_session_release_verified'],'socket fixed read-only transaction verified');
  $admin=connection();
  $admin->begin_transaction();
  $locked=MAD4B_Original313_Locked_Storage_Review_V1::observe($admin,'fixture_options');
  ck($locked['state']==='LOCKED_STORAGE_SHAPE_MATCHED'&&$locked['transaction_bound']&&!$locked['authorizing'],'locked storage schema verified without authorizing');
  $admin->rollback();
  try{MAD4B_Original313_Locked_Storage_Review_V1::observe($admin,'fixture_options');throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
  catch(RuntimeException $e){ck($e->getMessage()==='LOCKED_STORAGE_WRITER_TRANSACTION_REQUIRED','locked storage review rejects absent transaction');}
  $admin->query("CREATE TRIGGER fixture_visibility_test BEFORE UPDATE ON fixture_options FOR EACH ROW SET NEW.autoload=NEW.autoload");
  try{
   $admin->begin_transaction();
   $locked=MAD4B_Original313_Locked_Storage_Review_V1::observe($admin,'fixture_options');
   ck($locked['state']==='LOCKED_STORAGE_TRIGGER_PRESENT'&&!$locked['trigger_policy_verified'],'locked storage observes actual trigger');
   $admin->rollback();
   try{recovery_append('certificate_append',$b,$c);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_LOCKED_STORAGE_NOT_QUALIFIED','shared adapter rejects visible trigger before replay');}
   $with_trigger=MAD4B_Original313_Dedicated_Session_Review_V1::observe();
   ck($with_trigger['visible_trigger_count']===1&&$with_trigger['trigger_review_state']==='VISIBLE_TRIGGERS_PRESENT'&&!$with_trigger['trigger_policy_verified'],'actual trigger observed and not qualified');
   $admin->query("CREATE USER 'fixture_select_only'@'localhost' IDENTIFIED BY 'fixture-only'");
   try{
    $admin->query("GRANT SELECT ON resource_fixture.fixture_options TO 'fixture_select_only'@'localhost'");
    $restricted=new mysqli('localhost','fixture_select_only','fixture-only','resource_fixture',0,'/fixture-socket/db.sock');
    try{
     $restricted->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
     $visibility=MAD4B_Original313_Option_Trigger_Review_V1::observe($restricted,'fixture_options');
     ck($visibility['visible_trigger_count']===0&&$visibility['state']==='TRIGGER_VISIBILITY_UNPROVEN'&&!$visibility['trigger_policy_verified'],'restricted account cannot infer hidden trigger absence');
     $restricted->rollback();
     $admin->query("GRANT TRIGGER ON resource_fixture.fixture_options TO 'fixture_select_only'@'localhost'");
     $restricted->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
     $direct=MAD4B_Original313_Option_Trigger_Review_V1::observe($restricted,'fixture_options');
     ck($direct['visible_trigger_count']===1&&$direct['direct_table_trigger_grant_observed']&&!$direct['trigger_policy_verified'],'direct table trigger grant evidence observed');
     $restricted->rollback();
     $admin->query("REVOKE TRIGGER ON resource_fixture.fixture_options FROM 'fixture_select_only'@'localhost'");
     $admin->query("GRANT TRIGGER ON resource_fixture.* TO 'fixture_select_only'@'localhost'");
     $restricted->close();
     $restricted=new mysqli('localhost','fixture_select_only','fixture-only','resource_fixture',0,'/fixture-socket/db.sock');
     $restricted->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
     $schema=MAD4B_Original313_Option_Trigger_Review_V1::observe($restricted,'fixture_options');
     ck($schema['visible_trigger_count']===1&&$schema['direct_database_trigger_grant_observed']&&!$schema['direct_table_trigger_grant_observed'],'database trigger grant observed');
     $restricted->rollback();
     $admin->query("REVOKE TRIGGER ON resource_fixture.* FROM 'fixture_select_only'@'localhost'");
     $admin->query("GRANT TRIGGER ON *.* TO 'fixture_select_only'@'localhost'");
     $restricted->close();
     $restricted=new mysqli('localhost','fixture_select_only','fixture-only','resource_fixture',0,'/fixture-socket/db.sock');
     $restricted->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
     $global=MAD4B_Original313_Option_Trigger_Review_V1::observe($restricted,'fixture_options');
     ck($global['visible_trigger_count']===1&&$global['direct_global_trigger_grant_observed']&&!$global['direct_table_trigger_grant_observed'],'global trigger grant observed');
     $restricted->rollback();
     $admin->query("REVOKE TRIGGER ON *.* FROM 'fixture_select_only'@'localhost'");
     $restricted->close();
     $restricted=new mysqli('localhost','fixture_select_only','fixture-only','resource_fixture',0,'/fixture-socket/db.sock');
     $admin->query("CREATE ROLE fixture_trigger_role");
     $admin->query("CREATE ROLE fixture_trigger_parent");

     try{
      $admin->query("GRANT TRIGGER ON resource_fixture.fixture_options TO fixture_trigger_role");
      $admin->query("GRANT fixture_trigger_role TO fixture_trigger_parent");
      $admin->query("GRANT fixture_trigger_parent TO 'fixture_select_only'@'localhost'");
      $restricted->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
      $inactive=MAD4B_Original313_Option_Trigger_Review_V1::observe($restricted,'fixture_options');
      ck($inactive['visible_trigger_count']===0&&!$inactive['active_role_observed'],'inactive nested role does not expose trigger');
      $restricted->rollback();
      $restricted->query("SET ROLE fixture_trigger_parent");
      $restricted->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
      $role=MAD4B_Original313_Option_Trigger_Review_V1::observe($restricted,'fixture_options');
      ck($role['visible_trigger_count']===1&&!$role['direct_table_trigger_grant_observed']&&!$role['trigger_policy_verified']&&$role['active_role_observed']&&$role['enabled_role_count']>=2,'active nested roles expose trigger without direct grant');
      echo 'ROLE_TABLE_GRANT_METADATA='.($role['enabled_role_trigger_grants_observed']['table']?'PRESENT':'UNAVAILABLE').PHP_EOL;
      ck($role['enabled_role_count']>=2&&is_string($role['enabled_role_closure_sha256']),'enabled role closure fingerprint observed');
      ck(!$inactive['enabled_role_trigger_grants_observed']['table'],'inactive role grants not counted');
      echo 'ROLE_SHOW_GRANTS_METADATA='.($role['enabled_role_show_grants_observed']['table']?'PRESENT':'UNAVAILABLE').PHP_EOL;
      ck(!$inactive['enabled_role_show_grants_observed']['table'],'inactive role SHOW GRANTS not counted');
      ck($role['enabled_role_show_grants_observed']['table']&&!$role['trigger_policy_verified'],'nested active role table grant positively identified without authorizing');
      echo 'ROLE_SHOW_GRANTS_READ_COMPLETE='.($role['enabled_role_show_grants_read_complete']?'YES':'NO').PHP_EOL;


      $restricted->rollback();
      $restricted->query("SET ROLE NONE");
     }finally{$admin->query("DROP ROLE fixture_trigger_parent");$admin->query("DROP ROLE fixture_trigger_role");}
     try{MAD4B_Original313_Option_Trigger_Review_V1::observe($restricted,'fixture_options');throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
     catch(RuntimeException $e){ck($e->getMessage()==='OPTION_TRIGGER_TRANSACTION_REQUIRED','trigger observation requires transaction');}
    }finally{$restricted->close();}
   }finally{$admin->query("DROP USER 'fixture_select_only'@'localhost'");}
  }finally{$admin->query("DROP TRIGGER fixture_visibility_test");$admin->close();}
  $holder=connection();$ddl=connection();
  try{
   $ddl->query('SET SESSION lock_wait_timeout=1');
   $holder->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
   MAD4B_Original313_Option_Trigger_Review_V1::observe($holder,'fixture_options');
   $read_ddl=false;
   try{$read_ddl=$ddl->query("CREATE TRIGGER fixture_mdl_test BEFORE UPDATE ON fixture_options FOR EACH ROW SET NEW.autoload=NEW.autoload");}
   catch(mysqli_sql_exception $e){if($e->getCode()!==1205)throw $e;}
   if(!$read_ddl)ck($ddl->errno===1205,'read-only trigger DDL timeout confirmed');
   $holder->rollback();
   if($read_ddl)$ddl->query("DROP TRIGGER fixture_mdl_test");
   echo 'OBSERVED_READ_ONLY_TRIGGER_DDL='.($read_ddl?'ALLOWED':'BLOCKED').PHP_EOL;
   $holder->begin_transaction();
   $holder->query("SELECT option_name FROM fixture_options WHERE option_name='fixture_history_job' FOR UPDATE")->free();
   MAD4B_Original313_Option_Trigger_Review_V1::observe($holder,'fixture_options');
   $blocked=false;
   try{$ok=$ddl->query("CREATE TRIGGER fixture_mdl_test BEFORE UPDATE ON fixture_options FOR EACH ROW SET NEW.autoload=NEW.autoload");$blocked=$ok===false&&$ddl->errno===1205;}
   catch(mysqli_sql_exception $e){if($e->getCode()!==1205)throw $e;$blocked=true;}
   ck($blocked,'concurrent trigger DDL blocked by write transaction metadata lock');
   $holder->rollback();
   ck($ddl->query("CREATE TRIGGER fixture_mdl_test BEFORE UPDATE ON fixture_options FOR EACH ROW SET NEW.autoload=NEW.autoload"),'trigger DDL succeeds after transaction release');
   $ddl->query("DROP TRIGGER fixture_mdl_test");
  }finally{$holder->close();$ddl->close();}


  $parser=new ReflectionMethod(MAD4B_Original313_Dedicated_Session_Review_V1::class,'endpoint');
  foreach(['p:localhost:/fixture-socket/db.sock','remote.invalid:3306','localhost:3306'] as $unsupported){
   try{$parser->invoke(null,$unsupported);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='OPTION_SESSION_TRANSPORT_NOT_QUALIFIED','unsupported connection transport denied');}
  }

  $typed=MAD4B_Original313_Receipt_Recovery_Readback_V1::observe(str_repeat('d',32),str_repeat('e',32));
  ck(array_keys($typed['rows'])===MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::KEYS&&$typed['rows']['job']!==null&&$typed['rows']['claim']!==null
      &&$typed['rows']['historical_job']===null&&$typed['rows']['proof']===null&&$typed['rows']['certificate']===null,'typed recovery exact original namespaces');
  ck(!$typed['authorizing']&&!$typed['original_313_certified']&&!$typed['recovery_certificate_issued'],'typed recovery observation cannot certify');
  require_once __DIR__.'/class-mad4b-original313-recovery-governance-review.php';
  $g=MAD4B_Original313_Recovery_Governance_Review_V1::class;
  $gproof=['company'=>'fixture-company','environment'=>'production'];
  $gn=$g::names($gproof);
  $stage=$g::names(['company'=>'fixture-company','environment'=>'staging']);
  ck(count($gn)===14&&count($stage)===16&&$gn['assignments']!==$stage['assignments'],'governance environment scope uses original assignment stores');
  ck($stage['environment_trust']==='mad4b_environment_p256_trust_v1_fixture_company_staging','governance staging trust exact scope');
  $first=$g::observe($gproof);
  ck($g::compare($gproof,$first,$g::observe($gproof))['state']==='GOVERNANCE_STORAGE_STABLE_OBSERVED','governance raw observation stable without authority');
  $db=connection();
  $name=$gn['members'];
  $st=$db->prepare("INSERT INTO fixture_options(option_name,option_value,autoload) VALUES (?,?,'off')");
  $value=serialize(['fixture'=>'membership-drift']);
  $st->bind_param('ss',$name,$value);$st->execute();$st->close();
  try{
   $change=$g::compare($gproof,$first,$g::observe($gproof));
   ck($change['state']==='GOVERNANCE_STORAGE_CHANGED'&&$change['changed_roles']===['members']&&!$change['authorizing'],'governance raw membership change detected independently of cache');
  }finally{
   $st=$db->prepare('DELETE FROM fixture_options WHERE option_name=?');$st->bind_param('s',$name);$st->execute();$st->close();$db->close();
  }
  try{$g::compare(['company'=>'fixture-company','environment'=>'staging'],$first,$first);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
  catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_GOVERNANCE_OBSERVATION_INVALID','cross environment governance observation denied');}
  require __DIR__.'/intake.php';
  $proof=['job_id'=>str_repeat('d',32),'original_job_id'=>str_repeat('e',32),'grant_id'=>str_repeat('a',32),'transport_id'=>str_repeat('b',32)];
  $job=['job_id'=>$proof['job_id'],'grant_id'=>$proof['grant_id'],'transport_id'=>$proof['transport_id'],'correlation_id'=>'fixture-correlation'];
  $reader=MAD4B_Original313_Receipt_Recovery_Readback_V1::class;
  $authority_names=$reader::authority_names($proof,$job);
  ck(count($authority_names)===12&&$authority_names['original_consumed_claim']===MAD4B_Central_SSH_Command_Intake_V1::CLAIM_PREFIX.$proof['grant_id'].'_'.hash('sha256',$job['correlation_id']),'typed scope binds original 305 consumed claim');
  $authority=$reader::observe_authority($proof,$job);
  ck(count($authority['rows'])===12&&$authority['rows']['job']!==null&&in_array('original_grant',$authority['missing_required_roles'],true)&&!$authority['direct_option_scope_observed']&&!$authority['authorizing'],'actual raw authority scope missing dependencies detected');
  try{$reader::authority_names($proof,array_replace($job,['transport_id'=>str_repeat('c',32)]));throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
  catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_AUTHORITY_STORAGE_SCOPE_INVALID','mismatched original transport denied');}

  $transition=MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::class;
  require_once __DIR__.'/class-mad4b-original313-recovery-append-plan.php';
  $planner=MAD4B_Original313_Recovery_Append_Plan_V1::class;
  require_once __DIR__.'/class-mad4b-original313-recovery-commit-review.php';
  $reconciler=MAD4B_Original313_Recovery_Commit_Review_V1::class;
  foreach(['production','staging'] as $env){
   $scopeProof=$proof+['company'=>'fixture-company','environment'=>$env,'operation_id'=>'company.code.release.receipt.reconcile',
    'plan_sha256'=>str_repeat('a',64),'readback_sha256'=>str_repeat('b',64),'fixture_payload'=>'isolated only','site_uuid'=>'fixture-site','origin'=>'https://fixture.invalid','signature'=>'fixture-not-a-signature'];
   // Synthetic verification result is for storage mechanics only, never a signed admission.
   $checked=array_intersect_key($scopeProof,array_flip(['job_id','original_job_id','operation_id','plan_sha256','readback_sha256']))+['verified'=>true];
   $epoch=1700000000;
   $scopeJob=$job+['company'=>'fixture-company','environment'=>$env];
   $fullNames=$reader::governance_names($scopeProof,$scopeJob);
   require_once __DIR__.'/class-mad4b-original313-linked-authority-review.php';
   $linked=MAD4B_Original313_Linked_Authority_Review_V1::observe($scopeProof,$scopeJob);
   ck($linked['state']==='LINKED_DEPENDENCIES_INCOMPLETE'&&$linked['physical_count']===5
      &&count($linked['issues'])===3&&!$linked['transaction_bound']&&!$linked['authorizing'],$env.' missing original linked parents explicitly observed');

   // Pure reference-graph tests only: no authority records are created or verified.
   $base=array_intersect_key($fullNames,array_flip(['original_grant','original_transport','native_host_receipt','native_company_slot','native_principal_slot']));
   $graph=new ReflectionMethod(MAD4B_Original313_Linked_Authority_Review_V1::class,'graph');
   $pair=['grant_id'=>$scopeProof['grant_id'],'transport_id'=>$scopeProof['transport_id']];
   $company=$pair+array_intersect_key($scopeProof,array_flip(['company','environment','site_uuid']))+['canonical_origin'=>$scopeProof['origin']];
   $principal=['principal'=>'vps-native:srv2030908','host_id'=>'srv2030908','grant_id'=>str_repeat('7',32),'transport_id'=>str_repeat('8',32)];
   $parents=['native_company_slot'=>$company,'native_host_receipt'=>$company,'native_principal_slot'=>$principal];
   $resolved=$graph->invoke(null,$base,$scopeProof,$parents);
   ck(count($resolved['names'])===7&&!$resolved['issues']
      &&$resolved['edges']['native_company_slot']===['grant'=>'original_grant','transport'=>'original_transport']
      &&$resolved['edges']['native_host_receipt']===$resolved['edges']['native_company_slot'],$env.' linked graph deduplicates shared physical references');
   $different=$parents;$different['native_host_receipt']['grant_id']=str_repeat('9',32);
   $resolved=$graph->invoke(null,$base,$scopeProof,$different);
   ck(count($resolved['names'])===8&&$resolved['issues']['native_host_receipt']==='COMPANY_RECEIPT_PAIR_MISMATCH',$env.' linked graph detects distinct receipt reference');
   $different=$parents;$different['native_company_slot']['environment']=$env==='staging'?'production':'staging';
   $resolved=$graph->invoke(null,$base,$scopeProof,$different);
   ck(!isset($resolved['edges']['native_company_slot'])&&$resolved['issues']['native_company_slot']==='PARENT_SCOPE_MISMATCH',$env.' linked graph rejects cross-environment parent');
   $different=$parents;$different['native_principal_slot']['transport_id']='invalid';
   $resolved=$graph->invoke(null,$base,$scopeProof,$different);
   ck(!isset($resolved['edges']['native_principal_slot'])&&$resolved['issues']['native_principal_slot']==='PARENT_REFERENCE_INVALID',$env.' invalid linked reference not expanded');
   ck(count($fullNames)===($env==='staging'?28:26),$env.' exact combined original storage scope');
   $dedicated=MAD4B_Original313_Dedicated_Session_Review_V1::observe_recovery($scopeProof,$scopeJob);
   $raw=MAD4B_Original313_Option_Storage_Readback_V1::observe($fullNames);
   ck($dedicated['rows']===$raw['rows']&&count($dedicated['rows'])===count($fullNames),$env.' dedicated consistent snapshot matches exact original scope');
   ck($dedicated['snapshot_consistency_verified']&&$dedicated['same_session_release_verified']&&!$dedicated['authorizing']&&!$dedicated['authority_verified'],$env.' dedicated snapshot released without authority');
   $expanded=MAD4B_Original313_Dedicated_Session_Review_V1::observe_linked_recovery($scopeProof,$scopeJob);
   ck($expanded['rows']===$raw['rows']&&$expanded['physical_count']===count($fullNames)
      &&$expanded['scope_sha256']===$raw['scope_sha256'],$env.' linked scope consistent independent snapshot');
   $reviewUser=new ReflectionMethod(MAD4B_Original313_Dedicated_Session_Review_V1::class,'observe_scope');
   $userObservation=$reviewUser->invoke(null,['user_roles'=>'fixture_user_roles'],[910001,910002]);
   ck(count($userObservation['user_rows'])===2
      &&$userObservation['user_rows'][910001]===['exists'=>false,'capabilities_sha256'=>null,'user_level_sha256'=>null]
      &&$userObservation['read_only_transaction_verified']&&!$userObservation['authorizing'],
      $env.' independent user storage snapshot records missing accounts without authorization');
   try{$reviewUser->invoke(null,['user_roles'=>'fixture_user_roles'],[910001,910001]);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='USER_AUTHORITY_SCOPE_NOT_QUALIFIED',$env.' duplicate account scope rejected');}
   $viewUser=new ReflectionMethod(MAD4B_Original313_Dedicated_Session_Review_V1::class,'compare_user_view');
   $userView=$viewUser->invoke(null,$userObservation,[910001,910002]);
   ck($userView['changed_user_count']===0&&!$userView['role_view_matched']
      &&$userView['state']==='USER_RUNTIME_VIEW_MISMATCH_HOLD'&&!$userView['authorizing'],
      $env.' missing user runtime view matches absence but missing role storage holds');


   ck($expanded['linked_observation_state']==='LINKED_DEPENDENCIES_INCOMPLETE'
      &&count($expanded['linked_issues'])===3&&!$expanded['authority_verified']&&!$expanded['write_transaction_bound'],
      $env.' linked missing dependencies remain nonauthorizing');
   require_once __DIR__.'/class-mad4b-original313-dependency-summary.php';
   require_once __DIR__.'/class-mad4b-original313-provider-runtime-review.php';
   $summary=MAD4B_Original313_Dependency_Summary_V1::summarize($dedicated+['direct_option_scope_observed'=>false],
       ['sampled_option_view_matched'=>false],$expanded,null,MAD4B_Original313_Provider_Runtime_Review_V1::observe());
   ck($summary['state']==='DEPENDENCY_OBSERVATIONS_INCOMPLETE'
      &&$summary['families']['linked_storage']==='INCOMPLETE'&&$summary['families']['user_storage']==='UNAVAILABLE'
      &&$summary['families']['provider_descriptor']==='INCOMPLETE'&&!$summary['execution_ready'],
      $env.' combined diagnostics preserve missing linked user and provider evidence');
   $profileMissing=MAD4B_Original313_Dependency_Summary_V1::compare_profile_cache($dedicated,null,null);
   ck($profileMissing['state']==='PROFILE_OBSERVATION_UNAVAILABLE'&&!$profileMissing['sampled_profile_storage_matched']
      &&!$profileMissing['authorizing'],$env.' unavailable profile cache not inferred from physical snapshot');


   $resolved=$graph->invoke(null,$fullNames,$scopeProof,$parents);
   ck(count($resolved['names'])===count($fullNames)+2
      &&array_intersect_key($resolved['names'],$fullNames)===$fullNames,$env.' dynamic scope retains all original roles and adds distinct pair');


   // Pure comparison of synthetic byte rows; never an authority evaluation.
   $linkedNames=$resolved['names'];$linkedPre=[];
   foreach($linkedNames as $role=>$unused)
    $linkedPre[$role]=in_array($role,['proof','certificate','legacy_profile'],true)?null:
      ['bytes'=>serialize($parents[$role]??['fixture'=>$role]),'autoload'=>'off'];
   $linkedPre['job']=['bytes'=>serialize($scopeJob),'autoload'=>'off'];
   $linkedPost=$linkedPre;$linkedPost['proof']=['bytes'=>serialize($scopeProof),'autoload'=>'off'];
   $linkedCheck=$transition::review_linked($scopeProof,$scopeJob,'proof_ingest',$linkedNames,$linkedPre,$linkedPost,$linkedPre);
   ck($linkedCheck['state']==='EXACT_PREIMAGE'&&$linkedCheck['linked_scope_verified']
      &&!$linkedCheck['transaction_bound']&&!$linkedCheck['authorizing'],$env.' linked scope reconstructed from preimage bytes');
   $changed=$linkedPre;$changed['native_principal_slot_grant']['bytes'].='drift';
   ck($transition::review_linked($scopeProof,$scopeJob,'proof_ingest',$linkedNames,$linkedPre,$linkedPost,$changed)['state']==='CONFLICT_OR_PARTIAL',
      $env.' linked child drift prevents exact preimage');
   $changed=$linkedPost;$changed['native_principal_slot_grant']['bytes'].='drift';
   try{$transition::review_linked($scopeProof,$scopeJob,'proof_ingest',$linkedNames,$linkedPre,$changed,$linkedPre);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_STORAGE_IMMUTABLE_ROW_CHANGED',$env.' linked child cannot be changed by append plan');}
   $wrong=$linkedNames;$wrong['native_principal_slot_grant']=$wrong['original_grant'];
   try{$transition::review_linked($scopeProof,$scopeJob,'proof_ingest',$wrong,$linkedPre,$linkedPost,$linkedPre);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='LINKED_PREIMAGE_SCOPE_MISMATCH',$env.' substituted linked physical name rejected');}
   $incomplete=$linkedPre;unset($incomplete['native_principal_slot_grant']);
   try{MAD4B_Original313_Linked_Authority_Review_V1::names_from_preimage($scopeProof,$scopeJob,$incomplete);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='LINKED_PREIMAGE_SCOPE_MISMATCH',$env.' omitted linked scope rejected');}
   // Digest-only expectation tests; no original records are written or dispatched.
   $captureRead=['rows'=>$linkedCheck['before'],'scope_sha256'=>$linkedCheck['scope_sha256'],
     'writer_server_sha256'=>str_repeat('a',64),'cache_used'=>false,'writer_topology_verified'=>true,
     'authorizing'=>false,'mutation_performed'=>false];
   $expectedLinked=$reconciler::capture_linked($scopeProof,$scopeJob,'proof_ingest',$linkedNames,
      ['before'=>$linkedPre,'after'=>$linkedPost],$captureRead);
   ck($expectedLinked['names']===$linkedNames&&$expectedLinked['job_sha256']===hash('sha256',serialize($scopeJob)),
      $env.' linked intent preserves original names and entire job digest');
   $captureRead['rows']=$linkedCheck['after'];
   $linkedReview=$reconciler::review_persisted_linked($scopeProof,$scopeJob,'proof_ingest',$linkedNames,$expectedLinked,$captureRead);
   ck($linkedReview['state']==='EXACT_POSTIMAGE_OBSERVED'&&!$linkedReview['retry_allowed']&&!$linkedReview['authorizing'],
      $env.' linked postimage compared without reconstructing raw plan');
   $captureRead['rows']['native_principal_slot_grant']['value_sha256']=str_repeat('b',64);
   ck($reconciler::review_persisted_linked($scopeProof,$scopeJob,'proof_ingest',$linkedNames,$expectedLinked,$captureRead)['state']==='CONFLICT_OR_PARTIAL_HOLD',
      $env.' linked child digest drift held after attempt');
   try{$reconciler::review_persisted_linked($scopeProof+['extra'=>'changed'],$scopeJob,'proof_ingest',$linkedNames,$expectedLinked,null);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_COMMIT_EXPECTATION_CHANGED',$env.' entire proof identity mismatch held');}
   // Actual private journal on disposable fixture volume, with digest-only intent.
   $journal=MAD4B_Original313_Recovery_Journal_V1::class;$directory='/fixture-journal/'.$env;
   $journalHash=$journal::create($directory,$scopeProof,'proof_ingest',$linkedNames,$expectedLinked,$scopeJob);
   ck(strlen($journalHash)===64&&$journal::load($directory,$scopeProof,'proof_ingest',$linkedNames,$scopeJob)===$expectedLinked,
      $env.' expanded scope durable journal roundtrip');
   try{$journal::create($directory,$scopeProof,'proof_ingest',$linkedNames,$expectedLinked,$scopeJob);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_JOURNAL_EXISTS_OR_UNAVAILABLE_HOLD',$env.' expanded intent cannot overwrite existing journal');}
   try{$journal::load($directory,$scopeProof,'proof_ingest',$linkedNames);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_COMMIT_EXPECTATION_CHANGED',$env.' expanded intent cannot downgrade to legacy review');}
   ck($journal::load_linked_pinned($directory,$scopeProof,$scopeJob,'proof_ingest',$journalHash)===$expectedLinked,
      $env.' pinned journal retrieves saved names without rediscovery');
   $reviewOnly=MAD4B_Fixture_Native_Transaction::review_linked_journal($directory,$scopeProof,$scopeJob,'proof_ingest',$journalHash);
   ck($reviewOnly['review']['state']==='CONFLICT_OR_PARTIAL_HOLD'||$reviewOnly['review']['state']==='WRITER_CHANGED_HOLD',
      $env.' pinned intent reviewed against actual isolated storage');
   ck($reviewOnly['physical_count']===count($linkedNames)&&$reviewOnly['scope_sha256']===$expectedLinked['scope_sha256']
      &&$reviewOnly['journal_content_matched']&&!$reviewOnly['independent_journal_authenticity_verified']
      &&$reviewOnly['cache']===null&&!$reviewOnly['dispatch_attempted']&&!$reviewOnly['retry_allowed'],
      $env.' coordinator preserves saved scope and remains read only');
   try{$journal::load_linked_pinned($directory,$scopeProof,$scopeJob,'proof_ingest',str_repeat('0',64));throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_JOURNAL_PIN_MISMATCH_HOLD',$env.' wrong retained content digest held');}
   try{$journal::load_linked_pinned($directory,$scopeProof,$scopeJob,'proof_ingest','invalid');throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
   catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_JOURNAL_PIN_INVALID_HOLD',$env.' malformed retained content digest held');}
   // Synthetic disposable keys, not enrolled authority records.
   $fixtureNames=[];$pre=[];
   foreach($fullNames as $role=>$unused){
    $fixtureNames[$role]='fixture_combined-'.$env.'_'.$role;
    $pre[$role]=in_array($role,['proof','certificate','legacy_profile'],true)?null:['bytes'=>serialize(['fixture'=>$role]),'autoload'=>'off'];
   }
   $db=connection();
   try{
    foreach($fixtureNames as $role=>$name){
     if($pre[$role]===null)continue;
     $st=$db->prepare("INSERT INTO fixture_options(option_name,option_value,autoload) VALUES (?,?,'off')");
     $st->bind_param('ss',$name,$pre[$role]['bytes']);$st->execute();$st->close();
    }
    // Extra inert fixture records model linked dependencies. No real grant records.
    $lockNames=$fixtureNames;$lockPre=$pre;
    foreach(array_diff_key($linkedNames,$fullNames) as $role=>$unused){
     $name='fixture_linked-'.$env.'_'.$role;$lockNames[$role]=$name;
     $bytes=serialize(['fixture'=>'linked immutable row']);
     $lockPre[$role]=['bytes'=>$bytes,'autoload'=>'off'];
     $st=$db->prepare("INSERT INTO fixture_options(option_name,option_value,autoload) VALUES (?,?,'off')");
     $st->bind_param('ss',$name,$bytes);$st->execute();$st->close();
    }
    $competitor=connection();$competitor->query('SET SESSION innodb_lock_wait_timeout=1');
    try{
     $state=MAD4B_Fixture_Native_Transaction::run($lockNames,$lockPre,
       function($locked,$rows)use($lockPre,$lockNames,$competitor,$env){
        ck($rows===$lockPre,$env.' expanded scope locked exact inert rows');
        $name=$lockNames['native_principal_slot_grant'];$blocked=false;
        $st=$competitor->prepare("UPDATE fixture_options SET option_value='fixture drift' WHERE option_name=?");
        $st->bind_param('s',$name);
        try{$ok=$st->execute();$blocked=$ok===false&&$st->errno===1205;}
        catch(mysqli_sql_exception $e){if($e->getCode()!==1205)throw $e;$blocked=true;}
        finally{$st->close();}
        ck($blocked,$env.' concurrent linked resource update blocked by lock');
        return 'ALREADY_MATCHED';
       });
     ck($state==='ALREADY_MATCHED'&&MAD4B_Fixture_Native_Transaction::rows($competitor,$lockNames)===$lockPre,
      $env.' expanded scope released with no data changes');
    }finally{$competitor->close();}
    $plan=$planner::prepare('proof_ingest',$scopeProof,$checked,$pre,$epoch);
    $post=$plan['after'];
    ck($plan['before']===$pre&&$post['proof']['bytes']===serialize($scopeProof)&&!$plan['review']['authorizing'],$env.' typed proof append plan');

    $other=connection();$other->query('SET SESSION innodb_lock_wait_timeout=1');
    try{
     $state=MAD4B_Fixture_Native_Transaction::run($fixtureNames,$post,function($locked,$observed)use($scopeProof,$transition,$pre,$post,$fixtureNames,$other,$env){
      $review=$transition::review_governance($scopeProof,'proof_ingest',$pre,$post,$observed);
      ck($review['state']==='EXACT_PREIMAGE'&&$review['governance_option_scope']&&!$review['authorizing'],$env.' full locked preimage');
      foreach(['members','legacy_profile'] as $role){
       $name=$fixtureNames[$role];$blocked=false;
       $st=$other->prepare($role==='members'?"UPDATE fixture_options SET option_value='drift' WHERE option_name=?":"INSERT INTO fixture_options(option_name,option_value,autoload) VALUES (?,'drift','off')");
       $st->bind_param('s',$name);
       try{$ok=$st->execute();$blocked=$ok===false&&$st->errno===1205;}
       catch(mysqli_sql_exception $e){if($e->getCode()!==1205)throw $e;$blocked=true;}
       finally{$st->close();}
       ck($blocked,$env.' concurrent '.$role.' change blocked by lock');
      }
      MAD4B_Fixture_Native_Transaction::apply($locked,$fixtureNames,$pre,$post);
      return $review['state'];
     });
     ck($state==='COMMITTED'&&MAD4B_Fixture_Native_Transaction::rows($other,$fixtureNames)===$post,$env.' full scope committed and independently read');
     $digests=MAD4B_Original313_Option_Storage_Readback_V1::observe($fixtureNames);
     ck($digests['rows']===$transition::review_governance($scopeProof,'proof_ingest',$pre,$post,$post)['after'],$env.' full scope independent digest readback');
    }finally{$other->close();}
    $certPlan=$planner::prepare('certificate_append',$scopeProof,$checked,$post,$epoch);
    $certPost=$certPlan['after'];
    $encoded=(new ReflectionMethod(MAD4B_Original_313_Receipt_Recovery_Finalizer_V1::class,'encode'))->invoke(null,$scopeProof);
    $certificate=$planner::certificate($scopeProof,$checked,$epoch);
    ck($certificate['independent_proof_sha256']===hash('sha256',$encoded)&&$certPost['certificate']['bytes']===serialize($certificate),$env.' certificate plan matches original canonical codec');
    $run=function($plan,$lost=false,$notSent=false)use($scopeProof,$transition,$fixtureNames){
     return MAD4B_Fixture_Native_Transaction::run($fixtureNames,$plan['after'],function($locked,$observed)use($plan,$scopeProof,$transition,$fixtureNames){
      $review=$transition::review_governance($scopeProof,'certificate_append',$plan['before'],$plan['after'],$observed);
      if($review['state']==='CONFLICT_OR_PARTIAL')throw new RuntimeException('FIXTURE_RECOVERY_CONFLICT');
      if($review['state']==='EXACT_PREIMAGE')MAD4B_Fixture_Native_Transaction::apply($locked,$fixtureNames,$plan['before'],$plan['after']);
      return $review['state'];
     },$lost,$notSent);
    };
    $expect=$reconciler::capture($scopeProof,'certificate_append',$fixtureNames,$certPlan,
       MAD4B_Original313_Option_Storage_Readback_V1::observe($fixtureNames));
    $classify=fn($read)=>$reconciler::review($scopeProof,'certificate_append',$fixtureNames,$certPlan,$expect,$read);
    try{$run($certPlan,false,true);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
    catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_COMMIT_UNCERTAIN_RECONCILE',$env.' simulated unsent commit uncertainty');}
    $r=$classify(MAD4B_Original313_Option_Storage_Readback_V1::observe($fixtureNames));
    ck($r['state']==='EXACT_PREIMAGE_OBSERVED_HOLD'&&!$r['retry_allowed'],$env.' exact preimage holds without retry');
    // A separate explicit fixture attempt, not an automatic retry.
    $calls=0;
    $dispatch=function()use($run,$certPlan,&$calls){$calls++;return $run($certPlan,true);};
    $coordinated=MAD4B_Fixture_Native_Transaction::coordinate('/fixture-journal/'.$env,$scopeProof,'certificate_append',$fixtureNames,$certPlan,$dispatch);
    ck($calls===1&&$coordinated['dispatch_attempted']&&$coordinated['dispatch_exception_observed'],$env.' journaled dispatch committed without acknowledgement');
    ck($coordinated['review']['state']==='EXACT_POSTIMAGE_OBSERVED'&&$coordinated['cache']['state']==='CACHE_READBACK_MATCHED_OBSERVED'
       &&!$coordinated['original_313_certified'],$env.' unified journal commit and cache reconciliation');
    $again=MAD4B_Fixture_Native_Transaction::coordinate('/fixture-journal/'.$env,$scopeProof,'certificate_append',$fixtureNames,$certPlan,$dispatch);
    ck($calls===1&&!$again['dispatch_attempted']&&!$again['retry_allowed']&&$again['review']['postimage_observed'],$env.' existing journal recovers without second dispatch');
    $member=$fixtureNames['members'];$memberBytes=$certPost['members']['bytes'];
    $st=$db->prepare("UPDATE fixture_options SET option_value='fixture-drift' WHERE option_name=?");
    $st->bind_param('s',$member);$st->execute();$st->close();
    try{
     $drift=MAD4B_Fixture_Native_Transaction::coordinate('/fixture-journal/'.$env,$scopeProof,'certificate_append',$fixtureNames,$certPlan,$dispatch);
     ck($calls===1&&$drift['review']['state']==='CONFLICT_OR_PARTIAL_HOLD'&&$drift['cache']===null&&!$drift['dispatch_attempted'],$env.' prior journal governs recovery despite storage drift');
    }finally{
     $st=$db->prepare('UPDATE fixture_options SET option_value=? WHERE option_name=?');
     $st->bind_param('ss',$memberBytes,$member);$st->execute();$st->close();
    }

    $read=MAD4B_Original313_Option_Storage_Readback_V1::observe($fixtureNames);
    $r=$classify($read);
    ck($r['state']==='EXACT_POSTIMAGE_OBSERVED'&&!$r['commit_attribution_verified']&&!$r['retry_allowed'],$env.' exact postimage reconciled without repeated write');
    ck($classify(null)['state']==='READBACK_UNAVAILABLE_HOLD',$env.' missing readback holds');
    $foreign=$read;$foreign['writer_server_sha256']=str_repeat('f',64);
    ck($classify($foreign)['state']==='WRITER_CHANGED_HOLD',$env.' changed writer holds');
    $changed=$read;$changed['rows']['members']['value_sha256']=str_repeat('f',64);
    ck($classify($changed)['state']==='CONFLICT_OR_PARTIAL_HOLD',$env.' governance drift after attempt holds');
    $wrongScope=$read;$wrongScope['scope_sha256']=str_repeat('f',64);
    try{$classify($wrongScope);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
    catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_COMMIT_READBACK_SCOPE_INVALID',$env.' wrong scope readback denied');}

    $actual=MAD4B_Fixture_Native_Transaction::rows($db,$fixtureNames);
    $replay=$planner::prepare('certificate_append',$scopeProof,$checked,$actual,$epoch+90);
    ck($actual===$certPost&&$replay['after']===$certPost&&$run($replay)==='ALREADY_MATCHED',$env.' certificate replay preserves original timestamp');
    $bad=$certPost;$missingTime=$certificate;unset($missingTime['recorded_at']);
    $bad['certificate']['bytes']=serialize($missingTime);
    try{$planner::prepare('certificate_append',$scopeProof,$checked,$bad,$epoch);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
    catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_APPEND_PLAN_CONFLICT',$env.' missing recorded timestamp rejected');}
    $bad=$post;$bad['proof']['bytes'].='changed';
    try{$planner::prepare('certificate_append',$scopeProof,$checked,$bad,$epoch);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
    catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_APPEND_PLAN_STORED_PROOF_MISMATCH',$env.' mismatched stored proof rejected');}
    $wrong=$post;$wrong['members']['bytes']='drift';
    ck($transition::review_governance($scopeProof,'proof_ingest',$pre,$post,$wrong)['state']==='CONFLICT_OR_PARTIAL',$env.' governance drift conflict');
   }finally{
    foreach($fixtureNames as $name){$st=$db->prepare('DELETE FROM fixture_options WHERE option_name=?');$st->bind_param('s',$name);$st->execute();$st->close();}
    $db->close();
   }
  }
  try{MAD4B_Original313_Receipt_Recovery_Readback_V1::observe(str_repeat('d',32),str_repeat('d',32));throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
  catch(RuntimeException $e){ck($e->getMessage()==='RECOVERY_RECEIPT_OBSERVATION_SCOPE_INVALID','typed same job denied');}
  $observed=MAD4B_Original313_Option_Storage_Readback_V1::observe($names);
  $expected=MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::review_authority('certificate_append',$b,$c,$c);
  ck($observed['rows']===$expected['after']&&!$observed['authorizing']&&!$observed['cache_used'],'history shared source writer readback');
  ck($observed['writer_topology_verified']===true,'history shared source topology verified');
  try{MAD4B_Original313_Option_Storage_Readback_V1::observe(['job'=>$names['job'],'claim'=>$names['job']]);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
  catch(RuntimeException $e){ck($e->getMessage()==='DATABASE_RECEIPT_OBSERVATION_SCOPE_INVALID','history duplicate storage scope denied');}
  ck(recovery_append('certificate_append',$b,$c)==='ALREADY_MATCHED','history certificate exact replay');
  $db=connection();$transport=$names['original_transport'];
  $st=$db->prepare('UPDATE fixture_options SET option_value=? WHERE option_name=?');
  $changed=serialize(['fixture'=>'changed-transport']);
  $st->bind_param('ss',$changed,$transport);$st->execute();$st->close();
  try{recovery_append('certificate_append',$b,$c);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
  catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_RECOVERY_CONFLICT','transport drift denies certificate replay');}
  $drift=recovery_raw($db);
  ck($drift['certificate']===$c['certificate']&&$drift['original_transport']['bytes']===$changed,'certificate and changed transport preserved');
  $st=$db->prepare('UPDATE fixture_options SET option_value=? WHERE option_name=?');
  $original=$c['original_transport']['bytes'];
  $st->bind_param('ss',$original,$transport);$st->execute();$st->close();$db->close();

  $different=$c;$different['certificate']['bytes'].='different';
  try{recovery_append('certificate_append',$b,$different);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
  catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_RECOVERY_CONFLICT','history conflicting certificate denied');}
  $raw=MAD4B_Original313_Option_Storage_Readback_V1::observe($names);
  foreach([['proof_ingest',$a,$b],['certificate_append',$b,$c]] as [$phase,$old,$new]){
   // The proof cache may still be stale after certificate append. Compare the
   // complete current postimage, while only invalidating the appended role.
   if($phase==='proof_ingest')continue;
   $review=MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::review_authority($phase,$old,$new,$new);
   $repair=MAD4B_Fixture_Native_Transaction::repair_cache($names,$review,$raw['writer_server_sha256']);
   ck($repair['state']==='CACHE_READBACK_MATCHED_OBSERVED'&&!$repair['original_313_certified'],'history source certificate cache reconciliation');
  }
  // Fixture verifies proof independently; previous phase deliberately primed a stale negative entry.
  invalidate_fixture([$names['proof']]);
  ck(get_option($names['proof'])===['fixture'=>'proof']&&get_option($names['certificate'])===['fixture'=>'certificate'],'history cache repaired');
  $db=connection();ck(recovery_raw($db)===$c,'history immutable records and exact certificate preserved');$db->close();
  echo "RESULT=ISOLATED_HISTORICAL_RECEIPT_STORAGE_VERIFIED\n";
 }
}
