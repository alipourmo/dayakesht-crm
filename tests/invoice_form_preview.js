'use strict';
// Exercise the actual inline script with a small DOM stub, not a substitute calculator.
const fs = require('fs'), vm = require('vm'), assert = require('assert');
const source = fs.readFileSync('app/Views/invoices/form.php', 'utf8');
const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
function element(value = '') { return {value, textContent: '', events: {}, addEventListener(name, fn) { this.events[name] = fn; }}; }
const quantity = element('2'), price = element(''), discount = element(''), variant = element('1'), total = element(), remove = element();
const inputs = [quantity, price, discount];
const row = {querySelector(selector) {return {'.quantity': quantity, '.unit-price': price, '.discount': discount, '.variant-select': variant, '.line-total': total, '.remove-item': remove}[selector];}, querySelectorAll() {return inputs;}, remove() {}};
const tbody = {querySelectorAll() {return [row];}};
const grand = element(), invoiceDiscount = element(), shipping = element(), other = element(), add = element();
const ids = {itemTemplate: {innerHTML: ''}, grandTotal: grand, invoiceDiscount, shippingCost: shipping, otherCost: other, addItem: add};
const document = {querySelector() {return tbody;}, querySelectorAll() {return [invoiceDiscount, shipping, other];}, getElementById(id) {return ids[id];}, addEventListener(name, fn) {fn();}};
vm.runInNewContext(script, {document, dkMoney: n => String(n), fetch() {throw new Error('Price must not be fetched into the form');}});
assert.equal(total.textContent, 'پس از ذخیره');
assert.equal(grand.textContent, 'پس از ذخیره');
price.value = '123'; price.events.input();
assert.equal(total.textContent, '246'); assert.equal(grand.textContent, '246');
variant.value = '2'; variant.events.change();
assert.equal(price.value, '123', 'Changing product must not overwrite an explicit price');
price.value = ''; price.events.input(); assert.equal(grand.textContent, 'پس از ذخیره');
console.log('PASS: invoice preview does not silently insert stale prices or show unknown totals');
