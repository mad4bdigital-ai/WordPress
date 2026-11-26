<?php
/** Fixed diagnostic. No credentials, hostnames, paths or arbitrary SQL in output. */
global $wpdb;
$identity=static function()use($wpdb){
 $row=$wpdb->get_row('SELECT CONNECTION_ID() AS cid,SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256) AS endpoint_sha256',ARRAY_A);
 if($wpdb->last_error!==''||!is_array($row)||!preg_match('/^[a-f0-9]{64}$/D',(string)($row['endpoint_sha256']??'')))WP_CLI::error('database connection identity unavailable');
 return $row;
};
$before=$identity();
$transport='unclassified';
try{
 $endpoint=MAD4B_Original313_Database_Endpoint_Resolver_V1::resolve((string)DB_HOST);
 $transport=$endpoint['transport'];
}catch(RuntimeException $e){}
$actual='unknown';
if($wpdb->dbh instanceof mysqli){
 $info=mysqli_get_host_info($wpdb->dbh);
 if(stripos($info,'unix socket')!==false)$actual='unix_socket';
 elseif(stripos($info,'tcp/ip')!==false)$actual='tcp';
}
// Match the existing WordPress connection to an owned established TCP socket.
// Never inspect payloads or emit raw socket addresses or ports.
$peer=null;
if($actual==='tcp'&&PHP_OS_FAMILY==='Linux'&&PHP_SAPI==='cli'){
 $session=$wpdb->get_row('SELECT CONNECTION_ID() AS cid,@@port AS server_port,HOST AS client FROM information_schema.PROCESSLIST WHERE ID=CONNECTION_ID()',ARRAY_A);
 if($wpdb->last_error===''&&is_array($session)&&(string)$session['cid']===(string)$before['cid']
    &&preg_match('/:(\d{1,5})$/D',(string)$session['client'],$m)){
  $client_port=(int)$m[1];$server_port=(int)$session['server_port'];
  $peer=MAD4B_Database_Established_Peer_Observation_V1::observe($client_port,$server_port);
 }
}
$status=[];
foreach(['Ssl_cipher','Ssl_version'] as $name){
 $row=$wpdb->get_row("SHOW SESSION STATUS LIKE '$name'",ARRAY_A);
 if($wpdb->last_error!==''||!is_array($row)||($row['Variable_name']??null)!==$name||!is_string($row['Value']??null))WP_CLI::error('database TLS observation unavailable');
 $status[$name]=$row['Value'];
}
$ca=[];
foreach(['DB_SSL_CA','MYSQL_SSL_CA','MYSQL_CLIENT_SSL_CA'] as $name)
 if(defined($name))$ca[]=$name;
$locations=function_exists('openssl_get_cert_locations')?openssl_get_cert_locations():[];
$system_ca=false;
foreach(['ini_cafile','default_cert_file'] as $name)
 if(!empty($locations[$name])&&is_file($locations[$name])&&is_readable($locations[$name]))$system_ca=true;
if($identity()!==$before)WP_CLI::error('database connection changed during observation');
echo wp_json_encode(['contract'=>'mad4b.database.connection-profile-observation.v1',
 'site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'origin'=>untrailingslashit(home_url()),
 'environment'=>wp_get_environment_type(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),
 'endpoint_sha256'=>$before['endpoint_sha256'],'configured_transport'=>$transport,'observed_transport'=>$actual,
 'tls_negotiated'=>$status['Ssl_cipher']!=='','tls_version'=>$status['Ssl_cipher']!==''?$status['Ssl_version']:null,
 'ca_constant_names'=>$ca,'system_ca_file_available'=>$system_ca,
 'client_flags_present'=>defined('MYSQL_CLIENT_FLAGS')&&MYSQL_CLIENT_FLAGS!==0,
 'established_tcp_peer'=>$peer,'ca_enrollment_verified'=>false,'peer_identity_verified'=>false,
 'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false]);
