const {test, describe, beforeEach} = require('node:test');
const assert = require('node:assert/strict');
const instantSearch = require('../../assets/js/instant-search.js');

describe('Instant Search & Typo Tolerance Engine', () => {
    const mockCatalog = [
        {
            i: 1,
            t: 'Paracetamol 500mg Tablet',
            k: 'PARA-500',
            p: 20.0,
            m: 30.0,
            b: 'Cipla',
            c: 'Pain Relief',
            s: 'Paracetamol',
            o: 1,
            u: '/product/paracetamol-500mg/'
        },
        {
            i: 2,
            t: 'Pantoprazole 40mg (Pan-40)',
            k: 'PAN-40',
            p: 85.0,
            m: 110.0,
            b: 'Alkem',
            c: 'Gastroenterology',
            s: 'Pantoprazole',
            o: 1,
            u: '/product/pan-40/'
        },
        {
            i: 3,
            t: 'Amoxicillin & Potassium Clavulanate 625mg',
            k: 'MOX-625',
            p: 150.0,
            m: 200.0,
            b: 'Mankind',
            c: 'Antibiotics',
            s: 'Amoxicillin',
            o: 0, // Out of stock
            u: '/product/mox-625/'
        },
        {
            i: 4,
            t: 'Dettol Antiseptic Liquid 250ml',
            k: 'DET-250',
            p: 140.0,
            m: 155.0,
            b: 'Reckitt',
            c: 'Personal Hygiene',
            s: 'Chloroxylenol',
            o: 1,
            u: '/product/dettol-250ml/'
        }
    ];

    beforeEach(() => {
        instantSearch.setSearchIndex(mockCatalog);
    });

    test('should normalize strings by lowercasing and replacing punctuation', () => {
        assert.equal(instantSearch.normalize('Pan-40 / 500mg, Tab'), 'pan 40 500mg tab');
        assert.equal(instantSearch.normalize('  Cipla  Healthcare  '), 'cipla healthcare');
    });

    test('should compact strings by removing all non-alphanumeric chars', () => {
        assert.equal(instantSearch.compact('Pan-40'), 'pan40');
        assert.equal(instantSearch.compact('Covid-19 Test Kit!'), 'covid19testkit');
    });

    test('should calculate Levenshtein edit distance accurately', () => {
        assert.equal(instantSearch.editDistance('paracetamol', 'paracetamol'), 0);
        assert.equal(instantSearch.editDistance('paracetmol', 'paracetamol'), 1); // 1 deletion
        assert.equal(instantSearch.editDistance('detol', 'dettol'), 1); // 1 insertion
        assert.equal(instantSearch.editDistance('pantoprazol', 'pantoprazole'), 1);
    });

    test('should match exact product title prefixes with highest score', () => {
        const results = instantSearch.searchItems('paracetamol', 5);
        assert.ok(results.length >= 1);
        assert.equal(results[0].i, 1);
        assert.equal(results[0].t, 'Paracetamol 500mg Tablet');
    });

    test('should match fuzzy typo searches (e.g. "detol" -> "Dettol")', () => {
        const results = instantSearch.searchItems('detol', 5);
        assert.ok(results.length >= 1);
        assert.equal(results[0].i, 4);
        assert.ok(results[0].t.includes('Dettol'));
    });

    test('should match by brand name (e.g. "Cipla" or "Alkem")', () => {
        const results = instantSearch.searchItems('Cipla', 5);
        assert.ok(results.length >= 1);
        assert.equal(results[0].b, 'Cipla');
    });

    test('should match by SKU (e.g. "PAN-40")', () => {
        const results = instantSearch.searchItems('PAN-40', 5);
        assert.ok(results.length >= 1);
        assert.equal(results[0].i, 2);
    });

    test('should identify out-of-stock products correctly (o === 0)', () => {
        const results = instantSearch.searchItems('Amoxicillin', 5);
        assert.ok(results.length >= 1);
        assert.equal(results[0].o, 0); // Out of stock
    });
});
