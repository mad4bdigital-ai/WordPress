<?php
/** Synthetic authority fixtures: unit behavior only; NEVER a real release certificate. */
namespace DynamicFilterSEOBridge\Diagnostics {
    final class BuildIdentity {
        public static function collect(): array { return $GLOBALS['identity']; }
        public static function trustedFirstPartyRelease(array $identity): bool { return !empty($GLOBALS['master_binding']); }
    }
}
namespace {
    final class MAD4B_SCP_Provider_Contracts {
        public static function get_for_version($provider, $version) {
            return $GLOBALS['provider'] ?? array();
        }
    }
    final class MAD4B_SCP_Cross_Plugin_Deployment {
        public static function sources() {
            return $GLOBALS['sources'] ?? array();
        }
    }
    require_once dirname(__DIR__) . '/wp-content/plugins/dynamic-filter-seo-bridge/includes/Runtime/BootGuard.php';
    function check($valid, $msg) {
        if (!$valid) { throw new \RuntimeException($msg); }
    }
    function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$value)); }
    function get_option($key,$default=[]) { return $GLOBALS['boot_state'] ?? $default; }
    function update_option($key,$value,$autoload) {
        check($key === 'etg_dfsb_boot_guard_v1' && $autoload === false, 'unexpected option mutation');
        $GLOBALS['boot_state']=$value;
        $GLOBALS['option_writes']=($GLOBALS['option_writes'] ?? 0)+1;
        return true;
    }
    function current_user_can($cap) { return $cap === 'manage_options' && !empty($GLOBALS['admin']); }
    function wp_die($message,$title='',$args=[]) { throw new \\RuntimeException('HTTP_'.($args['response'] ?? 500)); }
    function check_admin_referer($action) {
        check($action === 'etg_dfsb_retry_full_boot', 'wrong retry nonce scope');
        if (empty($GLOBALS['nonce'])) { throw new \\RuntimeException('NONCE_REJECTED'); }
    }
    function admin_url($path) { return 'https://fixture.invalid/wp-admin/'.$path; }
    function wp_safe_redirect($url) {
        check($url === admin_url('plugins.php?etg_dfsb_boot_retry=1'), 'unexpected redirect');
        throw new \\RuntimeException('FIXTURE_REDIRECT');
    }
    function expect_guard_result(callable $action,string $expected): void {
        try { $action(); } catch (\\RuntimeException $e) {
            check($e->getMessage() === $expected, 'unexpected guard result: '.$e->getMessage());
            return;
        }
        throw new \\RuntimeException('expected guard outcome: '.$expected);
    }
    $digest = str_repeat('b',64);
    $git = str_repeat('a',40);
    $version = '0.4.0-alpha.15-rc.1';
    $GLOBALS['identity'] = [
        'git_sha'=>$git, 'plugin_version'=>$version, 'package_sha256'=>$digest,
        'valid'=>true,'installed_content_valid'=>true,
        'provenance_complete'=>true, 'package_provenance_valid'=>false,
        'exact_build_reason'=>'ok',
    ];
    $GLOBALS['provider'] = [
        'plugin_file'=>'dynamic-filter-seo-bridge/dynamic-filter-seo-bridge.php',
        'version'=>$version, 'archive_sha256'=>$digest, 'require_runtime_integrity'=>true,
    ];
    $GLOBALS['sources'] = ['dynamic-filter-seo-bridge'=>[
        'id'=>'dynamic-filter-seo-bridge',
        'provider_id'=>'dynamic-filter-seo-bridge',
        'plugin_file'=>'dynamic-filter-seo-bridge/dynamic-filter-seo-bridge.php',
        'candidate_source_commit_sha'=>$git, 'source_commit_sha'=>$git,
        'candidate_artifact_version'=>$version, 'artifact_version'=>$version,
        'artifact_sha256'=>$digest,
        'review_state'=>'source_reviewed_artifact_certified',
        'package_certification'=>'certified',
    ]];
    $guard='DynamicFilterSEOBridge\\Runtime\\BootGuard';
    // A legacy environment override may not bypass a missing certificate.
    define('DFSB_FORCE_FULL_BOOT', true);
    check($guard::shouldHold(), 'unsafe forced boot was permitted without receipt');
    check($guard::status()['effective_hold'] && !$guard::status()['release_ready'], 'diagnostics must report missing receipt even with forced flag');
    $executed = false;
    check(!$guard::run(static function () use (&$executed) { $executed = true; }) && !$executed,
        'uncertified release executed boot callback');
    $r=$guard::releaseReadiness();
    check(!$r['ready'] && $r['reason']==='certified_release_receipt_required',
        'missing receipt must deny even with synthetic matching provider');
    check(!$r['package_integrity_valid'] && !$r['provider_certificate_valid'], 'missing receipt must not appear as verified package');
    $GLOBALS['identity']['package_provenance_valid']=true;
    $r=$guard::releaseReadiness();
    check($r['ready'] && !$r['authorizing'], 'matching in-memory mock fixture must be eligible for read-only result');
    check($r['package_integrity_valid'] && $r['provider_certificate_valid'], 'matching package and approval must be reported separately');
    check(!$guard::shouldHold(), 'synthetic matching certificate could not pass guarded override');
    check(!$guard::status()['effective_hold'] && $guard::status()['release_ready'], 'mock diagnostic tracks actual guard');
    $GLOBALS['provider']['archive_sha256']=str_repeat('c',64);
    $r=$guard::releaseReadiness();
    check(!$r['ready'], 'provider SHA mismatch allowed');
    check($r['package_integrity_valid'] && !$r['provider_certificate_valid'], 'certificate mismatch must not misreport package integrity');
    $status=$guard::status();
    check($status['package_integrity_valid'] && !$status['provider_certificate_valid'] && !$status['release_ready'], 'status must distinguish integrity and authority');
    check($guard::shouldHold() && $guard::status()['effective_hold'] && !$guard::status()['boot_ok'], 'diagnostic must reflect revoked/mismatched authority');
    $GLOBALS['provider']['archive_sha256']=$digest;
    $GLOBALS['sources']['dynamic-filter-seo-bridge']['source_commit_sha']=str_repeat('c',40);
    check(!$guard::releaseReadiness()['ready'], 'source SHA mismatch allowed');
    $GLOBALS['sources']['dynamic-filter-seo-bridge']['source_commit_sha']=$git;
    $GLOBALS['sources']['dynamic-filter-seo-bridge']['package_certification']='pending';
    check(!$guard::releaseReadiness()['ready'], 'unapproved source was allowed');
    $GLOBALS['sources']['dynamic-filter-seo-bridge']['package_certification']='certified';
    $GLOBALS['identity']['plugin_version']='0.4.0-alpha.14-local.1';
    check(!$guard::releaseReadiness()['ready'], 'version mismatch was allowed');
    $GLOBALS['identity']['plugin_version']=$version;
    $GLOBALS['provider']=[];
    $GLOBALS['sources']=[];
    $GLOBALS['master_binding']=true;
    $r=$guard::releaseReadiness();
    check($r['ready'] && $r['first_party_release_valid'] && !$r['provider_certificate_valid'], 'verified first-party binding did not substitute provider certificate');
    check($r['release_authority']==='verified_master_release' && !$r['authorizing'], 'boot readiness must not grant write authority');
    check(!$guard::shouldHold(), 'verified master release did not pass boot gate');
    $GLOBALS['master_binding']=false;
    check($guard::shouldHold(), 'missing master binding did not restore hold');
    // The actual admin retry path must preserve capability, nonce and release
    // verification independently. All option effects here are fixture-local.
    $guard::holdOnFirstLoad();
    $held=$GLOBALS['boot_state'];
    $writes=$GLOBALS['option_writes'];
    $GLOBALS['admin']=false; $GLOBALS['nonce']=true; $GLOBALS['master_binding']=true;
    expect_guard_result(static function() use($guard){$guard::retryFullBoot();},'HTTP_403');
    $GLOBALS['admin']=true; $GLOBALS['nonce']=false;
    expect_guard_result(static function() use($guard){$guard::retryFullBoot();},'NONCE_REJECTED');
    $GLOBALS['nonce']=true; $GLOBALS['master_binding']=false;
    expect_guard_result(static function() use($guard){$guard::retryFullBoot();},'HTTP_409');
    check($GLOBALS['option_writes']===$writes && $GLOBALS['boot_state']===$held,'denied retry changed hold state');
    check(!$guard::run(static function(){throw new \\RuntimeException('must not execute');}), 'unverified boot ran');
    check($GLOBALS['option_writes']===$writes,'unverified boot wrote state');
    $GLOBALS['master_binding']=true;
    expect_guard_result(static function() use($guard){$guard::retryFullBoot();},'FIXTURE_REDIRECT');
    check($GLOBALS['option_writes']===$writes+1 && !$GLOBALS['boot_state']['hold'] && $GLOBALS['boot_state']['reason']==='manual_retry', 'verified retry failed to persist expected state');
    check($guard::run(static function(){}),'verified boot callback failed');
    check($GLOBALS['boot_state']['reason']==='boot_ok' && !$GLOBALS['boot_state']['faulted'],'boot success state incorrect');
    $GLOBALS['master_binding']=false;
    check($guard::shouldHold(),'revocation must restore effective hold after success');
    echo "DFSB_RELEASE_AUTHORITY_MOCK_GATES: PASS\n";
}
