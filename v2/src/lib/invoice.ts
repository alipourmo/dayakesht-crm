// محاسبات فاکتور — پورت دقیق InvoiceService::calculate (تنها مرجع توتال‌ها).

export interface InvoiceItemInput {
  variant_id?: number | null;
  title: string;
  quantity: number | string;
  unit_price?: number | string;
  cost_price?: number | string;
  discount?: number | string;
}

export interface CalculatedItem extends InvoiceItemInput {
  quantity: number;
  unit_price: number;
  cost_price: number;
  discount: number;
  line_total: number;
}

export interface InvoiceCalculation {
  items: CalculatedItem[];
  subtotal: number;
  costTotal: number;
  grand: number;
  discount: number;
  shipping: number;
  other: number;
}

function num(value: unknown): number {
  const n = Number(value);
  return Number.isFinite(n) ? n : 0;
}

export function calculate(
  items: InvoiceItemInput[],
  invoiceDiscount = 0,
  shipping = 0,
  other = 0
): InvoiceCalculation {
  let subtotal = 0;
  let costTotal = 0;
  const calcItems: CalculatedItem[] = items.map((raw) => {
    const quantity = num(raw.quantity);
    if (quantity <= 0) {
      throw new Error("تعداد اقلام فاکتور باید بیشتر از صفر باشد.");
    }
    const unitPrice = Math.round(num(raw.unit_price));
    const gross = Math.round(quantity * unitPrice);
    const discount = Math.round(num(raw.discount));
    if (discount < 0 || discount > gross) {
      throw new Error("تخفیف ردیف فاکتور نامعتبر است.");
    }
    const lineTotal = gross - discount;
    subtotal += lineTotal;
    costTotal += Math.round(quantity * Math.round(num(raw.cost_price)));
    return {
      ...raw,
      quantity,
      unit_price: unitPrice,
      cost_price: Math.round(num(raw.cost_price)),
      discount,
      line_total: lineTotal,
    };
  });

  if (invoiceDiscount < 0 || invoiceDiscount > subtotal) {
    throw new Error("تخفیف فاکتور نامعتبر است.");
  }
  if (shipping < 0 || other < 0) {
    throw new Error("هزینه فاکتور نمی‌تواند منفی باشد.");
  }
  const grand = subtotal - invoiceDiscount + shipping + other;
  if (grand <= 0) {
    throw new Error("مبلغ نهایی فاکتور باید بیشتر از صفر باشد.");
  }
  return { items: calcItems, subtotal, costTotal, grand, discount: invoiceDiscount, shipping, other };
}

/** مانده فاکتور: max(0, grand - تخصیص‌ها - اسناد اعتباری). */
export function dueAmount(grand: number, allocated: number, credited: number): number {
  return Math.max(0, grand - allocated - credited);
}

/** وضعیت خودکار تسویه پس از تخصیص/اعتبار. */
export function refreshedStatus(
  current: string,
  grand: number,
  allocated: number,
  credited: number
): string {
  if (current === "draft" || current === "cancelled") return current;
  const due = dueAmount(grand, allocated, credited);
  if (due === 0) return "paid";
  return allocated > 0 || credited > 0 ? "partial" : "issued";
}
