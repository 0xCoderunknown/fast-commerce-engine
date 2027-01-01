/**
 * 💬 CLIENT MODULE: WHATSAPP ORDER SERIALIZER
 *
 * Compiles in-memory cart items and customer delivery details into an itemized,
 * structured, URL-safe plain-text WhatsApp order message.
 *
 * @package StatelessWaCommerce
 */
(function () {
    'use strict';

    /**
     * Strips CR/LF from customer fields to prevent message splitting or header injection.
     *
     * @param {string|null} val
     * @returns {string}
     */
    function sanitizeField(val) {
        return (val || '').replace(/[\r\n]+/g, ' ').trim();
    }

    /**
     * Resolves the proper query parameter delimiter ('?' vs '&') for WhatsApp URLs.
     *
     * @param {string} baseUrl
     * @returns {string}
     */
    function resolveDelimiter(baseUrl) {
        return (baseUrl && baseUrl.includes('?')) ? '&' : '?';
    }

    /**
     * Builds a canonical WhatsApp direct launch URL.
     *
     * @param {string} baseUrl Configured base wa.me / api.whatsapp.com URL.
     * @param {string} message Plain-text order message.
     * @returns {string}
     */
    function buildWhatsAppOrderUrl(baseUrl, message) {
        if (!baseUrl) return '';
        const delim = resolveDelimiter(baseUrl);
        return `${baseUrl}${delim}text=${encodeURIComponent(message)}`;
    }

    /**
     * Compiles an itemized WhatsApp order message.
     *
     * @param {Array} cart Cart items array.
     * @param {Object} details Customer delivery details.
     * @param {Object} [deps] Runtime dependency overrides (config, totals, formatters).
     * @returns {string}
     */
    function buildOrderMessage(cart, details, deps) {
        deps = deps || {};
        const cfg = deps.config || (typeof window !== 'undefined' ? (window.swacCommerce || window.swacConfig || {}) : {});
        const storeName = cfg.name || cfg.store_name || 'Store';
        const cityName = cfg.cityName || cfg.city_name || '';
        const loy = cfg.loyalty || {};

        const fmt = deps.formatPrice || function (num) {
            const rawSym = cfg.currencySymbol || cfg.currency_symbol || '';
            const sym = rawSym ? (rawSym + ' ') : '';
            const val = parseFloat(num) || 0;
            return sym + val.toLocaleString(undefined, {
                minimumFractionDigits: 0,
                maximumFractionDigits: 2
            });
        };

        const computeTotals = deps.computeTotals || function () {
            let total = 0;
            (cart || []).forEach(item => { total += (parseFloat(item.salePrice) || 0) * (item.qty || 1); });
            return { totalMrp: total, saleTotal: total, youSave: 0, savePct: 0, shipping: 0, amountPayable: total };
        };

        const lines = (cart || []).map((item, idx) => {
            const rxTag = item.isRx ? '[Rx] ' : '';
            const safeItemName = sanitizeField(item.name).replace(/\*/g, '');
            let line = `${idx + 1}. ${rxTag}*${safeItemName}*`;
            if (item.qty > 1) {
                line += ` — Qty: ${item.qty}`;
            }
            const unitPriceNum = parseFloat(item.salePrice) || 0;
            if (unitPriceNum > 0) {
                if (item.qty > 1) {
                    line += `\n   Price: ${fmt(unitPriceNum)} \u00d7 ${item.qty} = ${fmt(unitPriceNum * item.qty)}`;
                } else {
                    line += `\n   Price: ${fmt(unitPriceNum)}`;
                }
            } else if (item.price) {
                line += `\n   Price: ${item.price}${item.qty > 1 ? ' \u00d7 ' + item.qty : ''}`;
            }
            return line;
        });

        const totals = computeTotals(cart, details ? details.pincode : undefined);
        const shipLabel = totals.shipping === 0 ? 'FREE' : fmt(totals.shipping);

        const isLoyActive = (typeof deps.isLoyaltyActive === 'function')
            ? deps.isLoyaltyActive(totals.saleTotal)
            : false;
        const loyChoice = deps.loyaltyChoice || 'no';

        const sep = '\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500';

        let msg = `Hello ${storeName}, I'd like to order:\n\n`
            + lines.join('\n\n')
            + `\n\n${sep}`
            + `\nTotal MRP:      ${fmt(totals.totalMrp)}`
            + `\nDiscount:       ${fmt(totals.youSave)} (${totals.savePct}% off)`
            + `\nShipping:       ${shipLabel}`
            + `\nTo Pay:         ${fmt(totals.amountPayable)}`
            + `\n${sep}`;

        const loyLabel = loy.itemLabel || loy.item_label || '';
        const loyWorth = loy.itemWorth ?? loy.item_worth ?? 0;
        const loyPrice = loy.itemPrice ?? loy.item_price ?? 0;
        const loyFlag = loy.flag || '';

        if (loyChoice === 'yes' && isLoyActive && loyLabel) {
            msg += `\n\n\uD83C\uDF81  ${loyLabel} (worth ${fmt(loyWorth)}) \u2192 ${fmt(loyPrice)} added to order`
                + (loyFlag ? `\n${loyFlag}` : '')
                + `\n${sep}`;
        }

        const estimate = (typeof deps.getDeliveryEstimate === 'function') ? deps.getDeliveryEstimate() : null;
        if (estimate) {
            msg += `\n\n*Estimated Delivery:* ${estimate}`;
        }

        if (details) {
            msg += `\n\n*Delivery Details:*`
                + `\nName: ${sanitizeField(details.name)}`
                + `\nAddress: ${sanitizeField(details.address)}`;
            if (details.landmark) {
                msg += `\nLandmark: ${sanitizeField(details.landmark)}`;
            }
            if (details.area) {
                msg += `\nArea: ${sanitizeField(details.area)}`;
            }
            if (details.pincode) {
                msg += `\nPostal Code: ${details.pincode}` + (cityName ? `, ${cityName}` : '');
            } else if (cityName) {
                msg += `\nCity: ${cityName}`;
            }
            msg += `\n${sep}`;
        }

        const hasRx = (cart || []).some(item => Boolean(item.isRx));
        const rxEnabled = cfg.prescriptionNoteEnabled ?? cfg.prescription_note_enabled;
        const rxNote = cfg.prescriptionNote || cfg.prescription_note;
        if (rxEnabled && rxNote && hasRx) {
            msg += `\n\n${rxNote}`;
        }

        const locEnabled = cfg.locationNoteEnabled ?? cfg.location_note_enabled ?? true;
        const locNote = (cfg.locationNote || cfg.location_note || '\uD83D\uDCCD *1st Order?* Remember to share your current location on WhatsApp (tap \uD83D\uDCCE \u2192 *Location*).').trim();
        if (locEnabled && locNote && deps.isFirstOrder === true) {
            msg += `\n\n${locNote}`;
        }

        msg += `\n\nPlease confirm my order.`;

        return msg;
    }

    const api = {
        sanitizeField,
        resolveDelimiter,
        buildWhatsAppOrderUrl,
        buildOrderMessage,
    };

    if (typeof window !== 'undefined') {
        window.swacOrderSerializer = api;
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }
})();
