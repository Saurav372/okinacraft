<?= $this->extend('admin/layout') ?>
<?= $this->section('admin_content') ?>

<?php
$isEdit = !empty($product);
$actionUrl = $isEdit ? base_url('/admin/products/' . (int)$product['id'] . '/edit') : base_url('/admin/products/new');
$variants = $product['variants'] ?? [['title' => 'Default Title', 'price' => $product['price'] ?? '0', 'sku' => '', 'inventory_qty' => 50, 'available' => 1]];
$images = $product['images'] ?? [];
$selectedCols = $product['collection_ids'] ?? [];
$options = $product['options'] ?? [];
$opt1Name = 'Color';
$opt2Name = 'Size';
if (!empty($options)) {
    $hasColor = false;
    $hasSize = false;
    foreach ($options as $opt) {
        if (stripos($opt['name'], 'color') !== false || stripos($opt['name'], 'colour') !== false) {
            $opt1Name = $opt['name'];
            $hasColor = true;
        } elseif (stripos($opt['name'], 'size') !== false) {
            $opt2Name = $opt['name'];
            $hasSize = true;
        }
    }
    if (!$hasColor && !$hasSize) {
        $opt1Name = $options[0]['name'] ?? 'Color';
        $opt2Name = $options[1]['name'] ?? 'Size';
    } elseif (!$hasColor && $hasSize && count($options) > 1) {
        foreach ($options as $opt) {
            if (stripos($opt['name'], 'size') === false) {
                $opt1Name = $opt['name'];
                break;
            }
        }
    }
}

$variantOpt1Values = [];
foreach ($variants as $vRow) {
    $o1 = trim((string)($vRow['option1'] ?? ''));
    if ($o1 !== '' && $o1 !== 'Default Title' && !in_array($o1, $variantOpt1Values, true)) {
        $variantOpt1Values[] = $o1;
    }
}
?>

