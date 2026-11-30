<?php
define('ABSPATH','/test/');
function get_option($k,$d=null){return $GLOBALS['opts'][$k]??$d;}
require $argv[1];
function ck($b,$m){if(!$b)throw new RuntimeException($m);echo "PASS $m\n";}
$f=new ReflectionMethod('MAD4B_Public_Critical_CSS_Consumer_V2','ordered_unrelated_property_events');
$event=fn($g,$i,$s='post:properties')=>['generation'=>$g,'scope'=>$s,'id'=>$i];
$doc=fn($events,$latest=13)=>['contract'=>'mad4b.css.source-ordered-events.v1','latest_generation'=>$latest,'events'=>$events];
$run=function($d)use($f){$GLOBALS['opts']['mad4b_ccss_public_event_journal_v1']=$d;return $f->invoke(null,10,13,13);};
ck($run($doc([$event(11,80),$event(12,80),$event(13,81)]))===[80,81],'contiguous property-only events deduplicated');
ck($run($doc([$event(11,80),$event(13,81)]))===null,'missing generation denied');
ck($run($doc([$event(11,80),$event(12,80,'navigation'),$event(13,81)]))===null,'mixed scope denied');
ck($run($doc([$event(11,80),$event(12,80),$event(13,81)],12))===null,'stale journal denied');
ck($run($doc([$event(12,80),$event(11,80),$event(13,81)]))===null,'reordered events denied');
ck($run($doc([$event(11,80),$event(12,0),$event(13,81)]))===null,'invalid object denied');
ck($run([])===null,'missing evidence denied');
