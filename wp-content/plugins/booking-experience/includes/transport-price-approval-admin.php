<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Authorized, explicit price-source approval. Any source edit invalidates the SHA. */
add_action('add_meta_boxes_transportations',static function(){
 add_meta_box('transport-unit-pricing-approval','Verified Transport Unit Price',static function($post){
  if(!current_user_can('manage_woocommerce'))return;
  $snapshot=transport_price_approval_snapshot($post->ID);
  $valid=transport_price_approval_verified($post->ID);
  echo '<p>Price approval: <strong>'.($valid?'Verified for the current price/unit/currency':'Not approved or source changed').'</strong></p>';
  if(is_wp_error($snapshot))echo '<p>'.esc_html($snapshot->get_error_code()).'</p>';
  else echo '<p>Snapshot SHA-256: <code>'.esc_html($snapshot['sha256']).'</code></p>';
  echo '<p>Approval is optional and does not confirm inventory, booking, or payment.</p>';
  $form_id='transport-unit-approval-'.$post->ID;
  echo '<button form="'.esc_attr($form_id).'" class="button button-secondary" type="submit" name="operation" value="approve">Approve current unit price</button> ';
  echo '<button form="'.esc_attr($form_id).'" class="button" type="submit" name="operation" value="revoke">Revoke</button>';
 },'transportations','side','default');
});
add_action('admin_post_booking_experience_transport_price_approval',static function(){
 if(!current_user_can('manage_woocommerce'))wp_die('Forbidden','',['response'=>403]);
 $id=absint($_POST['transport_id']??0);
 if(get_post_type($id)!=='transportations')wp_die('Invalid product','',['response'=>422]);
 $nonce=$_POST['transport_price_nonce']??'';
 if(!is_string($nonce)||!wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)),'booking_experience_transport_price_'.$id))
  wp_die('Invalid nonce','',['response'=>403]);
 $op=sanitize_key((string)($_POST['operation']??''));
 if($op==='revoke'){
  delete_post_meta($id,'_booking_experience_verified_unit_price');
  delete_post_meta($id,'_booking_experience_verified_unit_price_v2');
  $status='revoked';
 }elseif($op==='approve'){
  $record=transport_price_approval_save($id);
  $status=is_wp_error($record)?$record->get_error_code():'approved';
 }else $status='invalid_operation';
 wp_safe_redirect(add_query_arg(['post'=>$id,'action'=>'edit','transport_price_status'=>$status],admin_url('post.php')));
 exit;
});

/** Sibling form emitted after post-edit form, not nested inside wp-admin post form. */
add_action('admin_footer-post.php',static function(){
 if(!current_user_can('manage_woocommerce'))return;
 $id=absint($_GET['post']??0);
 if(get_post_type($id)!=='transportations')return;
 echo '<form id="transport-unit-approval-'.(int)$id.'" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
 echo '<input type="hidden" name="action" value="booking_experience_transport_price_approval">';
 echo '<input type="hidden" name="transport_id" value="'.(int)$id.'">';
 wp_nonce_field('booking_experience_transport_price_'.$id,'transport_price_nonce');
 echo '</form>';
});
