<?php
/**
 * Plugin Name: MAD4B Cruise Operations Completion Workspace
 * Description: Authoritative property-level, source-backed cruise operating data audit and review queue.
 * Version: 1.5.3
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Cruise_Operations_Workspace_V1',false)){
final class MAD4B_Cruise_Operations_Workspace_V1{
 const KEY='_mad4b_cruise_operations_evidence_v1';
 const EVENT='mad4b_cruise_operations_readiness_daily_v1';
 const OPTION='mad4b_cruise_operations_readiness_summary_v1';
 private static function ids():array{
   return array_map('intval',get_posts(['post_type'=>'properties','post_status'=>'publish',
    'fields'=>'ids','posts_per_page'=>1000,'suppress_filters'=>true,
    'no_found_rows'=>true,'tax_query'=>[[
      'taxonomy'=>'property-types','field'=>'slug',
      'terms'=>MAD4B_Property_Cruise_Runs_V1::PROPERTY_TYPES
    ]]]));
 }
 private static function unitMap():array{
   static $data=null;
   if($data!==null)return $data;
   $data=[];
   if(!function_exists('abk_entity_map'))return $data;
   $entity=abk_entity_map();
   if(!is_array($entity)||empty($entity['relation_id'])||
      !preg_match('/^[A-Za-z0-9_]+$/D',(string)($entity['relation_table_suffix']??'')))return $data;
   global $wpdb;
   $table=$wpdb->prefix.$entity['relation_table_suffix'];
   $rows=$wpdb->get_results($wpdb->prepare(
      "SELECT parent_object_id,child_object_id FROM {$table} WHERE rel_id=%d",
      (int)$entity['relation_id']),ARRAY_A);
   foreach((array)$rows as $row){
     $p=(int)$row['parent_object_id'];$u=(int)$row['child_object_id'];
     if(get_post_type($u)!=='units')continue;
     if(!isset($data[$p]))$data[$p]=['unit_count'=>0,'with_sailing_allotment'=>0];
     $data[$p]['unit_count']++;
     $all=get_post_meta($u,'unit_sailing_allotments',true);
     if(is_array($all)&&count($all))$data[$p]['with_sailing_allotment']++;
   }
   return $data;
 }
 public static function audit():array{
   $ids=self::ids();$unitMap=self::unitMap();
   $states=[];$draft=0;$complete=0;$needs=[];$missing=[];$stale=0;
   $cruiseUnitLinks=0;$cruiseUnitAllotments=0;$cruiseVesselsWithUnits=0;
   foreach($ids as $id){
     $u=$unitMap[$id]??['unit_count'=>0,'with_sailing_allotment'=>0];
     $cruiseUnitLinks+=(int)$u['unit_count'];
     $cruiseUnitAllotments+=(int)$u['with_sailing_allotment'];
     if($u['unit_count'])$cruiseVesselsWithUnits++;
     $r=get_post_meta($id,self::KEY,true);
     if(!is_array($r)||($r['contract']??'')!=='mad4b.cruise-operations-evidence.v1'){
        $missing[]=$id;continue;
     }
     $s=(string)($r['operator_evidence_status']??'review');
     $states[$s]=($states[$s]??0)+1;
     $runRows=get_post_meta($id,MAD4B_Property_Cruise_Runs_V1::RUNS,true);
     if(is_array($runRows))$draft+=count($runRows);
     foreach((array)($r['review_requirements']??[]) as $requirement)
       $needs[$requirement]=($needs[$requirement]??0)+1;
     if($s==='operator_confirmed_ready')$complete++;
     $last=(string)($r['source_checked_date']??'');
     if($last && (strtotime($last)?:0) < time()-30*DAY_IN_SECONDS)$stale++;
   }
   arsort($needs);
   return ['contract'=>'mad4b.cruise-operations-readiness.v1',
     'site'=>home_url(),'cruise_properties'=>count($ids),
     'registry_missing'=>count($missing),'registry_missing_ids'=>array_slice($missing,0,20),
     'source_evidence_states'=>$states,'draft_property_run_rows'=>$draft,
     'cruise_properties_with_units'=>$cruiseVesselsWithUnits,
     'related_units'=>$cruiseUnitLinks,
     'units_with_sailing_allotments'=>$cruiseUnitAllotments,
     'operator_ready'=>$complete,'source_older_than_30_days'=>$stale,
     'unresolved_requirements'=>$needs,'commercially_bookable_vessels'=>0,
     'price_writes'=>false,'updated_at_utc'=>gmdate('c')];
 }
 public static function schedule():void{
   if(!wp_next_scheduled(self::EVENT))
      wp_schedule_event(time()+1800,'daily',self::EVENT);
 }
 public static function daily():void{
   $report=self::audit();
   update_option(self::OPTION,$report,false);
 }
 public static function submenu():void{
   add_submenu_page('edit.php?post_type=properties',
     'Cruise Operations — Verification & Scheduling',
     'Cruise Operations','edit_posts','mad4b-cruise-operations',
     [self::class,'page']);
   add_submenu_page('edit.php?post_type=properties',
     'Cruises in Quotation Sheet — Priority Review',
     'Cruises · Sheet Priority','edit_posts','mad4b-cruise-sheet-priority',
     [self::class,'sheetPage']);
 }
 public static function hideLegacyMenus():void{
   // Only hide duplicated workspaces when MAD4B-native list action bridge and
   // both maintained provider engines are active. Keep registered routes and
   // read-only audit/CSV URLs available for existing historical bookmarks.
   if(!class_exists('MAD4B_WPAIE_Addon_V1',false) ||
      !class_exists('PMXE_Plugin',false) || !class_exists('PMXI_Plugin',false))return;
   remove_submenu_page('edit.php?post_type=properties','mad4b-cruise-operations');
   remove_submenu_page('edit.php?post_type=properties','mad4b-cruise-sheet-priority');
 }
 public static function sheetPage():void{
   if(!current_user_can('edit_posts'))wp_die('Access denied',403);
   $sheet=get_option('mad4b_cruise_sheet_priority_index_v1');
   if(!is_array($sheet)||($sheet['contract']??'')!=='mad4b.cruise-sheet-priority.v1'){
     echo '<div class="wrap"><h1>Sheet priority not loaded</h1></div>';return;
   }
   $rows=(array)($sheet['entries']??[]);
   $mode=sanitize_key((string)($_GET['sheet_status']??'all'));
   if(!in_array($mode,['all','published','draft','conflict','no_web'],true))$mode='all';
   $count=['all'=>count($rows),'published'=>0,'draft'=>0,'conflict'=>0,'no_web'=>0];
   $show=[];
   foreach($rows as $r){
     $links=(array)($r['matches']??[]);
     $hasPublished=false;$hasDraft=false;$hasWeb=false;$hasConflict=false;
     foreach($links as $link){
       $id=(int)($link['id']??0);
       $status=get_post_status($id);
       if($status==='publish')$hasPublished=true;
       if($status==='draft')$hasDraft=true;
       $data=get_post_meta($id,'_mad4b_cruise_web_reconciliation_v1',true);
       if(is_array($data)){
         $hasWeb=true;
         $s=(string)($data['research_status']??'');
         if(str_contains($s,'conflict'))$hasConflict=true;
       }
       $receipt=get_post_meta($id,'_mad4b_cruise_sheet_reference_v1',true);
       if(is_array($receipt)){
         foreach((array)($receipt['flags']??[]) as $flag)
            if(str_contains((string)$flag,'conflict'))$hasConflict=true;
       }
     }
     if($hasPublished)$count['published']++;
     elseif($hasDraft)$count['draft']++;
     if($hasConflict)$count['conflict']++;
     if(!$hasWeb)$count['no_web']++;
     $pass=$mode==='all'||
       ($mode==='published'&&$hasPublished)||
       ($mode==='draft'&&!$hasPublished&&$hasDraft)||
       ($mode==='conflict'&&$hasConflict)||
       ($mode==='no_web'&&!$hasWeb);
     if($pass)$show[]=$r;
   }
   echo '<div class="wrap"><h1>Cruise Operations · Sheet Priority</h1>';
   echo '<p><strong>'.esc_html((string)$count['all']).' sheet entries</strong> · '.
     esc_html((string)$count['published']).' linked to published catalogue Properties · '.
     esc_html((string)$count['draft']).' linked only to unpublished Draft Properties · '.
     esc_html((string)$count['conflict']).' schedule-conflict rows · '.
     esc_html((string)$count['no_web']).' rows without individual web evidence receipts.</p>';
   echo '<p>Evidence is for editorial scheduling and Reservations Review only. No operator-date inventory, supplier acquisition cost, or retail Rate approval is implied. Group quotations are NOT assigned as individual ship costs.</p>';
   echo '<p><a href="'.esc_url($sheet['source_url']??'').
     '" target="_blank" rel="noopener noreferrer">Original Cruises spreadsheet</a></p>';
   echo '<p>';
   foreach(['all'=>'All','published'=>'Catalogue','draft'=>'Draft identities',
       'conflict'=>'Schedule conflicts','no_web'=>'More online research'] as $v=>$label){
      $style=$mode===$v?'button button-primary':'button';
      echo '<a class="'.esc_attr($style).'" style="margin:0 5px 5px 0" href="'.
          esc_url(add_query_arg('sheet_status',$v)).'">'.esc_html($label).
          ' ('.esc_html((string)$count[$v]).')</a>';
   }
   if(current_user_can('commerce_manage_pricing'))
     echo '<a class="button" style="margin:0 5px 5px 0" href="'.
       esc_url(wp_nonce_url(admin_url('admin-post.php?action=mad4b_cruise_sheet_export'),
       'mad4b_cruise_sheet_export')).'">Export via WP All Export</a>';
   echo '</p>';
   echo '<table class="wp-list-table widefat striped"><thead><tr>'.
      '<th>Sheet</th><th>Ship / category</th><th>Linked Properties · Run drafts</th>'.
      '<th>Price reference</th><th>Web evidence / blockers</th></tr></thead><tbody>';
   foreach($show as $row){
     $links=(array)($row['matches']??[]);
     $rownum=(int)($row['sheet_row']??0);
     echo '<tr><td>'.esc_html((string)$rownum).'</td>';
     echo '<td><strong>'.esc_html((string)($row['name']??'')).'</strong>'.
       '<p>Sheet tier: '.esc_html((string)($row['sheet_category']??'')).'</p></td>';
     echo '<td>';
     foreach($links as $link){
       $id=(int)($link['id']??0);
       $status=get_post_status($id);
       $runs=get_post_meta($id,MAD4B_Property_Cruise_Runs_V1::RUNS,true);
       $n=is_array($runs)?count($runs):0;
       $title=get_the_title($id)?:($link['title']??'Unknown');
       echo '<p><a href="'.esc_url(get_edit_post_link($id,'raw')).'">'.
         esc_html($title).' (#'.esc_html((string)$id).')</a> · '.
         esc_html(strtoupper((string)$status)).' · '.esc_html((string)$n).
         ' unconfirmed Runs</p>';
     }
     if(!$links)echo '<p><em>Identity unassigned</em></p>';
     if(count($links)>1)echo '<p><strong>Same sheet price may apply to both vessels; verify each independently</strong></p>';
     echo '</td><td>';
     if(current_user_can('commerce_manage_pricing')){
       $double=null;
       foreach((array)($row['offers']??[]) as $r){
          if(preg_match('/^double/i',(string)($r['room']??''))){$double=$r;break;}
       }
       if($double)echo esc_html('Double · USD reference | Summer: '.
          (string)($double['summer']??'—').' | Winter 26/27: '.
          (string)($double['winter']??'—').' | Peak: '.
          (string)($double['peak']??'—'));
       else echo '<em>No Double quote supplied</em>';
     }else echo '<em>Pricing data restricted</em>';
     echo '</td><td>';
     $sources=[];$statuses=[];
     foreach($links as $link){
       $id=(int)($link['id']??0);
       $web=get_post_meta($id,'_mad4b_cruise_web_reconciliation_v1',true);
       if(is_array($web)){
         $statuses[]=(string)($web['research_status']??'web review');
         foreach((array)($web['source_urls']??[]) as $url)$sources[$url]=true;
       }
       $sheetReceipt=get_post_meta($id,'_mad4b_cruise_sheet_reference_v1',true);
       if(is_array($sheetReceipt) && !empty($sheetReceipt['flags']))
          foreach((array)$sheetReceipt['flags'] as $flag)$statuses[]=(string)$flag;
     }
     if($statuses)echo '<p>'.esc_html(implode(' · ',array_unique($statuses))).'</p>';
     if(!$statuses)echo '<p>Operator / supplier research pending</p>';
     $ix=0;
     foreach(array_keys($sources) as $url){
       if(++$ix>3)break;
       echo '<p><a href="'.esc_url($url).
        '" target="_blank" rel="noopener noreferrer">Research source '.
        esc_html((string)$ix).'</a></p>';
     }
     echo '<p><small>Requires date/route approval, cabin allotment and pricing authorization</small></p>';
     echo '</td></tr>';
   }
   echo '</tbody></table><p>'.esc_html((string)count($show)).
     ' of '.esc_html((string)count($rows)).
     ' original entries displayed. Source quotes must remain distinct from supplier cost.</p></div>';
 }
 public static function page():void{
   if(!current_user_can('edit_posts'))wp_die('Access denied');
   $r=self::audit();
   $filter=sanitize_key((string)($_GET['ops_status']??'all'));
   $allowed=['all','research_pending',
      'operator_public_weekly_pattern_needs_validity',
      'operator_public_pattern_needs_route_resolution',
      'operator_dated_departures_needs_embarkation_time',
      'operator_schedule_link_needs_date_review',
      'operator_public_weekly_pattern_identity_review'];
   if(!in_array($filter,$allowed,true))$filter='all';
   $page=max(1,absint($_GET['paged']??1));$size=35;
   $unitMap=self::unitMap();
   $rows=[];foreach(self::ids() as $id){
     $data=get_post_meta($id,self::KEY,true);
     $state=is_array($data)?($data['operator_evidence_status']??'missing'):'missing';
     if($filter!=='all' && $filter!==$state)continue;
     $rows[]=['id'=>$id,'name'=>get_the_title($id),'status'=>$state,
       'source'=>is_array($data)?($data['operator_source_url']??null):null,
       'runs'=>is_array($x=get_post_meta($id,MAD4B_Property_Cruise_Runs_V1::RUNS,true))
          ?count($x):0,
       'linked_units'=>(int)($unitMap[$id]['unit_count']??0),
       'allotments'=>(int)($unitMap[$id]['with_sailing_allotment']??0),
       'required'=>is_array($data)?(array)($data['review_requirements']??[]):[]];
   }
   $priority=[
      'operator_public_weekly_pattern_needs_validity'=>0,
      'operator_public_pattern_needs_route_resolution'=>1,
      'operator_dated_departures_needs_embarkation_time'=>0,
      'operator_public_weekly_pattern_identity_review'=>1,
      'operator_schedule_link_needs_date_review'=>1,
      'research_pending'=>2,'missing'=>3
   ];
   usort($rows,static function($a,$b)use($priority){
     $va=$priority[$a['status']]??5;$vb=$priority[$b['status']]??5;
     return $va!==$vb?$va<=>$vb:strcasecmp($a['name'],$b['name']);
   });
   $count=count($rows);$rows=array_slice($rows,($page-1)*$size,$size);
   echo '<div class="wrap"><h1>Cruise Operations · Source-backed Completion</h1>';
   echo '<p>Property Runs are vessel-owned and shared with multiple Packages. Public operator itineraries are evidence, not cabin inventory or commercial sale authorization.</p>';
   echo '<p><strong>'.esc_html((string)$r['cruise_properties']).' cruise properties</strong> · '.
       esc_html((string)$r['draft_property_run_rows']).' draft Run patterns · '.
       esc_html((string)($r['source_evidence_states']['research_pending']??0)).
       ' require operator research · '.
       esc_html((string)$r['related_units']).' linked Units across '.
       esc_html((string)$r['cruise_properties_with_units']).' vessels · '.
       esc_html((string)$r['units_with_sailing_allotments']).' with sailing allotments. No vessel commercially authorized by this audit.</p>';
   echo '<p><a class="button" href="'.esc_url(add_query_arg(['ops_status'=>'all','paged'=>1])).'">All</a> ';
   echo '<a class="button button-primary" href="'.
     esc_url(wp_nonce_url(admin_url('admin-post.php?action=mad4b_cruise_ops_export'),
        'mad4b_cruise_ops_export')).'">Export via WP All Export</a> ';
   foreach(['operator_public_weekly_pattern_needs_validity'=>'Operator source found',
      'operator_public_pattern_needs_route_resolution'=>'Route review',
      'operator_dated_departures_needs_embarkation_time'=>'Dated operator departures',
      'operator_public_weekly_pattern_identity_review'=>'Verify vessel identity',
      'operator_schedule_link_needs_date_review'=>'Official schedule link',
      'research_pending'=>'Research needed'] as $k=>$text)
       echo '<a class="button" href="'.
         esc_url(add_query_arg(['ops_status'=>$k,'paged'=>1])).'">'.
         esc_html($text).'</a> ';
   echo '</p><table class="wp-list-table widefat striped"><thead><tr><th>Vessel</th><th>Evidence status</th><th>Run drafts</th><th>Units / allotments</th><th>To complete</th><th>Source</th></tr></thead><tbody>';
   foreach($rows as $row){
     echo '<tr><td><a href="'.esc_url(get_edit_post_link($row['id'],'raw')).'">'.
       esc_html($row['name']).' (#'.esc_html((string)$row['id']).')</a></td><td>'.
       esc_html(str_replace('_',' ',$row['status'])).'</td><td>'.
       esc_html((string)$row['runs']).'</td><td>'.
       esc_html((string)$row['linked_units']).' / '.
       esc_html((string)$row['allotments']).'</td><td>'.
       esc_html(implode(', ',array_slice($row['required'],0,5))).'</td><td>';
     if($row['source'])echo '<a href="'.esc_url($row['source']).
       '" rel="noopener noreferrer" target="_blank">Operator source</a>';
     echo '</td></tr>';
   }
   echo '</tbody></table><p>Records '.esc_html((string)min($count,($page-1)*$size+1)).'–'.
     esc_html((string)min($count,$page*$size)).' of '.esc_html((string)$count).'</p>';
   for($n=1;$n<=ceil($count/$size);$n++){
     if($n===$page)echo ' <strong>'.esc_html((string)$n).'</strong> ';
     else echo ' <a href="'.esc_url(add_query_arg('paged',$n)).'">'.esc_html((string)$n).'</a> ';
   }
   echo '<p><small>Operator-published weekdays require explicit valid-from/to and boarding time before schedule matching. Unit allotment, Property/Unit selling Rates, private acquisition costs, and final checkout validation remain independent.</small></p></div>';
 }
 public static function box(WP_Post $post):void{
   if(!class_exists('MAD4B_Property_Cruise_Runs_V1',false)||
      !MAD4B_Property_Cruise_Runs_V1::isCruise($post->ID))return;
   $r=get_post_meta($post->ID,self::KEY,true);
   if(!is_array($r)){echo '<p>Operational research has not been initialized.</p>';return;}
   echo '<p><strong>Research:</strong> '.
     esc_html(str_replace('_',' ',(string)($r['operator_evidence_status']??''))).'</p>';
   if(!empty($r['operator_source_url']))echo '<p><a rel="noopener noreferrer" target="_blank" href="'.
      esc_url($r['operator_source_url']).'">View published operator reference</a></p>';
   echo '<p><strong>Open:</strong> '.
     esc_html(implode(' · ',(array)($r['review_requirements']??[]))).'</p>';
   echo '<p>No official availability, sailing time or supplier prices are inferred from this registry.</p>';
 }
 // Legacy CSV actions now hand off to the maintained exporter.
 // MAD4B no longer writes downloaded CSV files.
 private static function forwardToNativeExporter():void{
   if(!class_exists('MAD4B_WPAIE_Addon_V1',false) ||
      !class_exists('PMXE_Plugin',false) ||
      !current_user_can(PMXE_Plugin::$capabilities))
       wp_die('WP All Export permission or plugin unavailable',403);
   $destination=MAD4B_WPAIE_Addon_V1::urls([
      'kind'=>'post_type','slug'=>'properties','name'=>'Properties'
   ]);
   wp_safe_redirect($destination['export']);
   exit;
 }
 public static function export():void{
   if(!current_user_can('edit_posts'))wp_die('Access denied',403);
   check_admin_referer('mad4b_cruise_ops_export');
   self::forwardToNativeExporter();
 }
 public static function sheetExport():void{
   if(!current_user_can('commerce_manage_pricing'))wp_die('Access denied',403);
   check_admin_referer('mad4b_cruise_sheet_export');
   self::forwardToNativeExporter();
 }
 public static function boxes():void{
   add_meta_box('mad4b-cruise-operations-evidence','MAD4B · Cruise Operations Evidence',
       [self::class,'box'],'properties','side','default');
 }
 /**
  * Authoring UX in the ORIGINAL Properties list table. Nothing is stored
  * here: both columns read the original Property meta.
  */
 public static function propertyListColumns(array $columns):array{
   $new=[];
   $inserted=false;
   foreach($columns as $key=>$label){
     $new[$key]=$label;
     if($key==='title'){
       $new['mad4b_ref_offer']='Reference offer';
       $new['mad4b_ops_next']='Operational next action';
       $inserted=true;
     }
   }
   if(!$inserted){
     $new['mad4b_ref_offer']='Reference offer';
     $new['mad4b_ops_next']='Operational next action';
   }
   return $new;
 }
 private static function isScheduleConflict(int $property):bool{
   $ops=get_post_meta($property,self::KEY,true);
   if(is_array($ops)&&!empty($ops['external_weekday_conflict']))return true;
   $web=get_post_meta($property,'_mad4b_cruise_web_reconciliation_v1',true);
   if(is_array($web)){
     foreach(['research_status','evidence_classification'] as $k)
       if(str_contains((string)($web[$k]??''),'conflict'))return true;
   }
   $sheet=get_post_meta($property,'_mad4b_cruise_sheet_reference_v1',true);
   if(is_array($sheet)){
     foreach((array)($sheet['flags']??[]) as $warning)
       if(str_contains((string)$warning,'conflict'))return true;
   }
   return false;
 }
 private static function doubleQuote(array $sheet):?array{
   foreach((array)($sheet['room_season_offers']??[]) as $row){
     if(!is_array($row))continue;
     $room=(string)($row['occupancy']??$row['room']??'');
     if(!preg_match('/^(double|douple|dbl|db\\b)/i',trim($room)))continue;
     $prices=(array)($row['season_quote']??[]);
     return [
       'summer'=>(string)($prices['summer']??$row['summer']??''),
       'winter'=>(string)($prices['winter_26_27']??$row['winter']??''),
       'peak'=>(string)($prices['peak']??$row['peak']??''),
       'basis'=>(string)($row['notes']??$row['note']??'')
     ];
   }
   return null;
 }
 public static function renderPropertyListColumn(string $column,int $property):void{
   if(!in_array($column,['mad4b_ref_offer','mad4b_ops_next'],true))return;
   if(get_post_type($property)!=='properties')return;
   $sheet=get_post_meta($property,'_mad4b_cruise_sheet_reference_v1',true);
   $sheet=is_array($sheet)?$sheet:[];
   if($column==='mad4b_ref_offer'){
     if(!$sheet){
       echo '<span class="mad4b-col-muted">—</span>';return;
     }
     if(!current_user_can('commerce_manage_pricing')){
       echo '<span class="mad4b-col-muted">Price restricted</span>';return;
     }
     $row=(int)($sheet['sheet_row']??0);
     $currency=(string)($sheet['currency_header']??'');
     if($currency==='')$currency='USD'; // Original Cruises sheet is USD-based.
     $double=self::doubleQuote($sheet);
     echo '<div class="mad4b-sheet-offer">';
     if($double){
       $value=static fn($x)=>$x===''?'—':$x;
       echo '<strong>Double · '.esc_html($currency).'</strong>';
       echo '<div class="mad4b-quote-values" title="Seasonal quotation only. Not supplier cost or sale-ready Rate.">'.
         'Summer '.esc_html($value($double['summer'])).
         ' · Winter '.esc_html($value($double['winter'])).
         ' · Peak '.esc_html($value($double['peak'])).'</div>';
     }else{
       echo '<strong>Sheet offer</strong><div class="mad4b-col-muted">Double quote not supplied</div>';
     }
     if(!empty($sheet['shared_offer_group'])||!empty($sheet['multi_vessel_shared_quote']))
       echo '<div><small><strong>Equal reference amounts allowed · confirm per vessel</strong></small></div>';
     $url=(string)($sheet['price_quotation_source']??$sheet['source_url']??'');
     echo '<div class="mad4b-col-muted"><small>';
     if($row)echo 'Row '.esc_html((string)$row).' · ';
     if($url)echo '<a target="_blank" rel="noopener noreferrer" href="'.esc_url($url).'">Source sheet</a> · ';
     echo 'Reference only</small></div></div>';
     return;
   }
   // The existing Property is the canonical operational authoring record.
   if(!$sheet && !(class_exists('MAD4B_Property_Cruise_Runs_V1',false)&&
       MAD4B_Property_Cruise_Runs_V1::isCruise($property))){
     echo '<span class="mad4b-col-muted">—</span>';return;
   }
   $ops=get_post_meta($property,self::KEY,true);
   $ops=is_array($ops)?$ops:[];
   $web=get_post_meta($property,'_mad4b_cruise_web_reconciliation_v1',true);
   $web=is_array($web)?$web:[];
   $alias=get_post_meta($property,'_mad4b_cruise_identity_review_v1',true);
   $runs=get_post_meta($property,MAD4B_Property_Cruise_Runs_V1::RUNS,true);
   $runCount=is_array($runs)?count($runs):0;
   $actions=[];
   $conflict=self::isScheduleConflict($property);
   if($conflict)$actions[]='Resolve conflicting sailing weekdays';
   $status=(string)($web['research_status']??$web['evidence_classification']??
     $ops['operator_evidence_status']??'');
   $needsIdentity=(bool)$alias ||
     str_contains($status,'identity_review') ||
     str_contains($status,'alias_review') ||
     str_contains($status,'fleet_alias') ||
     str_contains($status,'identity_unverified') ||
     str_contains((string)($sheet['match_status']??''),'identity_unverified');
   if($needsIdentity)$actions[]='Verify vessel identity / operator';
   $independent=get_post_meta($property,'_mad4b_cruise_independent_sheet_offer_link_v1',true);
   if(is_array($independent) &&
      ($independent['contract']??'')==='mad4b.cruise.independent-sheet-quote-link.v1' &&
      empty($independent['supplier_confirms_applicable_to_this_vessel']))
        $actions[]='Verify equal sheet offer applies to this vessel';
   if(!$runCount){
      $actions[]='Add operator sailing programme';
   }else{
      $windowUnproven=false;
      foreach($runs as $run){
        if(!is_array($run))continue;
        if(($run['status']??'')==='draft' &&
           empty($run['fixed_date']) &&
           (empty($run['valid_from'])||empty($run['valid_to']))) {
          $windowUnproven=true;break;
        }
      }
      if($windowUnproven)$actions[]='Confirm Run dates & departure time';
      elseif(empty($ops['operator_sailing_date_confirmed']))
        $actions[]='Confirm operator departures';
   }
   if(empty($ops['unit_inventory_verified']))$actions[]='Confirm cabin allotment';
   if(empty($ops['price_source_approved']))$actions[]='Reservations: review selling Rate / cost';
   $actions=array_values(array_unique($actions));
   $shown=array_slice($actions,0,2);
   echo '<div class="mad4b-ops-action">';
   foreach($shown as $i=>$action){
      $tag=$i===0?'strong':'span';
      echo '<div class="mad4b-action-line"><'.$tag.'>'.
        esc_html($action).'</'.$tag.'></div>';
   }
   if(count($actions)>2)
     echo '<small class="mad4b-col-muted" title="'.esc_attr(implode(' | ',$actions)).
       '">+'.esc_html((string)(count($actions)-2)).' additional checks</small>';
   echo '<div class="mad4b-col-muted"><small>'.
     esc_html((string)$runCount).' Run draft(s) · ';
   $edit=get_edit_post_link($property,'raw');
   if($edit&&current_user_can('edit_post',$property))
     echo '<a href="'.esc_url($edit.'#mad4b-cruise-operations-evidence').'">Review Property</a>';
   else echo 'Review restricted';
   echo '</small></div></div>';
 }
 /**
  * The filters are read-only ID constraints sourced from the existing sheet
  * registry. They do NOT alter Properties, Runs, Rates or price authority.
  */
 public static function propertyFilterIds(string $mode):array{
   if(!in_array($mode,['sheet','conflicts','drafts'],true))return [];
   $index=get_option('mad4b_cruise_sheet_priority_index_v1');
   if(!is_array($index)||($index['contract']??'')!=='mad4b.cruise-sheet-priority.v1')
     return [];
   $ids=[];
   foreach((array)($index['entries']??[]) as $entry){
     foreach((array)($entry['matches']??[]) as $link){
       $id=(int)($link['id']??0);
       if(!$id||get_post_type($id)!=='properties')continue;
       if($mode==='conflicts'&&!self::isScheduleConflict($id))continue;
       if($mode==='drafts'&&get_post_status($id)!=='draft')continue;
       $ids[$id]=true;
     }
   }
   return array_keys($ids);
 }
 public static function propertyListFilter(string $postType,string $which='top'):void{
   if($postType!=='properties'||$which==='bottom')return;
   if(!current_user_can('edit_posts'))return;
   $mode=isset($_GET['mad4b_cruise_scope'])
     ?sanitize_key(wp_unslash((string)$_GET['mad4b_cruise_scope'])):'';
   echo '<label class="screen-reader-text" for="mad4b-cruise-scope">Filter cruises in quotation sheet</label>';
   echo '<select name="mad4b_cruise_scope" id="mad4b-cruise-scope">';
   $options=[
      ''=>'All Properties',
      'sheet'=>'Cruises in quotation sheet',
      'conflicts'=>'Cruises with schedule conflicts',
      'drafts'=>'Unpublished sheet vessels'
   ];
   foreach($options as $value=>$title){
      if($value!==''){
        $n=count(self::propertyFilterIds($value));
        $title.=' ('.$n.')';
      }
      echo '<option value="'.esc_attr($value).'"'.
        selected($mode,$value,false).'>'.esc_html($title).'</option>';
   }
   echo '</select>';
 }
 public static function propertyListQuery(WP_Query $query):void{
   if(!is_admin()||!$query->is_main_query())return;
   if((string)$query->get('post_type')!=='properties')return;
   $mode=isset($_GET['mad4b_cruise_scope'])
     ?sanitize_key(wp_unslash((string)$_GET['mad4b_cruise_scope'])):'';
   if(!in_array($mode,['sheet','conflicts','drafts'],true))return;
   $ids=self::propertyFilterIds($mode);
   $existing=$query->get('post__in');
   if(is_array($existing)&&$existing)
      $ids=array_values(array_intersect($ids,array_map('intval',$existing)));
   $query->set('post__in',$ids?:[0]);
 }
 public static function propertyListStyles():void{
   $screen=get_current_screen();
   if(!$screen||$screen->id!=='edit-properties')return;
   echo '<style id="mad4b-cruise-properties-columns-v1">
      .post-type-properties .wp-list-table .column-mad4b_ref_offer{width:205px;min-width:160px}
      .post-type-properties .wp-list-table .column-mad4b_ops_next{width:235px;min-width:190px}
      .mad4b-sheet-offer,.mad4b-ops-action{font-size:12px;line-height:1.55}
      .mad4b-quote-values{margin:3px 0;overflow-wrap:anywhere}
      .mad4b-action-line{margin:0 0 3px}
      .mad4b-col-muted{color:#667085}
      @media(max-width:1150px){
        .post-type-properties .wp-list-table .column-mad4b_ref_offer{width:175px;min-width:140px}
        .post-type-properties .wp-list-table .column-mad4b_ops_next{width:205px;min-width:160px}
      }
   </style>';
 }
 public static function boot():void{
   add_action('admin_menu',[self::class,'submenu'],40);
   add_action('admin_menu',[self::class,'hideLegacyMenus'],999);
   add_filter('manage_properties_posts_columns',[self::class,'propertyListColumns'],99);
   add_action('manage_properties_posts_custom_column',[self::class,'renderPropertyListColumn'],10,2);
   add_action('restrict_manage_posts',[self::class,'propertyListFilter'],10,2);
   add_action('pre_get_posts',[self::class,'propertyListQuery'],50);
   add_action('admin_head-edit.php',[self::class,'propertyListStyles'],30);
   add_action('admin_post_mad4b_cruise_ops_export',[self::class,'export']);
   add_action('admin_post_mad4b_cruise_sheet_export',[self::class,'sheetExport']);
   add_action('add_meta_boxes_properties',[self::class,'boxes'],30);
   add_action('init',[self::class,'schedule'],85);
   add_action(self::EVENT,[self::class,'daily'],10,0);
 }
}
MAD4B_Cruise_Operations_Workspace_V1::boot();
}
