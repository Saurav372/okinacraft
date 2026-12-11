<?= $this->extend('admin/layout') ?>
<?= $this->section('admin_content') ?>

<?php
$cleanPhone = preg_replace('/\D+/', '', (string)$order['customer_phone']);
if (strlen($cleanPhone) === 10) $cleanPhone = '91' . $cleanPhone;
?>

<div class="page-header d-print-none">
  <div class="container-xl">
    <div class="row g-2 align-items-center">
      <div class="col">
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= base_url('/admin/orders') ?>" class="text-secondary">Orders</a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= e($order['order_number']) ?></li>
          </ol>
        </nav>
        <div class="d-flex align-items-center gap-3">
          <h2 class="page-title fw-bold">Order <?= e($order['order_number']) ?></h2>
          <?php
            $st = $order['order_status'];
            $badgeClass = 'bg-secondary-lt';
            if ($st === 'delivered') $badgeClass = 'bg-success-lt';
            elseif ($st === 'shipped') $badgeClass = 'bg-primary-lt';
            elseif ($st === 'printing' || $st === 'confirmed') $badgeClass = 'bg-info-lt';
            elseif ($st === 'pending') $badgeClass = 'bg-warning-lt';
            elseif ($st === 'cancelled') $badgeClass = 'bg-danger-lt';
          ?>
          <span class="badge <?= $badgeClass ?> fs-4"><?= ucfirst(e($st)) ?></span>
        </div>
      </div>
      <div class="col-auto ms-auto d-print-none">
        <div class="btn-list">
          <a href="https://wa.me/<?= e($cleanPhone) ?>?text=<?= rawurlencode('Hi ' . $order['customer_name'] . ', update regarding your Okina Craft order ' . $order['order_number'] . ':') ?>" target="_blank" class="btn btn-success d-inline-flex align-items-center">
            <i class="ti ti-brand-whatsapp me-1 fs-2"></i> WhatsApp Customer
          </a>
          <a href="<?= base_url('/admin/orders') ?>" class="btn btn-outline-secondary">
            <i class="ti ti-arrow-left me-1"></i> Back to Orders
          </a>
          <form action="<?= base_url('/admin/orders/' . (int)$order['id'] . '/delete') ?>" method="post" class="d-inline" onsubmit="return confirm('Delete this order permanently? This action cannot be undone.');">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline-danger">
              <i class="ti ti-trash me-1"></i> Delete Order
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="page-body">
  <div class="container-xl">
    <div class="row row-cards">
      <!-- Main Order Details (Left Column) -->
      <div class="col-lg-8">
        <!-- Order Items Card -->
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header bg-transparent py-3">
            <h3 class="card-title fw-bold mb-0">Purchased Items (<?= count($order['items']) ?>)</h3>
          </div>
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead>
                <tr>
                  <th style="width: 70px;">Item</th>
                  <th>Product Details</th>
                  <th class="text-center">Price × Qty</th>
                  <th class="text-end">Line Total</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($order['items'] as $item): ?>
                  <tr>
                    <td>
                      <?php if (!empty($item['image_src'])): ?>
                        <img class="table-thumb" src="<?= base_url($item['image_src']) ?>" alt="">
                      <?php else: ?>
                        <div class="table-thumb d-flex align-items-center justify-content-center text-muted">
                          <i class="ti ti-photo"></i>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div class="fw-bold text-dark"><?= e($item['product_title']) ?></div>
                      <?php if (!empty($item['variant_title'])): ?>
                        <div class="text-secondary small">Option: <span class="badge bg-light text-dark border"><?= e($item['variant_title']) ?></span></div>
                      <?php endif; ?>

                      <!-- Custom Artwork / Logo Attachment -->
                      <?php if (!empty($item['custom_design_path'])): ?>
                        <div class="mt-2 p-2 rounded bg-yellow-lt border border-warning d-flex align-items-center gap-2" style="max-width: 360px;">
                          <img src="<?= base_url($item['custom_design_path']) ?>" style="width: 44px; height: 44px; object-fit: cover; border-radius: 4px; border: 1px solid rgba(0,0,0,0.1);" alt="Custom artwork">
                          <div>
                            <div class="fw-bold small text-dark"><i class="ti ti-upload me-1"></i> Customer Artwork Attached</div>
                            <a href="<?= base_url($item['custom_design_path']) ?>" target="_blank" download class="btn btn-sm btn-dark py-0 px-2 mt-1">
                              <i class="ti ti-download me-1"></i> Download File
                            </a>
                          </div>
                        </div>
                      <?php endif; ?>

                      <?php if (!empty($item['custom_note'])): ?>
                        <div class="mt-1 small text-dark">
                          <strong>Note:</strong> <span class="text-secondary"><?= e($item['custom_note']) ?></span>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td class="text-center text-secondary">
                      <?= e(money_short_inr($item['unit_price'])) ?> × <?= (int)$item['quantity'] ?>
                      <?php $isTaxInclusive = order_is_tax_inclusive($order); ?>
                      <?php if (!empty($item['gst_rate']) && (float)$item['gst_rate'] > 0): ?>
                        <div class="small text-muted">
                          <?= $isTaxInclusive ? 'Incl. GST ' . (float)$item['gst_rate'] . '% (' . e(money_short_inr($item['tax_amount'] ?? 0)) . ')' : 'GST ' . (float)$item['gst_rate'] . '% (+' . e(money_short_inr($item['tax_amount'] ?? 0)) . ')' ?>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td class="text-end fw-bold text-dark">
                      <?= e(money_short_inr($item['line_total'])) ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <!-- Totals Footer -->
          <div class="card-footer bg-transparent py-3">
            <div class="row justify-content-end">
              <div class="col-md-5">
                <div class="d-flex justify-content-between mb-1 text-secondary small">
                  <span>Subtotal:</span>
                  <span class="fw-medium text-dark"><?= e(money_short_inr($order['subtotal'])) ?></span>
                </div>
                <?php if (!empty($order['tax_amount']) && (float)$order['tax_amount'] > 0): ?>
                  <div class="d-flex justify-content-between mb-1 text-secondary small">
                    <span><?= $isTaxInclusive ? 'Includes GST:' : 'GST / Taxes:' ?></span>
                    <span class="fw-medium text-dark"><?= e(money_short_inr($order['tax_amount'])) ?></span>
                  </div>
                <?php endif; ?>
                <div class="d-flex justify-content-between mb-1 text-secondary small">
                  <span>Shipping Fee:</span>
                  <span class="fw-medium text-dark"><?= (float)$order['shipping_cost'] == 0 ? '<span class="badge bg-success-lt">FREE</span>' : e(money_short_inr($order['shipping_cost'])) ?></span>
                </div>
                <div class="d-flex justify-content-between border-top pt-2 mt-2">
                  <span class="fw-bold text-dark fs-3">Grand Total:</span>
                  <span class="fw-bold text-dark fs-2"><?= e(money_format_inr($order['total'])) ?></span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <?php
          $txList = $transactions ?? [];
          $latestTx = !empty($txList) ? $txList[0] : null;
          $earliestTx = !empty($txList) ? $txList[count($txList) - 1] : null;
          $settledTx = null;
          foreach ($txList as $txRow) {
              if (in_array((string)($txRow['status'] ?? ''), ['paid', 'partially_refunded', 'refunded'], true)) {
                  $settledTx = $txRow;
                  break;
              }
          }
          $psMap = [
              'paid'               => ['Paid', 'bg-success-lt'],
              'awaiting_verification' => ['Verifying', 'bg-info-lt'],
              'failed'             => ['Failed', 'bg-danger-lt'],
              'cancelled'          => ['Cancelled', 'bg-secondary-lt'],
              'partially_refunded' => ['Partially Refunded', 'bg-purple-lt'],
              'refunded'           => ['Refunded', 'bg-info-lt'],
              'pending'            => ['Pending', 'bg-warning-lt'],
          ];
          [$psLabel, $psClass] = $psMap[$order['payment_status'] ?? 'pending'] ?? ['Pending', 'bg-warning-lt'];
          $gatewayName = !empty($latestTx['gateway'])
              ? ucfirst(str_replace('_', ' ', (string)$latestTx['gateway']))
              : (($order['payment_method'] ?? '') === 'cashfree' ? 'Cashfree' : 'Manual / Offline');
          $txCount = count($txList);
        ?>

        <!-- Payment Information Card -->
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
            <h3 class="card-title fw-bold mb-0">
              <i class="ti ti-credit-card me-1 text-primary"></i> Payment Information
            </h3>
            <span class="badge <?= $psClass ?> fs-5"><?= e($psLabel) ?></span>
          </div>
          <div class="card-body">
            <div class="row g-3">
              <div class="col-sm-6 col-md-4">
                <div class="text-secondary small">Payment Method</div>
                <div class="fw-semibold text-dark text-uppercase">
                  <?= e($order['payment_method']) ?>
                  <?php if (!empty($settledTx['payment_method']) || !empty($latestTx['payment_method'])): ?>
                    <span class="text-secondary fw-normal">(<?= e($settledTx['payment_method'] ?? $latestTx['payment_method']) ?>)</span>
                  <?php endif; ?>
                </div>
              </div>
              <div class="col-sm-6 col-md-4">
                <div class="text-secondary small">Payment Gateway</div>
                <div class="fw-semibold text-dark"><?= e($gatewayName) ?></div>
              </div>
              <div class="col-sm-6 col-md-4">
                <div class="text-secondary small">Payment Amount</div>
                <div class="fw-bold text-dark">
                  <?= e(money_short_inr($latestTx['amount'] ?? $order['total'])) ?>
                  <span class="text-secondary fw-normal small"><?= e($latestTx['currency'] ?? 'INR') ?></span>
                </div>
              </div>
              <div class="col-sm-6 col-md-4">
                <div class="text-secondary small">Cashfree Order Reference</div>
                <div class="font-monospace small text-dark"><?= e(!empty($latestTx['gateway_order_id']) ? $latestTx['gateway_order_id'] : '—') ?></div>
              </div>
              <div class="col-sm-6 col-md-4">
                <div class="text-secondary small">Payment Transaction ID</div>
                <div class="font-monospace small text-dark"><?= e(!empty($settledTx['gateway_payment_id']) ? $settledTx['gateway_payment_id'] : (!empty($latestTx['gateway_payment_id']) ? $latestTx['gateway_payment_id'] : '—')) ?></div>
              </div>
              <div class="col-sm-6 col-md-4">
                <div class="text-secondary small">Payment Attempts</div>
                <div class="fw-semibold text-dark"><?= $txCount ?> attempt<?= $txCount === 1 ? '' : 's' ?></div>
              </div>
              <div class="col-sm-6 col-md-4">
                <div class="text-secondary small">Payment Creation Time</div>
                <div class="small text-dark">
                  <?= !empty($earliestTx['created_at']) ? date('d M Y, H:i:s', strtotime($earliestTx['created_at'])) : date('d M Y, H:i:s', strtotime($order['created_at'])) ?>
                </div>
              </div>
              <div class="col-sm-6 col-md-4">
                <div class="text-secondary small">Payment Confirmation Time</div>
                <div class="small text-dark">
                  <?= !empty($settledTx['updated_at']) ? date('d M Y, H:i:s', strtotime($settledTx['updated_at'])) : '—' ?>
                </div>
              </div>
              <div class="col-sm-12 col-md-4">
                <div class="text-secondary small">Sanitized Failure / Audit Reason</div>
                <div class="small <?= !empty($latestTx['failure_reason']) ? 'text-danger fw-medium' : 'text-secondary' ?>">
                  <?= !empty($latestTx['failure_reason']) ? e($latestTx['failure_reason']) : '—' ?>
                </div>
              </div>
            </div>
          </div>

          <?php if (!empty($txList)): ?>
            <div class="table-responsive border-top">
              <table class="table table-vcenter card-table table-sm mb-0">
                <thead>
                  <tr>
                    <th>Attempt</th>
                    <th>Gateway</th>
                    <th>Order Reference</th>
                    <th>Transaction ID</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Method</th>
                    <th>Failure / Note</th>
                    <th>Created</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($txList as $idx => $tx): ?>
                    <tr>
                      <td class="text-secondary small">#<?= $txCount - $idx ?></td>
                      <td class="small text-capitalize"><?= e($tx['gateway'] ?? 'cashfree') ?></td>
                      <td class="font-monospace small"><?= e($tx['gateway_order_id']) ?></td>
                      <td class="font-monospace small"><?= e($tx['gateway_payment_id'] ?: '—') ?></td>
                      <td class="small fw-medium"><?= e(money_short_inr($tx['amount'] ?? $order['total'])) ?></td>
                      <td>
                        <?php
                          $txCls = 'bg-warning-lt';
                          if ($tx['status'] === 'paid') $txCls = 'bg-success-lt';
                          elseif ($tx['status'] === 'failed') $txCls = 'bg-danger-lt';
                          elseif ($tx['status'] === 'cancelled') $txCls = 'bg-secondary-lt';
                          elseif ($tx['status'] === 'partially_refunded') $txCls = 'bg-purple-lt';
                          elseif ($tx['status'] === 'refunded') $txCls = 'bg-info-lt';
                        ?>
                        <span class="badge <?= $txCls ?> text-uppercase"><?= e(str_replace('_', ' ', (string)$tx['status'])) ?></span>
                      </td>
                      <td class="small text-uppercase"><?= e($tx['payment_method'] ?: '—') ?></td>
                      <td class="small text-secondary"><?= e($tx['failure_reason'] ?: ($tx['response_code'] ?: '—')) ?></td>
                      <td class="small text-secondary"><?= !empty($tx['created_at']) ? date('d M Y, H:i', strtotime($tx['created_at'])) : '—' ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <!-- Customer & Shipping Information Card -->
        <div class="card border-0 shadow-sm">
          <div class="card-header bg-transparent py-3">
            <h3 class="card-title fw-bold mb-0">Customer & Delivery Address</h3>
          </div>
          <div class="card-body">
            <div class="row g-3">
              <div class="col-md-6">
                <div class="text-secondary small fw-medium">Customer Name</div>
                <div class="fw-bold text-dark fs-3 mb-2"><?= e($order['customer_name']) ?></div>

                <div class="text-secondary small fw-medium">Contact Details</div>
                <div class="d-flex flex-column gap-1 mb-2">
                  <a href="mailto:<?= e($order['customer_email']) ?>" class="text-reset text-decoration-none">
                    <i class="ti ti-mail me-1 text-muted"></i> <?= e($order['customer_email']) ?>
                  </a>
                  <a href="tel:<?= e($order['customer_phone']) ?>" class="text-reset text-decoration-none">
                    <i class="ti ti-phone me-1 text-muted"></i> <?= e($order['customer_phone']) ?>
                  </a>
                </div>
              </div>

              <div class="col-md-6">
                <div class="text-secondary small fw-medium">Shipping Address</div>
                <div class="bg-light p-3 rounded text-dark">
                  <div class="fw-semibold"><?= nl2br(e($order['shipping_address'])) ?></div>
                  <div><?= e($order['shipping_city']) ?>, <?= e($order['shipping_state']) ?></div>
                  <div>Pincode: <strong><?= e($order['shipping_pincode']) ?></strong></div>
                  <div>Country: <?= e($order['shipping_country'] ?? 'India') ?></div>
                </div>
              </div>

              <?php if (!empty($order['business_name']) || !empty($order['gst_number'])): ?>
                <div class="col-12">
                  <div class="bg-light p-3 rounded text-dark border">
                    <div class="text-secondary small fw-medium mb-1">GST Billing Details</div>
                    <?php if (!empty($order['business_name'])): ?>
                      <div>Business Name: <strong><?= e($order['business_name']) ?></strong></div>
                    <?php endif; ?>
                    <?php if (!empty($order['gst_number'])): ?>
                      <div>GSTIN: <strong class="font-monospace"><?= e($order['gst_number']) ?></strong></div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>

              <?php if (!empty($order['customer_note'])): ?>
                <div class="col-12">
                  <div class="alert alert-info mb-0">
                    <div class="fw-bold"><i class="ti ti-notes me-1"></i> Customer Order Note:</div>
                    <div><?= e($order['customer_note']) ?></div>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <!-- Actions & Tracking (Right Column) -->
      <div class="col-lg-4">
        <!-- Update Status Card -->
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header bg-transparent py-3">
            <h3 class="card-title fw-bold mb-0">Update Order Status</h3>
          </div>
          <div class="card-body">
            <form action="<?= base_url('/admin/orders/' . (int)$order['id']) ?>" method="post">
              <?= csrf_field() ?>

              <div class="mb-3">
                <label class="form-label fw-semibold" for="order_status">Fulfillment Status</label>
                <select class="form-select" id="order_status" name="order_status">
                  <?php foreach (['pending' => 'Pending', 'confirmed' => 'Confirmed', 'printing' => 'Printing / Production', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'] as $stKey => $stLbl): ?>
                    <option value="<?= $stKey ?>" <?= $order['order_status'] === $stKey ? 'selected' : '' ?>><?= $stLbl ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold">Payment Status</label>
                <div class="d-flex align-items-center justify-content-between p-2 rounded bg-light border">
                  <span class="badge bg-dark-lt text-uppercase"><?= e($order['payment_method']) ?></span>
                  <span class="badge <?= $psClass ?>"><?= e($psLabel) ?></span>
                </div>
                <small class="form-hint">
                  <?= ($order['payment_method'] ?? '') === 'cashfree'
                      ? 'Verified exclusively by Cashfree webhook/API sync.'
                      : 'Use Audited Payment Reconciliation below to change offline payment status.' ?>
                </small>
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold" for="tracking_number">Courier AWB / Tracking #</label>
                <div class="input-icon">
                  <span class="input-icon-addon"><i class="ti ti-truck-delivery"></i></span>
                  <input type="text" class="form-control" id="tracking_number" name="tracking_number" value="<?= e($order['tracking_number'] ?? '') ?>" placeholder="e.g. DTDC-987654321">
                </div>
              </div>

              <button type="submit" class="btn btn-dark w-100 py-2 fw-semibold">
                <i class="ti ti-check me-1"></i> Update Order Status
              </button>
            </form>
          </div>
        </div>

        <!-- Order Metadata Card -->
        <div class="card border-0 shadow-sm">
          <div class="card-header bg-transparent py-3">
            <h3 class="card-title fw-bold mb-0">Order Metadata</h3>
          </div>
          <div class="card-body p-0">
            <div class="list-group list-group-flush">
              <div class="list-group-item d-flex justify-content-between py-2 px-3">
                <span class="text-secondary small">Order ID</span>
                <span class="font-monospace small">#<?= (int)$order['id'] ?></span>
              </div>
              <div class="list-group-item d-flex justify-content-between py-2 px-3">
                <span class="text-secondary small">Payment Mode</span>
                <span class="fw-semibold text-uppercase small"><?= e($order['payment_method']) ?></span>
              </div>
              <?php if (!empty($latestTx['gateway_order_id'])): ?>
                <div class="list-group-item d-flex justify-content-between py-2 px-3">
                  <span class="text-secondary small">Latest Gateway Order</span>
                  <span class="font-monospace small"><?= e($latestTx['gateway_order_id']) ?></span>
                </div>
              <?php endif; ?>
              <?php if (!empty($latestTx['gateway_payment_id'])): ?>
                <div class="list-group-item d-flex justify-content-between py-2 px-3">
                  <span class="text-secondary small">Gateway Payment ID</span>
                  <span class="font-monospace small"><?= e($latestTx['gateway_payment_id']) ?></span>
                </div>
              <?php endif; ?>
              <?php if (!empty($latestTx['response_code'])): ?>
                <div class="list-group-item d-flex justify-content-between py-2 px-3">
                  <span class="text-secondary small">Response Code</span>
                  <span class="badge bg-light text-dark border small"><?= e($latestTx['response_code']) ?></span>
                </div>
              <?php endif; ?>
              <div class="list-group-item d-flex justify-content-between py-2 px-3">
                <span class="text-secondary small">Placed At</span>
                <span class="text-secondary small"><?= date('d M Y, H:i', strtotime($order['created_at'])) ?></span>
              </div>
              <div class="list-group-item d-flex justify-content-between py-2 px-3">
                <span class="text-secondary small">Last Updated</span>
                <span class="text-secondary small"><?= date('d M Y, H:i', strtotime($order['updated_at'] ?? $order['created_at'])) ?></span>
              </div>
            </div>
            <?php if (($order['payment_method'] ?? '') === 'cashfree' && !empty($latestTx['gateway_order_id'])): ?>
              <div class="p-3 border-top">
                <form action="<?= base_url('/admin/orders/' . (int)$order['id'] . '/cashfree-sync') ?>" method="post">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-outline-primary btn-sm w-100">
                    <i class="ti ti-refresh me-1"></i> Sync Status from Cashfree
                  </button>
                </form>
              </div>
            <?php elseif (($order['payment_method'] ?? '') !== 'cashfree'): ?>
              <div class="p-3 border-top">
                <button type="button" class="btn btn-outline-secondary btn-sm w-100" data-bs-toggle="collapse" data-bs-target="#manual-reconcile-box">
                  <i class="ti ti-shield-check me-1"></i> Manual Payment Reconciliation
                </button>
                <div class="collapse mt-3" id="manual-reconcile-box">
                  <form action="<?= base_url('/admin/orders/' . (int)$order['id'] . '/payment-reconcile') ?>" method="post">
                    <?= csrf_field() ?>
                    <div class="mb-2">
                      <label class="form-label small fw-semibold" for="reconcile_status">Verified Payment Status</label>
                      <select class="form-select form-select-sm" id="reconcile_status" name="reconcile_status" required>
                        <?php foreach (['paid' => 'Paid', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'partially_refunded' => 'Partially Refunded', 'refunded' => 'Refunded'] as $rk => $rl): ?>
                          <option value="<?= $rk ?>" <?= ($order['payment_status'] ?? '') === $rk ? 'selected' : '' ?>><?= $rl ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="mb-2">
                      <label class="form-label small fw-semibold" for="reconcile_reference">Bank UTR / Receipt Reference *</label>
                      <input type="text" class="form-control form-control-sm font-monospace" id="reconcile_reference" name="reconcile_reference" minlength="4" maxlength="64" required placeholder="e.g. UTR4123987612">
                    </div>
                    <div class="mb-2">
                      <label class="form-label small fw-semibold" for="reconcile_reason">Audit Reason *</label>
                      <input type="text" class="form-control form-control-sm" id="reconcile_reason" name="reconcile_reason" minlength="8" maxlength="200" required placeholder="Verified in bank statement / cash receipt">
                    </div>
                    <button type="submit" class="btn btn-warning btn-sm w-100 fw-semibold">
                      Save Audited Payment Update
                    </button>
                  </form>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<?= $this->endSection() ?>
