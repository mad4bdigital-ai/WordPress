<?php
namespace DynamicFilterSEOBridge\Runtime;

/** Append-only derived checkpoint. The manifest is the only commit point. */
final class TopologyCheckpoint {
    const PREFIX='dfsb_topology_part_';
    const LISTS=['bindings','querySurfaces','templateReferences','scanQueue','filterSurfaces'];
    const MAPS=['providerIds','scheduled','scanned','filterDefinitions','listingDocuments'];
    // Append-only observations do not participate in discovery of the next document.
    const OBSERVATIONS=['bindings','querySurfaces','templateReferences','filterSurfaces','listingDocuments'];

    private static function key(string $run,int $seq):string{return self::PREFIX.$run.'_'.$seq;}
    private static function valid(array $m):bool{
        return ($m['format']??0)===2&&is_string($m['run']??null)&&preg_match('/^[a-f0-9]{32}$/D',$m['run'])
            &&is_int($m['parts']??null)&&$m['parts']>0&&is_array($m['scan']??null);
    }
    private static function readPart(array $manifest,int $seq):array{
        $key=self::key($manifest['run'],$seq);
        $part=get_option($key,false);
        // Non-autoloaded immutable chunks must not accumulate in WordPress' request cache.
        if(function_exists('wp_cache_delete'))wp_cache_delete($key,'options');
        if(!is_array($part)||($part['seq']??0)!==$seq||($part['run']??'')!==$manifest['run']
            ||!is_array($part['delta']??null)||($part['digest']??'')!==hash('sha256',serialize($part['delta'])))return [];
        $delta=$part['delta'];
        foreach(array_merge(self::LISTS,self::MAPS) as $field)if(!is_array($delta[$field]??null))return [];
        return $delta;
    }

    public static function load(array $manifest,bool $workingOnly=false,?array $fields=null):array{
        if(!self::valid($manifest))return [];
        $state=$manifest['scan'];
        foreach(array_merge(self::LISTS,self::MAPS) as $field)$state[$field]=[];
        for($seq=1;$seq<=$manifest['parts'];$seq++){
            $delta=self::readPart($manifest,$seq);
            if(!$delta)return [];
            if($seq===1)$state['templates']=$delta['templates']??null;
            foreach(array_merge(self::LISTS,self::MAPS) as $field){
                if(($workingOnly&&in_array($field,self::OBSERVATIONS,true))||($fields!==null&&!in_array($field,$fields,true)))continue;
                foreach($delta[$field] as $k=>$v){
                    if(in_array($field,self::LISTS,true))$state[$field][]=$v;
                    else $state[$field][$k]=$v;
                }
            }
        }
        if(!is_array($state['templates']??null)||!is_int($state['queueIndex']??null)||$state['queueIndex']<0
            ||(($fields===null||in_array('scanQueue',$fields,true))&&$state['queueIndex']>count($state['scanQueue'])))return [];
        return $state;
    }

    /** Stream validated immutable chunks without assembling the graph. */
    public static function parts(array $manifest):\Generator{
        if(!self::valid($manifest))throw new \RuntimeException('topology_checkpoint_manifest_invalid');
        for($seq=1;$seq<=$manifest['parts'];$seq++){
            $delta=self::readPart($manifest,$seq);
            if(!$delta)throw new \RuntimeException('topology_checkpoint_part_invalid');
            yield $seq=>$delta;
        }
    }

    /** Read historical observations only at finalization; corruption prevents promotion. */
    public static function restoreObservations(array $manifest):array{
        if(!self::valid($manifest))throw new \RuntimeException('topology_checkpoint_manifest_invalid');
        $out=array_fill_keys(self::OBSERVATIONS,[]);
        for($seq=1;$seq<=$manifest['parts'];$seq++){
            $delta=self::readPart($manifest,$seq);
            if(!$delta)throw new \RuntimeException('topology_checkpoint_part_invalid');
            foreach(self::OBSERVATIONS as $field){
                foreach($delta[$field] as $key=>$value){
                    if(in_array($field,self::LISTS,true))$out[$field][]=$value;
                    else $out[$field][$key]=$value;
                }
            }
        }
        return $out;
    }

    public static function save(string $option,string $generation,string $build,array $priorManifest,array $before,array $after,bool $workingOnly=false):bool{
        $resume=self::valid($priorManifest)&&$before&&($before['fingerprint']??null)===($after['fingerprint']??null)
            &&($priorManifest['generation']??null)===$generation&&($priorManifest['build']??null)===$build;
        if(!$resume)$before=[];
        $run=$resume?$priorManifest['run']:bin2hex(random_bytes(16));
        $seq=$resume?$priorManifest['parts']+1:1;
        $delta=[];
        if(!$resume)$delta['templates']=$after['templates'];
        foreach(self::LISTS as $field){
            // Native queues contain document IDs and reference chains only.
            // Processed entries may lose a null data field; it has no meaning.
            $delta[$field]=$workingOnly&&in_array($field,self::OBSERVATIONS,true)?$after[$field]:array_slice($after[$field],count($before[$field]??[]));
            unset($after[$field]);
        }
        foreach(self::MAPS as $field){
            $delta[$field]=$workingOnly&&in_array($field,self::OBSERVATIONS,true)?$after[$field]:array_diff_key($after[$field],$before[$field]??[]);
            unset($after[$field]);
        }
        unset($after['templates']);
        $part=['run'=>$run,'seq'=>$seq,'delta'=>$delta,'digest'=>hash('sha256',serialize($delta))];
        $key=self::key($run,$seq);
        if(!update_option($key,$part,false)&&get_option($key)!==$part)return false;
        $manifest=['format'=>2,'generation'=>$generation,'build'=>$build,'run'=>$run,'parts'=>$seq,'scan'=>$after];
        if(!update_option($option,$manifest,false)&&get_option($option)!==$manifest)return false;
        return true;
    }

    /** Bounded garbage collection of abandoned or completed runs under worker lock. */
    public static function prune($db,array $active,array $completed=[]):void{
        if(!method_exists($db,'get_col')||!method_exists($db,'esc_like'))return;
        $prefix=$db->esc_like(self::PREFIX).'%';
        $keep=self::valid($active)?$db->esc_like(self::PREFIX.$active['run'].'_').'%':'';
        $keepComplete=self::valid($completed)?$db->esc_like(self::PREFIX.$completed['run'].'_').'%':'';
        $keys=$db->get_col($db->prepare("SELECT option_name FROM {$db->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s ORDER BY option_name LIMIT 20",[$prefix,$keep,$keepComplete]));
        foreach((array)$keys as $key){
            if(preg_match('/^dfsb_topology_part_[a-f0-9]{32}_[1-9][0-9]*$/D',$key)
                &&(!self::valid($active)||strpos($key,self::PREFIX.$active['run'].'_')!==0)
                &&(!self::valid($completed)||strpos($key,self::PREFIX.$completed['run'].'_')!==0))delete_option($key);
        }
    }
}
