/**
 * Admin Non-GST Bill / Invoice Generator — Inline WYSIWYG Sheet (Zero Dependencies)
 * File: assets/js/admin-billing.js
 *
 * - Editable invoice sheet populated from store config (window.swacBilling).
 * - Always keeps 1 trailing empty row for autocomplete from swac-search-index.json.
 * - Saved repeat customers & bill drafts/history via nonce-protected admin AJAX.
 * - Native Print / Save as PDF (A4 Portrait).
 */
(function () {
    'use strict';

    const cfg = window.swacBilling;
    if (!cfg) return;

    const $ = (id) => document.getElementById(id);

    const el = {
        status: $('swac-bill-status'),
        no: $('swac-bill-no'),
        date: $('swac-bill-date'),
        custSelect: $('swac-bill-customer-select'),
        custDelete: $('swac-bill-delete-customer'),
        custId: $('swac-bill-customer-id'),
        custName: $('swac-bill-customer-name'),
        custPhone: $('swac-bill-customer-phone'),
        custPin: $('swac-bill-customer-pincode'),
        custAddr: $('swac-bill-customer-address'),
        custSave: $('swac-bill-save-customer'),
        custClear: $('swac-bill-new-customer'),
        billSelect: $('swac-bill-history-select'),
        billSaveDraft: $('swac-bill-save-draft'),
        billDelete: $('swac-bill-delete-bill'),
        billState: $('swac-bill-active-state'),
        tbody: $('swac-bill-items-body'),
        delivery: $('swac-bill-delivery'),
        autoDelivery: $('swac-bill-auto-delivery'),
        zoneHint: $('swac-bill-zone-hint'),
        note: $('swac-bill-note'),
        subtotal: $('swac-bill-subtotal'),
        savingsPill: $('swac-bill-savings-pill'),
        grand: $('swac-bill-grand'),
        printBtn: $('swac-bill-print-btn'),
        clearBtn: $('swac-bill-clear-btn'),
    };

    if (!el.tbody) return;

    const store = cfg.store || {};
    const sym = String(store.currencySymbol || '$');
    const locale = cfg.locale || undefined;
    const invoicePrefix = String(store.invoicePrefix || 'INV');

    // ── State ────────────────────────────────────────────────────────────────
    let customers = Array.isArray(cfg.customers) ? cfg.customers.slice() : [];
    let bills = Array.isArray(cfg.bills) ? cfg.bills.slice() : [];
    let currentBillId = 0;
    let currentBillStatus = '';
    let catalog = [];
    let rows = [];
    let nextRowId = 1;
    let statusTimer = null;
    let deliveryManual = false;
    let invoiceReserved = false;
    let nextPreviewInvoiceNo = String(cfg.nextInvoiceNo || '');

    const freePinsSet = new Set(((cfg.shipping && cfg.shipping.alwaysFreePins) || []).map(String));
    const sameDaySet = new Set(((cfg.shipping && cfg.shipping.sameDayPins) || []).map(String));
    const outskirtsSet = new Set(((cfg.shipping && cfg.shipping.outskirtsPins) || []).map(String));

    const acBox = document.createElement('div');
    acBox.className = 'swac-bill-ac';
    acBox.hidden = true;
    document.body.appendChild(acBox);

    let acRowId = null;
    let acInput = null;
    let acMatches = [];
    let acActiveIdx = -1;

    // ── Helpers ──────────────────────────────────────────────────────────────
    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function num(val, fallback = 0) {
        const n = parseFloat(val);
        return Number.isFinite(n) ? n : fallback;
    }

    function round2(n) {
        return Math.round((num(n) + Number.EPSILON) * 100) / 100;
    }

    function moneyPlain(n) {
        return round2(n).toLocaleString(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function money(n) {
        return sym + moneyPlain(n);
    }

    function moneyInt(n) {
        return sym + Math.round(num(n)).toLocaleString(locale, { maximumFractionDigits: 0 });
    }

    function formatBatchExp(item) {
        const parts = [];
        const batch = String((item && item.batch) || '').trim();
        const exp = String((item && item.exp) || '').trim();
        if (batch) parts.push(`Batch: ${batch}`);
        if (exp) parts.push(`Exp: ${exp}`);
        return parts.join(' • ');
    }

    function formatDisplayDate(iso) {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso || '';
        const [y, m, d] = iso.split('-');
        return `${d}-${m}-${y}`;
    }

    function formatStorePhones(primary, alt) {
        const parts = [String(primary || '').trim(), String(alt || '').trim()].filter(Boolean);
        return parts.join(' / ');
    }

    function setStatus(msg, isError = false) {
        if (!el.status) return;
        clearTimeout(statusTimer);
        el.status.textContent = msg;
        el.status.classList.toggle('is-error', isError);
        el.status.classList.add('is-visible');
        statusTimer = setTimeout(() => {
            el.status.classList.remove('is-visible');
        }, 3500);
    }

    function postAjax(action, fields) {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('nonce', cfg.nonce);
        Object.keys(fields || {}).forEach((k) => fd.append(k, fields[k]));
        return fetch(cfg.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: fd,
        }).then((r) => r.json());
    }

    // ── Calculations ─────────────────────────────────────────────────────────
    function computeDiscFromPrices(mrp, price) {
        if (mrp > 0 && price > 0 && price <= mrp) {
            return round2(((mrp - price) / mrp) * 100);
        }
        return 0;
    }

    function computePriceFromDisc(mrp, disc) {
        if (mrp <= 0) return 0;
        const clamped = Math.max(0, Math.min(100, disc));
        return round2(mrp * (1 - clamped / 100));
    }

    function isRowEmpty(r) {
        return String(r.name || '').trim() === '' && num(r.price, 0) === 0 && num(r.mrp, 0) === 0;
    }

    function ensureTrailingEmptyRow() {
        if (!rows.length || !isRowEmpty(rows[rows.length - 1])) {
            rows.push({
                id: nextRowId++,
                name: '',
                batch: '',
                exp: '',
                qty: 1,
                mrp: 0,
                disc: 0,
                price: 0,
            });
        }
    }

    function getBillSnapshot() {
        const validItems = rows
            .filter((r) => !isRowEmpty(r))
            .map((item) => {
                const qty = Math.max(0, num(item.qty, 0));
                const mrp = Math.max(0, num(item.mrp, 0));
                const price = Math.max(0, num(item.price, 0));
                const disc = mrp > 0 && price > 0 && price <= mrp
                    ? computeDiscFromPrices(mrp, price)
                    : (mrp > 0 && price === 0 ? Math.max(0, Math.min(100, num(item.disc, 0))) : 0);
                const lineMrp = round2(qty * (mrp > 0 ? mrp : price));
                const lineTotal = round2(qty * price);
                return {
                    name: String(item.name || '').trim(),
                    batch: String(item.batch || '').trim(),
                    exp: String(item.exp || '').trim(),
                    qty,
                    mrp,
                    price,
                    disc,
                    lineMrp,
                    lineTotal,
                };
            });

        const subtotal = round2(validItems.reduce((s, it) => s + it.lineTotal, 0));
        const totalMrp = round2(validItems.reduce((s, it) => s + it.lineMrp, 0));
        const savings = round2(Math.max(0, totalMrp - subtotal));
        const delivery = round2(Math.max(0, num(el.delivery.value, 0)));
        const grand = round2(subtotal + delivery);

        return {
            invoiceNo: el.no.value.trim() || 'DRAFT',
            date: formatDisplayDate(el.date.value),
            paper: 'A4',
            customer: {
                name: el.custName.value.trim(),
                phone: el.custPhone.value.trim(),
                pincode: String(el.custPin.value || '').trim(),
                address: el.custAddr.value.trim(),
            },
            note: el.note.value.trim(),
            items: validItems,
            subtotal,
            totalMrp,
            savings,
            delivery,
            grand,
            store,
        };
    }

    function calcDeliveryForPin(subtotal, pinRaw) {
        const pin = String(pinRaw || '').replace(/\s+/g, '').trim();
        const freeAt = num(cfg.shipping && cfg.shipping.freeAt, 0);
        const charge = num(cfg.shipping && cfg.shipping.charge, 0);

        if (!pin) {
            if (freeAt > 0 && charge > 0) {
                if (subtotal >= freeAt) {
                    return { apply: true, amount: 0, hint: `Free delivery (≥ ${sym}${freeAt})`, cls: 'is-free' };
                }
                return { apply: true, amount: charge, hint: `Free at ${sym}${freeAt}`, cls: '' };
            }
            return { apply: false, amount: null, hint: 'Enter delivery fee manually or set postal code', cls: '' };
        }
        if (freePinsSet.has(pin)) {
            return { apply: true, amount: 0, hint: `Postal ${pin}: Always Free`, cls: 'is-free' };
        }
        if (sameDaySet.has(pin)) {
            if (freeAt > 0 && subtotal >= freeAt) {
                return { apply: true, amount: 0, hint: `Local zone • Free (≥ ${sym}${freeAt})`, cls: 'is-free' };
            }
            return { apply: true, amount: charge, hint: freeAt > 0 ? `Local zone • Free at ${sym}${freeAt}` : `Local zone • Flat ${sym}${charge}`, cls: '' };
        }
        if (outskirtsSet.has(pin)) {
            return { apply: true, amount: charge, hint: `Extended zone • Flat ${sym}${charge}`, cls: '' };
        }
        if (!sameDaySet.size && !outskirtsSet.size && freeAt > 0) {
            return subtotal >= freeAt
                ? { apply: true, amount: 0, hint: `Free delivery (≥ ${sym}${freeAt})`, cls: 'is-free' }
                : { apply: true, amount: charge, hint: `Free at ${sym}${freeAt}`, cls: '' };
        }
        return { apply: false, amount: null, hint: 'Outside configured zones (manual fee)', cls: 'is-warn' };
    }

    function applyAutoDelivery(force = false) {
        const subtotal = round2(rows.filter((r) => !isRowEmpty(r)).reduce((s, r) => s + round2(Math.max(0, num(r.qty, 0)) * Math.max(0, num(r.price, 0))), 0));
        const res = calcDeliveryForPin(subtotal, el.custPin.value);
        if (el.zoneHint) {
            el.zoneHint.textContent = deliveryManual && !force ? 'Manual fee override' : res.hint;
            el.zoneHint.className = 'swac-zone-hint' + (deliveryManual && !force ? '' : (res.cls ? ' ' + res.cls : ''));
        }
        if ((force || !deliveryManual) && res.apply && res.amount !== null) {
            el.delivery.value = String(res.amount);
        }
    }

    function updateTotals() {
        applyAutoDelivery(false);
        const snap = getBillSnapshot();
        el.subtotal.textContent = money(snap.subtotal);
        el.grand.textContent = money(snap.grand);
        if (el.savingsPill) {
            if (snap.savings > 0) {
                el.savingsPill.textContent = `You saved ${money(snap.savings)} on MRP!`;
                el.savingsPill.hidden = false;
            } else {
                el.savingsPill.textContent = '';
                el.savingsPill.hidden = true;
            }
        }
    }

    // ── Customers ────────────────────────────────────────────────────────────
    function renderCustomerSelect(selectedId = '') {
        const opts = ['<option value="">Saved Customers (' + customers.length + ')</option>'];
        customers.forEach((c) => {
            const label = c.phone ? `${c.name} (${c.phone})` : c.name;
            const sel = c.id === selectedId ? ' selected' : '';
            opts.push(`<option value="${esc(c.id)}"${sel}>${esc(label)}</option>`);
        });
        el.custSelect.innerHTML = opts.join('');
        el.custDelete.disabled = !selectedId;
    }

    function fillCustomerForm(c) {
        el.custId.value = c ? c.id : '';
        el.custName.value = c ? c.name : '';
        el.custPhone.value = c ? c.phone : '';
        el.custPin.value = c ? String(c.pincode || '') : '';
        el.custAddr.value = c ? c.address : '';
        el.custDelete.disabled = !c;
        deliveryManual = false;
        applyAutoDelivery(true);
        updateTotals();
    }

    el.custSelect.addEventListener('change', () => {
        const id = el.custSelect.value;
        fillCustomerForm(customers.find((c) => c.id === id) || null);
    });

    el.custClear.addEventListener('click', () => {
        el.custSelect.value = '';
        fillCustomerForm(null);
        el.custName.focus();
    });

    el.custSave.addEventListener('click', async () => {
        const name = el.custName.value.trim();
        if (!name) {
            setStatus('Enter a customer name first.', true);
            el.custName.focus();
            return;
        }
        el.custSave.disabled = true;
        try {
            const res = await postAjax('swac_billing_save_customer', {
                id: el.custId.value,
                name,
                phone: el.custPhone.value.trim(),
                pincode: String(el.custPin.value || '').trim(),
                address: el.custAddr.value.trim(),
            });
            if (!res || !res.success) {
                setStatus((res && res.data && res.data.message) || 'Could not save customer.', true);
                return;
            }
            customers = res.data.customers || [];
            el.custId.value = res.data.customer.id;
            renderCustomerSelect(res.data.customer.id);
            setStatus(res.data.message || 'Customer saved.');
        } catch (err) {
            setStatus('Network error while saving customer.', true);
        } finally {
            el.custSave.disabled = false;
        }
    });

    el.custDelete.addEventListener('click', async () => {
        const id = el.custSelect.value || el.custId.value;
        if (!id) return;
        const found = customers.find((c) => c.id === id);
        if (!window.confirm(`Delete saved customer "${found ? found.name : ''}"?`)) return;

        el.custDelete.disabled = true;
        try {
            const res = await postAjax('swac_billing_delete_customer', { id });
            if (!res || !res.success) {
                setStatus((res && res.data && res.data.message) || 'Could not delete customer.', true);
                return;
            }
            customers = res.data.customers || [];
            renderCustomerSelect('');
            fillCustomerForm(null);
            setStatus(res.data.message || 'Customer deleted.');
        } catch (err) {
            setStatus('Network error while deleting customer.', true);
        }
    });

    // ── Saved Bills & Sequential Invoice Numbering (swac_bill) ───────────────
    function renderBillSelect(selectedId = 0) {
        if (!el.billSelect) return;
        const opts = ['<option value="">Recent Bills (' + bills.length + ')</option>'];
        bills.forEach((b) => {
            const sel = Number(b.id) === Number(selectedId) ? ' selected' : '';
            opts.push(`<option value="${esc(b.id)}"${sel}>${esc(b.title)}</option>`);
        });
        el.billSelect.innerHTML = opts.join('');
        if (el.billDelete) {
            el.billDelete.disabled = !selectedId;
        }
    }

    function updateBillStateLabel() {
        if (!el.billState) return;
        if (!currentBillId) {
            el.billState.textContent = '';
            el.billState.hidden = true;
            return;
        }
        el.billState.textContent = currentBillStatus === 'draft'
            ? `Draft #${currentBillId}`
            : `Issued #${currentBillId}`;
        el.billState.hidden = false;
    }

    function buildSavePayload() {
        const snap = getBillSnapshot();
        return {
            invoiceNo: snap.invoiceNo,
            date: el.date.value || cfg.today || '',
            paper: snap.paper,
            note: snap.note,
            delivery: snap.delivery,
            customer: {
                id: el.custId.value || '',
                name: snap.customer.name,
                phone: snap.customer.phone,
                pincode: snap.customer.pincode,
                address: snap.customer.address,
            },
            items: snap.items.map((it) => ({
                name: it.name,
                batch: it.batch,
                exp: it.exp,
                qty: it.qty,
                mrp: it.mrp,
                disc: it.disc,
                price: it.price,
            })),
        };
    }

    async function persistBill(status = 'draft', silent = false) {
        const payload = buildSavePayload();
        if (!payload.items.length) {
            if (!silent) setStatus('Add at least one item before saving.', true);
            return;
        }
        try {
            const res = await postAjax('swac_billing_save_bill', {
                id: currentBillId || 0,
                status,
                payload: JSON.stringify(payload),
            });
            if (!res || !res.success) {
                if (!silent) setStatus((res && res.data && res.data.message) || 'Could not save bill.', true);
                return;
            }
            currentBillId = Number(res.data.id) || 0;
            currentBillStatus = res.data.status || status;
            bills = res.data.bills || bills;
            renderBillSelect(currentBillId);
            updateBillStateLabel();
            if (!silent) setStatus(res.data.message || 'Bill saved.');
        } catch (err) {
            if (!silent) setStatus('Network error while saving bill.', true);
        }
    }

    if (el.billSaveDraft) {
        el.billSaveDraft.addEventListener('click', async () => {
            el.billSaveDraft.disabled = true;
            await persistBill('draft', false);
            el.billSaveDraft.disabled = false;
        });
    }

    if (el.billSelect) {
        el.billSelect.addEventListener('change', async () => {
            const id = parseInt(el.billSelect.value, 10) || 0;
            if (!id) {
                currentBillId = 0;
                currentBillStatus = '';
                invoiceReserved = false;
                if (el.billDelete) el.billDelete.disabled = true;
                updateBillStateLabel();
                return;
            }
            try {
                const res = await postAjax('swac_billing_get_bill', { id });
                if (!res || !res.success || !res.data || !res.data.payload) {
                    setStatus((res && res.data && res.data.message) || 'Could not load bill.', true);
                    return;
                }
                const p = res.data.payload;
                currentBillId = Number(res.data.id) || id;
                currentBillStatus = res.data.status || 'draft';
                invoiceReserved = currentBillStatus === 'publish';

                el.no.value = p.invoiceNo || el.no.value;
                el.date.value = p.dateIso || cfg.today || '';
                el.note.value = p.note || '';
                el.delivery.value = String(num(p.delivery, 0));
                deliveryManual = true;

                const c = p.customer || {};
                el.custId.value = c.id || '';
                el.custName.value = c.name || '';
                el.custPhone.value = c.phone || '';
                el.custPin.value = String(c.pincode || '');
                el.custAddr.value = c.address || '';
                el.custSelect.value = customers.some((x) => x.id === c.id) ? c.id : '';
                el.custDelete.disabled = !el.custSelect.value;

                rows = (Array.isArray(p.items) ? p.items : []).map((it) => ({
                    id: nextRowId++,
                    name: String(it.name || ''),
                    batch: String(it.batch || ''),
                    exp: String(it.exp || ''),
                    qty: num(it.qty, 1),
                    mrp: num(it.mrp, 0),
                    disc: num(it.disc, 0),
                    price: num(it.price, 0),
                }));

                hideAc();
                renderRows();
                updateTotals();
                if (el.billDelete) el.billDelete.disabled = false;
                updateBillStateLabel();
                setStatus(currentBillStatus === 'draft' ? 'Draft loaded.' : 'Past bill loaded.');
            } catch (err) {
                setStatus('Network error while loading bill.', true);
            }
        });
    }

    if (el.billDelete) {
        el.billDelete.addEventListener('click', async () => {
            if (!currentBillId) return;
            if (!window.confirm('Delete this saved bill permanently?')) return;
            el.billDelete.disabled = true;
            try {
                const res = await postAjax('swac_billing_delete_bill', { id: currentBillId });
                if (!res || !res.success) {
                    setStatus((res && res.data && res.data.message) || 'Could not delete bill.', true);
                    el.billDelete.disabled = false;
                    return;
                }
                bills = res.data.bills || [];
                currentBillId = 0;
                currentBillStatus = '';
                renderBillSelect(0);
                updateBillStateLabel();
                setStatus(res.data.message || 'Bill deleted.');
            } catch (err) {
                setStatus('Network error while deleting bill.', true);
                el.billDelete.disabled = false;
            }
        });
    }

    async function reserveInvoiceNoOnce() {
        if (invoiceReserved) return;
        invoiceReserved = true;
        try {
            const res = await postAjax('swac_billing_next_invoice_no', {});
            if (res && res.success && res.data && res.data.invoiceNo) {
                el.no.value = res.data.invoiceNo;
                const re = new RegExp('^(' + escapeRegExp(invoicePrefix) + '-\\d{4}-)(\\d+)$');
                const m = String(res.data.invoiceNo).match(re);
                if (m) {
                    nextPreviewInvoiceNo = m[1] + String(parseInt(m[2], 10) + 1).padStart(4, '0');
                }
            }
        } catch (err) {
            // Keep displayed invoice number if offline
        }
    }

    // ── Inventory Search (Static JSON) ───────────────────────────────────────
    async function loadCatalog() {
        if (!cfg.searchIndexUrl) return;
        try {
            const res = await fetch(cfg.searchIndexUrl, { cache: 'force-cache' });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            catalog = Array.isArray(data) ? data : [];
        } catch (err) {
            setStatus('Could not load inventory — manual entry still works.', true);
        }
    }

    function hideAc() {
        acBox.hidden = true;
        acBox.innerHTML = '';
        acRowId = null;
        acInput = null;
        acMatches = [];
        acActiveIdx = -1;
    }

    function positionAc(input) {
        const rect = input.getBoundingClientRect();
        acBox.style.left = Math.round(rect.left + window.scrollX) + 'px';
        acBox.style.top = Math.round(rect.bottom + window.scrollY + 2) + 'px';
        acBox.style.width = Math.max(300, Math.round(rect.width)) + 'px';
    }

    function escapeRegExp(s) {
        return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function scoreCatalogItem(item, q, tokens, tokenStarts) {
        const title = String(item.t || '').toLowerCase();
        const brand = String(item.b || '').toLowerCase();
        const salt = String(item.s || '').toLowerCase();
        const hay = title + ' ' + brand + ' ' + salt;

        for (let i = 0; i < tokens.length; i++) {
            if (!hay.includes(tokens[i])) return -1;
        }

        let score = 0;
        if (title === q) {
            score += 1000;
        } else if (title.startsWith(q)) {
            score += 650;
        } else if (title.includes(q)) {
            score += 320;
        }

        for (let i = 0; i < tokens.length; i++) {
            const tok = tokens[i];
            if (tokenStarts[i].test(title)) {
                score += 140;
            } else if (title.includes(tok)) {
                score += 65;
            } else if (brand.includes(tok) || salt.includes(tok)) {
                score += 25;
            }
        }

        const firstPos = title.indexOf(tokens[0]);
        if (firstPos >= 0) score += Math.max(0, 60 - firstPos * 2);
        score -= title.length * 0.25;
        return score;
    }

    function showAc(rowId, input) {
        const q = input.value.trim().toLowerCase();
        if (q.length < 2 || !catalog.length) {
            hideAc();
            return;
        }

        const tokens = q.split(/\s+/).filter(Boolean);
        const tokenStarts = tokens.map((t) => new RegExp('(^|[\\s\\-/(+])' + escapeRegExp(t)));
        const scored = [];

        for (let i = 0; i < catalog.length; i++) {
            const item = catalog[i];
            const score = scoreCatalogItem(item, q, tokens, tokenStarts);
            if (score > -1) {
                scored.push({ item, score });
            }
        }

        if (!scored.length) {
            hideAc();
            return;
        }

        scored.sort((a, b) => b.score - a.score);
        const matches = scored.slice(0, 12).map((s) => s.item);

        acRowId = rowId;
        acInput = input;
        acMatches = matches;
        acActiveIdx = 0;

        acBox.innerHTML = matches.map((m, idx) => {
            const mrp = num(m.m, 0);
            const price = num(m.p, 0);
            const hint = (mrp > 0 || price > 0)
                ? `<span class="swac-ac-price">${mrp > 0 ? 'MRP ' + esc(money(mrp)) + ' · ' : ''}${price > 0 ? esc(money(price)) : ''}</span>`
                : '';
            return `<button type="button" class="swac-ac-item${idx === 0 ? ' is-active' : ''}" data-idx="${idx}">
                <span class="swac-ac-title">${esc(m.t)}</span>${hint}
            </button>`;
        }).join('');

        positionAc(input);
        acBox.hidden = false;
    }

    function applyCatalogPick(rowId, m) {
        const row = rows.find((r) => r.id === rowId);
        if (!row) return;
        const mrp = num(m.m, 0) || num(m.p, 0);
        const price = num(m.p, 0) || mrp;
        row.name = String(m.t || '');
        row.qty = row.qty > 0 ? row.qty : 1;
        row.mrp = mrp;
        row.price = price;
        row.disc = computeDiscFromPrices(mrp, price);

        hideAc();
        ensureTrailingEmptyRow();
        renderRows();
        updateTotals();

        const lastRow = rows[rows.length - 1];
        const nextInput = el.tbody.querySelector(`tr[data-id="${lastRow.id}"] input[data-field="name"]`);
        if (nextInput) nextInput.focus();
    }

    acBox.addEventListener('mousedown', (e) => {
        const btn = e.target.closest('.swac-ac-item');
        if (!btn) return;
        e.preventDefault();
        const idx = parseInt(btn.getAttribute('data-idx'), 10);
        if (Number.isInteger(idx) && acMatches[idx] && acRowId !== null) {
            applyCatalogPick(acRowId, acMatches[idx]);
        }
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.swac-bill-ac') && !e.target.matches('input[data-field="name"]')) {
            hideAc();
        }
    });

    window.addEventListener('resize', () => {
        if (!acBox.hidden && acInput) positionAc(acInput);
    });

    // ── Inline Editable Invoice Rows ─────────────────────────────────────────
    function renderRows() {
        ensureTrailingEmptyRow();
        const lastIdx = rows.length - 1;

        el.tbody.innerHTML = rows.map((r, idx) => {
            const isBlank = isRowEmpty(r) && idx === lastIdx;
            const total = round2(Math.max(0, num(r.qty, 0)) * Math.max(0, num(r.price, 0)));
            const placeholder = isBlank ? 'Search & add item...' : 'Item name';
            return `<tr data-id="${r.id}" class="${isBlank ? 'is-new-row' : ''}">
                <td class="col-idx">${isBlank ? '+' : idx + 1}</td>
                <td class="col-name">
                    <input type="text" class="swac-cell-input" data-field="name" value="${esc(r.name)}" placeholder="${placeholder}" autocomplete="off">
                    <div class="swac-item-meta-inputs">
                        <input type="text" class="swac-cell-sub" data-field="batch" value="${esc(r.batch || '')}" placeholder="Batch" autocomplete="off">
                        <input type="text" class="swac-cell-sub swac-sub-exp" data-field="exp" value="${esc(r.exp || '')}" placeholder="Exp (MM/YY)" maxlength="7" autocomplete="off">
                    </div>
                </td>
                <td class="col-qty"><input type="number" class="swac-cell-input is-right" data-field="qty" min="0" step="1" value="${isBlank ? '' : esc(r.qty)}" placeholder="1"></td>
                <td class="col-num"><input type="number" class="swac-cell-input is-right" data-field="mrp" min="0" step="0.01" value="${r.mrp ? esc(r.mrp) : ''}" placeholder="0"></td>
                <td class="col-disc"><input type="number" class="swac-cell-input is-right" data-field="disc" min="0" max="100" step="0.1" value="${r.disc ? esc(r.disc) : ''}" placeholder="0"></td>
                <td class="col-num"><input type="number" class="swac-cell-input is-right" data-field="price" min="0" step="0.01" value="${r.price ? esc(r.price) : ''}" placeholder="0"></td>
                <td class="col-amt swac-row-amt">${isBlank ? '—' : esc(moneyPlain(total))}</td>
                <td class="col-act">${isBlank ? '' : `<button type="button" class="swac-row-del" data-remove="${r.id}" title="Remove row">&times;</button>`}</td>
            </tr>`;
        }).join('');
    }

    el.tbody.addEventListener('input', (e) => {
        const input = e.target;
        const tr = input.closest('tr[data-id]');
        if (!tr) return;
        const id = parseInt(tr.getAttribute('data-id'), 10);
        const row = rows.find((r) => r.id === id);
        if (!row) return;

        const field = input.getAttribute('data-field');
        if (field === 'name') {
            row.name = input.value;
            showAc(id, input);
        } else if (field === 'batch') {
            row.batch = input.value;
        } else if (field === 'exp') {
            row.exp = input.value;
        } else if (field === 'qty') {
            row.qty = Math.max(0, num(input.value, 0));
        } else if (field === 'mrp') {
            row.mrp = Math.max(0, num(input.value, 0));
            if (row.mrp > 0) {
                if (row.price > 0 && row.price <= row.mrp) {
                    row.disc = computeDiscFromPrices(row.mrp, row.price);
                } else if (row.price > row.mrp) {
                    row.disc = 0;
                } else if (row.price === 0 && row.disc > 0) {
                    row.price = computePriceFromDisc(row.mrp, row.disc);
                    const pIn = tr.querySelector('input[data-field="price"]');
                    if (pIn) pIn.value = row.price ? String(row.price) : '';
                }
                const dIn = tr.querySelector('input[data-field="disc"]');
                if (dIn) dIn.value = row.disc ? String(row.disc) : '';
            }
        } else if (field === 'disc') {
            row.disc = Math.max(0, Math.min(100, num(input.value, 0)));
            if (row.mrp > 0) {
                row.price = computePriceFromDisc(row.mrp, row.disc);
                const pIn = tr.querySelector('input[data-field="price"]');
                if (pIn) pIn.value = row.price ? String(row.price) : '';
            }
        } else if (field === 'price') {
            row.price = Math.max(0, num(input.value, 0));
            if (row.mrp > 0) {
                row.disc = row.price > 0 && row.price <= row.mrp ? computeDiscFromPrices(row.mrp, row.price) : 0;
                const dIn = tr.querySelector('input[data-field="disc"]');
                if (dIn) dIn.value = row.disc ? String(row.disc) : '';
            }
        }

        if (!isRowEmpty(row) && tr.classList.contains('is-new-row')) {
            tr.classList.remove('is-new-row');
            if (!row.qty) row.qty = 1;
            const nextId = nextRowId++;
            rows.push({ id: nextId, name: '', batch: '', exp: '', qty: 1, mrp: 0, disc: 0, price: 0 });
            const newTr = document.createElement('tr');
            newTr.setAttribute('data-id', String(nextId));
            newTr.className = 'is-new-row';
            newTr.innerHTML = `<td class="col-idx">+</td>
                <td class="col-name">
                    <input type="text" class="swac-cell-input" data-field="name" value="" placeholder="Search & add item..." autocomplete="off">
                    <div class="swac-item-meta-inputs">
                        <input type="text" class="swac-cell-sub" data-field="batch" value="" placeholder="Batch" autocomplete="off">
                        <input type="text" class="swac-cell-sub swac-sub-exp" data-field="exp" value="" placeholder="Exp (MM/YY)" maxlength="7" autocomplete="off">
                    </div>
                </td>
                <td class="col-qty"><input type="number" class="swac-cell-input is-right" data-field="qty" min="0" step="1" value="" placeholder="1"></td>
                <td class="col-num"><input type="number" class="swac-cell-input is-right" data-field="mrp" min="0" step="0.01" value="" placeholder="0"></td>
                <td class="col-disc"><input type="number" class="swac-cell-input is-right" data-field="disc" min="0" max="100" step="0.1" value="" placeholder="0"></td>
                <td class="col-num"><input type="number" class="swac-cell-input is-right" data-field="price" min="0" step="0.01" value="" placeholder="0"></td>
                <td class="col-amt swac-row-amt">—</td>
                <td class="col-act"></td>`;
            el.tbody.appendChild(newTr);
            const idxCell = tr.querySelector('.col-idx');
            if (idxCell) idxCell.textContent = String(rows.length - 1);
            const actCell = tr.querySelector('.col-act');
            if (actCell) actCell.innerHTML = `<button type="button" class="swac-row-del" data-remove="${row.id}" title="Remove row">&times;</button>`;
        }

        const amtCell = tr.querySelector('.swac-row-amt');
        if (amtCell) {
            amtCell.textContent = isRowEmpty(row)
                ? '—'
                : moneyPlain(Math.max(0, num(row.qty, 0)) * Math.max(0, num(row.price, 0)));
        }
        updateTotals();
    });

    el.tbody.addEventListener('keydown', (e) => {
        const input = e.target;
        if (!input.matches('input[data-field="name"]')) return;
        const tr = input.closest('tr[data-id]');
        if (!tr) return;
        const id = parseInt(tr.getAttribute('data-id'), 10);

        if (!acBox.hidden && acRowId === id && acMatches.length) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                acActiveIdx = (acActiveIdx + 1) % acMatches.length;
                acBox.querySelectorAll('.swac-ac-item').forEach((b, i) => b.classList.toggle('is-active', i === acActiveIdx));
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                acActiveIdx = (acActiveIdx - 1 + acMatches.length) % acMatches.length;
                acBox.querySelectorAll('.swac-ac-item').forEach((b, i) => b.classList.toggle('is-active', i === acActiveIdx));
            } else if (e.key === 'Enter') {
                e.preventDefault();
                applyCatalogPick(id, acMatches[acActiveIdx]);
            } else if (e.key === 'Escape') {
                hideAc();
            }
        }
    });

    el.tbody.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-remove]');
        if (!btn) return;
        const id = parseInt(btn.getAttribute('data-remove'), 10);
        rows = rows.filter((r) => r.id !== id);
        hideAc();
        renderRows();
        updateTotals();
    });

    // ── Delivery Fee Controls ────────────────────────────────────────────────
    el.custPin.addEventListener('input', () => {
        deliveryManual = false;
        applyAutoDelivery(true);
        updateTotals();
    });

    el.autoDelivery.addEventListener('click', () => {
        deliveryManual = false;
        applyAutoDelivery(true);
        updateTotals();
        if (el.zoneHint && el.zoneHint.textContent) {
            setStatus(el.zoneHint.textContent);
        }
    });

    el.delivery.addEventListener('input', () => {
        deliveryManual = true;
        updateTotals();
    });

    el.clearBtn.addEventListener('click', () => {
        const hasItems = rows.some((r) => !isRowEmpty(r));
        if (hasItems && !window.confirm('Clear all items from this bill?')) return;
        rows = [];
        el.delivery.value = '0';
        el.note.value = '';
        currentBillId = 0;
        currentBillStatus = '';
        if (nextPreviewInvoiceNo) el.no.value = nextPreviewInvoiceNo;
        renderBillSelect(0);
        updateBillStateLabel();
        deliveryManual = false;
        invoiceReserved = false;
        hideAc();
        renderRows();
        updateTotals();
    });

    // ── Print / Save as PDF ──────────────────────────────────────────────────
    function buildPrintMarkup(snap) {
        const s = snap.store || {};
        const licenses = Array.isArray(s.licenses) ? s.licenses.filter(Boolean) : [];
        const phones = formatStorePhones(s.phone, s.altPhone);

        const custLines = [];
        if (snap.customer.name) custLines.push(`<strong>${esc(snap.customer.name)}</strong>`);
        if (snap.customer.phone) custLines.push(`Ph: ${esc(snap.customer.phone)}`);
        if (snap.customer.address) custLines.push(esc(snap.customer.address).replace(/\n/g, '<br>'));
        if (snap.customer.pincode) custLines.push(`PIN: ${esc(snap.customer.pincode)}`);

        const rowsHtml = snap.items.map((it, idx) => {
            const metaLine = formatBatchExp(it);
            return `<tr>
            <td class="c-idx">${idx + 1}</td>
            <td class="c-item">${esc(it.name || '—')}${metaLine ? `<div class="inv-item-meta">${esc(metaLine)}</div>` : ''}</td>
            <td class="c-num">${esc(it.qty)}</td>
            <td class="c-num">${it.mrp > 0 ? esc(moneyPlain(it.mrp)) : '—'}</td>
            <td class="c-num">${it.disc > 0 ? esc(it.disc.toFixed(1).replace(/\.0$/, '') + '%') : '—'}</td>
            <td class="c-num">${esc(moneyPlain(it.price))}</td>
            <td class="c-num c-bold">${esc(moneyPlain(it.lineTotal))}</td>
        </tr>`;
        }).join('');

        return `<div class="inv-doc">
            <div class="inv-top">
                <div>
                    <div class="inv-brand-head">
                        ${s.logoUrl
                            ? `<img src="${esc(s.logoUrl)}" alt="${esc(s.name || 'Store')}" class="inv-logo" onerror="this.style.display='none';this.nextElementSibling.style.display='block';"><div class="inv-store-name" style="display:none;">${esc(s.name || 'Store')}</div>`
                            : `<div class="inv-store-name">${esc(s.name || 'Store')}</div>`}
                    </div>
                    ${s.entity ? `<div class="inv-store-meta">${esc(s.entity)}</div>` : ''}
                    ${s.address ? `<div class="inv-store-meta">${esc(s.address)}</div>` : ''}
                    ${phones ? `<div class="inv-store-meta">Phone / WhatsApp: ${esc(phones)}</div>` : ''}
                    ${licenses.length ? `<div class="inv-store-lic">${licenses.map(esc).join(' &nbsp;|&nbsp; ')}</div>` : ''}
                </div>
                <div class="inv-meta">
                    <div class="inv-title">INVOICE</div>
                    <div class="inv-subtitle">Non-GST Bill of Supply</div>
                    <div class="inv-kv">No: <strong>${esc(snap.invoiceNo)}</strong></div>
                    <div class="inv-kv">Date: <strong>${esc(snap.date)}</strong></div>
                </div>
            </div>
            <div class="inv-billto">
                <div class="inv-sec-label">BILL TO</div>
                <div>${custLines.length ? custLines.join('<br>') : '<span class="inv-muted">Walk-in Customer</span>'}</div>
            </div>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th class="c-idx">#</th>
                        <th class="c-item">Item</th>
                        <th class="c-num">Qty</th>
                        <th class="c-num">MRP</th>
                        <th class="c-num">Disc</th>
                        <th class="c-num">Rate</th>
                        <th class="c-num">Amount</th>
                    </tr>
                </thead>
                <tbody>${rowsHtml}</tbody>
            </table>
            <div class="inv-bottom">
                <div class="inv-note-box">
                    ${snap.note ? `<div class="inv-sec-label">NOTE</div><div>${esc(snap.note)}</div>` : ''}
                    ${snap.savings > 0 ? `<div class="inv-savings-pill">You saved ${esc(money(snap.savings))} on MRP!</div>` : ''}
                </div>
                <div class="inv-totals">
                    <div class="inv-t-row"><span>Subtotal</span><span>${esc(money(snap.subtotal))}</span></div>
                    <div class="inv-t-row"><span>Delivery</span><span>${snap.delivery > 0 ? esc(money(snap.delivery)) : 'FREE'}</span></div>
                    <div class="inv-t-row is-grand"><span>Grand Total</span><span>${esc(money(snap.grand))}</span></div>
                </div>
            </div>
            <div class="inv-footer">Thank you for ordering with ${esc(s.name || 'Store')}! &bull; Computer-generated invoice.</div>
        </div>`;
    }

    function openPrintWindow(preopenedWin = null) {
        const snap = getBillSnapshot();
        if (!snap.items.length) {
            if (preopenedWin && !preopenedWin.closed) preopenedWin.close();
            setStatus('Add at least one item before printing.', true);
            return;
        }
        const win = preopenedWin || window.open('', '_blank', 'width=900,height=700');
        if (!win) {
            setStatus('Popup blocked. Please allow popups for this site.', true);
            return;
        }
        const docTitle = `Invoice_${snap.invoiceNo}_${snap.customer.name || 'Customer'}`.replace(/[^a-zA-Z0-9_-]+/g, '_');
        win.document.open();
        win.document.write(`<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>${esc(docTitle)}</title><style>
@page { size: A4 portrait; margin: 10mm; }
* { box-sizing: border-box; }
body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #0f172a; background: #fff; font-size: 11px; line-height: 1.4; }
.print-bar { background: #0f172a; color: #fff; padding: 10px 16px; display: flex; justify-content: space-between; align-items: center; }
.print-bar button { background: #10b981; color: #fff; border: 0; padding: 7px 14px; border-radius: 5px; font-weight: 600; cursor: pointer; }
.inv-doc { max-width: 190mm; margin: 14px auto; padding: 16px; border: 1px solid #cbd5e1; border-radius: 6px; }
.inv-top { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 10px; }
.inv-brand-head { display: flex; align-items: center; margin-bottom: 4px; }
.inv-logo { height: 28px; width: auto; object-fit: contain; display: block; }
.inv-store-name { font-size: 18px; font-weight: 800; color: #064e3b; line-height: 1; }
.inv-store-meta { font-size: 10px; color: #334155; }
.inv-store-lic { font-size: 9.5px; font-weight: 600; color: #475569; margin-top: 3px; }
.inv-meta { text-align: right; min-width: 120px; }
.inv-title { font-size: 16px; font-weight: 800; letter-spacing: 0.08em; }
.inv-subtitle { font-size: 9px; text-transform: uppercase; color: #64748b; margin-bottom: 4px; }
.inv-kv { font-size: 10.5px; }
.inv-billto { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 5px; padding: 8px 10px; margin-bottom: 10px; }
.inv-sec-label { font-size: 9px; font-weight: 700; letter-spacing: 0.06em; color: #64748b; margin-bottom: 2px; }
.inv-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
.inv-table th { background: #f1f5f9; border-top: 1px solid #cbd5e1; border-bottom: 1px solid #cbd5e1; padding: 6px 5px; font-size: 9.5px; text-transform: uppercase; color: #334155; }
.inv-table td { border-bottom: 1px solid #e2e8f0; padding: 6px 5px; font-size: 10.5px; vertical-align: top; }
.c-idx { width: 22px; text-align: center; } .c-item { text-align: left; } .c-num { text-align: right; white-space: nowrap; } .c-bold { font-weight: 700; }
.inv-item-meta { font-size: 9px; color: #64748b; margin-top: 2px; line-height: 1.3; }
.inv-bottom { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; margin-bottom: 12px; }
.inv-note-box { flex: 1; font-size: 10px; color: #334155; }
.inv-savings-pill { display: inline-block; margin-top: 6px; padding: 3px 8px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; border-radius: 4px; font-weight: 700; font-size: 10px; }
.inv-totals { min-width: 190px; }
.inv-t-row { display: flex; justify-content: space-between; padding: 3px 0; font-size: 11px; }
.inv-t-row.is-grand { border-top: 2px solid #0f172a; margin-top: 4px; padding-top: 6px; font-size: 14px; font-weight: 800; color: #064e3b; }
.inv-footer { border-top: 1px dashed #cbd5e1; padding-top: 8px; text-align: center; font-size: 9.5px; color: #64748b; }
.inv-muted { color: #94a3b8; }
@media print { .print-bar { display: none; } .inv-doc { margin: 0; border: 0; padding: 0; max-width: 100%; } }
</style></head><body>
<div class="print-bar"><span>${esc(snap.invoiceNo)} &bull; A4 Portrait</span><button type="button" onclick="window.print()">Print / Save PDF</button></div>
${buildPrintMarkup(snap)}
<script>window.addEventListener('load', function(){ setTimeout(function(){ window.print(); }, 200); });<\/script>
</body></html>`);
        win.document.close();
    }

    el.printBtn.addEventListener('click', async () => {
        const snap = getBillSnapshot();
        if (!snap.items.length) {
            setStatus('Add at least one item before printing.', true);
            return;
        }
        const win = window.open('', '_blank', 'width=900,height=700');
        if (!win) {
            setStatus('Popup blocked. Please allow popups for this site.', true);
            return;
        }
        el.printBtn.disabled = true;
        try {
            await reserveInvoiceNoOnce();
            await persistBill('publish', true);
            openPrintWindow(win);
        } finally {
            el.printBtn.disabled = false;
        }
    });

    // ── Boot ─────────────────────────────────────────────────────────────────
    renderCustomerSelect('');
    renderBillSelect(0);
    updateBillStateLabel();
    renderRows();
    updateTotals();
    loadCatalog();
})();
