import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import PaymentForm from "@/components/PaymentForm";

export const dynamic = "force-dynamic";

export default async function NewPaymentPage() {
  const user = await requireUser();
  if (!hasPermission(user, "payments.create")) {
    return <div className="card text-red-700">شما مجوز ثبت تراکنش ندارید.</div>;
  }
  const admin = adminClient();

  const [{ data: parties }, { data: openInvoices }] = await Promise.all([
    admin.from("parties").select("id, display_name").eq("is_active", true).order("display_name").limit(500),
    admin
      .from("invoices")
      .select("id, number, party_id, grand_total, status")
      .in("status", ["issued", "partial"])
      .order("id", { ascending: false })
      .limit(500),
  ]);

  return (
    <div className="space-y-4">
      <h1 className="text-xl font-black text-brand">دریافت / پرداخت جدید</h1>
      <PaymentForm
        parties={(parties ?? []) as { id: number; display_name: string }[]}
        openInvoices={(openInvoices ?? []) as { id: number; number: string | null; party_id: number; grand_total: number; status: string }[]}
      />
    </div>
  );
}
