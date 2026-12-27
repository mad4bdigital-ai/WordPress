<?php
/**
 * Module Name: MAD4B Company Credential Receipts
 * Description: Site-local read-only view of delegated credentials and verified dataset provenance.
 * Version: 0.1.0
 */
if(!defined('ABSPATH'))exit;
final class MAD4B_Company_Credential_Received {
    const CONTRACT='mad4b.company-credential-received.v1';
    const CAP='mad4b_manage_company_operations';
    public static function boot():void {
        add_action('admin_menu',[__CLASS__,'menu'],94);
        add_action('rest_api_init',[__CLASS__,'routes']);
        add_action('wp_abilities_api_init',[__CLASS__,'abilities'],59);
    }
    public static function can():bool {
        return current_user_can(self::CAP)||current_user_can('manage_options')||
            (defined('WP_CLI')&&WP_CLI===true&&PHP_SAPI==='cli');
    }
    public static function status():array {
        $profile=(array)get_option('mad4b_scp_site_profile_v2',[]);
        $proof=(array)get_option('mad4b_maxmind_delegated_update_v1',[]);
        $option=(array)get_option('woocommerce_maxmind_geolocation_settings',[]);
        $items=[];
        if(($proof['contract']??'')==='mad4b.geolite-delegated-update.v1'&&
           ($proof['site_uuid']??'')===($profile['site_uuid']??'')){
            $db=class_exists('WC_Geolocation')?WC_Geolocation::get_local_database_path():'';
            $age=time()-(int)($proof['verified_at']??0);
            $matches=is_string($db)&&is_readable($db)&&
                preg_match('/^[a-f0-9]{64}$/D',(string)($proof['sha256']??''))&&
                hash_equals((string)$proof['sha256'],hash_file('sha256',$db));
            $source=(string)($proof['source_site_uuid']??'');
            $verified=$age>=0&&$age<=2*HOUR_IN_SECONDS&&
                !empty($proof['origin_license_present'])&&!empty($proof['origin_updater_pending'])&&
                empty($proof['local_download_key_shared'])&&$matches&&empty($option['license_key']);
            $items[]=['provider_id'=>'woocommerce_maxmind_geolite2',
                'mode'=>'managed_dataset','source_site_uuid'=>$source,
                'target_site_uuid'=>(string)($profile['site_uuid']??''),
                'state'=>$verified?'DATASET_PROVENANCE_VERIFIED':'SOURCE_PROOF_STALE_OR_UNVERIFIED',
                'proof_age_seconds'=>max(0,$age),'local_database_verified'=>(bool)$matches,
                'vendor_key_present_locally'=>!empty($option['license_key']),
                'vendor_key_transferred'=>false,
                'central_grant_state'=>'not_attested_locally',
                'scope'=>'company_local_only'];
        }
        return ['contract'=>self::CONTRACT,'site_uuid'=>(string)($profile['site_uuid']??''),
            'items'=>$items,'total'=>count($items),'plaintext_credential_returned'=>false,
            'central_grant_state_requires_central_readback'=>true];
    }
    public static function routes():void {
        register_rest_route('mad4b-company-credentials/v1','/received',[
           'methods'=>'GET','callback'=>static fn()=>rest_ensure_response(self::status()),
           'permission_callback'=>static fn()=>self::can()]);
    }
    public static function abilities():void {
        if(!function_exists('wp_register_ability'))return;
        if(function_exists('wp_has_ability')&&wp_has_ability('mad4b/company-credential-received'))return;
        wp_register_ability('mad4b/company-credential-received',[
            'label'=>'Read Site-Local Credential Receipt','description'=>'Site-local, no secret values or other companies.','category'=>'mad4b-read',
            'execute_callback'=>static fn($input)=>self::status(),
            'permission_callback'=>static fn()=>self::can(),
            'input_schema'=>['type'=>'object','properties'=>[],'required'=>[], 'additionalProperties'=>false],
            'output_schema'=>['type'=>'object','additionalProperties'=>true],
            'meta'=>['public'=>false,'show_in_rest'=>false,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],
                     'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]],
        ]);
    }
    public static function menu():void {
        add_submenu_page('mad4b-company','Managed Credentials','Managed Credentials',
           self::CAP,'mad4b-company-managed-credentials',[__CLASS__,'render']);
    }
    public static function render():void {
        if(!self::can())wp_die('Forbidden',403);
        $s=self::status();
        echo '<div class="wrap"><h1>Company Managed Credentials</h1>';
        echo '<p>Read-only verification of centrally managed provider resources for this exact company site. No credential values are shown or stored on this screen.</p>';
        if(class_exists('MAD4B_Secure_Credential_Envelope')){
            $identity=MAD4B_Secure_Credential_Envelope::public_status();
            echo '<p><strong>Site-bound recipient identity:</strong> '.esc_html((string)($identity['state']??'UNAVAILABLE')).
                ' &nbsp; <strong>Public-key fingerprint:</strong> <code>'.esc_html(substr((string)($identity['public_key_fingerprint']??''),0,16)).'</code>'.
                ' &nbsp; <strong>Actual vendor key materialization:</strong> Not enabled.</p>';
        }
        echo '<table class="widefat striped"><thead><tr><th>Provider</th><th>Mode</th><th>Proof</th><th>Dataset validated</th><th>Vendor key copied</th></tr></thead><tbody>';
        foreach($s['items'] as $r){echo '<tr><td>'.esc_html($r['provider_id']).'</td><td>'.esc_html($r['mode']).
           '</td><td>'.esc_html($r['state']).'</td><td>'.(!empty($r['local_database_verified'])?'Yes':'No').
           '</td><td>No</td></tr>';}
        if(empty($s['items']))echo '<tr><td colspan="5">No validated centrally managed credential resources were found on this site.</td></tr>';
        echo '</tbody></table>';
        if(class_exists('MAD4B_Credential_Provider_Adapters')){
            $qual=MAD4B_Credential_Provider_Adapters::qualification();
            $pre=MAD4B_Credential_Provider_Adapters::rotation_preflight();
            $stages=MAD4B_Credential_Provider_Adapters::staging_status();
            $audit=MAD4B_Credential_Provider_Adapters::audit_status();
            echo '<h2>Provider qualification (read-only)</h2><p>A registered plugin is not proof of a verified vendor account or permission to copy a credential.</p>';
            echo '<table class="widefat striped"><thead><tr><th>Provider</th><th>Evidence state</th><th>SMTP sandbox auth</th><th>Production secret installation</th></tr></thead><tbody>';
            foreach((array)($qual['providers']??[]) as $name=>$q){
                echo '<tr><td>'.esc_html((string)$name).'</td><td>'.esc_html((string)($q['state']??'UNVERIFIED')).
                     '</td><td>'.esc_html((string)($q['sandbox_smtp_auth_protocol_state']??'Not applicable')).
                     '</td><td>Not enabled</td></tr>';
            }
            echo '</tbody></table><p>SMTP sandbox results come from 127.0.0.1 only; they do not verify the real email provider or activate a mail connection.</p>';
            echo '<h2>Encrypted staging integrity</h2>';
            echo '<p><strong>Stage records:</strong> '.(int)($stages['total']??0).
               ' &nbsp; <strong>Unexpected private files:</strong> '.(int)($pre['unexpected_private_stage_files']??0).
               ' &nbsp; <strong>Missing or corrupted staged files:</strong> '.(int)($pre['cipher_mismatch_or_missing_stage_files']??0).
               ' &nbsp; <strong>Blocked active stages:</strong> '.(int)($pre['blocking_stage_count']??0).
               ' &nbsp; <strong>Recipient rotation preflight:</strong> '.(!empty($pre['recipient_private_key_rotation_safe'])?'PASS':'BLOCKED').'</p>';
            echo '<p><strong>Recorded stage lifecycle events:</strong> '.(int)($audit['events_total']??0).
                ' &nbsp; <strong>Valid embedded audit stages:</strong> '.(int)($audit['embedded_audit_valid_stage_count']??0).
                ' &nbsp; <strong>Invalid embedded audit stages:</strong> '.(int)($audit['embedded_audit_invalid_stage_count']??0).
                ' &nbsp; <strong>Legacy stages without embedded receipts:</strong> '.(int)($audit['legacy_pre_audit_stage_count']??0).
                '. Audit logs contain no plaintext credentials; test-only canaries do not activate a vendor account.</p>';
        }
        echo '<p>Grant approval, expiry and revocation are managed by the central platform. A recent data receipt is not proof that a grant has not subsequently been revoked.</p></div>';
    }
}
MAD4B_Company_Credential_Received::boot();
