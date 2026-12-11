import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it } from 'vitest';
import { MAX_QUANTITY, useCartStore } from './cart';

const water = { id: 1, name: 'Mineral Water 500ml', price: 5000, stock: 120 };
const tea = { id: 2, name: 'Green Tea 350ml', price: 10000, stock: 2 };
const soldOut = { id: 3, name: 'Orange Juice 1L', price: 35000, stock: 0 };

describe('cart store', () => {
    let cart;

    beforeEach(() => {
        setActivePinia(createPinia());
        cart = useCartStore();
    });

    it('starts empty with a walk-in customer', () => {
        expect(cart.items).toEqual([]);
        expect(cart.customer).toBeNull();
        expect(cart.discount).toBe(0);
        expect(cart.note).toBe('');
        expect(cart.isEmpty).toBe(true);
        expect(cart.subtotal).toBe(0);
        expect(cart.total).toBe(0);
        expect(cart.itemCount).toBe(0);
        expect(cart.discountTooHigh).toBe(false);
    });

    describe('add', () => {
        it('adds a new line with quantity 1 and the known price and stock', () => {
            expect(cart.add(water)).toBe(true);

            expect(cart.items).toEqual([
                { product_id: 1, name: 'Mineral Water 500ml', unit_price: 5000, stock: 120, quantity: 1 },
            ]);
            expect(cart.isEmpty).toBe(false);
        });

        it('adding the same product again adds one more instead of a second line', () => {
            cart.add(water);
            cart.add(tea);
            cart.add(water);

            expect(cart.items.map((i) => [i.product_id, i.quantity])).toEqual([
                [1, 2],
                [2, 1],
            ]);
        });

        it('refreshes the known price and stock when the product is added again', () => {
            cart.add(water);
            cart.add({ ...water, price: 6000, stock: 50 });

            expect(cart.items[0]).toMatchObject({ unit_price: 6000, stock: 50, quantity: 2 });
        });

        it('does not add a product that is out of stock', () => {
            expect(cart.add(soldOut)).toBe(false);
            expect(cart.add({ ...water, stock: -1 })).toBe(false);
            expect(cart.add(null)).toBe(false);
            expect(cart.isEmpty).toBe(true);
        });

        it('keeps stock unknown (null) when the product has no stock field', () => {
            cart.add({ id: 9, name: 'X', price: 1000 });
            cart.setQuantity(9, 500);

            expect(cart.items[0].stock).toBeNull();
            expect(cart.overStock(9)).toBe(false);
        });
    });

    describe('quantity', () => {
        beforeEach(() => {
            cart.add(water);
        });

        it('increment and decrement by one', () => {
            cart.increment(1);
            cart.increment(1);
            expect(cart.items[0].quantity).toBe(3);

            cart.decrement(1);
            expect(cart.items[0].quantity).toBe(2);
        });

        it('decrement from 1 removes the line', () => {
            cart.decrement(1);

            expect(cart.isEmpty).toBe(true);
        });

        it('unknown product ids are ignored', () => {
            cart.increment(99);
            cart.decrement(99);
            cart.setQuantity(99, 5);
            cart.remove(99);

            expect(cart.items).toHaveLength(1);
            expect(cart.items[0].quantity).toBe(1);
        });

        it('setQuantity keeps whole numbers of at least 1', () => {
            cart.setQuantity(1, 7);
            expect(cart.items[0].quantity).toBe(7);

            cart.setQuantity(1, '12');
            expect(cart.items[0].quantity).toBe(12);

            cart.setQuantity(1, 2.9);
            expect(cart.items[0].quantity).toBe(2);

            cart.setQuantity(1, 0);
            expect(cart.items[0].quantity).toBe(1);

            cart.setQuantity(1, -4);
            expect(cart.items[0].quantity).toBe(1);

            cart.setQuantity(1, '');
            expect(cart.items[0].quantity).toBe(1);

            cart.setQuantity(1, 'abc');
            expect(cart.items[0].quantity).toBe(1);
        });

        it('quantity never goes above the API limit', () => {
            cart.setQuantity(1, MAX_QUANTITY + 50);
            expect(cart.items[0].quantity).toBe(MAX_QUANTITY);

            cart.increment(1);
            expect(cart.items[0].quantity).toBe(MAX_QUANTITY);
        });

        it('remove drops the line', () => {
            cart.add(tea);
            cart.remove(1);

            expect(cart.items.map((i) => i.product_id)).toEqual([2]);
        });
    });

    describe('totals', () => {
        it('subtotal, itemCount and total follow the lines and the discount', () => {
            cart.add(water);
            cart.add(tea);
            cart.setQuantity(1, 3); // 15 000
            cart.setQuantity(2, 2); // 20 000

            expect(cart.subtotal).toBe(35000);
            expect(cart.itemCount).toBe(5);

            cart.setDiscount(5000);
            expect(cart.total).toBe(30000);
            expect(cart.discountTooHigh).toBe(false);
        });

        it('a discount equal to the subtotal is allowed, above it is too high', () => {
            cart.add(water);

            cart.setDiscount(5000);
            expect(cart.discountTooHigh).toBe(false);
            expect(cart.total).toBe(0);

            cart.setDiscount(5001);
            expect(cart.discountTooHigh).toBe(true);
            expect(cart.total).toBe(0); // never negative
        });

        it('any discount on an empty cart is too high', () => {
            cart.setDiscount(1);
            expect(cart.discountTooHigh).toBe(true);
        });

        it('overStock compares the quantity with the last known stock', () => {
            cart.add(tea); // stock 2
            expect(cart.overStock(2)).toBe(false);

            cart.increment(2);
            expect(cart.overStock(2)).toBe(false);

            cart.increment(2);
            expect(cart.overStock(2)).toBe(true);

            cart.updateProduct({ id: 2, stock: 5 });
            expect(cart.overStock(2)).toBe(false);

            cart.updateProduct({ id: 2, stock: 1 });
            expect(cart.overStock(2)).toBe(true);
            expect(cart.overStock(99)).toBe(false);
        });
    });

    describe('setDiscount', () => {
        it.each([
            ['', 0],
            [null, 0],
            [undefined, 0],
            ['abc', 0],
            [-500, 0],
            ['-500', 0],
            [1500.9, 1500],
            ['2000', 2000],
            [' 3000 ', 3000],
            [Number.NaN, 0],
            [Infinity, 0],
        ])('setDiscount(%j) → %d', (input, expected) => {
            cart.setDiscount(input);
            expect(cart.discount).toBe(expected);
        });
    });

    describe('customer and note', () => {
        it('setCustomer keeps id, name and phone; null is the walk-in customer', () => {
            cart.setCustomer({ id: 4, name: 'Nguyen Van An', phone: '0901111111', email: 'an@example.com' });
            expect(cart.customer).toEqual({ id: 4, name: 'Nguyen Van An', phone: '0901111111' });

            cart.setCustomer(null);
            expect(cart.customer).toBeNull();
        });

        it('setNote stores the text', () => {
            cart.setNote('Deliver before 5pm');
            expect(cart.note).toBe('Deliver before 5pm');

            cart.setNote(null);
            expect(cart.note).toBe('');
        });
    });

    describe('toPayload', () => {
        it('sends customer, discount, note and product/quantity pairs only (no prices)', () => {
            cart.add(water);
            cart.add(tea);
            cart.setQuantity(1, 3);
            cart.setCustomer({ id: 4, name: 'An', phone: '0901' });
            cart.setDiscount(1000);
            cart.setNote('Deliver before 5pm');

            expect(cart.toPayload()).toEqual({
                customer_id: 4,
                discount: 1000,
                note: 'Deliver before 5pm',
                items: [
                    { product_id: 1, quantity: 3 },
                    { product_id: 2, quantity: 1 },
                ],
            });
        });

        it('walk-in customer and empty note are sent as null', () => {
            cart.add(water);

            expect(cart.toPayload()).toEqual({
                customer_id: null,
                discount: 0,
                note: null,
                items: [{ product_id: 1, quantity: 1 }],
            });
        });

        it('items keep the cart order (the index N of items.N.* errors)', () => {
            cart.add(tea);
            cart.add(water);

            expect(cart.toPayload().items.map((i) => i.product_id)).toEqual([2, 1]);
        });
    });

    it('reset empties everything', () => {
        cart.add(water);
        cart.setCustomer({ id: 4, name: 'An', phone: '0901' });
        cart.setDiscount(1000);
        cart.setNote('x');

        cart.reset();

        expect(cart.items).toEqual([]);
        expect(cart.customer).toBeNull();
        expect(cart.discount).toBe(0);
        expect(cart.note).toBe('');
    });

    describe('owner', () => {
        function fill() {
            cart.add(water);
            cart.setCustomer({ id: 4, name: 'An', phone: '0901' });
            cart.setDiscount(1000);
            cart.setNote('x');
        }

        it('starts without an owner; the first user to claim it becomes the owner', () => {
            expect(cart.owner_id).toBeNull();

            cart.claim(2);
            expect(cart.owner_id).toBe(2);
        });

        it('the same user claiming again keeps the cart (leaving /sale and coming back)', () => {
            cart.claim(2);
            fill();

            cart.claim(2);

            expect(cart.owner_id).toBe(2);
            expect(cart.items).toHaveLength(1);
            expect(cart.discount).toBe(1000);
            expect(cart.customer).not.toBeNull();
            expect(cart.note).toBe('x');
        });

        it('another user claiming empties the cart and takes it over', () => {
            cart.claim(2);
            fill();

            cart.claim(1);

            expect(cart.owner_id).toBe(1);
            expect(cart.items).toEqual([]);
            expect(cart.customer).toBeNull();
            expect(cart.discount).toBe(0);
            expect(cart.note).toBe('');
        });

        it('claim(null) (signed out / session expired) changes nothing', () => {
            cart.claim(2);
            fill();

            cart.claim(null);
            cart.claim(undefined);

            expect(cart.owner_id).toBe(2);
            expect(cart.items).toHaveLength(1);
            expect(cart.discount).toBe(1000);
        });

        it('session expired, then the same user signs in again: the cart is kept', () => {
            cart.claim(2);
            fill();

            cart.claim(null);
            cart.claim(2);

            expect(cart.items).toHaveLength(1);
            expect(cart.discount).toBe(1000);
        });

        it('signed out, then another user signs in: the cart is emptied', () => {
            cart.claim(2);
            fill();

            cart.claim(null);
            cart.claim(1);

            expect(cart.owner_id).toBe(1);
            expect(cart.isEmpty).toBe(true);
            expect(cart.discount).toBe(0);
            expect(cart.customer).toBeNull();
        });

        it('reset (after saving an invoice) keeps the owner, so the next cart survives leaving /sale', () => {
            cart.claim(2);
            fill();

            cart.reset();
            expect(cart.owner_id).toBe(2);

            fill();
            cart.claim(2);
            expect(cart.items).toHaveLength(1);
            expect(cart.discount).toBe(1000);
        });

        it('toPayload never sends the owner', () => {
            cart.claim(2);
            fill();
            expect(cart.toPayload()).not.toHaveProperty('owner_id');
        });
    });
});
