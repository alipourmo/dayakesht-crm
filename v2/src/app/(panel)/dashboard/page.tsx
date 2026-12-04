import Link from "next/link";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import { money, faNumber, formatJalali } from "@/lib";
import { statusInfo } from "@/lib/status";

export const dynamic = "force-dynamic";

export default async function DashboardPage() {
  const user = await requireUser();
  const admin = adminClient();

  const { data: rpc } = await admin.rpc("dashboard_stats");
  const stats = (rpc ?? {}) as Record<string, number>;

  const [{ data: recentInvoices }, { data: recentPayments }] = await Promise.all([
    admin
      .from("invoices")
      .select("id, number, status, channel, grand_total, issue_date, created_at, party:parties!fk_invoice_party(display_name)")
      .order("id", { ascending: false })
      .limit(8),
    admin
      .from("payments")
      .select("id, number, type, status, amount, payment_date, party:parties(display_name)")
      .order("id", { ascending: false })
      .limit(6),
  ]);

  const cards = [
    { label: "موجودی صندوق و بانک", value: money(stats.cash ?? 0), href: "/journal" },
    { label: "مطالبات باز", value: money(stats.receivable ?? 0), href: "/invoices" },
    { label: "فروش این ماه", value: money(stats.month_sales ?? 0), href: "/invoices" },
    { label: "اشخاص فعال", value: faNumber(stats.parties ?? 0), href: "/parties" },
    { label: "نهاده‌های فعال", value: faNumber(stats.products ?? 0), href: "/products" },
    { label: "فاکتورهای باز", value: faNumber(stats.invoices_open ?? 0), href: "/invoices" },
    { label: "پیش‌نویس‌ها", value: faNumber(stats.invoices_draft ?? 0), href: "/invoices" },
    { label: "چک‌های در جریان", value: faNumber(stats.checks_pending ?? 0), href: "/payments" },
  ];

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-black text-brand">داشبورد</h1>
        {hasPermission(user, "invoices.create") && (
          <Link href="/invoices/new" className="btn-primary">
            + فاکتور جدید
          </Link>
        )}
      </div>

      <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
        {cards.map((card) => (
          <Link key={card.label} href={card.href} className="card transition hover:shadow-md">
            <div className="text-xs font-bold text-slate-500">{card.label}</div>
            <div className="mt-1 text-lg font-black text-brand">{card.value}</div>
          </Link>
        ))}
      </div>

      <div className="grid gap-6 lg:grid-cols-2">
        <section className="card overflow-hidden !p-0">
          <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3">
            <h2 className="text-sm font-black text-slate-700">آخرین فاکتورها</h2>
            <Link href="/invoices" className="text-xs font-bold text-brand hover:underline">
              همه
            </Link>
          </div>
          <table className="w-full">
            <tbody>
              {(recentInvoices ?? []).map((inv) => {
                const badge = statusInfo(inv.status as string);
                return (
                  <tr key={inv.id} className="border-b border-slate-50 hover:bg-slate-50">
                    <td className="td">
                      <Link href={`/invoices/${inv.id}`} className="font-bold text-brand hover:underline">
                        {inv.number ?? `#${inv.id} (پیش‌نویس)`}
                      </Link>
                      <div className="text-xs text-slate-400">
                        {(inv.party as { display_name?: string } | null)?.display_name ?? "—"}
                      </div>
                    </td>
                    <td className="td text-left font-black">{money(inv.grand_total as number, false)}</td>
                    <td className="td text-left">
                      <span className={`badge ${badge.className}`}>{badge.label}</span>
                    </td>
                  </tr>
                );
              })}
              {(recentInvoices ?? []).length === 0 && (
                <tr>
                  <td className="td py-6 text-center text-slate-400">هنوز فاکتوری ثبت نشده است</td>
                </tr>
              )}
            </tbody>
          </table>
        </section>

        <section className="card overflow-hidden !p-0">
          <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3">
            <h2 className="text-sm font-black text-slate-700">آخرین دریافت‌ها و پرداخت‌ها</h2>
            <Link href="/payments" className="text-xs font-bold text-brand hover:underline">
              همه
            </Link>
          </div>
          <table className="w-full">
            <tbody>
              {(recentPayments ?? []).map((pay) => {
                const badge = statusInfo(pay.status as string);
                const typeBadge = statusInfo(pay.type as string);
                return (
                  <tr key={pay.id} className="border-b border-slate-50 hover:bg-slate-50">
                    <td className="td">
                      <div className="font-bold">{pay.number}</div>
                      <div className="text-xs text-slate-400">
                        {(pay.party as { display_name?: string } | null)?.display_name ?? "—"} ·{" "}
                        {formatJalali(pay.payment_date as string)}
                      </div>
                    </td>
                    <td className="td text-left">
                      <span className={`badge ${typeBadge.className}`}>{typeBadge.label}</span>
                    </td>
                    <td className="td text-left font-black">{money(pay.amount as number, false)}</td>
                    <td className="td text-left">
                      <span className={`badge ${badge.className}`}>{badge.label}</span>
                    </td>
                  </tr>
                );
              })}
              {(recentPayments ?? []).length === 0 && (
                <tr>
                  <td className="td py-6 text-center text-slate-400">هنوز تراکنشی ثبت نشده است</td>
                </tr>
              )}
            </tbody>
          </table>
        </section>
      </div>
    </div>
  );
}
