<?php
/** Synthetic authority fixtures: unit behavior only; NEVER a real release certificate. */
namespace DynamicFilterSEOBridge\Diagnostics {
    final class BuildIdentity {
        public static function collect(): array { return $GLOBALS['identity']; }
        public static function trustedFirstPartyRelease(array $identity): bool { throw new \RuntimeException('runtime consulted host release evidence'); }
    }
}
namespace {
    // No Control Plane classes exist in this fixture. Any call to the
    // historical host evidence accessor fails the test.
    require_once dirname(__DIR__) . '/wp-content/plugins/dynamic-filter-seo-bridge/includes/Runtime/BootGuard.php';
    function check($valid, $msg) {
        if (!$valid) { throw new \RuntimeException($msg); }
    }
    function add_action($hook,$callback) {}
    function wp_json_encode($value) { return json_encode($value); }
    function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$value)); }
    function get_option($key,$default=[]) { return $GLOBALS['boot_state'] ?? $default; }
    function update_option($key,$value,$autoload) {
        check($key === 'etg_dfsb_boot_guard_v1' && $autoload === false, 'unexpected option mutation');
        $GLOBALS['boot_state']=$value;
        $GLOBALS['option_writes']=($GLOBALS['option_writes'] ?? 0)+1;
        return true;
    }
    function current_user_can($cap) { return $cap === 'manage_options' && !empty($GLOBALS['admin']); }
    function wp_die($message,$title='',$args=[]) { throw new \RuntimeException('HTTP_'.($args['response'] ?? 500)); }
    function check_admin_referer($action) {
        check($action === 'etg_dfsb_retry_full_boot', 'wrong retry nonce scope');
        if (empty($GLOBALS['nonce'])) { throw new \RuntimeException('NONCE_REJECTED'); }
    }
    function admin_url($path) { return 'https://fixture.invalid/wp-admin/'.$path; }
    function wp_safe_redirect($url) {
        check($url === admin_url('plugins.php?etg_dfsb_boot_retry=1'), 'unexpected redirect');
        throw new \RuntimeException('FIXTURE_REDIRECT');
    }
    function expect_guard_result(callable $action,string $expected): void {
        try { $action(); } catch (\RuntimeException $e) {
            check($e->getMessage() === $expected, 'unexpected guard result: '.$e->getMessage());
            return;
        }
        throw new \RuntimeException('expected guard outcome: '.$expected);
    }
    $GLOBALS['identity'] = [
        'valid'=>true, 'installed_content_valid'=>true, 'provenance_complete'=>true,
        'package_provenance_valid'=>false, 'exact_build_reason'=>'ok',
    ];
    $guard='DynamicFilterSEOBridge\\Runtime\\BootGuard';
    $main=file_get_contents(dirname(__DIR__).'/wp-content/plugins/dynamic-filter-seo-bridge/dynamic-filter-seo-bridge.php');
    check(strpos($main,"register_activation_hook(")===false, 'activation must not create a second approval hold');
    check(strpos($main,'$guard::shouldHold()')!==false && strpos($main,'$guard::run(')!==false, 'entrypoint must retain guarded runtime boot');
    $guard::register('build-a');
    $r=$guard::releaseReadiness();
    check($r['ready'] && $r['package_integrity_valid'] && !$r['authorizing'], 'valid installed package must boot without release evidence');
    check(!$r['release_evidence_checked'] && !$r['first_party_release_valid'] && !$r['provider_certificate_valid'], 'runtime cannot claim release certification');
    check(!class_exists('MAD4B_SCP_Provider_Contracts') && !class_exists('MAD4B_SCP_Cross_Plugin_Deployment'), 'fixture must be standalone');
    check(!$guard::shouldHold(), 'first load must not require manual activation');
    $guard::holdOnFirstLoad('activation');
    check(!$guard::shouldHold(), 'legacy activation-only hold should not block');
    check($guard::run(static function(){}), 'first boot failed');
    check($guard::status()['boot_ok'], 'successful boot not reported');
    $writes=$GLOBALS['option_writes'];
    check($guard::run(static function(){}), 'healthy repeat failed');
    check($GLOBALS['option_writes']===$writes, 'healthy repeat must not write identical state');
    foreach (['valid','installed_content_valid','provenance_complete'] as $field) {
        $GLOBALS['identity'][$field]=false;
        check($guard::shouldHold() && $guard::status()['effective_hold'], 'invalid local integrity admitted: '.$field);
        check(!$guard::run(static function(){throw new \RuntimeException('must not execute');}), 'invalid package executed callback');
        $GLOBALS['identity'][$field]=true;
    }
    $GLOBALS['identity']['exact_build_reason']='detached_provenance_conflict';
    check($guard::shouldHold(), 'contradictory evidence admitted');
    $GLOBALS['identity']['exact_build_reason']='ok';
    $guard::holdOnFirstLoad('operator_hold');
    check($guard::shouldHold(), 'explicit operator hold lost');
    check(!$guard::run(static function(){throw new \RuntimeException('must not execute');}), 'explicit hold bypassed');
    $held=$GLOBALS['boot_state'];$writes=$GLOBALS['option_writes'];
    $GLOBALS['admin']=false; $GLOBALS['nonce']=true;
    expect_guard_result(static function() use($guard){$guard::retryFullBoot();},'HTTP_403');
    $GLOBALS['admin']=true; $GLOBALS['nonce']=false;
    expect_guard_result(static function() use($guard){$guard::retryFullBoot();},'NONCE_REJECTED');
    $GLOBALS['nonce']=true; $GLOBALS['identity']['installed_content_valid']=false;
    expect_guard_result(static function() use($guard){$guard::retryFullBoot();},'HTTP_409');
    check($GLOBALS['option_writes']===$writes && $GLOBALS['boot_state']===$held,'denied retry changed state');
    $GLOBALS['identity']['installed_content_valid']=true;
    expect_guard_result(static function() use($guard){$guard::retryFullBoot();},'FIXTURE_REDIRECT');
    check($guard::run(static function(){}), 'authorized guarded retry failed');
    check(!$guard::run(static function(){throw new \RuntimeException('runtime fault');}), 'runtime fault reported as success');
    check($guard::shouldHold() && $guard::status()['faulted'], 'same-build fault must persist');
    define('DFSB_FORCE_FULL_BOOT', true);
    check($guard::shouldHold() && !$guard::status()['force_full_boot_effective'], 'legacy force flag bypassed fault');
    check(!$guard::run(static function(){throw new \RuntimeException('must not execute');}), 'faulted build reran');
    $guard::register('build-b');
    check(!$guard::shouldHold(), 'new build must get guarded first attempt');
    check($guard::run(static function(){}), 'healthy update failed');
    check($guard::status()['boot_ok'] && !$guard::status()['faulted'], 'new build did not recover');
    echo "DFSB_NATIVE_RUNTIME_LIFECYCLE: PASS\n";
}
