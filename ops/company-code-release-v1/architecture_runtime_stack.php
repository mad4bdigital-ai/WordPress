<?php
/** Bounded passive stack observation. No argument values, object values,
 * factory calls, autoloading or target execution. Not a full runtime trace. */
final class MAD4B_Architecture_Runtime_Stack {
    private array $files=[];
    private WeakMap $objects;
    private int $next=0;
    private string $root;
    public function __construct(string $root,private array $prefixes){
        $real=realpath($root);
        if(!$real||!$prefixes)throw new InvalidArgumentException('invalid observation scope');
        $this->root=rtrim($real,'/');
        $this->objects=new WeakMap();
    }
    private function source($file):?array{
        $real=is_string($file)?realpath($file):false;
        if(!$real||!str_starts_with($real,$this->root.'/'))return null;
        $path=substr($real,strlen($this->root)+1);
        if(!preg_match('~^[A-Za-z0-9_./-]+\.php$~D',$path))return null;
        $allowed=false;
        foreach($this->prefixes as $prefix)if(str_starts_with($path,$prefix.'/')){$allowed=true;break;}
        if(!$allowed)return null;
        if(!array_key_exists($real,$this->files)){
            if(count($this->files)>=250||filesize($real)>2097152)return null;
            $body=file_get_contents($real);
            $this->files[$real]=is_string($body)?['path'=>$path,'blob'=>sha1('blob '.strlen($body)."\0".$body),'sha256'=>hash('sha256',$body)]:null;
        }
        return $this->files[$real];
    }
    private function className(object $object):?string{
        $name=strtolower(get_class($object));
        return preg_match('/^[A-Za-z0-9_]+(?:\\\\[A-Za-z0-9_]+)*$/D',$name)?$name:null;
    }
    private function objectId(object $object):?int{
        if(isset($this->objects[$object]))return $this->objects[$object];
        if($this->next>=256)return null;
        return $this->objects[$object]=++$this->next;
    }
    private function receiver(object $object):?array{
        $name=$this->className($object);$id=$this->objectId($object);
        if($name===null||$id===null)return null;
        // Only public, initialized properties already present; no getter,
        // magic access, recursive walk or scalar content serialization.
        $props=[];$seen=0;$truncated=false;
        foreach(get_mangled_object_vars($object) as $key=>$value){
            if(++$seen>128||count($props)>=32){$truncated=true;break;}
            if(!is_object($value)||!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,79}$/D',$key))continue;
            $class=$this->className($value);$child=$this->objectId($value);
            if($class!==null&&$child!==null)$props[]=['property'=>$key,'class'=>$class,'object_ordinal'=>$child];
        }
        return ['class'=>$name,'object_ordinal'=>$id,'object_properties'=>$props,'properties_truncated'=>$truncated];
    }
    public function capture(array $frames,array $nativeObjects=[]):array{
        $out=[];$previous=null;$skipped=0;
        foreach(array_slice($frames,0,64) as $frame){
            try{
                $fn=$frame['function']??null;$class=$frame['class']??null;
                if(!is_string($fn)||!preg_match('/^[A-Za-z0-9_\\\\]+$/D',$fn)){ $previous=null;$skipped++;continue; }
                if(is_string($class)&&class_exists($class,false)){
                    $ref=new ReflectionMethod($class,$fn);
                    $symbol=strtolower($ref->getDeclaringClass()->getName().'::'.$ref->getName());
                }elseif($class===null&&function_exists($fn)){
                    $ref=new ReflectionFunction($fn);$symbol=strtolower($ref->getName());
                }else{$previous=null;$skipped++;continue;}
                $source=$this->source($ref->getFileName());
                if(!$source||!preg_match('/^[A-Za-z0-9_\\\\:]+$/D',$symbol)){$previous=null;$skipped++;continue;}
                $row=$source+['symbol'=>$symbol,'declaration_line'=>$ref->getStartLine(),'receiver'=>null,'adjacent_callee'=>$previous];
                if(is_object($frame['object']??null))$row['receiver']=$this->receiver($frame['object']);
                $out[]=$row;$previous=count($out)-1;
            }catch(Throwable $e){$previous=null;$skipped++;}
        }
        $objects=[];
        foreach(array_slice($nativeObjects,0,12,true) as $role=>$object){
            if(is_object($object)&&is_string($role)&&preg_match('/^[a-z_]{1,40}$/D',$role)){
                $r=$this->receiver($object);if($r!==null)$objects[$role]=$r;
            }
        }
        return ['frames'=>$out,'native_objects'=>$objects,'skipped_frames'=>$skipped,'stack_limit_reached'=>count($frames)>=64,
            'coverage_complete'=>false,'authorizing'=>false];
    }
}
