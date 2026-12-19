<?php
/**
 * Plugin Name: MAD4B Package Multi-Vessel Run Preview
 * Description: Authorized editor-only Package stage ↔ Property sailing preview. Never confirms or prices bookings.
 * Version: 1.1.1
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Package_Cruise_Run_Preview_V1',false)){
final class MAD4B_Package_Cruise_Run_Preview_V1 {
 public static function permission(WP_REST_Request $r):bool{
   $tour=absint($r->get_param('tour_id'));
   return $tour>0 && get_post_type($tour)==='tours-and-activities'
      && current_user_can('edit_post',$tour);
 }
 public static function response(WP_REST_Request $r):WP_REST_Response{
   $data=MAD4B_Property_Cruise_Runs_V1::package(
      absint($r->get_param('tour_id')),
      sanitize_text_field((string)$r->get_param('travel_date')),
      absint($r->get_param('tier')),
      max(1,absint($r->get_param('page'))));
   $response=rest_ensure_response($data);
   $response->header('Cache-Control','private, no-store');
   return $response;
 }
 public static function addBox(WP_Post $post):void{
   if(!current_user_can('edit_post',$post->ID)
      || !class_exists('MAD4B_Property_Cruise_Runs_V1',false)
      || !class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false)
      || !MAD4B_Package_Stage_Rate_Guard_V1::applies($post->ID))return;
   $id=MAD4B_Package_Stage_Rate_Guard_V1::canonicalTour((int)$post->ID);
   $source=get_post_meta($id,MAD4B_Package_Stage_Rate_Guard_V1::SOURCE,true);
   $has=false;
   foreach((array)($source['stages']??[]) as $stage)
     if(($stage['lodging_kind']??'')==='cruise'){$has=true;break;}
   if($has)add_meta_box('mad4b-package-vessel-runs','MAD4B · Available Cruise Runs (Preview)',
       [self::class,'render'],'tours-and-activities','normal','high');
 }
 public static function render(WP_Post $post):void {
   $tour=(int)$post->ID;
   $terms=wp_get_object_terms($tour,'package_levels',['fields'=>'all']);
   if(is_wp_error($terms))$terms=[];
   echo '<div class="mad4b-vessel-run-preview" data-tour="'.esc_attr((string)$tour).
     '" data-endpoint="'.esc_url(rest_url('mad4b-cruise/v1/package-options')).
     '" data-nonce="'.esc_attr(wp_create_nonce('wp_rest')).'">';
   echo '<p>Find possible vessel sailings for the Package Cruise Stage, based on Program, departure date and route. This is not an inventory confirmation or approved selling quote.</p>';
   echo '<label>Package arrival <input class="mad4b-vessel-start" type="date" value="'.esc_attr(wp_date('Y-m-d',strtotime('+30 days'))).'"></label> ';
   echo '<label>Package level <select class="mad4b-vessel-tier"><option value="0">All · editorial</option>';
   foreach($terms as $t)if($t instanceof WP_Term)
     echo '<option value="'.esc_attr((string)$t->term_id).'">'.esc_html($t->name).'</option>';
   echo '</select></label> ';
   echo '<button type="button" class="button mad4b-vessel-run-search">Find vessel runs</button>';
   echo '<div class="mad4b-vessel-run-response" role="status" aria-live="polite" style="margin-top:14px"></div></div>';
 }
 public static function script():void{
   $screen=get_current_screen();
   if(!$screen || $screen->post_type!=='tours-and-activities')return;
   ?>
   <script id="mad4b-package-vessel-preview-v1">
   (function(){
     'use strict';
     document.addEventListener('click',async function(event){
       var button=event.target.closest?.('.mad4b-vessel-run-search, .mad4b-vessel-run-next');
       if(!button)return;
       var box=button.closest('.mad4b-vessel-run-preview');
       var target=box?.querySelector('.mad4b-vessel-run-response');
       if(!target)return;
       target.textContent='Checking configured vessel sailings…';
       button.disabled=true;
       try{
         var query=new URLSearchParams({
           tour_id:String(box.dataset.tour),
           travel_date:box.querySelector('.mad4b-vessel-start').value,
           tier:box.querySelector('.mad4b-vessel-tier').value,
           page:button.classList.contains('mad4b-vessel-run-next')?
             String(Number(button.dataset.nextPage)||1):'1'
         });
         var response=await fetch(box.dataset.endpoint+'?'+query.toString(),{
           credentials:'same-origin',headers:{'X-WP-Nonce':box.dataset.nonce}
         });
         var data=await response.json();
         if(!response.ok || !Array.isArray(data.stages))
           throw new Error(data.message||'Unable to read cruise stages.');
         target.replaceChildren();
         if(!data.stages.length)target.textContent='No Cruise Stage configured for this Package.';
         data.stages.forEach(function(stage){
           var header=document.createElement('p');
           header.style.fontWeight='600';
           header.textContent='Cruise stage '+stage.stage_key+' · Program #'+stage.program_term_id+
             ' · Departure '+stage.departure_date;
           target.appendChild(header);
           var counts=document.createElement('p');
           counts.textContent='Candidate: '+(stage.phase_counts?.candidate||0)+
             ' · Schedule Matched: '+(stage.phase_counts?.schedule_matched||0)+
             ' · Pricing Ready (reference only): '+(stage.phase_counts?.pricing_ready||0)+
             ' · Total vessels: '+(stage.discovery_count||0);
           target.appendChild(counts);
           (stage.candidates||[]).forEach(function(candidate){
             var card=document.createElement('div');
             card.style.cssText='border:1px solid #dce3e8;border-radius:6px;margin:8px 0;padding:10px 12px';
             var title=document.createElement('strong');
             title.textContent=candidate.name+' · '+candidate.phase.replaceAll('_',' ');
             card.appendChild(title);
             var details=document.createElement('p');
             var price=candidate.price_source;
             var amount=price?(price.amount===null?'private acquisition cost (amount restricted)':
                 String(price.amount)+' '+price.currency+' / '+price.price_unit):'no confirmed price reference';
             var kind=price?(price.price_kind==='cost'?'Direct acquisition cost':'Existing selling Rate'):'';
             details.textContent=(candidate.matched_run_count||0)+' matched Run(s) · '+
               kind+(kind?' · ':'')+amount;
             card.appendChild(details);
             if(candidate.needs?.length){
               var note=document.createElement('p');
               note.textContent='To review: '+candidate.needs.join(' · ');
               note.style.color='#5c6970';
               card.appendChild(note);
             }
             card.appendChild(document.createTextNode('Not bookable until inventory and commercial pricing are verified.'));
             target.appendChild(card);
           });
           if(stage.has_more){
             var next=document.createElement('button');
             next.type='button';next.className='button mad4b-vessel-run-next';
             next.dataset.nextPage=String((Number(stage.page)||1)+1);
             next.textContent='Next vessel candidates';
             target.appendChild(next);
           }
         });
       }catch(error){target.textContent=error.message||'Cruise Run preview unavailable.';}
       finally{button.disabled=false;}
     });
   })();
   </script>
   <?php
 }
 public static function boot():void{
   add_action('rest_api_init',static function(){
      register_rest_route('mad4b-cruise/v1','/package-options',[
         'methods'=>WP_REST_Server::READABLE,
         'permission_callback'=>[self::class,'permission'],
         'callback'=>[self::class,'response'],
         'args'=>[
            'tour_id'=>['required'=>true,'sanitize_callback'=>'absint'],
            'travel_date'=>['required'=>true,'sanitize_callback'=>'sanitize_text_field'],
            'tier'=>['required'=>false,'sanitize_callback'=>'absint'],
            'page'=>['required'=>false,'sanitize_callback'=>'absint']
         ]
      ]);
   },30);
   add_action('add_meta_boxes_tours-and-activities',[self::class,'addBox'],40);
   add_action('admin_footer-post.php',[self::class,'script'],40);
 }
}
MAD4B_Package_Cruise_Run_Preview_V1::boot();
}
