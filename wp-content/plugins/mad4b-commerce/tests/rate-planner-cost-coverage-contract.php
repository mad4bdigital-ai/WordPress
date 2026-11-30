<?php
/** Standalone regression checks for nonbinding supplier cost estimates. */
define('ABSPATH', __DIR__);
function add_action(...$args): void {}
function add_filter(...$args): void {}
require dirname(__DIR__).'/legacy-mu-tree/shared-product-core/pricing/rate-planner.php';
function verify($condition, string $message): void {
    if (!$condition) {fwrite(STDERR, "FAIL: $message\n");exit(1);}
}
foreach (['hotel'=>true,'cruise'=>true,'sleeper_train'=>false,'restaurant'=>false,'conference_hall'=>false] as $kind=>$expected)
    verify(MAD4B_Rate_Planner::accommodationStageKind($kind)===$expected,"accommodation stage classification $kind");
// Cruise is accommodation but must not consume hotel room-night pricing.
verify(!MAD4B_Rate_Planner::hotelStayStageEligible('cruise','property-rates','per_room_night',true),'cruise retains native cabin pricing');
foreach (['hotel'=>true,'restaurant'=>false,'conference_hall'=>false,'cafe'=>false,'cruise'=>false,'sleeper_train'=>false] as $kind=>$expected)
    verify(MAD4B_Rate_Planner::hotelStayStageEligible($kind,'property-rates','per_room_night',true)===$expected,"hotel stage eligibility $kind");
verify(!MAD4B_Rate_Planner::hotelStayStageEligible('hotel','property-rates','per_room_night',false),'receipt required');
verify(!MAD4B_Rate_Planner::hotelStayStageEligible('hotel','transport-rates','per_room_night',true),'rate source required');
verify(!MAD4B_Rate_Planner::hotelStayStageEligible('hotel','property-rates','per_meal',true),'hotel units required');
$cases = [
    ['10.50','per_stay',3,'10.50'],
    ['10.50','per_room_night',3,'31.50'],
    ['10.50','per_person_night',3,'63.00'],
    ['10.50','per_person',3,'21.00'],
    ['10.50','per_cabin_night',3,null],
    ['10.50','unknown',3,null],
    ['10.50','per_room_night',0,null],
    ['10000000','per_stay',3,null],
];
foreach ($cases as [$amount,$unit,$nights,$expected])
    verify(MAD4B_Rate_Planner::stageStayCost($amount,$unit,$nights)===$expected,"stay cost $unit/$nights");
$partial=MAD4B_Rate_Planner::componentCostCoverage([
    ['key'=>'hotel','cost'=>'63.00','currency'=>'USD'],
    ['key'=>'transport','cost'=>null,'currency'=>null],
]);
verify($partial['status']==='partial_costs' && $partial['known_cost_subtotal']==='63.00' && !$partial['checkout_ready'],'partial costs');
$duplicates=MAD4B_Rate_Planner::componentCostCoverage([
 ['key'=>'hotel','cost'=>'10.00','currency'=>'USD'],
 ['key'=>'hotel#1','cost'=>null,'currency'=>null],
 ['key'=>'hotel','cost'=>'20.00','currency'=>'USD'],
 ['key'=>'hotel#2','cost'=>'30.00','currency'=>'USD'],
]);
verify($duplicates['known_count']===3 && $duplicates['total_count']===4 && count($duplicates['missing'])===1 && $duplicates['known_cost_subtotal']==='60.00','duplicate keys preserve every component');
$mixed=MAD4B_Rate_Planner::componentCostCoverage([
    ['cost'=>'10.00','currency'=>'USD'],['cost'=>'20.00','currency'=>'EUR'],
]);
verify($mixed['status']==='mixed_currencies' && $mixed['known_cost_subtotal']===null,'mixed currencies');
$overflow=MAD4B_Rate_Planner::componentCostCoverage([
    ['cost'=>'9999999.99','currency'=>'USD'],['cost'=>'0.02','currency'=>'USD'],
]);
verify($overflow['status']==='cost_out_of_range' && !$overflow['complete'],'overflow');
$complete=MAD4B_Rate_Planner::componentCostCoverage([['cost'=>'10.00','currency'=>'USD']]);
verify($complete['complete'] && $complete['display_estimate_only'] && !$complete['checkout_ready'],'no implied approval');
// A lodging-only subtotal must never be represented as a full package quote.
class MAD4B_Company_Global_Profit_V1 {
 public static function preview(int $minor,string $currency):array {
  return ['indicative_selling_price_minor'=>$minor+100];
 }
}
function is_wp_error($value):bool {return false;}
$complete['package_cost_complete']=false;
$preview=MAD4B_Rate_Planner::partialCostPricePreview($complete);
verify($preview['partial']===true && !$preview['checkout_ready'] && !$preview['commercial_approved'],'lodging-only quote remains partial');
$previewWithoutScope=MAD4B_Rate_Planner::partialCostPricePreview(MAD4B_Rate_Planner::componentCostCoverage([['cost'=>'12.00','currency'=>'USD']]));
verify($previewWithoutScope['partial']===true,'missing package scope must remain partial');
$previewWithScope=MAD4B_Rate_Planner::partialCostPricePreview(array_merge($complete,['package_cost_complete'=>true]));
verify($previewWithScope['partial']===false && !$previewWithScope['checkout_ready'],'explicitly complete scope still nonbinding');
echo "rate planner cost coverage contract PASS\n";
