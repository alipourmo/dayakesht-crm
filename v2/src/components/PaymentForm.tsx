"use client";

import { useMemo, useState, useActionState } from "react";
import { createPaymentAction, type FormResult } from "@/actions/payments";
import { todayJalali } from "@/lib/jalali";
import { money } from "@/lib/money";

interface OpenInvoice {
  id: number;
  number: string | null;
  party_id: number;
  grand_total: number;
  status: string;
}

export default function PaymentForm({
  parties,
  openInvoices,
}: {
  parties: { id: number; display_name: string }[];
  openInvoices: OpenInvoice[];
}) {
  const [state, formAction, pending] = useActionState<FormResult, FormData>(createPaymentAction, {});
  const [type, setType] = useState("receipt");
  const [partyId, setPartyId] = useState("");

  const partyInvoices = useMemo(
    () => (partyId ? openInvoices.filter((inv) => String(inv.party_id) === partyId) : []),
    [partyId, openInvoices]
  );

  return (
    <form action={formAction} className="space-y-4">
      {state.error && (
        <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-bold text-red-700">{state.error}</p>
      )}

      <div className="card grid gap-4 md:grid-cols-3">
        <div>
          <label className="label">نوع *</label>
          <select name="type" value={type} onChange={(e) => setType(e.target.value)} className="input">
            <option value="receipt">دریافت (از مشتری)</option>
            <option value="payment">پرداخت (به تأمین‌کننده)</option>
          </select>
        </div>
        <div>
          <label className="label">طرف حساب *</label>
          <select
            name="party_id"
            required
            value={partyId}
            onChange={(e) => setPartyId(e.target.value)}
            className="input"
          >
            <option value="">انتخاب کنید…</option>
            {parties.map((p) => (
              <option key={p.id} value={p.id}>
                {p.display_name}
              </option>
            ))}
          </select>
        </div>
        <div>
          <label className="label">مبلغ (تومان) *</label>
          <input name="amount" required inputMode="decimal" className="input" placeholder="۵۰٬۰۰۰٬۰۰۰" />
        </div>
        <div>
          <label className="label">روش پرداخت *</label>
          <select name="method" defaultValue="cash" className="input">
            <option value="cash">نقدی</option>
            <option value="card">کارت</option>
            <option value="bank_transfer">انتقال بانکی</option>
            <option value="online">آنلاین</option>
            <option value="cheque">چک</option>
            <option value="other">سایر</option>
          </select>
        </div>
        <div>
          <label className="label">تاریخ (شمسی)</label>
          <input name="payment_date" defaultValue={todayJalali()} className="input" />
        </div>
        <div>
          <label className="label">شماره پیگیری</label>
          <input name="tracking" className="input" dir="ltr" />
        </div>
        <div className="md:col-span-3">
          <label className="label">یادداشت</label>
          <input name="notes" className="input" />
        </div>
      </div>

      {type === "receipt" && (
        <div className="card">
          <h3 className="mb-3 text-sm font-black text-slate-700">
            تخصیص به فاکتورها (اختیاری — مانده‌دارها)
          </h3>
          {partyInvoices.length === 0 ? (
            <p className="text-sm text-slate-400">
              {partyId
                ? "فاکتور بازی برای این شخص وجود ندارد؛ مبلغ به‌صورت پیش‌دریافت ثبت می‌شود."
                : "اول طرف حساب را انتخاب کنید."}
            </p>
          ) : (
            <ul className="space-y-2">
              {partyInvoices.map((inv) => (
                <li key={inv.id} className="flex items-center gap-3 rounded-lg border border-slate-100 px-3 py-2">
                  <label className="flex flex-1 items-center gap-2 text-sm">
                    <input type="checkbox" name="alloc_invoice" value={inv.id} className="accent-brand" />
                    <span className="font-bold">{inv.number ?? `#${inv.id}`}</span>
                    <span className="text-xs text-slate-400">
                      {inv.status === "partial" ? "پرداخت جزئی" : "صادر شده"} — مانده حدودی{" "}
                      {money(inv.grand_total, false)} تومان
                    </span>
                  </label>
                  <input
                    name="alloc_amount"
                    inputMode="decimal"
                    placeholder="مبلغ تخصیص (تومان)"
                    className="input !w-48 !py-1.5 text-xs"
                  />
                </li>
              ))}
            </ul>
          )}
          <p className="mt-2 text-[11px] text-slate-400">
            برای هر فاکتور مقدار تخصیص را وارد کنید؛ خالی یا صفر = بدون تخصیص.
          </p>
        </div>
      )}

      <button type="submit" disabled={pending} className="btn-primary">
        {pending ? "در حال ثبت…" : "ثبت تراکنش (پیش‌نویس)"}
      </button>
      <p className="text-xs text-slate-400">
        تراکنش ابتدا پیش‌نویس است؛ با «قطعی‌سازی» سند حسابداری ثبت و وضعیت فاکتورها به‌روز می‌شود.
      </p>
    </form>
  );
}
