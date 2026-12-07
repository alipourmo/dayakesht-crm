import Link from "next/link";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import { money, formatJalali, faNumber } from "@/lib";
import { statusInfo } from "@/lib/status";
import { postPaymentAction } from "@/actions/payments";

export const dynamic = "force-dynamic";

const PAGE_SIZE = 20;

export default async function PaymentsPage({
  searchParams,
}: {
  searchParams: Promise<{ page?: string }>;
}) {
  const user = await requireUser();
  const params = await searchParams;
  const page = Math.max(1, Number(params.page ?? 1) || 1);
  const admin = adminClient();

  const { data, count, error } = await admin
    .from("payments")
    .select("id, number, type, status, amount, method, payment_date, party:parties(display_name)", {
      count: "exact",
    })
    .order("id", { ascending: false })
    .range((page - 1) * PAGE_SIZE, page * PAGE_SIZE - 1);
  if (error) return <div className="card text-red-700">خطا: {error.message}</div>;

  const pages = Math.max(1, Math.ceil((count ?? 0) / PAGE_SIZE));
  const canPost = hasPermission(user, "payments.post");

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-black text-brand">
          دریافت و پرداخت <span className="text-sm font-bold text-slate-400">({faNumber(count ?? 0)})</span>
        </h1>
        {hasPermission(user, "payments.create") && (
          <Link href="/payments/new" className="btn-primary">
            + تراکنش جدید
          </Link>
        )}
      </div>

      <div className="card overflow-x-auto !p-0">
        <table className="w-full">
          <thead className="bg-slate-50">
            <tr>
              <th className="th">شماره</th>
              <th className="th">طرف حساب</th>
              <th className="th">نوع</th>
              <th className="th">تاریخ</th>
              <th className="th">مبلغ (تومان)</th>
              <th className="th">وضعیت</th>
              <th className="th"></th>
            </tr>
          </thead>
          <tbody>
            {(data ?? []).map((pay) => {
              const badge = statusInfo(pay.status);
              const typeBadge = statusInfo(pay.type);
              return (
                <tr key={pay.id} className="border-t border-slate-100 hover:bg-slate-50">
                  <td className="td">
                    <Link href={`/payments/${pay.id}`} className="font-bold text-brand hover:underline">
                      {pay.number}
                    </Link>
                  </td>
                  <td className="td text-sm">
                    {(pay.party as { display_name?: string } | null)?.display_name ?? "—"}
                  </td>
                  <td className="td">
                    <span className={`badge ${typeBadge.className}`}>{typeBadge.label}</span>
                  </td>
                  <td className="td text-xs text-slate-500">{formatJalali(pay.payment_date)}</td>
                  <td className="td font-black">{money(pay.amount, false)}</td>
                  <td className="td">
                    <span className={`badge ${badge.className}`}>{badge.label}</span>
                  </td>
                  <td className="td text-left">
                    {pay.status === "draft" && canPost && (
                      <form action={postPaymentAction}>
                        <input type="hidden" name="id" value={pay.id} />
                        <button className="btn-light !px-3 !py-1 text-xs">قطعی‌سازی</button>
                      </form>
                    )}
                  </td>
                </tr>
              );
            })}
            {(data ?? []).length === 0 && (
              <tr>
                <td colSpan={7} className="td py-8 text-center text-slate-400">
                  تراکنشی ثبت نشده است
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
              href={`/payments?page=${p}`}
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
