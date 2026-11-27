<?php
/** Local pending request only. The host registrar owns enrollment and revocation. */
defined('ABSPATH') || exit;
final class MAD4B_Central_Bootstrap_Request {
    const OPTION = 'mad4b_central_owner_enrollment_request_v1';

    public static function permission() {
        if (!current_user_can('manage_options')) {
            return new WP_Error('bootstrap_forbidden', 'Central administrator required.', ['status'=>403]);
        }
        return MAD4B_Authority_Enrollment_Read_Interface::permission();
    }

    public static function submit($input = []) {
        $permission = self::permission();
        if ($permission !== true) return $permission;
        if ($input !== []) return new WP_Error('bootstrap_scope', 'No input accepted.', ['status'=>422]);
        $request = self::exact_request();
        if (is_wp_error($request)) return $request;
        $saved = get_option(self::OPTION, false);
        if ($saved === false) {
            add_option(self::OPTION, $request, '', false);
            $saved = get_option(self::OPTION, false);
        }
        if ($saved !== $request) return new WP_Error('bootstrap_store_conflict','Request could not be verified.',['status'=>409]);
        return ['request'=>$request,'state'=>'REQUEST_RECORDED_LOCALLY','authorization_conferred'=>false];
    }

    private static function exact_request() {
        $identity = MAD4B_Host_V3_Owner_Console::status_data();
        if (!is_array($identity) || ($identity['site_identity_verified'] ?? null) !== true
            || ($identity['company'] ?? null) !== 'mad4b-central'
            || ($identity['environment'] ?? null) !== 'staging'
            || ($identity['site_uuid'] ?? null) !== MAD4B_Host_V3_Owner_Console::SITE) {
            return new WP_Error('bootstrap_identity', 'Central site identity unverified.', ['status'=>409]);
        }
        $request = ['contract'=>'mad4b.central-bootstrap-request.v1','operation'=>'owner.identity.enroll',
                    'company'=>$identity['company'],'environment'=>$identity['environment'],'site_uuid'=>$identity['site_uuid']];
        $request['request_id'] = hash('sha256',wp_json_encode($request, JSON_UNESCAPED_SLASHES));
        return $request;
    }

    public static function local_status() {
        $permission = self::permission();
        if ($permission !== true) return $permission;
        $request = self::exact_request();
        if (is_wp_error($request)) return $request;
        $saved = get_option(self::OPTION, false);
        if ($saved !== false && $saved !== $request)
            return new WP_Error('bootstrap_store_conflict','Request could not be verified.',['status'=>409]);
        return ['state'=>$saved === false?'LOCAL_REQUEST_NOT_RECORDED':'REQUEST_RECORDED_LOCALLY',
            'request_id'=>$saved === false?null:$request['request_id'],'authorization_conferred'=>false];
    }

    private static function end_panel() {
        echo '</section>';
        // The native human panel is constructed by the MU owner's footer
        // script at priority 30. Move only our own server-rendered section.
        // If the optional human panel is absent, use the original page root.
        echo <<<'HTML'
<script>
(function(){
  function place(){
    const panel=document.getElementById('mad4b-central-enrollment-panel');
    const page=document.querySelector('.mad4b-host-v3');
    if(!panel||!page)return;
    const human=page.querySelector('.mad4b-human');
    const intro=human&&human.querySelector('h2');
    if(intro)intro.insertAdjacentElement('afterend',panel);
    else page.prepend(panel);
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',place);
  else place();
})();
</script>
HTML;
    }

    public static function boot() {
        add_action('rest_api_init', static function () {
            register_rest_route('mad4b-host-v3/v1','/owner-enrollment-request', [
                'methods'=>'POST','permission_callback'=>[__CLASS__,'permission'],
                'callback'=>static function ($r) {
                    $args=$r->get_params();
                    unset($args['rest_route'],$args['_wpnonce']);
                    if ($r->get_body() !== '' || $r->get_file_params()) $args['body']=true;
                    return self::submit($args);
                }]);
        });
        add_action('wp_abilities_api_init', static function () {
            wp_register_ability('mad4b/owner-enrollment-request', [
                'label'=>'Request central owner enrollment','description'=>'Record an exact local bootstrap request.',
                'category'=>'mad4b-write','input_schema'=>['type'=>'object','additionalProperties'=>false,'default'=>[]],
                'output_schema'=>['type'=>'object','additionalProperties'=>true],
                'permission_callback'=>[__CLASS__,'permission'],'execute_callback'=>[__CLASS__,'submit'],
                'meta'=>['public'=>false,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'write'],
                         'annotations'=>['readonly'=>false,'idempotent'=>true,'destructive'=>false]]]);
        });
        if (defined('WP_CLI') && WP_CLI) WP_CLI::add_command('mad4b authority request-enrollment', static function ($args,$assoc) {
            $result=self::submit(array_merge($args,$assoc));
            if (is_wp_error($result)) WP_CLI::error($result->get_error_message());
            WP_CLI::line(wp_json_encode($result));
        });
        add_action('admin_footer',static function () {
            if (($_GET['page'] ?? '') !== 'mad4b-host-v3-owner-review' || self::permission() !== true) return;
            // A historical delegation review is not a foundational enrollment request.
            $state = self::local_status();
            // Place this separate, non-authorizing request in the actual Host
            // Authority page, outside the legacy review card that is hidden.
            echo '<section id="mad4b-central-enrollment-panel" class="notice notice-info inline" style="padding:12px 16px;max-width:850px" aria-label="Central owner enrollment"><h3>Foundational owner enrollment</h3>';
            if (is_wp_error($state)) {
                echo '<p class="notice notice-warning">Central enrollment request status unavailable. Technical verification required.</p>';
                self::end_panel();
                return;
            }
            if ($state['state'] === 'REQUEST_RECORDED_LOCALLY') {
                echo '<p class="notice notice-info">Central enrollment request recorded. No signature or authority has been issued. Do not submit again.</p>';
                self::end_panel();
                return;
            }
            echo '<p>Record a foundational enrollment request only. This is separate from the previous delegation review and does not issue approval, a signature, or write authority.</p>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="mad4b_request_owner_enrollment">';
            wp_nonce_field('mad4b_request_owner_enrollment');
            submit_button('Record central enrollment request');
            echo '</form>';
            self::end_panel();
        }, 40);
        add_action('admin_post_mad4b_request_owner_enrollment',static function () {
            check_admin_referer('mad4b_request_owner_enrollment');
            $result=self::submit();
            if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()));
            // Post/Redirect/Get: the destination reads the persisted request state.
            wp_safe_redirect(admin_url('admin.php?page=mad4b-host-v3-owner-review'), 303);
            exit;
        });
    }
}
MAD4B_Central_Bootstrap_Request::boot();
