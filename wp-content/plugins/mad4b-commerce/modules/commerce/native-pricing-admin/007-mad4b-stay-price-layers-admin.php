<?php
/**
 * Plugin Name: MAD4B Stay Price Layers Admin
 * Description: Self-provider price authoring on existing JetEngine Properties, Units, and Property Rates.
 * Version: 0.3.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Stay_Layers_Admin_V1', false)) {
final class MAD4B_Stay_Layers_Admin_V1 {
    const PAGE='mad4b-stay-price-layers';
    const NONCE='mad4b_stay_layers_nonce';
    private static function allowed(int $id):bool {
        return current_user_can('commerce_manage_pricing') && current_user_can('edit_post',$id);
    }
    public static function menu():void {
        if(!current_user_can('commerce_manage_pricing'))return;
        add_submenu_page('mad4b-pricing-workspace','Property & Unit Pricing',
            'Property & Unit Pricing','commerce_manage_pricing',self::PAGE,[self::class,'page']);
    }
    public static function boxes():void {
        foreach(['properties','units'] as $type)
            add_action('add_meta_boxes_'.$type,static function($post)use($type){
                if(!($post instanceof WP_Post)||!self::allowed((int)$post->ID))return;
                add_meta_box('mad4b-stay-direct','Company / Self — Direct Cost & Rate Sales',
                    [self::class,'direct_box'],$type,'normal','default');
            });
        add_action('add_meta_boxes_property-rates',static function($post){
            if(!($post instanceof WP_Post)||!self::allowed((int)$post->ID))return;
            add_meta_box('mad4b-stay-rate-scope','Company / Self — Selling Rate',
                [self::class,'rate_box'],'property-rates','normal','default');
        });
    }
    private static function field(string $text,string $name,string $value,string $type='text'):void {
        echo '<p><label><strong>'.esc_html($text).'</strong><br><input type="'.esc_attr($type)
            .'" name="mad4b_layer_'.esc_attr($name).'" value="'.esc_attr($value).'"'
            .($type==='number'?' step="0.0001" min="0"':'')
            .' style="width:100%;max-width:330px"></label></p>';
    }
    private static function choice(string $text,string $name,string $selected,array $values):void {
        echo '<p><label><strong>'.esc_html($text).'</strong><br><select name="mad4b_layer_'.esc_attr($name).'" style="width:100%;max-width:330px">';
        foreach($values as $v=>$label)
            echo '<option value="'.esc_attr($v).'"'.selected($selected,$v,false).'>'.esc_html($label).'</option>';
        echo '</select></label></p>';
    }
    private static function basis():array {
        $raw=function_exists('abk_price_unit_choices') ? abk_price_unit_choices() : [];
        $keys=is_array($raw)?($raw['values']??[]):[];
        return is_array($keys)?$keys:[];
    }
    public static function direct_box(WP_Post $post):void {
        $id=(int)$post->ID;
        $unit=$post->post_type==='units';
        wp_nonce_field('mad4b_stay_price_'.$id,self::NONCE);
        echo '<p><strong>Cost and selling prices are separate:</strong> Use Direct Cost for the company acquisition price; existing Property / Unit Rates hold customer selling prices. No additional cost field is stored on a Rate.</p>';
        $savedCost=get_post_meta($id,'_mad4b_direct_cost_v1',true);
        $savedCost=is_array($savedCost)?$savedCost:[];
        echo '<h4>Option 1 · Direct Acquisition Cost (private)</h4>';
        self::field('Direct Cost amount','cost_amount',
            (string)($savedCost['amount']??''),'number');
        self::field('Cost currency (ISO)','cost_currency',
            (string)($savedCost['currency']??'USD'));
        self::choice('Cost basis','cost_basis',
            (string)($savedCost['price_unit']??''),
            [''=>'Select cost basis']+self::basis());
        self::field('Supplier / company source reference','cost_reference',
            (string)($savedCost['source_reference']??''));
        if($unit)self::choice('Minor cost treatment (supplier reference, not selling policy)','minor_cost_treatment',
            (string)($savedCost['minor_cost_treatment']??'unconfigured'),
            ['unconfigured'=>'Not established','included_in_unit_cost'=>'Children / infants included in the documented unit acquisition cost','supplier_age_factors'=>'Documented adult-based person cost with age factors']);
        if($unit)self::field('Supplier age-cost policy (JSON; dates and age bands, factor_bps: 10000 = 100%)','minor_age_cost_policy',isset($savedCost['minor_age_cost_policy'])?wp_json_encode($savedCost['minor_age_cost_policy']):'');
        echo '<p><small>This is a private acquisition-cost record. The amount is NOT written to public Starting From fields or to Property Rates; it cannot confirm inventory or approve checkout.</small></p>';
        $legacyKey=$unit?'unit_start_price':'prop_start_price';
        $legacy=(string)get_post_meta($id,$legacyKey,true);
        if($legacy!=='')echo '<p><strong>Existing public starting amount (unchanged):</strong> '.
           esc_html($legacy).' · Stored in '.esc_html($legacyKey).
           '. This is not automatically imported as acquisition cost.</p>';
        echo '<p><small>Company profit is applied once to the certified total cost. Existing selling Rates take precedence and must not receive an additional margin.</small></p>';
        if(class_exists('MAD4B_Company_Global_Profit_V1',false)){
          $profit=MAD4B_Company_Global_Profit_V1::current();
          if(!is_wp_error($profit)){
            echo '<p><strong>Company profit policy:</strong> '.esc_html(
              (string)($profit['percent']??'?').'% · '.(string)($profit['kind']??'')
            ).' · applied once to certified total cost. <strong>Not added to an existing Selling Rate.</strong></p>';
          }
        }
        if(!$unit)self::renderPropertyRateSales($id);
    }
    private static function renderPropertyRateSales(int $property):void {
        if(!current_user_can('edit_post',$property))return;
        $ids=get_posts(['post_type'=>'property-rates','post_status'=>['publish','draft'],
           'fields'=>'ids','posts_per_page'=>60,'no_found_rows'=>true,
           'suppress_filters'=>true,'meta_query'=>[
              ['key'=>'prop_related_property_id','value'=>(string)$property,'compare'=>'=']
           ]]);
        $sell=[];$historical=[];$held=[];
        foreach($ids as $rate){
           $rate=(int)$rate;
           if((int)get_post_meta($rate,'prop_related_unit_id',true)>0)continue;
           if((string)get_post_meta($rate,'mad4b_rate_scope_v1',true)!=='property')continue;
           $kind=(string)get_post_meta($rate,'mad4b_rate_price_kind_v1',true);
           if($kind==='cost'){$historical[]=$rate;continue;}
           if($kind!==''&&$kind!=='sell'){$held[]=$rate;continue;}
           $entry=['id'=>$rate,'price'=>get_post_meta($rate,'base_amount',true),
             'currency'=>(string)get_post_meta($rate,'currency',true),
             'unit'=>(string)get_post_meta($rate,'prop_price_unit',true),
             'status'=>get_post_status($rate),'stop'=>(string)get_post_meta($rate,'stop_sale',true)];
           if($entry['status']!=='publish'||$entry['stop']!=='0')$held[]=$rate;
           else $sell[]=$entry;
        }
        echo '<hr><h4>Option 2 · Property Rate — Selling Prices</h4>';
        echo '<p>Existing published Property Rates are selling prices. Their amount, currency, season and occupancy are edited in the native Property Rate, never as a second amount on this Property.</p>';
        if($sell)foreach(array_slice($sell,0,6) as $row){
          echo '<p><a href="'.esc_url(get_edit_post_link($row['id'],'raw')).'">'.
            esc_html(get_the_title($row['id'])).'</a> · <strong>'.
            esc_html((string)$row['price'].' '.$row['currency']).'</strong> / '.
            esc_html($row['unit']).'</p>';
        }
        else echo '<p><em>No active selling Property Rate is assigned. Direct Cost remains available as an indicative fallback.</em></p>';
        if($historical||$held)echo '<p><small>'.count($historical).
          ' historical cost-reference Rate(s) excluded from selling-source selection; '.
          count($held).' other held / draft Rate(s). These records were not converted.</small></p>';
        if(count($ids)>=60)echo '<p><small>More Rates may exist; open the full Rate list for review.</small></p>';
        echo '<p><a class="button button-secondary" href="'.
           esc_url(admin_url('edit.php?post_type=property-rates')).'">Review Property Rates</a></p>';
    }
    public static function rate_box(WP_Post $post):void {
        $id=(int)$post->ID;
        wp_nonce_field('mad4b_stay_rate_'.$id,self::NONCE);
        $unit=(int)get_post_meta($id,'prop_related_unit_id',true);
        $property=(int)get_post_meta($id,'prop_related_property_id',true);
        $scope=(string)get_post_meta($id,'mad4b_rate_scope_v1',true);
        self::choice('Price scope','scope',$scope?:($unit?'unit':''),
            [''=>'Choose rate scope','unit'=>'Unit Rate — existing Unit relation',
             'property'=>'Property Rate — applies without a Unit relation']);
        $legacyCost=(string)get_post_meta($id,'mad4b_rate_price_kind_v1',true)==='cost';
        if($legacyCost){
           echo '<p class="notice notice-warning" style="padding:9px"><strong>Legacy cost-reference Rate — not a selling Rate.</strong> This historical record stays unchanged and excluded from customer price sourcing. Move its validated acquisition cost to Property/Unit Direct Cost, then generate a new selling Rate. No automatic conversion.</p>';
        }else echo '<p><strong>Price type: Selling Rate only.</strong> Margin must not be applied again to its native amount.</p>';
        echo '<p>Native selling amount: <strong>'.
          esc_html((string)get_post_meta($id,'base_amount',true).' '.
          (string)get_post_meta($id,'currency',true)).'</strong> / '.
          esc_html((string)get_post_meta($id,'prop_price_unit',true)).'</p>';
        echo '<p>Property ID: '.($property?:'Not linked').' · Unit ID: '.($unit?:'Not linked').'.</p>';
        echo '<p><small>A Property-wide Rate must have a linked Property and <strong>no Unit ID</strong>. Keep native amount, currency, dates, meal plan, occupancy, and Stop Sale in the existing JetEngine fields. Draft/Stop Sale rates are never selected.</small></p>';
        $proposal=get_post_meta($id,'_mad4b_supplier_sheet_proposal_v1',true);
        if(is_array($proposal)&&($proposal['schema']??'')==='mad4b.property-wide-rate-proposal.v1'){
            $cell=(string)($proposal['source_cell']??'');
            $sheet=(string)($proposal['source_sheet_id']??'');
            $url='https://docs.google.com/spreadsheets/d/'.rawurlencode($sheet).
                '/edit#gid=0&range='.rawurlencode($cell);
            $window=class_exists('MAD4B_Stay_Layered_Pricing_V1',false)
                ?MAD4B_Stay_Layered_Pricing_V1::effectiveRateWindow($id)
                :['valid'=>false];
            $ownerApproved=self::owner_self_cost_reference_publishable($id);
            echo '<hr><h3>'.esc_html($ownerApproved
              ?__('Company / Self — approved reference cost','mad4b')
              :__('Supplier quotation — review required','mad4b')).'</h3>';
            echo '<p><strong>'.esc_html__('Source cell','mad4b').':</strong> '
                 .'<a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">'
                 .esc_html($cell).'</a>'
                 .' · <strong>'.esc_html__('Occupancy','mad4b').':</strong> '
                 .esc_html((string)($proposal['occupancy']??'unknown'))
                 .' · <strong>'.esc_html__('Original sheet unit','mad4b').':</strong> per person'
                 .' · <strong>'.esc_html__('Cost calculation unit','mad4b').':</strong> '
                 .esc_html((string)get_post_meta($id,'prop_price_unit',true))
                 .' · <strong>'.esc_html__('Meal Plan','mad4b').':</strong> BB</p>';
            echo '<p><strong>'.esc_html__('Season source','mad4b').':</strong> ';
            if(!empty($window['valid']))
                echo esc_html($window['start'].' → '.$window['end'])
                     .' ('.esc_html__('inherited from native Season Term Meta','mad4b').')';
            else echo esc_html__('Season inheritance not verified','mad4b');
            echo '</p><p><strong>'.esc_html__('Commercial status','mad4b').':</strong> ';
            if($ownerApproved){
                echo esc_html((get_post_status($id)==='publish'?'PUBLISHED':'DRAFT')
                  .' · STOP SALE · company cost value approved · not sellable')
                  .'. '.esc_html__('Source value approved by company owner. Nightly basis, Unit occupancy, Peak, meal supplements and availability remain unverified.','mad4b');
            }else{
                echo esc_html__('DRAFT · STOP SALE · source cost not approved','mad4b')
                  .'. '.esc_html__('Cost evidence, nightly basis and availability still need review.','mad4b');
            }
            echo '</p>';
        }
    }
    private static function approved_post(int $id,string $action):bool {
        if((defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE)||wp_is_post_revision($id)||wp_is_post_autosave($id))
            return false;
        if(!self::allowed($id)||!isset($_POST[self::NONCE])||!is_string($_POST[self::NONCE]))
            return false;
        return wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE])),$action)===1
            || wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE])),$action)===2;
    }
    private static function post_string(string $key):?string {
        $key='mad4b_layer_'.$key;
        if(!isset($_POST[$key])||!is_string($_POST[$key]))return null;
        return trim(wp_unslash($_POST[$key]));
    }
    public static function save_direct(int $id,WP_Post $post):void {
        if(!in_array($post->post_type,['properties','units'],true)
            ||!self::approved_post($id,'mad4b_stay_price_'.$id))return;
        $amount=self::post_string('cost_amount');
        $currency=self::post_string('cost_currency');
        $basis=self::post_string('cost_basis');
        $reference=self::post_string('cost_reference');
        if($amount===null||$currency===null||$basis===null||$reference===null)return;
        if($amount===''){
           delete_post_meta($id,'_mad4b_direct_cost_v1');
           return;
        }
        if(!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\\.[0-9]{1,4})?$/D',$amount)
           ||(float)$amount<=0)return;
        $currency=strtoupper($currency);
        if(!preg_match('/^[A-Z]{3}$/D',$currency))return;
        if(function_exists('get_woocommerce_currencies') &&
          !isset(get_woocommerce_currencies()[$currency]))return;
        if(!array_key_exists($basis,self::basis()))return;
        if(strlen($reference)>180)return;
        $minor=self::post_string('minor_cost_treatment')??'unconfigured';
        if(!in_array($minor,['unconfigured','included_in_unit_cost','supplier_age_factors'],true))return;
        if($minor==='included_in_unit_cost'&&($post->post_type!=='units'||!in_array($basis,['per_room_night','per_cabin_night'],true)||trim(sanitize_text_field($reference))===''))return;
        $agePolicy=null;
        if($minor==='supplier_age_factors'){
            $raw=self::post_string('minor_age_cost_policy');
            if($post->post_type!=='units'||$basis!=='per_person_night'||trim(sanitize_text_field($reference))===''||!is_string($raw)||strlen($raw)>12000||!class_exists('MAD4B_Generic_Cost_Composition_V1',false))return;
            $agePolicy=MAD4B_Generic_Cost_Composition_V1::supplierAgePolicy(json_decode($raw,true,16));if(is_wp_error($agePolicy))return;
        }
        $current=get_post_meta($id,'_mad4b_direct_cost_v1',true);
        $record=[
           'contract'=>'mad4b.private-direct-acquisition-cost.v1',
           'amount'=>$amount,'currency'=>$currency,
           'price_unit'=>$basis,
           'supplier'=>'self','source_reference'=>sanitize_text_field($reference),'minor_cost_treatment'=>$minor,
           'recorded_at'=>gmdate('c'),
           'cost_certified'=>false,
           'retail_quote_authorized'=>false
        ];
        if($agePolicy!==null)$record['minor_age_cost_policy']=$agePolicy;
        if(is_array($current)&&
           (string)($current['amount']??'')===$amount &&
           (string)($current['currency']??'')===$currency &&
           (string)($current['price_unit']??'')===$basis &&
           (string)($current['source_reference']??'')===$reference&&($current['minor_cost_treatment']??'unconfigured')===$minor&&($current['minor_age_cost_policy']??null)===$agePolicy)return;
        update_post_meta($id,'_mad4b_direct_cost_v1',$record);
    }
    public static function save_rate(int $id,WP_Post $post):void {
        if(!self::approved_post($id,'mad4b_stay_rate_'.$id))return;
        $scope=self::post_string('scope');
        if(!in_array($scope,['unit','property'],true))return;
        // Historical cost references stay isolated; they are not silently
        // reclassified as customer selling Rates by saving an editor screen.
        if((string)get_post_meta($id,'mad4b_rate_price_kind_v1',true)==='cost')return;
        $unit=(int)get_post_meta($id,'prop_related_unit_id',true);
        $property=(int)get_post_meta($id,'prop_related_property_id',true);
        if(!$property||get_post_type($property)!=='properties')return;
        if(($scope==='property'&&$unit) || ($scope==='unit'&&!$unit))return;
        // An unapproved supplier cost quote can never become a Retail Rate
        // merely by changing its UI scope or saving the post.
        if((string)get_post_meta($id,'_mad4b_supplier_sheet_quote_unapproved_v1',true)==='1'
           ||get_post_meta($id,'_mad4b_supplier_sheet_proposal_v1',true))return;
        update_post_meta($id,'mad4b_rate_scope_v1',$scope);
        update_post_meta($id,'mad4b_rate_price_kind_v1','sell');
    }
    public static function page():void {
        if(!current_user_can('commerce_manage_pricing'))wp_die('Pricing permission required');
        $pid=absint($_GET['mad4b_layer_property_id']??$_GET['property_id']??0);
        $uid=absint($_GET['mad4b_layer_unit_id']??$_GET['unit_id']??0);
        $day=sanitize_text_field((string)($_GET['mad4b_layer_checkin']??$_GET['checkin']??''));
        echo '<div class="wrap"><h1>Property &amp; Unit Pricing</h1>'; echo '<p><a href="'.esc_url(admin_url('admin.php?page=mad4b-pricing-workspace')).'">Pricing Workspace</a> &nbsp;|&nbsp; <a href="'.esc_url(admin_url('edit.php?post_type=tours-and-activities&page=mad4b-pricing-control')).'">Pricing Control</a> &nbsp;|&nbsp; <a href="'.esc_url(admin_url('edit.php?post_type=properties&page=mad4b-property-cost-sync')).'">Property Cost Sync</a> &nbsp;|&nbsp; <a href="'.esc_url(admin_url('admin.php?page=mad4b-dynamic-dimensions')).'">Dynamic Dimensions</a></p>';
        echo '<p>Company / Self Provider · Existing JetEngine Properties, Units, Property Rates · no new CPTs.</p>';
        echo '<ol><li>Unit Rate: eligible published Property Rate with linked Unit</li>';
        echo '<li>Property Rate: eligible published Rate with Property scope and no Unit link</li>';
        echo '<li>Unit Direct: indicative Unit Starting From price</li>';
        echo '<li>Property Direct: indicative Property Starting From price</li></ol>';
        echo '<form method="get"><input type="hidden" name="page" value="'.esc_attr(self::PAGE).'">';
        self::field('Property ID','property_id',(string)$pid);
        self::field('Unit ID (optional)','unit_id',$uid?(string)$uid:'');
        self::field('Check-in date','checkin',$day,'date');
        self::field('Nights','nights',(string)absint($_GET['mad4b_layer_nights']??1),'number');
        self::field('Adults','adults',(string)absint($_GET['mad4b_layer_adults']??2),'number');
        self::field('Children','children',(string)absint($_GET['mad4b_layer_children']??0),'number');
        $boardOptions=[''=>'Inherit Property / Cruise meal plan'];
        $terms=get_terms(['taxonomy'=>'board-type','hide_empty'=>false]);
        if(!is_wp_error($terms))foreach($terms as $term)
            $boardOptions[$term->slug]=$term->name;
        self::choice('Meal Plan','board_type',
            sanitize_key((string)($_GET['mad4b_layer_board_type']??'')),$boardOptions);
        echo '<p><button class="button button-primary">Preview price source</button></p></form>';
        // Inputs above use the shared admin field renderer; accept this prefix in preview.
        $pid=absint($_GET['mad4b_layer_property_id']??$_GET['property_id']??0);
        $uid=absint($_GET['mad4b_layer_unit_id']??$_GET['unit_id']??0);
        $day=sanitize_text_field((string)($_GET['mad4b_layer_checkin']??$_GET['checkin']??''));
        if($pid && current_user_can('edit_post',$pid)){
            $args=['property_id'=>$pid,'unit_id'=>$uid,'checkin'=>$day,
                'nights'=>absint($_GET['mad4b_layer_nights']??1),
                'adults'=>absint($_GET['mad4b_layer_adults']??2),
                'children'=>absint($_GET['mad4b_layer_children']??0)];
            $chosenBoard=sanitize_key((string)($_GET['mad4b_layer_board_type']??''));
            if($chosenBoard!=='')$args['board_type']=$chosenBoard;
            $resolution=class_exists('MAD4B_Stay_Secondary_Self_Supplier_V1')
                ? MAD4B_Stay_Secondary_Self_Supplier_V1::resolve($args)
                :new WP_Error('stay_supplier_router_missing');
            $r=is_wp_error($resolution)?$resolution:$resolution['quote'];
            if(is_wp_error($r))echo '<p class="notice notice-warning">Preview: '.esc_html($r->get_error_code()).'</p>';
            else {
                echo '<h2>Price source result</h2>';
                echo '<p><strong>Supplier:</strong> '.esc_html($resolution['selected_supplier'])
                    .' · <strong>Fallback:</strong> '.esc_html($resolution['fallback_reason']).'</p>';
                echo '<p><strong>Selected native source:</strong> '.esc_html($r['selected_source']??'Unpriced').'</p>';
                if($r['price'])echo '<p><strong>Indicative:</strong> '.esc_html($r['price']['amount'].' '.$r['price']['currency']).' / '.esc_html($r['price']['price_unit']).'</p>';
                echo '<p><small>Checkout not authorized · '.esc_html($r['price_status']).' · Base meal plan: '
                    .esc_html($r['meal_base']).' · Requested: '.esc_html($r['requested_board'])
                    .' · Meal inclusion not independently verified</small></p>';
                echo '<pre style="max-width:800px;overflow:auto;background:#fff;padding:12px">'.esc_html(wp_json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)).'</pre>';
            }
            echo '<p><a class="button" href="'.esc_url(get_edit_post_link($pid)).'">Edit Property Direct Price</a> ';
            if($uid&&current_user_can('edit_post',$uid))echo '<a class="button" href="'.esc_url(get_edit_post_link($uid)).'">Edit Unit Direct Price</a> ';
            echo '<a class="button" href="'.esc_url(admin_url('edit.php?post_type=property-rates')).'">Existing Property Rates</a></p>';
        }
        echo '</div>';
    }
    public static function native_shortcut():void {
        if(!current_user_can('commerce_manage_pricing'))return;
        $page=sanitize_key((string)($_GET['page']??''));
        if($page!=='mad4b-pricing-workspace')return;
        echo '<div class="notice notice-info"><p><strong>Accommodation &amp; Unit Pricing</strong> is now integrated into the native Pricing Controls page. ';
        echo '<a href="'.esc_url(admin_url('admin.php?page=dynamic-pricing-controls')).'">Open Pricing Controls</a></p></div>';
    }
    /**
     * A published, owner-reviewed company cost reference is still NOT a bookable
     * supplier Rate. This permission grants editorial visibility in the native
     * Property Rates admin, not cost-admission, pricing, inventory, or checkout.
     */
    public static function owner_self_cost_reference_publishable(int $id):bool {
        if($id<1 || get_post_type($id)!=='property-rates'
          ||get_post_meta($id,'_mad4b_supplier_sheet_quote_unapproved_v1',true)!=='1'
          ||get_post_meta($id,'mad4b_rate_scope_v1',true)!=='property'
          ||get_post_meta($id,'mad4b_rate_price_kind_v1',true)!=='cost'
          ||(int)get_post_meta($id,'prop_related_unit_id',true)!==0
          ||!in_array((string)get_post_meta($id,'prop_price_unit',true),['per_person','per_person_night'],true)
          ||((string)get_post_meta($id,'prop_price_unit',true)==='per_person_night' &&
              (!class_exists('MAD4B_Hotel_Nightly_Cost_Basis_V1',false) ||
               !MAD4B_Hotel_Nightly_Cost_Basis_V1::effective($id)))
          ||get_post_meta($id,'currency',true)!=='USD'
          ||get_post_meta($id,'stop_sale',true)!=='1'
          ||(string)get_post_meta($id,'avilabile_status',true)!=='0'
          ||get_post_meta($id,'_qa_disallow_public_checkout',true)!=='1'
          ||preg_match('/\bQA\s+ONLY\b/i',(string)get_the_title($id))
          ||get_post_meta($id,'_booking_experience_qa_pricing_fixture',true))
          return false;
        $property=(int)get_post_meta($id,'prop_related_property_id',true);
        if($property<1||get_post_type($property)!=='properties')return false;
        $original=get_post_meta($id,'_mad4b_supplier_sheet_proposal_v1',true);
        $approval=get_post_meta($id,'_mad4b_self_provider_owner_cost_approval_v1',true);
        if(!is_array($original)||!is_array($approval)
          ||($original['schema']??'')!=='mad4b.property-wide-rate-proposal.v1'
          ||($original['supplier_contract_verified']??null)!==false
          ||($original['nightly_basis_verified']??null)!==false
          ||($original['cost_receipt_approved']??null)!==false
          ||($original['commercial_activation_allowed']??null)!==false
          ||($approval['contract']??'')!=='mad4b.self-provider-reference-cost-owner-approval.v1'
          ||($approval['owner_authority']??'')!=='explicit_owner_chat_instruction_2026-11-21'
          ||($approval['supplier']??'')!=='self'
          ||($approval['approval_scope']??'')!=='source-matched-reference-cost-only'
          ||($approval['source_sheet_id']??'')!=='1PxrMcF2CuZrRGZ6R-2ZEeuqHXoqL6dT150XkhZk04-c'
          ||($original['source_sheet_id']??'')!==$approval['source_sheet_id']
          ||($approval['source_gid']??null)!==0
          ||($original['source_gid']??null)!==0
          ||($approval['source_tab']??'')!=='Hotels'
          ||($approval['source_cell']??'')!==($original['source_cell']??null)
          ||($approval['source_row']??null)!==(int)($original['source_row']??0)
          ||($approval['property_id']??null)!==$property
          ||($approval['meal_plan']??'')!==($original['meal_plan']??null)
          ||($approval['occupancy']??'')!==($original['occupancy']??null)
          ||($approval['season']??'')!==($original['source_season']??null)
          ||($approval['source_hotel_name']??'')!==($original['source_entity']??null)
          ||($approval['source_price_basis']??'')!=='per_person_as_sheet_listed'
          ||($approval['sheet_snapshot_sha256']??'')!=='d0d4b70a9b73079206bd31a58ef9af1e82e784752f2e421e8948b06d337fc920'
          ||($approval['cost_value_source_approved']??null)!==true
          ||($approval['external_supplier_contract_required']??null)!==false
          ||($approval['nightly_basis_verified']??null)!==false
          ||($approval['native_cost_receipt_signed']??null)!==false
          ||($approval['inventory_verified']??null)!==false
          ||($approval['availability_verified']??null)!==false
          ||($approval['selling_rate_authorized']??null)!==false
          ||($approval['checkout_authorized']??null)!==false
          ||($approval['post_publication_authorized']??null)!==false)
          return false;
        $price=get_post_meta($id,'base_amount',true);
        if(!is_numeric($price)||(float)$price<=0
          ||!hash_equals((string)$approval['price_value_usd'],number_format((float)$price,2,'.','')))
          return false;
        // Bind approval to the immutable source-cell/value/occupancy/meal/season
        // fingerprint. Editing a value or source reference reverts to Draft.
        $expected=hash('sha256',wp_json_encode([
          $approval['source_sheet_id'],0,$approval['source_cell'],
          $approval['source_hotel_name'],$approval['price_value_usd'],
          $approval['occupancy'],$approval['meal_plan'],$approval['season'],
          $approval['sheet_snapshot_sha256']
        ],JSON_UNESCAPED_SLASHES));
        return is_string($approval['source_value_fingerprint_sha256']??null)
          &&hash_equals($expected,$approval['source_value_fingerprint_sha256']);
    }
    public static function prevent_unverified_sheet_publication(array $data,array $postarr):array {
        if(($data['post_type']??'')!=='property-rates' ||
           ($data['post_status']??'')!=='publish')return $data;
        $id=(int)($postarr['ID']??0);
        if($id>0 && (string)get_post_meta($id,'_mad4b_supplier_sheet_quote_unapproved_v1',true)==='1'
          &&!self::owner_self_cost_reference_publishable($id))
           $data['post_status']='draft';
        return $data;
    }
    public static function boot():void {
        add_filter('wp_insert_post_data',[self::class,'prevent_unverified_sheet_publication'],10,2);
        add_action('admin_menu',[self::class,'menu'],105);
        add_action('admin_notices',[self::class,'native_shortcut']);
        add_action('admin_init',[self::class,'boxes']);
        add_action('save_post_properties',[self::class,'save_direct'],900,2);
        add_action('save_post_units',[self::class,'save_direct'],900,2);
        add_action('save_post_property-rates',[self::class,'save_rate'],900,2);
        add_action('rest_api_init',static function(){
            register_rest_route('mad4b-pricing/v1','/stay-layered-preview',[
                'methods'=>'GET',
                'permission_callback'=>static function($r){
                    $id=absint($r->get_param('property_id'));
                    return current_user_can('commerce_manage_pricing')&&$id&&current_user_can('edit_post',$id);
                },
                'callback'=>static function($r){
                    $payload=[];
                    foreach(['property_id','unit_id','checkin','nights','adults','children','board_type'] as $key)
                        if($r->has_param($key))$payload[$key]=$r->get_param($key);
                    $result=class_exists('MAD4B_Stay_Secondary_Self_Supplier_V1')
                        ? MAD4B_Stay_Secondary_Self_Supplier_V1::resolve($payload)
                        :new WP_Error('stay_supplier_router_missing');
                    if(is_wp_error($result))return $result;
                    return rest_ensure_response(array_merge($result['quote'],[
                        'supplier_resolution'=>[
                            'selected_supplier'=>$result['selected_supplier'],
                            'fallback_used'=>$result['fallback_used'],
                            'fallback_reason'=>$result['fallback_reason'],
                            'price_supplier'=>$result['price_supplier'],
                            'checkout_ready'=>false]
                    ]));
                },
            ]);
        });
    }
}
MAD4B_Stay_Layers_Admin_V1::boot();
}
