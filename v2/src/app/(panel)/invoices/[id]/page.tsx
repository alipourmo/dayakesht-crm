import Link from "next/link";
import { notFound } from "next/navigation";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import { money, formatJalali, faNumber } from "@/lib";
import { statusInfo } from "@/lib/status";
import { issueInvoice, cancelInvoice } from "@/actions/invoices";

export const dynamic = "force-dynamic";

export default async function InvoiceDetailPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const user = await requireUser();
  const { id } = await params;
  const invoiceId = Number(id);
  if (!invoiceId) notFound();

  const admin = adminClient();
  const { data: inv } = await admin
    .from("invoices")
    .select(
      `*,
       party:parties!fk_invoice_party(id, display_name),
       partner:parties!fk_invoice_partner(id, display_name),
       invoice_items(*, variant:product_variants(id, sku, product:products(name)))`
    )
    .eq("id", invoiceId)
    .maybeSingle();
  if (!inv) notFound();

  const [{ data: amounts }, { data: history }, { data: journal }, { data: journalLines }] =
    await Promise.all([
      admin.rpc("invoice_amounts", { p_invoice_id: invoiceId }),
      admin
        .from("invoice_status_history")
        .select("*")
        .eq("invoice_id", invoiceId)
        .order("id", { ascending: false }),
      inv.journal_entry_id
        ? admin.from("journal_entries").select("*").eq("id", inv.journal_entry_id).maybeSingle()
        : Promise.resolve({ data: null }),
      inv.journal_entry_id
        ? admin
            .from("journal_lines")
            .select("*, account:accounts(code, name)")
            .eq("journal_entry_id", inv.journal_entry_id)
        : Promise.resolve({ data: [] }),
    ]);

  const amt = (amounts ?? {}) as { allocated?: number; credited?: number; due?: number };
  const badge = statusInfo(inv.status);
  const channel = statusInfo(inv.channel);
  const items = (inv.invoice_items ?? []).sort(
    (a: { sort_order: number }, b: { sort_order: number }) => a.sort_order - b.sort_order
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <Link href="/invoices" className="text-xs font-bold text-slate-400 hover:text-brand">
            ← فاکتورها
          </Link>
          <h1 className="text-xl font-black text-brand">
            فاکتور {inv.number ?? `پیش‌نویس #${faNumber(inv.id)}`}
          </h1>
          <div className="mt-1 flex gap-2">
            <span className={`badge ${badge.className}`}>{badge.label}</span>
            <span className={`badge ${channel.className}`}>{channel.label}</span>
          </div>
        </div>
        <div className="flex flex-wrap gap-2">
          <a
            href={`/invoices/${inv.id}/print?size=a4`}
            target="_blank"
            rel="noopener"
            className="btn-ghost"
          >
            خروجی PDF — A4
          </a>
          <a
            href={`/invoices/${inv.id}/print?size=a5`}
            target="_blank"
            rel="noopener"
            className="btn-ghost"
          >
            خروجی PDF — A5
          </a>
          {inv.status === "draft" && hasPermission(user, "invoices.create") && (
            <Link href={`/invoices/${inv.id}/edit`} className="btn-ghost">
              ویرایش پیش‌نویس
            </Link>
          )}
          {["issued", "partial", "paid"].includes(inv.status) && hasPermission(user, "invoices.issue") && (
            <Link href={`/invoices/${inv.id}/edit`} className="btn-ghost">
              ویرایش فاکتور
            </Link>
          )}
          {inv.status === "draft" && hasPermission(user, "invoices.issue") && (
            <form action={issueInvoice}>
              <input type="hidden" name="id" value={inv.id} />
              <button className="btn-primary">صدور قطعی فاکتور</button>
            </form>
          )}
          {["issued", "partial", "paid"].includes(inv.status) && hasPermission(user, "invoices.issue") && (
            <form
              action={async (formData) => {
                "use server";
                await cancelInvoice(formData);
              }}
              className="flex gap-2"
            >
              <input type="hidden" name="id" value={inv.id} />
              <input name="reason" required placeholder="علت لغو…" className="input !w-44 !py-1.5 text-xs" />
              <button className="btn-danger !py-1.5 text-xs">لغو با سند معکوس</button>
            </form>
          )}
        </div>
      </div>

      <div className="grid gap-6 lg:grid-cols-3">
        <div className="card lg:col-span-2">
          <h2 className="mb-3 text-sm font-black text-slate-700">اقلام فاکتور</h2>
          <table className="w-full">
            <thead className="bg-slate-50">
              <tr>
                <th className="th">شرح</th>
                <th className="th">تعداد</th>
                <th className="th">قیمت واحد</th>
                <th className="th">تخفیف</th>
                <th className="th">جمع ردیف</th>
              </tr>
            </thead>
            <tbody>
              {items.map((item: Record<string, unknown>) => (
                <tr key={item.id as number} className="border-t border-slate-100">
                  <td className="td text-sm">{item.title as string}</td>
                  <td className="td text-xs">{faNumber(String(item.quantity))}</td>
                  <td className="td text-xs">{money(item.unit_price as number, false)}</td>
                  <td className="td text-xs">{money(item.discount as number, false)}</td>
                  <td className="td text-sm font-black">{money(item.line_total as number, false)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        <div className="space-y-4">
          <div className="card space-y-2 text-sm">
            <Row label="جمع اقلام" value={money(inv.subtotal)} />
            <Row label="تخفیف" value={money(inv.discount_total)} />
            <Row label="حمل و نقل" value={money(inv.shipping_cost)} />
            <Row label="سایر هزینه" value={money(inv.other_cost)} />
            <div className="border-t border-slate-100 pt-2">
              <Row label="مبلغ نهایی" value={money(inv.grand_total)} strong />
            </div>
            <Row label="بهای تمام‌شده" value={money(inv.cost_total)} />
            <div className="border-t border-slate-100 pt-2 text-xs text-slate-500">
              <Row label="تخصیص‌های پرداخت" value={money(amt.allocated ?? 0)} />
              <Row label="اسناد اعتباری" value={money(amt.credited ?? 0)} />
              <Row label="مانده" value={money(amt.due ?? 0)} strong />
            </div>
          </div>

          <div className="card text-sm">
            <h3 className="mb-2 text-xs font-black text-slate-500">اطلاعات</h3>
            <dl className="space-y-1">
              <Row label="مشتری" value={(inv.party as { display_name: string })?.display_name ?? "—"} />
              {inv.partner && (
                <Row label="همکار فروش" value={(inv.partner as { display_name: string }).display_name} />
              )}
              <Row label="تاریخ صدور" value={inv.issue_date ? formatJalali(inv.issue_date) : "—"} />
              <Row label="تاریخ سررسید" value={inv.due_date ? formatJalali(inv.due_date) : "—"} />
              {inv.cancel_reason && <Row label="علت لغو" value={inv.cancel_reason} />}
            </dl>
          </div>
        </div>
      </div>

      <div className="grid gap-6 lg:grid-cols-2">
        <div className="card overflow-hidden !p-0">
          <h2 className="border-b border-slate-100 px-5 py-3 text-sm font-black text-slate-700">
            سند حسابداری {journal ? `(${(journal as { number: string }).number})` : ""}
          </h2>
          {journal ? (
            <table className="w-full">
              <tbody>
                {(journalLines ?? []).map((line) => (
                  <tr key={line.id} className="border-b border-slate-50">
                    <td className="td text-xs">
                      <span className="font-mono" dir="ltr">
                        {(line.account as { code: string }).code}
                      </span>{" "}
                      {(line.account as { name: string }).name}
                      <div className="text-slate-400">{line.description}</div>
                    </td>
                    <td className="td text-left text-xs font-black">{line.debit ? money(line.debit, false) : "—"}</td>
                    <td className="td text-left text-xs font-black">{line.credit ? money(line.credit, false) : "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : (
            <p className="px-5 py-4 text-sm text-slate-400">هنوز سندی ثبت نشده (پیش‌نویس).</p>
          )}
        </div>

        <div className="card overflow-hidden !p-0">
          <h2 className="border-b border-slate-100 px-5 py-3 text-sm font-black text-slate-700">
            تاریخچه وضعیت
          </h2>
          <ul className="divide-y divide-slate-50">
            {(history ?? []).map((h) => (
              <li key={h.id} className="px-5 py-2 text-xs">
                <span className="font-bold">
                  {h.from_status ? statusInfo(h.from_status).label : "—"} ← {statusInfo(h.to_status).label}
                </span>
                <div className="text-slate-500">
                  {formatJalali(h.created_at, true)} — {h.description}
                </div>
              </li>
            ))}
            {(history ?? []).length === 0 && <li className="px-5 py-4 text-slate-400">موردی نیست</li>}
          </ul>
        </div>
      </div>
    </div>
  );
}

function Row({ label, value, strong }: { label: string; value: string; strong?: boolean }) {
  return (
    <div className={`flex justify-between ${strong ? "font-black text-brand" : ""}`}>
      <span className={strong ? "" : "text-slate-500"}>{label}</span>
      <span>{value}</span>
    </div>
  );
}
