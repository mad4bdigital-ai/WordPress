<?php
/**
 * Plugin Name: MAD4B Governed Guide Day Policy
 * Description: Canonical WPML itinerary guide policy; conservative automatic cost-day coverage, audit and translated JetEngine draft parity.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Guide_Governed_Policy_V1 {
    const POLICY='mad4b.guide-day-governed.v1';
    const AUTO='_mad4b_guide_auto_generated_drafts_v1';
    const AUDIT='_mad4b_guide_policy_audit_v1';
    const HOOK='mad4b_guide_policy_reconcile_source_v1';
    private static bool $busy=false;
    public static function allowed(int $id): bool {
        return get_post_type($id)==='tours-and-activities' &&
            get_post_status($id)==='publish' &&
            get_post_meta($id,'tour_mode',true)==='tour' &&
            class_exists('MAD4B_Guide_Service_Composition_V1',false) &&
            MAD4B_Guide_Service_Composition_V1::canonical($id,'tours-and-activities')===$id;
    }
    public static function plain($v): string {
        $s=html_entity_decode(wp_strip_all_tags(is_scalar($v)?(string)$v:''),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $s=preg_replace('/[\x{00A0}\x{202F}\s]+/u',' ',$s);
        return is_string($s)?trim($s):'';
    }
    private static function infer(array $row,int $i,int $count): array {
        if ($i===0 || $i===$count-1)
            return ['none','boundary_arrival_departure_policy','high'];
        $title=self::plain($row['title']??'');
        $desc=self::plain($row['description']??'');
        $txt=$title.' '.$desc;
        $negative='~\b(?:no\s+(?:tour\s+)?guide\s+(?:is\s+)?(?:required|provided|included)|without\s+(?:a\s+)?guide|self[- ]guided|unguided)\b~iu';
        $guided='~\b(?:full[- ]day\s+(?:private\s+)?guided|guided\s+(?:full[- ]day|tour|visit)|licensed\s+(?:tour\s+)?guide|egyptologist\s+guide)\b~iu';
        $sights='~\b(?:visit(?:s|ing)?|sightseeing|excursions?|temples?|museums?|pyramids?|sphinx|citadel|monastery|tombs?|monuments?|valley\s+of\s+the\s+kings|west\s+bank|east\s+bank|karnak|kom[ -]ombo|edfu|philae|abu[ -]simbel|saqqara|memphis|petra|madaba|mount\s+nebo|louvre|giza|high\s+dam|grand\s+egyptian\s+museum|GEM|hegra|mada.{0,5}in\\s+salih|archaeological\\s+site|(?:city|day)\s+tours?|tours\b|old\s+cairo)\b~iu';
        $free='~\b(?:free\s+day|at\s+leisure|leisure\s+day|rest\s+day|relax(?:ation)?|hotel\s+free\s+time)\b~iu';
        $optional='~\b(?:optional|optioanl|on\s+request|subject\s+to\s+optional)\b~iu';
        $transfer='~\b(?:arrival|arrive|depart(?:ure)?|airport|fly|flight|transfer|return\s+to|check[- ]in|embark|disembark|board\s+(?:the\s+)?(?:cruise|flight))\b~iu';
        if (preg_match($negative,$txt) && preg_match($guided,$txt))
            return ['unknown','conflicting_explicit_guide_text','conflict'];
        if (preg_match($negative,$txt))
            return ['none','explicit_unguided','high'];
        if (preg_match($free,$title) && !preg_match($sights,$title))
            return ['none','leisure_without_sightseeing','high'];
        // Safari vehicles and activity crews do not constitute a separate cultural guide.
        // Activity and transport costs remain independent of guide-day cost.
        if (preg_match('~\\b(?:desert|dune)\\b.{0,30}\\b(?:safari|dinner)\\b~iu',$title)
            && !preg_match('~\\b(?:licensed\\s+(?:tour\\s+)?guide|egyptologist\\s+guide|private\\s+tour\\s+guide)\\b~iu',$txt))
            return ['none','desert_safari_activity_not_separate_guide','high'];
        $hasSight=(bool)preg_match($sights,$title);
        $descVisit=(bool)preg_match('~\b(?:visit(?:s|ing)?|explor(?:e|ing)|tour|discover|sightseeing)\b.{0,115}\b(?:temples?|museums?|pyramids?|sphinx|tomb|citadel|monument|palace|petra|louvre|old\s+cairo|karnak|philae)\b~iu',$desc);
        // Some old English source programs describe Abu Simbel as mandatory in
        // the narrative while their included service notes say OPTIONAL.
        // Supplier inclusion cannot be inferred from that contradiction.
        if (preg_match('~\\babu[ -]simbel\\b~iu',$title)
            && preg_match('~\\boptional\\s+activity\\b~iu',$desc)
            && !preg_match('~\\b(?:kom[ -]ombo|philae|edfu|karnak|luxor\\s+temple)\\b~iu',$title))
            return ['optional','abu_simbel_optional_per_source_notes','high'];
        $onlyOptional=(bool)preg_match($optional,$title);
        if ($onlyOptional) {
            if (preg_match('~\bkom\s+ombo\b~iu',$title) &&
                preg_match('~\blater\b.{0,125}\bvisit\b.{0,65}\btemple\b~iu',$desc))
                return ['full_day','mandatory_kom_ombo_after_optional_excursion','high'];
            // An optional excursion does not become a mandatory full-day cost.
            // If text also names independent mandatory visits, request review.
            if (preg_match('~\boptional\b.{0,90}(?:&|and|plus).{0,90}\b(?:temple|museum|visit|sightseeing)\b~iu',$title))
                return ['unknown','mixed_optional_and_mandatory_visits','review'];
            return ['optional','optional_visit_not_in_base','high'];
        }
        // Named mandatory sites take priority over optional add-ons in the narrative.
        // Optional extras do not remove the guide required for the included main visit.
        if (preg_match('~\b(?:private|licensed|egyptologist)\s+(?:tour\s+)?guide\b~iu',$desc) &&
            preg_match($sights,$desc))
            return ['full_day','explicit_guide_and_named_sites_in_description','high'];
        if (preg_match($guided,$txt) && ($hasSight||$descVisit))
            return ['full_day','explicit_guided_visits','high'];
        if ($hasSight) return ['full_day','named_sightseeing_in_day_title','high'];
        if ($descVisit || preg_match('~\\b(?:visit|explore)\\b.{0,160}\\b(?:hegra|archaeological\\s+site|mada.{0,5}in\\s+salih)\\b~iu',$desc))
            return ['full_day','described_sightseeing_visit','medium'];
        if (preg_match($transfer,$title)) return ['none','travel_or_transfer_without_visit','medium'];
        if ($title!=='' && !preg_match($sights,$txt))
            return ['none','no_visit_in_day_program','medium'];
        return ['unknown','visit_scope_requires_review','review'];
    }
    private static function rows(array $source): array {
        return (array)get_post_meta((int)$source['source_id'],'itinerary_item',true);
    }
    public static function plan(int $id): array|WP_Error {
        if (!self::allowed($id)) return new WP_Error('guide_policy_ineligible');
        $core='MAD4B_Guide_Service_Composition_V1';
        $source=$core::source($id);
        if (is_wp_error($source)) return $source;
        if ($source['source_kind']!=='post' || $source['day_unit_basis']!=='explicit_day_labels' ||
            count($source['days'])<3 || count($source['days'])>45)
            return new WP_Error('guide_policy_requires_structured_multiday_package');
        $raw=self::rows($source);
        $keys=array_keys($source['days']);
        $existing=get_post_meta($id,$core::META,true);
        $existing=is_array($existing)?$existing:[];
        $sameHash=($existing['source_hash']??'')===$source['source_hash'];
        $oldStates=is_array($existing['statuses']??null)?$existing['statuses']:[];
        $oldAuto=is_array($existing['policy_auto_keys']??null)?$existing['policy_auto_keys']:[];
        // A stale human decision is not silently republished on changed content.
        if (!$sameHash && array_filter($oldStates,static fn($v)=>$v!=='unknown') &&
            !in_array(($existing['review_method']??''),[self::POLICY],true))
            return new WP_Error('guide_policy_stale_manual_review_requires_revalidation');
        $oldDraftAuto=get_post_meta($id,self::AUTO,true);
        $oldDraftAuto=is_array($oldDraftAuto)?$oldDraftAuto:[];
        $states=[];$proof=[];$exceptions=[];$autoKeys=[];$manual=0;
        $n=count($keys);
        foreach($keys as $i=>$key) {
            $candidate=self::infer((array)($raw[$key]??[]),$i,$n);
            [$suggested,$reason,$confidence]=$candidate;
            $approved=$sameHash?($oldStates[$key]??'unknown'):'unknown';
            $savedManual=$approved!=='unknown' && !isset($oldAuto[$key]);
            $draft=$raw[$key]['mad4b_guide_service_draft']??'unknown';
            if(!is_string($draft)||!in_array($draft,$core::STATES,true)) $draft='unknown';
            $draftManual=$draft!=='unknown' && (!isset($oldDraftAuto[$key]) || $oldDraftAuto[$key]!==$draft);
            $state=$suggested;$owner='policy';
            if ($savedManual) {$state=$approved;$owner='approved_manual';$manual++;}
            elseif ($draftManual) {$state=$draft;$owner='jetengine_manual';$manual++;}
            if (($i===0||$i===$n-1) && $state!=='none') {
                $exceptions[$key]='manual_boundary_conflict';
                // Policy forbids automatic charge on arrival/departure days.
                $state='unknown';$owner='boundary_conflict_requires_review';
            } elseif ($owner!=='policy' && $suggested!==$state) {
                $exceptions[$key]='manual_override_'.$reason;
            }
            if ($owner==='policy' && $state!=='unknown') $autoKeys[$key]=$state;
            $states[$key]=$state;
            $proof[$key]=['status'=>$state,'origin'=>$owner,'policy_suggestion'=>$suggested,
                'reason'=>$reason,'confidence'=>$confidence,
                'source_title'=>mb_substr(self::plain($raw[$key]['title']??''),0,170)];
        }
        return [
            'contract'=>self::POLICY,'tour_id'=>$id,'source_hash'=>$source['source_hash'],
            'source'=>$source,'states'=>$states,'proof'=>$proof,'auto_keys'=>$autoKeys,
            'manual_decisions'=>$manual,'exceptions'=>$exceptions,
            'unknown_days'=>count(array_filter($states,static fn($s)=>$s==='unknown')),
            'revision'=>(int)($existing['revision']??0),
            'prior_hash'=>hash('sha256',wp_json_encode($existing)),
            'language_basis'=>'canonical_en','estimated_cost_only'=>true,
            'retail_price_changed'=>false,'checkout_ready'=>false
        ];
    }
    private static function family(int $id): array {
        global $wpdb;
        $t=$wpdb->prefix.'icl_translations';
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))!==$t) return [['id'=>$id,'lang'=>'en']];
        $r=$wpdb->get_results($wpdb->prepare(
            "SELECT b.element_id AS id,b.language_code AS lang
               FROM $t a JOIN $t b ON a.trid=b.trid AND a.element_type=b.element_type
              WHERE a.element_id=%d AND a.element_type=%s ORDER BY b.language_code",
            $id,'post_tours-and-activities'),ARRAY_A);
        return $r?:[['id'=>$id,'lang'=>'en']];
    }
    private static function sync(array $plan): array {
        $results=[];$sourceKeys=array_keys($plan['states']);$count=count($sourceKeys);
        foreach(self::family((int)$plan['tour_id']) as $translation) {
            $id=(int)$translation['id'];$lang=(string)$translation['lang'];
            if (get_post_status($id)!=='publish') {$results[$lang]='not_published';continue;}
            $rows=get_post_meta($id,'itinerary_item',true);
            if (!is_array($rows)||count($rows)!==$count||
                array_keys($rows)!==$sourceKeys) {
                $results[$lang]='itinerary_structure_mismatch';continue;
            }
            $old=get_post_meta($id,self::AUTO,true);
            $old=is_array($old)?$old:[];
            $new=[];$changed=false;$conflicts=[];
            foreach($sourceKeys as $key) {
                if (!is_array($rows[$key])) {$conflicts[]=$key;continue;}
                $want=$plan['states'][$key];
                if ($want==='unknown') continue;
                $cur=$rows[$key]['mad4b_guide_service_draft']??'unknown';
                // Never overwrite a distinct manual selection in any language.
                if (in_array($cur,['none','full_day','half_day','optional'],true) &&
                    (!isset($old[$key]) || $old[$key]!==$cur) && $cur!==$want) {
                    $conflicts[]=$key;continue;
                }
                if ($cur!==$want) {$rows[$key]['mad4b_guide_service_draft']=$want;$changed=true;}
                // WPML localized rows inherit canonical decisions, including
                // explicit manual decisions on the canonical English tour.
                // Record their provenance so future canonical changes propagate
                // without treating the prior synchronization as a local override.
                // A genuinely divergent local choice was rejected above.
                if ($id!==(int)$plan['tour_id']) {
                    if ($cur===$want || $cur==='unknown' ||
                        (isset($old[$key]) && $old[$key]===$cur)) $new[$key]=$want;
                } elseif (isset($plan['auto_keys'][$key]) &&
                    !(in_array($cur,['none','full_day','half_day','optional'],true) &&
                    !isset($old[$key]))) $new[$key]=$want;
            }
            if ($changed && update_post_meta($id,'itinerary_item',$rows)===false)
                {$results[$lang]='meta_write_failed';continue;}
            if ($changed || $old!==$new) update_post_meta($id,self::AUTO,$new);
            $verify=get_post_meta($id,'itinerary_item',true);
            foreach($sourceKeys as $key) {
                if(!in_array($key,$conflicts,true) &&
                    $plan['states'][$key]!=='unknown' &&
                    ($verify[$key]['mad4b_guide_service_draft']??'unknown')!==$plan['states'][$key])
                    $conflicts[]=$key;
            }
            $results[$lang]=['updated'=>$changed,'manual_conflicts'=>$conflicts,
                'covered_days'=>$count-count($conflicts)];
        }
        return $results;
    }
    public static function reconcile(int $id,bool $dryRun=false): array|WP_Error {
        if (self::$busy) return new WP_Error('guide_policy_reentrancy');
        $plan=self::plan($id);
        if (is_wp_error($plan)||$dryRun) return $plan;
        $core='MAD4B_Guide_Service_Composition_V1';
        $lock='mad4b_guide_policy_lock_'.$id;
        $stamp=(int)get_option($lock,0);
        if ($stamp && time()-$stamp>120) delete_option($lock);
        if(!add_option($lock,time(),'',false)) return new WP_Error('guide_policy_locked');
        self::$busy=true;
        try {
            $fresh=self::plan($id);
            if(is_wp_error($fresh)) return $fresh;
            if($fresh['source_hash']!==$plan['source_hash'] ||
               $fresh['prior_hash']!==$plan['prior_hash'])
                return new WP_Error('guide_policy_changed_during_application');
            $old=get_post_meta($id,$core::META,true);
            $old=is_array($old)?$old:[];
            $same=($old['source_hash']??'')===$plan['source_hash'] &&
                ($old['statuses']??[])===$plan['states'];
            $record=$old;
            if (!$same || ($old['policy_auto_keys']??[])!==$plan['auto_keys']) {
                $record=[
                    'schema'=>1,'source_hash'=>$plan['source_hash'],
                    'statuses'=>$plan['states'],
                    'half_day_factor'=>$old['half_day_factor']??null,
                    'revision'=>(int)($old['revision']??0)+1,
                    'reviewed_by'=>0,'reviewed_at'=>gmdate('c'),
                    'status'=>$plan['unknown_days']?'policy_partial_review':'policy_derived',
                    'review_method'=>self::POLICY,'approval_channel'=>'governed_auto',
                    'policy_auto_keys'=>$plan['auto_keys'],
                    'policy_manual_count'=>$plan['manual_decisions'],
                    'policy_exceptions'=>$plan['exceptions'],
                    'policy_evidence'=>$plan['proof'],
                    'prior_review_hash'=>$plan['prior_hash'],
                    'source_classification_contract'=>self::POLICY,
                    'not_price_authority'=>true,'checkout_ready'=>false,
                ];
                if (update_post_meta($id,$core::META,$record)===false)
                    return new WP_Error('guide_policy_receipt_write_failed');
                $read=$core::saved($plan['source']);
                if (is_wp_error($read)||($read['statuses']??[])!==$plan['states'])
                    return new WP_Error('guide_policy_receipt_readback_failed');
                add_post_meta($id,self::AUDIT,[
                    'policy'=>self::POLICY,'at'=>gmdate('c'),
                    'source_hash'=>$plan['source_hash'],'revision'=>$record['revision'],
                    'prior_hash'=>$plan['prior_hash'],'exceptions'=>$plan['exceptions'],
                    'unknown_days'=>$plan['unknown_days'],'approval_channel'=>'automated_rule',
                ]);
            }
            $languages=self::sync($plan);
            return ['tour_id'=>$id,'result'=>$same?'unchanged':'policy_applied',
                'revision'=>(int)($record['revision']??0),'states'=>$plan['states'],
                'manual_decisions'=>$plan['manual_decisions'],'unknown_days'=>$plan['unknown_days'],
                'exceptions'=>$plan['exceptions'],'languages'=>$languages,
                'retail_price_changed'=>false,'checkout_ready'=>false];
        } finally {
            self::$busy=false;delete_option($lock);
        }
    }
    public static function inventory(): array {
        $posts=get_posts(['post_type'=>'tours-and-activities','post_status'=>'publish',
            'fields'=>'ids','numberposts'=>-1,'suppress_filters'=>true]);
        $out=[];$seen=[];
        foreach($posts as $id) {
            $id=MAD4B_Guide_Service_Composition_V1::canonical((int)$id,'tours-and-activities');
            if(isset($seen[$id]))continue;$seen[$id]=true;
            if(!self::allowed($id))continue;
            $p=self::plan($id);
            if(!is_wp_error($p))$out[$id]=$p;
        }
        return $out;
    }
    public static function metadataChange($metaId,$id,$key,$value): void {
        if(self::$busy || !in_array($key,['itinerary_item','includes','tour_mode'],true))return;
        $canonical=class_exists('MAD4B_Guide_Service_Composition_V1',false)
            ?MAD4B_Guide_Service_Composition_V1::canonical((int)$id,'tours-and-activities'):(int)$id;
        if(!self::allowed($canonical))return;
        if(!wp_next_scheduled(self::HOOK,[$canonical]))
            wp_schedule_single_event(time()+45,self::HOOK,[$canonical]);
    }
    public static function onSave(int $id): void {
        if(self::$busy || wp_is_post_revision($id) || !self::allowed($id))return;
        if(!wp_next_scheduled(self::HOOK,[$id]))
            wp_schedule_single_event(time()+45,self::HOOK,[$id]);
    }
    public static function scheduled(int $id): void {
        self::reconcile($id,false);
    }

    public static function labels(): array {
        $lang=substr(get_user_locale(),0,2);
        $all=[
            'en'=>[
                'title'=>'Guide Day Policy','intro'=>'First and last day: no guide. Inner days with included visits: full guide day. Optional excursions are excluded from the base. Manual choices take priority and conflicts need review.',
                'note'=>'One canonical source per WPML family. Translated day controls synchronize only when day structures match. No changes to retail prices, booking or checkout.',
                'tour'=>'Tour','days'=>'Days','unresolved'=>'Unresolved','manual'=>'Manual decisions','exceptions'=>'Exceptions',
                'field'=>'Guide Service — draft for review','description'=>'Internal guidance draft. The governed day policy records cost coverage separately; it does not change selling prices.',
                'options'=>['unknown'=>'Not reviewed','full_day'=>'Full guided day','half_day'=>'Half guided day','none'=>'No guide','optional'=>'Optional guide'],
            ],
            'ar'=>[
                'title'=>'سياسة أيام الإرشاد','intro'=>'اليوم الأول والأخير بدون مرشد. الأيام الداخلية التي تتضمن زيارات مشمولة تُحتسب يوم إرشاد كامل. الزيارات الاختيارية خارج التكلفة الأساسية. القرارات اليدوية لها الأولوية والتعارضات تتطلب مراجعة.',
                'note'=>'قرار موحّد لكل عائلة ترجمات WPML، مع مزامنة الحقول عندما تتطابق بنية الأيام. لا تغيير في أسعار البيع أو الحجز أو الدفع.',
                'tour'=>'الباقة','days'=>'الأيام','unresolved'=>'تحتاج مراجعة','manual'=>'قرارات يدوية','exceptions'=>'استثناءات',
                'field'=>'خدمة الإرشاد — اقتراح للمراجعة','description'=>'اقتراح داخلي لأيام الإرشاد. لا يغيّر سعر البيع أو حالة الحجز.',
                'options'=>['unknown'=>'غير مراجع','full_day'=>'يوم إرشاد كامل','half_day'=>'نصف يوم إرشاد','none'=>'بدون مرشد','optional'=>'مرشد اختياري'],
            ],
            'es'=>[
                'title'=>'Política de días con guía','intro'=>'Primer y último día sin guía. Los días intermedios con visitas incluidas cuentan como día completo. Las excursiones opcionales quedan fuera del coste base. Las decisiones manuales tienen prioridad y los conflictos requieren revisión.',
                'note'=>'Una fuente canónica por familia WPML. La sincronización exige la misma estructura de días. No modifica precios de venta ni reservas.',
                'tour'=>'Paquete','days'=>'Días','unresolved'=>'Pendientes','manual'=>'Decisiones manuales','exceptions'=>'Excepciones',
                'field'=>'Servicio de guía — propuesta para revisión','description'=>'Propuesta interna. La política registra los días con guía sin modificar precios de venta ni reservas.',
                'options'=>['unknown'=>'Sin revisar','full_day'=>'Día completo con guía','half_day'=>'Medio día con guía','none'=>'Sin guía','optional'=>'Guía opcional'],
            ],
            'fr'=>[
                'title'=>'Politique des journées guidées','intro'=>'Premier et dernier jour sans guide. Les visites incluses les jours intermédiaires comptent pour une journée complète. Les excursions facultatives sont exclues du coût de base. Les choix manuels prévalent.',
                'note'=>'Une source canonique par famille WPML. Synchronisation si les journées correspondent. Aucun changement aux prix de vente ni aux réservations.',
                'tour'=>'Forfait','days'=>'Jours','unresolved'=>'À vérifier','manual'=>'Choix manuels','exceptions'=>'Exceptions',
                'field'=>'Service de guide — proposition à vérifier','description'=>'Proposition interne. Le calcul des jours guidés ne modifie pas les prix de vente.',
                'options'=>['unknown'=>'Non vérifié','full_day'=>'Journée guidée complète','half_day'=>'Demi-journée guidée','none'=>'Sans guide','optional'=>'Guide facultatif'],
            ],
            'de'=>[
                'title'=>'Regeln für geführte Tage','intro'=>'Am ersten und letzten Tag kein Reiseleiter. Enthaltene Besichtigungen an Zwischentagen zählen als ganzer Führungstag. Optionale Ausflüge sind nicht in den Grundkosten enthalten. Manuelle Entscheidungen haben Vorrang.',
                'note'=>'Eine kanonische Quelle pro WPML-Übersetzungsfamilie. Synchronisierung nur bei übereinstimmender Tagesstruktur. Keine Änderungen an Verkaufspreisen oder Buchungen.',
                'tour'=>'Reisepaket','days'=>'Tage','unresolved'=>'Zu prüfen','manual'=>'Manuelle Entscheidungen','exceptions'=>'Ausnahmen',
                'field'=>'Reiseleitung — Vorschlag zur Prüfung','description'=>'Interner Vorschlag; keine Änderung von Verkaufspreisen oder Buchungen.',
                'options'=>['unknown'=>'Nicht geprüft','full_day'=>'Ganztägige Führung','half_day'=>'Halbtägige Führung','none'=>'Ohne Reiseleiter','optional'=>'Reiseleiter optional'],
            ],
            'it'=>[
                'title'=>'Politica delle giornate guidate','intro'=>'Primo e ultimo giorno senza guida. Le visite incluse nei giorni intermedi valgono come una giornata intera con guida. Le escursioni facoltative non rientrano nel costo base. Le scelte manuali hanno priorità.',
                'note'=>'Un’unica fonte canonica per famiglia WPML; sincronizzazione solo quando le giornate coincidono. Nessuna modifica ai prezzi di vendita o alle prenotazioni.',
                'tour'=>'Pacchetto','days'=>'Giorni','unresolved'=>'Da verificare','manual'=>'Scelte manuali','exceptions'=>'Eccezioni',
                'field'=>'Servizio guida — proposta da verificare','description'=>'Proposta interna; non modifica prezzi di vendita né prenotazioni.',
                'options'=>['unknown'=>'Da verificare','full_day'=>'Intera giornata con guida','half_day'=>'Mezza giornata con guida','none'=>'Senza guida','optional'=>'Guida facoltativa'],
            ],
        ];
        return $all[$lang]??$all['en'];
    }
    public static function localizeFields($fields,$manager=null) {
        if(!is_array($fields))return $fields;
        $l=self::labels();
        foreach($fields as &$outer){
            if(!is_array($outer)||!in_array($outer['name']??'', ['itinerary_item','program_itinerary'],true)||
                !is_array($outer['repeater-fields']??null))continue;
            foreach($outer['repeater-fields'] as &$inner){
                if(!is_array($inner)||($inner['name']??'')!=='mad4b_guide_service_draft')continue;
                $inner['title']=$l['field'];
                $inner['description']=$l['description'];
                if(is_array($inner['options']??null)){
                    foreach($inner['options'] as &$option){
                        if(is_array($option)&&isset($l['options'][$option['key']??'']))
                            $option['value']=$l['options'][$option['key']];
                    }
                    unset($option);
                }
            }
            unset($inner);
        }
        unset($outer);
        return $fields;
    }
    public static function admin(): void {
        if(!current_user_can('manage_woocommerce'))return;
        add_management_page('Guide Day Policy','Guide Day Policy','manage_woocommerce',
            'mad4b-guide-policy',[__CLASS__,'page']);
    }
    public static function page(): void {
        if(!current_user_can('manage_woocommerce'))wp_die('Access denied');
        $l=self::labels();
        echo '<div class="wrap"><h1>'.esc_html($l['title']).'</h1>';
        echo '<p>'.esc_html($l['intro']).'</p>';
        echo '<p>'.esc_html($l['note']).'</p>';
        echo '<p><code>'.esc_html(self::POLICY).'</code></p>';
        echo '<table class="widefat striped"><thead><tr><th>'.esc_html($l['tour']).'</th><th>'.esc_html($l['days']).'</th><th>'.esc_html($l['unresolved']).'</th><th>'.esc_html($l['manual']).'</th><th>'.esc_html($l['exceptions']).'</th></tr></thead><tbody>';
        foreach(self::inventory() as $id=>$plan)
            echo '<tr><td><a href="'.esc_url(get_edit_post_link($id)).'">'.esc_html(get_the_title($id)).'</a></td><td>'.count($plan['states']).'</td><td>'.$plan['unknown_days'].'</td><td>'.$plan['manual_decisions'].'</td><td>'.esc_html(implode(', ', $plan['exceptions'])).'</td></tr>';
        echo '</tbody></table></div>';
    }
}
add_action('added_post_meta',[MAD4B_Guide_Governed_Policy_V1::class,'metadataChange'],30,4);
add_action('updated_post_meta',[MAD4B_Guide_Governed_Policy_V1::class,'metadataChange'],30,4);
add_action('save_post_tours-and-activities',[MAD4B_Guide_Governed_Policy_V1::class,'onSave'],250);
add_action(MAD4B_Guide_Governed_Policy_V1::HOOK,[MAD4B_Guide_Governed_Policy_V1::class,'scheduled']);
add_action('admin_menu',[MAD4B_Guide_Governed_Policy_V1::class,'admin'],40);

add_filter('jet-engine/meta-boxes/raw-fields',[MAD4B_Guide_Governed_Policy_V1::class,'localizeFields'],55,2);
