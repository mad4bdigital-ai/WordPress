<?php
/** Read-only Original305 diagnostic provider. No ticket creation, approval or Host execution. */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_SCP_Original305_Incident_Review',false)) {
final class MAD4B_SCP_Original305_Incident_Review {
    const NS='mad4b-central/v1';
    const PATH='/original305-incident-review';
    const ABILITY='mad4b/original305-readiness-status';
    private static $booted=false;
    private static $owned=null;
    public static function boot() {
        if(self::$booted)return;
        self::$booted=true;
        add_action('wp_abilities_api_init',array(__CLASS__,'register_ability'),45);
        add_action('rest_api_init',array(__CLASS__,'register_routes'),45);
        add_action('admin_menu',array(__CLASS__,'register_admin_page'),95);
        add_action('wp_ajax_mad4b_original305_readiness_status',array(__CLASS__,'ajax_readiness_status'));
        add_filter('site_status_tests',array(__CLASS__,'site_health_tests'));
        add_action('admin_notices',array(__CLASS__,'dashboard_notice'),90);
    }
    public static function can_read() {
        return get_current_user_id()>0 && current_user_can('manage_options')
            && is_callable(array('MAD4B_SCP_Site_Profile','user_is_enrolled'))
            && MAD4B_SCP_Site_Profile::user_is_enrolled(get_current_user_id());
    }
    public static function register_routes() {
        register_rest_route(self::NS,self::PATH.'/status',array('methods'=>WP_REST_Server::READABLE,
            'permission_callback'=>array(__CLASS__,'can_read'),'callback'=>array(__CLASS__,'read_status')));
    }
    public static function read_status($input=null) {
        if(!self::can_read())return new WP_Error('mad4b_original305_read_denied','Enrolled administrator required.');
        return self::status();
    }
    public static function register_ability() {
        if(!function_exists('wp_register_ability')||!function_exists('wp_has_ability')||wp_has_ability(self::ABILITY))return;
        $a=wp_register_ability(self::ABILITY,array('label'=>'Original305 readiness status',
            'description'=>'Read expiring diagnostic telemetry; no ticket, signature, grant or execution.',
            'category'=>'mad4b-read','execute_callback'=>array(__CLASS__,'read_status'),
            'permission_callback'=>array(__CLASS__,'can_read'),
            'input_schema'=>array('type'=>'object','properties'=>array(),'additionalProperties'=>false),
            'output_schema'=>array('type'=>'object','additionalProperties'=>true),
            'meta'=>array('public'=>false,'show_in_rest'=>false,'mcp'=>array('public'=>false,'type'=>'tool','surface'=>'read','non_authorizing'=>true),
                'annotations'=>array('readonly'=>true,'destructive'=>false,'idempotent'=>true))));
        if($a instanceof WP_Ability)self::$owned=$a;
    }
    public static function read_ability_names() {
        if(!function_exists('wp_get_ability')||!(self::$owned instanceof WP_Ability))return array();
        $a=wp_get_ability(self::ABILITY);
        if($a!==self::$owned||$a->get_name()!==self::ABILITY||$a->get_category()!=='mad4b-read')return array();
        $m=$a->get_meta();
        if(($m['public']??null)!==false||($m['show_in_rest']??null)!==false||($m['mcp']['public']??null)!==false||
           ($m['mcp']['surface']??null)!=='read'||($m['mcp']['non_authorizing']??null)!==true||
           ($m['annotations']['readonly']??null)!==true||($m['annotations']['destructive']??null)!==false||
           ($m['annotations']['idempotent']??null)!==true)return array();
        return array($a->get_name());
    }
    /** Host observations are display-only telemetry, never an approval source. */
    private static function runtime_observation() {
        $o=get_option('mad4b_original305_runtime_observation_v1', false);
        $empty=array('state'=>'AWAITING_AUTOMATED_OBSERVATION', 'fresh'=>false,
            'legacy_hold_present'=>null, 'timer_enabled'=>null,
            'original_v8_registry_exact'=>null, 'signed_readiness_admitted'=>false,
            'wordpress_readback_available'=>null, 'wordpress_readback_state'=>null,
            'hold_evidence_consistency_verified'=>null,
            'observation_epoch'=>null, 'next_authorized_step'=>'AUTOMATED_DIAGNOSTICS_PENDING');
        if (!is_array($o) || ($o['contract'] ?? null)!=='mad4b.original305-diagnostic-snapshot.v1') return $empty;
        $observed=$o['observation_epoch'] ?? null;
        $expiry=$o['expires_epoch'] ?? null;
        if (!is_int($observed) || !is_int($expiry) || $expiry<$observed ||
            $expiry-$observed>1200 || $observed>time()+30 || $expiry<=time()) {
            $empty['state']='AUTOMATED_OBSERVATION_EXPIRED';
            return $empty;
        }
        foreach (array('legacy_hold_present','timer_enabled','original_v8_registry_exact','signed_readiness_admitted') as $key) {
            if (!isset($o[$key]) || !is_bool($o[$key])) return $empty;
        }
        $wp_states=array('SIGNED_LEASE_CURRENT','SIGNED_LEASE_EXPIRED_OR_UNADMITTED',
            'SIGNED_LEASE_ABSENT','WPCLI_READ_FAILED','WPCLI_OUTPUT_INVALID');
        $wp_state=$o['wordpress_readback_state'] ?? null;
        $wp_available=$o['wordpress_readback_available'] ?? null;
        if (!is_string($wp_state) || !in_array($wp_state,$wp_states,true) ||
            !is_bool($wp_available) ||
            $wp_available !== in_array($wp_state, array('SIGNED_LEASE_CURRENT',
                'SIGNED_LEASE_EXPIRED_OR_UNADMITTED','SIGNED_LEASE_ABSENT'), true) ||
            ($o['hold_evidence_consistency_verified'] ?? null) !== true ||
            (!$wp_available && $o['signed_readiness_admitted']===true)) {
            $empty['state']='AUTOMATED_OBSERVATION_EVIDENCE_INCOMPLETE';
            return $empty;
        }
        $states=array('LEGACY_AMBIGUOUS_WRITE_HOLD_NEEDS_GOVERNED_RECONCILIATION',
            'SIGNED_HOST_READINESS_ACCEPTED','NO_CURRENT_SIGNED_READINESS',
            'ORIGINAL_REGISTRY_CHANGED_HOLD','INCIDENT_EVIDENCE_INVALID_OR_UNAVAILABLE',
            'ORIGINAL305_WORDPRESS_READBACK_UNAVAILABLE');
        if (!in_array($o['state'] ?? '', $states, true)) return $empty;
        return array('state'=>$o['state'],'fresh'=>true,
            'legacy_hold_present'=>$o['legacy_hold_present'],
            'timer_enabled'=>$o['timer_enabled'],
            'original_v8_registry_exact'=>$o['original_v8_registry_exact'],
            'signed_readiness_admitted'=>$o['signed_readiness_admitted'],
            'wordpress_readback_available'=>$wp_available,
            'wordpress_readback_state'=>$wp_state,
            'hold_evidence_consistency_verified'=>true,
            'observation_epoch'=>$observed,
            'next_authorized_step'=>($o['legacy_hold_present'] ?
                'FIRSTPARTY_ORIGINAL_MASTER_INCIDENT_REVIEW_REQUIRED' :
                'NORMAL_FIRSTPARTY_AUTOMATIC_RENEWAL_POLICY'));
    }

