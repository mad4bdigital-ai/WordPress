<?php
/**
 * Plugin Name: MAD4B Optional Excursion Schedule Coordination V1
 * Description: Explain schedule-dependent optional activity requests without treating preview prices as bookings, plus admin source evidence.
 * Version: 1.1.0
 */
defined('ABSPATH')||exit;
if (class_exists('MAD4B_Optional_Excursion_Schedule_V1', false)) return;
final class MAD4B_Optional_Excursion_Schedule_V1 {
  private const META='_mad4b_optional_extras_schedule_v1';
  private const SOURCES='_mad4b_optional_sharm_reference_20261122';
  private const LANG=[
   'en'=>[
    'heading'=>'Schedule coordination required — request only',
    'custom_afternoon_variant_requires_quote'=>'The Nubian Village afternoon visit can be tailored to about 3 hours after Philae. This card describes the original full-day activity; the shorter itinerary, inclusions and final price must be confirmed before booking.',
    'alternate_transfer_branch_requires_dates'=>'Abu Simbel takes about 8–9 hours by road from Aswan. Same-day Sharm travel needs a confirmed connecting flight via Cairo; otherwise an extra night in Aswan and a revised Red Sea stay must be quoted. Flights and hotel changes are not included in the excursion price.',
    'cruise_departure_gate_requires_dates'=>'This Abu Simbel visit must return to Aswan before the actual cruise departure for Kom Ombo. If that is not possible, request an alternative sailing or an Aswan night extension. The ship cannot wait for the excursion.',
    'post_cruise_departure_gate_requires_dates'=>'Plan Abu Simbel after disembarkation in Aswan. This is a full-day visit: book onward travel late enough after the return, or request an additional Aswan night.',
   ],
   'es'=>[
    'heading'=>'Horario sujeto a coordinación — solo solicitud',
    'custom_afternoon_variant_requires_quote'=>'La visita al pueblo nubio puede adaptarse a unas 3 horas por la tarde, después de Philae. Esta ficha describe la excursión original de día completo. Hay que confirmar el recorrido reducido, las inclusiones y el precio final.',
    'alternate_transfer_branch_requires_dates'=>'Abu Simbel requiere unas 8–9 horas por carretera desde Asuán. El traslado a Sharm el mismo día necesita vuelos confirmados vía El Cairo; de lo contrario, se debe cotizar una noche adicional en Asuán y ajustar la estancia en el mar Rojo. Los vuelos y hoteles no están incluidos.',
    'cruise_departure_gate_requires_dates'=>'La excursión debe regresar a Asuán antes de la salida real del crucero hacia Kom Ombo. Si no es posible, se debe solicitar otra salida del barco o una noche adicional en Asuán.',
    'post_cruise_departure_gate_requires_dates'=>'Abu Simbel se organiza después del desembarque en Asuán. Se necesita una salida posterior a última hora del día o una noche adicional en Asuán.',
   ],
   'fr'=>[
    'heading'=>'Horaire à coordonner — demande uniquement',
    'custom_afternoon_variant_requires_quote'=>'Une visite du village nubien de 3 heures environ peut être envisagée après Philae. Cette fiche décrit le circuit complet. La version courte, les prestations et le prix doivent être confirmés.',
    'alternate_transfer_branch_requires_dates'=>'Abou Simbel demande environ 8 à 9 heures de route aller-retour depuis Assouan. Le transfert vers Charm le même jour exige des vols confirmés via Le Caire, sinon une nuit à Assouan et un séjour modifié doivent être chiffrés. Vols et hôtels non inclus.',
    'cruise_departure_gate_requires_dates'=>'Il faut revenir à Assouan avant le départ réel du bateau vers Kom Ombo. Sinon, demander un autre départ ou une nuit supplémentaire à Assouan.',
    'post_cruise_departure_gate_requires_dates'=>'Visite d’Abou Simbel après le débarquement à Assouan. Prévoir un départ tardif ou une nuit supplémentaire à Assouan.',
   ],
   'de'=>[
    'heading'=>'Zeitplan abzustimmen — nur Anfrage',
    'custom_afternoon_variant_requires_quote'=>'Ein etwa 3-stündiger Nachmittagsausflug ins nubische Dorf nach Philae ist möglich. Diese Karte beschreibt die ursprüngliche Ganztagestour. Kurzprogramm, Leistungen und Endpreis müssen bestätigt werden.',
    'alternate_transfer_branch_requires_dates'=>'Abu Simbel erfordert etwa 8–9 Stunden Hin- und Rückfahrt ab Assuan. Eine Weiterreise nach Scharm am selben Tag benötigt bestätigte Flüge über Kairo. Sonst sind eine zusätzliche Nacht in Assuan und der geänderte Badeaufenthalt neu zu kalkulieren. Flug und Hotel nicht enthalten.',
    'cruise_departure_gate_requires_dates'=>'Die Rückkehr aus Abu Simbel muss vor der tatsächlichen Abfahrt des Schiffes nach Kom Ombo liegen. Andernfalls sind eine andere Abfahrt oder eine Übernachtung in Assuan nötig.',
    'post_cruise_departure_gate_requires_dates'=>'Abu Simbel erst nach der Ausschiffung in Assuan planen. Weiterreise am späten Abend oder zusätzliche Übernachtung in Assuan erforderlich.',
   ],
   'it'=>[
    'heading'=>'Orario da coordinare — solo richiesta',
    'custom_afternoon_variant_requires_quote'=>'La visita al villaggio nubiano può essere adattata a circa 3 ore nel pomeriggio dopo Philae. Questa scheda descrive il tour originale di un giorno. Programma ridotto, servizi inclusi e prezzo finale devono essere confermati.',
    'alternate_transfer_branch_requires_dates'=>'Abu Simbel richiede circa 8–9 ore di viaggio su strada da Assuan. Il trasferimento a Sharm nello stesso giorno richiede voli confermati via Il Cairo. Altrimenti occorre preventivare una notte extra ad Assuan e modificare il soggiorno al Mar Rosso. Voli e hotel esclusi.',
    'cruise_departure_gate_requires_dates'=>'La visita deve rientrare ad Assuan prima della partenza effettiva della nave per Kom Ombo. In caso contrario serve una diversa partenza o una notte extra ad Assuan.',
    'post_cruise_departure_gate_requires_dates'=>'Programmare Abu Simbel dopo lo sbarco ad Assuan. Serve una partenza in tarda serata o una notte aggiuntiva ad Assuan.',
   ],
   'ar'=>[
    'heading'=>'تنسيق المواعيد مطلوب — طلب مبدئي فقط',
    'custom_afternoon_variant_requires_quote'=>'يمكن تنسيق زيارة مختصرة للقرية النوبية بعد معبد فيلة لمدة نحو 3 ساعات. البطاقة الحالية تصف الرحلة الأصلية الكاملة؛ يجب تأكيد برنامج الفترة القصيرة ومشتملاته وسعره النهائي قبل الحجز.',
    'alternate_transfer_branch_requires_dates'=>'تستغرق أبو سمبل قرابة 8–9 ساعات ذهابًا وعودة من أسوان. الانتقال إلى شرم في اليوم نفسه يحتاج رحلات ربط مؤكدة عبر القاهرة، أو ليلة إضافية بأسوان مع تعديل إقامة البحر الأحمر. الطيران والفندق ليسا ضمن سعر الإضافة.',
    'cruise_departure_gate_requires_dates'=>'يشترط الرجوع من أبو سمبل إلى أسوان قبل موعد إبحار الباخرة الفعلي إلى كوم أمبو. وإلا يلزم إبحار بديل أو تمديد الإقامة بأسوان؛ لا يمكن تأخير الباخرة.',
    'post_cruise_departure_gate_requires_dates'=>'تُنظم أبو سمبل بعد النزول من الباخرة في أسوان. تحتاج مغادرة مسائية مناسبة بعد العودة أو ليلة إقامة إضافية في أسوان.',
   ],
  ];
  public static function parentId():int {
    global $wp_the_query;
    if(!$wp_the_query instanceof WP_Query || !$wp_the_query->is_singular('tours-and-activities'))return 0;
    $id=(int)$wp_the_query->get_queried_object_id();
    return $id>0&&get_post_type($id)==='tours-and-activities'? $id:0;
  }
  public static function label(string $key):string{
    $lang=(string)apply_filters('wpml_current_language','en');
    if(!isset(self::LANG[$lang]))$lang='en';
    return self::LANG[$lang][$key]??self::LANG['en'][$key]??'';
  }
  public static function notice($output,$tag,$attr,$match):string{
    if($tag!=='extra_select_actions'||!is_string($output) || $output===''
       ||!preg_match('/data-extra-actions="([1-9][0-9]*)"/',$output,$m)
       ||str_contains($output,'data-mad4b-schedule-condition='))return (string)$output;
    $parent=self::parentId();$child=(int)$m[1];
    if(!$parent||!in_array($child,(array)get_post_meta($parent,'tour_optional_extras',true),true))return $output;
    $rules=get_post_meta($parent,self::META,true);
    $rule=is_array($rules)?($rules[$child]??null):null;
    if(!is_array($rule)||!empty($rule['reservation_confirmed'])
      ||!in_array($rule['status']??'',
        ['custom_afternoon_variant_requires_quote','alternate_transfer_branch_requires_dates',
         'cruise_departure_gate_requires_dates','post_cruise_departure_gate_requires_dates'],true))
        return $output;
    $code=(string)$rule['status'];
    $heading=self::label('heading');$message=self::label($code);
    if(!$message)return $output;
    // Native accessible disclosure: only the concise schedule warning remains
    // visible in a card. Detailed constraints are keyboard/touch expandable.
    // Inline base styling survives Wayfa's public CSS optimization path.
    return $output.'<details class="mad4b-extra-schedule-note" data-mad4b-schedule-condition="'
      .esc_attr($code).'" data-mad4b-schedule-parent="'.esc_attr((string)$parent).'"'
      .' style="margin:10px 0 6px;padding:9px 12px;border:1px solid #d7cfbf;border-inline-start:3px solid #ad8142;border-radius:6px;background:#fffdf8;color:#283d48;font-size:12px;line-height:1.55;max-width:100%">'
      .'<summary style="cursor:pointer;font-weight:600;color:#805b2b">'
      .esc_html($heading).'</summary>'
      .'<p style="margin:7px 0 0">'.esc_html($message).'</p></details>';
  }
  public static function css():void{
    if(!is_singular('tours-and-activities'))return;
    $id=get_queried_object_id();
    if(!$id||!get_post_meta($id,self::META,true))return;
    echo '<style id="mad4b-extra-schedule-notices-v1">'
     .'.mad4b-extra-schedule-note{margin:10px 0 6px;padding:10px 12px;border:1px solid #d7cfbf;border-inline-start:3px solid #ad8142;border-radius:6px;color:#283d48;background:#fffdf8;font-size:12px;line-height:1.6;max-width:100%;overflow-wrap:anywhere}'
     .'.mad4b-extra-schedule-note strong{display:block;margin-bottom:3px;font-size:12px;color:#805b2b}'
     .'@media (max-width:767px){.mad4b-extra-schedule-note{font-size:12px;padding:9px}}'
     .'</style>';
  }
  private static function adminLabel(string $en,string $ar):string{
    return str_starts_with((string)get_user_locale(),'ar')?$ar:$en;
  }
  public static function editorSection(int $parent,array $group):void{
    if(!current_user_can('edit_post',$parent))return;
    $rules=get_post_meta($parent,self::META,true);
    $rules=is_array($rules)?$rules:[];
    $linked=array_map('intval',(array)get_post_meta($parent,'tour_optional_extras',true));
    $relevant=[];
    foreach($rules as $child=>$row){
      $child=(int)$child;
      if(!$child || !in_array($child,$linked,true)||!is_array($row))continue;
      if(!empty($row['reservation_confirmed']) && !empty($row['supplier_cost_approved']))continue;
      $relevant[$child]=$row;
    }
    $drafts=[];
    if($parent===60629){
      $refs=get_post_meta($parent,self::SOURCES,true);
      if(is_array($refs)&&($refs['status']??'')==='inquiry_only_sources_not_supplier_contract'){
        $draftIds=get_posts(['post_type'=>'tours-and-activities','post_status'=>'draft',
          'posts_per_page'=>12,'fields'=>'ids','suppress_filters'=>true,
          'meta_query'=>[['key'=>'_mad4b_optional_sharm_supplier_qualification_v1','compare'=>'EXISTS']]]);
        foreach($draftIds as $id){
          $id=(int)$id;
          $meta=get_post_meta($id,'_mad4b_optional_sharm_supplier_qualification_v1',true);
          if(is_array($meta)&&(int)($meta['canonical_package']??0)===60629&&
             ($meta['status']??'')==='draft_supplier_cost_and_contract_pending')$drafts[]=$id;
        }
      }
    }
    if(!$relevant && !$drafts)return;
    $t=static fn(string $en,string $ar):string=>self::adminLabel($en,$ar);
    $tasks=count($relevant)+($drafts?1:0);
    echo '<section class="mad4b-extra-action-panel" aria-label="'.
        esc_attr($t('Required operational decisions','القرارات التشغيلية المطلوبة')).'">';
    echo '<h3>'.esc_html(sprintf(
      $t('%d decisions before booking confirmation','%d قرارات قبل تأكيد الحجز'),$tasks)).'</h3>';
    echo '<p class="mad4b-workbench-hint">'.esc_html($t(
      'The activity links are active for selection. These conditions still need a schedule or supplier decision. Use the original editor links below.',
      'الإضافات مرتبطة وتظهر للاختيار، لكن هذه الشروط تحتاج قرار توقيت أو مورد. استخدم روابط المحرر الأصلي أدناه.'
    )).'</p><div class="mad4b-extra-action-list">';
    $idx=0;
    foreach($relevant as $child=>$rule){
      $idx++;
      $code=(string)($rule['status']??'');
      $day=absint($rule['day']??0);
      $price=get_post_meta($child,'start_price',true);
      $currency=get_post_meta($child,'tour_base_currency',true);
      $tasksByCode=[
        'custom_afternoon_variant_requires_quote'=>[
          $t('Approve a shortened afternoon itinerary and its actual price',
             'اعتماد برنامج بعد الظهر المختصر وسعره الفعلي'),
          $t('The linked product is the full-day Nubian Village excursion. Agree a ~3-hour version after Philae, define inclusions, then obtain a supplier quotation. Do not treat the source preview price as the shortened version’s final price.',
             'الخدمة الحالية رحلة القرية النوبية الكاملة. حدد زيارة نحو 3 ساعات بعد فيلة ومشتملاتها، ثم احصل على تسعير المورد. سعر المعاينة ليس سعر النسخة المختصرة النهائي.'),
          $t('Tour operations + supplier contracting','تشغيل الرحلات + التعاقدات')
        ],
        'alternate_transfer_branch_requires_dates'=>[
          $t('Confirm Abu Simbel time and the Sharm transfer plan',
             'تأكيد موعد أبو سمبل وخطة الانتقال إلى شرم'),
          $t('A road excursion takes most of the day. Check the chosen travel date and a real connection via Cairo. If not feasible, quote an extra Aswan night and revised Red Sea nights, flights and transfers.',
             'زيارة أبو سمبل تستغرق معظم اليوم. راجع تاريخ السفر ورحلة ربط فعلية عبر القاهرة؛ وإن تعذر ذلك، سعّر ليلة أسوان الإضافية وتعديل ليالي البحر الأحمر والطيران والانتقالات.'),
          $t('Tour operations + flights + accommodation','تشغيل الرحلات + الطيران + الإقامة')
        ],
        'cruise_departure_gate_requires_dates'=>[
          $t('Confirm the ship sailing before offering Abu Simbel',
             'تأكيد إبحار الباخرة قبل عرض أبو سمبل'),
          $t('Verify the date-specific sailing to Kom Ombo and a safe return buffer from Abu Simbel. If the sailing is too early, quote a different sailing or an Aswan night instead.',
             'تحقق من موعد إبحار الباخرة إلى كوم أمبو في تاريخ الرحلة ومن هامش العودة من أبو سمبل. إذا كان الإبحار مبكرًا، اختر موعد باخرة آخر أو ليلة بأسوان.'),
          $t('Cruise operations + Aswan transfers','تشغيل البواخر + انتقالات أسوان')
        ],
        'post_cruise_departure_gate_requires_dates'=>[
          $t('Confirm the onward departure after disembarkation',
             'تأكيد موعد المغادرة بعد النزول من الباخرة'),
          $t('Abu Simbel follows disembarkation and needs a full day. Confirm late onward travel or quote an additional Aswan night; do not promise a morning onward departure.',
             'أبو سمبل بعد النزول من الباخرة وتحتاج يومًا كاملًا. أكد مغادرة متأخرة أو سعّر ليلة إضافية بأسوان، ولا تفترض إمكانية المغادرة صباحًا.'),
          $t('Cruise operations + onward transport','تشغيل البواخر + النقل اللاحق')
        ]
      ];
      $copy=$tasksByCode[$code]??[
        $t('Review this excursion’s schedule','مراجعة توقيت هذه الإضافة'),
        self::label($code),
        $t('Tour operations','تشغيل الرحلات')];
      $edit=current_user_can('edit_post',$child)?get_edit_post_link($child,'raw'):'';
      echo '<article class="mad4b-extra-action-card">';
      echo '<div class="mad4b-extra-action-title"><strong>'.
         esc_html($idx.'. '.get_the_title($child)).'</strong><span class="mad4b-extra-action-meta">'.
         esc_html($t('Day','اليوم')).' '.(int)$day.' · '.
         esc_html((string)$price.' '.$currency).'</span></div>';
      echo '<p class="mad4b-extra-action-primary">'.esc_html($copy[0]).'</p>';
      echo '<p class="mad4b-extra-action-copy">'.esc_html($copy[1]).'</p>';
      echo '<p class="mad4b-extra-action-owner">'.
        esc_html($t('Responsible: ','المسؤول: ').$copy[2]).'</p>';
      echo '<div class="mad4b-extra-action-buttons">';
      if($edit)
        echo '<a class="button button-secondary" href="'.esc_url($edit).'">'.
           esc_html($t('Open activity editor','تحرير الخدمة')).'</a>';
      echo '<details><summary style="cursor:pointer;color:#2271b1">'.
           esc_html($t('Technical scheduling rule','الشرط التشغيلي التفصيلي')).'</summary><p>'.
           esc_html((string)($rule['policy']??'')).'</p></details>';
      echo '</div></article>';
    }
    if($drafts){
      $idx++;
      echo '<article class="mad4b-extra-action-card">';
      echo '<div class="mad4b-extra-action-title"><strong>'.
         esc_html($idx.'. '.$t('Qualify local Sharm El Sheikh suppliers','تأهيل موردي شرم الشيخ المحليين')).
         '</strong><span class="mad4b-extra-action-meta">'.
         count($drafts).' '.esc_html($t('unpublished drafts','مسودات غير منشورة')).'</span></div>';
      echo '<p class="mad4b-extra-action-primary">'.esc_html($t(
        'Obtain supplier net costs, operating terms and approved sell prices',
        'استكمال تكاليف الموردين وشروط التشغيل وأسعار البيع المعتمدة')).'</p>';
      echo '<p class="mad4b-extra-action-copy">'.esc_html($t(
        'These are separate Sharm-based candidates, not Hurghada transfers. They remain private drafts until a verified operator, pickup, availability, insurance, inclusions and prices are recorded.',
        'دي خدمات تنطلق من شرم نفسها، مش نقل لخدمات الغردقة. تظل مسودات لحين إثبات المشغل ونقطة الانطلاق والتوافر والتأمين والمشتملات والأسعار.'
      )).'</p>';
      echo '<p class="mad4b-extra-action-owner">'.esc_html($t(
         'Responsible: Sharm supplier contracting + pricing',
         'المسؤول: تعاقدات موردي شرم + التسعير')).'</p>';
      echo '<div class="mad4b-extra-action-buttons">';
      foreach($drafts as $id){
        if(!current_user_can('edit_post',$id))continue;
        echo '<a class="button button-secondary" href="'.
          esc_url(get_edit_post_link($id,'raw')).'">'.
          esc_html(get_the_title($id)).'</a>';
      }
      echo '</div></article>';
    }
    echo '</div>';
    echo '<p class="mad4b-extra-task-footer">'.esc_html($t(
      'A link or a displayed price is not an approval. Update service and itinerary records, then recheck unresolved MAD4B alerts.',
      'وجود رابط أو سعر ظاهر لا يعني الاعتماد. حدّث سجل الخدمة والبرنامج، ثم راجع تنبيهات MAD4B المفتوحة.'
    )).' ';
    echo '<a href="'.esc_url(admin_url('admin.php?page=mad4b-content-readiness-alerts')).'">'.
      esc_html($t('Open MAD4B alerts','فتح تنبيهات MAD4B')).'</a></p>';
    echo '</section>';
  }
  private static function issueRow(int $parent,string $code,string $level,string $label,array $evidence):array{
    $id=hash('sha256',get_current_blog_id().'|tours-and-activities|'.$parent.'|'.$code);
    return [
      'id'=>$id,'post_type'=>'tours-and-activities','object_id'=>$parent,
      'code'=>$code,'severity'=>$level,'label'=>mb_substr($label,0,240),
      'source'=>'mad4b-optional-excursion-schedule',
      'source_evidence'=>$evidence+['contract'=>'mad4b.optional-excursion-native-readiness.v1',
        'checkout_authorized'=>false,'retail_price_approved'=>false]
    ];
  }
  public static function nativeIssues():array{
    $issues=[];
    foreach([60629,57562,60433] as $parent){
      if(get_post_type($parent)!=='tours-and-activities'||get_post_status($parent)!=='publish')continue;
      $rules=get_post_meta($parent,self::META,true);
      if(!is_array($rules)||count($rules)<1||count($rules)>10)continue;
      $active=(array)get_post_meta($parent,'tour_optional_extras',true);
      foreach($rules as $child=>$rule){
        $child=absint($child);
        if(!$child||!is_array($rule)||!in_array($child,array_map('intval',$active),true))continue;
        if(!empty($rule['reservation_confirmed'])||!empty($rule['supplier_cost_approved']))continue;
        $code='optional_schedule_'.$child;
        $status=(string)($rule['status']??'');
        if(!in_array($status,[
          'custom_afternoon_variant_requires_quote','alternate_transfer_branch_requires_dates',
          'cruise_departure_gate_requires_dates','post_cruise_departure_gate_requires_dates'],true))continue;
        $label='Optional excursion: '.wp_strip_all_tags(get_the_title($child)).' (day '.absint($rule['day']??0).
          ') — schedule or supplier terms not yet confirmed.';
        $evidence=[
          'owner_group'=>in_array($status,['custom_afternoon_variant_requires_quote','alternate_transfer_branch_requires_dates'],true)
            ?'Tour Operations and Supplier Contracting':'Cruise Operations',
          'condition'=>$status,'extra_id'=>$child,'day'=>absint($rule['day']??0),
          'source_sha256'=>hash('sha256',wp_json_encode([$parent,$child,$rule],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))
        ];
        $issue=self::issueRow($parent,$code,'high',$label,$evidence);
        $issues[$issue['id']]=$issue;
      }
      if($parent===60629){
        $sharm=get_post_meta($parent,self::SOURCES,true);
        if(is_array($sharm)&&($sharm['status']??'')==='inquiry_only_sources_not_supplier_contract'){
          $draftIds=get_posts(['post_type'=>'tours-and-activities','post_status'=>'draft',
            'posts_per_page'=>10,'fields'=>'ids','suppress_filters'=>true,
            'meta_query'=>[['key'=>'_mad4b_optional_sharm_supplier_qualification_v1','compare'=>'EXISTS']]]);
          $pending=0;foreach($draftIds as $id){
            $meta=get_post_meta((int)$id,'_mad4b_optional_sharm_supplier_qualification_v1',true);
            if(is_array($meta)&&($meta['canonical_package']??null)===60629
               && ($meta['status']??'')==='draft_supplier_cost_and_contract_pending')$pending++;
          }
          if($pending){
            $evidence=['owner_group'=>'Sharm Local Supplier Contracting',
              'condition'=>'sharm_supplier_contract_pending','extra_id'=>0,'day'=>9,
              'source_sha256'=>hash('sha256',wp_json_encode([$parent,$sharm,$pending],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))];
            $issue=self::issueRow($parent,'optional_sharm_supplier_pending','medium',
              'Sharm El Sheikh optional activities: '.$pending.' drafts await supplier cost and operating terms.',$evidence);
            $issues[$issue['id']]=$issue;
          }
        }
      }
    }
    return array_values($issues);
  }
  public static function appendNativeIssues($rows,$cfg=null){
    if(!is_array($rows))return $rows;
    return array_merge($rows,self::nativeIssues());
  }
  public static function acceptsIssue(array $row):bool{
    if(($row['source']??'')!=='mad4b-optional-excursion-schedule')return false;
    if(($row['source_evidence']['contract']??'')!=='mad4b.optional-excursion-native-readiness.v1')return false;
    foreach(self::nativeIssues() as $issued){
      if(($row['id']??'')!==$issued['id'])continue;
      foreach(['id','post_type','object_id','code','severity','label','source'] as $key)
        if(($row[$key]??null)!==$issued[$key])return false;
      return ($row['source_evidence']??[])===$issued['source_evidence'];
    }
    return false;
  }
  // Old tool URL remains a redirect, not an additional dashboard.
  public static function redirectOldMenu():void{
    if(!is_admin() || (string)($_GET['page']??'')!=='mad4b-optional-excursion-schedules'
      || !current_user_can('manage_options'))return;
    wp_safe_redirect(admin_url('admin.php?page=mad4b-content-readiness-alerts'),301);
    exit;
  }
}
add_filter('do_shortcode_tag',['MAD4B_Optional_Excursion_Schedule_V1','notice'],150,4);
add_action('wp_head',['MAD4B_Optional_Excursion_Schedule_V1','css'],90);
add_action('mad4b/tour_optional_authoring/extras_after_list',
    ['MAD4B_Optional_Excursion_Schedule_V1','editorSection'],20,2);
add_filter('mad4b/content_readiness/external_issues',
    ['MAD4B_Optional_Excursion_Schedule_V1','appendNativeIssues'],48,2);
add_action('admin_init',['MAD4B_Optional_Excursion_Schedule_V1','redirectOldMenu'],9);
