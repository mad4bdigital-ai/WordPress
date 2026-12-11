<?php
/** Run the actual consumer against provider-present and provider-absent cases. */
require dirname(__DIR__).'/includes/RequestAdvancePayments.php';
use Commerce\Composition\RequestAdvancePayments;
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
ck(!RequestAdvancePayments::pickupProviderFormMatches(6),'absent provider does not authorize pickup');
if(($argv[1]??'')==='missing-constant'){
 class MAD4B_Booking_Pickup_Fields {}
 ck(!RequestAdvancePayments::pickupProviderFormMatches(6),'missing provider identity denied');exit;
}
if(true){class MAD4B_Booking_Pickup_Fields {const FORM_ID=42;}}
ck(RequestAdvancePayments::pickupProviderFormMatches(42),'native provider identity admitted');
ck(!RequestAdvancePayments::pickupProviderFormMatches(6),'historical ID not independently admitted');
ck(!RequestAdvancePayments::pickupProviderFormMatches(0),'invalid form denied');
