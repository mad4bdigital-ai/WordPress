<?php
require __DIR__.'/../database-established-peer.php';
function ck($ok,$s){if(!$ok)throw new RuntimeException($s);echo "PASS $s\n";}
function addr($s){$raw=inet_pton($s);if(pack('L',1)===pack('V',1))$raw=implode('',array_map('strrev',str_split($raw,4)));return strtoupper(bin2hex($raw));}
function row($a,$b,$inode=42){return '0: '.addr($a).':C000 '.addr($b).':0CEA 01 00000000:00000000 00:00000000 00000000 33 0 '.$inode;}
function match_rows($rows){return MAD4B_Database_Established_Peer_Observation_V1::match($rows,[42=>true],49152,3306);}
foreach([['192.0.2.1','192.0.2.2','ipv4'],['2001:db8::1','2001:db8::2','ipv6'],['::ffff:192.0.2.1','::ffff:192.0.2.2','ipv4']] as [$a,$b,$family]){
 $r=match_rows([row($a,$b)]);
 ck(($r['family']??null)===$family,'socket family '.$family);
 $expected=$family==='ipv4'?substr(bin2hex(inet_pton($b)),-8):bin2hex(inet_pton($b));
 ck($r['peer_sha256']===hash('sha256',$expected),'canonical peer digest '.$family);
}
ck(match_rows([row('192.0.2.1','192.0.2.2',43)])===[],'unowned socket denied');
ck(match_rows([row('192.0.2.1','192.0.2.2'),row('2001:db8::1','2001:db8::2')])===[],'ambiguous dual stack socket denied');