<div class="page-header d-print-none">
  <div class="container-xl">
    <div class="row g-2 align-items-center">
      <div class="col">
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= base_url('/admin/products') ?>" class="text-secondary">Products</a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $isEdit ? 'Edit Product' : 'Add New' ?></li>
          </ol>
        </nav>
        <h2 class="page-title fw-bold">
          <?= $isEdit ? 'Edit: ' . e($product['title']) : 'Add New Product' ?>
        </h2>
      </div>
      <div class="col-auto ms-auto d-print-none">
        <div class="btn-list">
          <a href="<?= base_url('/admin/products') ?>" class="btn btn-outline-secondary">
            <i class="ti ti-arrow-left me-1"></i> Back to Products
          </a>
          <button type="submit" form="product-form" class="btn btn-dark" onclick="if(typeof tinymce!=='undefined')tinymce.triggerSave();">
            <i class="ti ti-check me-1"></i> <?= $isEdit ? 'Save Changes' : 'Create Product' ?>
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="page-body">
  <div class="container-xl">
    <form id="product-form" action="<?= $actionUrl ?>" method="post" enctype="multipart/form-data" onsubmit="if(typeof tinymce!=='undefined')tinymce.triggerSave();">
      <?= csrf_field() ?>

      <div class="row row-cards">
        <!-- Main Form Column -->
        <div class="col-lg-8">
          <!-- Basic Info Card -->
          <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-transparent py-3">
              <h3 class="card-title fw-bold mb-0">Product Details</h3>
            </div>
            <div class="card-body">
              <div class="mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-1">
                  <label class="form-label fw-semibold mb-0" for="title">Product Title <span class="text-danger">*</span></label>
                  <small class="text-muted">Tip: Text after <code>|</code> is hidden on listing cards and shown only on the product page.</small>
                </div>
                <input type="text" class="form-control" id="title" name="title" required value="<?= e($product['title'] ?? '') ?>" placeholder="e.g. Customized Oversized T-Shirt 240 GSM | Order Logo Printed Tees | Okina Craft">
              </div>

              <div class="row g-3 mb-3">
                <div class="col-md-6">
                  <label class="form-label fw-semibold" for="handle">URL Slug / Handle</label>
                  <div class="input-group">
                    <span class="input-group-text text-muted small">/products/</span>
                    <input type="text" class="form-control" id="handle" name="handle" value="<?= e($product['handle'] ?? '') ?>" placeholder="leave blank to auto-generate">
                  </div>
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold" for="vendor">Brand / Vendor</label>
                  <input type="text" class="form-control" id="vendor" name="vendor" value="<?= e($product['vendor'] ?? 'Okina Craft') ?>">
                </div>
              </div>

              <div class="row g-3 mb-3">
                <div class="col-md-6">
                  <label class="form-label fw-semibold" for="product_type">Product Category / Type</label>
                  <input type="text" class="form-control" id="product_type" name="product_type" value="<?= e($product['product_type'] ?? '') ?>" placeholder="Oversized T-Shirt, Mouse Pad, Mug, etc.">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold" for="tags">Tags (comma separated)</label>
                  <input type="text" class="form-control" id="tags" name="tags" value="<?= e($product['tags'] ?? '') ?>" placeholder="anime, oversized, cotton, bestseller">
                </div>
              </div>

              <div class="mb-0">
                <label class="form-label fw-semibold" for="body_html">Product Description (Visual Rich Text Editor)</label>
                <textarea class="form-control tinymce-editor" id="body_html" name="body_html" rows="10" placeholder="Type your product description, bullet points, fabric details..."><?= e($product['body_html'] ?? '') ?></textarea>
              </div>
            </div>
          </div>

          <!-- Product Media / Images Card -->
          <div class="card border-0 shadow-sm mb-3">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-transparent py-3">
              <div>
                <h3 class="card-title fw-bold mb-0">Product Images</h3>
                <div class="card-subtitle text-secondary small">Drag cards or use ← → to set display order. Assign each photo to a Color/Variant or leave as General.</div>
              </div>
              <span class="badge bg-secondary-lt font-monospace" id="product-images-count"><?= count($images) ?> image(s)</span>
            </div>
            <div class="card-body">
              <div class="mb-3">
                <div class="row g-2" id="existing-images-container">
                  <?php foreach ($images as $imIdx => $im): ?>
                    <?php
                      $savedVar = trim((string)($im['variant_value'] ?? ''));
                      $cardOpts = $variantOpt1Values;
                      if ($savedVar !== '' && !in_array($savedVar, $cardOpts, true)) {
                          $cardOpts[] = $savedVar;
                      }
                      $posNum = $imIdx + 1;
                      $badgeText = $posNum === 1 ? '#1 Featured' : ($posNum === 2 ? '#2 Hover' : '#' . $posNum);
                      $badgeCls = $posNum === 1 ? 'bg-dark text-white' : ($posNum === 2 ? 'bg-blue-lt text-blue' : 'bg-secondary-lt');
                    ?>
                    <div class="col-6 col-sm-3 col-md-2 existing-image-item" draggable="true">
                      <div class="card p-1 position-relative shadow-none border h-100" style="cursor: grab;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                          <span class="badge <?= $badgeCls ?> img-order-badge" style="font-size: 0.65rem;"><?= $badgeText ?></span>
                          <button type="button" class="btn btn-sm btn-outline-danger btn-icon" style="width: 20px; height: 20px;" onclick="removeImageCard(this)" title="Remove image">
                            <i class="ti ti-x" style="font-size: 0.75rem;"></i>
                          </button>
                        </div>
                        <div class="bg-white rounded border mb-1 d-flex align-items-center justify-content-center" style="aspect-ratio: 1 / 1; overflow: hidden;">
                          <img src="<?= base_url($im['src']) ?>" style="width: 100%; height: 100%; object-fit: contain;" alt="">
                        </div>
                        <input type="hidden" name="existing_images[]" value="<?= e($im['src']) ?>">
                        <select name="existing_image_variants[]" class="form-select form-select-sm image-variant-select mb-1" style="font-size: 0.75rem; padding-top: 0.18rem; padding-bottom: 0.18rem;" title="Assign image to Color / Variant">
                          <option value="" <?= $savedVar === '' ? 'selected' : '' ?>>All / General</option>
                          <?php foreach ($cardOpts as $optVal): ?>
                            <option value="<?= e($optVal) ?>" <?= strcasecmp($savedVar, $optVal) === 0 ? 'selected' : '' ?>><?= e($optVal) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <div class="btn-group btn-group-sm w-100 mt-auto">
                          <button type="button" class="btn btn-outline-secondary py-0" onclick="moveImageCard(this, -1)" title="Move Left / Earlier">
                            <i class="ti ti-arrow-left"></i>
                          </button>
                          <button type="button" class="btn btn-outline-secondary py-0" onclick="moveImageCard(this, 1)" title="Move Right / Later">
                            <i class="ti ti-arrow-right"></i>
                          </button>
                        </div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div id="no-images-placeholder" class="text-center text-muted small py-3 border rounded bg-light" style="<?= !empty($images) ? 'display:none;' : '' ?>">
                  No product images uploaded yet. Choose photos below to upload and organize them.
                </div>
              </div>

              <div class="row g-2 align-items-end">
                <div class="col-md-4">
                  <label class="form-label fw-semibold" for="upload-default-variant">Tag Uploaded Photos As</label>
                  <select id="upload-default-variant" class="form-select form-select-sm">
                    <option value="">All / General</option>
                    <?php foreach ($variantOpt1Values as $optVal): ?>
                      <option value="<?= e($optVal) ?>"><?= e($optVal) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-8">
                  <label class="form-label fw-semibold" for="product-new-images-input">Upload New Photos (multiple allowed)</label>
                  <input type="file" id="product-new-images-input" class="form-control form-control-sm" name="new_images[]" multiple accept="image/*">
                </div>
              </div>
              <div id="image-upload-status" class="small mt-2" style="display:none;"></div>
              <small class="form-hint d-block mt-1">Accepted formats: JPG, PNG, WebP (max 10 MB each). Recommended size: 1000×1000px. Upload and arrange order immediately before saving.</small>
            </div>
          </div>

          <!-- Variants & Pricing Matrix Card (Grouped by Option 1 / Color) -->
          <?php
            $variantGroups = [];
            $groupIndexMap = [];
            $knownSizes = ['XS', 'S', 'M', 'L', 'XL', '2XL', '3XL', '4XL', '5XL', 'FREE SIZE', 'STANDARD'];
            foreach ($variants as $v) {
                $rawOpt1 = trim((string)($v['option1'] ?? $v['title'] ?? ''));
                $rawOpt2 = trim((string)($v['option2'] ?? ''));
                if ($rawOpt2 === '' && in_array(strtoupper($rawOpt1), $knownSizes, true)) {
                    $rawOpt2 = $rawOpt1;
                    $rawOpt1 = '';
                }
                $gKey = strtolower($rawOpt1);
                if (!isset($groupIndexMap[$gKey])) {
                    $groupIndexMap[$gKey] = count($variantGroups);
                    $variantGroups[] = [
                        'opt1' => $rawOpt1,
                        'rows' => [],
                    ];
                }
                $variantGroups[$groupIndexMap[$gKey]]['rows'][] = [
                    'opt1'          => $rawOpt1,
                    'opt2'          => $rawOpt2,
                    'price'         => (string)($v['price'] ?? '0'),
                    'sku'           => (string)($v['sku'] ?? ''),
                    'inventory_qty' => (int)($v['inventory_qty'] ?? 50),
                    'available'     => !empty($v['available']) ? 1 : 0,
                ];
            }
          ?>
          <div class="card border-0 shadow-sm mb-3">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-transparent py-3">
              <div>
                <h3 class="card-title fw-bold mb-0">
                  Variants & Options
                  <span class="badge bg-secondary-lt ms-1 font-monospace" id="variants-group-summary"><?= count($variantGroups) ?> group(s) · <?= count($variants) ?> row(s)</span>
                </h3>
                <div class="card-subtitle text-secondary small">Grouped by Color / Option 1 — click any group to expand sizes, stock &amp; pricing</div>
              </div>
              <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="btn-group btn-group-sm" role="group" aria-label="Sort colors">
                  <button type="button" class="btn btn-outline-secondary" onclick="sortVariantGroups('az')" title="Sort color groups A to Z">
                    <i class="ti ti-sort-ascending-letters me-1"></i> A–Z
                  </button>
                  <button type="button" class="btn btn-outline-secondary" onclick="sortVariantGroups('za')" title="Sort color groups Z to A">
                    <i class="ti ti-sort-descending-letters me-1"></i> Z–A
                  </button>
                </div>
                <span class="text-secondary small fw-semibold">Opt 1:</span>
                <input type="text" name="option1_name" value="<?= e($opt1Name) ?>" class="form-control form-control-sm" style="width: 90px;" placeholder="Color">
                <span class="text-secondary small fw-semibold">Opt 2:</span>
                <input type="text" name="option2_name" value="<?= e($opt2Name) ?>" class="form-control form-control-sm" style="width: 90px;" placeholder="Size">
              </div>
            </div>

            <div class="card-body p-2" id="variant-groups-container">
              <?php foreach ($variantGroups as $gIdx => $grp): ?>
                <?php
                  $isOpen = ($gIdx === 0);
                  $gColorInfo = $grp['opt1'] !== '' ? color_hex_by_name($grp['opt1']) : ['hex' => '#e2e8f0', 'light' => true];
                  $rowCount = count($grp['rows']);
                ?>
                <div class="border rounded mb-2 bg-white variant-group-card">
                  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-2 py-2 bg-light border-bottom variant-group-header" style="cursor: pointer;" onclick="toggleVariantGroup(this, event)">
                    <div class="d-flex align-items-center gap-2 flex-grow-1 min-w-0">
                      <span class="variant-group-drag-handle text-muted px-1" style="cursor: grab;" title="Drag to change color order" onclick="event.stopPropagation()" onmousedown="this.closest('.variant-group-card').setAttribute('draggable','true')">
                        <i class="ti ti-grip-vertical"></i>
                      </span>
                      <span class="badge <?= $gIdx === 0 ? 'bg-dark text-white' : 'bg-secondary-lt' ?> font-monospace variant-group-order-badge" style="font-size: 0.7rem;">
                        <?= $gIdx === 0 ? '#1 Default' : '#' . ($gIdx + 1) ?>
                      </span>
                      <span class="variant-group-dot flex-shrink-0" style="width: 14px; height: 14px; border-radius: 50%; background: <?= e($gColorInfo['hex']) ?>; border: 1px solid rgba(0,0,0,0.2);"></span>
                      <input
                        type="text"
                        value="<?= e($grp['opt1']) ?>"
                        class="form-control form-control-sm fw-semibold variant-group-opt1-input"
                        style="max-width: 190px;"
                        placeholder="Color / Option 1 (or leave blank)"
                        onclick="event.stopPropagation()"
                        oninput="onVariantGroupNameInput(this)"
                      >
                      <span class="badge bg-secondary-lt font-monospace variant-group-count-badge"><?= $rowCount ?> <?= $rowCount === 1 ? 'size' : 'sizes' ?></span>
                    </div>
                    <div class="d-flex align-items-center gap-1" onclick="event.stopPropagation()">
                      <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary px-2 py-1" onclick="moveVariantGroup(this, -1)" title="Move Up (earlier on storefront)">
                          <i class="ti ti-arrow-up"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary px-2 py-1" onclick="moveVariantGroup(this, 1)" title="Move Down (later on storefront)">
                          <i class="ti ti-arrow-down"></i>
                        </button>
                      </div>
                      <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2" onclick="addSizeRowToGroup(this)" title="Add size to this color">
                        <i class="ti ti-plus me-1"></i> Add Size
                      </button>
                      <button type="button" class="btn btn-sm btn-outline-danger btn-icon" style="width: 28px; height: 28px;" onclick="removeVariantGroup(this)" title="Delete this color group">
                        <i class="ti ti-trash"></i>
                      </button>
                      <button type="button" class="btn btn-sm btn-ghost-secondary btn-icon variant-group-chevron-btn" style="width: 28px; height: 28px;" onclick="toggleVariantGroup(this.closest('.variant-group-header'))" aria-label="Toggle group">
                        <i class="ti <?= $isOpen ? 'ti-chevron-down' : 'ti-chevron-right' ?>"></i>
                      </button>
                    </div>
                  </div>

                  <div class="table-responsive variant-group-body" style="<?= $isOpen ? '' : 'display:none;' ?>">
                    <table class="table table-sm table-vcenter card-table mb-0">
                      <thead>
                        <tr>
                          <th>Option 2 (Size)</th>
                          <th style="width: 130px;">Price (₹)</th>
                          <th style="width: 140px;">SKU</th>
                          <th style="width: 95px;">Stock</th>
                          <th style="width: 70px;">Avail</th>
                          <th class="w-1"></th>
                        </tr>
                      </thead>
                      <tbody class="variant-group-tbody">
                        <?php foreach ($grp['rows'] as $row): ?>
                          <tr class="variant-row">
                            <td>
                              <input type="hidden" name="variant_opt1[]" class="variant-row-opt1" value="<?= e($row['opt1']) ?>">
                              <input type="text" name="variant_opt2[]" value="<?= e($row['opt2']) ?>" class="form-control form-control-sm" placeholder="e.g. S, M, L, XL (optional)">
                            </td>
                            <td>
                              <div class="input-group input-group-sm">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" min="0" name="variant_price[]" value="<?= e($row['price']) ?>" class="form-control">
                              </div>
                            </td>
                            <td>
                              <input type="text" name="variant_sku[]" value="<?= e($row['sku']) ?>" class="form-control form-control-sm" placeholder="SKU-123">
                            </td>
                            <td>
                              <input type="number" min="0" name="variant_qty[]" value="<?= (int)$row['inventory_qty'] ?>" class="form-control form-control-sm">
                            </td>
                            <td>
                              <label class="form-check form-switch m-0">
                                <input type="hidden" name="variant_available[]" class="variant-available-val" value="<?= $row['available'] ? '1' : '0' ?>">
                                <input type="checkbox" class="form-check-input variant-available-toggle" <?= $row['available'] ? 'checked' : '' ?> onchange="this.previousElementSibling.value = this.checked ? '1' : '0';">
                              </label>
                            </td>
                            <td>
                              <button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="removeVariantRow(this)" title="Remove Size">
                                <i class="ti ti-trash"></i>
                              </button>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="card-footer d-flex flex-wrap gap-2 bg-transparent py-2">
              <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addVariantGroup(false)">
                <i class="ti ti-plus me-1"></i> Add Color Group
              </button>
              <button type="button" class="btn btn-sm btn-outline-primary" onclick="addVariantGroup(true)">
                <i class="ti ti-shirt me-1"></i> Add Color with S–2XL Sizes
              </button>
            </div>
          </div>

          <!-- Tiered Bulk Pricing Card -->
          <?php
            $hasBulk = !empty($product['enable_bulk_pricing']);
            $tiers = !empty($product['bulk_tiers']) ? $product['bulk_tiers'] : (!empty($product['bulk_tiers_json']) ? (json_decode((string)$product['bulk_tiers_json'], true) ?: []) : []);
          ?>
          <div class="card border-0 shadow-sm mb-3">
            <div class="card-header d-flex justify-content-between align-items-center bg-transparent py-3">
              <div>
                <h3 class="card-title fw-bold mb-0">Tiered Bulk Pricing</h3>
                <div class="card-subtitle text-secondary small">Volume-based discount intervals (e.g. 10, 50, 100, 200, 500 units)</div>
              </div>
              <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" name="enable_bulk_pricing" id="enable_bulk_pricing" value="1" <?= $hasBulk ? 'checked' : '' ?> onchange="toggleBulkTiers(this.checked)">
                <label class="form-check-label fw-semibold" for="enable_bulk_pricing">Enable Bulk Pricing</label>
              </div>
            </div>

            <div class="card-body" id="bulk-tiers-container" style="<?= $hasBulk ? '' : 'display:none;' ?>">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 bg-light rounded mb-3 border">
                <div>
                  <div class="text-secondary small fw-semibold">STOREFRONT PRICE DISPLAY PREVIEW</div>
                  <div class="d-flex align-items-center gap-2 mt-1">
                    <span class="fs-2 fw-bold text-dark" id="preview-range-text">₹299.00 – ₹549.00 each</span>
                    <span class="badge bg-green-lt fw-bold px-2 py-1" id="preview-max-discount">Up to 45.5% OFF</span>
                  </div>
                </div>
                <div class="btn-group">
                  <button type="button" class="btn btn-sm btn-outline-primary" onclick="loadDefaultTiers()">
                    <i class="ti ti-wand me-1"></i> Load Standard Intervals (10, 50, 100, 200, 500)
                  </button>
                  <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addTierRow()">
                    <i class="ti ti-plus me-1"></i> Add Tier
                  </button>
                </div>
              </div>

              <div class="table-responsive">
                <table class="table table-vcenter card-table" id="tiers-table">
                  <thead>
                    <tr>
                      <th style="width: 140px;">Min Qty <span class="text-danger">*</span></th>
                      <th style="width: 140px;">Max Qty</th>
                      <th style="width: 180px;">Unit Price (INR) <span class="text-danger">*</span></th>
                      <th style="width: 140px;">Discount %</th>
                      <th style="width: 50px;"></th>
                    </tr>
                  </thead>
                  <tbody id="tiers-tbody">
                    <?php if (!empty($tiers)): ?>
                      <?php foreach ($tiers as $tIdx => $t): ?>
                        <tr class="tier-row">
                          <td>
                            <input type="number" min="1" name="tier_min_qty[]" value="<?= (int)($t['min_qty'] ?? 1) ?>" class="form-control form-control-sm tier-min" required oninput="calcTierDiscounts()">
                          </td>
                          <td>
                            <input type="number" min="1" name="tier_max_qty[]" value="<?= isset($t['max_qty']) && $t['max_qty'] !== null ? (int)$t['max_qty'] : '' ?>" class="form-control form-control-sm tier-max" placeholder="and above" oninput="calcTierDiscounts()">
                          </td>
                          <td>
                            <div class="input-group input-group-sm">
                              <span class="input-group-text">₹</span>
                              <input type="number" step="0.01" min="0" name="tier_unit_price[]" value="<?= e((string)($t['unit_price'] ?? '0.00')) ?>" class="form-control tier-price" required oninput="onTierPriceInput(this)">
                            </div>
                          </td>
                          <td>
                            <div class="input-group input-group-sm">
                              <input type="number" step="0.1" min="0" max="100" name="tier_discount_percent[]" value="<?= e((string)($t['discount_percent'] ?? '0.0')) ?>" class="form-control tier-discount" oninput="onTierDiscountInput(this)">
                              <span class="input-group-text">%</span>
                            </div>
                          </td>
                          <td>
                            <button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="removeTierRow(this)" title="Delete Tier">
                              <i class="ti ti-trash"></i>
                            </button>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <tr class="tier-row">
                        <td><input type="number" min="1" name="tier_min_qty[]" value="1" class="form-control form-control-sm tier-min" required oninput="calcTierDiscounts()"></td>
                        <td><input type="number" min="1" name="tier_max_qty[]" value="9" class="form-control form-control-sm tier-max" placeholder="and above" oninput="calcTierDiscounts()"></td>
                        <td>
                          <div class="input-group input-group-sm">
                            <span class="input-group-text">₹</span>
                            <input type="number" step="0.01" min="0" name="tier_unit_price[]" value="<?= e((string)($product['price'] ?? '549.00')) ?>" class="form-control tier-price" required oninput="onTierPriceInput(this)">
                          </div>
                        </td>
                        <td>
                          <div class="input-group input-group-sm">
                            <input type="number" step="0.1" min="0" max="100" name="tier_discount_percent[]" value="0.0" class="form-control tier-discount" oninput="onTierDiscountInput(this)">
                            <span class="input-group-text">%</span>
                          </div>
                        </td>
                        <td>
                          <button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="removeTierRow(this)" title="Delete Tier">
                            <i class="ti ti-trash"></i>
                          </button>
                        </td>
                      </tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
              <small class="text-secondary mt-2 d-block">
                Leave "Max Qty" empty on the highest tier to indicate unlimited units (e.g., 500+). Prices apply automatically when customers reach the quantity threshold on the storefront.
              </small>
            </div>
          </div>
        </div>

        <!-- Sidebar Column -->
        <div class="col-lg-4">
          <!-- Pricing Card -->
          <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-transparent py-3">
              <h3 class="card-title fw-bold mb-0">Base Pricing</h3>
            </div>
            <div class="card-body">
              <div class="mb-3">
                <label class="form-label fw-semibold" for="price">Selling Price (INR) <span class="text-danger">*</span></label>
                <div class="input-group">
                  <span class="input-group-text">₹</span>
                  <input type="number" step="0.01" min="0" class="form-control" id="price" name="price" required value="<?= e((string)($product['price'] ?? '0.00')) ?>">
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold" for="compare_at_price">Compare-at Price (MRP)</label>
                <div class="input-group">
                  <span class="input-group-text">₹</span>
                  <input type="number" step="0.01" min="0" class="form-control" id="compare_at_price" name="compare_at_price" value="<?= e((string)($product['compare_at_price'] ?? '')) ?>" placeholder="Original price">
                </div>
                <small class="form-hint">Displayed crossed-out to show customer savings.</small>
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold" for="gst_rate">GST Rate (%)</label>
                <div class="input-group">
                  <input type="number" step="0.01" min="0" max="100" class="form-control" id="gst_rate" name="gst_rate" value="<?= e((string)($product['gst_rate'] ?? '5.00')) ?>">
                  <span class="input-group-text">%</span>
                </div>
                <div class="d-flex flex-wrap gap-1 mt-1">
                  <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="document.getElementById('gst_rate').value='0.00'">0%</button>
                  <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="document.getElementById('gst_rate').value='5.00'">5% (Apparel)</button>
                  <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="document.getElementById('gst_rate').value='12.00'">12%</button>
                  <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="document.getElementById('gst_rate').value='18.00'">18%</button>
                </div>
                <small class="form-hint">GST % already included in product price (used for tax breakdown at checkout &amp; invoices).</small>
              </div>

              <div class="mb-0">
                <label class="form-label fw-semibold" for="hsn_code">HSN Code (Optional)</label>
                <input type="text" class="form-control" id="hsn_code" name="hsn_code" value="<?= e($product['hsn_code'] ?? '6109') ?>" placeholder="e.g. 6109">
                <small class="form-hint">HSN code for GST invoices (e.g. 6109 for T-shirts).</small>
              </div>
            </div>
          </div>

          <!-- Status & Availability Card -->
          <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-transparent py-3">
              <h3 class="card-title fw-bold mb-0">Visibility & Settings</h3>
            </div>
            <div class="card-body">
              <div class="mb-3">
                <label class="form-label fw-semibold" for="status">Catalog Status</label>
                <select class="form-select" id="status" name="status">
                  <option value="active" <?= ($product['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active (Visible in Store)</option>
                  <option value="draft" <?= ($product['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft (Hidden)</option>
                </select>
              </div>

              <div class="mb-3">
                <label class="form-check form-switch">
                  <input type="checkbox" class="form-check-input" name="available" id="available-toggle" value="1" <?= ($product['available'] ?? 1) ? 'checked' : '' ?>>
                  <span class="form-check-label fw-semibold">In Stock</span>
                </label>
                <small class="text-secondary d-block ps-4">When toggled off, shows "Sold Out" button on storefront.</small>
              </div>

              <div class="mb-3">
                <label class="form-check form-switch">
                  <input type="checkbox" class="form-check-input" name="allow_custom_upload" value="1" <?= !empty($product['allow_custom_upload']) ? 'checked' : '' ?>>
                  <span class="form-check-label fw-semibold">Customer Custom Artwork Upload</span>
                </label>
                <small class="text-secondary d-block ps-4">Allows buyer to upload custom design / logo on PDP before adding to cart.</small>
              </div>

              <div class="mb-0">
                <label class="form-check form-switch">
                  <input type="checkbox" class="form-check-input" name="free_delivery" value="1" <?= !empty($product['free_delivery']) ? 'checked' : '' ?>>
                  <span class="form-check-label fw-semibold">FREE Delivery Badge</span>
                </label>
                <small class="text-secondary d-block ps-4">Displays green "FREE Delivery" tag and waives shipping fees.</small>
              </div>
            </div>
          </div>

          <!-- Collections Card -->
          <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-transparent py-3">
              <h3 class="card-title fw-bold mb-0">Collections Assignment</h3>
            </div>
            <div class="card-body">
              <div class="text-secondary small mb-2">Select collections where this product will appear:</div>
              <div class="d-flex flex-column gap-2">
                <?php foreach ($collections as $c): ?>
                  <label class="form-check m-0">
                    <input type="checkbox" class="form-check-input" name="collection_ids[]" value="<?= (int)$c['id'] ?>" <?= in_array((int)$c['id'], $selectedCols, true) ? 'checked' : '' ?>>
                    <span class="form-check-label"><?= e($c['title']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>

          <!-- Save Actions Card -->
          <div class="card border-0 shadow-sm">
            <div class="card-body">
              <button type="submit" class="btn btn-dark w-100 py-2 fw-semibold mb-2" onclick="if(typeof tinymce!=='undefined')tinymce.triggerSave();">
                <i class="ti ti-check me-1"></i> <?= $isEdit ? 'Save Changes' : 'Publish Product' ?>
              </button>
              <?php if ($isEdit): ?>
                <a href="<?= base_url('/products/' . $product['handle']) ?>" target="_blank" class="btn btn-outline-secondary w-100">
                  <i class="ti ti-external-link me-1"></i> View on Storefront
                </a>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
  function getUniqueVariantOption1Values() {
    var vals = [];
    document.querySelectorAll('input[name="variant_opt1[]"]').forEach(function (inp) {
      var v = (inp.value || '').trim();
      if (v && v !== 'Default Title' && vals.indexOf(v) === -1) {
        vals.push(v);
      }
    });
    return vals;
  }

  function syncImageVariantDropdowns() {
    var opt1Vals = getUniqueVariantOption1Values();
    var selects = Array.from(document.querySelectorAll('.image-variant-select'));
    var defaultSelect = document.getElementById('upload-default-variant');
    if (defaultSelect) selects.push(defaultSelect);

    selects.forEach(function (sel) {
      var curVal = sel.value;
      var localOpts = opt1Vals.slice();
      if (curVal && localOpts.indexOf(curVal) === -1) {
        localOpts.push(curVal);
      }
      sel.innerHTML = '<option value="">All / General</option>';
      localOpts.forEach(function (ov) {
        var opt = document.createElement('option');
        opt.value = ov;
        opt.textContent = ov;
        if (curVal && curVal.toLowerCase() === ov.toLowerCase()) {
          opt.selected = true;
        }
        sel.appendChild(opt);
      });
    });
  }

  function refreshImageOrderBadges() {
    var container = document.getElementById('existing-images-container');
    if (!container) return;
    var items = container.querySelectorAll('.existing-image-item');
    items.forEach(function (item, idx) {
      var badge = item.querySelector('.img-order-badge');
      if (!badge) return;
      var pos = idx + 1;
      badge.className = 'badge img-order-badge ' + (pos === 1 ? 'bg-dark text-white' : (pos === 2 ? 'bg-blue-lt text-blue' : 'bg-secondary-lt'));
      badge.textContent = pos === 1 ? '#1 Featured' : (pos === 2 ? '#2 Hover' : '#' + pos);
    });

    var countBadge = document.getElementById('product-images-count');
    if (countBadge) countBadge.textContent = items.length + ' image(s)';

    var placeholder = document.getElementById('no-images-placeholder');
    if (placeholder) placeholder.style.display = items.length === 0 ? '' : 'none';
  }

  function moveImageCard(btn, direction) {
    var card = btn.closest('.existing-image-item');
    var container = document.getElementById('existing-images-container');
    if (!card || !container) return;
    if (direction < 0 && card.previousElementSibling) {
      container.insertBefore(card, card.previousElementSibling);
    } else if (direction > 0 && card.nextElementSibling) {
      container.insertBefore(card.nextElementSibling, card);
    }
    refreshImageOrderBadges();
  }

  function removeImageCard(btn) {
    var card = btn.closest('.existing-image-item');
    if (card) card.remove();
    refreshImageOrderBadges();
  }

  function createImageCard(src, url, defaultVariant) {
    var col = document.createElement('div');
    col.className = 'col-6 col-sm-3 col-md-2 existing-image-item';
    col.setAttribute('draggable', 'true');

    col.innerHTML = `
      <div class="card p-1 position-relative shadow-none border h-100" style="cursor: grab;">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <span class="badge bg-secondary-lt img-order-badge" style="font-size: 0.65rem;">#</span>
          <button type="button" class="btn btn-sm btn-outline-danger btn-icon" style="width: 20px; height: 20px;" onclick="removeImageCard(this)" title="Remove image">
            <i class="ti ti-x" style="font-size: 0.75rem;"></i>
          </button>
        </div>
        <div class="bg-white rounded border mb-1 d-flex align-items-center justify-content-center" style="aspect-ratio: 1 / 1; overflow: hidden;">
          <img src="" style="width: 100%; height: 100%; object-fit: contain;" alt="">
        </div>
        <input type="hidden" name="existing_images[]" value="">
        <select name="existing_image_variants[]" class="form-select form-select-sm image-variant-select mb-1" style="font-size: 0.75rem; padding-top: 0.18rem; padding-bottom: 0.18rem;" title="Assign image to Color / Variant"></select>
        <div class="btn-group btn-group-sm w-100 mt-auto">
          <button type="button" class="btn btn-outline-secondary py-0" onclick="moveImageCard(this, -1)" title="Move Left / Earlier">
            <i class="ti ti-arrow-left"></i>
          </button>
          <button type="button" class="btn btn-outline-secondary py-0" onclick="moveImageCard(this, 1)" title="Move Right / Later">
            <i class="ti ti-arrow-right"></i>
          </button>
        </div>
      </div>
    `;

    col.querySelector('img').src = url;
    col.querySelector('input[name="existing_images[]"]').value = src;
    var sel = col.querySelector('.image-variant-select');
    var opt = document.createElement('option');
    opt.value = defaultVariant || '';
    opt.textContent = defaultVariant || 'All / General';
    opt.selected = true;
    sel.appendChild(opt);
    return col;
  }

  function toggleVariantGroup(headerEl, ev) {
    if (ev && ev.target && ev.target.closest('input, button, select')) return;
    var card = headerEl.closest('.variant-group-card');
    if (!card) return;
    var body = card.querySelector('.variant-group-body');
    var icon = card.querySelector('.variant-group-chevron-btn i');
    if (!body) return;
    var isHidden = body.style.display === 'none';
    body.style.display = isHidden ? '' : 'none';
    if (icon) {
      icon.className = isHidden ? 'ti ti-chevron-down' : 'ti ti-chevron-right';
    }
  }

  function refreshVariantGroupCounts() {
    var groups = document.querySelectorAll('#variant-groups-container .variant-group-card');
    var totalRows = 0;
    groups.forEach(function (g, idx) {
      var cnt = g.querySelectorAll('.variant-row').length;
      totalRows += cnt;
      var badge = g.querySelector('.variant-group-count-badge');
      if (badge) badge.textContent = cnt + (cnt === 1 ? ' size' : ' sizes');
      var orderBadge = g.querySelector('.variant-group-order-badge');
      if (orderBadge) {
        var pos = idx + 1;
        orderBadge.className = 'badge font-monospace variant-group-order-badge ' + (pos === 1 ? 'bg-dark text-white' : 'bg-secondary-lt');
        orderBadge.textContent = pos === 1 ? '#1 Default' : '#' + pos;
      }
    });
    var summary = document.getElementById('variants-group-summary');
    if (summary) summary.textContent = groups.length + ' group(s) · ' + totalRows + ' row(s)';
  }

  function moveVariantGroup(btn, direction) {
    var card = btn.closest('.variant-group-card');
    var container = document.getElementById('variant-groups-container');
    if (!card || !container) return;
    if (direction < 0 && card.previousElementSibling) {
      container.insertBefore(card, card.previousElementSibling);
    } else if (direction > 0 && card.nextElementSibling) {
      container.insertBefore(card.nextElementSibling, card);
    }
    refreshVariantGroupCounts();
    syncImageVariantDropdowns();
  }

  function sortVariantGroups(mode) {
    var container = document.getElementById('variant-groups-container');
    if (!container) return;
    var cards = Array.from(container.querySelectorAll('.variant-group-card'));
    cards.sort(function (a, b) {
      var nameA = (a.querySelector('.variant-group-opt1-input')?.value || '').trim().toLowerCase();
      var nameB = (b.querySelector('.variant-group-opt1-input')?.value || '').trim().toLowerCase();
      return mode === 'za' ? nameB.localeCompare(nameA) : nameA.localeCompare(nameB);
    });
    cards.forEach(function (c) {
      container.appendChild(c);
    });
    refreshVariantGroupCounts();
    syncImageVariantDropdowns();
  }

  function onVariantGroupNameInput(input) {
    var card = input.closest('.variant-group-card');
    if (!card) return;
    var newVal = input.value;
    card.querySelectorAll('.variant-row-opt1').forEach(function (hiddenInp) {
      hiddenInp.value = newVal;
    });
    var dot = card.querySelector('.variant-group-dot');
    if (dot) {
      var probe = document.createElement('span');
      probe.style.color = newVal.trim().toLowerCase().replace(/\s+/g, '');
      dot.style.background = probe.style.color || '#cbd5e1';
    }
    syncImageVariantDropdowns();
  }

  function createVariantRowElement(opt1Val, opt2Val) {
    var basePrice = document.getElementById('price') ? (document.getElementById('price').value || '0.00') : '0.00';
    var tr = document.createElement('tr');
    tr.className = 'variant-row';
    tr.innerHTML = `
      <td>
        <input type="hidden" name="variant_opt1[]" class="variant-row-opt1" value="">
        <input type="text" name="variant_opt2[]" value="" class="form-control form-control-sm" placeholder="e.g. S, M, L, XL (optional)">
      </td>
      <td>
        <div class="input-group input-group-sm">
          <span class="input-group-text">₹</span>
          <input type="number" step="0.01" min="0" name="variant_price[]" value="" class="form-control">
        </div>
      </td>
      <td><input type="text" name="variant_sku[]" value="" class="form-control form-control-sm" placeholder="SKU-123"></td>
      <td><input type="number" min="0" name="variant_qty[]" value="50" class="form-control form-control-sm"></td>
      <td>
        <label class="form-check form-switch m-0">
          <input type="hidden" name="variant_available[]" class="variant-available-val" value="1">
          <input type="checkbox" class="form-check-input variant-available-toggle" checked onchange="this.previousElementSibling.value = this.checked ? '1' : '0';">
        </label>
      </td>
      <td>
        <button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="removeVariantRow(this)" title="Remove Size">
          <i class="ti ti-trash"></i>
        </button>
      </td>
    `;
    tr.querySelector('.variant-row-opt1').value = opt1Val || '';
    tr.querySelector('input[name="variant_opt2[]"]').value = opt2Val || '';
    tr.querySelector('input[name="variant_price[]"]').value = basePrice;
    return tr;
  }

  function addSizeRowToGroup(btn) {
    var card = btn.closest('.variant-group-card');
    if (!card) return;
    var tbody = card.querySelector('.variant-group-tbody');
    var groupInput = card.querySelector('.variant-group-opt1-input');
    var opt1Val = groupInput ? groupInput.value : '';
    var body = card.querySelector('.variant-group-body');
    var icon = card.querySelector('.variant-group-chevron-btn i');
    if (body && body.style.display === 'none') {
      body.style.display = '';
      if (icon) icon.className = 'ti ti-chevron-down';
    }
    if (tbody) {
      tbody.appendChild(createVariantRowElement(opt1Val, ''));
    }
    refreshVariantGroupCounts();
  }

  function removeVariantGroup(btn) {
    var groups = document.querySelectorAll('#variant-groups-container .variant-group-card');
    if (groups.length <= 1) {
      alert('A product must have at least one variant group.');
      return;
    }
    var card = btn.closest('.variant-group-card');
    if (card) card.remove();
    refreshVariantGroupCounts();
    syncImageVariantDropdowns();
  }

  function addVariantGroup(withStandardSizes) {
    var container = document.getElementById('variant-groups-container');
    if (!container) return;
    var sizes = withStandardSizes ? ['S', 'M', 'L', 'XL', '2XL'] : [''];
    var card = document.createElement('div');
    card.className = 'border rounded mb-2 bg-white variant-group-card';
    card.innerHTML = `
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-2 py-2 bg-light border-bottom variant-group-header" style="cursor: pointer;" onclick="toggleVariantGroup(this, event)">
        <div class="d-flex align-items-center gap-2 flex-grow-1 min-w-0">
          <span class="variant-group-drag-handle text-muted px-1" style="cursor: grab;" title="Drag to change color order" onclick="event.stopPropagation()" onmousedown="this.closest('.variant-group-card').setAttribute('draggable','true')">
            <i class="ti ti-grip-vertical"></i>
          </span>
          <span class="badge bg-secondary-lt font-monospace variant-group-order-badge" style="font-size: 0.7rem;">#</span>
          <span class="variant-group-dot flex-shrink-0" style="width: 14px; height: 14px; border-radius: 50%; background: #cbd5e1; border: 1px solid rgba(0,0,0,0.2);"></span>
          <input type="text" value="" class="form-control form-control-sm fw-semibold variant-group-opt1-input" style="max-width: 190px;" placeholder="New Color Name (e.g. Olive)" onclick="event.stopPropagation()" oninput="onVariantGroupNameInput(this)">
          <span class="badge bg-secondary-lt font-monospace variant-group-count-badge">${sizes.length} ${sizes.length === 1 ? 'size' : 'sizes'}</span>
        </div>
        <div class="d-flex align-items-center gap-1" onclick="event.stopPropagation()">
          <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary px-2 py-1" onclick="moveVariantGroup(this, -1)" title="Move Up (earlier on storefront)">
              <i class="ti ti-arrow-up"></i>
            </button>
            <button type="button" class="btn btn-outline-secondary px-2 py-1" onclick="moveVariantGroup(this, 1)" title="Move Down (later on storefront)">
              <i class="ti ti-arrow-down"></i>
            </button>
          </div>
          <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2" onclick="addSizeRowToGroup(this)" title="Add size to this color">
            <i class="ti ti-plus me-1"></i> Add Size
          </button>
          <button type="button" class="btn btn-sm btn-outline-danger btn-icon" style="width: 28px; height: 28px;" onclick="removeVariantGroup(this)" title="Delete this color group">
            <i class="ti ti-trash"></i>
          </button>
          <button type="button" class="btn btn-sm btn-ghost-secondary btn-icon variant-group-chevron-btn" style="width: 28px; height: 28px;" onclick="toggleVariantGroup(this.closest('.variant-group-header'))" aria-label="Toggle group">
            <i class="ti ti-chevron-down"></i>
          </button>
        </div>
      </div>
      <div class="table-responsive variant-group-body">
        <table class="table table-sm table-vcenter card-table mb-0">
          <thead>
            <tr>
              <th>Option 2 (Size)</th>
              <th style="width: 130px;">Price (₹)</th>
              <th style="width: 140px;">SKU</th>
              <th style="width: 95px;">Stock</th>
              <th style="width: 70px;">Avail</th>
              <th class="w-1"></th>
            </tr>
          </thead>
          <tbody class="variant-group-tbody"></tbody>
        </table>
      </div>
    `;
    var tbody = card.querySelector('.variant-group-tbody');
    sizes.forEach(function (sz) {
      tbody.appendChild(createVariantRowElement('', sz));
    });
    container.appendChild(card);
    refreshVariantGroupCounts();
    var nameInp = card.querySelector('.variant-group-opt1-input');
    if (nameInp) nameInp.focus();
  }

  function removeVariantRow(btn) {
    var allRows = document.querySelectorAll('#variant-groups-container .variant-row');
    if (allRows.length <= 1) {
      alert('A product must have at least one variant/option row.');
      return;
    }
    var card = btn.closest('.variant-group-card');
    btn.closest('.variant-row').remove();
    if (card && card.querySelectorAll('.variant-row').length === 0) {
      card.remove();
    }
    refreshVariantGroupCounts();
    syncImageVariantDropdowns();
  }

  // Tiered Bulk Pricing Admin Logic
  function toggleBulkTiers(enabled) {
    var c = document.getElementById('bulk-tiers-container');
    if (c) c.style.display = enabled ? '' : 'none';
    if (enabled) calcTierDiscounts();
  }

  function onTierPriceInput(input) {
    var row = input.closest('.tier-row');
    var basePrice = parseFloat(document.getElementById('price').value) || 0;
    var price = parseFloat(input.value) || 0;
    var discInput = row.querySelector('.tier-discount');
    if (basePrice > 0 && price <= basePrice) {
      discInput.value = (((basePrice - price) / basePrice) * 100).toFixed(1);
    } else {
      discInput.value = '0.0';
    }
    calcTierDiscounts();
  }

  function onTierDiscountInput(input) {
    var row = input.closest('.tier-row');
    var basePrice = parseFloat(document.getElementById('price').value) || 0;
    var disc = parseFloat(input.value) || 0;
    var priceInput = row.querySelector('.tier-price');
    if (basePrice > 0) {
      var calcPrice = basePrice * (1 - (disc / 100));
      priceInput.value = Math.max(0, calcPrice).toFixed(2);
    }
    calcTierDiscounts();
  }

  function removeTierRow(btn) {
    var tbody = document.getElementById('tiers-tbody');
    if (tbody.querySelectorAll('.tier-row').length <= 1) {
      alert('You must have at least one pricing tier.');
      return;
    }
    btn.closest('.tier-row').remove();
    calcTierDiscounts();
  }

  function addTierRow(minQ = '', maxQ = '', price = '', disc = '0.0') {
    var tbody = document.getElementById('tiers-tbody');
    var basePrice = parseFloat(document.getElementById('price').value) || 0;
    if (price === '') price = basePrice.toFixed(2);
    var tr = document.createElement('tr');
    tr.className = 'tier-row';
    tr.innerHTML = `
      <td><input type="number" min="1" name="tier_min_qty[]" value="${minQ}" class="form-control form-control-sm tier-min" required oninput="calcTierDiscounts()"></td>
      <td><input type="number" min="1" name="tier_max_qty[]" value="${maxQ}" class="form-control form-control-sm tier-max" placeholder="and above" oninput="calcTierDiscounts()"></td>
      <td>
        <div class="input-group input-group-sm">
          <span class="input-group-text">₹</span>
          <input type="number" step="0.01" min="0" name="tier_unit_price[]" value="${price}" class="form-control tier-price" required oninput="onTierPriceInput(this)">
        </div>
      </td>
      <td>
        <div class="input-group input-group-sm">
          <input type="number" step="0.1" min="0" max="100" name="tier_discount_percent[]" value="${disc}" class="form-control tier-discount" oninput="onTierDiscountInput(this)">
          <span class="input-group-text">%</span>
        </div>
      </td>
      <td>
        <button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="removeTierRow(this)" title="Delete Tier">
          <i class="ti ti-trash"></i>
        </button>
      </td>
    `;
    tbody.appendChild(tr);
    calcTierDiscounts();
  }

  function loadDefaultTiers() {
    var basePrice = parseFloat(document.getElementById('price').value) || 549.00;
    var tbody = document.getElementById('tiers-tbody');
    tbody.innerHTML = '';
    var presets = [
      { min: 1,   max: 9,   disc: 0.0 },
      { min: 10,  max: 49,  disc: 10.0 },
      { min: 50,  max: 99,  disc: 18.0 },
      { min: 100, max: 199, disc: 25.0 },
      { min: 200, max: 499, disc: 35.0 },
      { min: 500, max: '',  disc: 45.0 }
    ];
    presets.forEach(p => {
      var price = (basePrice * (1 - (p.disc / 100))).toFixed(2);
      addTierRow(p.min, p.max, price, p.disc.toFixed(1));
    });
  }

  function calcTierDiscounts() {
    var rows = document.querySelectorAll('#tiers-tbody .tier-row');
    var prices = [];
    var maxDisc = 0;
    rows.forEach(r => {
      var pEl = r.querySelector('.tier-price');
      var dEl = r.querySelector('.tier-discount');
      var p = pEl ? parseFloat(pEl.value) : NaN;
      var d = dEl ? parseFloat(dEl.value) : NaN;
      if (!isNaN(p) && p > 0) prices.push(p);
      if (!isNaN(d) && d > maxDisc) maxDisc = d;
    });
    if (prices.length > 0) {
      var minP = Math.min(...prices);
      var maxP = Math.max(...prices);
      var rangeEl = document.getElementById('preview-range-text');
      var discEl = document.getElementById('preview-max-discount');
      if (rangeEl) rangeEl.textContent = `₹${minP.toFixed(2)} – ₹${maxP.toFixed(2)} each`;
      if (discEl) discEl.textContent = `Up to ${maxDisc.toFixed(1)}% OFF`;
    }
  }

  document.addEventListener('DOMContentLoaded', function() {
    calcTierDiscounts();

    // Two-way synchronization between Master "In Stock" switch and Variant switches
    var masterAvail = document.getElementById('available-toggle');
    if (masterAvail) {
      masterAvail.addEventListener('change', function () {
        var isChecked = this.checked;
        document.querySelectorAll('.variant-available-toggle').forEach(function (toggle) {
          toggle.checked = isChecked;
          if (toggle.previousElementSibling) {
            toggle.previousElementSibling.value = isChecked ? '1' : '0';
          }
        });
        // If master is toggled ON, ensure variants have positive stock if they were 0
        if (isChecked) {
          document.querySelectorAll('input[name="variant_qty[]"]').forEach(function (input) {
            if (!input.value || parseInt(input.value) <= 0) {
              input.value = 50;
            }
          });
        }
      });
    }

    // When an individual variant toggle changes
    document.addEventListener('change', function (e) {
      if (e.target && e.target.classList.contains('variant-available-toggle')) {
        if (e.target.previousElementSibling) {
          e.target.previousElementSibling.value = e.target.checked ? '1' : '0';
        }
        var allToggles = document.querySelectorAll('.variant-available-toggle');
        if (allToggles.length > 0 && masterAvail) {
          var anyChecked = Array.from(allToggles).some(function (t) { return t.checked; });
          masterAvail.checked = anyChecked;
        }
      }
    });
    // Sync image variant dropdowns when Option 1 values change
    document.addEventListener('input', function (e) {
      if (e.target && e.target.name === 'variant_opt1[]') {
        syncImageVariantDropdowns();
      }
    });

    // Drag & Drop Reordering for Color Variant Groups (controls storefront swatch order)
    var varGroupsContainer = document.getElementById('variant-groups-container');
    var draggedGroupCard = null;
    if (varGroupsContainer) {
      varGroupsContainer.addEventListener('dragstart', function (e) {
        var card = e.target.closest('.variant-group-card');
        if (!card || card.getAttribute('draggable') !== 'true') return;
        draggedGroupCard = card;
        card.style.opacity = '0.55';
        if (e.dataTransfer) {
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/plain', '');
        }
      });
      varGroupsContainer.addEventListener('dragend', function () {
        if (draggedGroupCard) {
          draggedGroupCard.style.opacity = '';
          draggedGroupCard.removeAttribute('draggable');
          draggedGroupCard = null;
        }
        refreshVariantGroupCounts();
        syncImageVariantDropdowns();
      });
      varGroupsContainer.addEventListener('dragover', function (e) {
        if (!draggedGroupCard) return;
        e.preventDefault();
        var target = e.target.closest('.variant-group-card');
        if (!target || target === draggedGroupCard) return;
        var rect = target.getBoundingClientRect();
        var insertAfter = (e.clientY - rect.top) > (rect.height / 2);
        if (insertAfter) {
          varGroupsContainer.insertBefore(draggedGroupCard, target.nextSibling);
        } else {
          varGroupsContainer.insertBefore(draggedGroupCard, target);
        }
      });
      document.addEventListener('mouseup', function () {
        document.querySelectorAll('.variant-group-card[draggable="true"]').forEach(function (c) {
          if (c !== draggedGroupCard) c.removeAttribute('draggable');
        });
      });
    }

    // Drag & Drop Reordering for Product Images
    var imgContainer = document.getElementById('existing-images-container');
    var draggedCard = null;
    if (imgContainer) {
      imgContainer.addEventListener('dragstart', function (e) {
        var card = e.target.closest('.existing-image-item');
        if (!card) return;
        draggedCard = card;
        card.style.opacity = '0.5';
        if (e.dataTransfer) {
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/plain', '');
        }
      });
      imgContainer.addEventListener('dragend', function () {
        if (draggedCard) {
          draggedCard.style.opacity = '';
          draggedCard = null;
        }
        refreshImageOrderBadges();
      });
      imgContainer.addEventListener('dragover', function (e) {
        e.preventDefault();
        var target = e.target.closest('.existing-image-item');
        if (!draggedCard || !target || target === draggedCard) return;
        var rect = target.getBoundingClientRect();
        var insertAfter = (e.clientX - rect.left) > (rect.width / 2);
        if (insertAfter) {
          imgContainer.insertBefore(draggedCard, target.nextSibling);
        } else {
          imgContainer.insertBefore(draggedCard, target);
        }
      });
    }

    // Instant Multi-Upload so admin can assign colors & reorder immediately
    var newImgsInput = document.getElementById('product-new-images-input');
    var uploadStatus = document.getElementById('image-upload-status');
    var defaultVariantEl = document.getElementById('upload-default-variant');
    if (newImgsInput && imgContainer) {
      newImgsInput.addEventListener('change', async function () {
        var files = Array.from(newImgsInput.files || []);
        if (!files.length) return;

        var chosenVariant = defaultVariantEl ? defaultVariantEl.value : '';
        var csrfInput = document.querySelector('input[name="<?= csrf_token() ?>"]');
        var uploaded = 0;
        var failed = [];

        if (uploadStatus) {
          uploadStatus.style.display = 'block';
          uploadStatus.className = 'small mt-2 text-primary fw-medium';
          uploadStatus.textContent = 'Uploading ' + files.length + ' image(s)...';
        }

        for (var i = 0; i < files.length; i++) {
          var fd = new FormData();
          fd.append('image', files[i]);
          if (csrfInput) {
            fd.append(csrfInput.name, csrfInput.value);
          }

          try {
            var resp = await fetch('<?= base_url('/admin/products/upload-image') ?>', {
              method: 'POST',
              headers: { 'X-Requested-With': 'XMLHttpRequest' },
              body: fd
            });
            var data = await resp.json();
            if (data.csrf_hash && csrfInput) {
              csrfInput.value = data.csrf_hash;
            }
            if (data.ok && data.path) {
              var cardEl = createImageCard(data.path, data.url, chosenVariant);
              imgContainer.appendChild(cardEl);
              syncImageVariantDropdowns();
              refreshImageOrderBadges();
              uploaded++;
            } else {
              failed.push(files[i].name + ': ' + (data.error || 'Upload error'));
            }
          } catch (err) {
            failed.push(files[i].name + ': Network error');
          }
        }

        // Clear file input so uploaded files aren't re-uploaded on form submit
        newImgsInput.value = '';
        if (uploadStatus) {
          if (failed.length > 0) {
            uploadStatus.className = 'small mt-2 text-danger';
            uploadStatus.textContent = uploaded + ' uploaded. Failed: ' + failed.join('; ');
          } else {
            uploadStatus.className = 'small mt-2 text-success fw-medium';
            uploadStatus.textContent = uploaded + ' image(s) uploaded. Arrange order or assign variants, then click Save.';
          }
        }
      });
    }
  });
</script>

<?= $this->endSection() ?>
