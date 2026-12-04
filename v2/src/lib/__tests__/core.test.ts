import { test } from "node:test";
import assert from "node:assert/strict";
import { toJalali, toGregorian, isValidJalali, isLeap, formatJalali, parseJalaliInput } from "../jalali.ts";
import { money, moneyInput, toRial, enNumber, faNumber, parseNumber } from "../money.ts";
import { calculate, dueAmount, refreshedStatus } from "../invoice.ts";

test("jalali: میلادی به شمسی — نوروز ۱۴۰۵", () => {
  assert.deepEqual(toJalali(2026, 3, 21), [1405, 1, 1]);
});

test("jalali: شمسی به میلادی — ۱۴۰۴/۰۱/۰۱", () => {
  assert.deepEqual(toGregorian(1404, 1, 1), [2025, 3, 21]);
});

test("jalali: roundtrip چند تاریخ", () => {
  const dates: [number, number, number][] = [
    [2026, 12, 4],
    [2024, 2, 29],
    [2000, 1, 1],
    [1990, 6, 15],
    [2026, 3, 20],
  ];
  for (const [gy, gm, gd] of dates) {
    const [jy, jm, jd] = toJalali(gy, gm, gd);
    assert.deepEqual(toGregorian(jy, jm, jd), [gy, gm, gd], `${gy}-${gm}-${gd}`);
  }
});

test("jalali: اعتبار و کبیسه", () => {
  assert.equal(isValidJalali(1404, 13, 1), false);
  assert.equal(isValidJalali(1404, 0, 5), false);
  assert.equal(isValidJalali(1404, 12, 30), isLeap(1404));
  // ۱۴۰۳ کبیسه است
  assert.equal(isLeap(1403), true);
});

test("jalali: ورودی کاربر با ارقام فارسی", () => {
  assert.equal(parseJalaliInput("۱۴۰۴/۰۹/۱۳"), "2025-12-04");
  assert.equal(parseJalaliInput("1404/1/1"), "2025-03-21");
  assert.equal(parseJalaliInput("تاریخ خراب"), null);
});

test("money: نمایش تومان با جداکننده و تبدیل", () => {
  assert.equal(money(150000000, false), "15،000،000");
  assert.equal(money(150000000), "15،000،000 تومان");
  assert.equal(moneyInput(150000000), "15000000");
  assert.equal(toRial("۱۵٬۰۰۰"), 150000);
  assert.equal(toRial("12,500"), 125000);
  assert.equal(toRial("نامعتبر"), 0);
});

test("money: تبدیل ارقام", () => {
  assert.equal(enNumber("۱۲۳۴۵"), "12345");
  assert.equal(faNumber(123), "۱۲۳");
  assert.equal(parseNumber("۲٫۵"), 0); // جداکننده اعشار فارسی پشتیبانی نمی‌شود — مثل PHP
  assert.equal(parseNumber("2.5"), 2.5);
});

test("invoice: محاسبه جمع‌ها (پورت calculate)", () => {
  const calc = calculate(
    [
      { title: "کود اوره", quantity: 2.5, unit_price: 1500000, discount: 100000 },
      { title: "بسته‌بندی", quantity: 10, unit_price: 50000, discount: 0 },
    ],
    100000,
    50000,
    0
  );
  // 2.5*1500000-100000 = 3650000 ; 10*50000 = 500000
  assert.equal(calc.subtotal, 4150000);
  assert.equal(calc.grand, 4150000 - 100000 + 50000); // 4100000
  assert.equal(calc.items[0].line_total, 3650000);
  assert.equal(calc.items[1].line_total, 500000);
});

test("invoice: رد تخفیف نامعتبر و مبلغ صفر", () => {
  assert.throws(
    () => calculate([{ title: "x", quantity: 1, unit_price: 1000, discount: 2000 }]),
    /تخفیف ردیف/
  );
  assert.throws(() => calculate([{ title: "x", quantity: 0, unit_price: 1000 }]), /تعداد/);
  assert.throws(() => calculate([{ title: "x", quantity: 1, unit_price: 1000 }], 1000), /مبلغ نهایی/);
  assert.throws(() => calculate([{ title: "x", quantity: 1, unit_price: 1000 }], -5), /تخفیف فاکتور/);
});

test("invoice: مانده و وضعیت تسویه", () => {
  assert.equal(dueAmount(4100000, 4100000, 0), 0);
  assert.equal(dueAmount(4100000, 1000000, 0), 3100000);
  assert.equal(refreshedStatus("issued", 4100000, 0, 0), "issued");
  assert.equal(refreshedStatus("issued", 4100000, 1000000, 0), "partial");
  assert.equal(refreshedStatus("partial", 4100000, 4100000, 0), "paid");
  assert.equal(refreshedStatus("draft", 4100000, 0, 0), "draft");
  assert.equal(refreshedStatus("cancelled", 4100000, 0, 0), "cancelled");
});

test("jalali: formatJalali از تاریخ ISO", () => {
  // 2025-03-21 = 1404/01/01 (به‌ وقت تهران)
  assert.equal(formatJalali("2025-03-21T12:00:00+03:30"), "1404/01/01");
  assert.equal(formatJalali("نامعتبر"), "—");
});
