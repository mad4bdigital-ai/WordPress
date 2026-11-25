<?php
/**
 * Declared filtering contracts. Other modules can register providers, candidate
 * queries, listing objects, authorizers and renderers without changing dispatch.
 */
namespace BookingContext;
if (!defined('ABSPATH'))return;

function filter_contracts() {
 $defaults=[];
 $rows=apply_filters('booking_context_filter_contracts',$defaults);
 if(!is_array($rows))return [];
 $out=[];
 foreach($rows as $row){
  if(!is_array($row))continue;
  foreach(['provider','query_id','candidate_query','context_provider','renderer','listing_id'] as $k)if(!isset($row[$k]))continue 2;
  if(!is_string($row['provider'])||!preg_match('/^[a-z0-9_-]+\/[a-z0-9_-]+$/D',$row['provider']) ||
     !is_string($row['query_id'])||!preg_match('/^[a-z0-9_-]+$/D',$row['query_id']) ||
     !is_string($row['candidate_query'])||!preg_match('/^[a-z0-9_-]+$/D',$row['candidate_query']) ||
     !is_string($row['context_provider']) ||
     !is_callable($row['renderer']) ||
     absint($row['listing_id'])<1)continue;
  $row['listing_id']=absint($row['listing_id']);
  $out[]=$row;
 }
 return $out;
}

function candidate_identity($id) {
 $id=absint($id);
 if(!$id || !class_exists('\\Jet_Engine\\Query_Builder\\Manager'))return '';
 try {
  $candidate=\Jet_Engine\Query_Builder\Manager::instance()->get_query_by_id($id);
  return $candidate?(string)($candidate->query_id??''):'';
 } catch (\Throwable $e) { return ''; }
}

function match_filter_request($provider,$query_id,$listing_id,$candidate_id){
 $candidate=candidate_identity($candidate_id);
 $possible=[];
 foreach(filter_contracts() as $contract){
  $provider_match=$provider===$contract['provider'];
  $query_match=$query_id===$contract['query_id'];
  $listing_match=$listing_id===$contract['listing_id'];
  $candidate_match=$candidate!=='' && $candidate===$contract['candidate_query'];
  if(!$provider_match&&!$query_match&&!$listing_match&&!$candidate_match)continue;
  // A partial match is deliberately considered protected but not authorized.
  $possible[]=['contract'=>$contract,
   'authorized'=>$provider_match && ($query_id===''||$query_match) &&
      $listing_match && $candidate_match];
 }
 if(!$possible)return null;
 if(count($possible)!==1)return ['contract'=>null,'authorized'=>false];
 return $possible[0];
}

function render_verified_filter($contract,$context,$query) {
 if(!is_array($context) || ($context['provider']??null)!==$contract['context_provider'])
  return new \WP_Error('context_provider_mismatch');
 $rendered=call_user_func($contract['renderer'],$context,$query);
 if(is_wp_error($rendered))return $rendered;
 if(!is_array($rendered) || !is_string($rendered['content']??null) ||
    !is_array($rendered['pagination']??null))return new \WP_Error('context_renderer_result_invalid');
 return $rendered;
}
