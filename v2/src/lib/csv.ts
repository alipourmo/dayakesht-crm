// پارسر/سازنده CSV سازگار با RFC 4180 — بدون وابستگی خارجی.
// خروجی اکسپورت با BOM شروع می‌شود تا Excel فارسی را درست نمایش دهد.

/** متن CSV → آرایه‌ای از ردیف‌ها (هر ردیف آرایه‌ای از رشته‌ها). */
export function parseCsv(text: string): string[][] {
  const s = text.replace(/^\uFEFF/, "");
  const rows: string[][] = [];
  let row: string[] = [];
  let field = "";
  let inQuotes = false;
  let fieldWasQuoted = false;

  const endField = () => {
    row.push(field);
    field = "";
    fieldWasQuoted = false;
  };
  const endRow = () => {
    endField();
    rows.push(row);
    row = [];
  };

  for (let i = 0; i < s.length; i++) {
    const c = s[i];
    if (inQuotes) {
      if (c === '"') {
        if (s[i + 1] === '"') {
          field += '"';
          i++;
        } else {
          inQuotes = false;
        }
      } else {
        field += c;
      }
    } else if (c === '"') {
      inQuotes = true;
      fieldWasQuoted = true;
    } else if (c === ",") {
      endField();
    } else if (c === "\n") {
      endRow();
    } else if (c === "\r") {
      if (s[i + 1] === "\n") i++;
      endRow();
    } else {
      field += c;
    }
  }
  // ردیف انتهایی بدون newline
  if (field !== "" || row.length > 0 || fieldWasQuoted) {
    endRow();
  }
  return rows;
}

function escapeCell(value: string): string {
  if (/[",\r\n]/.test(value)) {
    return '"' + value.replace(/"/g, '""') + '"';
  }
  return value;
}

/** آرایه‌ای از ردیف‌ها → متن CSV (جداکننده CRLF، بدون BOM — BOM را فراخواننده اضافه می‌کند). */
export function buildCsv(rows: (string | number | null | undefined)[][]): string {
  return rows
    .map((row) => row.map((cell) => escapeCell(cell == null ? "" : String(cell))).join(","))
    .join("\r\n");
}

/**
 * هدرهای فایل → نگاشت نام فیلد به شماره ستون.
 * هم نام‌های فارسی (خروجی) و هم معادل انگلیسی پذیرفته می‌شود.
 */
export function headerMap(headerRow: string[], aliases: Record<string, string>): Map<string, number> {
  const map = new Map<string, number>();
  headerRow.forEach((raw, i) => {
    const name = String(raw ?? "").replace(/^\uFEFF/, "").trim();
    if (!name) return;
    map.set(name, i);
    const canonical = aliases[name];
    if (canonical) map.set(canonical, i);
  });
  return map;
}

/** مقدار ستون از ردیف با توجه به نگاشت هدر؛ خالی → "". */
export function cellAt(row: string[], map: Map<string, number>, ...names: string[]): string {
  for (const name of names) {
    const idx = map.get(name);
    if (idx !== undefined) return String(row[idx] ?? "").trim();
  }
  return "";
}

/** ردیف کاملاً خالی؟ */
export function isEmptyRow(row: string[]): boolean {
  return row.every((c) => String(c ?? "").trim() === "");
}
