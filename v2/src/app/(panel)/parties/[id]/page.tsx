import Link from "next/link";
import { notFound } from "next/navigation";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import { money, formatJalali } from "@/lib";
import { statusInfo } from "@/lib/status";
import PartyForm from "@/components/PartyForm";

export const dynamic = "force-dynamic";

const ROLE_LABELS: Record<string, string> = {
  customer: "مشتری",
  farmer: "کشاورز",
  store: "فروشگاه",
  distributor: "توزیع‌کننده",
  supplier: "تأمین‌کننده",
  sales_partner: "همکار فروش",
  expert: "کارشناس",
  service_provider: "خدمات",
  laboratory: "آزمایشگاه",
};

export default async function PartyDetailPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const user = await requireUser();
  const { id } = await params;
  const partyId = Number(id);
  if (!partyId) notFound();

  const admin = adminClient();
  const { data: party } = await admin
    .from("parties")
    .select("*, party_roles(role_code)")
    .eq("id", partyId)
    .maybeSingle();
  if (!party) notFound();

  const [{ data: balance }, { data: invoices }, { data: payments }] = await Promise.all([
    admin.rpc("party_balance", { p_party_id: partyId }),
    admin
      .from("invoices")
      .select("id, number, status, grand_total, issue_date")
      .eq("party_id", partyId)
      .order("id", { ascending: false })
      .limit(10),
    admin
      .from("payments")
      .select("id, number, type, status, amount, payment_date")
      .eq("party_id", partyId)
      .order("id", { ascending: false })
      .limit(10),
  ]);

  const roles = (party.party_roles ?? []).map((r: { role_code: string }) => r.role_code);

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div>
          <Link href="/parties" className="text-xs font-bold text-slate-400 hover:text-brand">
            ← اشخاص
          </Link>
          <h1 className="text-xl font-black text-brand">{party.display_name}</h1>
        </div>
        <div className="text-left">
          <div className="text-xs font-bold text-slate-500">مانده حساب (دریافتنی)</div>
          <div className={`text-xl font-black ${Number(balance) > 0 ? "text-red-700" : "text-emerald-700"}`}>
            {money(Number(balance ?? 0))}
          </div>
        </div>
      </div>

      <div className="grid gap-6 lg:grid-cols-2">
        <section className="card">
          <h2 className="mb-3 text-sm font-black text-slate-700">اطلاعات پایه</h2>
          <dl className="grid grid-cols-2 gap-y-2 text-sm">
            <dt className="text-slate-500">نوع</dt>
            <dd className="font-bold">{party.type === "organization" ? "حقوقی" : "حقیقی"}</dd>
            <dt className="text-slate-500">موبایل</dt>
            <dd className="font-bold" dir="ltr">{party.mobile ?? "—"}</dd>
            <dt className="text-slate-500">تلفن</dt>
            <dd className="font-bold" dir="ltr">{party.phone ?? "—"}</dd>
            <dt className="text-slate-500">کد ملی</dt>
            <dd className="font-bold" dir="ltr">{party.national_id ?? "—"}</dd>
            <dt className="text-slate-500">استان/شهر</dt>
            <dd className="font-bold">{[party.province, party.city].filter(Boolean).join("، ") || "—"}</dd>
            <dt className="text-slate-500">نشانی</dt>
            <dd className="font-bold">{party.address ?? "—"}</dd>
            <dt className="text-slate-500">نقش‌ها</dt>
            <dd className="font-bold">
              {roles.map((r: string) => ROLE_LABELS[r] ?? r).join("، ") || "—"}
            </dd>
            <dt className="text-slate-500">تاریخ ثبت</dt>
            <dd className="font-bold">{formatJalali(party.created_at)}</dd>
          </dl>
        </section>

        <section className="card overflow-hidden !p-0">
          <h2 className="border-b border-slate-100 px-5 py-3 text-sm font-black text-slate-700">
            آخرین فاکتورها
          </h2>
          <table className="w-full">
            <tbody>
              {(invoices ?? []).map((inv) => {
                const badge = statusInfo(inv.status);
                return (
                  <tr key={inv.id} className="border-b border-slate-50">
                    <td className="td">
                      <Link href={`/invoices/${inv.id}`} className="font-bold text-brand hover:underline">
                        {inv.number ?? `#${inv.id}`}
                      </Link>
                      <div className="text-xs text-slate-400">{inv.issue_date ? formatJalali(inv.issue_date) : "پیش‌نویس"}</div>
                    </td>
                    <td className="td text-left font-black">{money(inv.grand_total, false)}</td>
                    <td className="td text-left">
                      <span className={`badge ${badge.className}`}>{badge.label}</span>
                    </td>
                  </tr>
                );
              })}
              {(invoices ?? []).length === 0 && (
                <tr>
                  <td className="td py-5 text-center text-sm text-slate-400">فاکتوری ندارد</td>
                </tr>
              )}
            </tbody>
          </table>
          {(payments ?? []).length > 0 && (
            <div className="border-t border-slate-100 px-5 py-3">
              <h3 className="mb-2 text-xs font-black text-slate-500">آخرین تراکنش‌ها</h3>
              <ul className="space-y-1 text-xs">
                {(payments ?? []).map((pay) => (
                  <li key={pay.id} className="flex justify-between">
                    <span>
                      {pay.number} — {pay.type === "receipt" ? "دریافت" : "پرداخت"} (
                      {formatJalali(pay.payment_date)})
                    </span>
                    <span className="font-black">{money(pay.amount, false)}</span>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </section>
      </div>

      {hasPermission(user, "parties.edit") && (
        <section>
          <h2 className="mb-3 text-sm font-black text-slate-700">ویرایش اطلاعات</h2>
          <PartyForm party={party} roles={roles} />
        </section>
      )}
    </div>
  );
}
