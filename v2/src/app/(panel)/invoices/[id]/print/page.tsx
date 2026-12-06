import { notFound, redirect } from "next/navigation";
import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import { money, faNumber, formatJalali } from "@/lib";
import { statusInfo } from "@/lib/status";
import PrintToolbar from "@/components/PrintToolbar";

export const dynamic = "force-dynamic";

interface PrintItem {
  id: number;
  title: string;
  quantity: number;
  unit_price: number;
  discount: number;
  line_total: number;
  sort_order: number;
  variant: { sku: string; product: { name: string } | null } | null;
}

interface PartyInfo {
  id: number;
  display_name: string;
  mobile: string | null;
  phone: string | null;
  address: string | null;
  province: string | null;
  city: string | null;
}

/**
 * نسخه چاپی فاکتور — خروجی PDF از طریق گزینه «ذخیره به‌صورت PDF» مرورگر؛
 * اندازه کاغذ با @page (A4 یا A5) تعیین می‌شود.
 */
export default async function InvoicePrintPage({
  params,
  searchParams,
}: {
  params: Promise<{ id: string }>;
  searchParams: Promise<{ size?: string }>;
}) {
  const user = await requireUser();
  if (!hasPermission(user, "invoices.view")) redirect("/invoices");

  const { id } = await params;
  const invoiceId = Number(id);
  if (!invoiceId) notFound();
  const size: "a4" | "a5" = (await searchParams).size === "a5" ? "a5" : "a4";

  const admin = adminClient();
  const [{ data: inv }, { data: amounts }, { data: settingRows }] = await Promise.all([
    admin
      .from("invoices")
      .select(
        `*,
         party:parties!fk_invoice_party(id, display_name, mobile, phone, address, province, city),
         partner:parties!fk_invoice_partner(id, display_name),
         invoice_items(*, variant:product_variants(sku, product:products(name)))`
      )
      .eq("id", invoiceId)
      .maybeSingle(),
    admin.rpc("invoice_amounts", { p_invoice_id: invoiceId }),
    admin
      .from("settings")
      .select("setting_key, setting_value")
      .in("setting_key", [
        "company_legal_name",
        "company_address",
        "company_phone",
        "company_national_id",
        "invoice_footer",
      ]),
  ]);
  if (!inv) notFound();

  const settings: Record<string, string> = {};
  for (const r of (settingRows ?? []) as { setting_key: string; setting_value: string | null }[]) {
    settings[r.setting_key] = r.setting_value ?? "";
  }

  const amt = (amounts ?? {}) as { allocated?: number; credited?: number; due?: number };
  const items = ((inv as { invoice_items?: PrintItem[] }).invoice_items ?? [])
    .slice()
    .sort((a, b) => a.sort_order - b.sort_order);
  const party = (inv as unknown as { party: PartyInfo | null }).party;
  const partner = (inv as unknown as { partner: { id: number; display_name: string } | null }).partner;
  const record = inv as unknown as {
    number: string | null;
    status: string;
    channel: string;
    issue_date: string | null;
    due_date: string | null;
    notes: string | null;
    subtotal: number;
    discount_total: number;
    shipping_cost: number;
    other_cost: number;
    grand_total: number;
    cost_total: number;
    cancel_reason: string | null;
  };

  const cityLine = [party?.province, party?.city].filter(Boolean).join("، ");

  return (
    <div className="min-h-screen bg-slate-200 pb-10 print:bg-white">
      <style>{`@page { size: ${size.toUpperCase()} portrait; margin: ${size === "a5" ? "10mm" : "12mm"}; }`}</style>

      <div className="sticky top-0 z-10 pt-4">
        <PrintToolbar id={invoiceId} size={size} />
      </div>

      <div className={`invoice-sheet ${size === "a5" ? "invoice-sheet-a5" : ""}`}>
        {/* سربرگ */}
        <div className="flex items-start justify-between gap-4 border-b-2 border-[#0D4741] pb-3">
          <div>
            <div className="text-base font-black text-[#0D4741]">
              {settings.company_legal_name || "—"}
            </div>
            <div className="mt-1 text-[11px] leading-5 text-slate-600">
              {settings.company_address && <div>{settings.company_address}</div>}
              <div className="flex flex-wrap gap-x-4">
                {settings.company_phone && <span>تلفن: {settings.company_phone}</span>}
                {settings.company_national_id && <span>کد ملی: {settings.company_national_id}</span>}
              </div>
            </div>
          </div>
          <div className="text-left">
            <div className="text-base font-black">فاکتور فروش</div>
            <div className="mt-1 space-y-0.5 text-[11px] text-slate-600">
              <div>
                شماره:{" "}
                <b className="font-black text-slate-800">
                  {record.number ?? `پیش‌نویس #${faNumber(invoiceId)}`}
                </b>
              </div>
              <div>تاریخ صدور: {record.issue_date ? formatJalali(record.issue_date) : "—"}</div>
              {record.due_date && <div>سررسید: {formatJalali(record.due_date)}</div>}
              <div>
                وضعیت: <b className="font-bold">{statusInfo(record.status).label}</b> — کانال:{" "}
                <b className="font-bold">{statusInfo(record.channel).label}</b>
              </div>
            </div>
          </div>
        </div>

        {/* طرف‌حساب‌ها */}
        <div className="mt-3 grid grid-cols-2 gap-3 text-[11px]">
          <div className="rounded-lg border border-slate-300 p-2.5">
            <div className="mb-1 font-black text-[#0D4741]">خریدار</div>
            <div className="font-bold">{party?.display_name ?? "—"}</div>
            <div className="mt-0.5 leading-5 text-slate-600">
              {party?.mobile && <div>موبایل: {party.mobile}</div>}
              {party?.phone && <div>تلفن: {party.phone}</div>}
              {(cityLine || party?.address) && (
                <div>
                  {cityLine && <span>{cityLine} — </span>}
                  {party?.address}
                </div>
              )}
            </div>
          </div>
          <div className="rounded-lg border border-slate-300 p-2.5">
            <div className="mb-1 font-black text-[#0D4741]">{partner ? "همکار فروش" : "فروشنده"}</div>
            {partner ? (
              <div className="font-bold">{partner.display_name}</div>
            ) : (
              <div className="leading-5 text-slate-600">
                {settings.company_legal_name || "—"}
                <div className="text-[10px]">امضا و مهر فروشنده در پایین صفحه</div>
              </div>
            )}
          </div>
        </div>

        {/* اقلام */}
        <table className="mt-3 text-[11px]">
          <thead>
            <tr>
              <th className="w-8">#</th>
              <th>شرح</th>
              <th className="w-16">تعداد</th>
              <th className="w-28">قیمت واحد</th>
              <th className="w-24">تخفیف</th>
              <th className="w-28">جمع ردیف</th>
            </tr>
          </thead>
          <tbody>
            {items.map((item, i) => (
              <tr key={item.id}>
                <td className="text-center">{faNumber(i + 1)}</td>
                <td>
                  <div className="font-bold">{item.title}</div>
                  {item.variant && (
                    <div className="text-[10px] text-slate-500" dir="ltr">
                      {item.variant.product?.name ? `${item.variant.product.name} — ` : ""}
                      {item.variant.sku}
                    </div>
                  )}
                </td>
                <td className="text-center">{faNumber(String(item.quantity))}</td>
                <td className="text-left">{money(item.unit_price, false)}</td>
                <td className="text-left">{money(item.discount, false)}</td>
                <td className="text-left font-bold">{money(item.line_total, false)}</td>
              </tr>
            ))}
            {items.length === 0 && (
              <tr>
                <td colSpan={6} className="text-center text-slate-400">
                  اقلامی ثبت نشده است
                </td>
              </tr>
            )}
          </tbody>
        </table>

        {/* جمع‌ها + امضا */}
        <div className="mt-3 flex items-start justify-between gap-6">
          <div className="flex-1 text-[11px] text-slate-600">
            {record.notes && (
              <div className="mb-2 rounded-lg border border-slate-200 p-2">
                <b className="font-black text-slate-700">توضیحات:</b> {record.notes}
              </div>
            )}
            {record.cancel_reason && (
              <div className="mb-2 text-red-700">
                <b>علت لغو:</b> {record.cancel_reason}
              </div>
            )}
            <div className="mt-8 flex gap-8">
              <div className="flex-1 border-t border-dashed border-slate-400 pt-1 text-center font-bold">
                امضا خریدار
              </div>
              <div className="flex-1 border-t border-dashed border-slate-400 pt-1 text-center font-bold">
                امضا / مهر فروشنده
              </div>
            </div>
          </div>

          <div className="w-60 shrink-0 rounded-lg border border-slate-300 text-[11px]">
            <Row label="جمع اقلام" value={money(record.subtotal, false)} />
            <Row label="تخفیف" value={money(record.discount_total, false)} />
            <Row label="حمل و نقل" value={money(record.shipping_cost, false)} />
            <Row label="سایر هزینه" value={money(record.other_cost, false)} />
            <div className="border-t-2 border-slate-400">
              <Row label="مبلغ نهایی (تومان)" value={money(record.grand_total, false)} strong />
            </div>
            <Row label="بهای تمام‌شده" value={money(record.cost_total, false)} />
            <Row label="تخصیص پرداخت‌ها" value={money(amt.allocated ?? 0, false)} />
            <div className="border-t border-slate-300 bg-slate-50">
              <Row label="مانده" value={money(amt.due ?? 0, false)} strong />
            </div>
          </div>
        </div>

        {/* پاورقی */}
        <div className="mt-4 border-t border-slate-300 pt-2 text-center text-[10px] leading-5 text-slate-500">
          {settings.invoice_footer || "این سند صرفاً برای مدیریت داخلی صادر شده است."}
        </div>
      </div>
    </div>
  );
}

function Row({ label, value, strong }: { label: string; value: string; strong?: boolean }) {
  return (
    <div
      className={`flex justify-between border-b border-slate-200 px-2.5 py-1.5 ${
        strong ? "font-black text-[#0D4741]" : ""
      }`}
    >
      <span className={strong ? "" : "text-slate-500"}>{label}</span>
      <span>{value}</span>
    </div>
  );
}
