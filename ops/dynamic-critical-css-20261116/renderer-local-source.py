"""Read-only ordered CSS source adapter for the registered local WP-CLI lane.

Reuse the existing census transport. No Docker discovery bypass, host-path
guessing, cache change, or site publication.
"""
import base64,hashlib,json,re
from pathlib import PurePosixPath
from urllib.parse import urlsplit

MARKER='ORDERED_LOCAL_SOURCE:'
IDENTITY=r'''
$a='MAD4B_SCP_Adaptive_Asset_Intelligence';
$p=(array)get_option('mad4b_scp_site_profile_v2');
$i=$a::identity();
$live=['site'=>home_url('/'),'siteurl'=>get_option('siteurl'),
 'environment'=>wp_get_environment_type(),'root'=>realpath(ABSPATH),
 'content_root'=>realpath(WP_CONTENT_DIR),'identity'=>$i,
 'profile'=>array_intersect_key($p,array_flip(['contract','site_uuid','environment','canonical_origin']))];
'''
CHECK=r'''
$p=$live['profile'];$i=$live['identity'];
if(rtrim($live['site'],'/')!==$expected['origin']
 || rtrim($live['siteurl'],'/')!==$expected['origin']
 || $live['environment']!==$expected['environment']
 || ($p['contract']??null)!=='mad4b.site-profile.v2'
 || ($p['site_uuid']??null)!==$expected['site_uuid']
 || ($p['environment']??null)!==$expected['environment']
 || ($p['canonical_origin']??null)!==$expected['origin']
 || ($i['uuid']??null)!==$expected['site_uuid']
 || ($i['host']??null)!==$expected['host']
 || ($i['environment']??null)!==$expected['environment']
 || $live['root']!==$expected['root']
 || $live['content_root']!==$expected['root'].'/wp-content')
 throw new RuntimeException('LOCAL_ORDERED_SOURCE_IDENTITY_DRIFT');
'''
READ=r'''
$rows=[];$total=0;
foreach($paths as $path){
 if(!is_string($path)||!preg_match('~^/(?:wp-content|wp-includes)/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+[.]css$~D',$path))
  throw new RuntimeException('LOCAL_ORDERED_SOURCE_PATH_INVALID');
 $dir=$live['root'].'/'.explode('/',$path)[1];
 $file=$live['root'].$path;
 if(realpath($dir)!==$dir || realpath($file)!==$file || !is_file($file))
  throw new RuntimeException('LOCAL_ORDERED_SOURCE_PATH_INVALID');
 $fh=fopen($file,'rb');if(!$fh)throw new RuntimeException('LOCAL_ORDERED_SOURCE_OPEN_FAILED');
 try{
  $before=fstat($fh);
  if($before['size']<1||$before['size']>6291456||$total+$before['size']>25165824)
   throw new RuntimeException('LOCAL_ORDERED_SOURCE_READ_BUDGET');
  $raw=stream_get_contents($fh,6291457);$after=fstat($fh);
 }finally{fclose($fh);}
 clearstatcache(true,$file);$current=stat($file);
 if($raw===false||strlen($raw)!==$before['size']||!$current
   ||$before['ino']!==$after['ino']||$before['dev']!==$after['dev']
   ||$before['size']!==$after['size']||$before['mtime']!==$after['mtime']
   ||$current['ino']!==$after['ino']||$current['dev']!==$after['dev']
   ||realpath($file)!==$file||hash_file('sha256',$file)!==hash('sha256',$raw))
  throw new RuntimeException('LOCAL_ORDERED_SOURCE_READ_DRIFT');
 $total+=strlen($raw);
 $rows[$path]=['payload'=>base64_encode($raw),'sha256'=>hash('sha256',$raw),'size'=>strlen($raw)];
}
$live['rows']=$rows;
'''
PATH=re.compile(r'/(?:wp-content|wp-includes)/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+[.]css')
SCOPE=re.compile(r'[a-z0-9][a-z0-9-]*:(?:staging|production|development|local)')

def require(condition,reason):
    if not condition:raise ValueError(reason)

def literal(value):
    encoded=base64.b64encode(json.dumps(value,separators=(',',':')).encode()).decode()
    return "json_decode(base64_decode('"+encoded+"'),true)"

def bind(record,live):
    scope=record.target;env=record.environment;origin=record.origin
    u=urlsplit(origin)
    require(record.transport_ready and record.transport=='central_execution_adapter'
        and SCOPE.fullmatch(scope) and scope.rsplit(':',1)[1]==env
        and origin=='https://'+str(u.hostname) and record.site_uuid,
        'LOCAL_REGISTERED_TRANSPORT_REQUIRED')
    p=live.get('profile') or {};i=live.get('identity') or {}
    root=live.get('root')
    require(isinstance(root,str) and root.startswith('/') and root!='/' and
        str(PurePosixPath(root))==root and '..' not in PurePosixPath(root).parts
        and (not record.root or record.root==root)
        and live.get('content_root')==root+'/wp-content','LOCAL_WORDPRESS_ROOT_MISMATCH')
    require(live.get('site','').rstrip('/')==origin
        and live.get('siteurl','').rstrip('/')==origin and live.get('environment')==env
        and p=={'contract':'mad4b.site-profile.v2','site_uuid':record.site_uuid,
                 'environment':env,'canonical_origin':origin}
        and i.get('uuid')==record.site_uuid and i.get('host')==u.hostname
        and i.get('environment')==env,'LOCAL_SOURCE_IDENTITY_MISMATCH')
    return {'scope':scope,'environment':env,'origin':origin,'site_uuid':record.site_uuid,
            'root':root,'transport':record.transport,'provider':'local-wpcli'}

def identity(record,census):
    live=census(record.target,IDENTITY+"echo PHP_EOL+'x';".replace("echo PHP_EOL+'x';","echo PHP_EOL.'"+MARKER."'.wp_json_encode($live).PHP_EOL;"),MARKER)
    return {'binding':bind(record,live),'identity_verified':True,
            'wordpress_root_verified':True,'mutation_performed':False}

def read_batch(record,binding,paths,census):
    require(isinstance(paths,list) and 1<=len(paths)<=256
            and all(isinstance(path,str) and PATH.fullmatch(path) for path in paths)
            and len(set(paths))==len(paths),'LOCAL_SOURCE_PATHS_INVALID')
    expected=dict(binding,host=urlsplit(binding['origin']).hostname)
    php=IDENTITY+'$expected='+literal(expected)+';'+CHECK+'$paths='+literal(paths)+';'+READ
    live=census(record.target,php+"echo PHP_EOL.'"+MARKER."'.wp_json_encode($live).PHP_EOL;",MARKER)
    require(bind(record,live)==binding,'LOCAL_SOURCE_BINDING_CHANGED')
    rows=live.get('rows')
    require(isinstance(rows,dict) and set(rows)==set(paths),'LOCAL_SOURCE_BATCH_INCOMPLETE')
    out={};total=0
    for path,row in rows.items():
        size=row.get('size')
        require(type(size) is int and 0<size<=6291456 and total+size<=25165824,
                'LOCAL_SOURCE_READ_BUDGET')
        raw=base64.b64decode(row['payload'],validate=True)
        require(len(raw)==size and hashlib.sha256(raw).hexdigest()==row.get('sha256'),
                'LOCAL_SOURCE_DIGEST_MISMATCH')
        out[path]=raw;total+=size
    return out
