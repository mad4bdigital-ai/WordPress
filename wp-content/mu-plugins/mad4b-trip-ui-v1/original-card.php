<?php
/** Original booking context, linked by Woo request metadata, never by extra services. */
defined('ABSPATH') || exit;
?>
<section class="mad4b-original-source" aria-label="Original requested tour" id="mad4b-original-order-preview">
  <div class="mad4b-preview-header">
    <h4>Original requested tour</h4>
    <span class="mad4b-preview-original-badge">Base booking</span>
  </div>
  <div class="mad4b-preview-media">
    <?php if(!empty($original['image'])): ?>
      <img src="<?php echo esc_url($original['image']); ?>"
           alt="<?php echo esc_attr('Original tour: '.$original['title']); ?>"
           loading="lazy" decoding="async">
    <?php else: ?>
      <span>Original tour image unavailable</span>
    <?php endif; ?>
  </div>
  <div class="mad4b-preview-content">
    <strong><?php echo esc_html($original['title']); ?></strong>
    <p class="mad4b-preview-identity">
      <?php echo (int)$original['id']>0?'Tour #'.(int)$original['id']:'Source not linked'; ?>
      <?php if($original['language']!==''): ?> · <?php echo esc_html(strtoupper($original['language'])); ?><?php endif; ?>
    </p>
    <?php if($original['summary']!==''): ?>
      <p><?php echo esc_html($original['summary']); ?></p>
    <?php endif; ?>
    <div class="mad4b-preview-tags">
      <?php foreach(array_slice($original['tags'],0,5) as $tag): ?>
        <span><?php echo esc_html($tag); ?></span>
      <?php endforeach; ?>
    </div>
    <dl class="mad4b-original-context">
      <div><dt>Original trip estimate (gross)</dt><dd><?php echo $money($original['original_estimate']); ?></dd></div>
      <div><dt>Original Woo request before VAT</dt><dd><?php echo $money($taxParts['original_net']); ?></dd></div>
      <div><dt>Original Woo VAT</dt><dd><?php echo $money($taxParts['original_vat']); ?></dd></div>
      <div><dt>Original Woo request including VAT</dt><dd><?php echo $money($taxParts['original_gross']); ?></dd></div>
      <div><dt>Travel date at request</dt><dd><?php echo $original['travel_date']!==''?esc_html($original['travel_date']):'Not recorded'; ?></dd></div>
      <?php if($original['occupancy']!==''): ?>
        <div><dt>Occupancy</dt><dd><?php echo esc_html(ucfirst($original['occupancy'])); ?></dd></div>
      <?php endif; ?>
      <?php if($original['adults']>0): ?>
        <div><dt>Adults</dt><dd><?php echo (int)$original['adults']; ?></dd></div>
      <?php endif; ?>
      <?php if($original['rate_id']>0): ?>
        <div><dt>Original Rate reference</dt><dd>#<?php echo (int)$original['rate_id']; ?>
        <?php if(!$original['rate_valid']): ?><small>Link not verified</small>
        <?php elseif($original['rate_title']!==''): ?><small><?php echo esc_html($original['rate_title']); ?></small>
        <?php endif; ?></dd></div>
      <?php endif; ?>
      <div><dt>Booking confirmed</dt><dd><?php echo $original['booking_confirmed']?'Yes':'No'; ?></dd></div>
    </dl>
    <?php
      $travelLogistics=(array)$o->get_meta('_mad4b_booking_pickup_v1',true);
      $travelLogisticsValid=(int)($travelLogistics['tour_id']??0)===(int)$original['id'] &&
        in_array((string)($travelLogistics['scope']??''),['stay_coordination','hotel_pickup'],true) &&
        ($travelLogistics['not_shipping']??false)===true;
      $travelStatus=[
        'HOTEL_SUPPLIED'=>'Traveler supplied an independently booked pickup hotel',
        'LOCATION_SUPPLIED'=>'Traveler supplied a pickup / meeting location',
        'PICKUP_LOCATION_PENDING'=>'Pickup location to be arranged',
        'ACCOMMODATION_COORDINATION_PENDING'=>'Accommodation / pickup coordination pending',
      ];
    ?>
    <?php if($travelLogisticsValid): ?>
      <details class="mad4b-original-travel-logistics">
        <summary>Traveler accommodation & pickup details</summary>
        <dl class="mad4b-original-context">
          <div><dt>Source</dt><dd>Fluent Forms #6 · not a shipping address</dd></div>
          <div><dt>Coordination</dt><dd><?php echo esc_html($travelStatus[(string)($travelLogistics['status']??'')]??'Needs operator review'); ?></dd></div>
          <?php if(in_array(($travelLogistics['status']??''),['HOTEL_SUPPLIED','LOCATION_SUPPLIED'],true)): ?>
            <div><dt>Traveler hotel / pickup point</dt><dd><?php echo esc_html((string)($travelLogistics['hotel_name']??'')); ?></dd></div>
            <div><dt>City / area</dt><dd><?php echo esc_html((string)($travelLogistics['hotel_city']??'')); ?></dd></div>
            <?php if(!empty($travelLogistics['hotel_address'])): ?>
              <div><dt>Pickup instructions</dt><dd><?php echo esc_html((string)$travelLogistics['hotel_address']); ?></dd></div>
            <?php endif; ?>
          <?php endif; ?>
        </dl>
        <p class="mad4b-original-disclaimer">This records travel logistics, not the operator's hotel allocation, a guaranteed pickup, physical shipping, or booking confirmation.</p>
      </details>
    <?php endif; ?>
    <?php if(!$original['available']): ?>
      <p class="mad4b-original-source-warning"><?php echo esc_html($original['record_status']); ?></p>
    <?php endif; ?>
    <p class="mad4b-original-disclaimer">Original estimate is from this order. Image and description reflect the current source record, not the historical booking snapshot.</p>
  </div>
  <?php if($original['source_url']!==''): ?>
    <div class="mad4b-preview-bottom">
      <a href="<?php echo esc_url($original['source_url']); ?>" target="_blank" rel="noopener noreferrer">Inspect original tour</a>
    </div>
  <?php endif; ?>
</section>
<?php if($s['lines']): ?>
<section class="mad4b-saved-service-list" aria-label="Saved trip amendments">
  <h4>Saved additional services (<?php echo count($s['lines']); ?>)</h4>
  <?php foreach($s['lines'] as $line): ?>
    <details class="mad4b-saved-service-card">
      <summary><span><?php echo esc_html((string)$line['label']); ?></span><strong><?php echo $money($line['gross']); ?></strong></summary>
      <dl>
        <div><dt>Quantity</dt><dd><?php echo (int)$line['qty']; ?></dd></div>
        <div><dt>Net unit amount</dt><dd><?php echo $money($line['unit']); ?></dd></div>
        <div><dt>VAT</dt><dd><?php echo $money($line['tax']); ?></dd></div>
        <?php if(!empty($line['source_id'])): ?>
          <div><dt>Source</dt><dd>#<?php echo (int)$line['source_id']; ?></dd></div>
        <?php endif; ?>
      </dl>
    </details>
  <?php endforeach; ?>
</section>
<?php endif; ?>