    public static function status() {
        $obs=self::runtime_observation();
        $signed=false;
        if (class_exists('MAD4B_Original_Native_Operation_Providers_V1', false) &&
            method_exists('MAD4B_Original_Native_Operation_Providers_V1', 'legacy_admitted')) {
            $signed=MAD4B_Original_Native_Operation_Providers_V1::legacy_admitted(
                'host.source.release','host','host.source.ref.v1') === true;
        }
        return array('contract'=>'mad4b.original305-incident-review-rest.v2',
            'ability'=>self::ABILITY,'ticket_engine_ready'=>false,'ticket_review_route_available'=>false,
            'observation'=>$obs,'wordpress_original_signed_readiness_admitted'=>$signed,
            'review_workflow'=>'AUTOMATIC_MONITORING_WITH_GOVERNED_EXCEPTION',
            'original_master_signed_approval_issued'=>false,
            'host_source_request_independently_verified_here'=>false,
            'incident_closed'=>false,'timer_enabled_by_this_route'=>false,
            'host_release_authorized'=>false);
    }

    /** Site Health is deliberately based on source-backed observations only.
     *  A stale or missing report never becomes a green readiness claim.
     */
    public static function operational_health() {
        $status=self::status();
        $obs=$status['observation'];
        if (($obs['fresh'] ?? false)!==true) {
            return array('status'=>'critical','code'=>'ORIGINAL305_OBSERVATION_STALE',
                'description'=>'The first-party Host diagnostic observation is missing or expired. The signed-readiness state cannot be trusted until automatic monitoring recovers.');
        }
        if (($obs['legacy_hold_present'] ?? null)===true) {
            return array('status'=>'critical','code'=>'ORIGINAL305_HISTORICAL_HOLD',
                'description'=>'A historical ambiguous signed write remains held. Automatic monitoring continues, but automatic signing is blocked by the HOLD until the original incident authority approves reconciliation.');
        }
        if (($obs['wordpress_readback_available'] ?? null)!==true) {
            return array('status'=>'critical','code'=>'ORIGINAL305_WORDPRESS_READBACK_UNAVAILABLE',
                'description'=>'Original305 Host diagnostics are current, but independent WordPress signature readback was unavailable. The signed readiness state is not proven.');
        }
        if (($obs['original_v8_registry_exact'] ?? null)!==true) {
            return array('status'=>'critical','code'=>'ORIGINAL305_REGISTRY_MISMATCH',
                'description'=>'The enrolled original Host Provider Registry does not match the independently observed first-party source.');
        }
        if (($obs['timer_enabled'] ?? null)!==true ||
            ($status['wordpress_original_signed_readiness_admitted'] ?? null)!==true ||
            ($obs['signed_readiness_admitted'] ?? null)!==true ||
            ($obs['state'] ?? '')!=='SIGNED_HOST_READINESS_ACCEPTED') {
            return array('status'=>'critical','code'=>'ORIGINAL305_SIGNED_READINESS_NOT_ACTIVE',
                'description'=>'Signed readiness is not currently admitted by WordPress and independently observed as active with the original signing timer enabled.');
        }
        return array('status'=>'good','code'=>'ORIGINAL305_SIGNED_READINESS_HEALTHY',
            'description'=>'Original305 signed readiness is currently admitted, independently observed, and the original renewal timer is enabled. No Host release permission is implied.');
    }

