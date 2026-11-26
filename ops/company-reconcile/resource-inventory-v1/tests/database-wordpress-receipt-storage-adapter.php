<?php
/** Reusable isolated storage adapter, deliberately unavailable on a live site. */
defined('ABSPATH') || exit;
final class MAD4B_Fixture_Database_Receipt_Storage {
    public static function finish(string $id,array $before,array $after,bool $inject=false):string {
        global $wpdb;
        if(PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture'
            ||$wpdb->options!=='fixture_options'||DB_HOST!=='localhost:/fixture-socket/db.sock'
            ||file_exists(ABSPATH.'wp-config.php')||!file_exists('/fixture-socket/db.sock')
            ||!preg_match('/^[a-f0-9]{32}$/D',$id))
            throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
        $guard=MAD4B_SCP_Database_Transaction_Guard::class;
        $topology=MAD4B_SCP_Database_Topology::class;
        if($guard::assert_no_external_transaction()!==true||is_wp_error($writer=$topology::assert_write_ready(true)))
            throw new RuntimeException('FIXTURE_WRITER_NOT_READY');
        $reader=MAD4B_Original313_Database_Receipt_Readback_V1::class;
        $names=['job'=>MAD4B_Central_VPS_Broker_V1::JOB.$id,'claim'=>MAD4B_Central_VPS_Broker_V1::CLAIM.$id,
                'pending'=>$reader::PENDING.$id,'finish'=>$reader::FINISH.$id];
        $db=new mysqli('localhost','root','','resource_fixture',0,'/fixture-socket/db.sock');
        $db->set_charset('utf8mb4');
        $session=$db->query('SELECT CONNECTION_ID() AS id,DATABASE() AS db,@@hostname AS host,@@port AS port,@@read_only AS ro,@@autocommit AS ac')->fetch_assoc();
        if($session['db']!==$writer['database_name']||$session['host']!==$writer['server_hostname']
            ||(int)$session['port']!==$writer['server_port']||(int)$session['ro']!==0||(int)$session['ac']!==1){
            $db->close();throw new RuntimeException('FIXTURE_WRITER_MISMATCH');
        }
        $engine=$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fixture_options'")->fetch_row();
        if(($engine[0]??null)!=='InnoDB'){$db->close();throw new RuntimeException('FIXTURE_STORAGE_NOT_TRANSACTIONAL');}
        $db->begin_transaction();
        $committing=false;
        try{
            $observed=[];
            foreach($names as $k=>$name){
                $st=$db->prepare('SELECT option_value,autoload FROM fixture_options WHERE option_name=? FOR UPDATE');
                $st->bind_param('s',$name);$st->execute();$st->bind_result($v,$autoload);
                $observed[$k]=$st->fetch()===true?['bytes'=>$v,'autoload'=>$autoload]:null;$st->close();
            }
            $review=MAD4B_Original313_Database_Storage_Transition_V1::review($before,$after,$observed);
            if($review['state']==='CONFLICT_OR_PARTIAL')throw new RuntimeException('FIXTURE_PREIMAGE_CHANGED');
            if($review['state']==='EXACT_PREIMAGE'){
                $name=$names['finish'];$value=$after['finish']['bytes'];
                $st=$db->prepare("INSERT INTO fixture_options(option_name,option_value,autoload) VALUES (?,?,'off')");
                $st->bind_param('ss',$name,$value);$st->execute();$st->close();
                foreach(['pending','job'] as $k){
                    $name=$names[$k];$old=$before[$k]['bytes'];$new=$after[$k]['bytes'];$autoload=$before[$k]['autoload'];
                    $st=$db->prepare('UPDATE fixture_options SET option_value=? WHERE option_name=? AND BINARY option_value=BINARY ? AND BINARY autoload=BINARY ?');
                    $st->bind_param('ssss',$new,$name,$old,$autoload);$st->execute();$n=$st->affected_rows;$st->close();
                    if($n!==1)throw new RuntimeException('FIXTURE_CAS_FAILED');
                    if($inject&&$k==='pending')throw new RuntimeException('FIXTURE_INJECTED_FAILURE');
                }
            }
            $current=$db->query('SELECT CONNECTION_ID() AS id,DATABASE() AS db,@@hostname AS host,@@port AS port,@@read_only AS ro,@@autocommit AS ac')->fetch_assoc();
            if($current!==$session)throw new RuntimeException('FIXTURE_WRITER_CHANGED');
            $committing=true;
            $db->commit();
            return $review['state']==='ALREADY_MATCHED'?'ALREADY_MATCHED':'COMMITTED';
        }catch(Throwable $e){
            if($committing)throw new RuntimeException('FIXTURE_COMMIT_UNCERTAIN_RECONCILE',0,$e);
            $db->rollback();throw $e;
        }finally{$db->close();}
    }
}
