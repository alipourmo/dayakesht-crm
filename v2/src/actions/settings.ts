"use server";

import { revalidatePath } from "next/cache";
import { requireUser, hasPermission } from "@/lib/auth";
import { adminClient } from "@/lib/supabase/admin";
import type { FormResult } from "@/actions/parties";
export type { FormResult };

const EDITABLE_KEYS = [
  "company_legal_name",
  "company_registration_no",
  "company_national_id",
  "company_address",
  "company_phone",
  "invoice_footer",
] as const;

export async function updateSettings(_prev: FormResult, formData: FormData): Promise<FormResult> {
  const user = await requireUser();
  if (!hasPermission(user, "settings.manage")) return { error: "شما مجوز تغییر تنظیمات ندارید." };

  const admin = adminClient();
  const now = new Date().toISOString();
  for (const key of EDITABLE_KEYS) {
    const value = String(formData.get(key) ?? "");
    const { error } = await admin
      .from("settings")
      .upsert({ setting_key: key, setting_value: value, updated_at: now }, { onConflict: "setting_key" });
    if (error) return { error: `خطا در ذخیره ${key}: ${error.message}` };
  }

  revalidatePath("/settings");
  return {};
}
