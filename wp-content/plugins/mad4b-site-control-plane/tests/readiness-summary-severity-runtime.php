<?php
/** Exercise actual summary and REST readback, never ledger mutation. */
define('ABSPATH',__DIR__.'/');
function get_option($key,$default=[]){return $GLOBALS['opts'][$key]??$default;}
function rest_ensure_response($value){return $value;}
function ck($ok,$m){if(!$ok)throw new RuntimeException($m);echo "PASS $m\n";}
require dirname(__DIR__).'/includes/class-mad4b-scp-content-readiness-alerts.php';
$c=MAD4B_SCP_Content_Readiness_Alerts::class;
$rows=[
 ['severity'=>'critical','status'=>'open'],
 ['severity'=>'high','status'=>'open'],
 ['severity'=>'medium','status'=>'open','board_task_id'=>10],
 ['severity'=>'low','status'=>'open'],
 ['severity'=>'open','status'=>'open'],
 ['severity'=>'resolved','status'=>'open'],
 ['severity'=>[],'status'=>'open'],
 ['status'=>'open'],
 ['severity'=>'low','status'=>'resolved','board_task_id'=>11],
 'invalid',
];
$s=$c::summary($rows);
ck($s['open']===8&&$s['critical']===1&&$s['high']===1&&$s['medium']===1&&$s['low']===1,'all recognized open severities counted');
ck($s['unclassified']===4&&$s['invalid_records']===1,'invalid severity and row classified separately');
ck($s['resolved']===1&&$s['board_linked']===1,'severity cannot increment other counters');
ck($s['open']===$s['critical']+$s['high']+$s['medium']+$s['low']+$s['unclassified'],'open severity conservation');
$GLOBALS['opts']=[$c::STORE=>$rows,$c::RESOLVED_ARCHIVE=>[['status'=>'resolved']],$c::AUDIT=>[['event'=>'scan','at'=>'fixture']]];
$before=$GLOBALS['opts'];$r=$c::rest_summary(null);
ck($r['counts']===$s&&$r['snapshot_count']===10&&$r['read_only']===true,'REST uses same current ledger summary');
ck($r['counts']['resolved']===1&&$GLOBALS['opts']===$before,'archive remains separate and no option mutated');
