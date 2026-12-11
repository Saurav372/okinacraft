/* Okina Craft Storefront Interactions (Zero external JS dependencies) */
(function () {
  'use strict';

  const basePath = (window.OC_BASE || window.CS_BASE || '').replace(/\/$/, '');

  // 1. Sticky Header Reduce Logo Size on Scroll
  const stickyHeader = document.querySelector('.section-header');
  if (stickyHeader) {
    const onScroll = () => {
      if (window.scrollY > 40) {
        stickyHeader.classList.add('scrolled-past-header');
      } else {
        stickyHeader.classList.remove('scrolled-past-header');
      }
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  // 2. Mobile Menu Drawer
  const drawer = document.getElementById('mobile-menu-drawer');
  const drawerBackdrop = document.getElementById('mobile-drawer-backdrop');
  const openDrawerBtn = document.getElementById('open-mobile-menu');
  const closeDrawerBtn = document.getElementById('close-mobile-menu');

  function toggleDrawer(open) {
    if (!drawer || !drawerBackdrop) return;
    drawer.classList.toggle('open', open);
    drawerBackdrop.classList.toggle('open', open);
    document.body.style.overflow = open ? 'hidden' : '';
  }

  if (openDrawerBtn) openDrawerBtn.addEventListener('click', () => toggleDrawer(true));
  if (closeDrawerBtn) closeDrawerBtn.addEventListener('click', () => toggleDrawer(false));
  if (drawerBackdrop) drawerBackdrop.addEventListener('click', () => toggleDrawer(false));

  // 3. Predictive Search Modal
  const searchModal = document.getElementById('search-modal');
  const searchInput = document.getElementById('predictive-search-input');
  const searchResults = document.getElementById('predictive-search-results');
  const openSearchBtns = document.querySelectorAll('[data-open-search]');
  const closeSearchBtns = document.querySelectorAll('[data-close-search]');
  let searchTimer = null;

  function toggleSearch(open) {
    if (!searchModal) return;
    searchModal.classList.toggle('open', open);
    if (open && searchInput) {
      setTimeout(() => searchInput.focus(), 60);
    }
  }

  openSearchBtns.forEach((b) => b.addEventListener('click', () => toggleSearch(true)));
  closeSearchBtns.forEach((b) => b.addEventListener('click', () => toggleSearch(false)));

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      toggleSearch(false);
      toggleDrawer(false);
      if (typeof CartDrawerManager !== 'undefined') CartDrawerManager.close();
    }
  });

  if (searchInput && searchResults) {
    searchInput.addEventListener('input', () => {
      clearTimeout(searchTimer);
      const q = searchInput.value.trim();
      if (q.length < 1) {
        searchResults.classList.remove('has-results');
        searchResults.innerHTML = '';
        return;
      }
      searchTimer = setTimeout(async () => {
        try {
          const resp = await fetch(`${basePath}/api/search/suggest?q=${encodeURIComponent(q)}`, {
            headers: { Accept: 'application/json' },
          });
          const data = await resp.json();
          if (!data.ok) return;
          if (!data.products || data.products.length === 0) {
            searchResults.innerHTML = `<div class="predictive-results__heading">No results found for "${escapeHtml(q)}"</div>`;
            searchResults.classList.add('has-results');
            return;
          }
          const rows = data.products
            .map(
              (p) => `
              <a class="predictive-results__item" href="${p.url}">
                ${p.image ? `<img class="predictive-results__thumb" src="${p.image}" alt="${escapeHtml(p.title)}">` : ''}
                <div>
                  <div style="font-size:1.45rem;color:#000;line-height:1.3">${escapeHtml(p.title)}</div>
                  <div style="font-size:1.35rem;color:rgba(0,0,0,0.65);margin-top:0.2rem">${escapeHtml(p.price)} ${!p.available ? '· Sold out' : ''}</div>
                </div>
              </a>`
            )
            .join('');
          searchResults.innerHTML = `
            <div class="predictive-results__heading">Products</div>
            ${rows}
            <a class="predictive-results__footer" href="${basePath}/search?q=${encodeURIComponent(q)}">Search for "${escapeHtml(q)}" →</a>
          `;
          searchResults.classList.add('has-results');
        } catch (err) {
          console.error(err);
        }
      }, 180);
    });
  }

  // 4. Deferred Video Player ("How to Buy from Okina Craft")
  const videoBtn = document.getElementById('deferred-video-btn');
  if (videoBtn) {
    videoBtn.addEventListener('click', () => {
      const container = videoBtn.closest('.video-section__media');
      const src = videoBtn.getAttribute('data-video-src');
      const poster = videoBtn.getAttribute('data-video-poster');
      if (!container || !src) return;
      container.innerHTML = `
        <video class="video-section__player" controls autoplay playsinline poster="${poster || ''}">
          <source src="${src}" type="video/mp4">
          Your browser does not support video playback.
        </video>
      `;
    });
  }

  // 5. Slide-Over Shopping Cart Drawer & Bubble Sync (Accessible from any page)
  function updateCartBubble(count) {
    const num = Math.max(0, parseInt(count || 0, 10));
    const bubble = document.getElementById('cart-count-bubble');
    if (bubble) {
      bubble.textContent = String(num);
      bubble.classList.toggle('hidden', num <= 0);
    }
    const mobCount = document.getElementById('mobile-cart-count');
    if (mobCount) mobCount.textContent = String(num);
    const pill = document.getElementById('cart-drawer-count-pill');
    if (pill) {
      pill.textContent = String(num);
      pill.classList.toggle('hidden', num <= 0);
    }
  }

  const CartDrawerManager = {
    drawer: null,
    backdrop: null,
    body: null,
    footer: null,
    subtotalEl: null,
    shippingEl: null,
    totalEl: null,
    savingsEl: null,
    busy: false,

    init() {
      this.drawer = document.getElementById('cart-drawer');
      this.backdrop = document.getElementById('cart-drawer-backdrop');
      this.body = document.getElementById('cart-drawer-body');
      this.footer = document.getElementById('cart-drawer-footer');
      this.subtotalEl = document.getElementById('cart-drawer-subtotal');
      this.shippingEl = document.getElementById('cart-drawer-shipping');
      this.totalEl = document.getElementById('cart-drawer-total');
      this.savingsEl = document.getElementById('cart-drawer-savings');
      if (!this.drawer) return;

      document.addEventListener('click', (e) => {
        const openBtn = e.target.closest('[data-open-cart-drawer]');
        if (openBtn) {
          if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) return;
          e.preventDefault();
          toggleDrawer(false);
          this.open();
          return;
        }

        if (e.target.closest('[data-close-cart-drawer]')) {
          e.preventDefault();
          this.close();
          return;
        }

        const decBtn = e.target.closest('[data-cart-qty-dec]');
        if (decBtn && this.drawer.contains(decBtn)) {
          e.preventDefault();
          const key = decBtn.getAttribute('data-key');
          const curQty = parseInt(decBtn.getAttribute('data-qty') || '1', 10);
          if (curQty <= 1) {
            this.removeItem(key);
          } else {
            this.updateQty(key, curQty - 1);
          }
          return;
        }

        const incBtn = e.target.closest('[data-cart-qty-inc]');
        if (incBtn && this.drawer.contains(incBtn)) {
          e.preventDefault();
          const key = incBtn.getAttribute('data-key');
          const curQty = parseInt(incBtn.getAttribute('data-qty') || '1', 10);
          this.updateQty(key, Math.min(10000, curQty + 1));
          return;
        }

        const remBtn = e.target.closest('[data-cart-remove]');
        if (remBtn && this.drawer.contains(remBtn)) {
          e.preventDefault();
          this.removeItem(remBtn.getAttribute('data-key'));
        }
      });

      window.openCartDrawer = () => this.open();
      window.closeCartDrawer = () => this.close();
    },

    show() {
      if (!this.drawer) return;
      this.drawer.classList.add('open');
      this.drawer.setAttribute('aria-hidden', 'false');
      if (this.backdrop) this.backdrop.classList.add('open');
      document.body.style.overflow = 'hidden';
    },

    close() {
      if (!this.drawer) return;
      this.drawer.classList.remove('open');
      this.drawer.setAttribute('aria-hidden', 'true');
      if (this.backdrop) this.backdrop.classList.remove('open');
      document.body.style.overflow = '';
    },

    async open() {
      this.show();
      if (this.body) {
        this.body.innerHTML = '<div class="cart-drawer__loading">Loading your cart...</div>';
      }
      try {
        const resp = await fetch(`${basePath}/api/cart`, { headers: { Accept: 'application/json' } });
        const data = await resp.json();
        if (data && data.ok && data.cart) {
          this.render(data.cart);
        }
      } catch (err) {
        if (this.body) {
          this.body.innerHTML = '<div class="cart-drawer__empty"><p>Unable to load cart right now.</p><a href="' + escapeHtml(basePath + '/cart') + '" class="button">Open Cart Page</a></div>';
        }
      }
    },

    openWithCart(cart) {
      this.show();
      if (cart) {
        this.render(cart);
      } else {
        this.open();
      }
    },

    async updateQty(key, qty) {
      if (!key || this.busy) return;
      this.busy = true;
      if (this.body) this.body.classList.add('is-updating');
      try {
        const fd = new FormData();
        fd.append('key', key);
        fd.append('quantity', String(qty));
        appendCsrfToFormData(fd);
        const resp = await fetch(`${basePath}/api/cart/update`, {
          method: 'POST',
          body: fd,
          headers: { Accept: 'application/json' },
        });
        const data = await resp.json();
        if (data && data.ok && data.cart) {
          this.render(data.cart);
        }
      } catch (err) {
        console.error(err);
      } finally {
        this.busy = false;
        if (this.body) this.body.classList.remove('is-updating');
      }
    },

    async removeItem(key) {
      if (!key || this.busy) return;
      this.busy = true;
      if (this.body) this.body.classList.add('is-updating');
      try {
        const fd = new FormData();
        fd.append('key', key);
        appendCsrfToFormData(fd);
        const resp = await fetch(`${basePath}/api/cart/remove`, {
          method: 'POST',
          body: fd,
          headers: { Accept: 'application/json' },
        });
        const data = await resp.json();
        if (data && data.ok && data.cart) {
          this.render(data.cart);
        }
      } catch (err) {
        console.error(err);
      } finally {
        this.busy = false;
        if (this.body) this.body.classList.remove('is-updating');
      }
    },

    render(cart) {
      updateCartBubble(cart.count || 0);
      if (!this.body || !this.footer) return;

      const items = Array.isArray(cart.items) ? cart.items : [];
      if (!items.length) {
        this.footer.style.display = 'none';
        this.body.innerHTML = `
          <div class="cart-drawer__empty">
            <div class="cart-drawer__empty-icon">
              <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle>
                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
              </svg>
            </div>
            <h3>Your cart is empty</h3>
            <p>Add custom tees, hoodies, or gifts to get started.</p>
            <a href="${escapeHtml(basePath + '/collections/all')}" class="button">Browse Products</a>
          </div>
        `;
        return;
      }

      this.body.innerHTML = items.map((it) => {
        const imgHtml = it.image_url
          ? `<a href="${escapeHtml(it.product_url)}" class="cart-drawer__thumb"><img src="${escapeHtml(it.image_url)}" alt="${escapeHtml(it.short_title || it.title)}" loading="lazy"></a>`
          : '';
        const qtyNum = Number(it.quantity || 1);
        const pcsLabel = qtyNum === 1 ? '1 pc' : `${qtyNum} pcs`;
        const optionLabel = it.color_label || it.variant_title || '';
        const packColorPill = `<div class="cart-drawer__pack-row"><span class="cart-drawer__pack-pill">${escapeHtml(optionLabel ? `${pcsLabel} / ${optionLabel}` : pcsLabel)}</span></div>`;

        const logoLine = it.custom_design_url
          ? `<div class="cart-drawer__logo-line">Logo: <strong class="is-uploaded">Uploaded</strong></div>`
          : `<div class="cart-drawer__logo-line">Logo: <strong>To be shared after order</strong></div>`;

        const userNoteLine = it.user_note
          ? `<div class="cart-drawer__note-line">Note: ${escapeHtml(it.user_note)}</div>`
          : '';

        const sizes = Array.isArray(it.size_breakdown) ? it.size_breakdown : [];
        const sizeGridHtml = sizes.length
          ? `<div class="cart-drawer__size-grid">${sizes.map((s) => `<span class="cart-drawer__size-pill">${escapeHtml(s.label)}: ${Number(s.qty || 0)}</span>`).join('')}</div>`
          : '';

        const bulkBadge = it.is_bulk_discounted
          ? `<div class="cart-drawer__discount">${escapeHtml(it.tier_discount_percent)}% Volume Discount · Saved ${escapeHtml(it.savings_formatted)}</div>`
          : '';

        const showCompare = Number(it.compare_line_total || 0) > Number(it.line_total || 0) + 0.01;
        const comparePrice = showCompare
          ? `<span class="cart-drawer__compare">${escapeHtml(it.compare_line_total_formatted)}</span>`
          : '';

        const stepperHtml = !sizes.length
          ? `<div class="cart-drawer__stepper">
               <button type="button" data-cart-qty-dec data-key="${escapeHtml(it.key)}" data-qty="${qtyNum}" aria-label="Decrease quantity">&minus;</button>
               <span>${qtyNum}</span>
               <button type="button" data-cart-qty-inc data-key="${escapeHtml(it.key)}" data-qty="${qtyNum}" aria-label="Increase quantity">&plus;</button>
             </div>`
          : '';

        return `
          <div class="cart-drawer__item">
            ${imgHtml}
            <div class="cart-drawer__item-info">
              <a href="${escapeHtml(it.product_url)}" class="cart-drawer__item-title">${escapeHtml(it.short_title || it.title)}</a>
              ${packColorPill}
              ${logoLine}
              ${userNoteLine}
              ${sizeGridHtml}
              ${bulkBadge}
              <div class="cart-drawer__item-bottom">
                <div class="cart-drawer__item-price">
                  ${comparePrice}
                  <span>${escapeHtml(it.line_total_formatted)}</span>
                </div>
                <div class="cart-drawer__item-actions">
                  ${stepperHtml}
                  <button type="button" class="cart-drawer__remove-btn" data-cart-remove data-key="${escapeHtml(it.key)}" aria-label="Remove item" title="Remove">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <polyline points="3 6 5 6 21 6"></polyline>
                      <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                    </svg>
                  </button>
                </div>
              </div>
            </div>
          </div>
        `;
      }).join('');

      if (this.subtotalEl) this.subtotalEl.textContent = cart.subtotal_formatted || '₹0';
      if (this.shippingEl) {
        if ((cart.shipping || 0) <= 0) {
          this.shippingEl.innerHTML = '<strong style="color:#16a34a;">FREE</strong>';
        } else {
          this.shippingEl.textContent = cart.shipping_formatted || '';
        }
      }
      if (this.totalEl) this.totalEl.textContent = cart.total_formatted || '₹0';
      if (this.savingsEl) {
        if ((cart.total_savings || 0) > 0) {
          this.savingsEl.textContent = `Volume Savings Applied: -${cart.total_savings_formatted}`;
          this.savingsEl.style.display = 'block';
        } else {
          this.savingsEl.style.display = 'none';
        }
      }
      this.footer.style.display = 'block';
    }
  };

  CartDrawerManager.init();

  // 6. Product Detail Page — Gallery, Variant Pills, Qty Stepper, Custom Upload Preview, AJAX Add to Cart
  const mainImg = document.getElementById('pdp-main-image');
  document.querySelectorAll('.product-gallery__thumb').forEach((btn) => {
    btn.addEventListener('click', () => {
      const src = btn.getAttribute('data-src');
      if (mainImg && src) mainImg.src = src;
      const vImgInput = document.getElementById('pdp-variant-image');
      if (vImgInput && src) vImgInput.value = src;
      const sBarImg = document.getElementById('sticky-bar-image');
      if (sBarImg && src) sBarImg.src = src;
      document.querySelectorAll('.product-gallery__thumb').forEach((t) => t.classList.remove('active'));
      btn.classList.add('active');
    });
  });

  // PDP Hover Image Zoom Preview (Amazon / Flipkart style)
  (function initPdpImageZoom() {
    const mainWrap = document.getElementById('pdp-gallery-main');
    const lens = document.getElementById('pdp-zoom-lens');
    const result = document.getElementById('pdp-zoom-result');
    if (!mainWrap || !mainImg || !lens || !result) return;

    const canHoverZoom = () =>
      window.innerWidth >= 900 &&
      window.matchMedia &&
      window.matchMedia('(hover: hover) and (pointer: fine)').matches;

    const hideZoom = () => {
      lens.style.display = 'none';
      result.style.display = 'none';
    };

    const updateZoom = (e) => {
      if (!canHoverZoom() || !mainImg.complete || !mainImg.naturalWidth) {
        hideZoom();
        return;
      }

      const rect = mainImg.getBoundingClientRect();
      const wrapRect = mainWrap.getBoundingClientRect();
      if (rect.width <= 0 || rect.height <= 0) return;

      const imgRatio = mainImg.naturalWidth / mainImg.naturalHeight;
      const boxRatio = rect.width / rect.height;
      let drawW = rect.width;
      let drawH = rect.height;
      let offsetX = 0;
      let offsetY = 0;

      if (imgRatio > boxRatio) {
        drawH = rect.width / imgRatio;
        offsetY = (rect.height - drawH) / 2;
      } else {
        drawW = rect.height * imgRatio;
        offsetX = (rect.width - drawW) / 2;
      }

      const relX = e.clientX - rect.left;
      const relY = e.clientY - rect.top;
      if (relX < offsetX || relX > offsetX + drawW || relY < offsetY || relY > offsetY + drawH) {
        hideZoom();
        return;
      }

      const maxAvailW = Math.max(280, window.innerWidth - wrapRect.right - 36);
      const resultW = Math.min(500, maxAvailW, Math.max(320, wrapRect.width * 0.9));
      const resultH = Math.min(500, Math.max(320, wrapRect.height * 0.92));
      const zoomFactor = 2.2;
      const lensW = Math.min(drawW, resultW / zoomFactor);
      const lensH = Math.min(drawH, resultH / zoomFactor);

      const lensX = Math.max(offsetX, Math.min(offsetX + drawW - lensW, relX - lensW / 2));
      const lensY = Math.max(offsetY, Math.min(offsetY + drawH - lensH, relY - lensH / 2));

      lens.style.width = lensW + 'px';
      lens.style.height = lensH + 'px';
      lens.style.left = (rect.left - wrapRect.left + lensX) + 'px';
      lens.style.top = (rect.top - wrapRect.top + lensY) + 'px';
      lens.style.display = 'block';

      const src = mainImg.currentSrc || mainImg.src;
      const cx = resultW / lensW;
      const cy = resultH / lensH;
      result.style.width = resultW + 'px';
      result.style.height = resultH + 'px';
      result.style.backgroundImage = 'url("' + src.replace(/"/g, '\\"') + '")';
      result.style.backgroundSize = (drawW * cx) + 'px ' + (drawH * cy) + 'px';
      result.style.backgroundPosition = (-((lensX - offsetX) * cx)) + 'px ' + (-((lensY - offsetY) * cy)) + 'px';
      result.style.display = 'block';
    };

    mainWrap.addEventListener('mouseenter', updateZoom);
    mainWrap.addEventListener('mousemove', updateZoom);
    mainWrap.addEventListener('mouseleave', hideZoom);
    window.addEventListener('scroll', hideZoom, { passive: true });
    window.addEventListener('resize', hideZoom);
  })();

  // Quantity stepper
  document.querySelectorAll('.qty-stepper, .pdp-qty-stepper').forEach((stepper) => {
    const input = stepper.querySelector('input');
    const dec = stepper.querySelector('[data-qty-dec]');
    const inc = stepper.querySelector('[data-qty-inc]');
    if (!input) return;
    if (dec) {
      dec.addEventListener('click', () => {
        const val = Math.max(1, parseInt(input.value || '1', 10) - 1);
        input.value = String(val);
        input.dispatchEvent(new Event('change'));
      });
    }
    if (inc) {
      inc.addEventListener('click', () => {
        const val = Math.min(10000, parseInt(input.value || '1', 10) + 1);
        input.value = String(val);
        input.dispatchEvent(new Event('change'));
      });
    }
  });

  // Variant Selector (Color Swatches + Size Selection)
  let variants = [];
  let selected = {};
  let syncVariant = () => {};
  let syncVariantOption = (pos, val) => {
    selected[pos] = val;
    syncVariant();
  };

  const variantsJsonEl = document.getElementById('pdp-variants-json');
  if (variantsJsonEl) {
    try {
      variants = JSON.parse(variantsJsonEl.textContent || '[]');
    } catch (e) {
      variants = [];
    }
    const variantIdInput = document.getElementById('pdp-variant-id');
    const variantImageInput = document.getElementById('pdp-variant-image');
    const priceDisplay = document.getElementById('pdp-price-display');
    const addBtn = document.getElementById('pdp-add-btn');
    const buyBtn = document.getElementById('pdp-buy-btn');
    const mainImg = document.getElementById('pdp-main-image');
    const galleryThumbs = document.querySelectorAll('.product-gallery__thumb');
    document.querySelectorAll('.variant-group').forEach((group) => {
      const pos = group.getAttribute('data-option-pos');
      const activeEl = group.querySelector('.variant-pill.active, .color-swatch.active');
      if (pos && activeEl) {
        selected[pos] = activeEl.getAttribute('data-value');
      }

      // Handle standard pills (e.g. Size, Material)
      group.querySelectorAll('.variant-pill').forEach((pill) => {
        pill.addEventListener('click', () => {
          const prevVal = selected[pos];
          group.querySelectorAll('.variant-pill').forEach((p) => p.classList.remove('active'));
          pill.classList.add('active');
          const val = pill.getAttribute('data-value');
          selected[pos] = val;
          if (pos === '1') {
            switchGalleryColor(val, '');
            if (prevVal !== val) {
              resetMixedSizes();
            }
          }
          syncVariant();
        });
      });

      // Handle color swatches (e.g. Color)
      group.querySelectorAll('.color-swatch').forEach((swatch) => {
        swatch.addEventListener('click', () => {
          const prevVal = selected[pos];
          group.querySelectorAll('.color-swatch').forEach((s) => s.classList.remove('active'));
          swatch.classList.add('active');
          const val = swatch.getAttribute('data-value');
          selected[pos] = val;

          // Update header label text (e.g. Color: Maroon)
          const labelVal = document.getElementById('selected-opt-' + pos);
          if (labelVal) {
            labelVal.textContent = val;
          }

          // Switch gallery image and reorder thumbnails for this color
          const directImg = swatch.getAttribute('data-image');
          switchGalleryColor(val, directImg);
          if (prevVal !== val) {
            resetMixedSizes();
          }

          syncVariant(pos);
        });
      });
    });

    function switchGalleryColor(colorName, directImg) {
      if (!colorName) return;
      const lower = colorName.trim().toLowerCase();
      const galleryThumbsContainer = document.getElementById('pdp-gallery-thumbs');
      const stickyBarImg = document.getElementById('sticky-bar-image');

      if (galleryThumbs && galleryThumbs.length > 0 && galleryThumbsContainer) {
        const sortedThumbs = Array.from(galleryThumbs).sort((a, b) => {
          return (parseInt(a.getAttribute('data-original-index') || '0', 10)) -
                 (parseInt(b.getAttribute('data-original-index') || '0', 10));
        });

        const colorThumbs = [];
        const generalThumbs = [];
        const otherThumbs = [];

        sortedThumbs.forEach((thumb) => {
          const tColor = (thumb.getAttribute('data-color') || '').trim().toLowerCase();
          if (tColor === lower) {
            colorThumbs.push(thumb);
          } else if (tColor === '') {
            generalThumbs.push(thumb);
          } else {
            otherThumbs.push(thumb);
          }
        });

        if (colorThumbs.length > 0) {
          // Option 2: Selected color images first (in configured order), then General images afterward
          colorThumbs.forEach((thumb) => {
            thumb.style.display = '';
            thumb.classList.remove('active');
            galleryThumbsContainer.appendChild(thumb);
          });
          generalThumbs.forEach((thumb) => {
            thumb.style.display = '';
            thumb.classList.remove('active');
            galleryThumbsContainer.appendChild(thumb);
          });
          otherThumbs.forEach((thumb) => {
            thumb.style.display = 'none';
            thumb.classList.remove('active');
            galleryThumbsContainer.appendChild(thumb);
          });

          const firstThumb = colorThumbs[0];
          firstThumb.classList.add('active');
          const src = firstThumb.getAttribute('data-src');
          if (mainImg && src) mainImg.src = src;
          if (stickyBarImg && src) stickyBarImg.src = src;
          if (variantImageInput && src) variantImageInput.value = src;
          return;
        }

        // Selected color has no assigned images: fall back to all product images in configured order
        sortedThumbs.forEach((thumb) => {
          thumb.style.display = '';
          thumb.classList.remove('active');
          galleryThumbsContainer.appendChild(thumb);
        });
        const fallbackThumb = sortedThumbs[0];
        if (fallbackThumb) {
          fallbackThumb.classList.add('active');
          const fallbackSrc = fallbackThumb.getAttribute('data-src');
          if (mainImg && fallbackSrc) mainImg.src = fallbackSrc;
          if (stickyBarImg && fallbackSrc) stickyBarImg.src = fallbackSrc;
          if (variantImageInput && fallbackSrc) variantImageInput.value = fallbackSrc;
        }
        return;
      }

      // Fallback when product has only 1 image (no thumbnail strip)
      if (mainImg && directImg) {
        mainImg.src = directImg;
      }
      if (stickyBarImg && directImg) {
        stickyBarImg.src = directImg;
      }
      if (variantImageInput && (directImg || (mainImg && mainImg.src))) {
        variantImageInput.value = directImg || mainImg.src;
      }
    }

    syncVariant = function(preferredPos) {
      let match = variants.find((v) => {
        if (selected['1'] && v.option1 !== selected['1']) return false;
        if (selected['2'] && v.option2 !== selected['2']) return false;
        if (selected['3'] && v.option3 !== selected['3']) return false;
        return true;
      });
      if (!match && preferredPos && selected[preferredPos]) {
        const key = 'option' + preferredPos;
        match = variants.find((v) => v[key] === selected[preferredPos]);
      }
      if (!match) return;
      if (variantIdInput) variantIdInput.value = String(match.id);
      if (variantImageInput && mainImg && mainImg.src) {
        variantImageInput.value = mainImg.src;
      }

      // If bulk pricing is active on this product, keep bulk pricing in sync
      if (typeof recalculateBulkPricing === 'function' && bulkTiers && bulkTiers.length) {
        recalculateBulkPricing();
      } else if (priceDisplay) {
        priceDisplay.textContent = '₹' + Math.round(Number(match.price)).toLocaleString('en-IN');
      }

      const isAvail = Boolean(Number(match.available));
      const formattedPrice = '₹' + Math.round(Number(match.price)).toLocaleString('en-IN');

      if (!bulkTiers || !bulkTiers.length) {
        const vPrice = parseFloat(match.price);
        const vCmp = match.compare_at_price && parseFloat(match.compare_at_price) > vPrice ? parseFloat(match.compare_at_price) : 0;
        const cmpEl = document.getElementById('pdp-compare-price');
        const badgeEl = document.getElementById('pdp-save-badge');
        if (cmpEl) {
          if (vCmp > vPrice) {
            cmpEl.textContent = '₹' + Math.round(vCmp).toLocaleString('en-IN');
            cmpEl.style.display = 'inline-block';
          } else {
            cmpEl.style.display = 'none';
          }
        }
        if (badgeEl) {
          if (vCmp > vPrice) {
            const pct = Math.round(((vCmp - vPrice) / vCmp) * 100);
            badgeEl.textContent = 'SAVE ' + pct + '%';
            badgeEl.style.display = 'inline-flex';
          } else {
            badgeEl.style.display = 'none';
          }
        }
        const stickyCmpEl = document.getElementById('sticky-bar-compare-price');
        const stickyBadgeEl = document.getElementById('sticky-bar-discount');
        if (stickyCmpEl) {
          if (vCmp > vPrice) {
            stickyCmpEl.textContent = '₹' + Math.round(vCmp).toLocaleString('en-IN');
            stickyCmpEl.style.display = 'inline-block';
          } else {
            stickyCmpEl.style.display = 'none';
          }
        }
        if (stickyBadgeEl) {
          if (vCmp > vPrice) {
            const pct = Math.round(((vCmp - vPrice) / vCmp) * 100);
            stickyBadgeEl.textContent = 'SAVE ' + pct + '%';
            stickyBadgeEl.style.display = 'inline-flex';
          } else {
            stickyBadgeEl.style.display = 'none';
          }
        }
        const stickyBarPrice = document.getElementById('sticky-bar-price');
        if (stickyBarPrice) {
          stickyBarPrice.textContent = formattedPrice;
        }
        if (addBtn) {
          addBtn.disabled = !isAvail;
          addBtn.textContent = isAvail ? 'Add to cart · ' + formattedPrice : 'Sold out';
        }
        const stickyAddBtn = document.getElementById('sticky-pdp-add-btn');
        if (stickyAddBtn) {
          stickyAddBtn.disabled = !isAvail;
          const sSpan = stickyAddBtn.querySelector('span');
          if (sSpan) sSpan.textContent = isAvail ? 'Add to cart · ' + formattedPrice : 'Sold out';
        }
        if (buyBtn) {
          buyBtn.disabled = !isAvail;
          buyBtn.textContent = isAvail ? 'Buy it now · ' + formattedPrice : 'Sold out';
          buyBtn.style.display = isAvail ? '' : 'none';
        }
      } else {
        if (addBtn) {
          addBtn.disabled = !isAvail;
          addBtn.textContent = isAvail ? 'Add to cart' : 'Sold out';
        }
        const stickyAddBtn = document.getElementById('sticky-pdp-add-btn');
        if (stickyAddBtn) {
          stickyAddBtn.disabled = !isAvail;
          const sSpan = stickyAddBtn.querySelector('span');
          if (sSpan) sSpan.textContent = isAvail ? 'Add to cart' : 'Sold out';
        }
        if (buyBtn) {
          buyBtn.disabled = !isAvail;
          buyBtn.style.display = isAvail ? '' : 'none';
        }
      }

      const stickyBarImg = document.getElementById('sticky-bar-image');
      if (stickyBarImg && mainImg) {
        stickyBarImg.src = mainImg.src;
      }
    }
  }

  // Custom Design Image Upload Preview & Accordion Integration
  const customFile = document.getElementById('custom-design-file');
  const customPreview = document.getElementById('custom-design-preview');
  const customPreviewImg = document.getElementById('custom-design-preview-img');
  const customPreviewName = document.getElementById('custom-design-preview-name');
  const customAccordion = document.getElementById('customizer-accordion');
  const customHint = document.getElementById('customizer-status-hint');

  if (customFile && customPreview) {
    customFile.addEventListener('change', () => {
      const f = customFile.files && customFile.files[0];
      if (!f) {
        customPreview.classList.remove('visible');
        if (customHint) {
          customHint.textContent = 'Click to add photo, artwork, or print instructions';
          customHint.style.color = '';
          customHint.style.fontWeight = '';
        }
        return;
      }
      if (customPreviewName) customPreviewName.textContent = `${f.name} (${(f.size / 1024).toFixed(0)} KB)`;
      if (customHint) {
        customHint.textContent = `✓ Attached: ${f.name} (${(f.size / 1024).toFixed(0)} KB)`;
        customHint.style.color = '#1b7f3b';
        customHint.style.fontWeight = '600';
      }
      if (customAccordion && !customAccordion.open) {
        customAccordion.open = true;
      }
      if (customPreviewImg) {
        const reader = new FileReader();
        reader.onload = (ev) => {
          customPreviewImg.src = ev.target.result;
          customPreview.classList.add('visible');
        };
        reader.readAsDataURL(f);
      }
    });
  }

  // AJAX Add to Cart on PDP (keeps Buy It Now as normal form submit to /checkout!)
  let validateAndPrepareMixedSizes = () => true;
  let resetMixedSizes = () => {};
  const pdpForm = document.getElementById('pdp-cart-form');
  if (pdpForm) {
    let clickedBuyNow = false;
    const buyBtn = document.getElementById('pdp-buy-btn');
    if (buyBtn) buyBtn.addEventListener('click', () => { clickedBuyNow = true; });

    pdpForm.addEventListener('submit', async (e) => {
      if (!validateAndPrepareMixedSizes()) {
        e.preventDefault();
        clickedBuyNow = false;
        return;
      }
      if (clickedBuyNow) {
        clickedBuyNow = false;
        return; // Let normal POST redirect straight to /checkout
      }
      e.preventDefault();
      const addBtn = document.getElementById('pdp-add-btn');
      const stickyAddBtn = document.getElementById('sticky-pdp-add-btn');
      const errBox = document.getElementById('pdp-form-error');
      if (errBox) { errBox.style.display = 'none'; errBox.textContent = ''; }
      if (addBtn) { addBtn.disabled = true; addBtn.textContent = 'Adding...'; }
      if (stickyAddBtn) { stickyAddBtn.disabled = true; const sSpan = stickyAddBtn.querySelector('span'); if (sSpan) sSpan.textContent = 'Adding...'; }

      try {
        const fd = new FormData(pdpForm);
        const resp = await fetch(`${basePath}/api/cart/add`, {
          method: 'POST',
          body: fd,
          headers: { Accept: 'application/json' },
        });
        const data = await resp.json();
        if (!data.ok) {
          if (errBox) {
            errBox.textContent = data.error || 'Could not add item to cart.';
            errBox.style.display = 'block';
          }
        } else {
          updateCartBubble(data.cart.count);
          resetMixedSizes();
          CartDrawerManager.openWithCart(data.cart);
        }
      } catch (err) {
        pdpForm.submit();
      } finally {
        if (addBtn) { addBtn.disabled = false; addBtn.textContent = 'Add to cart'; }
        const stickyBtnAfter = document.getElementById('sticky-pdp-add-btn');
        if (stickyBtnAfter) { stickyBtnAfter.disabled = false; const sSpan = stickyBtnAfter.querySelector('span'); if (sSpan) sSpan.textContent = 'Add to cart'; }
        if (typeof recalculateBulkPricing === 'function' && bulkTiers && bulkTiers.length) {
          recalculateBulkPricing();
        }
      }
    });
  }

  // Tiered Bulk Pricing Calculator (Updates Main Pricing Directly - Vistaprint Style)
  const bulkTiersEl = document.getElementById('pdp-bulk-tiers-json');
  let bulkTiers = [];
  if (bulkTiersEl) {
    try {
      bulkTiers = JSON.parse(bulkTiersEl.textContent || '[]');
    } catch (e) {}
  }

  const pdpQty = document.getElementById('pdp-qty');
  const pdpQtyPill = document.getElementById('pdp-qty-pill');
  const pdpQtyUnitPrice = document.getElementById('pdp-qty-unit-price');
  const pdpQtyTotalPrice = document.getElementById('pdp-qty-total-price');
  const pdpQtyUpsellBanner = document.getElementById('pdp-qty-upsell-banner');
  const pdpQtyUpsellText = document.getElementById('pdp-qty-upsell-text');
  const pdpQtyUpsellBtn = document.getElementById('pdp-qty-upsell-btn');
  const tierChips = document.querySelectorAll('.pdp-tier-chip');
  const pdpPriceDisplay = document.getElementById('pdp-price-display');
  const bulkUnitBreakdown = document.getElementById('bulk-unit-breakdown');
  const bulkDefaultNote = document.getElementById('bulk-default-note');
  const intervalChips = document.querySelectorAll('.interval-chip');

  function formatInr(num, showDecimals = false) {
    if (showDecimals) {
      return '₹' + Number(num).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    return '₹' + Math.round(Number(num)).toLocaleString('en-IN');
  }

  function getBasePrice() {
    const variantIdInput = document.getElementById('pdp-variant-id');
    const curVid = variantIdInput ? parseInt(variantIdInput.value, 10) : null;
    if (curVid && typeof variants !== 'undefined' && variants && variants.length) {
      const found = variants.find(v => parseInt(v.id, 10) === curVid);
      if (found && found.price) return parseFloat(found.price);
    }
    return 549.00;
  }

  function getComparePrice() {
    const variantIdInput = document.getElementById('pdp-variant-id');
    const curVid = variantIdInput ? parseInt(variantIdInput.value, 10) : null;
    if (curVid && typeof variants !== 'undefined' && variants && variants.length) {
      const found = variants.find(v => parseInt(v.id, 10) === curVid);
      if (found && found.compare_at_price && parseFloat(found.compare_at_price) > 0) {
        return parseFloat(found.compare_at_price);
      }
    }
    const cmpEl = document.getElementById('pdp-compare-price');
    if (cmpEl) {
      const dataMrp = parseFloat(cmpEl.getAttribute('data-unit-mrp') || '0');
      if (dataMrp > 0) return dataMrp;
    }
    return 0;
  }

  function recalculateBulkPricing() {
    if (!pdpQty) return;
    const qty = Math.max(1, parseInt(pdpQty.value || '1', 10));
    const basePrice = getBasePrice();

    let matchedTier = null;
    let matchedIndex = -1;
    let minPrice = basePrice;
    let maxPrice = basePrice;

    if (bulkTiers && bulkTiers.length) {
      const allPrices = bulkTiers.map(t => parseFloat(t.unit_price)).filter(p => !isNaN(p) && p > 0);
      minPrice = allPrices.length ? Math.min(...allPrices) : basePrice;
      maxPrice = allPrices.length ? Math.max(...allPrices) : basePrice;

      // Pick the single best matching tier (handles overlapping ranges such as 1-9 and 2-5)
      bulkTiers.forEach((t, idx) => {
        const minQ = parseInt(t.min_qty, 10) || 1;
        const maxQ = t.max_qty !== null && t.max_qty !== undefined && String(t.max_qty).trim() !== '' ? parseInt(t.max_qty, 10) : Infinity;
        if (qty >= minQ && qty <= maxQ) {
          const tPrice = parseFloat(t.unit_price);
          if (!matchedTier) {
            matchedTier = t;
            matchedIndex = idx;
          } else {
            const bestPrice = parseFloat(matchedTier.unit_price);
            const bestMinQ = parseInt(matchedTier.min_qty, 10) || 1;
            if (tPrice < bestPrice || (tPrice === bestPrice && minQ > bestMinQ)) {
              matchedTier = t;
              matchedIndex = idx;
            }
          }
        }
      });
    }

    const unitPrice = matchedTier ? parseFloat(matchedTier.unit_price) : basePrice;
    const totalAmount = unitPrice * qty;

    // MRP-based calculations (Point 1, 2, 3)
    const unitMrp = getComparePrice();
    const effectiveUnitMrp = (unitMrp > 0 && unitMrp > unitPrice) ? unitMrp : (basePrice > unitPrice ? basePrice : 0);
    const totalMrp = effectiveUnitMrp > 0 ? (effectiveUnitMrp * qty) : 0;
    const mrpSavings = Math.max(0, totalMrp - totalAmount);
    const mrpPercent = totalMrp > 0 ? Math.round((mrpSavings / totalMrp) * 100) : 0;

    // Update Quantity Pill
    if (pdpQtyPill) {
      pdpQtyPill.textContent = qty === 1 ? '1 pc' : `${qty} pcs`;
    }

    // Update Live Stepper Pricing (PrintMine style)
    if (pdpQtyUnitPrice) {
      pdpQtyUnitPrice.textContent = formatInr(unitPrice);
    }
    const pdpQtyComparePrice = document.getElementById('pdp-qty-compare-price');
    if (pdpQtyComparePrice) {
      if (effectiveUnitMrp > unitPrice) {
        pdpQtyComparePrice.textContent = formatInr(effectiveUnitMrp);
        pdpQtyComparePrice.style.display = 'inline-block';
      } else {
        pdpQtyComparePrice.style.display = 'none';
      }
    }
    const pdpQtyDiscount = document.getElementById('pdp-qty-discount-badge');
    if (pdpQtyDiscount) {
      if (mrpPercent > 0) {
        pdpQtyDiscount.textContent = `${mrpPercent}% OFF`;
        pdpQtyDiscount.style.display = 'inline-flex';
      } else {
        pdpQtyDiscount.style.display = 'none';
      }
    }
    if (pdpQtyTotalPrice) {
      pdpQtyTotalPrice.textContent = `${formatInr(totalAmount)} total`;
    }

    // Update Main Pricing in Place
    const pdpComparePrice = document.getElementById('pdp-compare-price');
    const pdpSaveBadge = document.getElementById('pdp-save-badge');

    if (pdpPriceDisplay) {
      if (qty === 1 && bulkTiers && bulkTiers.length) {
        pdpPriceDisplay.innerHTML = `${formatInr(minPrice)} &ndash; ${formatInr(maxPrice)} <span class="bulk-price-each">each</span>`;
        if (pdpComparePrice) {
          if (effectiveUnitMrp > maxPrice) {
            pdpComparePrice.textContent = formatInr(effectiveUnitMrp);
            pdpComparePrice.style.display = 'inline-block';
          } else {
            pdpComparePrice.style.display = 'none';
          }
        }
        if (pdpSaveBadge) {
          if (effectiveUnitMrp > minPrice) {
            const minSavePct = Math.round(((effectiveUnitMrp - minPrice) / effectiveUnitMrp) * 100);
            pdpSaveBadge.textContent = `UP TO ${minSavePct}% OFF`;
            pdpSaveBadge.style.display = 'inline-flex';
          } else {
            pdpSaveBadge.style.display = 'none';
          }
        }
        if (bulkDefaultNote) bulkDefaultNote.style.display = 'none';
        if (bulkUnitBreakdown) bulkUnitBreakdown.style.display = 'none';
      } else {
        pdpPriceDisplay.innerHTML = `${formatInr(totalAmount)}`;
        if (pdpComparePrice) {
          if (totalMrp > totalAmount) {
            pdpComparePrice.textContent = formatInr(totalMrp);
            pdpComparePrice.style.display = 'inline-block';
          } else {
            pdpComparePrice.style.display = 'none';
          }
        }
        if (pdpSaveBadge) {
          if (mrpPercent > 0) {
            pdpSaveBadge.textContent = `SAVE ${mrpPercent}%`;
            pdpSaveBadge.style.display = 'inline-flex';
          } else {
            pdpSaveBadge.style.display = 'none';
          }
        }
        if (bulkDefaultNote) {
          bulkDefaultNote.style.display = (qty >= 2 && bulkTiers && bulkTiers.length) ? 'inline-block' : 'none';
        }
        if (bulkUnitBreakdown) {
          bulkUnitBreakdown.style.display = 'inline-block';
          bulkUnitBreakdown.textContent = `${formatInr(unitPrice)} each / ${qty} units`;
        }
      }
    }

    // Keep Sticky PDP Bar in sync (Point 4)
    const stickyBarPrice = document.getElementById('sticky-bar-price');
    if (stickyBarPrice) {
      stickyBarPrice.textContent = formatInr(totalAmount);
    }
    const stickyBarComparePrice = document.getElementById('sticky-bar-compare-price');
    if (stickyBarComparePrice) {
      if (totalMrp > totalAmount) {
        stickyBarComparePrice.textContent = formatInr(totalMrp);
        stickyBarComparePrice.style.display = 'inline-block';
      } else {
        stickyBarComparePrice.style.display = 'none';
      }
    }
    const stickyBarDiscount = document.getElementById('sticky-bar-discount');
    if (stickyBarDiscount) {
      if (mrpPercent > 0) {
        stickyBarDiscount.textContent = `SAVE ${mrpPercent}%`;
        stickyBarDiscount.style.display = 'inline-flex';
      } else {
        stickyBarDiscount.style.display = 'none';
      }
    }
    const stickyBarUnit = document.getElementById('sticky-bar-unit');
    if (stickyBarUnit) {
      stickyBarUnit.textContent = qty > 1 ? `${qty} pcs (${formatInr(unitPrice)}/pc)` : 'per pc';
    }
    const stickyQtyInput = document.getElementById('sticky-qty-input');
    if (stickyQtyInput && parseInt(stickyQtyInput.value, 10) !== qty) {
      stickyQtyInput.value = qty;
    }
    const stickyBtnText = document.getElementById('sticky-btn-text');
    if (stickyBtnText) {
      stickyBtnText.textContent = `Add to cart · ${formatInr(totalAmount)}`;
    }
    const mainAddBtn = document.getElementById('pdp-add-btn');
    if (mainAddBtn && !mainAddBtn.disabled) {
      mainAddBtn.textContent = `Add to cart · ${formatInr(totalAmount)}`;
    }
    const mainBuyBtn = document.getElementById('pdp-buy-btn');
    if (mainBuyBtn) {
      mainBuyBtn.textContent = `Buy it now · ${formatInr(totalAmount)}`;
    }

    // Update Tier Grid Active State (only highlight the single matched tier)
    tierChips.forEach((chip, idx) => {
      chip.classList.toggle('active', idx === matchedIndex);
    });

    // Update Dynamic Upsell Banner
    if (pdpQtyUpsellBanner && bulkTiers && bulkTiers.length) {
      const nextTier = bulkTiers.find(t => parseInt(t.min_qty, 10) > qty && parseFloat(t.unit_price) < unitPrice)
        || bulkTiers.find(t => parseInt(t.min_qty, 10) > qty);
      if (nextTier) {
        const nextMin = parseInt(nextTier.min_qty, 10);
        const nextPrice = parseFloat(nextTier.unit_price);
        const diff = nextMin - qty;
        const savingPerPiece = Math.max(0, unitPrice - nextPrice);

        pdpQtyUpsellBanner.style.display = 'flex';
        pdpQtyUpsellText.innerHTML = `Add <strong>${diff} more piece${diff > 1 ? 's' : ''}</strong> &rarr; pay <strong>₹${Math.round(nextPrice).toLocaleString('en-IN')}/pc</strong> and save <strong>₹${Math.round(savingPerPiece).toLocaleString('en-IN')}</strong> on every piece.`;
        if (pdpQtyUpsellBtn) {
          pdpQtyUpsellBtn.style.display = 'inline-block';
          pdpQtyUpsellBtn.textContent = `Make it ${nextMin}`;
          pdpQtyUpsellBtn.setAttribute('data-target-qty', nextMin);
        }
      } else {
        pdpQtyUpsellBanner.style.display = 'flex';
        pdpQtyUpsellText.innerHTML = `🎉 <strong>Maximum wholesale tier unlocked!</strong> You are getting our best rate of <strong>₹${Math.round(unitPrice).toLocaleString('en-IN')}/pc</strong>.`;
        if (pdpQtyUpsellBtn) {
          pdpQtyUpsellBtn.style.display = 'none';
        }
      }
    }

    // Update interval chip active state if exact match
    intervalChips.forEach(chip => {
      const chipQty = parseInt(chip.getAttribute('data-qty'), 10);
      if (chipQty === qty || (chipQty === 500 && qty >= 500)) {
        chip.classList.add('active');
      } else {
        chip.classList.remove('active');
      }
    });
  }

  if (pdpQty) {
    pdpQty.addEventListener('input', recalculateBulkPricing);
    pdpQty.addEventListener('change', recalculateBulkPricing);
  }

  tierChips.forEach(chip => {
    chip.addEventListener('click', () => {
      const targetQty = parseInt(chip.getAttribute('data-min'), 10);
      if (pdpQty && targetQty) {
        pdpQty.value = targetQty;
        pdpQty.dispatchEvent(new Event('change'));
      }
    });
  });

  if (pdpQtyUpsellBtn) {
    pdpQtyUpsellBtn.addEventListener('click', () => {
      const targetQty = parseInt(pdpQtyUpsellBtn.getAttribute('data-target-qty'), 10);
      if (pdpQty && targetQty) {
        pdpQty.value = targetQty;
        pdpQty.dispatchEvent(new Event('change'));
      }
    });
  }

  intervalChips.forEach(chip => {
    chip.addEventListener('click', () => {
      const targetQty = parseInt(chip.getAttribute('data-qty'), 10);
      if (pdpQty && targetQty) {
        pdpQty.value = targetQty;
        pdpQty.dispatchEvent(new Event('change'));
      }
    });
  });

  if (pdpQty) {
    recalculateBulkPricing();
  }

  // Mixed Size Breakdown Manager (PrintMine Style)
  // Flow: Select Quantity First, then Select Sizes Accordingly
  function initMixedSizeSelector() {
    const sizeCard = document.getElementById('mixed-size-card');
    if (!sizeCard) return;

    const sizeItems = sizeCard.querySelectorAll('.mixed-size-item');
    const badge = document.getElementById('size-selected-badge');
    const progressFill = document.getElementById('size-progress-fill');
    const statusText = document.getElementById('size-status-text');
    const breakdownInput = document.getElementById('pdp-size-breakdown');
    const pdpQty = document.getElementById('pdp-qty');
    const formError = document.getElementById('pdp-form-error');

    const sizeCounts = {};
    sizeItems.forEach(item => {
      const sizeName = item.getAttribute('data-size');
      const countEl = item.querySelector('.size-count-num');
      const count = parseInt(countEl ? countEl.textContent.trim() : '0', 10) || 0;
      sizeCounts[sizeName] = count;
    });

    function getTotalSelectedSizes() {
      return Object.values(sizeCounts).reduce((sum, val) => sum + val, 0);
    }

    // Trims sizes when user decreases Quantity in the quantity card
    function trimSizesToTarget(newTarget) {
      let total = getTotalSelectedSizes();
      if (total <= newTarget) return;

      let excess = total - newTarget;
      // Loop sizes from end to beginning
      const keys = Object.keys(sizeCounts).reverse();
      for (const key of keys) {
        if (excess <= 0) break;
        const cur = sizeCounts[key] || 0;
        if (cur > 0) {
          const reduceBy = Math.min(cur, excess);
          sizeCounts[key] -= reduceBy;
          excess -= reduceBy;

          const itemEl = sizeCard.querySelector(`.mixed-size-item[data-size="${key}"]`);
          const countEl = itemEl ? itemEl.querySelector('.size-count-num') : null;
          if (countEl) countEl.textContent = String(sizeCounts[key]);
          if (itemEl) {
            if (sizeCounts[key] > 0) itemEl.classList.add('has-count');
            else itemEl.classList.remove('has-count');
          }
        }
      }
    }

    function updateSizeUI() {
      const totalSelected = getTotalSelectedSizes();
      const targetQty = pdpQty ? Math.max(1, parseInt(pdpQty.value || '1', 10)) : 1;

      // Update badge: "X/Y Selected"
      if (badge) {
        badge.textContent = `${totalSelected}/${targetQty} Selected`;
        if (totalSelected === targetQty && totalSelected > 0) {
          badge.classList.add('all-selected');
        } else {
          badge.classList.remove('all-selected');
        }
      }

      // Update progress bar
      if (progressFill) {
        const pct = Math.min(100, Math.round((totalSelected / targetQty) * 100));
        progressFill.style.width = pct + '%';
        if (totalSelected === targetQty && totalSelected > 0) {
          progressFill.classList.add('is-complete');
        } else {
          progressFill.classList.remove('is-complete');
        }
      }

      // Update status text
      if (statusText) {
        if (totalSelected === targetQty) {
          statusText.innerHTML = `✓ <strong>All ${targetQty} sizes selected!</strong>`;
          statusText.classList.add('is-complete');
        } else if (totalSelected < targetQty) {
          const diff = targetQty - totalSelected;
          statusText.innerHTML = `Choose sizes for <strong>${diff} more</strong>`;
          statusText.classList.remove('is-complete');
        } else {
          statusText.innerHTML = `✓ <strong>All ${totalSelected} sizes selected!</strong>`;
          statusText.classList.add('is-complete');
        }
      }

      // Format size breakdown string (e.g. "6 × S, 7 × M, 4 × L, 8 × XL")
      const breakdownParts = [];
      let primarySize = null;
      for (const [sizeName, count] of Object.entries(sizeCounts)) {
        if (count > 0) {
          if (!primarySize) primarySize = sizeName;
          breakdownParts.push(`${count} × ${sizeName}`);
        }
      }

      const breakdownStr = breakdownParts.join(', ');
      if (breakdownInput) {
        breakdownInput.value = breakdownStr;
      }

      // Sync variant option for primary size if applicable
      const sizePos = sizeCard.closest('.variant-group--size') ? sizeCard.closest('.variant-group--size').getAttribute('data-option-pos') : null;
      if (sizePos && primarySize && typeof syncVariantOption === 'function') {
        syncVariantOption(sizePos, primarySize);
      }

      // Clear error state if filled
      if (totalSelected === targetQty) {
        sizeCard.classList.remove('has-error');
        if (formError && formError.textContent.includes('sizes')) {
          formError.style.display = 'none';
        }
      }
    }

    // Listen to changes in Quantity input from Quantity Card
    function handleQtyChange() {
      const targetQty = pdpQty ? Math.max(1, parseInt(pdpQty.value || '1', 10)) : 1;
      const totalSelected = getTotalSelectedSizes();

      // If user lowered quantity below current size selection, trim sizes down!
      if (targetQty < totalSelected) {
        trimSizesToTarget(targetQty);
      }

      updateSizeUI();
    }

    if (pdpQty) {
      pdpQty.addEventListener('input', handleQtyChange);
      pdpQty.addEventListener('change', handleQtyChange);
    }

    // Attach click listeners to + and - buttons for each size
    sizeItems.forEach(item => {
      const sizeName = item.getAttribute('data-size');
      const countEl = item.querySelector('.size-count-num');
      const decBtn = item.querySelector('[data-size-dec]');
      const incBtn = item.querySelector('[data-size-inc]');

      if (decBtn) {
        decBtn.addEventListener('click', (e) => {
          e.preventDefault();
          if (sizeCounts[sizeName] > 0) {
            sizeCounts[sizeName]--;
            if (countEl) countEl.textContent = String(sizeCounts[sizeName]);
            if (sizeCounts[sizeName] === 0) {
              item.classList.remove('has-count');
            }
            updateSizeUI();
          }
        });
      }

      if (incBtn) {
        incBtn.addEventListener('click', (e) => {
          e.preventDefault();
          sizeCounts[sizeName] = (sizeCounts[sizeName] || 0) + 1;
          if (countEl) countEl.textContent = String(sizeCounts[sizeName]);
          item.classList.add('has-count');

          // If adding this size makes total exceed target qty, automatically increment target qty and recalculate bulk pricing!
          const currentTotal = getTotalSelectedSizes();
          const targetQty = pdpQty ? parseInt(pdpQty.value || '1', 10) : 1;
          if (currentTotal > targetQty && pdpQty) {
            pdpQty.value = currentTotal;
            if (typeof recalculateBulkPricing === 'function') {
              recalculateBulkPricing();
            }
          }

          updateSizeUI();
        });
      }
    });

    // Form submit validation & size breakdown serialization
    validateAndPrepareMixedSizes = function () {
      const totalSelected = getTotalSelectedSizes();
      const targetQty = pdpQty ? parseInt(pdpQty.value || '1', 10) : 1;

      if (totalSelected < targetQty) {
        const diff = targetQty - totalSelected;
        if (formError) {
          formError.textContent = `Please select sizes for the remaining ${diff} piece${diff > 1 ? 's' : ''} (${totalSelected}/${targetQty} selected).`;
          formError.style.display = 'block';
        }
        sizeCard.classList.add('has-error');
        sizeCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return false;
      }

      const breakdownStr = breakdownInput ? breakdownInput.value : '';
      const customNoteInput = document.getElementById('custom-note');
      if (breakdownStr && customNoteInput) {
        const currentNote = customNoteInput.value.trim();
        const rawUserNote = currentNote.replace(/^Sizes:\s*[^|]+(?:\|\s*Note:\s*)?/i, '').trim();
        customNoteInput.value = rawUserNote ? `Sizes: ${breakdownStr} | Note: ${rawUserNote}` : `Sizes: ${breakdownStr}`;
      }
      return true;
    };

    resetMixedSizes = function () {
      sizeItems.forEach((item) => {
        const sizeName = item.getAttribute('data-size');
        sizeCounts[sizeName] = 0;
        const countEl = item.querySelector('.size-count-num');
        if (countEl) countEl.textContent = '0';
        item.classList.remove('has-count');
      });
      if (breakdownInput) breakdownInput.value = '';
      const customNoteInput = document.getElementById('custom-note');
      if (customNoteInput) {
        customNoteInput.value = customNoteInput.value.replace(/^Sizes:\s*[^|]+(?:\|\s*Note:\s*)?/i, '').trim();
      }
      sizeCard.classList.remove('has-error');
      updateSizeUI();
    };

    updateSizeUI();
  }

  initMixedSizeSelector();

  // Sticky Floating Add to Cart Bar
  function initStickyAddToCart() {
    const stickyBar = document.getElementById('sticky-pdp-bar');
    if (!stickyBar) return;

    const pdpQty = document.getElementById('pdp-qty');
    const stickyQtyInput = document.getElementById('sticky-qty-input');
    const stickyQtyDec = document.getElementById('sticky-qty-dec');
    const stickyQtyInc = document.getElementById('sticky-qty-inc');
    const stickyAddBtn = document.getElementById('sticky-pdp-add-btn');
    const mainAddBtn = document.getElementById('pdp-add-btn');

    function syncStickyToMain(val) {
      if (pdpQty) {
        pdpQty.value = val;
        pdpQty.dispatchEvent(new Event('input', { bubbles: true }));
        pdpQty.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }

    if (stickyQtyDec && stickyQtyInput) {
      stickyQtyDec.addEventListener('click', () => {
        const cur = Math.max(1, parseInt(stickyQtyInput.value || '1', 10) - 1);
        stickyQtyInput.value = cur;
        syncStickyToMain(cur);
      });
    }

    if (stickyQtyInc && stickyQtyInput) {
      stickyQtyInc.addEventListener('click', () => {
        const cur = parseInt(stickyQtyInput.value || '1', 10) + 1;
        stickyQtyInput.value = cur;
        syncStickyToMain(cur);
      });
    }

    if (stickyQtyInput) {
      stickyQtyInput.addEventListener('input', () => {
        const cur = Math.max(1, parseInt(stickyQtyInput.value || '1', 10));
        syncStickyToMain(cur);
      });
    }

    if (stickyAddBtn && mainAddBtn) {
      stickyAddBtn.addEventListener('click', (e) => {
        e.preventDefault();
        mainAddBtn.click();
      });
    }

    // Scroll visibility rules:
    // 1. Naturally hidden on initial page load
    // 2. Appears when scrolling down
    // 3. Hides when scrolling up (or at very top of page)
    // 4. Stays shown in all other situations (e.g. when scroll pauses after scrolling down)
    let isVisible = false;
    let ticking = false;
    let lastScrollY = Math.max(0, window.pageYOffset || document.documentElement.scrollTop || 0);
    const SCROLL_THRESHOLD = 6;

    function setStickyVisibility(nextVisible) {
      if (nextVisible === isVisible) return;
      isVisible = nextVisible;
      stickyBar.classList.toggle('visible', isVisible);
      stickyBar.setAttribute('aria-hidden', isVisible ? 'false' : 'true');
    }

    function handleScroll() {
      const currentScrollY = Math.max(0, window.pageYOffset || document.documentElement.scrollTop || 0);
      const maxScroll = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
      const delta = currentScrollY - lastScrollY;

      if (currentScrollY <= 10) {
        setStickyVisibility(false);
        lastScrollY = currentScrollY;
      } else if (currentScrollY > maxScroll) {
        // Ignore rubber-band overscroll past bottom edge
        lastScrollY = currentScrollY;
      } else if (delta > SCROLL_THRESHOLD) {
        setStickyVisibility(true);
        lastScrollY = currentScrollY;
      } else if (delta < -SCROLL_THRESHOLD) {
        setStickyVisibility(false);
        lastScrollY = currentScrollY;
      }
      ticking = false;
    }

    // Ensure naturally hidden on initial page load
    setStickyVisibility(false);

    window.addEventListener('scroll', () => {
      if (!ticking) {
        window.requestAnimationFrame(handleScroll);
        ticking = true;
      }
    }, { passive: true });
  }

  initStickyAddToCart();

  // Size Chart Modal Handlers
  window.openSizeChartModal = function() {
    const m = document.getElementById('size-chart-modal');
    if (m) {
      m.classList.add('active');
      document.body.style.overflow = 'hidden';
    }
  };

  window.closeSizeChartModal = function() {
    const m = document.getElementById('size-chart-modal');
    if (m) {
      m.classList.remove('active');
      document.body.style.overflow = '';
    }
  };

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      window.closeSizeChartModal();
    }
  });

  // Mobile & Tablet Footer Collapsible Accordion Groups
  document.querySelectorAll('[data-footer-accordion]').forEach((col) => {
    const btn = col.querySelector('.footer-accordion-toggle');
    if (!btn) return;
    btn.addEventListener('click', (e) => {
      if (window.innerWidth < 990) {
        e.preventDefault();
        const isOpen = col.classList.contains('is-open');
        btn.setAttribute('aria-expanded', String(!isOpen));
        col.classList.toggle('is-open', !isOpen);
      }
    });
  });

  // 9. Storefront Wishlist Manager
  const WishlistManager = {
    getIds: function () {
      try {
        return JSON.parse(localStorage.getItem('okina_wishlist') || '[]');
      } catch (e) {
        return [];
      }
    },
    saveIds: function (ids) {
      try {
        localStorage.setItem('okina_wishlist', JSON.stringify(ids));
      } catch (e) {}
      this.updateCounters(ids.length);
    },
    updateCounters: function (count) {
      const bubble = document.getElementById('wishlist-count-bubble');
      if (bubble) {
        bubble.textContent = count;
        bubble.classList.toggle('hidden', count <= 0);
      }
      const mobCounter = document.getElementById('mobile-wishlist-count');
      if (mobCounter) {
        mobCounter.textContent = count;
      }
    },
    init: function () {
      const ids = this.getIds();
      this.updateCounters(ids.length);

      // Highlight active wishlist buttons on page
      document.querySelectorAll('[data-wishlist-btn]').forEach((btn) => {
        const pid = parseInt(btn.getAttribute('data-product-id'), 10);
        if (ids.includes(pid)) {
          btn.classList.add('active');
          const lbl = btn.querySelector('.pdp-wishlist-label');
          if (lbl) lbl.textContent = 'Saved in Wishlist';
        }
      });

      // Bind click handlers
      document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-wishlist-btn]');
        if (!btn) return;

        e.preventDefault();
        e.stopPropagation();

        const pid = parseInt(btn.getAttribute('data-product-id'), 10);
        if (!pid) return;

        let currentIds = this.getIds();
        const isAdding = !btn.classList.contains('active');

        if (isAdding) {
          btn.classList.add('active');
          if (!currentIds.includes(pid)) currentIds.push(pid);
          const lbl = btn.querySelector('.pdp-wishlist-label');
          if (lbl) lbl.textContent = 'Saved in Wishlist';
        } else {
          btn.classList.remove('active');
          currentIds = currentIds.filter((id) => id !== pid);
          const lbl = btn.querySelector('.pdp-wishlist-label');
          if (lbl) lbl.textContent = 'Add to Wishlist';
        }

        this.saveIds(currentIds);

        // Ping server API (syncs if customer is logged in)
        const csrfTokenMeta = document.querySelector('input[name="csrf_test_name"]') || document.querySelector('meta[name="csrf-token"]');
        const tokenName = csrfTokenMeta ? csrfTokenMeta.getAttribute('name') : 'csrf_test_name';
        const tokenVal = csrfTokenMeta ? (csrfTokenMeta.value || csrfTokenMeta.getAttribute('content')) : '';

        const fd = new FormData();
        fd.append('product_id', pid);
        if (tokenVal) fd.append(tokenName, tokenVal);

        fetch(basePath + '/api/wishlist/toggle', {
          method: 'POST',
          body: fd,
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then((res) => res.json())
        .then((data) => {
          if (data && data.wishlist_ids && Array.isArray(data.wishlist_ids)) {
            WishlistManager.saveIds(data.wishlist_ids);
          }
        })
        .catch(() => {});
      });
    },

    syncWithServer: function () {
      const ids = this.getIds();
      if (!ids.length) return Promise.resolve();

      const csrfTokenMeta = document.querySelector('input[name="csrf_test_name"]') || document.querySelector('meta[name="csrf-token"]');
      const tokenName = csrfTokenMeta ? csrfTokenMeta.getAttribute('name') : 'csrf_test_name';
      const tokenVal = csrfTokenMeta ? (csrfTokenMeta.value || csrfTokenMeta.getAttribute('content')) : '';

      const fd = new FormData();
      fd.append('product_ids', JSON.stringify(ids));
      if (tokenVal) fd.append(tokenName, tokenVal);

      return fetch(basePath + '/api/wishlist/sync', {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
      .then((res) => res.json())
      .then((data) => {
        if (data && data.wishlist_ids && Array.isArray(data.wishlist_ids)) {
          WishlistManager.saveIds(data.wishlist_ids);
        }
      })
      .catch(() => {});
    }
  };

  WishlistManager.init();
  window.WishlistManager = WishlistManager;

  function appendCsrfToFormData(fd) {
    const csrfNameMeta = document.querySelector('meta[name="csrf-token-name"]');
    const csrfInput = document.querySelector('input[name="csrf_test_name"]') || document.querySelector('meta[name="csrf-token"]');
    const tokenName = (csrfNameMeta && csrfNameMeta.getAttribute('content')) || (csrfInput && csrfInput.getAttribute('name')) || 'csrf_test_name';
    const tokenVal = csrfInput ? (csrfInput.value || csrfInput.getAttribute('content')) : '';
    if (tokenVal) fd.append(tokenName, tokenVal);
  }

  function updateCsrfTokens(tokenName, tokenHash) {
    if (!tokenName || !tokenHash) return;
    document.querySelectorAll(`input[name="${tokenName}"]`).forEach((inp) => {
      inp.value = tokenHash;
    });
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) meta.setAttribute('content', tokenHash);
  }

  function resolveAuthRedirect(widget) {
    const widgetRedirect = widget ? (widget.getAttribute('data-redirect') || '') : '';
    if (widgetRedirect) return widgetRedirect;
    const modalRedirect = document.querySelector('.auth-modal-redirect-input');
    if (modalRedirect && modalRedirect.value) return modalRedirect.value;
    const pageRedirect = document.querySelector('form input[name="redirect"]');
    if (pageRedirect && pageRedirect.value) return pageRedirect.value;
    const urlRedirect = new URLSearchParams(window.location.search).get('redirect') || '';
    if (urlRedirect) return urlRedirect;
    if (window.location.pathname.endsWith('/checkout')) return '/checkout';
    return '';
  }

  // 10. Unified Passwordless Email OTP Controller (Modal, Login Page & Inline Checkout)
  function initEmailOtpWidgets() {
    document.querySelectorAll('[data-email-otp-widget]').forEach((widget) => {
      const alertEl = widget.querySelector('[data-otp-alert]');
      const stepEmail = widget.querySelector('[data-otp-step="email"]');
      const stepVerify = widget.querySelector('[data-otp-step="verify"]');
      const emailInput = widget.querySelector('[data-otp-email-input]');
      const sendBtn = widget.querySelector('[data-otp-send-btn]');
      const sentEmailEl = widget.querySelector('[data-otp-sent-email]');
      const changeBtn = widget.querySelector('[data-otp-change-email]');
      const codeInput = widget.querySelector('[data-otp-code-input]');
      const verifyBtn = widget.querySelector('[data-otp-verify-btn]');
      const resendBtn = widget.querySelector('[data-otp-resend-btn]');
      let timerId = null;

      const clearAlert = () => {
        if (!alertEl) return;
        alertEl.style.display = 'none';
        alertEl.className = 'auth-modal__alert';
        alertEl.textContent = '';
      };

      const showAlert = (msg, isError = true) => {
        if (!alertEl) return;
        alertEl.className = 'auth-modal__alert ' + (isError ? 'auth-modal__alert--error' : 'auth-modal__alert--success');
        alertEl.textContent = msg;
        alertEl.style.display = 'block';
      };

      const setLoading = (btn, loading) => {
        if (!btn) return;
        btn.disabled = loading;
        const t = btn.querySelector('.btn-text');
        const s = btn.querySelector('.btn-spinner');
        if (t) t.style.display = loading ? 'none' : '';
        if (s) s.style.display = loading ? 'inline-flex' : 'none';
      };

      const stopTimer = () => {
        if (timerId) {
          clearInterval(timerId);
          timerId = null;
        }
      };

      const startCooldown = (seconds) => {
        stopTimer();
        if (!resendBtn) return;
        let rem = Math.max(0, parseInt(seconds || 0, 10));
        const render = () => {
          if (rem <= 0) {
            stopTimer();
            resendBtn.disabled = false;
            resendBtn.textContent = 'Resend OTP';
          } else {
            resendBtn.disabled = true;
            resendBtn.innerHTML = `Resend OTP in <span data-otp-timer>${rem}</span>s`;
          }
        };
        render();
        if (rem > 0) {
          timerId = setInterval(() => {
            rem -= 1;
            render();
          }, 1000);
        }
      };

      const getCsrfPair = () => {
        const inp = widget.querySelector('input[type="hidden"][name^="csrf"]') || document.querySelector('input[name="csrf_test_name"]');
        return inp ? [inp.name, inp.value] : ['csrf_test_name', ''];
      };

      const requestOtp = async (triggerBtn) => {
        const email = emailInput ? emailInput.value.trim() : '';
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
          showAlert('Please enter a valid email address.', true);
          if (emailInput) emailInput.focus();
          return;
        }

        clearAlert();
        setLoading(triggerBtn, true);

        try {
          const fd = new FormData();
          fd.append('email', email);
          const [csrfName, csrfVal] = getCsrfPair();
          if (csrfVal) fd.append(csrfName, csrfVal);

          const resp = await fetch(`${basePath}/account/otp/send`, {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
          });
          const data = await resp.json();
          if (data.csrf) updateCsrfTokens(data.csrf.name, data.csrf.hash);

          if (!data.ok) {
            showAlert(data.error || 'Unable to send OTP.', true);
            if (data.retry_after > 0) {
              startCooldown(data.retry_after);
            }
            return;
          }

          if (sentEmailEl) sentEmailEl.textContent = data.email || email;
          if (stepEmail) stepEmail.style.display = 'none';
          if (stepVerify) stepVerify.style.display = 'block';
          if (codeInput) {
            codeInput.value = '';
            setTimeout(() => codeInput.focus(), 60);
          }
          startCooldown(data.cooldown_seconds || 10);
          showAlert(data.message || `Verification code sent to ${email}`, false);
        } catch (err) {
          console.error(err);
          showAlert('Network or server error. Please try again.', true);
        } finally {
          setLoading(triggerBtn, false);
        }
      };

      const verifyOtp = async () => {
        const email = emailInput ? emailInput.value.trim() : '';
        const code = codeInput ? codeInput.value.replace(/\D/g, '') : '';
        if (code.length !== 6) {
          showAlert('Please enter the 6-digit verification code from your email.', true);
          if (codeInput) codeInput.focus();
          return;
        }

        clearAlert();
        setLoading(verifyBtn, true);

        try {
          const fd = new FormData();
          fd.append('email', email);
          fd.append('otp', code);
          fd.append('redirect', resolveAuthRedirect(widget));
          const [csrfName, csrfVal] = getCsrfPair();
          if (csrfVal) fd.append(csrfName, csrfVal);

          const resp = await fetch(`${basePath}/account/otp/verify`, {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
          });
          const data = await resp.json();
          if (data.csrf) updateCsrfTokens(data.csrf.name, data.csrf.hash);

          if (!data.ok) {
            showAlert(data.error || 'Incorrect verification code.', true);
            setLoading(verifyBtn, false);
            return;
          }

          showAlert(data.message || 'Verified! Continuing...', false);
          if (WishlistManager && typeof WishlistManager.syncWithServer === 'function') {
            await WishlistManager.syncWithServer();
          }

          setTimeout(() => {
            if (window.location.pathname.endsWith('/checkout')) {
              window.location.reload();
            } else if (data.redirect) {
              window.location.href = data.redirect;
            } else {
              window.location.reload();
            }
          }, 300);
        } catch (err) {
          console.error(err);
          showAlert('Network or server error. Please try again.', true);
          setLoading(verifyBtn, false);
        }
      };

      if (sendBtn) sendBtn.addEventListener('click', () => requestOtp(sendBtn));
      if (resendBtn) resendBtn.addEventListener('click', () => requestOtp(resendBtn));
      if (verifyBtn) verifyBtn.addEventListener('click', verifyOtp);

      if (changeBtn) {
        changeBtn.addEventListener('click', () => {
          stopTimer();
          clearAlert();
          if (stepVerify) stepVerify.style.display = 'none';
          if (stepEmail) stepEmail.style.display = 'block';
          if (emailInput) emailInput.focus();
        });
      }

      if (emailInput) {
        emailInput.addEventListener('keydown', (e) => {
          if (e.key === 'Enter') {
            e.preventDefault();
            requestOtp(sendBtn);
          }
        });
      }

      if (codeInput) {
        codeInput.addEventListener('input', () => {
          codeInput.value = codeInput.value.replace(/\D/g, '').slice(0, 6);
        });
        codeInput.addEventListener('keydown', (e) => {
          if (e.key === 'Enter') {
            e.preventDefault();
            verifyOtp();
          }
        });
      }

      widget._resetOtpWidget = () => {
        stopTimer();
        clearAlert();
        if (stepVerify) stepVerify.style.display = 'none';
        if (stepEmail) stepEmail.style.display = 'block';
        if (codeInput) codeInput.value = '';
      };
    });
  }

  initEmailOtpWidgets();

  // 11. Customer Auth Popup Modal (Unified Passwordless)
  const AuthModalManager = {
    modal: null,

    init() {
      this.modal = document.getElementById('auth-modal');
      if (!this.modal) return;

      document.addEventListener('click', (e) => {
        const openTrigger = e.target.closest('[data-open-auth-modal], [data-open-signup-modal], [data-open-login-modal]');
        if (openTrigger) {
          e.preventDefault();
          this.open();
          return;
        }

        const closeTrigger = e.target.closest('[data-close-auth-modal]');
        if (closeTrigger) {
          e.preventDefault();
          this.close();
        }
      });

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && this.modal && this.modal.classList.contains('active')) {
          this.close();
        }
      });

      window.openAuthModal = () => this.open();
      window.closeAuthModal = () => this.close();
    },

    open() {
      if (!this.modal) return;
      const pageWidget = document.querySelector('[data-email-otp-widget]:not(#auth-modal [data-email-otp-widget])');
      const resolvedRedirect = resolveAuthRedirect(pageWidget);
      if (resolvedRedirect) {
        this.modal.querySelectorAll('.auth-modal-redirect-input').forEach((inp) => {
          if (!inp.value) inp.value = resolvedRedirect;
        });
      }
      const widget = this.modal.querySelector('[data-email-otp-widget]');
      if (widget && typeof widget._resetOtpWidget === 'function') {
        widget._resetOtpWidget();
      }
      this.modal.classList.add('active');
      this.modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';

      setTimeout(() => {
        const firstInput = this.modal.querySelector('[data-otp-email-input]');
        if (firstInput) firstInput.focus();
      }, 120);
    },

    close() {
      if (!this.modal) return;
      this.modal.classList.remove('active');
      this.modal.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    }
  };

  AuthModalManager.init();

  // Global Google Login callback handler
  window.handleGoogleLogin = function (response) {
    if (!response || !response.credential) return;
    const activeWidget = document.querySelector('.co-auth-gate [data-email-otp-widget]')
      || document.querySelector('main [data-email-otp-widget]')
      || document.querySelector('[data-email-otp-widget]');
    const redirect = resolveAuthRedirect(activeWidget);

    const csrfTokenMeta = document.querySelector('input[name="csrf_test_name"]') || document.querySelector('meta[name="csrf-token"]');
    const tokenName = csrfTokenMeta ? csrfTokenMeta.getAttribute('name') : 'csrf_test_name';
    const tokenVal = csrfTokenMeta ? (csrfTokenMeta.value || csrfTokenMeta.getAttribute('content')) : '';

    const params = new URLSearchParams({
      'credential': response.credential,
      'redirect': redirect
    });
    if (tokenVal) params.append(tokenName, tokenVal);

    fetch(basePath + '/account/google', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: params
    })
    .then((res) => res.json())
    .then((data) => {
      if (data.ok && data.redirect) {
        const finish = () => {
          if (window.location.pathname.endsWith('/checkout')) {
            window.location.reload();
          } else {
            window.location.href = data.redirect;
          }
        };
        if (WishlistManager && typeof WishlistManager.syncWithServer === 'function') {
          WishlistManager.syncWithServer().finally(finish);
        } else {
          finish();
        }
      } else {
        alert(data.error || 'Google login failed.');
      }
    })
    .catch((err) => {
      console.error(err);
      alert('Failed to connect with Google login.');
    });
  };

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }
})();
