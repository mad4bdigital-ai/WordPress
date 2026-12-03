<?php
// Isolated fixture only; no production drop-in.
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||ABSPATH!=='/fixture-wp/'||!extension_loaded('memcached'))exit(2);
require_once ABSPATH.WPINC.'/class-wp-object-cache.php';
class MAD4B_CI_Memcached_Object_Cache extends WP_Object_Cache {
 private $client; private $blog_id=1;
 public function __construct(){
  parent::__construct();$this->client=new Memcached();
  $this->client->setOption(Memcached::OPT_CONNECT_TIMEOUT,300);
  $this->client->addServer('/fixture-socket/memcached.sock',0);
 }
 private function persistent_group($group){return $group==='post_meta'||(defined('MAD4B_FIXTURE_MULTI_STORAGE')&&MAD4B_FIXTURE_MULTI_STORAGE&&in_array($group,['term_meta','options'],true));}
 private function key($key,$group){
  if(function_exists('mad4b_fixture_bind_meta_key'))$key=mad4b_fixture_bind_meta_key($key,$group);
  if(is_array($key)){
   if(array_keys($key)!==['generation_key']||!is_string($key['generation_key'])||!preg_match('/^mad4b:g1:[a-f0-9]{64}$/D',$key['generation_key']))throw new RuntimeException('invalid fixture generation identity');
   return 'mad4b-ci:g1:'.hash('sha256',serialize([$this->blog_id,(string)$group,$key['generation_key']]));
  }
  return 'mad4b-ci:'.hash('sha256',serialize([$this->blog_id,(string)$group,(string)$key]));
 }
 public function get($key,$group='default',$force=false,&$found=null){
  if(!$this->persistent_group($group))return parent::get($key,$group,$force,$found);
  $v=$this->client->get($this->key($key,$group));$found=$this->client->getResultCode()===Memcached::RES_SUCCESS;return $found?$v:false;
 }
 public function set($key,$data,$group='default',$expire=0){
  if(!$this->persistent_group($group))return parent::set($key,$data,$group,$expire);
  return $this->client->set($this->key($key,$group),$data,$expire?:120);
 }
 public function add($key,$data,$group='default',$expire=0){
  if(!$this->persistent_group($group))return parent::add($key,$data,$group,$expire);
  return $this->client->add($this->key($key,$group),$data,$expire?:120);
 }
 public function replace($key,$data,$group='default',$expire=0){
  if(!$this->persistent_group($group))return parent::replace($key,$data,$group,$expire);
  return $this->client->replace($this->key($key,$group),$data,$expire?:120);
 }
 public function delete($key,$group='default',$deprecated=false){
  if(!$this->persistent_group($group))return parent::delete($key,$group,$deprecated);
  return $this->client->delete($this->key($key,$group));
 }
 public function add_multiple(array $data,$group='',$expire=0){$r=[];foreach($data as $k=>$v)$r[$k]=$this->add($k,$v,$group,$expire);return $r;}
 public function set_multiple(array $data,$group='',$expire=0){$r=[];foreach($data as $k=>$v)$r[$k]=$this->set($k,$v,$group,$expire);return $r;}
 public function get_multiple($keys,$group='',$force=false){$r=[];foreach($keys as $k)$r[$k]=$this->get($k,$group,$force);return $r;}
 public function delete_multiple(array $keys,$group=''){$r=[];foreach($keys as $k)$r[$k]=$this->delete($k,$group);return $r;}
 public function flush(){return parent::flush();}
 public function flush_group($group){return $this->persistent_group($group)?false:parent::flush_group($group);}
 public function flush_runtime(){return parent::flush();}
 public function add_non_persistent_groups($groups){return true;}
 public function close(){return true;}
 public function switch_to_blog($blog_id){$this->blog_id=(int)$blog_id;parent::switch_to_blog($blog_id);}
 public function supports($f){return in_array($f,['add_multiple','set_multiple','get_multiple','delete_multiple','flush_runtime'],true);}
}
function wp_cache_init(){ $GLOBALS['wp_object_cache']=new MAD4B_CI_Memcached_Object_Cache(); }
function wp_cache_add($k,$d,$g='',$e=0){global $wp_object_cache;return $wp_object_cache->add($k,$d,$g,(int)$e);}
function wp_cache_add_multiple(array $d,$g='',$e=0){global $wp_object_cache;return $wp_object_cache->add_multiple($d,$g,(int)$e);}
function wp_cache_replace($k,$d,$g='',$e=0){global $wp_object_cache;return $wp_object_cache->replace($k,$d,$g,(int)$e);}
function wp_cache_set($k,$d,$g='',$e=0){global $wp_object_cache;return $wp_object_cache->set($k,$d,$g,(int)$e);}
function wp_cache_set_multiple(array $d,$g='',$e=0){global $wp_object_cache;return $wp_object_cache->set_multiple($d,$g,(int)$e);}
function wp_cache_get($k,$g='',$f=false,&$found=null){global $wp_object_cache;return $wp_object_cache->get($k,$g,$f,$found);}
function wp_cache_get_multiple($ks,$g='',$f=false){global $wp_object_cache;return $wp_object_cache->get_multiple($ks,$g,$f);}
function wp_cache_delete($k,$g=''){global $wp_object_cache;return $wp_object_cache->delete($k,$g);}
function wp_cache_delete_multiple(array $ks,$g=''){global $wp_object_cache;return $wp_object_cache->delete_multiple($ks,$g);}
function wp_cache_incr($k,$o=1,$g=''){global $wp_object_cache;return $wp_object_cache->incr($k,$o,$g);}
function wp_cache_decr($k,$o=1,$g=''){global $wp_object_cache;return $wp_object_cache->decr($k,$o,$g);}
function wp_cache_flush(){global $wp_object_cache;return $wp_object_cache->flush();}
function wp_cache_flush_runtime(){global $wp_object_cache;return $wp_object_cache->flush_runtime();}
function wp_cache_flush_group($g){global $wp_object_cache;return $wp_object_cache->flush_group($g);}
function wp_cache_supports($f){global $wp_object_cache;return $wp_object_cache->supports($f);}
function wp_cache_close(){global $wp_object_cache;return $wp_object_cache->close();}
function wp_cache_add_global_groups($groups){global $wp_object_cache;return $wp_object_cache->add_global_groups($groups);}
function wp_cache_add_non_persistent_groups($groups){global $wp_object_cache;return $wp_object_cache->add_non_persistent_groups($groups);}
function wp_cache_switch_to_blog($blog_id){global $wp_object_cache;return $wp_object_cache->switch_to_blog($blog_id);}
function wp_cache_reset(){global $wp_object_cache;return $wp_object_cache->switch_to_blog(function_exists('get_current_blog_id')?get_current_blog_id():1);}
