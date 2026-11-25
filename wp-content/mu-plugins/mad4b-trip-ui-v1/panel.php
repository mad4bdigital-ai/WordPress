<?php
defined('ABSPATH')||exit;
$money=static fn($x)=>MAD4B_Trip_Order_UI_V1::money((float)$x,$cur);
$editable=$ux['revise'];
$actionNote='';
$notice=isset($_GET['mad4b_amend_notice'])?sanitize_key(wp_unslash((string)$_GET['mad4b_amend_notice'])):'';
if($notice==='statement_saved')$actionNote='Trip statement saved; original paid receipt unchanged.';
if(str_starts_with($notice,'balance_invoice_created_'))$actionNote='Linked balance invoice created. Review it before emailing the customer.';
if(str_starts_with($notice,'invoice_email_requested_'))$actionNote='Email requested. Verify the delivery receipt before relying on it.';
?>
<div class="mad4b-trip-ui" id="mad4b-trip-ui" data-currency="<?php echo esc_attr($cur); ?>" data-scenario="<?php echo esc_attr($ux['code']); ?>">
 <header class="mad4b-trip-head">
  <div>
   <p class="mad4b-eyebrow">TRAVEL FINANCIAL WORKSPACE · ORDER #<?php echo esc_html((string)$id); ?></p>
   <h3>Review price, adjust services, collect the difference</h3>
   <p class="mad4b-muted">Original payment receipts remain unchanged. Receiving payment does not confirm suppliers or the booking.</p>
  </div>
  <div class="mad4b-status-row" aria-label="Commercial states">
   <span><?php echo $s['agreed']?'Final price agreed':'Price under review'; ?></span>
   <span><?php echo $s['original_paid']?'Verified advance received':'No verified advance'; ?></span>
  </div>
 </header>
 <?php if($actionNote): ?><div class="mad4b-notice mad4b-notice-info" role="status"><?php echo esc_html($actionNote); ?></div><?php endif; ?>
 <?php
   $originalTaxSnapshot=(array)$o->get_meta('_request_advance_tax_snapshot',true);
   $originalSnapshotGross=$originalTaxSnapshot['total_with_tax']??null;
   $originalReceiptMismatch=is_numeric($originalSnapshotGross) &&
     abs((float)$originalSnapshotGross-(float)$o->get_total())>0.011;
 ?>
 <div class="mad4b-notice mad4b-native-woo-boundary" role="note">
  <strong>WooCommerce order actions vs. trip adjustments</strong>
  <p>Use the original WooCommerce controls for order status, order emails and refunds.
  Use Trip adjustments to revise travel pricing or add services and issue only the agreed balance.
  Adding a fee/product or recalculating the original Woo payment reference is a different financial operation and must not replace this commercial statement.</p>
 </div>
 <?php if($originalReceiptMismatch): ?>
 <div class="mad4b-notice mad4b-notice-warning" role="alert">
  <strong>Original Woo request total differs from its recorded tax snapshot.</strong>
  <p>Review historical payment and tax lines before issuing a balance invoice. The original payment receipt and the separate trip agreement need reconciliation.</p>
 </div>
 <?php endif; ?>
 <div class="mad4b-trip-layout">
 <div class="mad4b-trip-main">
  <section aria-label="Financial snapshot" class="mad4b-trip-summary">
   <div class="mad4b-section-head"><h4>Financial snapshot</h4><span class="mad4b-muted">All amounts in <?php echo esc_html($cur); ?></span></div>
   <div class="mad4b-figures">
    <div class="mad4b-figure"><span>Updated trip estimate</span><strong><?php echo $money($s['agreed_total']); ?></strong><small>Base and added services</small></div>
    <div class="mad4b-figure"><span>Verified payments</span><strong><?php echo $money($s['collected']); ?></strong><small>Net of refunded receipts</small></div>
    <div class="mad4b-figure mad4b-figure-due"><span>Balance due</span><strong><?php echo $money($s['due']); ?></strong><small><?php echo $ux['closed']?'Closed: no further collection':'Original advance already credited'; ?></small></div>
    <div class="mad4b-figure"><span>Original + added VAT</span><strong><?php echo $money($taxParts['component_vat']); ?></strong><small>Woo original <?php echo wp_strip_all_tags($money($taxParts['original_vat'])); ?> · Extras <?php echo wp_strip_all_tags($money($taxParts['added_vat'])); ?></small></div>
   </div>
   <details class="mad4b-ledger"><summary>Show full financial breakdown</summary>
    <dl>
    <?php foreach([
      'Original estimated trip (gross)'=>$s['estimated_original'],
      'Original Woo request before VAT'=>$taxParts['original_net'],
      'Woo VAT on original request'=>$taxParts['original_vat'],
      'Original Woo request (gross)'=>$taxParts['original_gross'],
      'Current agreed base (gross)'=>$s['base'],
      'Added services before VAT'=>$s['extra_net'],
      'VAT on added services'=>$taxParts['added_vat'],
      'Original request VAT + added VAT'=>$taxParts['component_vat'],
      'Updated trip estimate (gross)'=>$s['agreed_total'],
      'Original verified receipt'=>$s['paid_original'],
      'Total received across linked invoices'=>$s['collected'],
      'Balance due'=>$s['due'],
      'Potential overpayment / credit'=>$s['credit'],
    ] as $label=>$amount): ?>
      <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo $money($amount); ?></dd></div>
    <?php endforeach; ?>
    </dl>
    <p class="mad4b-tax-scope-note">
     Original Woo VAT comes from this order's stored tax lines, not a new 14% estimate.
     Additional VAT is calculated under the current Woo rules.
     <?php if(!$taxParts['base_matches_original_woo'] || !$taxParts['full_original_request']): ?>
       These figures describe the original payment request and added services; they do not certify VAT on a revised final trip price.
     <?php else: ?>
       The original request and agreed base currently match. Its VAT is already included in the gross amount, not added again.
     <?php endif; ?>
     <?php if($taxParts['rate_labels']): ?>
       <span>Original Woo tax: <?php echo esc_html(implode(', ',$taxParts['rate_labels'])); ?></span>
     <?php endif; ?>
    </p>
   </details>
  </section>
  <div class="mad4b-notice mad4b-notice-state" data-state="<?php echo esc_attr($ux['code']); ?>" role="status">
   <strong><?php echo esc_html($ux['title']); ?></strong><p><?php echo esc_html($ux['message']); ?></p>
  </div>
  <?php if($ux['closed']): ?>
   <section class="mad4b-step-card" aria-label="Closed order">
    <h4>Closed order — history only</h4>
    <p>No further payment can be requested for the <?php echo esc_html($o->get_status()); ?> order. A restarted trip needs a separate active request.</p>
   </section>
  <?php else: ?>
   <section class="mad4b-flow" aria-label="Financial process">
    <h4>Financial workflow</h4>
    <ol>
     <li class="<?php echo $s['agreed']?'done':'current'; ?>"><span>1</span> Agree price</li>
     <li class="<?php echo count($s['lines'])?'done':'current'; ?>"><span>2</span> Add / amend services</li>
     <li class="<?php echo $ux['pending']?'done':($ux['issue']?'current':''); ?>"><span>3</span> Request balance</li>
    </ol>
   </section>
 <section class="mad4b-step-card" id="mad4b-trip-price">
  <h4><span class="mad4b-step-number">1</span> Agree or revise the final trip price</h4>
  <p>This updates the commercial statement, never the paid Woo receipt. A new service edit will require approval again.</p>
  <?php if($editable): ?>
    <?php MAD4B_Trip_Order_UI_V1::openAction('set_base',$id,$rev,$nonce); ?>
      <div class="mad4b-price-row">
        <label for="mad4b-trip-base">Agreed base trip amount (<?php echo esc_html($cur); ?>)
          <input id="mad4b-trip-base" name="base" type="number" min="0" step="0.01" value="<?php echo esc_attr(number_format((float)$s['base'],2,'.','')); ?>" required>
        </label>
        <label class="mad4b-check"><input name="final_agreed" type="checkbox" value="yes" <?php checked((bool)$s['agreed']); ?>>
          <span>Traveler agreed to final amount<small>Necessary before requesting another payment</small></span>
        </label>
        <button type="button" data-financial-submit="1" class="button button-primary" data-confirm="save">Save trip amount</button>
      </div>
    </div>
    <p class="mad4b-action-reason">Why: saves price and agreement only. No Stripe charge, supplier confirmation or customer email.</p>
  <?php else: ?>
    <div class="mad4b-disabled"><button class="button" type="button" disabled>Save trip amount</button><span><?php echo esc_html($ux['reason_revise']); ?></span></div>
  <?php endif; ?>
 </section>
 <section class="mad4b-step-card" id="mad4b-trip-services">
  <h4><span class="mad4b-step-number">2</span> Add or amend trip services</h4>
  <p>Use a published service as the reference, or add a custom priced line. The operator sets the agreed price and VAT treatment.</p>
  <?php if($editable): ?>
   <?php MAD4B_Trip_Order_UI_V1::openAction('add',$id,$rev,$nonce); ?>
   <div class="mad4b-service-grid">
     <label for="mad4b-kind">Type of line
      <select id="mad4b-kind" name="kind">
       <option value="custom">Custom line</option>
       <option value="offer">Published tour / transport / unit</option>
       <option value="product" <?php echo (int)(wp_count_posts('product')->publish??0)<1?'disabled':''; ?>>WooCommerce product</option>
      </select>
     </label>
     <div class="mad4b-service-lookup" hidden>
       <div class="mad4b-catalog-filter-head">
         <strong>Find an existing published service</strong>
         <span>Live WordPress / JetEngine catalog · no copied index</span>
       </div>
       <label for="mad4b-catalog-post-type">Service collection
         <select id="mad4b-catalog-post-type" aria-label="Choose the published service collection">
           <option value="">Loading available collections…</option>
         </select>
       </label>
       <div class="mad4b-catalog-facet-rows" aria-label="Filter by registered classifications">
         <div class="mad4b-catalog-facet-row" data-facet-row="1">
           <label for="mad4b-catalog-taxonomy-1">Classification
             <select id="mad4b-catalog-taxonomy-1" class="mad4b-catalog-taxonomy">
               <option value="">All classifications</option>
             </select>
           </label>
           <label for="mad4b-catalog-term-1">Category / destination
             <input id="mad4b-catalog-term-search-1" class="mad4b-catalog-term-search" type="search"
                    placeholder="Search category names" autocomplete="off" disabled>
             <select id="mad4b-catalog-term-1" class="mad4b-catalog-term" disabled>
               <option value="">Any category</option>
             </select>
             <button type="button" class="button button-small mad4b-catalog-more-terms" hidden>More categories</button>
           </label>
         </div>
         <div class="mad4b-catalog-facet-row" data-facet-row="2" hidden>
           <label for="mad4b-catalog-taxonomy-2">Additional classification
             <select id="mad4b-catalog-taxonomy-2" class="mad4b-catalog-taxonomy">
               <option value="">Choose classification</option>
             </select>
           </label>
           <label for="mad4b-catalog-term-2">Additional category
             <input id="mad4b-catalog-term-search-2" class="mad4b-catalog-term-search" type="search"
                    placeholder="Search category names" autocomplete="off" disabled>
             <select id="mad4b-catalog-term-2" class="mad4b-catalog-term" disabled>
               <option value="">Any category</option>
             </select>
             <button type="button" class="button button-small mad4b-catalog-more-terms" hidden>More categories</button>
           </label>
         </div>
         <div class="mad4b-catalog-facet-actions">
           <button type="button" class="button button-small" id="mad4b-catalog-add-facet">Add another classification</button>
           <button type="button" class="button button-small button-link" id="mad4b-catalog-clear">Clear filters</button>
         </div>
       </div>
       <label for="mad4b-search">Search title or exact ID (optional with a category)
         <input id="mad4b-search" type="search" autocomplete="off" placeholder="e.g. Luxor, Nile cruise or #60433">
       </label>
       <label for="mad4b-source-id">Matching published service
         <select id="mad4b-source-id" name="source_id" disabled required>
           <option value="">Choose a published service</option>
         </select>
       </label>
       <div class="mad4b-catalog-result-footer">
         <small id="mad4b-search-status" role="status" aria-live="polite">Select a collection or enter a name.</small>
         <button type="button" class="button button-small" id="mad4b-catalog-more" hidden>Load more results</button>
       </div>
       <div class="mad4b-source-selection" id="mad4b-source-selection" hidden aria-live="polite"></div>
     </div>
     <label class="mad4b-service-description" for="mad4b-service-label">Description
       <input type="text" id="mad4b-service-label" name="label" maxlength="180" placeholder="Private airport transfer" required>
     </label>
     <label for="mad4b-service-qty">Qty
       <input id="mad4b-service-qty" name="qty" type="number" min="1" max="100" value="1" required>
     </label>
     <label for="mad4b-service-unit">Net unit price (<?php echo esc_html($cur); ?>)
       <input id="mad4b-service-unit" name="unit" type="number" min="-999999" max="999999" step="0.01" required>
     </label>
     <label class="mad4b-check"><input name="taxable" type="checkbox" value="yes"><span>Apply VAT under Woo rules</span></label>
     <button type="button" data-financial-submit="1" class="button button-primary">Add service</button>
   </div></div>
   <p class="mad4b-action-reason">Why: saves a commercial line, not an invoice. Source products do not automatically determine a supplier price. Only custom non-taxable lines can be negative credits.</p>
  <?php else: ?>
   <div class="mad4b-disabled"><button type="button" class="button" disabled>Add service</button><span><?php echo esc_html($ux['reason_revise']); ?></span></div>
  <?php endif; ?>
  <div class="mad4b-lines">
   <h5>Amendment lines <span><?php echo (int)count($s['lines']); ?></span></h5>
   <?php if(!$s['lines']): ?>
     <div class="mad4b-empty">No extra services yet. Add a line if the traveler requests a new transfer, hotel night, guide or another change.</div>
   <?php else: ?>
     <div class="mad4b-table-scroll">
     <table class="widefat striped mad4b-lines-table"><thead><tr>
       <th scope="col">Service</th><th scope="col">Qty</th><th scope="col">Net</th><th scope="col">VAT</th><th scope="col">Gross</th><th scope="col">Actions</th>
     </tr></thead><tbody>
     <?php foreach($s['lines'] as $line): ?>
       <tr>
         <td><strong><?php echo esc_html((string)$line['label']); ?></strong>
          <small><?php echo esc_html((string)($line['source_type']??'custom')); ?>
          <?php if(!empty($line['source_id'])): ?> · #<?php echo (int)$line['source_id']; ?><?php endif; ?></small>
         </td>
         <td><?php echo (int)$line['qty']; ?></td><td><?php echo $money($line['net']); ?></td><td><?php echo $money($line['tax']); ?></td><td><strong><?php echo $money($line['gross']); ?></strong></td>
         <td>
         <?php if($editable): ?>
           <details class="mad4b-inline-edit"><summary title="Edit service quantity and price; will reset final approval">Edit</summary>
             <?php MAD4B_Trip_Order_UI_V1::openAction('update',$id,$rev,$nonce,['line_id'=>(string)$line['id']]); ?>
             <label>Service name <input name="label" type="text" value="<?php echo esc_attr((string)$line['label']); ?>" required maxlength="180"></label>
             <label>Quantity <input name="qty" type="number" min="1" max="100" value="<?php echo (int)$line['qty']; ?>" required></label>
             <label>Unit price <input name="unit" type="number" step="0.01" value="<?php echo esc_attr((string)$line['unit']); ?>" required></label>
             <label class="mad4b-check"><input name="taxable" type="checkbox" value="yes" <?php checked(!empty($line['taxable'])); ?>> VAT</label>
             <button type="button" data-financial-submit="1" class="button button-primary">Save line changes</button></div>
           </details>
           <?php MAD4B_Trip_Order_UI_V1::action('remove',$id,$rev,$nonce,'Remove','button button-link-delete',
               ['line_id'=>(string)$line['id']],false,'Remove line; reset final price agreement'); ?>
         <?php else: ?><small>Changes locked</small><?php endif; ?>
         </td>
       </tr>
     <?php endforeach; ?>
     </tbody></table></div>
   <?php endif; ?>
  </div>
 </section>
 <section class="mad4b-step-card" id="mad4b-trip-balance">
  <h4><span class="mad4b-step-number">3</span> Request only the remaining amount</h4>
  <p>The verified advance is credited. A new invoice is a separate Woo payment reference; it never replaces the original Stripe receipt.</p>
  <?php if($ux['pending']): ?>
    <div class="mad4b-notice mad4b-notice-pending">
     <strong>Linked balance invoice is outstanding</strong>
     <p>Financial edits are locked while there is a pending invoice. Inspect it, send the request if valid, or cancel it through WooCommerce before revising.</p>
    </div>
    <div class="mad4b-linked-invoices">
    <?php foreach($ux['pending_items'] as $item): ?>
      <div class="mad4b-linked-invoice">
       <div>
        <strong>Invoice #<?php echo (int)$item['id']; ?></strong>
        <span><?php echo $money($item['gross']); ?> · <?php echo esc_html($item['status']); ?></span>
        <small><?php echo esc_html($item['reason']); ?></small>
       </div>
       <div class="mad4b-invoice-actions">
        <a class="button" href="<?php echo esc_url(MAD4B_Trip_Order_UI_V1::editOrderUrl((int)$item['id'])); ?>">Review invoice</a>
        <?php if($item['valid'] && $ux['edit']): ?>
          <button type="button" class="button" data-copy-url="<?php echo esc_attr($item['link']); ?>" title="Copy a private payment link; do not publish it">Copy secure payment link</button>
        <?php endif; ?>
        <?php if($item['valid'] && $ux['send']): ?>
          <?php MAD4B_Trip_Order_UI_V1::action('send_invoice',$id,$rev,$nonce,
             'Send payment email','button button-primary',['invoice_id'=>$item['id']],false,
             'Sends one explicit email to the customer; does not debit the card'); ?>
        <?php else: ?>
          <div class="mad4b-disabled"><button type="button" class="button" disabled>Send payment email</button>
           <small><?php echo esc_html($item['reason']); ?></small></div>
        <?php endif; ?>
       </div>
      </div>
    <?php endforeach; ?>
    </div>
    <p class="mad4b-action-reason">Why: reviewing an invoice does not notify the traveler. Copying its URL does not send it. Sending the email is a separate, explicit action.</p>
  <?php elseif($ux['issue']): ?>
    <div class="mad4b-issue-ready">
     <div><strong>Ready for a balance request</strong><p><?php echo $money($s['due']); ?> will be placed on a separate pending WooCommerce order, with no automatic email or card debit.</p></div>
     <?php MAD4B_Trip_Order_UI_V1::action('issue_invoice',$id,$rev,$nonce,
       'Create balance invoice','button button-primary',[],false,$ux['reason_issue']); ?>
    </div>
    <p class="mad4b-action-reason">Why: converts the agreed remaining amount into one payable invoice. The next step is to review and explicitly send it.</p>
  <?php else: ?>
    <div class="mad4b-disabled mad4b-issue-blocked">
     <button type="button" class="button" disabled aria-disabled="true">Create balance invoice</button>
     <div><strong>Not available yet</strong><p><?php echo esc_html($ux['reason_issue']); ?></p></div>
    </div>
  <?php endif; ?>
 </section>
 <?php endif; ?>
 </div>
 <aside class="mad4b-trip-aside" aria-label="Booking and amendment preview">
  <?php include __DIR__.'/original-card.php'; ?>
  <details class="mad4b-trip-source-preview" id="mad4b-trip-source-preview"
           hidden aria-label="Selected service visual preview" aria-live="polite">
    <summary class="mad4b-preview-header mad4b-preview-extra-header">
      <strong>New additional service</strong>
      <span class="mad4b-preview-readonly">Draft · inspect</span>
    </summary>
    <div class="mad4b-preview-media">
      <img id="mad4b-preview-image" alt="" loading="lazy" hidden>
      <span id="mad4b-preview-image-empty" role="status">Source image unavailable</span>
    </div>
    <div class="mad4b-preview-content">
      <strong id="mad4b-preview-title"></strong>
      <p class="mad4b-preview-identity" id="mad4b-preview-identity"></p>
      <p id="mad4b-preview-description"></p>
      <div id="mad4b-preview-tags" class="mad4b-preview-tags" aria-label="Source classifications"></div>
      <div id="mad4b-preview-reference" class="mad4b-preview-reference" hidden></div>
      <details id="mad4b-preview-rates" class="mad4b-preview-rates" hidden>
        <summary>Published Rate references</summary>
        <ul id="mad4b-preview-rate-list"></ul>
      </details>
    </div>
    <div class="mad4b-preview-computation">
      <span>Draft line subtotal (excl. VAT)</span>
      <strong id="mad4b-preview-draft-net">Enter qty and agreed unit price</strong>
      <small>Calculated locally for illustration. VAT and invoice balance are validated on Save.</small>
    </div>
    <div class="mad4b-preview-bottom">
      <a id="mad4b-preview-edit-source" href="#" target="_blank" rel="noopener noreferrer" hidden>Inspect source</a>
      <span>Source price ≠ traveler agreement</span>
    </div>
  </details>
  <section>
    <h4>Current decision</h4>
    <dl class="mad4b-decision-list">
      <div><dt>Order state</dt><dd><?php echo esc_html(wc_get_order_status_name($o->get_status())); ?></dd></div>
      <div><dt>Commercial total</dt><dd><?php echo $s['agreed']?'Agreed':'Draft'; ?></dd></div>
      <div><dt>Payment status</dt><dd><?php echo $s['original_paid']?'Advance received':'Awaiting first payment'; ?></dd></div>
      <div><dt>Balance invoice</dt><dd><?php echo $ux['pending']?'Outstanding':'None outstanding'; ?></dd></div>
      <div><dt>Booking status</dt><dd>Not automatically confirmed</dd></div>
    </dl>
  </section>
  <?php if($s['children']): ?>
  <section class="mad4b-invoice-history" aria-label="Linked balance history">
    <h4>Linked invoice history</h4>
    <ul>
      <?php foreach($s['children'] as $child): ?>
      <li>
        <a href="<?php echo esc_url(MAD4B_Trip_Order_UI_V1::editOrderUrl((int)$child['id'])); ?>">
          Invoice #<?php echo (int)$child['id']; ?>
        </a>
        <span><?php echo esc_html(wc_get_order_status_name((string)$child['status'])); ?></span>
        <small>Invoice total <?php echo $money($child['gross']); ?> · Net received <?php echo $money($child['received']); ?></small>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
  <section class="mad4b-next-panel">
    <h4>Recommended next action</h4>
    <p><?php echo esc_html($ux['next']); ?></p>
  </section>
  <section>
    <h4>What each action does</h4>
    <dl class="mad4b-action-help">
      <dt>Save trip amount</dt><dd>Records the revised commercial value and whether the traveler agreed. No charge.</dd>
      <dt>Add service</dt><dd>Creates a draft item, quantity, VAT and source reference. No invoice yet.</dd>
      <dt>Save / remove line</dt><dd>Recalculates the total and resets the prior agreement.</dd>
      <dt>Create balance invoice</dt><dd>Creates one pending Woo order for the unpaid difference; does not notify or charge.</dd>
      <dt>Send payment email</dt><dd>Sends the current validated invoice link. Woo and Stripe process the payment when the customer chooses to pay.</dd>
    </dl>
  </section>
  <?php if((float)$s['credit']>0): ?>
    <section class="mad4b-next-panel"><h4>Overpayment needs review</h4>
     <p><?php echo $money($s['credit']); ?> is a potential credit. No automatic refund or extra invoice.</p></section>
  <?php endif; ?>
  <?php if(!$ux['edit']): ?>
   <div class="mad4b-notice mad4b-notice-info">Read-only access. WooCommerce management and MAD4B Pricing permissions are both required to change or send financial data.</div>
  <?php endif; ?>
 </aside>
 </div>
 <?php if(class_exists('MAD4B_Booking_Operations_Order_V1',false)): ?>
 <details class="mad4b-integrated-operations" open>
  <summary><strong>Operations / Fulfillment — Source-linked service execution</strong>
  <span>Original itinerary, Rate, accommodation, guides, extras and commercial amendment references</span></summary>
  <?php do_action('mad4b/booking_operations/render_on_order',$o); ?>
 </details>
 <?php endif; ?>
 <p class="mad4b-footnote">Commercial amendments are separate from the captured payment record. Supplier confirmation, itinerary approval and final booking confirmation are handled by the travel operations process.</p>
 <span class="screen-reader-text" id="mad4b-trip-ui-feedback" role="status" aria-live="polite"></span>
</div>
