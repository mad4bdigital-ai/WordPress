<?php
/** Parse only process-owned socket metadata. No packet payload or raw address output. */
final class MAD4B_Database_Established_Peer_Observation_V1 {
    private static function address(string $hex):string {
        $raw=hex2bin($hex);
        if(pack('L',1)===pack('V',1)){
            $raw=implode('',array_map('strrev',str_split($raw,4)));
        }
        // Normalize IPv4-mapped IPv6 sockets to their effective address family.
        if(strlen($raw)===16&&substr($raw,0,12)===str_repeat(chr(0),10)."\xff\xff")
            $raw=substr($raw,12);
        return bin2hex($raw);
    }
    public static function match(array $lines,array $owned,int $client,int $server):array {
        if($client<1||$client>65535||$server<1||$server>65535||count($lines)>32768)return [];
        $matches=[];
        foreach($lines as $line){
            $v=preg_split('/\s+/',trim($line));
            if(count($v)<10||$v[3]!=='01'||!isset($owned[$v[9]]))continue;
            if(!preg_match('/^([0-9A-F]{8}|[0-9A-F]{32}):([0-9A-F]{4})$/D',$v[1],$src)
                ||!preg_match('/^([0-9A-F]{8}|[0-9A-F]{32}):([0-9A-F]{4})$/D',$v[2],$dst)
                ||strlen($src[1])!==strlen($dst[1])||hexdec($src[2])!==$client||hexdec($dst[2])!==$server)continue;
            $a=self::address($src[1]);$b=self::address($dst[1]);
            if(strlen($a)!==strlen($b))continue;
            $matches[]=['family'=>strlen($a)===8?'ipv4':'ipv6',
                'source_sha256'=>hash('sha256',$a),'peer_sha256'=>hash('sha256',$b)];
        }
        return count($matches)===1?$matches[0]:[];
    }
    public static function observe(int $client,int $server):?array {
        $owned=[];
        foreach(glob('/proc/self/fd/*')?:[] as $fd){
            $link=@readlink($fd);
            if(is_string($link)&&preg_match('/^socket:\[(\d+)\]$/D',$link,$m))$owned[$m[1]]=true;
        }
        $lines=[];
        foreach(['/proc/self/net/tcp','/proc/self/net/tcp6'] as $path){
            if(!file_exists($path)){
                if(str_ends_with($path,'tcp6'))continue;
                return null;
            }
            $h=@fopen($path,'r');if(!$h)return null;
            $complete=false;
            for($i=0;$i<16384;$i++){
                $line=fgets($h,1024);
                if($line===false){$complete=feof($h);break;}
                $lines[]=$line;
            }
            fclose($h);
            if(!$complete)return null;
        }
        return self::match($lines,$owned,$client,$server)?:null;
    }
}
