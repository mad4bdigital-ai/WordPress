<?php
/** Opt-in passive diagnostic for the native policy protocol. No payload export. */
final class MAD4B_Architecture_Runtime_Policy {
    private string $root;
    private WeakMap $objects;
    private array $files=[],$events=[];
    private int $next=0,$unresolved=0;
    private bool $truncated=false,$attached=false;
    public function __construct(string $root){
        $real=realpath($root);
        if(!$real)throw new InvalidArgumentException('invalid root');
        $this->root=rtrim($real,'/');$this->objects=new WeakMap();
    }
    public function attach():void {
        if(!$this->attached){add_action('all',[$this,'observe'],PHP_INT_MIN,3);$this->attached=true;}
    }
    public function detach():void {
        if($this->attached){remove_action('all',[$this,'observe'],PHP_INT_MIN);$this->attached=false;}
    }
    public function observe($hook,$object=null,$policy=null):void {
        if(!is_string($hook)||strlen($hook)>180||!preg_match('~^mad4b/native_[a-z0-9_]+_policy/[a-z0-9_/-]+$~D',$hook))return;
        if(count($this->events)>=250||$this->unresolved>=250){$this->truncated=true;return;}
        try{
            if(!is_object($object)||!is_string($policy)||strlen($policy)>128||!preg_match('/^[a-z][a-z0-9_.-]*\.v[1-9][0-9]*$/D',$policy)){$this->unresolved++;return;}
            $class=strtolower(get_class($object));
            if(!preg_match('/^[a-z0-9_]+(?:\\\\[a-z0-9_]+)*$/D',$class)){$this->unresolved++;return;}
            // The nearest actual global do_action frame carries the emission callsite,
            // even when the caller is an anonymous WordPress callback.
            $source=null;
            foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,16) as $f){
                if(isset($f['class'])||!in_array($f['function']??null,['do_action','apply_filters','do_action_ref_array','apply_filters_ref_array'],true))continue;
                if($f['function']!=='do_action')break;
                $path=isset($f['file'])?realpath($f['file']):false;$line=$f['line']??null;
                if(!$path||!str_starts_with($path,$this->root.'/')||!is_int($line)||$line<1)break;
                $relative=substr($path,strlen($this->root)+1);
                if(!preg_match('~^wp-content/(plugins|mu-plugins)/[A-Za-z0-9_./-]+\.php$~D',$relative))break;
                if(!array_key_exists($path,$this->files)){
                    if(count($this->files)>=100){$this->truncated=true;break;}
                    $size=filesize($path);
                    if($size===false||$size>2097152)break;
                    $body=file_get_contents($path,false,null,0,2097153);
                    $this->files[$path]=is_string($body)&&strlen($body)<2097153?['path'=>$relative,'blob'=>sha1('blob '.strlen($body)."\0".$body),'sha256'=>hash('sha256',$body)]:null;
                }
                if($this->files[$path]!==null)$source=$this->files[$path]+['line'=>$line];
                break;
            }
            if($source===null){$this->unresolved++;return;}
            if(!isset($this->objects[$object])){
                if($this->next>=250){$this->truncated=true;return;}
                $this->objects[$object]=++$this->next;
            }
            $this->events[]=['ordinal'=>count($this->events)+1,'hook'=>$hook,'policy_id'=>$policy,
                'object_ordinal'=>$this->objects[$object],'object_class'=>$class,'source'=>$source];
        }catch(Throwable $e){$this->unresolved++;}
    }
    public function report():array {
        return ['contract'=>'mad4b.native-policy-runtime-observation.v1','events'=>$this->events,
            'unresolved'=>$this->unresolved,'truncated'=>$this->truncated,'coverage_complete'=>false,
            'ownership_certified'=>false,'authorizing'=>false];
    }
}
