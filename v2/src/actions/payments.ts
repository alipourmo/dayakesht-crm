"use server";

import { createHash } from "node:crypto";
import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { requireUser, hasPermission } from "@/lib/auth";
import { adminClient } from "@/lib/supabase/admin";
import { toRial } from "@/lib/money";
import { parseJalaliInput } from "@/lib/jalali";
import type { FormResult } from "@/actions/parties";
export type { FormResult };

export async function createPaymentAction(_prev: FormResult, formData: FormData): Promise<FormResult> {
  const user = await requireUser();
  if (!hasPermission(user, "payments.create")) return { error: "شما مجوز ثبت دریافت/پرداخت ندارید." };

  const type = String(formData.get("type") ?? "receipt") === "payment" ? "payment" : "receipt";
  const partyId = Number(formData.get("party_id"));
  const amount = toRial(formData.get("amount") ?? 0);
  const method = String(formData.get("method") ?? "cash");
  const dateJalali = String(formData.get("payment_date") ?? "").trim();
  const tracking = String(formData.get("tracking") ?? "").trim();
  const notes = String(formData.get("notes") ?? "").trim();

  if (!partyId) return { error: "طرف حساب را انتخاب کنید." };
  if (amount <= 0) return { error: "مبلغ باید بیشتر از صفر باشد." };
  if (!["cash", "card", "bank_transfer", "online", "cheque", "other"].includes(method)) {
    return { error: "روش پرداخت نامعتبر است." };
  }
  const dateGreg = dateJalali ? parseJalaliInput(dateJalali) : new Date().toISOString().slice(0, 10);
  if (!dateGreg) return { error: "تاریخ نامعتبر است (مثال: ۱۴۰۴/۰۹/۱۳)." };

  // تخصیص‌ها: invoice_id مبلغ‌ها
  const allocIds = formData.getAll("alloc_invoice").map(String).filter(Boolean);
  const allocAmounts = formData.getAll("alloc_amount").map(String);
  const allocations: { invoice_id: number; amount: number }[] = [];
  for (let i = 0; i < allocIds.length; i++) {
    const a = toRial(allocAmounts[i] ?? 0);
    if (a > 0) allocations.push({ invoice_id: Number(allocIds[i]), amount: a });
  }

  const duplicateHash =
    tracking !== ""
      ? createHash("sha256")
          .update([type, partyId, amount, method, tracking].join("|"))
          .digest("hex")
      : null;

  const admin = adminClient();
  const { data, error } = await admin.rpc("create_payment", {
    p_type: type,
    p_party_id: partyId,
    p_amount: amount,
    p_method: method,
    p_payment_date: new Date(dateGreg + "T12:00:00+03:30").toISOString(),
    p_year: dateGreg.slice(0, 4),
    p_tracking: tracking,
    p_notes: notes,
    p_duplicate_hash: duplicateHash,
    p_user_id: user.id,
    p_allocations: allocations,
  });
  if (error) return { error: error.message };

  revalidatePath("/payments");
  redirect(`/payments/${data}`);
}

export async function postPaymentAction(formData: FormData): Promise<void> {
  const user = await requireUser();
  if (!hasPermission(user, "payments.post")) throw new Error("شما مجوز قطعی‌سازی تراکنش ندارید.");
  const id = Number(formData.get("id"));
  const admin = adminClient();
  const { error } = await admin.rpc("post_payment", { p_payment_id: id, p_user_id: user.id });
  if (error) throw new Error(error.message);
  revalidatePath("/payments");
  revalidatePath(`/payments/${id}`);
}
