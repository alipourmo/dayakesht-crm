import Link from "next/link";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import { money, faNumber } from "@/lib";
import ProductForm from "@/components/ProductForm";
import CsvImport from "@/components/CsvImport";
import { importProductsCsv } from "@/actions/import";

export const dynamic = "force-dynamic";

export default async function ProductsPage({
  searchParams,
}: {
  searchParams: Promise<{ q?: string }>;
}) {
  const user = await requireUser();
  const params = await searchParams;
  const q = (params.q ?? "").trim();
  const admin = adminClient();

  let query = admin
    .from("products")
    .select(
      "id, code, name, brand, is_active, category:product_categories(name), product_variants(id, sku, title, unit:units(name), prices:product_prices(price, starts_on))",
      { count: "exact" }
    )
    .order("id", { ascending: false })
    .limit(100);
  if (q) query = query.or(`name.ilike.%${q}%,code.ilike.%${q}%`);

  const [{ data, count }, { data: units }, { data: categories }] = await Promise.all([
    query,
    admin.from("units").select("id, code, name").order("id"),
    admin.from("product_categories").select("id, name").order("id"),
  ]);

  const latestPrice = (prices: { price: number; starts_on: string }[] | null | undefined): number | null => {
    if (!prices || prices.length === 0) return null;
    const sorted = [...prices].sort((a, b) => (a.starts_on < b.starts_on ? 1 : -1));
    return sorted[0].price;
  };

  // embed تک‌به‌چند در زمان اجرا object است؛ بدون تایپ‌های تولیدی TS آرایه می‌بیند.
  const categoryName = (c: unknown): string | undefined => {
    if (Array.isArray(c)) return (c[0] as { name?: string } | undefined)?.name;
    return (c as { name?: string } | null | undefined)?.name;
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-xl font-black text-brand">
          نهاده‌ها <span className="text-sm font-bold text-slate-400">({faNumber(count ?? 0)})</span>
        </h1>
        <div className="flex flex-wrap items-center gap-2">
          <a href="/api/export/products" className="btn-ghost">
            خروجی CSV
          </a>
          {hasPermission(user, "products.manage") && (
            <CsvImport action={importProductsCsv} label="ایمپورت CSV" />
          )}
        </div>
      </div>

      <form className="flex gap-2" method="get">
        <input name="q" defaultValue={q} placeholder="جستجوی نام یا کد…" className="input max-w-sm" />
        <button className="btn-ghost">جستجو</button>
      </form>

      <div className="card overflow-x-auto !p-0">
        <table className="w-full">
          <thead className="bg-slate-50">
            <tr>
              <th className="th">کد</th>
              <th className="th">نام / دسته</th>
              <th className="th">بسته‌بندی‌ها</th>
              <th className="th">قیمت جاری (تومان)</th>
              <th className="th"> </th>
            </tr>
          </thead>
          <tbody>
            {(data ?? []).map((p) => (
              <tr key={p.id} className="border-t border-slate-100 hover:bg-slate-50">
                <td className="td font-mono text-xs" dir="ltr">{p.code}</td>
                <td className="td">
                  <div className="font-bold">{p.name}</div>
                  <div className="text-xs text-slate-400">
                    {[categoryName(p.category), p.brand].filter(Boolean).join(" · ") || "—"}
                  </div>
                </td>
                <td className="td text-xs text-slate-600">
                  {(p.product_variants ?? []).map((v) => (
                    <div key={v.id}>
                      {v.title} <span className="text-slate-400">({v.sku})</span>
                    </div>
                  ))}
                </td>
                <td className="td font-black">
                  {(p.product_variants ?? []).map((v) => (
                    <div key={v.id}>
                      {money(latestPrice(v.prices), false)}
                    </div>
                  ))}
                </td>
                <td className="td text-left">
                  {hasPermission(user, "products.manage") && (
                    <Link
                      href={`/products/${p.id}/edit`}
                      className="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-bold text-slate-600 hover:border-brand hover:text-brand"
                    >
                      ویرایش
                    </Link>
                  )}
                </td>
              </tr>
            ))}
            {(data ?? []).length === 0 && (
              <tr>
                <td colSpan={5} className="td py-8 text-center text-slate-400">
                  نهاده‌ای ثبت نشده است
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      {hasPermission(user, "products.manage") && (
        <div className="grid gap-6 lg:grid-cols-3">
          <div className="lg:col-span-2">
            <h2 className="mb-3 text-sm font-black text-slate-700">نهاده جدید</h2>
            <ProductForm units={units ?? []} categories={categories ?? []} />
          </div>
          <div>
            <h2 className="mb-3 text-sm font-black text-slate-700">دسته‌بندی‌ها</h2>
            <div className="card text-sm">
              <ul className="mb-3 space-y-1">
                {(categories ?? []).map((c) => (
                  <li key={c.id} className="border-b border-slate-50 pb-1">
                    {c.name}
                  </li>
                ))}
                {(categories ?? []).length === 0 && <li className="text-slate-400">دسته‌ای نیست</li>}
              </ul>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
