<?php
/** Historical MU path adapter; Commerce Composition owns both policy modes. */
defined('ABSPATH') || exit;
$mad4b_policy_select_provider=static function():void {
    static $resolved=false;if($resolved)return;$resolved=true;
    if(class_exists('MAD4B_Customer_Policy_Control',false)){
        if((!is_callable(['MAD4B_Customer_Policy_Control','fullBooted'])||MAD4B_Customer_Policy_Control::fullBooted())&&!class_exists('Commerce\\Composition\\RequestAdvancePayments',false)){
            do_action('mad4b/company-policy/provider-incomplete',['reason'=>'advance_policy_provider_not_loaded','site_data_mutated'=>false]);
        }
        return;
    }
    if(function_exists('mad4b_company_policy_html')||shortcode_exists('mad4b_company_policy'))return;
    $dir=WP_PLUGIN_DIR.'/commerce-composition/includes';
    $missing=[];
    foreach(['CompanyPolicyLibraryCore.php','LifecycleAccess.php','CompanyLegalRules.php'] as $file){
        if(!is_readable($dir.'/'.$file))$missing[]=$file;
    }
    if($missing){
        do_action('mad4b/company_policy_library/hold',['contract'=>'mad4b.company-policy-library.missing-dependency.v1','missing_dependencies'=>$missing,'site_data_mutated'=>false]);
        return;
    }
    require_once $dir.'/CompanyPolicyLibraryCore.php';
    MAD4B_Customer_Policy_Control::bootNarrative();
};
if(did_action('plugins_loaded'))$mad4b_policy_select_provider();
else add_action('plugins_loaded',$mad4b_policy_select_provider,100);
unset($mad4b_policy_select_provider);
