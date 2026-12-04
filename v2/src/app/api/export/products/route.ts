import { requireUser, hasPermission } from "@/lib/auth";
import { adminClient } from "@/lib/supabase/admin";
import { buildCsv } from "@/lib/csv";
import { formatJalali } from "@/lib/jalali";

export const dynamic = "force-dynamic";

interface ProductExportRow {
  code: string;
  name: string;
  brand: string | null;
  description: string | null;
  category: { name: string } | null;
  product_variants: {
    sku: string;
    title: string;
    unit: { name: string } | null;
    prices: { price: number; starts_on: string; list: { code: string } | null }[];
    costs: { cost: number; effective_on: string }[];
  }[];
}

const HEADERS = [
  "کد محصول",
  "نام محصول",
  "دسته",
  "برند",
  "توضیحات",
  "واحد",
  "عنوان بسته",
  "SKU",
  "قیمت (تومان)",
  "بهای تمام‌شده (تومان)",
  "تاریخ قیمت",
];

/** خروجی CSV نهاده‌ها — یک ردیف به ازای هر بسته‌بندی (round-trip با ایمپورت). */
export async function GET() {
  const user = await requireUser();
  if (!hasPermission(user, "products.view")) return new Response("forbidden", { status: 403 });

  const admin = adminClient();
  const { data, error } = await admin
    .from("products")
    .select(
      `code, name, brand, description,
       category:product_categories(name),
       product_variants(sku, title, unit:units(name),
         prices:product_prices(price, starts_on, list:price_lists(code)),
         costs:product_cost_history(cost, effective_on))`
    )
    .order("id", { ascending: false })
    .limit(10000);
  if (error) return new Response("query failed", { status: 500 });

  const rows: string[][] = [HEADERS];
  for (const p of (data ?? []) as unknown as ProductExportRow[]) {
    const variants = p.product_variants ?? [];
    if (variants.length === 0) {
      rows.push([p.code, p.name, p.category?.name ?? "", p.brand ?? "", p.description ?? "", "", "", "", "", "", ""]);
      continue;
    }
    for (const v of variants) {
      const consumerPrices = (v.prices ?? [])
        .filter((pr) => !pr.list || pr.list.code === "consumer")
        .sort((a, b) => (a.starts_on < b.starts_on ? 1 : -1));
      const latestPrice = consumerPrices[0];
      const latestCost = (v.costs ?? []).slice().sort((a, b) => (a.effective_on < b.effective_on ? 1 : -1))[0];
      rows.push([
        p.code,
        p.name,
        p.category?.name ?? "",
        p.brand ?? "",
        p.description ?? "",
        v.unit?.name ?? "",
        v.title,
        v.sku,
        latestPrice ? String(Math.trunc(latestPrice.price / 10)) : "",
        latestCost ? String(Math.trunc(latestCost.cost / 10)) : "",
        latestPrice ? formatJalali(latestPrice.starts_on) : latestCost ? formatJalali(latestCost.effective_on) : "",
      ]);
    }
  }

  return new Response("\uFEFF" + buildCsv(rows), {
    headers: {
      "Content-Type": "text/csv; charset=utf-8",
      "Content-Disposition": 'attachment; filename="dayakesht-products.csv"',
    },
  });
}
