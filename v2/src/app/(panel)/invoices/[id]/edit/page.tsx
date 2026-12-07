import { notFound, redirect } from "next/navigation";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import InvoiceForm from "@/components/InvoiceForm";
import { moneyInput } from "@/lib";
import { formatJalali, parseJalaliInput } from "@/lib/jalali";

export const dynamic = "force-dynamic";

export default async function EditInvoicePage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const user = await requireUser();
  const { id } = await params;
  const invoiceId = Number(id);
  if (!invoiceId) notFound();

  const admin = adminClient();
  const { data: inv } = await admin
    .from("invoices")
    .select("*, invoice_items(*)")
    .eq("id", invoiceId)
    .maybeSingle();
  if (!inv) notFound();

  const status = String(inv.status);
  const isDraft = status === "draft";
  const isIssued = ["issued", "partial", "paid"].includes(status);
  if (!isDraft && !isIssued) redirect(`/invoices/${invoiceId}`);
  // پیش‌نویس با مجوز ایجاد؛ صادرشده با مجوز صدور (بازنشر سند حسابداری)
  if (isDraft && !hasPermission(user, "invoices.create")) redirect("/invoices");
  if (isIssued && !hasPermission(user, "invoices.issue")) redirect(`/invoices/${invoiceId}`);

  const [{ data: parties }, { data: partners }, { data: variants }] = await Promise.all([
    admin.from("parties").select("id, display_name").eq("is_active", true).order("display_name").limit(500),
    admin
      .from("party_roles")
      .select("party:parties!inner(id, display_name, is_active)")
      .eq("role_code", "sales_partner")
      .order("id"),
    admin
      .from("product_variants")
      .select(
        "id, title, is_active, product:products!inner(name, is_active), unit:units!inner(name), prices:product_prices(price, starts_on, list:price_lists(code))"
      )
      .eq("is_active", true)
      .eq("products.is_active", true)
      .order("id")
      .limit(500),
  ]);

  const optionVariants = (variants ?? []).map((v) => {
    const prices = ((v as unknown as {
      prices: { price: number; starts_on: string; list: { code: string } | null }[];
    }).prices ?? [])
      .filter((p) => !p.list || p.list.code === "consumer")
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

  const items = (inv.invoice_items ?? []).sort(
    (a: { sort_order: number }, b: { sort_order: number }) => a.sort_order - b.sort_order
  );

  const invNumber = (inv as { number: string | null }).number ?? `#${invoiceId}`;

  return (
    <div className="space-y-4">
      <h1 className="text-xl font-black text-brand">
        {isDraft ? "ویرایش پیش‌نویس فاکتور " : "ویرایش فاکتور "}
        {invNumber}
      </h1>
      {!isDraft && (
        <p className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-xs font-bold leading-6 text-amber-900">
          این فاکتور صادر شده است. با ذخیره، سند حسابداری قبلی به‌صورت خودکار معکوس و سند جدید با
          مبالغ تازه ثبت می‌شود (هر دو در تاریخچه و دفتر باقی می‌مانند). دریافت‌های ثبت‌شده حفظ
          می‌شوند و مبلغ جدید نمی‌تواند از آن‌ها کمتر باشد.
        </p>
      )}
      <InvoiceForm
        invoiceId={invoiceId}
        issued={!isDraft}
        parties={(parties ?? []) as { id: number; display_name: string }[]}
        partners={optionPartners}
        variants={optionVariants}
        initial={{
          party_id: inv.party_id,
          channel: inv.channel,
          partner_id: inv.partner_id,
          issue_date: inv.issue_date ? formatJalali(inv.issue_date) : null,
          due_date: inv.due_date ? formatJalali(inv.due_date) : null,
          notes: inv.notes ?? "",
          discount: moneyInput(inv.discount_total),
          shipping: moneyInput(inv.shipping_cost),
          other: moneyInput(inv.other_cost),
          lines: items.map(
            (item: {
              variant_id: number | null;
              title: string;
              quantity: number;
              unit_price: number;
              discount: number;
            }) => ({
              variant_id: item.variant_id ? String(item.variant_id) : "",
              title: item.title,
              qty: String(item.quantity),
              price: moneyInput(item.unit_price),
              discount: moneyInput(item.discount),
            })
          ),
        }}
      />
    </div>
  );
}
