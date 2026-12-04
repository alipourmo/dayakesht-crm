import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import InvoiceForm from "@/components/InvoiceForm";
import { moneyInput, money } from "@/lib";
import { todayJalali, parseJalaliInput } from "@/lib/jalali";

export const dynamic = "force-dynamic";

export default async function NewInvoicePage() {
  const user = await requireUser();
  if (!hasPermission(user, "invoices.create")) {
    return <div className="card text-red-700">شما مجوز ایجاد فاکتور ندارید.</div>;
  }
  const admin = adminClient();

  const [{ data: parties }, { data: partners }, { data: variants }] = await Promise.all([
    admin
      .from("parties")
      .select("id, display_name")
      .eq("is_active", true)
      .order("display_name")
      .limit(500),
    admin
      .from("party_roles")
      .select("party:parties!inner(id, display_name, is_active)")
      .eq("role_code", "sales_partner")
      .order("id"),
    admin
      .from("product_variants")
      .select(
        "id, title, is_active, product:products!inner(name, is_active), unit:units!inner(name), prices:product_prices(price, starts_on)"
      )
      .eq("is_active", true)
      .eq("products.is_active", true)
      .order("id")
      .limit(500),
  ]);

  const consumerList = await admin.from("price_lists").select("id").eq("code", "consumer").single();

  const optionVariants = (variants ?? []).map((v) => {
    const prices = ((v as unknown as { prices: { price: number; starts_on: string }[] }).prices ?? [])
      .filter(() => consumerList.data)
      .sort((a, b) => (a.starts_on < b.starts_on ? 1 : -1));
    return {
      id: v.id,
      title: v.title,
      product_name: (v as unknown as { product: { name: string } }).product.name,
      unit_name: (v as unknown as { unit: { name: string } }).unit.name,
      price: prices[0]?.price ?? null,
    };
  });

  const rawPartners = (partners ?? []) as unknown as {
    party: { id: number; display_name: string; is_active: boolean } | null;
  }[];
  const optionPartners = Array.from(
    new Map(
      rawPartners
        .map((p) => p.party)
        .filter((p): p is { id: number; display_name: string; is_active: boolean } => !!p && p.is_active)
        .map((p) => [p.id, p])
    ).values()
  );

  return (
    <div className="space-y-4">
      <h1 className="text-xl font-black text-brand">فاکتور جدید</h1>
      <InvoiceForm
        parties={(parties ?? []) as { id: number; display_name: string }[]}
        partners={optionPartners}
        variants={optionVariants}
      />
    </div>
  );
}
