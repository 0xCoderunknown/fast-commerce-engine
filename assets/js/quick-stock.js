(function () {
    'use strict';

    const cfg = window.swacQuickStock || {};
    const listEl = document.getElementById('swac-qs-list');
    const searchEl = document.getElementById('swac-qs-search');
    const pagEl = document.getElementById('swac-qs-pagination');
    const prevBtn = document.getElementById('swac-qs-prev');
    const nextBtn = document.getElementById('swac-qs-next');
    const pageInfoEl = document.getElementById('swac-qs-page-info');

    if (!listEl || !cfg.restUrl) return;

    let currentPage = 1;
    let totalPages = 1;
    let currentQuery = '';
    let debounceTimer = null;

    function escHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    async function fetchProducts(page, q) {
        listEl.innerHTML = '<div class="swac-qs-loading">Loading products...</div>';
        const url = new URL(cfg.restUrl, window.location.origin);
        url.searchParams.set('page', String(page));
        url.searchParams.set('per_page', '25');
        if (q) url.searchParams.set('q', q);

        try {
            const res = await fetch(url.toString(), {
                headers: { 'X-WP-Nonce': cfg.nonce || '' },
                credentials: 'same-origin'
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            currentPage = data.page || 1;
            totalPages = data.total_pages || 1;
            renderList(data.items || []);
            renderPagination();
        } catch (err) {
            listEl.innerHTML = '<div class="swac-qs-empty">Failed to load products. Please refresh.</div>';
        }
    }

    function renderList(items) {
        if (!items.length) {
            listEl.innerHTML = '<div class="swac-qs-empty">No matching products found.</div>';
            return;
        }

        const curr = escHtml(cfg.currency || '₹');
        listEl.innerHTML = items.map(item => {
            const inStock = item.stock_status === 'instock';
            const btnClass = inStock ? 'is-instock' : 'is-outofstock';
            const btnLabel = inStock ? '● In Stock' : '○ Out of Stock';
            const skuHtml = item.sku ? '<div class="swac-qs-sku">SKU: ' + escHtml(item.sku) + '</div>' : '';

            return (
                '<div class="swac-qs-card" data-id="' + escHtml(item.id) + '">' +
                    '<div class="swac-qs-card-top">' +
                        '<div>' +
                            '<div class="swac-qs-name">' + escHtml(item.name) + '</div>' +
                            skuHtml +
                        '</div>' +
                        '<button type="button" class="swac-qs-stock-btn ' + btnClass + '" data-status="' + escHtml(item.stock_status) + '">' + btnLabel + '</button>' +
                    '</div>' +
                    '<div class="swac-qs-prices">' +
                        '<div class="swac-qs-field">' +
                            '<label>Regular (' + curr + ')</label>' +
                            '<input type="number" step="0.01" min="0" class="swac-qs-reg" value="' + escHtml(item.regular_price) + '">' +
                        '</div>' +
                        '<div class="swac-qs-field">' +
                            '<label>Sale (' + curr + ')</label>' +
                            '<input type="number" step="0.01" min="0" class="swac-qs-sale" value="' + escHtml(item.sale_price) + '" placeholder="Optional">' +
                        '</div>' +
                        '<button type="button" class="swac-qs-save-btn">Save</button>' +
                    '</div>' +
                '</div>'
            );
        }).join('');
    }

    function renderPagination() {
        if (totalPages <= 1) {
            pagEl.style.display = 'none';
            return;
        }
        pagEl.style.display = 'flex';
        pageInfoEl.textContent = 'Page ' + currentPage + ' of ' + totalPages;
        prevBtn.disabled = currentPage <= 1;
        nextBtn.disabled = currentPage >= totalPages;
    }

    async function updateProduct(card, payload) {
        const res = await fetch(cfg.restUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': cfg.nonce || ''
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        });
        if (!res.ok) throw new Error('Update failed');
        return res.json();
    }

    listEl.addEventListener('click', async function (e) {
        const stockBtn = e.target.closest('.swac-qs-stock-btn');
        if (stockBtn) {
            const card = stockBtn.closest('.swac-qs-card');
            const id = Number(card.dataset.id);
            const nextStatus = stockBtn.dataset.status === 'instock' ? 'outofstock' : 'instock';
            stockBtn.disabled = true;
            try {
                const res = await updateProduct(card, { id: id, stock_status: nextStatus });
                const updated = (res && res.item) ? res.item.stock_status : nextStatus;
                stockBtn.dataset.status = updated;
                stockBtn.className = 'swac-qs-stock-btn ' + (updated === 'instock' ? 'is-instock' : 'is-outofstock');
                stockBtn.textContent = updated === 'instock' ? '● In Stock' : '○ Out of Stock';
            } catch (err) {
                stockBtn.textContent = 'Retry';
            } finally {
                stockBtn.disabled = false;
            }
            return;
        }

        const saveBtn = e.target.closest('.swac-qs-save-btn');
        if (saveBtn) {
            const card = saveBtn.closest('.swac-qs-card');
            const id = Number(card.dataset.id);
            const regInput = card.querySelector('.swac-qs-reg');
            const saleInput = card.querySelector('.swac-qs-sale');
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving...';
            try {
                await updateProduct(card, {
                    id: id,
                    regular_price: regInput ? regInput.value : '',
                    sale_price: saleInput ? saleInput.value : ''
                });
                saveBtn.textContent = 'Saved ✓';
                setTimeout(() => { saveBtn.textContent = 'Save'; }, 1200);
            } catch (err) {
                saveBtn.textContent = 'Error';
                setTimeout(() => { saveBtn.textContent = 'Save'; }, 1500);
            } finally {
                saveBtn.disabled = false;
            }
        }
    });

    if (searchEl) {
        searchEl.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                currentQuery = searchEl.value.trim();
                fetchProducts(1, currentQuery);
            }, 250);
        });
    }

    if (prevBtn) {
        prevBtn.addEventListener('click', function () {
            if (currentPage > 1) fetchProducts(currentPage - 1, currentQuery);
        });
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', function () {
            if (currentPage < totalPages) fetchProducts(currentPage + 1, currentQuery);
        });
    }

    fetchProducts(1, '');
})();
