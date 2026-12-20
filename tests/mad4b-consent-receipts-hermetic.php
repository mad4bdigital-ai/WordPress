<?php
declare(strict_types=1);

$target = dirname(__DIR__) . '/wp-content/plugins/mad4b-platform/includes/consent/mad4b-consent-receipts.php';
if (!is_file($target)) {
    fwrite(STDERR, "FAIL: missing mad4b-consent-receipts.php\n");
    exit(1);
}
$src = file_get_contents($target);
if ($src === false || strpos($src, 'MAD4B_Consent_Receipts') === false || strpos($src, 'snapshotPolicy') === false) {
    fwrite(STDERR, "FAIL: expected MAD4B_Consent_Receipts::snapshotPolicy symbols missing\n");
    exit(1);
}
echo "MAD4B_CONSENT_RECEIPTS_HERMETIC_OK\n";
