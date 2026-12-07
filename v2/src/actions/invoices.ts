"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { requireUser, hasPermission } from "@/lib/auth";
import { adminClient } from "@/lib/supabase/admin";
import { toRial, parseNumber } from "@/lib/money";
import { parseJalaliInput } from "@/lib/jalali";
import type { FormResult } from "@/actions/parties";
export type { FormResult };

interface ParsedLine {
  variant_id: number | null;
  title: string;
  quantity: number;
  unit_price: number;
  cost_price: number;
  discount: number;
}

function parseLines(formData: FormData): ParsedLine[] {
  const titles = formData.getAll("line_title").map(String);
  const variants = formData.getAll("line_variant").map(String);
  const quantities = formData.getAll("line_qty").map(String);
  const prices = formData.getAll("line_price").map(String);
  const discounts = formData.getAll("line_discount").map(String);

  const lines: ParsedLine[] = [];
  for (let i = 0; i < titles.length; i++) {
    const variantId = variants[i] ? Number(variants[i]) : null;
    const title = titles[i]?.trim() ?? "";
    if (!variantId && !title) continue;
    lines.push({
      variant_id: variantId && variantId > 0 ? variantId : null,
      title,
      quantity: parseNumber(quantities[i] ?? 0),
      unit_price: toRial(prices[i] ?? 0),
      cost_price: 0, // بهای تمام‌شده لحظه صورد توسط سرور از تاریخ اثر محاسبه می‌شود
      discount: toRial(discounts[i] ?? 0),
    });
  }
  return lines;
}

function invoiceFields(formData: FormData) {
  const issueDate = String(formData.get("issue_date") ?? "").trim();
  const dueDate = String(formData.get("due_date") ?? "").trim();
  return {
    party_id: Number(formData.get("party_id")),
    channel: String(formData.get("channel") ?? "direct"),
    partner_id: formData.get("partner_id") ? Number(formData.get("partner_id")) : null,
    issue_date: issueDate ? parseJalaliInput(issueDate) : null,
    due_date: dueDate ? parseJalaliInput(dueDate) : null,
    notes: String(formData.get("notes") ?? "").trim(),
    discount_total: toRial(formData.get("discount") ?? 0),
    shipping_cost: toRial(formData.get("shipping") ?? 0),
    other_cost: toRial(formData.get("other") ?? 0),
  };
}

function validateChannel(fields: ReturnType<typeof invoiceFields>): string | null {
  if (!["direct", "partner", "collaboration"].includes(fields.channel)) return "کانال فروش نامعتبر است.";
  if (fields.channel === "partner" && !fields.partner_id) return "برای فروش پورسانتی، همکار فروش انتخاب کنید.";
  if (fields.issue_date === false as unknown) return "تاریخ صدور نامعتبر است.";
  return null;
}

export async function createInvoice(_prev: FormResult, formData: FormData): Promise<FormResult> {
  const user = await requireUser();
  if (!hasPermission(user, "invoices.create")) return { error: "شما مجوز ایجاد فاکتور ندارید." };

  const fields = invoiceFields(formData);
  const channelError = validateChannel(fields);
  if (channelError) return { error: channelError };
  if (!fields.party_id) return { error: "مشتری را انتخاب کنید." };

  const lines = parseLines(formData);
  if (lines.length === 0) return { error: "حداقل یک قلم فاکتور وارد کنید." };

  const admin = adminClient();
  const { data, error } = await admin.rpc("create_invoice_draft", {
    p_party_id: fields.party_id,
    p_channel: fields.channel,
    p_partner_id: fields.partner_id,
    p_issue_date: fields.issue_date,
    p_due_date: fields.due_date,
    p_notes: fields.notes,
    p_user_id: user.id,
    p_discount: fields.discount_total,
    p_shipping: fields.shipping_cost,
    p_other: fields.other_cost,
    p_items: lines,
  });
  if (error) return { error: error.message };

  revalidatePath("/invoices");
  redirect(`/invoices/${data}`);
}

export async function updateInvoice(_prev: FormResult, formData: FormData): Promise<FormResult> {
  const user = await requireUser();

  const id = Number(formData.get("id"));
  if (!id) return { error: "فاکتور انتخاب نشده." };

  const admin = adminClient();
  const { data: existing } = await admin.from("invoices").select("status").eq("id", id).maybeSingle();
  if (!existing) return { error: "فاکتور یافت نشد." };
  const status = String(existing.status);
  const isDraft = status === "draft";
  const isIssued = ["issued", "partial", "paid"].includes(status);
  if (!isDraft && !isIssued) return { error: "فاکتور لغوشده قابل ویرایش نیست." };

  // پیش‌نویس: مجوز ایجاد؛ صادرشده: مجوز صدور (چون سند حسابداری بازنشر می‌شود)
  if (isDraft && !hasPermission(user, "invoices.create")) {
    return { error: "شما مجوز ویرایش فاکتور ندارید." };
  }
  if (isIssued && !hasPermission(user, "invoices.issue")) {
    return { error: "ویرایش فاکتور صادرشده نیازمند مجوز «صدور و لغو فاکتور» است." };
  }

  const fields = invoiceFields(formData);
  const channelError = validateChannel(fields);
  if (channelError) return { error: channelError };

  const lines = parseLines(formData);
  if (lines.length === 0) return { error: "حداقل یک قلم فاکتور وارد کنید." };

  const { error } = await admin.rpc(isDraft ? "update_invoice_draft" : "update_issued_invoice", {
    p_invoice_id: id,
    p_party_id: fields.party_id,
    p_channel: fields.channel,
    p_partner_id: fields.partner_id,
    p_issue_date: fields.issue_date,
    p_due_date: fields.due_date,
    p_notes: fields.notes,
    p_user_id: user.id,
    p_discount: fields.discount_total,
    p_shipping: fields.shipping_cost,
    p_other: fields.other_cost,
    p_items: lines,
  });
  if (error) return { error: error.message };

  revalidatePath("/invoices");
  revalidatePath(`/invoices/${id}`);
  redirect(`/invoices/${id}`);
}

export async function issueInvoice(formData: FormData): Promise<void> {
  const user = await requireUser();
  if (!hasPermission(user, "invoices.issue")) throw new Error("شما مجوز صدور فاکتور ندارید.");
  const id = Number(formData.get("id"));
  const admin = adminClient();
  const { error } = await admin.rpc("issue_invoice", { p_invoice_id: id, p_user_id: user.id });
  if (error) throw new Error(error.message);
  revalidatePath("/invoices");
  revalidatePath(`/invoices/${id}`);
}

export async function cancelInvoice(formData: FormData): Promise<void> {
  const user = await requireUser();
  if (!hasPermission(user, "invoices.issue")) throw new Error("شما مجوز لغو فاکتور ندارید.");
  const id = Number(formData.get("id"));
  const reason = String(formData.get("reason") ?? "").trim();
  if (!reason) throw new Error("علت لغو را وارد کنید.");
  const admin = adminClient();
  const { error } = await admin.rpc("cancel_invoice", {
    p_invoice_id: id,
    p_reason: reason,
    p_user_id: user.id,
  });
  if (error) throw new Error(error.message);
  revalidatePath("/invoices");
  revalidatePath(`/invoices/${id}`);
}
