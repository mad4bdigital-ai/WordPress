<?php
/** Provider counters and native HTTP outcomes, never keys, URLs or payloads. */
final class MAD4B_Architecture_Runtime_Channels {
    private ?object $cache=null;
    private ?array $baseline=null;
    private bool $active=false;
    private array $http=[];
    private bool $httpTruncated=false;
    private int $httpTotal=0;
    private const COUNTERS=[
        'reads'=>'cache_total','local_hits'=>'count_hit_incall','backend_hits'=>'count_hit',
        'local_misses'=>'count_miss_incall','backend_misses'=>'count_miss','backend_set_attempts'=>'count_set'
    ];
    private function snapshot($object):?array{
        if(!is_object($object)||get_class($object)!=='WP_Object_Cache')return null;
        try{
            $ref=new ReflectionClass($object);
            $file=$ref->getFileName();
            if(!is_string($file)||!str_ends_with(str_replace(chr(92),'/',$file),'/litespeed-cache/src/object-cache-wp.cls.php'))return null;
            $raw=get_mangled_object_vars($object);$counts=[];
            foreach(self::COUNTERS as $key=>$property){
                $value=$raw["\0WP_Object_Cache\0".$property]??null;
                if(!is_int($value)||$value<0||$value>1000000000)return null;
                $counts[$key]=$value;
            }
            if($counts['reads']!==$counts['local_hits']+$counts['backend_hits']+$counts['local_misses']+$counts['backend_misses'])return null;
            $hash=hash_file('sha256',$file);
            return is_string($hash)?['source_sha256'=>$hash,'counts'=>$counts]:null;
        }catch(Throwable $e){return null;}
    }
    public function begin($cache):void{
        if($this->active)return;
        $this->active=true;$this->cache=is_object($cache)?$cache:null;$this->baseline=$this->snapshot($cache);
    }
    private function httpEvent(string $method,string $event):void{
        if(!$this->active)return;
        if($this->httpTotal>=1000){$this->httpTruncated=true;return;}
        $method=strtoupper($method);
        if(!in_array($method,['GET','HEAD','POST','PUT','PATCH','DELETE','OPTIONS','CONNECT','TRACE'],true))$method='OTHER';
        $this->httpTotal++;
        $key=$method.':'.$event;
        if(!isset($this->http[$key]))$this->http[$key]=['method'=>$method,'event'=>$event,'count'=>0];
        $this->http[$key]['count']++;
    }
    public function httpPre(string $method,bool $shortCircuited):void{
        $this->httpEvent($method,$shortCircuited?'PRE_SHORT_CIRCUITED':'PRE_CONTINUES');
    }
    public function httpOutcome(string $method,string $outcome):void{
        $this->httpEvent($method,in_array($outcome,['API_BLOCKED','API_ERROR','RESPONSE_2XX','RESPONSE_3XX','RESPONSE_4XX','RESPONSE_5XX'],true)?$outcome:'OUTCOME_UNRESOLVED');
    }
    public function finish($cache):array{
        $current=$this->snapshot($cache);$delta=null;
        $before=$this->baseline;
        if($before&&$current&&$cache===$this->cache&&$before['source_sha256']===$current['source_sha256']){
            $candidate=[];
            foreach($current['counts'] as $key=>$n){
                $v=$n-$before['counts'][$key];if($v<0||$v>1000000){$candidate=[];break;}
                $candidate[$key]=$v;
            }
            if($candidate)$delta=$candidate;
        }
        return ['object_cache'=>['lane'=>'litespeed_instance_counter_delta','state'=>$delta!==null?'OBSERVED':'UNRESOLVED',
                'source_sha256'=>$delta!==null?$before['source_sha256']:null,'counts'=>$delta,
                'certifies_backend_mutations'=>false,'certifies_delete_history'=>false],
            'http'=>['lane'=>'wordpress_http_api_hooks','total'=>$this->httpTotal,'groups'=>array_values($this->http),
                'truncated'=>$this->httpTruncated,'certifies_network_transmission'=>false,'certifies_complete_history'=>false]];
    }
}
