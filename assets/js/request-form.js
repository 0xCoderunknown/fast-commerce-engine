/**
 * Client-Side Unlisted Item Request Form (0-Dependency Vanilla JS)
 */
(function () {
    'use strict';

    function initRequestForm() {
        const form = document.getElementById('swac-rf-form');
        if (!form) return;

        const nameEl = document.getElementById('swac-rf-name');
        const phoneEl = document.getElementById('swac-rf-phone');
        const pinEl = document.getElementById('swac-rf-pincode');
        const itemsEl = document.getElementById('swac-rf-items');
        const notesEl = document.getElementById('swac-rf-notes');
        const successEl = document.getElementById('swac-rf-success');

        const phoneErr = document.getElementById('swac-rf-phone-err');
        const pinErr = document.getElementById('swac-rf-pincode-err');
        const itemsErr = document.getElementById('swac-rf-items-err');

        function clearErr(input, errEl) {
            if (input) input.classList.remove('swac-rf-input-err');
            if (errEl) errEl.textContent = '';
        }

        function setErr(input, errEl, msg) {
            if (input) input.classList.add('swac-rf-input-err');
            if (errEl) errEl.textContent = msg;
        }

        function validate() {
            let valid = true;
            clearErr(phoneEl, phoneErr);
            clearErr(pinEl, pinErr);
            clearErr(itemsEl, itemsErr);

            const phoneDigits = (phoneEl ? phoneEl.value : '').replace(/\D/g, '');
            if (phoneDigits.length < 7) {
                setErr(phoneEl, phoneErr, 'Please enter a valid phone number.');
                valid = false;
            }

            const pinVal = (pinEl ? pinEl.value : '').trim();
            if (pinVal.length < 4) {
                setErr(pinEl, pinErr, 'Please enter a valid delivery postal code.');
                valid = false;
            } else if (window.swacDelivery && typeof window.swacDelivery.evaluateDeliveryZone === 'function' && window.swacZones) {
                const zoneRes = window.swacDelivery.evaluateDeliveryZone(pinVal, window.swacZones);
                if (zoneRes && !zoneRes.allowOrder) {
                    setErr(pinEl, pinErr, zoneRes.message || 'Delivery is not available at this postal code.');
                    valid = false;
                }
            }

            if (!itemsEl || !itemsEl.value.trim()) {
                setErr(itemsEl, itemsErr, 'Please enter at least one item name.');
                valid = false;
            }

            return valid;
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!validate()) {
                const firstErr = form.querySelector('.swac-rf-input-err');
                if (firstErr) firstErr.focus();
                return;
            }

            const commerce = window.swacCommerce || {};
            const baseUrl = form.dataset.waBaseUrl || commerce.baseUrl || '';
            const storeName = form.dataset.waName || commerce.name || 'Store';
            const cityName = form.dataset.cityName || commerce.cityName || '';

            if (!baseUrl) {
                setErr(itemsEl, itemsErr, 'WhatsApp phone number is not configured yet.');
                return;
            }

            const cleanSingleLine = (val) => String(val || '').replace(/[\r\n]+/g, ' ').trim();
            const name = cleanSingleLine(nameEl && nameEl.value) || 'Not provided';
            const phone = cleanSingleLine(phoneEl && phoneEl.value);
            const pin = cleanSingleLine(pinEl && pinEl.value);
            const items = cleanSingleLine(itemsEl && itemsEl.value);
            const notes = cleanSingleLine(notesEl && notesEl.value);

            const lines = [
                'Hello ' + storeName + ', I would like to request an unlisted item:',
                '',
                'Postal Code: ' + pin + (cityName ? ' (' + cityName + ')' : ''),
                'Name: ' + name,
                'Phone: ' + phone,
                'Items Needed: ' + items
            ];
            if (notes) {
                lines.push('Notes: ' + notes);
            }
            lines.push('', 'Please let me know availability and pricing.');

            const sep = baseUrl.includes('?') ? '&' : '?';
            const waUrl = baseUrl + sep + 'text=' + encodeURIComponent(lines.join('\n'));

            const win = window.open(waUrl, '_blank', 'noopener,noreferrer');
            if (!win || win.closed || typeof win.closed === 'undefined') {
                window.location.href = waUrl;
            }

            if (successEl) {
                successEl.hidden = false;
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initRequestForm);
    } else {
        initRequestForm();
    }
})();
