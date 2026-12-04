// تبدیل متمرکز تاریخ جلالی/میلادی — پورت دقیق app/Core/Jalali.php (الگوریتم jdf)
// تاریخ در دیتابیس همیشه میلادی است؛ نمایش UI شمسی.

const J_DAYS = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];
const G_DAYS = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
const MONTHS = ["", "فروردین", "اردیبهشت", "خرداد", "تیر", "مرداد", "شهریور", "مهر", "آبان", "آذر", "دی", "بهمن", "اسفند"];

function div(a: number, b: number): number {
  return Math.floor(a / b);
}

function mod(a: number, b: number): number {
  const r = a % b;
  return r < 0 ? r + b : r;
}

export function toJalali(gy: number, gm: number, gd: number): [number, number, number] {
  gy -= 1600;
  gm -= 1;
  gd -= 1;
  let gDayNo = 365 * gy + div(gy + 3, 4) - div(gy + 99, 100) + div(gy + 399, 400);
  for (let i = 0; i < gm; i++) gDayNo += G_DAYS[i];
  if (gm > 1 && ((gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0)) gDayNo++;
  gDayNo += gd;
  let jDayNo = gDayNo - 79;
  const jNp = div(jDayNo, 12053);
  jDayNo = mod(jDayNo, 12053);
  let jy = 979 + 33 * jNp + 4 * div(jDayNo, 1461);
  jDayNo = mod(jDayNo, 1461);
  if (jDayNo >= 366) {
    jy += div(jDayNo - 1, 365);
    jDayNo = mod(jDayNo - 1, 365);
  }
  let i = 0;
  for (; i < 11 && jDayNo >= J_DAYS[i]; i++) jDayNo -= J_DAYS[i];
  return [jy, i + 1, jDayNo + 1];
}

function toGregorianUnchecked(jy: number, jm: number, jd: number): [number, number, number] {
  jy -= 979;
  jm -= 1;
  jd -= 1;
  let jDayNo = 365 * jy + div(jy, 33) * 8 + div(mod(jy, 33) + 3, 4);
  for (let i = 0; i < jm; i++) jDayNo += J_DAYS[i];
  jDayNo += jd;
  let gDayNo = jDayNo + 79;
  let gy = 1600 + 400 * div(gDayNo, 146097);
  gDayNo = mod(gDayNo, 146097);
  let leap = true;
  if (gDayNo >= 36525) {
    gDayNo--;
    gy += 100 * div(gDayNo, 36524);
    gDayNo = mod(gDayNo, 36524);
    if (gDayNo >= 365) gDayNo++;
    else leap = false;
  }
  gy += 4 * div(gDayNo, 1461);
  gDayNo = mod(gDayNo, 1461);
  if (gDayNo >= 366) {
    leap = false;
    gDayNo--;
    gy += div(gDayNo, 365);
    gDayNo = mod(gDayNo, 365);
  }
  const gDays = G_DAYS.slice();
  gDays[1] = leap ? 29 : 28;
  let gm = 0;
  for (; gm < 11 && gDayNo >= gDays[gm]; gm++) gDayNo -= gDays[gm];
  return [gy, gm + 1, gDayNo + 1];
}

export function isValidJalali(jy: number, jm: number, jd: number): boolean {
  if (jy < 1 || jm < 1 || jm > 12 || jd < 1) return false;
  const max = jm <= 6 ? 31 : jm <= 11 ? 30 : isLeap(jy) ? 30 : 29;
  return jd <= max;
}

export function isLeap(jy: number): boolean {
  const [gy1, gm1, gd1] = toGregorianUnchecked(jy, 1, 1);
  const [gy2, gm2, gd2] = toGregorianUnchecked(jy + 1, 1, 1);
  const start = Date.UTC(gy1, gm1 - 1, gd1);
  const end = Date.UTC(gy2, gm2 - 1, gd2);
  return Math.round((end - start) / 86400000) === 366;
}

export function toGregorian(jy: number, jm: number, jd: number): [number, number, number] {
  if (!isValidJalali(jy, jm, jd)) throw new Error("تاریخ شمسی معتبر نیست.");
  return toGregorianUnchecked(jy, jm, jd);
}

function pad(n: number, len = 2): string {
  return String(n).padStart(len, "0");
}

/** تاریخ میلادی (Date یا رشته ISO) را به «۱۴۰۴/۰۹/۱۳» تبدیل می‌کند. */
export function formatJalali(input: Date | string, withTime = false): string {
  const date = typeof input === "string" ? new Date(input) : input;
  if (isNaN(date.getTime())) return "—";
  const parts = new Intl.DateTimeFormat("en-US", {
    timeZone: "Asia/Tehran",
    year: "numeric",
    month: "numeric",
    day: "numeric",
    ...(withTime ? { hour: "2-digit", minute: "2-digit", hour12: false } : {}),
  }).formatToParts(date);
  const get = (t: string) => Number(parts.find((p) => p.type === t)?.value ?? 0);
  const [jy, jm, jd] = toJalali(get("year"), get("month"), get("day"));
  const result = `${pad(jy, 4)}/${pad(jm)}/${pad(jd)}`;
  return withTime ? `${result} ${pad(get("hour"))}:${pad(get("minute"))}` : result;
}

/** ارقام فارسی/عربی → لاتین (پورت en_number، بدون وابستگی به ماژول دیگر). */
function toAsciiDigits(value: string): string {
  return value
    .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06f0))
    .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660));
}

/** ورودی کاربر («۱۴۰۴/۰۹/۱۳» یا میلادی با - یا .) را به «YYYY-MM-DD» میلادی تبدیل می‌کند؛ نامعتبر → null. */
export function parseJalaliInput(value: string): string | null {
  const normalized = toAsciiDigits(value)
    .replace(/[/-]/g, "/")
    .replace(/[\s٬،]/g, "")
    .trim();
  const m = /^(\d{4})\/(\d{1,2})\/(\d{1,2})$/.exec(normalized);
  if (!m) return null;
  try {
    const [gy, gm, gd] = toGregorian(Number(m[1]), Number(m[2]), Number(m[3]));
    return `${pad(gy, 4)}-${pad(gm)}-${pad(gd)}`;
  } catch {
    return null;
  }
}

/** امروز (تهران) به جلالی — برای نمایش. */
export function todayJalali(): string {
  return formatJalali(new Date());
}

export function monthName(month: number): string {
  return MONTHS[month] ?? "";
}
