<?php
namespace Commerce\Composition {
 class RequestAdvancePayments {
  static function findBySource($fid,$sid,$limit){return $GLOBALS['orders'];}
 }
}
namespace {
 define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
 class WP_Error{function __construct(public string $code){}function get_error_code(){return $this->code;}}
 function is_wp_error($v){return $v instanceof WP_Error;}
 function wp_json_encode($v){return json_encode($v);}
 function current_user_can($c,...$ids){return !in_array($ids[0]??$c,$GLOBALS['denied'],true);}
 function get_post_type($id){return [401=>'tour_orders',61=>'properties',71=>'units',72=>'units'][$id]??'post';}
 function get_post_status($id){return 'publish';}
 function wc_get_orders(){return [];}
 class Order {
  function __construct(private int $id,private int $tour,private int $rate){}
  function get_id(){return $this->id;}
  function get_meta($k){return ['_request_source_id'=>$this->tour,'_request_rate_id'=>$this->rate][$k]??null;}
  function get_status(){return 'pending';}
  function is_paid(){return false;}
  function get_edit_order_url(){return '/fixture-order/'.$this->id;}
 }
 class DB {
  public $prefix='fixture_',$last_error='',$engine='InnoDB',$claims=[];
  function prepare($q,...$args){return [$q,$args];}
  function get_col($q){return ['401','402','not-id'];}
  function get_var($q){return str_contains($q[0],'parent_object_id')?($GLOBALS['physical_relation']??1):$this->engine;}
  function get_results($q,$mode){return $this->claims;}
 }
 $wpdb=new DB;$GLOBALS['denied']=[];$GLOBALS['orders']=[new Order(501,11,31),new Order(502,12,31)];
 require dirname(__DIR__,3).'/wp-content/plugins/accommodation-booking-core/includes/125-sharing-workspace-admin.php';
 $n=0;function ck($ok,$m){global $n;if(!$ok)throw new \RuntimeException($m);$n++;echo 'PASS '.$m.PHP_EOL;}
 $scope=['rate_id'=>81,'unit_id'=>71,'property_id'=>61,'checkin'=>'2027-08-15','checkout'=>'2027-08-18','capacity'=>3];
 $request=['request_id'=>901,'tour_id'=>11,'tour_rate_id'=>31,'source_form_id'=>81,'source_submission_id'=>991,'source_registry_read'=>true,'preview'=>array_replace($scope,['booking_adults'=>1,'intended_unit_occupancy'=>3,'shared_price_reference'=>150,'currency'=>'USD'])];
 $row=abk_sharing_workspace_member($request,$scope);
 ck(is_array($row)&&$row['tour_id']===11&&$row['declared_adults']===1&&!$row['traveler_identity_verified'],'original source projection, no inferred identity');
 $other=$request;$other['tour_id']=12;$other['tour_rate_id']=32;
 ck(is_array(abk_sharing_workspace_member($other,$scope)),'different tours may share identical accommodation scope');
 $bad=$request;$bad['preview']['checkout']='2027-08-19';ck(is_wp_error(abk_sharing_workspace_member($bad,$scope)),'different dates excluded');
 $bad=$request;$bad['source_registry_read']=false;ck(is_wp_error(abk_sharing_workspace_member($bad,$scope)),'unverified request excluded');
 $GLOBALS['denied']=[31];ck(is_wp_error(abk_sharing_workspace_member($request,$scope)),'tour rate permission enforced');$GLOBALS['denied']=[];
 $o=abk_sharing_workspace_orders($row);ck($o['tour_order_ids']===[401]&&count($o['woo_orders'])===1&&$o['woo_orders'][0]['id']===501,'exact post type and Woo source identity');
 $GLOBALS['denied']=[401,501];$o=abk_sharing_workspace_orders($row);ck(!$o['tour_order_ids']&&!$o['woo_orders'],'order permissions enforced');$GLOBALS['denied']=[];
 $wpdb->engine=null;ck(abk_sharing_workspace_claims($row,$scope)['state']==='membership_unverified','missing schema not empty inventory');
 $wpdb->engine='InnoDB';ck(abk_sharing_workspace_claims($row,$scope)['state']==='no_recorded_membership','no matching recorded claims');
 $record=['group_token'=>'fixture_group_A','adults'=>1,'resource_key'=>'unit:71','checkin'=>'2027-08-15','checkout'=>'2027-08-18','capacity'=>3,'revision'=>1,'quantity'=>1,'expires_at'=>gmdate('Y-m-d H:i:s',time()+900)];
 foreach(['2027-08-15','2027-08-16','2027-08-17'] as $day)$wpdb->claims[]=$record+['slot_date'=>$day];
 $c=abk_sharing_workspace_claims($row,$scope);ck($c['state']==='recorded_membership_review'&&$c['groups']['fixture_group_A']['matches_scope'],'full recorded scope matches, not confirmed');
 array_pop($wpdb->claims);ck(!abk_sharing_workspace_claims($row,$scope)['groups']['fixture_group_A']['matches_scope'],'incomplete nightly membership flagged');
 $wpdb->claims[0]['resource_key']='unit:72';ck(!abk_sharing_workspace_claims($row,$scope)['groups']['fixture_group_A']['matches_scope'],'different unit flagged');
 // Independent group ledger snapshot, not the unpriced inbox.
 $a=['group_token'=>'fixture_group_A','resource_key'=>'unit:71','checkin'=>'2027-08-15','checkout'=>'2027-08-18','capacity'=>3,'revision'=>2,'quantity'=>1,'expires_at'=>gmdate('Y-m-d H:i:s',time()+900),'members_digest'=>hash('sha256',wp_json_encode([3,[901=>1,902=>1]]))];
 $m=[];$holds=[];
 foreach(['2027-08-15','2027-08-16','2027-08-17'] as $day){
  foreach([901,902] as $id)$m[]=['request_id'=>$id,'slot_date'=>$day,'adults'=>1];
  $holds[]=['slot_date'=>$day,'hold_token'=>'fixture_group_A_'.str_replace('-','',$day),'resource_key'=>'unit:71','quantity'=>1,'state'=>'held','expires_at'=>$a['expires_at'],'slot_held'=>1,'slot_sold'=>0,'slot_capacity'=>3];
 }
 $g=abk_sharing_group_snapshot($scope,$a,$m,$holds);
 ck($g['state']==='recorded_active_hold'&&$g['occupied_places']===2&&$g['remaining_places']===1&&count($g['members'])===2,'native group occupied places count once across all nights');
 ck(!$g['rate_binding_verified']&&!$g['traveler_identity_verified']&&!$g['confirmed_booking'],'group snapshot does not imply identity, rate binding or confirmation');
 $bad=$m;array_pop($bad);$g=abk_sharing_group_snapshot($scope,$a,$bad,$holds);ck($g['state']==='review_required'&&$g['remaining_places']===null&&in_array('member_nights_incomplete',$g['issues'],true),'partial nightly claims do not advertise vacancies');
 $bad=$holds;$bad[1]['slot_held']=0;$g=abk_sharing_group_snapshot($scope,$a,$m,$bad);ck($g['occupied_places']===null&&in_array('hold_expired_or_stock_unverified',$g['issues'],true),'missing native held counter invalidates group');
 $bad=$holds;$bad[1]['slot_sold']=3;$g=abk_sharing_group_snapshot($scope,$a,$m,$bad);ck($g['state']==='review_required','overallocated native slot flagged');
 $bad=$a;$bad['members_digest']=str_repeat('0',64);ck(abk_sharing_group_snapshot($scope,$bad,$m,$holds)['state']==='review_required','membership digest checked');
 $bad=$a;$bad['expires_at']='2000-01-01 00:00:00';ck(abk_sharing_group_snapshot($scope,$bad,$m,$holds)['state']==='review_required','expired group not displayed active');
 $terminal=$a;$terminal['members_digest']=hash('sha256',wp_json_encode(['closed','released',3]));
 $closed=$holds;foreach($closed as &$h)$h['state']='released';unset($h);
 $g=abk_sharing_group_snapshot($scope,$terminal,[],$closed);ck($g['state']==='terminal_record'&&$g['remaining_places']===null,'released tombstone not advertised as available group');
 ck(abk_sharing_group_snapshot($scope,$terminal,$m,$closed)['state']==='review_required','terminal membership conflict flagged');
 $bad=$holds;$bad[0]['state']='confirmed';ck(abk_sharing_group_snapshot($scope,$a,$m,$bad)['state']==='review_required','mixed native states flagged');
 $wpdb->engine=null;ck(is_wp_error(abk_sharing_groups_read($scope)),'missing group schema distinct from zero groups');
 $GLOBALS['denied']=[71];ck(is_wp_error(abk_sharing_groups_read($scope)),'group read requires entity permission');$GLOBALS['denied']=[];
 $travelerRow=$row;$travelerRow['declared_adults']=2;$travelerRow['departure_date']='2027-08-13';
 $ctx=['source_id'=>11,'rate_id'=>31];$norm=['source_form_id'=>81,'counts'=>['adults'=>2,'children'=>0,'infants'=>0],'dates'=>['start'=>'2027-08-13','flexible'=>false],'traveler_details_opt_in'=>true,'traveler_details'=>[['age'=>32,'gender'=>'female','nationality'=>'EG'],['age'=>17,'gender'=>'male','nationality'=>'EG']]];
 $r=abk_sharing_traveler_projection($travelerRow,$ctx,$norm);
 ck(is_array($r)&&count($r['travelers'])===2&&$r['details_complete'],'complete native declarations yield two request-scoped slots');
 ck($r['travelers'][0]['declared_adult_age_status']==='declared_adult'&&$r['travelers'][1]['declared_adult_age_status']==='declared_under_18_review','declared minor not assumed adult');
 ck($r['travelers'][0]['reference']!==$r['travelers'][1]['reference']&&!$r['identity_verified']&&$r['travelers'][0]['name']===null,'slot refs not passenger identities');
 ck(!isset($r['travelers'][0]['gender'],$r['travelers'][0]['nationality'],$r['travelers'][0]['age']),'no raw personal attributes projected');
 $partial=$norm;array_pop($partial['traveler_details']);$r=abk_sharing_traveler_projection($travelerRow,$ctx,$partial);
 ck(!$r['details_complete']&&$r['travelers'][0]['details_state']==='details_unavailable','partial unnamed rows never mapped to individuals');
 $bad=$norm;$bad['counts']['adults']=1;ck(is_wp_error(abk_sharing_traveler_projection($travelerRow,$ctx,$bad)),'party count mismatch rejected');
 $bad=$norm;$bad['dates']['flexible']=true;ck(is_wp_error(abk_sharing_traveler_projection($travelerRow,$ctx,$bad)),'flexible dates not assigned to exact stay');
 $bad=$norm;$bad['source_form_id']=82;ck(is_wp_error(abk_sharing_traveler_projection($travelerRow,$ctx,$bad)),'different form source rejected');
 ck(is_wp_error(abk_sharing_travelers_read($travelerRow)),'missing native traveler provider reported');
 $groups=[
 ['reference'=>'aaaaaaaaaaaa','state'=>'recorded_active_hold','matches_selected_capacity'=>true,'capacity'=>3,'revision'=>2,'members'=>[901=>1,902=>1],'occupied_places'=>2,'remaining_places'=>1],
 ['reference'=>'bbbbbbbbbbbb','state'=>'recorded_active_hold','matches_selected_capacity'=>true,'capacity'=>3,'revision'=>1,'members'=>[903=>1],'occupied_places'=>1,'remaining_places'=>2],
 ['reference'=>'cccccccccccc','state'=>'recorded_active_hold','matches_selected_capacity'=>true,'capacity'=>3,'revision'=>1,'members'=>[904=>3],'occupied_places'=>3,'remaining_places'=>0]];
 $rosters=[];foreach([901,902,903] as $id)$rosters[$id]=['travelers'=>[['request_id'=>$id,'member_id'=>str_pad((string)$id,32,'a'),'persistent_request_member'=>true,'roster_integrity_verified'=>true,'declared_adult_age_status'=>'declared_adult']]];
 $x=abk_sharing_transfer_inputs($groups,$rosters);
 ck(count($x)===3&&$x[0]['requests'][0]['eligible']&&!$x[2]['requests'][0]['eligible'],'eligible complete roster projected, unknown roster fixed');
 ck(!str_contains(json_encode($x),$rosters[901]['travelers'][0]['member_id']),'browser scenario excludes private member identifiers');
 $bad=$groups;$bad[1]['state']='terminal_record';ck(count(abk_sharing_transfer_inputs($bad,$rosters))===2,'terminal groups excluded');
 $bad=$groups;$bad[1]['members']=[901=>1];ck(is_wp_error(abk_sharing_transfer_inputs($bad,$rosters)),'duplicate request rejected');
 $bad=$groups;$bad[0]['remaining_places']=2;ck(is_wp_error(abk_sharing_transfer_inputs($bad,$rosters)),'inconsistent occupancy rejected');
 $bad=$rosters;$bad[902]['travelers'][0]['member_id']=$bad[901]['travelers'][0]['member_id'];ck(is_wp_error(abk_sharing_transfer_inputs($groups,$bad)),'duplicate persistent ID across groups rejected');
 $bad=$rosters;$bad[901]['travelers'][0]['declared_adult_age_status']='unknown';ck(!abk_sharing_transfer_inputs($groups,$bad)[0]['requests'][0]['eligible'],'unknown age declaration stays fixed');
 $bad=$rosters;$bad[901]['travelers'][0]['request_id']=902;ck(!abk_sharing_transfer_inputs($groups,$bad)[0]['requests'][0]['eligible'],'foreign member source stays fixed');
 function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
 function esc_attr($s){return esc_html($s);}
 function esc_url($s){return esc_html($s);}
 ob_start();abk_sharing_transfer_preview_panel($groups,$rosters);$html=ob_get_clean();
 ck(str_contains($html,'data-abk-transfer')&&str_contains($html,'No actual transfer'),'native preview panel rendered');
 if(getenv('ABK_TRANSFER_RENDER'))echo 'TRANSFER_HTML_BEGIN'.PHP_EOL.$html.PHP_EOL.'TRANSFER_HTML_END'.PHP_EOL;
 function get_the_title($id){return [61=>'Fixture Cruise',71=>'Fixture Triple Cabin'][$id]??'';}
 function get_edit_post_link($id,$context){return '/fixture-edit/'.$id;}
 $labels=abk_sharing_group_source_labels($scope);
 ck($labels['property_id']['title']==='Fixture Cruise'&&$labels['unit_id']['url']==='/fixture-edit/71','group property and unit labels from selected native scope');
 $GLOBALS['denied']=[61];ck(is_wp_error(abk_sharing_group_source_labels($scope)),'property label permission enforced');$GLOBALS['denied']=[];
 function apply_filters($k,$v){return $v;}
 function get_post_meta($id,$key,$single=false){return $GLOBALS['physical_meta']??[];}
 require dirname(__DIR__,3).'/wp-content/plugins/accommodation-booking-core/includes/099-entity-map.php';
 $catalog=['schema'=>1,'units'=>[
 ['physical_id'=>str_repeat('a',32),'unit_id'=>71,'number'=>'205','state'=>'in_service'],
 ['physical_id'=>str_repeat('b',32),'unit_id'=>71,'number'=>'102','state'=>'out_of_service'],
 ['physical_id'=>str_repeat('c',32),'unit_id'=>72,'number'=>'301','state'=>'in_service']]];
 $GLOBALS['physical_meta']=[];
 ck(abk_physical_unit_catalog_read(61,71)['state']==='not_configured','missing physical catalog does not invent numbers');
 $GLOBALS['physical_meta']=[$catalog];
 $cat=abk_physical_unit_catalog_read(61,71);
 ck(count($cat['units'])===2&&$cat['units'][0]['number']==='102'&&$cat['units'][1]['number']==='205','property catalog sorted and scoped to native unit type');
 ck(!$cat['assignment_verified']&&!$cat['availability_verified']&&$cat['units'][0]['state']==='out_of_service','service state not stock or assignment');
 $bad=$catalog;$bad['units'][2]['number']='205';ck(is_wp_error(abk_physical_unit_catalog_normalize($bad)),'duplicate number across types rejected');
 $bad=$catalog;$bad['units'][2]['physical_id']=$bad['units'][0]['physical_id'];ck(is_wp_error(abk_physical_unit_catalog_normalize($bad)),'duplicate physical ID rejected');
 $bad=$catalog;$bad['units'][0]['number']='<script>';ck(is_wp_error(abk_physical_unit_catalog_normalize($bad)),'invalid room label rejected');
 $GLOBALS['physical_meta']=[$catalog,$catalog];ck(is_wp_error(abk_physical_unit_catalog_read(61,71)),'ambiguous meta source rejected');
 $GLOBALS['physical_meta']=[$catalog];$GLOBALS['physical_relation']=0;
 ck(is_wp_error(abk_physical_unit_catalog_read(61,71)),'unrelated unit cannot read catalog');
 $GLOBALS['physical_relation']=2;ck(is_wp_error(abk_physical_unit_catalog_read(61,71)),'ambiguous native relation rejected');
 $GLOBALS['physical_relation']=1;$GLOBALS['denied']=[61];ck(is_wp_error(abk_physical_unit_catalog_read(61,71)),'property permission enforced');
 $GLOBALS['denied']=[];ob_start();abk_physical_unit_catalog_panel($scope);$html=ob_get_clean();
 ck(str_contains($html,'205')&&str_contains($html,'Out of service')&&!str_contains($html,'301')&&str_contains($html,'Assignment unverified'),'native panel renders only selected physical labels');
 $days=abk_occupancy_calendar_days('2027-08-15','2027-08-18');
 ck(count($days)===3&&$days[2]==='2027-08-17','calendar exact dates exclude checkout');
 ck(is_wp_error(abk_occupancy_calendar_days('2027-08-15','2027-08-15')),'invalid calendar date range rejected');
 $rows=abk_occupancy_calendar_project($cat['units'],$days,[],61);
 ck($rows[0]['cells'][$days[0]]['state']==='out_of_service'&&$rows[1]['cells'][$days[0]]['state']==='no_recorded_claim','unclaimed cells distinguish service state');
 ob_start();abk_occupancy_calendar_render(['rows'=>$rows,'days'=>$days]);$calendarHtml=ob_get_clean();
 ck(str_contains($calendarHtml,'No claim')&&str_contains($calendarHtml,'Out of service')&&str_contains($calendarHtml,'scope="row"'),'calendar accessible table rendered');
 if(getenv('ABK_CALENDAR_RENDER'))echo 'CALENDAR_HTML_BEGIN'.PHP_EOL.$calendarHtml.PHP_EOL.'CALENDAR_HTML_END'.PHP_EOL;
 $w=abk_occupancy_calendar_window('2027-08-01','2027-10-05',0);
 ck($w===['start'=>'2027-08-01','end'=>'2027-09-01','period'=>0,'has_next'=>true],'calendar first period exact boundary');
 $w=abk_occupancy_calendar_window('2027-08-01','2027-10-05',1);
 ck($w['start']==='2027-09-01'&&$w['end']==='2027-10-02'&&$w['has_next'],'second period has no duplicate night');
 $w=abk_occupancy_calendar_window('2027-08-01','2027-10-05',99);
 ck($w['start']==='2027-10-02'&&$w['end']==='2027-10-05'&&!$w['has_next'],'last period clamped at checkout');
 ck(is_wp_error(abk_occupancy_calendar_window('2027-02-30','2027-04-01',0)),'malformed calendar window rejected');
 ck(is_wp_error(abk_occupancy_calendar_group_details(['details'=>[]],'aaaaaaaaaaaa')),'unlisted group cannot be opened');
 $q=$request;$q['preview']['rate_id']=82;
 $scope2=$scope;unset($scope2['rate_id']);
 ck(is_array(abk_occupancy_calendar_member_scope($q,$scope2,1)),'drilldown uses original member Rate rather than selected simulator Rate');
 $GLOBALS['denied']=[82];ck(is_wp_error(abk_occupancy_calendar_member_scope($q,$scope2,1)),'original accommodation Rate permission enforced');$GLOBALS['denied']=[];
 ck(is_wp_error(abk_occupancy_calendar_member_scope($q,$scope2,2)),'member count must match allocation');
 function wc_get_order($id){foreach($GLOBALS['orders'] as $o)if($o->get_id()===$id)return $o;return false;}
 $g=['group_token'=>'fixture_private_A','resource_key'=>'unit:71','checkin'=>'2027-08-15','checkout'=>'2027-08-18','quantity'=>2,'expires_at'=>gmdate('Y-m-d H:i:s',time()+900),'shared_token'=>null,'order_id'=>501,'binding_resource'=>'unit:71'];
 $nn=[];foreach(['2027-08-15','2027-08-16','2027-08-17'] as $day)$nn[]=['hold_token'=>'fixture_private_A_'.str_replace('-','',$day),'resource_key'=>'unit:71','slot_date'=>$day,'quantity'=>2,'state'=>'held','expires_at'=>$g['expires_at'],'slot_held'=>2,'slot_sold'=>0,'slot_capacity'=>5];
 $pr=abk_native_occupancy_booking($g,$nn);
 ck($pr['kind']==='private_order_bound'&&$pr['quantity']===2&&$pr['order']['id']===501,'multi-unit private group count from native quantity');
 $GLOBALS['denied']=[501];ck(abk_native_occupancy_booking($g,$nn)['order']===null,'order details not exposed without permission');$GLOBALS['denied']=[];
 $bad=$g;$bad['binding_resource']='unit:72';ck(abk_native_occupancy_booking($bad,$nn)['native_state']==='review_required','foreign resource binding rejected');
 $bad=$g;$bad['shared_token']='fixture_private_A';ck(abk_native_occupancy_booking($bad,$nn)['kind']==='binding_conflict'&&abk_native_occupancy_booking($bad,$nn)['order']===null,'mixed private and shared binding conflict');
 $bad=$nn;$bad[0]['state']='confirmed';ck(abk_native_occupancy_booking($g,$bad)['native_state']==='review_required','mixed nightly state never confirmed');
 $bad=$nn;$bad[0]['expires_at']='2000-01-01 00:00:00';ck(abk_native_occupancy_booking($g,$bad)['native_state']==='review_required','expired native hold requires review');
 $bad=$nn;array_pop($bad);ck(abk_native_occupancy_booking($g,$bad)['native_state']==='review_required','partial native nights require review');
 $bad=$nn;$bad[0]['slot_held']=1;ck(abk_native_occupancy_booking($g,$bad)['native_state']==='review_required','insufficient held stock requires review');
 $units=[['physical_id'=>str_repeat('a',32),'number'=>'101','unit_id'=>71,'state'=>'in_service'],['physical_id'=>str_repeat('b',32),'number'=>'102','unit_id'=>71,'state'=>'in_service']];
 $token='fixture_private_A';$ref=substr(hash('sha256',$token),0,12);
 $priv=[$token=>['booking'=>['native_state'=>'confirmed','reference'=>$ref,'checkin'=>'2027-08-15','checkout'=>'2027-08-18','quantity'=>2],'property_id'=>61,'unit_id'=>71,'numbers'=>[str_repeat('a',32)=>'101',str_repeat('b',32)=>'102']]];
 $claims=[];foreach($units as $u)$claims[]=['physical_id'=>$u['physical_id'],'slot_date'=>'2027-08-15','property_id'=>61,'unit_id'=>71,'group_token'=>$token,'native_resource'=>'unit:71','native_start'=>'2027-08-15','native_end'=>'2027-08-18','group_qty'=>2,'hold_qty'=>2,'hold_resource'=>'unit:71','hold_day'=>'2027-08-15','hold_state'=>'confirmed','resource_key'=>null,'checkin'=>null,'checkout'=>null,'capacity'=>null];
 $rows=abk_occupancy_calendar_project($units,['2027-08-15'],$claims,61,$priv);
 ck($rows[0]['cells']['2027-08-15']['state']==='recorded_private_confirmed'&&$rows[1]['cells']['2027-08-15']['group']===$ref,'multi-room private projection uses one original group reference');
 $idx=abk_occupancy_calendar_details_index($rows,$claims,61,$priv);
 ck(count($idx)===1&&count($idx[$ref]['numbers'])===2,'multi-room detail index resolves original group once');
 $bad=$priv;$bad[$token]['numbers'][str_repeat('a',32)]='999';
 ck(abk_occupancy_calendar_project($units,['2027-08-15'],$claims,61,$bad)[0]['cells']['2027-08-15']['state']==='review_required','changed physical label invalidates projection');
 ob_start();abk_occupancy_calendar_render(['rows'=>$rows,'days'=>['2027-08-15']],static fn($r)=>'/fixture-calendar?group='.$r);$html=ob_get_clean();
 ck(substr_count($html,'Private confirmed stock')===2&&substr_count($html,'/fixture-calendar?group='.$ref)===2&&!str_contains($html,$token),'calendar renders two private cells and only hashed group links');
 if(getenv('ABK_PRIVATE_CALENDAR_RENDER'))echo 'PRIVATE_CALENDAR_HTML_BEGIN'.PHP_EOL.$html.PHP_EOL.'PRIVATE_CALENDAR_HTML_END'.PHP_EOL;
 $base=['page'=>'abk-sharing-simulator','abk_rate'=>'81','abk_start'=>'2027-08-15','abk_end'=>'2027-08-18','abk_calendar_page'=>'1','abk_calendar_all'=>'0','abk_calendar_period'=>'0','abk_calendar_group'=>$ref];
 $parsed=abk_reassignment_post_base($base);
 ck($parsed['abk_rate']===81&&$parsed['abk_calendar_period']===0,'apply canonicalizes typed page scope');
 $bad=$base;$bad['abk_calendar_group']=[$ref];ck(is_wp_error(abk_reassignment_post_base($bad)),'apply rejects array injection');
 $bad=$base;$bad['abk_calendar_page']='81';ck(is_wp_error(abk_reassignment_post_base($bad)),'apply rejects out-of-range page');
 $bad=$base;$bad['abk_rate']='081';ck(is_wp_error(abk_reassignment_post_base($bad)),'apply rejects noncanonical ID');
 function wp_unslash($v){return $v;}
 function wp_verify_nonce($n,$a){return $n==='fixture-valid'&&$a==='abk_apply_reassignment_'.str_repeat('a',64);}
 function wp_die($m,$t='',$args=[]){throw new RuntimeException(is_int($args)?(string)$args:(string)($args['response']??500));}
 $attempt=static function($method,$post){$_SERVER['REQUEST_METHOD']=$method;$_POST=$post;try{abk_reassignment_admin_post();}catch(RuntimeException $e){return $e->getMessage();}return 'unexpected';};
 ck($attempt('GET',[])==='403','admin apply refuses GET');
 ck($attempt('POST',['abk_confirm_apply'=>'1','abk_proposal_digest'=>str_repeat('a',64),'abk_reassignment_nonce'=>'invalid'])==='403','admin apply refuses invalid nonce');
 $GLOBALS['denied']=['manage_options'];ck($attempt('POST',['abk_confirm_apply'=>'1','abk_proposal_digest'=>str_repeat('a',64),'abk_reassignment_nonce'=>'fixture-valid'])==='403','admin apply refuses insufficient capability');$GLOBALS['denied']=[];
 ck($attempt('POST',['abk_confirm_apply'=>'1','abk_proposal_digest'=>str_repeat('a',64),'abk_reassignment_nonce'=>'fixture-valid'])==='400','valid nonce does not bypass input validation');
 $_POST=[];unset($_SERVER['REQUEST_METHOD']);
 $physical=['physical_id'=>str_repeat('c',32),'unit_id'=>71,'number'=>'205','state'=>'in_service'];
 $group=['state'=>'recorded_active_hold','native_state'=>'held','matches_selected_capacity'=>true,'physical_assignment'=>['state'=>'recorded_assignment','number'=>'205'],'revision'=>7,'capacity'=>4,'occupied_places'=>3,'remaining_places'=>1,'reference'=>'aabbccddeeff','members'=>[901=>2,902=>1]];
 $makeSource=static function($id,$count,$ids)use($scope){
  $row=['request_id'=>$id,'declared_adults'=>$count,'tour_id'=>11,'tour_rate_id'=>31,'form_id'=>81,'submission_id'=>991+$id,'choice_integrity_verified'=>true];
  $members=[];foreach($ids as $i=>$mid)$members[]=['request_id'=>$id,'ordinal'=>$i+1,'member_id'=>$mid,'persistent_request_member'=>true,'roster_integrity_verified'=>true,'declared_adult_age_status'=>'declared_adult','name'=>'Fixture name'];
  return ['row'=>$row,'roster'=>['details_complete'=>true,'travelers'=>$members]];
 };
 $a=str_repeat('a',32);$b=str_repeat('b',32);$c=str_repeat('d',32);
 $sources=[901=>$makeSource(901,2,[$a,$b]),902=>$makeSource(902,1,[$c])];
 $p=abk_member_allocation_project($group,$scope,$physical,$sources);
 ck(is_array($p)&&count($p['members'])===3&&$p['unresolved_places']===0&&$p['remaining_places']===1,'individual declaration references conserve group capacity');
 ck($p['members'][1]['member_id']===$b&&$p['members'][1]['physical_id']===$physical['physical_id']&&$p['members'][1]['request_id']===901&&$p['members'][1]['tour_rate_id']===31,'same original request members resolve to recorded room and native rate');
 ck(!$p['individual_claims_persisted']&&!$p['split_supported']&&!$p['members'][0]['consent_verified']&&!str_contains(json_encode($p),'Fixture name'),'derived mapping never claims persisted split or verified consent and omits names');
 $bad=$sources;unset($bad[901]);$v=abk_member_allocation_project($group,$scope,$physical,$bad);ck(count($v['members'])===1&&$v['unresolved_places']===2,'missing roster remains count-only without fabricated member IDs');
 $bad=$sources;$bad[901]['roster']['travelers'][1]['persistent_request_member']=false;$v=abk_member_allocation_project($group,$scope,$physical,$bad);ck(count($v['members'])===1&&$v['unresolved_places']===2,'partial sealed roster cannot assign part of request');
 $bad=$sources;$bad[902]['roster']['travelers'][0]['member_id']=$a;ck(is_wp_error(abk_member_allocation_project($group,$scope,$physical,$bad)),'duplicate persistent identity across requests rejected');
 $bad=$sources;$bad[901]['row']['declared_adults']=1;ck(abk_member_allocation_project($group,$scope,$physical,$bad)['unresolved_places']===2,'source count mismatch preserves unresolved places');
 $bad=$sources;$bad[901]['row']['choice_integrity_verified']=false;ck(abk_member_allocation_project($group,$scope,$physical,$bad)['unresolved_places']===2,'unsealed original choice does not become individual mapping');
 $bad=$sources;$bad[902]['roster']['travelers'][0]['declared_adult_age_status']='unknown';ck(abk_member_allocation_project($group,$scope,$physical,$bad)['unresolved_places']===1,'unknown declared adult status not mapped');
 $bad=$physical;$bad['number']='206';ck(is_wp_error(abk_member_allocation_project($group,$scope,$bad,$sources)),'physical label mismatch rejected');
 $bad=$group;$bad['remaining_places']=2;ck(is_wp_error(abk_member_allocation_project($bad,$scope,$physical,$sources)),'invalid group occupancy rejected');
 $bad=$group;$bad['state']='terminal_record';ck(is_wp_error(abk_member_allocation_project($bad,$scope,$physical,$sources)),'terminal allocation cannot project active individual places');
 ob_start();abk_member_allocation_render($p);$html=ob_get_clean();
 ck(str_contains($html,$a)&&str_contains($html,'205')&&str_contains($html,'Individual transfers are not enabled')&&!str_contains($html,'Fixture name'),'native panel labels derived mapping and does not expose name copy');
 $split=$group;$split['members']=[901=>1,902=>1];$split['occupied_places']=2;$split['remaining_places']=2;
 $stored=['state'=>'recorded_whole_request','members'=>[
 ['member_id'=>$b,'request_id'=>901,'tour_id'=>11,'tour_rate_id'=>31,'form_id'=>81,'submission_id'=>1892],
 ['member_id'=>$c,'request_id'=>902,'tour_id'=>11,'tour_rate_id'=>31,'form_id'=>81,'submission_id'=>1893]]];
 $v=abk_member_allocation_stored_project($split,$scope,$physical,$sources,$stored);
 ck(is_array($v)&&$v['split_recorded']&&$v['individual_claims_persisted']&&!$v['request_wide_allocation_verified'],'split-aware projection explicitly group-local');
 ck(array_column($v['members'],'member_id')===[$b,$c]&&$v['members'][0]['ordinal']===2&&$v['members'][0]['assignment_kind']==='recorded_split_request','stored subset selects exact member rather than first ordinal');
 ck($v['occupied_places']===2&&$v['remaining_places']===2&&$v['unresolved_places']===0,'split projection conserves local capacity');
 $bad=$stored;$bad['members'][0]['submission_id']=999;ck(is_wp_error(abk_member_allocation_stored_project($split,$scope,$physical,$sources,$bad)),'changed original submission rejected');
 $bad=$stored;$bad['members'][0]['member_id']=str_repeat('f',32);ck(is_wp_error(abk_member_allocation_stored_project($split,$scope,$physical,$sources,$bad)),'unknown stored identity rejected');
 $bad=$sources;unset($bad[901]);ck(is_wp_error(abk_member_allocation_stored_project($split,$scope,$physical,$bad,$stored)),'missing full source does not silently assign persisted member');
 $bad=$sources;$bad[901]['roster']['travelers'][0]['roster_integrity_verified']=false;ck(is_wp_error(abk_member_allocation_stored_project($split,$scope,$physical,$bad,$stored)),'incomplete original roster rejected even when selected subset is intact');
 ob_start();abk_member_allocation_render($v);$splitHtml=ob_get_clean();
 ck(str_contains($splitHtml,$b)&&str_contains($splitHtml,$c)&&!str_contains($splitHtml,$a)&&str_contains($splitHtml,'only the travelers allocated to this group'),'split render shows selected member references only');
 ck(is_array(abk_occupancy_calendar_member_scope($q,$scope2,1,true))&&is_wp_error(abk_occupancy_calendar_member_scope($q,$scope2,2,true)),'partial source scope cannot exceed original party size');
 $original=abk_request_allocation_roster($sources[901]['row'],$sources[901]['roster']);
 $days=['2027-08-15','2027-08-16','2027-08-17'];$t1='fixture_group_A';$t2='fixture_group_B';
 $ga=$split;$ga['members']=[901=>1];$ga['reference']='aaaaaaaaaaaa';
 $gb=$ga;$gb['reference']='bbbbbbbbbbbb';$gb['physical_assignment']['number']='206';
 $ag=[];$ir=[];foreach($days as $day){$ag[]=['group_token'=>$t1,'slot_date'=>$day,'adults'=>1];$ir[]=$original[0]+['group_token'=>$t1,'slot_date'=>$day];}
 $part=abk_request_allocation_reconcile($original,$days,$ag,$ir,[$t1=>$ga]);
 ck($part['state']==='partial_recorded_distribution'&&$part['allocated_places']===1&&$part['unallocated_member_ids']===[$b],'one full-stay member out of two is partial distribution');
 foreach($days as $day){$ag[]=['group_token'=>$t2,'slot_date'=>$day,'adults'=>1];$ir[]=$original[1]+['group_token'=>$t2,'slot_date'=>$day];}
 $wide=abk_request_allocation_reconcile($original,$days,$ag,$ir,[$t1=>$ga,$t2=>$gb]);
 ck($wide['state']==='complete_recorded_distribution'&&$wide['allocated_places']===2&&$wide['unallocated_places']===0&&!$wide['consent_verified'],'complete exact two-group request distribution');
 $bad=$ir;$bad[0]['form_id']=999;ck(is_wp_error(abk_request_allocation_reconcile($original,$days,$ag,$bad,[$t1=>$ga,$t2=>$gb])),'foreign source fields rejected');
 $bad=$ir;array_pop($bad);ck(is_wp_error(abk_request_allocation_reconcile($original,$days,$ag,$bad,[$t1=>$ga,$t2=>$gb])),'missing nightly identity rejected');
 $bad=$ir;$bad[0]['group_token']=$t2;ck(is_wp_error(abk_request_allocation_reconcile($original,$days,$ag,$bad,[$t1=>$ga,$t2=>$gb])),'member group changes within stay rejected');
 $bad=$gb;$bad['state']='review_required';ck(is_wp_error(abk_request_allocation_reconcile($original,$days,$ag,$ir,[$t1=>$ga,$t2=>$bad])),'unverified group cannot count as active distribution');
 ck(abk_request_allocation_reconcile($original,$days,[],[],[])['state']==='no_recorded_distribution','empty matrix explicitly no recorded distribution');
 ck(is_wp_error(abk_request_allocation_reconcile($original,$days,[],$ir,[])),'orphan individual records fail closed');
 ob_start();abk_request_allocation_render($wide);$rendered=ob_get_clean();ck(str_contains($rendered,'2 / 2')&&str_contains($rendered,'206')&&!str_contains($rendered,$a),'request-wide summary displays counts and room without raw member IDs');
 $policy=['schema'=>1,'mode'=>'shared_opt_in','matching_rules'=>['same_gender_preference','traveler_preferences'],'unmatched_policy'=>'wait_for_match'];
 $offerScope=['property_id'=>61,'unit_id'=>71,'checkin'=>'2027-08-15','checkout'=>'2027-08-18','capacity'=>4];
 $offerPreview=['contract'=>'abk.accommodation-sharing.preview.v1','rate_id'=>81,'property_id'=>61,'unit_id'=>71,'checkin'=>'2027-08-15','checkout'=>'2027-08-18',
  'booking_adults'=>2,'intended_unit_occupancy'=>4,'unfilled_places'=>2,'sharing_mode'=>'shared','consent_declared'=>true,'matching_status'=>'pending_matching','matching_verified'=>false,'checkout_ready'=>false,'inventory_hold_authorized'=>false,'commercially_approved'=>false,'currency'=>'USD','basis'=>'per_person','unmatched_policy'=>'wait_for_match','policy'=>['effective'=>$policy,'policy_digest'=>hash('sha256',wp_json_encode($policy))]];
 $offerPreview['reference_digest']=hash('sha256',wp_json_encode($offerPreview));
 $offerSource=['request_id'=>901,'source_registry_read'=>true,'captured_choice_integrity_verified'=>true,'departure_date'=>'2027-08-13','stage_key'=>'stay-1','preview'=>$offerPreview];
 $offer=abk_member_matching_offer($offerSource,$offerScope);
 ck(is_array($offer)&&$offer['rate']===81&&$offer['rules']===$policy['matching_rules'],'matching reuses original offer policy');
 $bad=$offerSource;$bad['captured_choice_integrity_verified']=false;ck(is_wp_error(abk_member_matching_offer($bad,$offerScope)),'unsealed sharing choice excluded');
 $bad=$offerSource;$bad['preview']['currency']='EUR';ck(is_wp_error(abk_member_matching_offer($bad,$offerScope)),'modified offer digest excluded');
 $sourceProjection=abk_member_allocation_stored_project($split,$scope,$physical,$sources,$stored);
 $target=static function($ref,$physical,$number,$count,$free,$request,$prefix)use($sourceProjection){
  $t=$sourceProjection;$t['group_reference']=$ref;$t['physical_id']=$physical;$t['number']=$number;$t['occupied_places']=$count;$t['remaining_places']=$free;$t['members']=[];
  for($i=0;$i<$count;$i++)$t['members'][]=['member_id'=>substr(hash('sha256',$prefix.$i),0,32),'request_id'=>$request];
  return $t;
 };
 $tNear=$target('aaaaaaaaaaaa',str_repeat('e',32),'206',3,1,903,'near');
 $tFar=$target('bbbbbbbbbbbb',str_repeat('f',32),'207',1,3,904,'far');
 $tFull=$target('cccccccccccc',str_repeat('9',32),'208',4,0,903,'full');
 $tWrong=$target('dddddddddddd',str_repeat('8',32),'209',2,2,905,'wrong');
 $tUnbound=$target('eeeeeeeeeeee',str_repeat('7',32),'210',1,3,903,'unbound');$tUnbound['individual_claims_persisted']=false;
 $offers=[901=>$offer,902=>$offer,903=>$offer,904=>$offer,905=>array_replace($offer,['currency'=>'EUR'])];
 $rank=abk_member_matching_rank($sourceProjection,$b,[$tFar,$tFull,$tWrong,$tNear,$tUnbound],$offers);
 ck(is_array($rank)&&array_column($rank['candidates'],'number')===['206','207']&&$rank['excluded']===3,'rank fills closest group first and excludes full different-offer and unbound groups');
 ck($rank['candidates'][0]['fills_group']&&$rank['candidates'][0]['remaining_after']===0&&!$rank['candidates'][0]['source_release_possible'],'rank calculates occupancy effect without new stock');
 ck($rank['candidates'][0]['state']==='review_required'&&in_array('explicit_member_consent',$rank['candidates'][0]['pending_reviews'],true)&&in_array('same_gender_preference',$rank['candidates'][0]['pending_reviews'],true)&&!$rank['transfer_authorized'],'structural match always requires consent and bilateral rules');
 $bad=$tNear;$bad['checkin']='2027-08-16';ck(abk_member_matching_rank($sourceProjection,$b,[$bad],$offers)['excluded']===1,'different dates excluded');
 $bad=$tNear;$bad['members'][0]['member_id']=$c;ck(abk_member_matching_rank($sourceProjection,$b,[$bad],$offers)['excluded']===1,'overlap with another source member excluded');
 $bad=$sourceProjection;$bad['unresolved_places']=1;ck(is_wp_error(abk_member_matching_rank($bad,$b,[$tNear],$offers)),'unresolved source matrix cannot rank targets');
 ck(is_wp_error(abk_member_matching_rank($sourceProjection,$a,[$tNear],$offers)),'member not allocated to source denied');
 $evidence=[];foreach([901,902,903,904,905] as $rid)$evidence[$rid]=['review_revision'=>1,'offer_digest'=>str_repeat('a',64),'roster_digest'=>str_repeat('b',64)];
 $targetFull=$tNear;
 foreach($targetFull['members'] as &$m)$m+=['tour_id'=>11,'tour_rate_id'=>31,'form_id'=>81,'submission_id'=>1900];unset($m);
 $proposal=abk_member_transfer_proposal($sourceProjection,$targetFull,$b,$offers,false,$evidence);
 ck(is_array($proposal)&&count($proposal['requirements'])===23&&!$proposal['transfer_authorized'],'proposal requires every affected member and directional reviews for every new roommate');
 $status=abk_member_transfer_approval_status($proposal);
 ck($status['state']==='approval_provider_unavailable'&&$status['verified_count']===0&&$status['pending_count']===23&&!$status['transfer_authorized'],'missing consent provider cannot fabricate approval');
 $reordered=$targetFull;$reordered['members']=array_reverse($reordered['members']);
 ck(abk_member_transfer_proposal($sourceProjection,$reordered,$b,array_reverse($offers,true),false,array_reverse($evidence,true))['proposal_digest']===$proposal['proposal_digest'],'proposal stable across member and source ordering');
 $changed=$targetFull;$changed['revision']++;
 ck(abk_member_transfer_proposal($sourceProjection,$changed,$b,$offers,false,$evidence)['proposal_digest']!==$proposal['proposal_digest'],'target revision changes proposal digest');
 $changed=$sourceProjection;$changed['physical_id']=str_repeat('0',32);
 ck(abk_member_transfer_proposal($changed,$targetFull,$b,$offers,false,$evidence)['proposal_digest']!==$proposal['proposal_digest'],'physical room reassignment changes proposal digest');
 $changed=$evidence;$changed[903]['offer_digest']=str_repeat('c',64);
 ck(abk_member_transfer_proposal($sourceProjection,$targetFull,$b,$offers,false,$changed)['proposal_digest']!==$proposal['proposal_digest'],'current original offer digest changes proposal fingerprint');
 $changed=$evidence;$changed[901]['review_revision']++;
 ck(abk_member_transfer_proposal($sourceProjection,$targetFull,$b,$offers,false,$changed)['proposal_digest']!==$proposal['proposal_digest'],'original request review revision changes proposal fingerprint');
 $changed=$evidence;unset($changed[903]);ck(is_wp_error(abk_member_transfer_proposal($sourceProjection,$targetFull,$b,$offers,false,$changed)),'missing original evidence rejected');
 ck(is_wp_error(abk_member_transfer_proposal($sourceProjection,$targetFull,$b,$offers,true,$evidence)),'explicit release cannot release occupied source');
 $oneSource=$sourceProjection;$oneSource['members']=[$sourceProjection['members'][0]];$oneSource['occupied_places']=1;$oneSource['remaining_places']=3;
 ck(is_wp_error(abk_member_transfer_proposal($oneSource,$targetFull,$b,$offers,false,$evidence))&&is_array(abk_member_transfer_proposal($oneSource,$targetFull,$b,$offers,true,$evidence)),'last member requires explicit release proposal');
 echo 'NATIVE_SHARING_WORKSPACE_CONTRACT: PASS '.$n.PHP_EOL;
}
