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
                MAD4B_Fixture_Native_Transaction::apply($db,$names,$before,$after,static function($role)use($inject){
                    if($inject&&$role==='pending')throw new RuntimeException('FIXTURE_INJECTED_FAILURE');
                });
            }
            return $review['state'];
        });
    }
}
