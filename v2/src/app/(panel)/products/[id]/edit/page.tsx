import Link from "next/link";
import { notFound, redirect } from "next/navigation";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import { moneyInput } from "@/lib";
import ProductForm, { type EditableProduct, type EditableVariant } from "@/components/ProductForm";

export const dynamic = "force-dynamic";

interface VariantRow {
  id: number;
  sku: string;
  title: string;
  unit_id: number;
  prices: { price: number; starts_on: string; list: { code: string } | null }[];
  costs: { cost: number; effective_on: string }[];
}

export default async function EditProductPage({ params }: { params: Promise<{ id: string }> }) {
  const user = await requireUser();
  if (!hasPermission(user, "products.manage")) redirect("/products");

  const { id } = await params;
  const productId = Number(id);
  if (!productId) notFound();

  const admin = adminClient();
  const [{ data: product }, { data: units }, { data: categories }] = await Promise.all([
    admin
      .from("products")
      .select(
        `id, code, name, category_id, brand, description,
         product_variants(id, sku, title, unit_id,
           prices:product_prices(price, starts_on, list:price_lists(code)),
           costs:product_cost_history(cost, effective_on))`
      )
      .eq("id", productId)
      .maybeSingle(),
    admin.from("units").select("id, code, name").order("id"),
    admin.from("product_categories").select("id, name").order("id"),
  ]);
  if (!product) notFound();

  const row = product as unknown as EditableProduct & { product_variants: VariantRow[] | null };
  const variants = [...(row.product_variants ?? [])].sort((a, b) => a.id - b.id);
  const primary = variants[0];

  const consumerPrices = (primary?.prices ?? [])
    .filter((p) => !p.list || p.list.code === "consumer")
    .sort((a, b) => (a.starts_on < b.starts_on ? 1 : -1));
  const latestCost = (primary?.costs ?? [])
    .slice()
    .sort((a, b) => (a.effective_on < b.effective_on ? 1 : -1))[0];

  const editableProduct: EditableProduct = {
    id: row.id,
    code: row.code,
    name: row.name,
    category_id: row.category_id,
    brand: row.brand,
    description: row.description,
  };
  const editableVariant: EditableVariant | undefined = primary
    ? { sku: primary.sku, title: primary.title, unit_id: primary.unit_id }
    : undefined;

  return (
    <div className="space-y-4">
      <Link href="/products" className="text-xs font-bold text-slate-500 hover:text-brand">
        ← نهاده‌ها
      </Link>
      <h1 className="text-xl font-black text-brand">ویرایش نهاده</h1>
      <ProductForm
        units={(units ?? []) as { id: number; name: string }[]}
        categories={(categories ?? []) as { id: number; name: string }[]}
        product={editableProduct}
        variant={editableVariant}
        currentPrice={consumerPrices[0] ? moneyInput(consumerPrices[0].price) : ""}
        currentCost={latestCost ? moneyInput(latestCost.cost) : ""}
        variantCount={variants.length}
      />
    </div>
  );
}
