<?php
/** Internal coordination candidate. No routes, grants or public execution entrypoint. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-recovery-journal.php';
require_once __DIR__.'/class-mad4b-original313-receipt-cache-reconciliation.php';
trait MAD4B_Original313_Recovery_Coordinator_V1 {
    use MAD4B_Original313_Receipt_Cache_Reconciliation_V1;
    private static function reconcile_journaled_recovery(string $directory,array $proof,string $phase,array $names):array {
        $journal=MAD4B_Original313_Recovery_Journal_V1::class;
        $expected=$journal::load($directory,$proof,$phase,$names);
        try{$read=MAD4B_Original313_Option_Storage_Readback_V1::observe($names);}
        catch(Throwable $e){$read=null;}
        $review=MAD4B_Original313_Recovery_Commit_Review_V1::review_persisted($proof,$phase,$names,$expected,$read);
        $cache=null;
        if($review['postimage_observed'])
            $cache=self::reconcile_receipt_cache($names,$expected,$expected['writer_server_sha256']);
        return ['review'=>$review,'cache'=>$cache,'dispatch_attempted'=>false,
            'authorizing'=>false,'operational_ready'=>false,'original_313_certified'=>false,'retry_allowed'=>false];
    }
    /** Read-only V2 recovery. Exact scope comes from the pinned prior intent,
     * never rediscovery against mutable current parents. No dispatch or cache write.
     */
    private static function review_pinned_linked_recovery(string $directory,array $proof,array $job,string $phase,string $digest):array {
        $journal=MAD4B_Original313_Recovery_Journal_V1::class;
        $expected=$journal::load_linked_pinned($directory,$proof,$job,$phase,$digest);
        $names=$expected['names'];
        try{$read=MAD4B_Original313_Option_Storage_Readback_V1::observe($names);}
        catch(Throwable $e){$read=null;}
        $review=MAD4B_Original313_Recovery_Commit_Review_V1::review_persisted_linked(
            $proof,$job,$phase,$names,$expected,$read);
        // Detect disappearance or replacement of the intent during readback.
        if($journal::load_linked_pinned($directory,$proof,$job,$phase,$digest)!==$expected)
            throw new RuntimeException('RECOVERY_JOURNAL_READBACK_MISMATCH_HOLD');
        return ['review'=>$review,'scope_sha256'=>$expected['scope_sha256'],'physical_count'=>count($names),
            'journal_content_matched'=>true,'independent_journal_authenticity_verified'=>false,
            'cache'=>null,'dispatch_attempted'=>false,'authorizing'=>false,'operational_ready'=>false,
            'original_313_certified'=>false,'retry_allowed'=>false];
    }
    /** Only a trusted typed consuming adapter may supply dispatch, after original authority verification.
     * An existing intent is never an instruction to dispatch again.
     */
    private static function journaled_recovery_attempt(string $directory,array $proof,string $phase,array $names,array $plan,callable $dispatch):array {
        $journal=MAD4B_Original313_Recovery_Journal_V1::class;
        $review=MAD4B_Original313_Recovery_Commit_Review_V1::class;
        // Recover a prior intent before considering a new plan or reading its preimage.
        try{return self::reconcile_journaled_recovery($directory,$proof,$phase,$names);}
        catch(RuntimeException $e){
            if($e->getMessage()!=='RECOVERY_JOURNAL_UNAVAILABLE_HOLD')throw $e;
        }
        $pre=MAD4B_Original313_Option_Storage_Readback_V1::observe($names);
        $expected=$review::capture($proof,$phase,$names,$plan,$pre);
        try{$journal::create($directory,$proof,$phase,$names,$expected);}
        catch(RuntimeException $e){
            if($e->getMessage()!=='RECOVERY_JOURNAL_EXISTS_OR_UNAVAILABLE_HOLD')throw $e;
            return self::reconcile_journaled_recovery($directory,$proof,$phase,$names);
        }
        // Already observed postimage requires no write even on the first call.
        $attempted=$pre['rows']===$expected['before'];
        $uncertain=false;
        if($attempted){
            try{$dispatch();}
            catch(Throwable $e){$uncertain=true;}
        }
        $result=self::reconcile_journaled_recovery($directory,$proof,$phase,$names);
        $result['dispatch_attempted']=$attempted;
        $result['dispatch_exception_observed']=$uncertain;
        return $result;
    }
}
