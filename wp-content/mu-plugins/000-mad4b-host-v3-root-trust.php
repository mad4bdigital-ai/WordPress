<?php
/** First-party Root-pinned PUBLIC verifier identity for Central Staging.
 * Source: enrolled 312/313 Root index and signed-read-only Host profile.
 * Does not issue enrollment, a WordPress grant, or any write approval. */
if (!defined("ABSPATH")) return;
if (defined("MAD4B_HOST_V3_PINNED_BINDINGS") ||
    defined("MAD4B_HOST_V3_ORIGINAL312_PUBLIC_B64") ||
    defined("MAD4B_HOST_V3_ORIGINAL313_PUBLIC_B64") ||
    defined("MAD4B_HOST_V3_CENTRAL_DEPLOYMENT_BINDING_SHA256")) {
    if (!defined("MAD4B_HOST_V3_ROOT_TRUST_COLLISION"))
        define("MAD4B_HOST_V3_ROOT_TRUST_COLLISION",true);
    return;
}
define("MAD4B_HOST_V3_PINNED_BINDINGS",array(
    "mad4b-central:staging" => array(
        "company" => "mad4b-central",
        "environment" => "staging",
        "site_uuid" => "e5e64bca-ed62-48d2-b2b3-dff693cd702a",
        "target_host_id" => "hostinger-primary",
        "ssh_principal" => "root@hostinger-primary",
        "host_key_sha256" => "9af6f46c3af330d9e5d60cfb911bef9460b9b39b3b76cc208308fe7bc42986b4",
        "policy_sha256" => "b1618ae617daec19b822fc7e10642775d77c222362465d413ed27270ec523e6a",
        "origin" => "https://tours.dev.mad4b.com"
    ),
));
define("MAD4B_HOST_V3_ORIGINAL312_PUBLIC_B64","OEUZJFoDrSmMFW+kwdcXgsl9MhPdmSI1mm75BRtpJI8=");
define("MAD4B_HOST_V3_ORIGINAL313_PUBLIC_B64","4jwcLgOUf2d/j2uDYbVysCnkSMJW64cXnhMPaeix11Y=");
define("MAD4B_HOST_V3_CENTRAL_DEPLOYMENT_BINDING_SHA256","32749c43cd77b0b070d6987815a627e9221df74ea859ff4580b23f175ccd05d0");
