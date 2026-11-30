<?php
/** Standalone regression for the existing tenant price engine. */
if (!defined('ABSPATH')) define('ABSPATH', __DIR__);
if (!class_exists('WP_Error')) {
    class WP_Error { public function __construct($code='', $message='') {} }
}
require_once dirname(__DIR__).'/includes/class-mad4b-tenant-price-engine.php';
$uuid='a3a7cc36-db7e-4a14-8456-b41857def05c';
$policy=['enabled'=>true,'model'=>'markup','basis_points'=>2500,'fixed_fee_minor'=>0,
    'minimum_profit_minor'=>0,'rounding_increment_minor'=>1,'display_currency'=>'USD'];
$offer=['global_offer_id'=>'fixture','source_version'=>'v1','price_basis'=>'supplier_cost',
    'source_backed'=>true,'amount_minor'=>10000,'currency'=>'USD','stop_sale'=>false,
    'share_state'=>'unapproved'];
$estimate=MAD4B_Tenant_Price_Engine::estimate($offer,$policy,$uuid);
$strict=MAD4B_Tenant_Price_Engine::preview($offer,$policy,$uuid);
$checks=[
    'unapproved_source_estimated'=>($estimate['display_price_minor']??null)===12500,
    'estimate_nonbinding'=>($estimate['status']??null)==='estimated_unconfirmed'
        &&($estimate['checkout_authorized']??true)===false
        &&($estimate['confirmed_quote_authorized']??true)===false
        &&($estimate['share_authorized']??true)===false,
    'strict_preview_unchanged'=>($strict['reason']??null)==='offer_not_approved_for_sharing',
];
$noEvidence=$offer;$noEvidence['source_backed']=false;
$checks['missing_source_rejected']=(MAD4B_Tenant_Price_Engine::estimate($noEvidence,$policy,$uuid)['reason']??null)==='source_evidence_required';
$stopped=$offer;$stopped['stop_sale']=true;
$checks['stop_sale_rejected']=(MAD4B_Tenant_Price_Engine::estimate($stopped,$policy,$uuid)['reason']??null)==='source_stop_sale';
$notCost=$offer;$notCost['price_basis']='reference_retail';
$checks['retail_not_supplier_cost']=(MAD4B_Tenant_Price_Engine::estimate($notCost,$policy,$uuid)['reason']??null)==='supplier_cost_required';
$checks['invalid_tenant_rejected']=(MAD4B_Tenant_Price_Engine::estimate($offer,$policy,'invalid')['reason']??null)==='invalid_tenant_identity';
$disabled=$policy;$disabled['enabled']=false;
$checks['disabled_policy_rejected']=(MAD4B_Tenant_Price_Engine::estimate($offer,$disabled,$uuid)['reason']??null)==='tenant_pricing_policy_disabled';
echo json_encode(['pass'=>!in_array(false,$checks,true),'checks'=>$checks],JSON_UNESCAPED_SLASHES),PHP_EOL;
if(in_array(false,$checks,true)) exit(1);