    public static function site_health_tests($tests) {
        if (!is_array($tests)) return $tests;
        if (!isset($tests['direct']) || !is_array($tests['direct'])) $tests['direct']=array();
        $tests['direct']['mad4b_original305_readiness']=array(
            'label'=>'MAD4B Original305 signed readiness',
            'test'=>array(__CLASS__, 'site_health_result'));
        return $tests;
    }

    public static function site_health_result() {
        $health=self::operational_health();
        $url=admin_url('tools.php?page=mad4b-original305-incident-review');
        return array('label'=>'MAD4B Original305 signed readiness',
            'status'=>$health['status'],
            'badge'=>array('label'=>'Security','color'=>$health['status']==='good'?'blue':'red'),
            'description'=>'<p>'.esc_html($health['description']).'</p>',
            'actions'=>'<p><a href="'.esc_url($url).'">View automatic Original305 diagnostics</a></p>',
            'test'=>'mad4b_original305_readiness');
    }

    /** Show one bounded dashboard notice, not a site-wide alert on every page. */
    public static function dashboard_notice() {
        if (!self::can_read() || !is_array(get_option('mad4b_original305_runtime_observation_v1',false))) return;
        global $pagenow;
        if ($pagenow!=='index.php') return;
        $health=self::operational_health();
        if ($health['status']==='good') return;
        echo '<div class="notice notice-error"><p><strong>Original305: '
            .esc_html($health['code']).'</strong> — '.esc_html($health['description'])
            .' <a href="'.esc_url(admin_url('tools.php?page=mad4b-original305-incident-review'))
            .'">Automatic diagnostics</a></p></div>';
    }

    /** Authenticated same-origin admin status; never creates an approval or Host operation. */
    public static function ajax_readiness_status() {
        if (!self::can_read()) {
            wp_send_json_error(array('code'=>'mad4b_original305_admin_required',
                'message'=>'A WordPress administrator is required.'),403);
            return;
        }
        if (!check_ajax_referer('mad4b_original305_readiness_status','_ajax_nonce',false)) {
            wp_send_json_error(array('code'=>'mad4b_original305_nonce_invalid',
                'message'=>'Refresh the WordPress administration page.'),403);
            return;
        }
        nocache_headers();
        wp_send_json_success(self::status(),200);
    }

