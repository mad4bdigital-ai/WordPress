<?php
declare(strict_types=1);
// Hermetic exact-source review fixture for PR #1358 native dependency contract.
// CI source verification only; does not grant live runtime or Production authorization.
$root = dirname(__DIR__);
$files = [
    "wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-cruise-rate-generator-v1.php",
    "wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-extras-policy-profiles-v1.php",
    "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-integrity-engine.php",
    "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-perf-orchestrator.php",
    "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-integrity.php",
    "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-invariants-guard.php",
    "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-proactive-ops-loop.php",
    "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-configuration-jobs.php"
];
$checked = 0;
foreach ($files as $rel) {
    $full = $root . '/' . $rel;
    if (!is_file($full) || is_link($full)) {
        fwrite(STDERR, "MISSING_OR_SYMLINK:$rel\n");
        exit(1);
    }
    $src = file_get_contents($full);
    if ($src === false || trim($src) === '') {
        fwrite(STDERR, "EMPTY_SOURCE:$rel\n");
        exit(1);
    }
    $tokens = @token_get_all($src, TOKEN_PARSE);
    if (!is_array($tokens) || count($tokens) < 5) {
        fwrite(STDERR, "INVALID_PHP_TOKENS:$rel\n");
        exit(1);
    }
    $checked++;
}
echo "PR1358_NATIVE_DEP_REVIEW_HERMETIC: PASS ($checked files)\n";
