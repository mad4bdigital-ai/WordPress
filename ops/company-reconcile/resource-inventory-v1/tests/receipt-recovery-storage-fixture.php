<?php
/** Disposable fixture only: synthetic option names, no live broker records. */
if(PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture'||
 DB_HOST!=='localhost:/fixture-socket/db.sock'||file_exists(ABSPATH.'wp-config.php'))
 throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
require __DIR__.'/recovery-storage-transition.php';
function recovery_names(){
 return array_combine(MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::KEYS,
 array_map(fn($k)=>'fixture_history_'.$k,MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::KEYS));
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
 $out=[];
 foreach(recovery_names() as $k=>$name){
  $st=$db->prepare('SELECT option_value,autoload FROM fixture_options WHERE option_name=?'.($lock?' FOR UPDATE':''));
  $st->bind_param('s',$name);$st->execute();$st->bind_result($v,$a);
  $out[$k]=$st->fetch()===true?['bytes'=>$v,'autoload'=>$a]:null;$st->close();
 }
 return $out;
}
function recovery_append($phase,$before,$after,$inject=false,$observe_wait=false){
 global $wpdb;
 if($wpdb->options!=='fixture_options'||MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)
  throw new RuntimeException('FIXTURE_SCOPE_CHANGED');
 $writer=MAD4B_SCP_Database_Topology::assert_write_ready(true);
 if(is_wp_error($writer))throw new RuntimeException('FIXTURE_WRITER_NOT_READY');
 $db=connection();
 $session=$db->query('SELECT CONNECTION_ID() AS id,DATABASE() AS db,@@hostname AS host,@@port AS port,@@read_only AS ro,@@autocommit AS ac')->fetch_assoc();
 try{
  if($session['db']!==$writer['database_name']||$session['host']!==$writer['server_hostname']||
    (int)$session['port']!==$writer['server_port']||(int)$session['ro']!==0||(int)$session['ac']!==1)
   throw new RuntimeException('FIXTURE_WRITER_CHANGED');
  $engine=$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fixture_options'")->fetch_row();
  if(($engine[0]??null)!=='InnoDB')throw new RuntimeException('FIXTURE_NOT_TRANSACTIONAL');
  $db->begin_transaction();$committing=false;
  try{
   $review=MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::review($phase,$before,$after,recovery_raw($db,true));
   if($review['state']==='CONFLICT_OR_PARTIAL')throw new RuntimeException('FIXTURE_RECOVERY_CONFLICT');
   if($review['state']==='EXACT_PREIMAGE'){
    $k=$review['append_role'];$name=recovery_names()[$k];$v=$after[$k]['bytes'];
    $st=$db->prepare("INSERT INTO fixture_options(option_name,option_value,autoload) VALUES (?,?,'off')");
    $st->bind_param('ss',$name,$v);$st->execute();$st->close();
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
   if($db->query('SELECT CONNECTION_ID() AS id,DATABASE() AS db,@@hostname AS host,@@port AS port,@@read_only AS ro,@@autocommit AS ac')->fetch_assoc()!==$session)
    throw new RuntimeException('FIXTURE_WRITER_CHANGED');
   $committing=true;$db->commit();
   return $review['state']==='ALREADY_MATCHED'?'ALREADY_MATCHED':'COMMITTED';
  }catch(Throwable $e){
   if($committing)throw new RuntimeException('FIXTURE_RECOVERY_COMMIT_UNCERTAIN',0,$e);
   $db->rollback();throw $e;
  }
 }finally{$db->close();}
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
  ck(recovery_append('proof_ingest',$a,$b)==='COMMITTED','history proof committed');
  ck(recovery_append('proof_ingest',$a,$b)==='ALREADY_MATCHED','history proof exact replay');
  ck(get_option($names['proof'],false)===false,'history stale proof negative cache after commit');
 }elseif($phase==='history_holder'){
  ck(recovery_append('certificate_append',$b,$c,false,true)==='COMMITTED','history first writer committed');
 }elseif($phase==='history_contender'){
  ck(recovery_append('certificate_append',$b,$c)==='ALREADY_MATCHED','history second writer recognized committed certificate');
  ck(get_option($names['certificate'],false)===false,'history stale negative cache after commit');
 }elseif($phase==='history_readback'){
  $db=connection();ck(recovery_raw($db)===$c,'history independent bytes all seven rows');$db->close();
  ck(recovery_append('certificate_append',$b,$c)==='ALREADY_MATCHED','history certificate exact replay');
  $different=$c;$different['certificate']['bytes'].='different';
  try{recovery_append('certificate_append',$b,$different);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
  catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_RECOVERY_CONFLICT','history conflicting certificate denied');}
  invalidate_fixture(array_values($names));
  ck(get_option($names['proof'])===['fixture'=>'proof']&&get_option($names['certificate'])===['fixture'=>'certificate'],'history cache repaired');
  $db=connection();ck(recovery_raw($db)===$c,'history immutable records and exact certificate preserved');$db->close();
  echo "RESULT=ISOLATED_HISTORICAL_RECEIPT_STORAGE_VERIFIED\n";
 }
}
