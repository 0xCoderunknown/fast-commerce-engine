const {test, describe} = require('node:test');
const assert = require('node:assert/strict');
const orderSerializer = require('../../assets/js/order-serializer.js');

describe('Out-of-Stock WhatsApp Availability Fallback', () => {
    test('should construct inquiry message with product name, SKU, and store name', () => {
        const storeName = 'MedPlus Pharmacy';
        const productName = 'Azithromycin 500mg';
        const sku = 'AZI-500-TAB';

        const skuText = sku ? ` (SKU: ${sku})` : '';
        const msg = `Hi ${storeName}, I am inquiring about ${productName}${skuText}. When will it be back in stock?`;

        assert.ok(msg.includes('MedPlus Pharmacy'));
        assert.ok(msg.includes('Azithromycin 500mg'));
        assert.ok(msg.includes('(SKU: AZI-500-TAB)'));
        assert.ok(msg.includes('When will it be back in stock?'));
    });

    test('should serialize clean WhatsApp URL using buildWhatsAppOrderUrl', () => {
        const baseUrl = 'https://api.whatsapp.com/send?phone=919876543210';
        const msg = 'Hi Store, I am inquiring about Paracetamol (SKU: PARA-01). When will it be back in stock?';

        const url = orderSerializer.buildWhatsAppOrderUrl(baseUrl, msg);

        assert.ok(url.startsWith('https://api.whatsapp.com/send?phone=919876543210&text='));
        assert.ok(!url.includes('send?phone=919876543210?text=')); // No duplicate ?
        assert.ok(url.includes('Paracetamol'));
        assert.ok(url.includes('PARA-01'));
    });

    test('should handle baseUrl without existing query parameters', () => {
        const baseUrl = 'https://wa.me/919876543210';
        const msg = 'Inquiry for out of stock item';

        const url = orderSerializer.buildWhatsAppOrderUrl(baseUrl, msg);

        assert.ok(url.startsWith('https://wa.me/919876543210?text='));
    });
});
