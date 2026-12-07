<?php
$shape = $cardShape ?? 'standard';
$isShaped = in_array($shape, ['arch', 'blob'], true);
$shapeClass = $shape === 'arch' ? 'shape--arch' : ($shape === 'blob' ? 'shape--blob' : '');
// Enforce uniform 1:1 (100%) square cards for standard grids instead of legacy DB image_ratio values;
// keep image_ratio fallback on shaped cards for backward compatibility.
$ratio = ($isShaped && !empty($product['image_ratio'])) ? $product['image_ratio'] : '100%';
$primaryImg = !empty($product['featured_image']) ? base_url($product['featured_image']) : '';
$hoverImg = !empty($product['hover_image']) ? base_url($product['hover_image']) : '';
$isSoldOut = empty($product['available']);
$productUrl = base_url('/products/' . $product['handle']);
$hasBulkTiers = !empty($product['enable_bulk_pricing']) && !empty($product['bulk_tiers']);
$firstTier = $hasBulkTiers ? $product['bulk_tiers'][0] : null;
$defaultPackQty = $firstTier ? max(1, (int)($firstTier['min_qty'] ?? 1)) : 1;
$firstTierUnit = $firstTier ? (float)($firstTier['unit_price'] ?? $product['price']) : (float)$product['price'];
$sellingUnit = ($hasBulkTiers && $defaultPackQty >= 2) ? $firstTierUnit : (float)$product['price'];
$mrpUnit = !empty($product['compare_at_price']) ? (float)$product['compare_at_price'] : 0.0;
$discountPct = ($mrpUnit > $sellingUnit && $mrpUnit > 0)
  ? (int)round((($mrpUnit - $sellingUnit) / $mrpUnit) * 100)
  : 0;
$showDiscountBadge = empty($hideDiscountBadge);
?>
<li class="grid__item">
  <div class="card-wrapper">
    <div class="card__inner <?= $isShaped ? 'card__inner--shaped' : '' ?>">
      <div class="card__media <?= e($shapeClass) ?>" style="--ratio-percent: <?= e($ratio) ?>;">
        <?php if ($primaryImg !== ''): ?>
          <img
            src="<?= e($primaryImg) ?>"
            alt="<?= e($product['title']) ?>"
            loading="lazy"
            class="card__img-primary <?= $hoverImg !== '' ? 'has-hover' : '' ?>"
          >
        <?php endif; ?>
        <?php if ($hoverImg !== ''): ?>
          <img
            src="<?= e($hoverImg) ?>"
            alt="<?= e($product['title']) ?>"
            loading="lazy"
            class="card__img-hover"
          >
        <?php endif; ?>
      </div>
      <?php if ($showDiscountBadge && $discountPct > 0): ?>
        <span class="card__discount-badge"><?= $discountPct ?>% OFF</span>
      <?php endif; ?>
      <?php if ($isSoldOut): ?>
        <div class="card__badge">
          <span class="badge badge--sold-out">Sold out</span>
        </div>
      <?php endif; ?>
    </div>

    <div class="card__information">
      <h3 class="card__heading">
        <a href="<?= e($productUrl) ?>" title="<?= e($product['title']) ?>"><?= e(product_short_title($product['title'])) ?></a>
      </h3>
      <div class="price">
        <?php if ($hasBulkTiers && $defaultPackQty >= 2): ?>
          <span><?= e(money_clean_inr($firstTierUnit * $defaultPackQty)) ?></span>
          <span class="price__pack-note">for <?= $defaultPackQty ?> pcs</span>
        <?php elseif ($hasBulkTiers && !empty($product['min_bulk_price']) && (float)$product['min_bulk_price'] < (float)$product['max_bulk_price']): ?>
          <span><?= e(money_clean_inr($product['min_bulk_price'])) ?> &ndash; <?= e(money_clean_inr($product['max_bulk_price'])) ?></span>
          <?php if (!empty($product['compare_at_price']) && (float)$product['compare_at_price'] > (float)$product['price']): ?>
            <span class="price--compare"><?= e(money_clean_inr($product['compare_at_price'])) ?></span>
          <?php endif; ?>
        <?php else: ?>
          <span><?= e(money_clean_inr($product['price'])) ?></span>
          <?php if (!empty($product['compare_at_price']) && (float)$product['compare_at_price'] > (float)$product['price']): ?>
            <span class="price--compare"><?= e(money_clean_inr($product['compare_at_price'])) ?></span>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</li>
