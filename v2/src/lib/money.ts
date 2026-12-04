// سیاست پولی: ذخیره «ریال» (BIGINT)، نمایش «تومان». تبدیل فقط در لایه ورودی/نمایش.

/** ارقام فارسی/عربی → لاتین، حذف جداکننده‌ها (پورت en_number). */
export function enNumber(value: string): string {
  return value
    .trim()
    .replace(/[٬،\s]/g, "")
    .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06f0))
    .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660));
}

/** لاتین → ارقام فارسی (پورت fa_number). */
export function faNumber(value: string | number): string {
  return String(value).replace(/[0-9]/g, (d) => "۰۱۲۳۴۵۶۷۸۹"[Number(d)]);
}

/** ریال → رشته تومان با جداکننده «،» (پورت money). */
export function money(rials: number | string | null | undefined, withUnit = true): string {
  const toman = Math.trunc(Number(rials ?? 0) / 10);
  const formatted = Math.abs(toman).toLocaleString("en-US", { maximumFractionDigits: 0 }).replace(/,/g, "،");
  const signed = toman < 0 ? "−" + formatted : formatted;
  return withUnit ? `${signed} تومان` : signed;
}

/** ریال → رشته تومان بدون جداکننده (برای مقدار فیلد ورودی). */
export function moneyInput(rials: number | string | null | undefined): string {
  return String(Math.trunc(Number(rials ?? 0) / 10));
}

/** ورودی تومان کاربر (فارسی/لاتین، با جداکننده) → ریال (پورت to_rial). */
export function toRial(toman: unknown): number {
  const normalized = enNumber(String(toman ?? "")).replace(/,/g, "");
  if (normalized === "" || !/^-?\d+(\.\d+)?$/.test(normalized)) return 0;
  return Math.round(Number(normalized) * 10);
}

/** ورودی عدد (تعداد/قیمت) با ارقام فارسی → number. */
export function parseNumber(value: unknown): number {
  const normalized = enNumber(String(value ?? "")).replace(/,/g, "");
  if (normalized === "" || !/^-?\d+(\.\d+)?$/.test(normalized)) return 0;
  return Number(normalized);
}
