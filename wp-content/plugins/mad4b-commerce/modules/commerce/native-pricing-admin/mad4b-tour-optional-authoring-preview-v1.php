<?php
/**
 * Plugin Name: MAD4B Tour Optional Services — Authoring Preview V1
 * Description: Shows draft/published linked Extras and transport candidates in Tour editor without bypassing public eligibility or modifying data.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Tour_Optional_Authoring_Preview_V1',false)) {
final class MAD4B_Tour_Optional_Authoring_Preview_V1 {
    const CONTRACT='mad4b.optional-authoring-preview.v1';
    const KEYS=[
        'extras'=>['flag'=>'tour_extras_status','field'=>'tour_optional_extras','type'=>'tours-and-activities'],
        'vehicles'=>['flag'=>'tour_vehicles_transport_status','field'=>'vehicles_transport_services','type'=>'transportations'],
        'train'=>['flag'=>'tour_train_transport_status','field'=>'train_transport_services','type'=>'transportations'],
        'air'=>['flag'=>'tour_air_transport_status','field'=>'air_transport_services','type'=>'transportations']
    ];
    private static function ids($raw):array {
        if(is_string($raw))$raw=maybe_unserialize($raw);
        if(is_string($raw))$raw=$raw===''?[]:explode(',',$raw);
        if(!is_array($raw))return [];
        $ids=[];
        foreach(array_slice($raw,0,100) as $value){
            if(!is_scalar($value)||!ctype_digit(trim((string)$value)))continue;
            $id=absint($value);if($id)$ids[$id]=$id;
        }
        return array_values($ids);
    }
    private static function custom_rows(int $tour):array {
        $v=get_post_meta($tour,'custom_extra_items',true);
        if(is_string($v))$v=maybe_unserialize($v);
        $good=[];$blank=0;
        foreach(array_slice((array)$v,0,100) as $row){
            if(!is_array($row)){$blank++;continue;}
            $title=trim(wp_strip_all_tags((string)($row['title']??'')));
            if($title===''){$blank++;continue;}
            $good[]=['title'=>$title,'has_description'=>trim(wp_strip_all_tags((string)($row['desctiption']??$row['description']??'')))!=='',
                'price_configured'=>(string)($row['price']??'')!=='' ];
        }
        return ['rows'=>$good,'empty_rows'=>$blank];
    }
    /** Native, read-only quality checks for a Transportation source record.
     *  Never alters presentation eligibility, fares, booking or approval. */
    public static function transport_content_alerts(int $id):array {
        if(get_post_type($id)!=='transportations')return ['invalid_transport_record'];
        if(!class_exists('Shared_Product_Presentation_Transport_Context_v1',false))
            return ['transport_identity_provider_missing'];
        $mode='';$categories=Shared_Product_Presentation_Transport_Context_v1::categories();
        $language=(string)apply_filters('wpml_element_language_code',null,
            ['element_id'=>$id,'element_type'=>'post_transportations']);
        foreach($categories as $name=>$category){
            $root=(int)($category['mode_term']??0);
            if(!$root)continue;
            $translated=$language!==''?(int)apply_filters('wpml_object_id',
                $root,'transportation-types',false,$language):0;
            $identities=array_values(array_unique(array_filter([$root,$translated])));
            if(has_term($identities,'transportation-types',$id)){
                if($mode!=='')return ['conflicting_transport_root_terms'];
                $mode=$name;
            }
        }
        if($mode==='')return ['missing_transport_root_taxonomy'];
        $alerts=[];
        if(class_exists('Shared_Product_Presentation_Transport_Context_v1',false)){
            $identity=Shared_Product_Presentation_Transport_Context_v1::mode_identity($id,$mode);
            if(empty($identity['ok']))$alerts[]='mode_identity_'.($identity['code']??'invalid');
            elseif(($identity['mode_source']??'')==='taxonomy_only')
                $alerts[]='trans_mode_cache_missing_taxonomy_authoritative';
        }
        if($mode==='train'){
            // Air conditioning is meaningful for railway coaches as well as
            // vehicles. It is retained (and source-verified), never part of
            // cross-mode cleanup. Reject only vehicle drivetrain/flight keys.
            $legacy=['trans_vehicle_brand','trans_model','trans_year',
                'trans_transmission','trans_fuel_type',
                'trans_flight_scope','trans_flight_scope_calc'];
            $unexpected=[];
            foreach($legacy as $key) {
                $value=get_post_meta($id,$key,true);
                if(is_scalar($value) && trim((string)$value)!=='')$unexpected[]=$key;
            }
            if($unexpected)$alerts[]='foreign_mode_meta_preserved_hidden_'.implode('+',$unexpected);
            if(get_post_status($id)==='publish'){
                if(trim((string)get_post_meta($id,'trans_train_number',true))==='')$alerts[]='train_number_missing';
                if(trim((string)get_post_meta($id,'trans_train_operator',true))==='')$alerts[]='train_operator_unverified';
            }
            $number=trim((string)get_post_meta($id,'trans_train_number',true));
            $title=(string)get_the_title($id);
            if($number!=='' && preg_match('/(?:No\\.?\\s*|رقم\\s*)([0-9]{1,6})/u',$title,$matched)
               && $matched[1]!==$number)$alerts[]='train_title_number_disagrees_with_metadata';
        }elseif($mode==='air'){
            if(get_post_status($id)==='publish'
              &&trim((string)get_post_meta($id,'trans_flight_number',true))==='')$alerts[]='flight_number_unverified';
        }
        return array_values(array_unique($alerts));
    }
    /** Read-only editorial scan, shared by the existing Tour metabox and CLI. */
    public static function transport_content_scan():array {
        // Scan every matching record in bounded batches. No fixed ID list or
        // silent 500-record truncation when more transportation data is added.
        $size=max(25,min(500,(int)apply_filters('mad4b_transport_audit_page_size',150)));
        $page=1;$recordCount=0;$issues=[];$counts=[];
        $publishedIssues=[];$draftIssues=[];
        do {
            $ids=get_posts(['post_type'=>'transportations',
                'post_status'=>['publish','draft'],'posts_per_page'=>$size,
                'paged'=>$page,'orderby'=>'ID','order'=>'ASC','fields'=>'ids',
                'suppress_filters'=>true,'no_found_rows'=>true]);
            $recordCount+=count($ids);
            foreach($ids as $id){
                $alerts=self::transport_content_alerts((int)$id);
                if(!$alerts)continue;
                $row=['id'=>(int)$id,'status'=>get_post_status($id),
                    'language'=>(string)apply_filters('wpml_element_language_code',null,
                        ['element_id'=>(int)$id,'element_type'=>'post_transportations']),
                    'alerts'=>$alerts];
                $issues[]=$row;
                if($row['status']==='publish')$publishedIssues[]=$row;
                elseif($row['status']==='draft')$draftIssues[]=$row;
                foreach($alerts as $code)$counts[$code]=($counts[$code]??0)+1;
            }
            $page++;
        }while(count($ids)===$size);
        return ['contract'=>'mad4b.transport-content-integrity.v1',
            'read_only'=>true,'record_count'=>$recordCount,
            'record_with_alerts'=>count($issues),'warning_counts'=>$counts,
            'published_records_with_alerts'=>count($publishedIssues),
            'draft_records_with_alerts'=>count($draftIssues),
            'published_records'=>$publishedIssues,
            'draft_records'=>$draftIssues,
            'records'=>$issues,'automatic_data_corrections'=>false,
            'booking_authorized'=>false];
    }
    public static function cli_transports($args,$assoc):void {
        WP_CLI::line(wp_json_encode(self::transport_content_scan(),
            JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
    public static function audit(int $tour):array {
        $parent=get_post($tour);
        $base=['contract'=>self::CONTRACT,'tour_id'=>$tour,'post_status'=>$parent->post_status??null,
            'read_only'=>true,'public_eligibility_unchanged'=>true,
            'booking_authorized'=>false,'groups'=>[],'summary'=>[]];
        if(!$parent || $parent->post_type!=='tours-and-activities')return $base;
        $publication=$parent->post_status==='publish';
        $summary=['linked'=>0,'authoring_previewable'=>0,'publicly_eligible'=>0,
            'draft_dependencies'=>0,'incorrect_references'=>0,
            'published_nonpublic_links'=>0,'published_nonpublic_unique'=>0,'blank_custom_items'=>0];
        $privateIds=[];$contentAlertIds=[];
        foreach(self::KEYS as $group=>$settings){
            $raw=get_post_meta($tour,$settings['field'],true);
            $ids=self::ids($raw);
            $enabled=(string)get_post_meta($tour,$settings['flag'],true)==='1';
            $rows=[];
            foreach($ids as $id){
                $child=get_post($id);
                $reasons=[];$structural=true;
                if(!$child || $child->post_type!==$settings['type']){
                    $structural=false;$reasons[]='invalid_reference_or_post_type';
                } else {
                    if($group==='extras'){
                        if(!in_array((string)get_post_meta($id,'tour_mode',true),['activity','extra_trip'],true)){
                            $structural=false;$reasons[]='wrong_extra_tour_mode';
                        }
                        if((string)get_post_meta($id,'tour_public_status',true)==='0')
                            $reasons[]='extra_public_status_disabled';
                    } else {
                        if((string)get_post_meta($id,'trans_is_puplic',true)==='0')
                            $reasons[]='transport_public_status_disabled_editor_preview_only';
                        if((string)get_post_meta($id,'trans_available_status',true)!=='1')
                            $reasons[]='transport_discovery_disabled';
                        if(class_exists('Shared_Product_Presentation_Transport_Context_v1',false)){
                            $identity=Shared_Product_Presentation_Transport_Context_v1::mode_identity($id,$group);
                            if(empty($identity['ok'])){
                                $structural=false;
                                $reasons[]='transport_wrong_mode_'.($identity['code']??'invalid');
                            }
                        }
                    }
                    if($child->post_status==='publish' &&
                       (($group==='extras'&&(string)get_post_meta($id,'tour_public_status',true)==='0')
                        ||($group!=='extras'&&(string)get_post_meta($id,'trans_is_puplic',true)==='0')))
                    { $summary['published_nonpublic_links']++; $privateIds[$id]=true; }
                    if($child->post_status!=='publish'){
                        $reasons[]='dependency_not_published';
                        $summary['draft_dependencies']++;
                    } elseif($group!=='extras'
                      &&class_exists('Shared_Product_Presentation_Transport_Context_v1',false)){
                        $candidate=Shared_Product_Presentation_Transport_Context_v1::candidate($id,$group);
                        if(empty($candidate['ok']))$reasons[]='transport_candidate_'.($candidate['code']??'invalid');
                    }
                }
                if(!$structural)$summary['incorrect_references']++;
                if(!$enabled)$reasons[]='parent_section_switch_off';
                if(!$publication)$reasons[]='parent_tour_not_published';
                $editorPreview=$structural && (bool)$child;
                if($editorPreview)$summary['authoring_previewable']++;
                $public=$publication && $enabled && $child && $child->post_status==='publish' && !$reasons;
                if($public && $group==='extras') {
                    if(function_exists('native_component_selection_public') && !native_component_selection_public($id,'tours-and-activities')){
                        $public=false;$reasons[]='native_selection_denied';
                    }
                }
                if($public && $group!=='extras'){
                    if(function_exists('service_channel_allowed') && !service_channel_allowed('transportations','tour_component')){
                        $public=false;$reasons[]='transport_service_channel_disabled';
                    }elseif(function_exists('native_component_selection_public') && !native_component_selection_public($id,'transportations')){
                        $public=false;$reasons[]='native_selection_denied';
                    }
                }
                if($public)$summary['publicly_eligible']++;
                $dataAlerts=$group!=='extras' && $child && $child->post_type==='transportations'
                    ?self::transport_content_alerts($id):[];
                if($dataAlerts)$contentAlertIds[$id]=$dataAlerts;
                $rows[]=['id'=>$id,'title'=>$child?get_the_title($id):'(Missing)',
                    'status'=>$child?$child->post_status:'missing',
                    'type'=>$child?$child->post_type:'missing',
                    'authoring_previewable'=>$editorPreview,'publicly_eligible'=>(bool)$public,
                    'reasons'=>array_values(array_unique($reasons)),
                    'data_alerts'=>$dataAlerts];
            }
            $summary['linked']+=count($rows);
            $base['groups'][$group]=['enabled'=>$enabled,'field'=>$settings['field'],
                'linked_count'=>count($rows),'previewable'=>count(array_filter($rows,fn($x)=>$x['authoring_previewable'])),
                'publicly_eligible'=>count(array_filter($rows,fn($x)=>$x['publicly_eligible'])),
                'items'=>$rows,'public_section_visible'=>$publication && class_exists('MAD4B_Tour_Optional_Sections_Lazy_V1',false)
                    ? MAD4B_Tour_Optional_Sections_Lazy_V1::available($tour,$group):false];
        }
        $summary['published_nonpublic_unique']=count($privateIds);
        $summary['transport_data_alerted_unique']=count($contentAlertIds);
        $media=class_exists('MAD4B_Transport_Gallery_Integrity_V1',false)
          ?MAD4B_Transport_Gallery_Integrity_V1::audit($tour):[];
        $summary['transport_media_alerts']=count((array)($media['media_alerts']??[]));
        foreach($base['groups'] as &$group){
          foreach($group['items'] as &$item){
            $item['media_alerts']=array_values((array)($media['posts'][$item['id']]['alerts']??[]));
          }unset($item);
        }unset($group);
        $base['media']=$media;
        $custom=self::custom_rows($tour);
        $summary['blank_custom_items']=$custom['empty_rows'];
        $base['custom_extras']=['switch_enabled'=>in_array((string)get_post_meta($tour,'custom_optional_extras',true),['1','true','on','yes'],true),
            'valid_rows'=>count($custom['rows']),'blank_rows'=>$custom['empty_rows'],'rows'=>$custom['rows'],
            'rendering_contract'=>'custom_rows_are_not_jet_listing_posts'];
        $base['summary']=$summary;
        return $base;
    }
    public static function add_box():void {
        add_meta_box('mad4b-tour-optional-authoring-preview',
            (str_starts_with((string)get_user_locale(),'ar')?'MAD4B · الإضافات والنقل — جاهزية الرحلة':'MAD4B · Extras & Transfers — Tour Readiness'),
            [self::class,'render'],'tours-and-activities','normal','high');
    }
    public static function render(WP_Post $post):void {
        if(!current_user_can('edit_post',$post->ID))return;
        $data=self::audit($post->ID);
        $t=static fn(string $en,string $ar):string=>
            str_starts_with((string)get_user_locale(),'ar')?$ar:$en;
        $extra=$data['groups']['extras']??['linked_count'=>0,'publicly_eligible'=>0,'items'=>[]];
        $schedules=get_post_meta($post->ID,'_mad4b_optional_extras_schedule_v1',true);
        $schedules=is_array($schedules)?$schedules:[];
        $linkedIDs=array_map('intval',(array)get_post_meta($post->ID,'tour_optional_extras',true));
        $pending=0;
        foreach($schedules as $child=>$row) {
            if(!in_array((int)$child,$linkedIDs,true)||!is_array($row))continue;
            if(!empty($row['reservation_confirmed']) && !empty($row['supplier_cost_approved']))continue;
            $pending++;
        }
        $sharmPending=0;
        if($post->ID===60629) {
            $drafts=get_posts(['post_type'=>'tours-and-activities','post_status'=>'draft',
                'posts_per_page'=>10,'fields'=>'ids','suppress_filters'=>true,
                'meta_query'=>[['key'=>'_mad4b_optional_sharm_supplier_qualification_v1','compare'=>'EXISTS']]]);
            foreach($drafts as $draftId) {
                $info=get_post_meta((int)$draftId,'_mad4b_optional_sharm_supplier_qualification_v1',true);
                if(is_array($info) && (int)($info['canonical_package']??0)===60629 &&
                    ($info['status']??'')==='draft_supplier_cost_and_contract_pending')$sharmPending++;
            }
        }
        echo <<<'MAD4B_CSS_V2'

<style id="mad4b-extras-editor-workbench-v2">
.mad4b-extras-workbench{font-size:13px;line-height:1.55;color:#243746}
.mad4b-extras-workbench *{box-sizing:border-box}
.mad4b-extras-workbench .mad4b-extras-intro{margin:0 0 12px;font-size:13px;color:#526375}
.mad4b-extras-workbench .mad4b-extras-hero{padding:18px 18px 14px;background:#f8fafb;border:1px solid #dce3e8;border-radius:8px}
.mad4b-extras-workbench .mad4b-extras-hero h3{margin:0 0 6px;font-size:19px;line-height:1.4;color:#102f40;font-weight:650}
.mad4b-extras-workbench .mad4b-extras-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:14px}
.mad4b-extras-workbench .mad4b-extras-metric{padding:11px 12px;background:#fff;border:1px solid #e3e9ed;border-radius:7px}
.mad4b-extras-workbench .mad4b-extras-metric strong{display:block;font-size:22px;line-height:1.2;color:#163b50}
.mad4b-extras-workbench .mad4b-extras-metric span{display:block;color:#596a78;font-size:12px;margin-top:3px}
.mad4b-extras-workbench .mad4b-extra-action-panel{margin:15px 0;border:1px solid #e1dfd7;border-radius:8px;background:#fff;padding:16px}
.mad4b-extras-workbench .mad4b-extra-action-panel h3{margin:0;font-size:16px;line-height:1.4;color:#273c4b}
.mad4b-extras-workbench .mad4b-extra-action-panel .mad4b-workbench-hint{margin:4px 0 12px;color:#586978}
.mad4b-extras-workbench .mad4b-extra-action-list{display:grid;gap:9px}
.mad4b-extras-workbench .mad4b-extra-action-card{border:1px solid #e0e4e9;border-inline-start:3px solid #ba9053;border-radius:6px;padding:12px 14px;background:#fff}
.mad4b-extras-workbench .mad4b-extra-action-title{display:flex;flex-wrap:wrap;align-items:baseline;gap:9px;justify-content:space-between}
.mad4b-extras-workbench .mad4b-extra-action-title strong{font-size:14px;color:#15364a}
.mad4b-extras-workbench .mad4b-extra-action-meta{font-size:12px;color:#637381}
.mad4b-extras-workbench .mad4b-extra-action-primary{margin:7px 0 4px;font-size:13px;font-weight:600;color:#334955}
.mad4b-extras-workbench .mad4b-extra-action-copy{margin:3px 0 8px;max-width:95ch;color:#4e6170}
.mad4b-extras-workbench .mad4b-extra-action-owner{font-size:12px;color:#6b7780;margin:6px 0}
.mad4b-extras-workbench .mad4b-extra-action-buttons{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:9px 0 0}
.mad4b-extras-workbench .mad4b-extra-action-buttons a.button{display:inline-flex;align-items:center;min-height:30px}
.mad4b-extras-workbench .mad4b-extra-task-footer{margin:12px 0 0;font-size:12px;color:#60707b}
.mad4b-extras-workbench .mad4b-workbench-disclosure{margin:10px 0;border:1px solid #dce3e8;border-radius:7px;background:#fff;overflow:hidden}
.mad4b-extras-workbench .mad4b-workbench-disclosure>summary{cursor:pointer;padding:12px 15px;color:#214459;font-weight:600;background:#fafbfc;list-style-position:inside}
.mad4b-extras-workbench .mad4b-workbench-disclosure>summary:hover{background:#f0f5f8}
.mad4b-extras-workbench .mad4b-workbench-disclosure[open]>summary{border-bottom:1px solid #e3e9ed}
.mad4b-extras-workbench .mad4b-workbench-content{padding:12px 15px}
.mad4b-extras-workbench .mad4b-workbench-service{padding:10px 0;border-bottom:1px solid #e8ecef}
.mad4b-extras-workbench .mad4b-workbench-service:last-child{border-bottom:0}
.mad4b-extras-workbench .mad4b-workbench-service strong{color:#213f51}
.mad4b-extras-workbench .mad4b-workbench-service p{margin:3px 0;color:#5b6c77;font-size:12px}
.mad4b-extras-workbench .mad4b-workbench-quiet{font-size:12px;color:#63727a}
.mad4b-extras-workbench .mad4b-workbench-footer{border-top:1px solid #e4e8eb;margin:12px 0 0;padding-top:10px;color:#687781;font-size:12px}
.mad4b-extras-workbench :focus-visible{outline:2px solid #2271b1;outline-offset:2px}
@media(max-width:780px){.mad4b-extras-workbench .mad4b-extras-metrics{grid-template-columns:1fr}.mad4b-extras-workbench .mad4b-extras-hero{padding:13px}.mad4b-extras-workbench .mad4b-extra-action-panel{padding:12px}}
</style>

MAD4B_CSS_V2;
        echo '<section class="mad4b-extras-workbench" aria-label="'.
             esc_attr($t('Tour optional service readiness','جاهزية الخدمات الاختيارية للرحلة')).'">';
        echo '<div class="mad4b-extras-hero">';
        echo '<h3>'.esc_html($t('Optional services: what needs attention?','الخدمات الاختيارية: ما المطلوب الآن؟')).'</h3>';
        echo '<p class="mad4b-extras-intro">'.esc_html($t(
             'Linked services can appear in the tour carousel. A visible price does not confirm the schedule, supplier cost or reservation.',
             'الخدمات المرتبطة قد تظهر داخل الكاروسيل. السعر الظاهر لا يعني تأكيد الموعد أو تكلفة المورد أو الحجز.'
          )).'</p>';
        echo '<div class="mad4b-extras-metrics">';
        $metrics=[
            [count($extra['items']??[]),$t('Linked services','خدمات مرتبطة')],
            [$pending,$t('Schedule decisions','قرارات تنسيق')],
            [$sharmPending,$t('Local supplier drafts','مسودات موردين محليين')],
        ];
        foreach($metrics as [$n,$name]){
          echo '<div class="mad4b-extras-metric"><strong>'.(int)$n.'</strong><span>'.
               esc_html($name).'</span></div>';
        }
        echo '</div></div>';
        // Existing Extra Services section owns task rendering and its native
        // readiness contract. Do not introduce a separate settings screen.
        do_action('mad4b/tour_optional_authoring/extras_after_list',$post->ID,$extra);
        // The original authoring data remains accessible but no longer obscures
        // actionable exceptions with repeated lists and empty service panels.
        $isOpen=$pending===0?' open':'';
        echo '<details class="mad4b-workbench-disclosure"'.$isOpen.'><summary>'.
          esc_html($t('Linked extras and visibility','الإضافات المرتبطة وحالة عرضها')).' · '.
          (int)($extra['linked_count']??0).'</summary>';
        echo '<div class="mad4b-workbench-content">';
        if(!$extra['enabled'])
          echo '<p>'.esc_html($t('The Extras section is currently disabled.','قسم الإضافات غير مفعّل حاليًا.')).'</p>';
        if(empty($extra['items']))
          echo '<p class="mad4b-workbench-quiet">'.esc_html($t(
            'No optional activities are linked. Use the existing Extra Services field to select them.',
            'لا توجد أنشطة اختيارية مرتبطة. استخدم حقل Extra Services الأصلي لربطها.'
          )).'</p>';
        foreach($extra['items']??[] as $item){
            $id=(int)$item['id'];
            $edit=$id&&current_user_can('edit_post',$id)?get_edit_post_link($id,'raw'):'';
            $display=$item['publicly_eligible']
              ?$t('Visible as a selectable activity; not a confirmed booking.',
                  'ظاهرة للاختيار؛ وليست حجزًا مؤكدًا.')
              :$t('Not currently eligible for the public Extras carousel.',
                  'غير مؤهلة حاليًا للظهور في كاروسيل الإضافات.');
            echo '<div class="mad4b-workbench-service">';
            if($edit)echo '<a href="'.esc_url($edit).'"><strong>'.esc_html($item['title']).'</strong></a>';
            else echo '<strong>'.esc_html($item['title']).'</strong>';
            $price=get_post_meta($id,'start_price',true);
            $currency=get_post_meta($id,'tour_base_currency',true);
            if($price!=='' && is_numeric($price) && $currency!=='')
              echo ' <span class="mad4b-workbench-quiet">· '.esc_html($price.' '.$currency.
                 ' / '.$t('person','فرد')).'</span>';
            echo '<p>'.esc_html($display).'</p>';
            if(!empty($item['reasons']))
              echo '<p>'.esc_html($t('Checks to resolve: ','ملاحظات للمراجعة: ').
                implode(' · ',array_map('strval',$item['reasons']))).'</p>';
            foreach(['data_alerts','media_alerts'] as $k)
              if(!empty($item[$k]))echo '<p>'.
                  esc_html(implode(' · ',array_map('strval',(array)$item[$k]))).'</p>';
            echo '</div>';
        }
        echo '</div></details>';
        $types=['vehicles'=>$t('Vehicles','المركبات'),
            'train'=>$t('Train','القطارات'),'air'=>$t('Air','الطيران')];
        $transportCount=0;foreach($types as $type=>$caption)
            $transportCount+=count($data['groups'][$type]['items']??[]);
        echo '<details class="mad4b-workbench-disclosure"><summary>'.
             esc_html($t('Transport connections','ارتباطات النقل')).' · '.
             ($transportCount?$transportCount.' '.$t('linked','مرتبط'):
                $t('None linked — no action required here','لا توجد روابط — لا يوجد إجراء مطلوب هنا')).
             '</summary><div class="mad4b-workbench-content">';
        foreach($types as $type=>$caption){
          $group=$data['groups'][$type]??['items'=>[],'field'=>'','enabled'=>false];
          echo '<div class="mad4b-workbench-service"><strong>'.esc_html($caption).
              '</strong> <span class="mad4b-workbench-quiet">· '.
               count($group['items']??[]).' '.$t('linked','مرتبط').'</span>';
          if(empty($group['items']))echo '<p>'.esc_html($t(
            'Nothing configured; only connect a service if the itinerary requires it.',
            'غير مضاف؛ يتم الربط فقط إذا كان برنامج الرحلة يحتاج الخدمة.'
           )).'</p>';
          foreach($group['items']??[] as $item){
            $id=(int)$item['id'];
            $link=$id&&current_user_can('edit_post',$id)?get_edit_post_link($id,'raw'):'';
            echo '<p>· ';
            if($link)echo '<a href="'.esc_url($link).'">'.esc_html($item['title']).'</a>';
            else echo esc_html($item['title']);
            if(!empty($item['reasons']))echo ' — '.esc_html(implode(' · ',$item['reasons']));
            foreach(['data_alerts','media_alerts'] as $k)
              if(!empty($item[$k]))echo ' · '.esc_html(implode(' · ',$item[$k]));
            echo '</p>';
          }
          echo '</div>';
        }
        echo '</div></details>';
        $custom=$data['custom_extras'];
        if(!empty($custom['rows']) || !empty($custom['blank_rows']) ||
            !empty($data['summary']['transport_media_alerts']) ||
            !empty($data['summary']['published_nonpublic_unique'])){
          echo '<details class="mad4b-workbench-disclosure"><summary>'.
            esc_html($t('Additional draft and data checks','فحوصات المسودات والبيانات')).'</summary>'.
            '<div class="mad4b-workbench-content">';
          foreach($custom['rows']??[] as $row)
            echo '<p>'.esc_html((string)$row['title']).' · '.
               esc_html(!empty($row['price_configured'])
                  ?$t('Price entered, not approved','سعر مدخل وغير معتمد')
                  :$t('Price not entered','السعر غير مدخل')).'</p>';
          if(!empty($custom['blank_rows']))
             echo '<p>'.(int)$custom['blank_rows'].' '.esc_html($t(
               'empty custom-extra rows','صفوف إضافات مخصصة فارغة')).'</p>';
          if(!empty($data['summary']['transport_media_alerts']))
             echo '<p>'.esc_html($t('Transport media warnings: ','تحذيرات صور النقل: ')).
               (int)$data['summary']['transport_media_alerts'].'</p>';
          if(!empty($data['summary']['published_nonpublic_unique']))
             echo '<p>'.esc_html($t('Published but non-public linked items: ',
               'خدمات منشورة وغير ظاهرة للعميل: ')).
               (int)$data['summary']['published_nonpublic_unique'].'</p>';
          echo '</div></details>';
        }
        echo '<p class="mad4b-workbench-footer">'.esc_html($t(
          'This panel is a read-only operational guide. To change service data, open its original editor; eligibility and booking remain governed by MAD4B.',
          'هذا ملخص إرشادي للقراءة. تعديل بيانات الخدمة يتم داخل محررها الأصلي، وتظل أهلية العرض والحجز محكومة بنظام MAD4B.'
        )).'</p></section>';
    }
    public static function cli($args,$assoc):void {
        $tour=absint($args[0]??0);
        if(!$tour || get_post_type($tour)!=='tours-and-activities')WP_CLI::error('Provide a valid Tour ID');
        WP_CLI::line(wp_json_encode(self::audit($tour),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
}
add_action('add_meta_boxes_tours-and-activities',[MAD4B_Tour_Optional_Authoring_Preview_V1::class,'add_box'],20);
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b optional-authoring-audit',[MAD4B_Tour_Optional_Authoring_Preview_V1::class,'cli']);
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b transport-content-audit',[MAD4B_Tour_Optional_Authoring_Preview_V1::class,'cli_transports']);
}
