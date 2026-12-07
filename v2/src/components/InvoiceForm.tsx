"use client";

import { useMemo, useState, useActionState } from "react";
import { createInvoice, updateInvoice, type FormResult } from "@/actions/invoices";
import { todayJalali } from "@/lib/jalali";

export interface OptionParty {
  id: number;
  display_name: string;
}
export interface OptionVariant {
  id: number;
  title: string;
  product_name: string;
  unit_name: string;
  price: number | null; // ریال
}

interface Line {
  variant_id: string;
  title: string;
  qty: string;
  price: string; // تومان
  discount: string; // تومان
}

const EMPTY_LINE: Line = { variant_id: "", title: "", qty: "1", price: "", discount: "0" };

export default function InvoiceForm({
  parties,
  partners,
  variants,
  invoiceId,
  issued,
  initial,
}: {
  parties: OptionParty[];
  partners: OptionParty[];
  variants: OptionVariant[];
  invoiceId?: number;
  /** فاکتور صادرشده → ذخیره = معکوس سند قبلی + ثبت سند جدید */
  issued?: boolean;
  initial?: {
    party_id: number;
    channel: string;
    partner_id: number | null;
    issue_date: string | null;
    due_date: string | null;
    notes: string;
    discount: string;
    shipping: string;
    other: string;
    lines: Line[];
  };
}) {
  const action = invoiceId ? updateInvoice : createInvoice;
  const [state, formAction, pending] = useActionState<FormResult, FormData>(action, {});
  const [channel, setChannel] = useState(initial?.channel ?? "direct");
  const [lines, setLines] = useState<Line[]>(initial?.lines ?? [{ ...EMPTY_LINE }]);

  const variantMap = useMemo(() => new Map(variants.map((v) => [String(v.id), v])), [variants]);

  const setLine = (index: number, patch: Partial<Line>) => {
    setLines((prev) => prev.map((line, i) => (i === index ? { ...line, ...patch } : line)));
  };

  const onVariantChange = (index: number, variantId: string) => {
    const variant = variantMap.get(variantId);
    setLines((prev) =>
      prev.map((line, i) => {
        if (i !== index) return line;
        const priceToman = variant?.price ? String(Math.trunc(variant.price / 10)) : line.price;
        return {
          ...line,
          variant_id: variantId,
          title: variant ? `${variant.product_name} — ${variant.title}` : line.title,
          price: line.price || priceToman,
        };
      })
    );
  };

  return (
    <form action={formAction} className="space-y-4">
      {invoiceId && <input type="hidden" name="id" value={invoiceId} />}
      {state.error && (
        <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-bold text-red-700">{state.error}</p>
      )}

      <div className="card grid gap-4 md:grid-cols-3">
        <div>
          <label className="label">مشتری *</label>
          <select name="party_id" required defaultValue={initial?.party_id ?? ""} className="input">
            <option value="">انتخاب کنید…</option>
            {parties.map((p) => (
              <option key={p.id} value={p.id}>
                {p.display_name}
              </option>
            ))}
          </select>
        </div>
        <div>
          <label className="label">کانال فروش *</label>
          <select
            name="channel"
            value={channel}
            onChange={(e) => setChannel(e.target.value)}
            className="input"
          >
            <option value="direct">مستقیم</option>
            <option value="partner">پورسانتی (همکار فروش)</option>
            <option value="collaboration">همکاری / عمده</option>
          </select>
        </div>
        {channel === "partner" && (
          <div>
            <label className="label">همکار فروش *</label>
            <select name="partner_id" required defaultValue={initial?.partner_id ?? ""} className="input">
              <option value="">انتخاب کنید…</option>
              {partners.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.display_name}
                </option>
              ))}
            </select>
          </div>
        )}
        <div>
          <label className="label">تاریخ صدور (شمسی)</label>
          <input name="issue_date" defaultValue={initial?.issue_date ?? todayJalali()} className="input" placeholder="۱۴۰۴/۰۹/۱۳" />
        </div>
        <div>
          <label className="label">تاریخ سررسید (شمسی)</label>
          <input name="due_date" defaultValue={initial?.due_date ?? ""} className="input" placeholder="اختیاری" />
        </div>
        <div>
          <label className="label">یادداشت</label>
          <input name="notes" defaultValue={initial?.notes ?? ""} className="input" />
        </div>
      </div>

      <div className="card overflow-x-auto !p-0">
        <table className="w-full">
          <thead className="bg-slate-50">
            <tr>
              <th className="th w-[220px]">بسته‌بندی / قلم</th>
              <th className="th">تعداد</th>
              <th className="th">قیمت واحد (تومان)</th>
              <th className="th">تخفیف ردیف (تومان)</th>
              <th className="th"></th>
            </tr>
          </thead>
          <tbody>
            {lines.map((line, index) => (
              <tr key={index} className="border-t border-slate-100">
                <td className="td">
                  <input
                    type="hidden"
                    name="line_variant"
                    value={line.variant_id}
                  />
                  <select
                    className="input !py-1.5"
                    value={line.variant_id}
                    onChange={(e) => onVariantChange(index, e.target.value)}
                  >
                    <option value="">— قلم آزاد —</option>
                    {variants.map((v) => (
                      <option key={v.id} value={v.id}>
                        {v.product_name} — {v.title}
                      </option>
                    ))}
                  </select>
                  <input
                    name="line_title"
                    value={line.title}
                    onChange={(e) => setLine(index, { title: e.target.value })}
                    placeholder="عنوان قلم"
                    className="input mt-1 !py-1.5 text-xs"
                  />
                </td>
                <td className="td">
                  <input
                    name="line_qty"
                    value={line.qty}
                    onChange={(e) => setLine(index, { qty: e.target.value })}
                    inputMode="decimal"
                    className="input w-24 !py-1.5"
                  />
                </td>
                <td className="td">
                  <input
                    name="line_price"
                    value={line.price}
                    onChange={(e) => setLine(index, { price: e.target.value })}
                    inputMode="decimal"
                    className="input w-36 !py-1.5"
                  />
                </td>
                <td className="td">
                  <input
                    name="line_discount"
                    value={line.discount}
                    onChange={(e) => setLine(index, { discount: e.target.value })}
                    inputMode="decimal"
                    className="input w-28 !py-1.5"
                  />
                </td>
                <td className="td text-left">
                  <button
                    type="button"
                    onClick={() => setLines((prev) => (prev.length > 1 ? prev.filter((_, i) => i !== index) : prev))}
                    className="text-red-600 hover:text-red-800"
                    title="حذف ردیف"
                  >
                    ✕
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        <div className="border-t border-slate-100 px-4 py-2">
          <button
            type="button"
            onClick={() => setLines((prev) => [...prev, { ...EMPTY_LINE }])}
            className="btn-ghost !py-1 text-xs"
          >
            + افزودن ردیف
          </button>
        </div>
      </div>

      <div className="card grid gap-4 md:grid-cols-3">
        <div>
          <label className="label">تخفیف کل فاکتور (تومان)</label>
          <input name="discount" defaultValue={initial?.discount ?? "0"} inputMode="decimal" className="input" />
        </div>
        <div>
          <label className="label">حمل و نقل (تومان)</label>
          <input name="shipping" defaultValue={initial?.shipping ?? "0"} inputMode="decimal" className="input" />
        </div>
        <div>
          <label className="label">سایر هزینه‌ها (تومان)</label>
          <input name="other" defaultValue={initial?.other ?? "0"} inputMode="decimal" className="input" />
        </div>
      </div>

      <button type="submit" disabled={pending} className="btn-primary">
        {pending
          ? "در حال ذخیره…"
          : issued
            ? "ذخیره تغییرات و ثبت سند جدید"
            : invoiceId
              ? "ذخیره پیش‌نویس"
              : "ایجاد پیش‌نویس فاکتور"}
      </button>
    </form>
  );
}
