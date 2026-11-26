<?php
/** Private append-once intent artifact. No dispatch, grant, retry or certificate. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-recovery-commit-review.php';
final class MAD4B_Original313_Recovery_Journal_V1 {
    private static function path(string $directory,array $proof,string $phase):string {
        clearstatcache(true,$directory);
        if(!function_exists('posix_geteuid')||!function_exists('fsync')
            ||realpath($directory)!==$directory||!is_dir($directory)||is_link($directory)
            ||fileowner($directory)!==posix_geteuid()||(fileperms($directory)&0777)!==0700
            ||!preg_match('/^[a-f0-9]{32}$/D',$proof['job_id']??'')
            ||!in_array($phase,['proof_ingest','certificate_append'],true))
            throw new RuntimeException('RECOVERY_JOURNAL_SCOPE_INVALID');
        return $directory.'/'.$proof['job_id'].'.'.$phase.'.json';
    }
    private static function identity(array $proof):string {
        $fields=[];
        foreach(['job_id','original_job_id','operation_id','company','environment','site_uuid','origin','plan_sha256','readback_sha256','signature'] as $key){
            if(!is_string($proof[$key]??null)||$proof[$key]===''||strlen($proof[$key])>2048)
                throw new RuntimeException('RECOVERY_JOURNAL_PROOF_SCOPE_INVALID');
            $fields[$key]=$proof[$key];
        }
        return hash('sha256',json_encode($fields,JSON_THROW_ON_ERROR));
    }
    private static function document(array $proof,string $phase,array $names,array $expectation,?array $job=null):string {
        if($job===null)MAD4B_Original313_Recovery_Commit_Review_V1::review_persisted($proof,$phase,$names,$expectation,null);
        else MAD4B_Original313_Recovery_Commit_Review_V1::review_persisted_linked($proof,$job,$phase,$names,$expectation,null);
        return json_encode(['contract'=>'mad4b.original313.recovery-journal.v1','identity_sha256'=>self::identity($proof),
            'expectation'=>$expectation],JSON_THROW_ON_ERROR)."\n";
    }
    private static function file_stat($file):array {
        $s=fstat($file);
        if(!is_array($s)||($s['mode']&0170000)!==0100000||($s['mode']&0777)!==0600
            ||$s['uid']!==posix_geteuid()||$s['nlink']!==1||$s['size']>65536)
            throw new RuntimeException('RECOVERY_JOURNAL_FILE_UNQUALIFIED');
        return $s;
    }
    /** An existing or incomplete intent is never overwritten. */
    public static function create(string $directory,array $proof,string $phase,array $names,array $expected,?array $job=null):string {
        $path=self::path($directory,$proof,$phase);
        $data=self::document($proof,$phase,$names,$expected,$job);
        if(strlen($data)>65536)throw new RuntimeException('RECOVERY_JOURNAL_TOO_LARGE');
        $mask=umask(0077);
        try{$file=@fopen($path,'x+b');}finally{umask($mask);}
        if(!$file)throw new RuntimeException('RECOVERY_JOURNAL_EXISTS_OR_UNAVAILABLE_HOLD');
        try{
            self::file_stat($file);
            if(fwrite($file,$data)!==strlen($data)||!fflush($file)||!fsync($file))
                throw new RuntimeException('RECOVERY_JOURNAL_DURABILITY_UNCONFIRMED_HOLD');
        }finally{fclose($file);}
        $dir=@fopen($directory,'r');
        if(!$dir)throw new RuntimeException('RECOVERY_JOURNAL_DURABILITY_UNCONFIRMED_HOLD');
        try{if(!fsync($dir))throw new RuntimeException('RECOVERY_JOURNAL_DURABILITY_UNCONFIRMED_HOLD');}
        finally{fclose($dir);}
        if(self::load($directory,$proof,$phase,$names,$job)!==$expected)
            throw new RuntimeException('RECOVERY_JOURNAL_READBACK_MISMATCH_HOLD');
        return hash('sha256',$data);
    }
    public static function load(string $directory,array $proof,string $phase,array $names,?array $job=null):array {
        $data=self::read_document($directory,$proof,$phase);
        $row=self::decode_document($data);
        if(self::document($proof,$phase,$names,$row['expectation'],$job)!==$data)
            throw new RuntimeException('RECOVERY_JOURNAL_INVALID_HOLD');
        return $row['expectation'];
    }
    /** Read exact persisted names from a previously retained content digest.
     * A matching digest is not evidence of an independent issuer signature.
     */
    public static function load_linked_pinned(string $directory,array $proof,array $job,string $phase,string $digest):array {
        if(!preg_match('/^[a-f0-9]{64}$/D',$digest))
            throw new RuntimeException('RECOVERY_JOURNAL_PIN_INVALID_HOLD');
        $data=self::read_document($directory,$proof,$phase);
        if(!hash_equals($digest,hash('sha256',$data)))
            throw new RuntimeException('RECOVERY_JOURNAL_PIN_MISMATCH_HOLD');
        $row=self::decode_document($data);
        $expected=$row['expectation'];
        if(!is_array($expected['names']??null)
            ||self::document($proof,$phase,$expected['names'],$expected,$job)!==$data)
            throw new RuntimeException('RECOVERY_JOURNAL_INVALID_HOLD');
        return $expected;
    }
    private static function read_document(string $directory,array $proof,string $phase):string {
        $path=self::path($directory,$proof,$phase);
        clearstatcache(true,$path);
        if(is_link($path)||!is_file($path))throw new RuntimeException('RECOVERY_JOURNAL_UNAVAILABLE_HOLD');
        $file=@fopen($path,'rb');
        if(!$file)throw new RuntimeException('RECOVERY_JOURNAL_UNAVAILABLE_HOLD');
        try{
            $before=self::file_stat($file);$data=stream_get_contents($file,65537);$after=self::file_stat($file);
            clearstatcache(true,$path);$current=lstat($path);
            // Reading may legitimately change atime; bind stable metadata instead.
            $keys=['dev','ino','mode','nlink','uid','gid','size','mtime','ctime'];
            foreach($keys as $k)if(!is_array($current)||$before[$k]!==$after[$k]||$current[$k]!==$after[$k])
                throw new RuntimeException('RECOVERY_JOURNAL_READBACK_MISMATCH_HOLD');
            if(is_link($path)
                ||!is_string($data)||strlen($data)!==$after['size'])
                throw new RuntimeException('RECOVERY_JOURNAL_READBACK_MISMATCH_HOLD');
        }finally{fclose($file);}
        return $data;
    }
    private static function decode_document(string $data):array {
        try{$row=json_decode($data,true,16,JSON_THROW_ON_ERROR);}
        catch(Throwable $e){throw new RuntimeException('RECOVERY_JOURNAL_INVALID_HOLD');}
        if(!is_array($row)||!is_array($row['expectation']??null))
            throw new RuntimeException('RECOVERY_JOURNAL_INVALID_HOLD');
        return $row;
    }
}
