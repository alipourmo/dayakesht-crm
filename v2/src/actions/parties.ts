"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { requireUser, hasPermission } from "@/lib/auth";
import { adminClient } from "@/lib/supabase/admin";

export interface FormResult {
  error?: string;
}

export const PARTY_ROLES = [
  "customer",
  "farmer",
  "store",
  "distributor",
  "supplier",
  "sales_partner",
  "expert",
  "service_provider",
  "laboratory",
] as const;

function partyFields(formData: FormData) {
  return {
    type: String(formData.get("type") ?? "person") === "organization" ? "organization" : "person",
    name: String(formData.get("name") ?? "").trim(),
    family: String(formData.get("family") ?? "").trim() || null,
    mobile: String(formData.get("mobile") ?? "").trim() || null,
    phone: String(formData.get("phone") ?? "").trim() || null,
    national_id: String(formData.get("national_id") ?? "").trim() || null,
    economic_code: String(formData.get("economic_code") ?? "").trim() || null,
    province: String(formData.get("province") ?? "").trim() || null,
    city: String(formData.get("city") ?? "").trim() || null,
    address: String(formData.get("address") ?? "").trim() || null,
    description: String(formData.get("description") ?? "").trim() || null,
    roles: formData.getAll("roles").map(String).filter((r) => (PARTY_ROLES as readonly string[]).includes(r)),
  };
}

export async function createParty(_prev: FormResult, formData: FormData): Promise<FormResult> {
  const user = await requireUser();
  if (!hasPermission(user, "parties.create")) return { error: "شما مجوز ایجاد شخص ندارید." };

  const fields = partyFields(formData);
  if (!fields.name) return { error: "نام الزامی است." };

  const admin = adminClient();
  const { data, error } = await admin
    .from("parties")
    .insert({
      type: fields.type,
      name: fields.name,
      family: fields.family,
      mobile: fields.mobile,
      phone: fields.phone,
      national_id: fields.national_id,
      economic_code: fields.economic_code,
      province: fields.province,
      city: fields.city,
      address: fields.address,
      description: fields.description,
      is_active: true,
      created_by: user.id,
    })
    .select("id")
    .single();
  if (error || !data) return { error: "خطا در ثبت شخص: " + (error?.message ?? "نامشخص") };

  if (fields.roles.length > 0) {
    const { error: roleError } = await admin
      .from("party_roles")
      .insert(fields.roles.map((role_code) => ({ party_id: data.id, role_code })));
    if (roleError) return { error: "شخص ثبت شد اما نقش‌ها اضافه نشد: " + roleError.message };
  }

  revalidatePath("/parties");
  redirect(`/parties/${data.id}`);
}

export async function updateParty(_prev: FormResult, formData: FormData): Promise<FormResult> {
  const user = await requireUser();
  if (!hasPermission(user, "parties.edit")) return { error: "شما مجوز ویرایش شخص ندارید." };

  const id = Number(formData.get("id"));
  if (!id) return { error: "شخص انتخاب نشده است." };
  const fields = partyFields(formData);
  if (!fields.name) return { error: "نام الزامی است." };

  const admin = adminClient();
  const { error } = await admin
    .from("parties")
    .update({
      type: fields.type,
      name: fields.name,
      family: fields.family,
      mobile: fields.mobile,
      phone: fields.phone,
      national_id: fields.national_id,
      economic_code: fields.economic_code,
      province: fields.province,
      city: fields.city,
      address: fields.address,
      description: fields.description,
      updated_at: new Date().toISOString(),
    })
    .eq("id", id);
  if (error) return { error: "خطا در ویرایش: " + error.message };

  const { error: delError } = await admin.from("party_roles").delete().eq("party_id", id);
  if (delError) return { error: "خطا در به‌روزرسانی نقش‌ها: " + delError.message };
  if (fields.roles.length > 0) {
    const { error: roleError } = await admin
      .from("party_roles")
      .insert(fields.roles.map((role_code) => ({ party_id: id, role_code })));
    if (roleError) return { error: "خطا در ثبت نقش‌ها: " + roleError.message };
  }

  revalidatePath("/parties");
  revalidatePath(`/parties/${id}`);
  redirect(`/parties/${id}`);
}
