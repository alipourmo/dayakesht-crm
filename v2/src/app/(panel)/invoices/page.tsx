import Link from "next/link";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import { money, formatJalali, faNumber } from "@/lib";
import { statusInfo } from "@/lib/status";

export const dynamic = "force-dynamic";

const PAGE_SIZE = 20;

export default async function InvoicesPage({
  searchParams,
}: {
  searchParams: Promise<{ status?: string; page?: string }>;
}) {
  const user = await requireUser();
  const params = await searchParams;
  const status = params.status ?? "";
  const page = Math.max(1, Number(params.page ?? 1) || 1);
  const admin = adminClient();

  let query = admin
    .from("invoices")
    .select("id, number, status, channel, grand_total, issue_date, created_at, party:parties!fk_invoice_party(display_name)", {
      count: "exact",
    })
    .order("id", { ascending: false })
    .range((page - 1) * PAGE_SIZE, page * PAGE_SIZE - 1);
  if (status) query = query.eq("status", status);

  const { data, count, error } = await query;
  if (error) return <div className="card text-red-700">خطا: {error.message}</div>;

  const pages = Math.max(1, Math.ceil((count ?? 0) / PAGE_SIZE));
  const statuses = ["", "draft", "issued", "partial", "paid", "cancelled"];

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-black text-brand">
          فاکتورها <span className="text-sm font-bold text-slate-400">({faNumber(count ?? 0)})</span>
        </h1>
        {hasPermission(user, "invoices.create") && (
          <Link href="/invoices/new" className="btn-primary">
            + فاکتور جدید
          </Link>
        )}
      </div>

      <div className="flex flex-wrap gap-2">
        {statuses.map((s) => (
          <Link
            key={s || "all"}
            href={s ? `/invoices?status=${s}` : "/invoices"}
            className={`rounded-full px-3 py-1 text-xs font-bold ${
              status === s ? "bg-brand text-white" : "border border-slate-200 bg-white text-slate-600"
            }`}
          >
            {s ? statusInfo(s).label : "همه"}
          </Link>
        ))}
      </div>

      <div className="card overflow-x-auto !p-0">
        <table className="w-full">
          <thead className="bg-slate-50">
            <tr>
              <th className="th">شماره</th>
              <th className="th">مشتری</th>
              <th className="th">تاریخ</th>
              <th className="th">کانال</th>
              <th className="th">مبلغ (تومان)</th>
              <th className="th">وضعیت</th>
              <th className="th"> </th>
            </tr>
          </thead>
          <tbody>
            {(data ?? []).map((inv) => {
              const badge = statusInfo(inv.status);
              const channel = statusInfo(inv.channel);
              return (
                <tr key={inv.id} className="border-t border-slate-100 hover:bg-slate-50">
                  <td className="td">
                    <Link href={`/invoices/${inv.id}`} className="font-bold text-brand hover:underline">
                      {inv.number ?? `#${faNumber(inv.id)}`}
                    </Link>
                  </td>
                  <td className="td text-sm">
                    {(inv.party as { display_name?: string } | null)?.display_name ?? "—"}
                  </td>
                  <td className="td text-xs text-slate-500">
                    {inv.issue_date ? formatJalali(inv.issue_date) : "—"}
                  </td>
                  <td className="td">
                    <span className={`badge ${channel.className}`}>{channel.label}</span>
                  </td>
                  <td className="td font-black">{money(inv.grand_total, false)}</td>
                  <td className="td">
                    <span className={`badge ${badge.className}`}>{badge.label}</span>
                  </td>
                  <td className="td text-left">
                    {((inv.status === "draft" && hasPermission(user, "invoices.create")) ||
                      (["issued", "partial", "paid"].includes(inv.status) &&
                        hasPermission(user, "invoices.issue"))) && (
                      <Link
                        href={`/invoices/${inv.id}/edit`}
                        className="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-bold text-slate-600 hover:border-brand hover:text-brand"
                      >
                        ویرایش
                      </Link>
                    )}
                  </td>
                </tr>
              );
            })}
            {(data ?? []).length === 0 && (
              <tr>
                <td colSpan={7} className="td py-8 text-center text-slate-400">
                  فاکتوری یافت نشد
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      {pages > 1 && (
        <div className="flex gap-1">
          {Array.from({ length: pages }, (_, i) => i + 1).map((p) => (
            <Link
              key={p}
              href={`/invoices?${new URLSearchParams({ ...(status ? { status } : {}), page: String(p) })}`}
              className={`rounded px-3 py-1 text-sm font-bold ${
                p === page ? "bg-brand text-white" : "border border-slate-200 bg-white text-slate-600"
              }`}
            >
              {faNumber(p)}
            </Link>
          ))}
        </div>
      )}
    </div>
  );
}