    public static function register_admin_page() {
        if(!self::can_read())return;
        add_management_page('Original305 automatic readiness', 'Original305 readiness',
            'manage_options', 'mad4b-original305-incident-review', array(__CLASS__, 'render_admin'));
    }
    public static function render_admin() {
        if (!self::can_read()) wp_die('Administrator required');
        $nonce=wp_create_nonce('mad4b_original305_readiness_status');
        $url=add_query_arg(array(
            'action'=>'mad4b_original305_readiness_status',
            '_ajax_nonce'=>$nonce,
        ),admin_url('admin-ajax.php'));
        echo '<div class="wrap"><h1>Original305 — Automatic Readiness</h1>';
        echo '<p>Automatic monitoring and recovery guidance. This page does not approve tickets or issue signatures.</p>';
        echo '<div class="notice notice-info inline"><p><strong>Next step</strong> — <span id="mad4b-o305-next" aria-live="polite">Checking current evidence…</span></p><p id="mad4b-o305-responsibility">No manual input is required for monitoring.</p></div>';
        echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page=mad4b-approval-decisions')).'">Open Approval Decisions</a> <a class="button" href="'.esc_url(admin_url('admin.php?page=mad4b-remote-operations')).'">Open Remote Operations</a></p>';
        echo '<p class="description">Approval Decisions handles eligible administrative tickets. Historical incident adjudication is independent; this page does not clear a HOLD.</p>';
        echo '<table class="widefat striped" style="max-width:850px"><tbody>';
        foreach (array('state'=>'Readiness status','signed'=>'Verified WordPress signed lease',
            'registry'=>'Original Registry V8','hold'=>'Historical signed-write HOLD',
            'holdproof'=>'Incident HOLD file proof','wpread'=>'WordPress independent readback',
            'timer'=>'Original renewal timer','observed'=>'Last Host observation') as $id=>$label) {
            echo '<tr><th style="width:270px">'.esc_html($label).'</th><td id="mad4b-o305-'.esc_attr($id).'">Checking…</td></tr>';
        }
        echo '</tbody></table><p id="mad4b-o305-message" role="status" aria-live="polite">Automatic status check in progress.</p>';
        echo '<p><strong>Authority boundary:</strong> confirmed transient delivery errors recover through the original signed-readiness supervisor. An unverified historical HOLD cannot be automatically approved, signed or removed by this dashboard. Independent original Master authority is required for that exception.</p></div>';
        $script=<<<'JS'
(function(){'use strict';
const endpoint=__URL__;
const put=(field,value)=>{const el=document.getElementById('mad4b-o305-'+field);if(el)el.textContent=String(value);};
const note=document.getElementById('mad4b-o305-message');
const booleanText=(v,yes,no)=>v===true?yes:v===false?no:'Not yet verified';
let busy=false;
async function refresh(){if(busy || document.hidden)return;busy=true;
try{const response=await fetch(endpoint,{method:'GET',credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}});
if(!response.ok)throw new Error('Authenticated status unavailable ('+response.status+')');
const envelope=await response.json();
if(!envelope||envelope.success!==true||!envelope.data)throw new Error('Invalid authenticated status response');
const data=envelope.data,state=data.observation||{};
put('state',state.fresh?state.state:'Waiting for fresh Host diagnostics');
put('signed',booleanText(data.wordpress_original_signed_readiness_admitted,'Accepted','Not accepted'));
put('registry',booleanText(state.original_v8_registry_exact,'Exact first-party V8 verified','Mismatch — hold'));
put('hold',booleanText(state.legacy_hold_present,'Active — requires original incident authority','Not present'));
put('holdproof',booleanText(state.hold_evidence_consistency_verified,'Source bytes verified','Evidence missing or inconsistent'));
put('wpread',state.fresh&&state.wordpress_readback_available===true?state.wordpress_readback_state:
    state.fresh?'Independent WordPress readback unavailable':'Waiting for fresh Host observation');
put('timer',state.legacy_hold_present===true&&state.timer_enabled===true?'Enabled — signing blocked by HOLD':booleanText(state.timer_enabled,'Enabled','Disabled'));
let next='Wait for a fresh Host observation.',responsibility='System / technical operator — no new owner review requested.';
if(state.fresh===true){
 if(state.legacy_hold_present===true){
  next=state.original_v8_registry_exact===false?'Reconcile the original Registry source and obtain independent incident review.':'Obtain independent review of the exact historical incident.';
  responsibility='Original incident authority / technical operator. A WordPress ticket alone cannot clear this HOLD.';
 }else if(state.original_v8_registry_exact!==true){next='Verify the enrolled Registry against its approved source.';}
 else if(state.wordpress_readback_available!==true){next='Restore independent WordPress readback.';}
 else if(data.wordpress_original_signed_readiness_admitted!==true||state.signed_readiness_admitted!==true){next='Restore verified signed readiness through the original renewal policy.';}
 else if(state.timer_enabled!==true){next='Review the original renewal timer configuration.';}
 else{next='Signed readiness verified; continue normal automatic monitoring.';responsibility='System — readiness is not a release grant.';}
}
put('next',next);put('responsibility',responsibility);
put('observed',state.fresh && Number.isInteger(state.observation_epoch)?new Date(state.observation_epoch*1000).toLocaleString():'No fresh Host observation');
if(note)note.textContent=state.legacy_hold_present===true?'Historical safety hold remains in effect. Automatic diagnostics continue; no approval is forged.':
(state.fresh?'Automatic observation is current. Signed renewals depend on the original provider policy.':'Awaiting automatic Host observation; no user action needed for diagnostics.');
}catch(e){put('next','Current status unavailable. Refresh or re-authenticate.');put('responsibility','No approval or recovery action is inferred from a failed status check.');if(note)note.textContent='Automatic status check unavailable: '+e.message;}
finally{busy=false;}}
refresh();window.setInterval(refresh,60000);
})();
JS;
        $script=str_replace('__URL__',wp_json_encode($url),$script);
        wp_enqueue_script('wp-api-fetch');
        wp_add_inline_script('wp-api-fetch',$script,'after');
    }

}
}
