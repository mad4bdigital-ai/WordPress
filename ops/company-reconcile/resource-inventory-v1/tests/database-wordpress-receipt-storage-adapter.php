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
        $reader=MAD4B_Original313_Database_Receipt_Readback_V1::class;
        $names=['job'=>MAD4B_Central_VPS_Broker_V1::JOB.$id,'claim'=>MAD4B_Central_VPS_Broker_V1::CLAIM.$id,
                'pending'=>$reader::PENDING.$id,'finish'=>$reader::FINISH.$id];
        return MAD4B_Fixture_Native_Transaction::run($names,$after,function($db,$observed)use($names,$before,$after,$inject){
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
            return $review['state'];
        });
    }
}
