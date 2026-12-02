<?php
/** Scoped endpoint snapshots, never filesystem audit or writer attribution. */
final class MAD4B_Architecture_Filesystem_Observation {
    private string $root;
    private array $before=[];
    private const LIMIT=2000;
    private const BYTES=33554432;
    public function __construct(string $root,private array $scopes){
        $real=realpath($root);
        if(!$real||!is_dir($real)||!$scopes||count($scopes)>16)throw new InvalidArgumentException('invalid filesystem scope');
        $this->root=rtrim($real,'/');
        foreach($scopes as $label=>$path){
            if(!is_string($label)||!preg_match('/^[a-z_]{1,40}$/D',$label)||!is_string($path)||
                !preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~D',$path))throw new InvalidArgumentException('invalid filesystem scope');
        }
    }
    private function snapshot(string $relative):array{
        $dir=$this->root;
        $files=[];$complete=true;$entries=0;$bytes=0;
        $out=static fn($files,$complete)=>['files'=>$files,'complete'=>$complete];
        // Do not traverse symlinks, including ancestors of the selected root.
        foreach(explode('/',$relative) as $part){
            if(!is_readable($dir)||!is_executable($dir))return $out([],false);
            $dir.='/'.$part;clearstatcache(true,$dir);
            if(is_link($dir))return $out([],false);
            if(!file_exists($dir))return $out([],true);
            if(!is_dir($dir))return $out([],false);
        }
        $pending=[$dir];
        while($pending){
            $parent=array_pop($pending);
            clearstatcache(true,$parent);
            if(is_link($parent)||realpath($parent)!==$parent){$complete=false;continue;}
            $handle=@opendir($parent);
            if(!$handle){$complete=false;continue;}
            try{
                while(($name=readdir($handle))!==false){
                    if($name==='.'||$name==='..')continue;
                    if(++$entries>self::LIMIT)return $out($files,false);
                    $path=$parent.'/'.$name;
                    clearstatcache(true,$path);$a=@lstat($path);
                    if(!$a){$complete=false;continue;}
                    $type=$a['mode']&0170000;
                    if($type===0040000){$pending[]=$path;continue;}
                    if($type!==0100000||$a['size']>2097152||$bytes+$a['size']>self::BYTES){$complete=false;continue;}
                    $bytes+=$a['size'];
                    $fp=@fopen($path,'rb');
                    if(!$fp){$complete=false;continue;}
                    try{
                        $b=fstat($fp);
                        if(!$b||($b['mode']&0170000)!==0100000||$a['ino']!==$b['ino']||$a['dev']!==$b['dev']||$a['size']!==$b['size']){$complete=false;continue;}
                        $ctx=hash_init('sha256');$read=hash_update_stream($ctx,$fp,$a['size']+1);$digest=hash_final($ctx);$c=fstat($fp);
                        clearstatcache(true,$path);$d=@lstat($path);
                        if(!$c||!$d||$read!==$a['size']||$c['size']!==$a['size']||$a['mtime']!==$c['mtime']||$a['ctime']!==$c['ctime']||
                            $d['ino']!==$a['ino']||$d['dev']!==$a['dev']||$d['mode']!==$a['mode']||$d['mtime']!==$a['mtime']||$d['ctime']!==$a['ctime']){$complete=false;continue;}
                        // Private comparison keys and hashes never leave process.
                        $files[substr($path,strlen($dir)+1)]=[$digest,$a['mode']&07777,$a['uid'],$a['gid']];
                    }finally{fclose($fp);}
                }
            }finally{closedir($handle);}
        }
        return $out($files,$complete);
    }
    public function begin():void{
        foreach($this->scopes as $label=>$path)$this->before[$label]=$this->snapshot($path);
    }
    public function finish():array{
        $rows=[];
        foreach($this->scopes as $label=>$path){
            $a=$this->before[$label]??['files'=>[],'complete'=>false];$b=$this->snapshot($path);
            $counts=null;
            if($a['complete']&&$b['complete']){
                $changed=0;
                foreach(array_intersect_key($b['files'],$a['files']) as $key=>$value)if($value!==$a['files'][$key])$changed++;
                $counts=['before'=>count($a['files']),'after'=>count($b['files']),
                    'added'=>count(array_diff_key($b['files'],$a['files'])),'removed'=>count(array_diff_key($a['files'],$b['files'])),'changed'=>$changed];
            }
            $rows[]=['scope'=>$label,'state'=>$counts===null?'UNRESOLVED':'OBSERVED','counts'=>$counts];
        }
        return ['lane'=>'bounded_file_endpoint_snapshot','scopes'=>$rows,'certifies_writer_attribution'=>false,'certifies_complete_history'=>false];
    }
}
