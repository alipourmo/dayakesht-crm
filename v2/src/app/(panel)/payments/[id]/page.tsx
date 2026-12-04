import Link from "next/link";
import { notFound } from "next/navigation";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import { money, formatJalali } from "@/lib";
import { statusInfo } from "@/lib/status";
import { postPaymentAction } from "@/actions/payments";

export const dynamic = "force-dynamic";

export default async function PaymentDetailPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const user = await requireUser();
  const { id } = await params;
  const paymentId = Number(id);
  if (!paymentId) notFound();

  const admin = adminClient();
  const { data: pay } = await admin
    .from("payments")
    .select("*, party:parties(display_name), allocations:payment_allocations(*, invoice:invoices(number, grand_total))")
    .eq("id", paymentId)
    .maybeSingle();
  if (!pay) notFound();

  const [{ data: journal }, { data: journalLines }] = await Promise.all([
    pay.journal_entry_id
      ? admin.from("journal_entries").select("*").eq("id", pay.journal_entry_id).maybeSingle()
      : Promise.resolve({ data: null }),
    pay.journal_entry_id
      ? admin
          .from("journal_lines")
          .select("*, account:accounts(code, name)")
          .eq("journal_entry_id", pay.journal_entry_id)
      : Promise.resolve({ data: [] }),
  ]);

  const badge = statusInfo(pay.status);
  const typeBadge = statusInfo(pay.type);

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <Link href="/payments" className="text-xs font-bold text-slate-400 hover:text-brand">
            ← دریافت و پرداخت
          </Link>
          <h1 className="text-xl font-black text-brand">{pay.number}</h1>
          <div className="mt-1 flex gap-2">
            <span className={`badge ${typeBadge.className}`}>{typeBadge.label}</span>
            <span className={`badge ${badge.className}`}>{badge.label}</span>
          </div>
        </div>
        <div className="text-left">
          <div className="text-xs font-bold text-slate-500">مبلغ</div>
          <div className="text-xl font-black text-brand">{money(pay.amount)}</div>
        </div>
      </div>

      <div className="grid gap-6 lg:grid-cols-2">
        <div className="card text-sm">
          <dl className="space-y-2">
            <div className="flex justify-between">
              <span className="text-slate-500">طرف حساب</span>
              <Link href={`/parties/${(pay.party as { id?: number })?.id ?? ""}`} className="font-bold text-brand">
                {(pay.party as { display_name?: string })?.display_name ?? "—"}
              </Link>
            </div>
            <div className="flex justify-between">
              <span className="text-slate-500">تاریخ</span>
              <span className="font-bold">{formatJalali(pay.payment_date, true)}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-slate-500">روش</span>
              <span className="font-bold">
                {{ cash: "نقدی", card: "کارت", bank_transfer: "انتقال بانکی", online: "آنلاین", cheque: "چک", other: "سایر" }[
                  pay.method as string
                ] ?? pay.method}
              </span>
            </div>
            {pay.tracking_number && (
              <div className="flex justify-between">
                <span className="text-slate-500">شماره پیگیری</span>
                <span className="font-bold" dir="ltr">{pay.tracking_number}</span>
              </div>
            )}
            {pay.notes && (
              <div className="flex justify-between">
                <span className="text-slate-500">یادداشت</span>
                <span className="font-bold">{pay.notes}</span>
              </div>
            )}
          </dl>

          {(pay.allocations ?? []).length > 0 && (
            <div className="mt-4 border-t border-slate-100 pt-3">
              <h3 className="mb-2 text-xs font-black text-slate-500">تخصیص‌ها</h3>
              <ul className="space-y-1">
                {(pay.allocations as { id: number; amount: number; invoice: { number: string | null } }[]).map(
                  (alloc) => (
                    <li key={alloc.id} className="flex justify-between text-xs">
                      <span className="font-bold">{alloc.invoice?.number ?? "—"}</span>
                      <span>{money(alloc.amount, false)} تومان</span>
                    </li>
                  )
                )}
              </ul>
            </div>
          )}

          {pay.status === "draft" && hasPermission(user, "payments.post") && (
            <form action={postPaymentAction} className="mt-4">
              <input type="hidden" name="id" value={pay.id} />
              <button className="btn-primary w-full">قطعی‌سازی و ثبت سند حسابداری</button>
            </form>
          )}
        </div>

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
                      <span className="font-mono" dir="ltr">{(line.account as { code: string }).code}</span>{" "}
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
      </div>
    </div>
  );
}
