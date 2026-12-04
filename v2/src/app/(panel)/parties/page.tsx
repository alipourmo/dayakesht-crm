import Link from "next/link";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import { faNumber } from "@/lib";
import CsvImport from "@/components/CsvImport";
import { importPartiesCsv } from "@/actions/import";

export const dynamic = "force-dynamic";

const PAGE_SIZE = 20;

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

export default async function PartiesPage({
  searchParams,
}: {
  searchParams: Promise<{ q?: string; page?: string }>;
}) {
  const user = await requireUser();
  const params = await searchParams;
  const q = (params.q ?? "").trim();
  const page = Math.max(1, Number(params.page ?? 1) || 1);
  const admin = adminClient();

  let query = admin
    .from("parties")
    .select("id, name, family, display_name, mobile, type, is_active, party_roles(role_code)", {
      count: "exact",
    })
    .order("id", { ascending: false })
    .range((page - 1) * PAGE_SIZE, page * PAGE_SIZE - 1);
  if (q) {
    query = query.or(`name.ilike.%${q}%,family.ilike.%${q}%,mobile.ilike.%${q}%`);
  }
  const { data, count, error } = await query;
  if (error) {
    return <div className="card text-red-700">خطا در خواندن اشخاص: {error.message}</div>;
  }

  const pages = Math.max(1, Math.ceil((count ?? 0) / PAGE_SIZE));

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-xl font-black text-brand">
          اشخاص <span className="text-sm font-bold text-slate-400">({faNumber(count ?? 0)})</span>
        </h1>
        <div className="flex flex-wrap items-center gap-2">
          <a href="/api/export/parties" className="btn-ghost">
            خروجی CSV
          </a>
          {hasPermission(user, "parties.create") && (
            <>
              <CsvImport action={importPartiesCsv} label="ایمپورت CSV" />
              <Link href="/parties/new" className="btn-primary">
                + شخص جدید
              </Link>
            </>
          )}
        </div>
      </div>

      <form className="flex gap-2" method="get">
        <input name="q" defaultValue={q} placeholder="جستجوی نام، خانوادگی یا موبایل…" className="input max-w-sm" />
        <button className="btn-ghost">جستجو</button>
      </form>

      <div className="card overflow-x-auto !p-0">
        <table className="w-full">
          <thead className="bg-slate-50">
            <tr>
              <th className="th">نام</th>
              <th className="th">نقش‌ها</th>
              <th className="th">موبایل</th>
              <th className="th">نوع</th>
              <th className="th">وضعیت</th>
            </tr>
          </thead>
          <tbody>
            {(data ?? []).map((p) => (
              <tr key={p.id} className="border-t border-slate-100 hover:bg-slate-50">
                <td className="td">
                  <Link href={`/parties/${p.id}`} className="font-bold text-brand hover:underline">
                    {p.display_name}
                  </Link>
                </td>
                <td className="td text-xs text-slate-500">
                  {(p.party_roles ?? [])
                    .map((r) => ROLE_LABELS[r.role_code] ?? r.role_code)
                    .join("، ") || "—"}
                </td>
                <td className="td" dir="ltr">{p.mobile ?? "—"}</td>
                <td className="td text-xs">{p.type === "organization" ? "حقوقی" : "حقیقی"}</td>
                <td className="td">
                  <span className={`badge ${p.is_active ? "bg-emerald-100 text-emerald-700" : "bg-slate-100 text-slate-500"}`}>
                    {p.is_active ? "فعال" : "غیرفعال"}
                  </span>
                </td>
              </tr>
            ))}
            {(data ?? []).length === 0 && (
              <tr>
                <td colSpan={5} className="td py-8 text-center text-slate-400">
                  شخصی یافت نشد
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
              href={`/parties?${new URLSearchParams({ ...(q ? { q } : {}), page: String(p) })}`}
              className={`rounded px-3 py-1 text-sm font-bold ${
                p === page ? "bg-brand text-white" : "bg-white text-slate-600 border border-slate-200"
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
