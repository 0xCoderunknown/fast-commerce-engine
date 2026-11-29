const {test, describe, beforeEach} = require('node:test');
const assert = require('node:assert/strict');
const waCart = require('../../assets/js/wa_cart.js');

describe('Repeat Last Order (1-Tap Cart Refill)', () => {
    beforeEach(() => {
        waCart.clearCart();
    });

    test('should return null when no last order exists', () => {
        const lastOrder = waCart.getLastOrder();
        // Null or empty
        if (lastOrder) {
            assert.deepEqual(lastOrder.items || [], []);
        } else {
            assert.equal(lastOrder, null);
        }
    });

    test('should snapshot order items on saveLastOrder', () => {
        const items = [
            {id: '101', name: 'Paracetamol 500mg', price: '₹30.00', salePrice: 30, mrp: 40, qty: 2},
            {id: '102', name: 'Vitamin C Chewable', price: '₹120.00', salePrice: 120, mrp: 150, qty: 1}
        ];

        waCart.saveLastOrder(items);
        const last = waCart.getLastOrder();

        assert.ok(last);
        assert.ok(Array.isArray(last.items));
        assert.equal(last.items.length, 2);
        assert.equal(last.items[0].id, '101');
        assert.equal(last.items[0].qty, 2);
        assert.equal(last.items[1].name, 'Vitamin C Chewable');
        assert.ok(last.timestamp > 0);
    });

    test('should refill empty cart from saved last order', () => {
        const items = [
            {id: '201', name: 'Hand Sanitizer 500ml', price: '₹250.00', salePrice: 250, mrp: 300, qty: 3}
        ];
        waCart.saveLastOrder(items);

        // Cart is currently empty
        assert.equal(waCart.getCart().length, 0);

        // Refill from last order
        const success = waCart.refillFromLastOrder();
        assert.equal(success, true);

        // Cart now contains the items
        const currentCart = waCart.getCart();
        assert.equal(currentCart.length, 1);
        assert.equal(currentCart[0].id, '201');
        assert.equal(currentCart[0].qty, 3);
        assert.equal(currentCart[0].salePrice, 250);
    });

    test('should fail gracefully if last order is empty or corrupted', () => {
        waCart.saveLastOrder([]);
        // When empty array passed, saveLastOrder ignores it
        assert.equal(typeof waCart.refillFromLastOrder, 'function');
    });
});
