"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { requireUser, hasPermission } from "@/lib/auth";
import { adminClient } from "@/lib/supabase/admin";
import { toRial, parseNumber } from "@/lib/money";
import { parseJalaliInput } from "@/lib/jalali";
import type { FormResult } from "@/actions/parties";
export type { FormResult };

export async function createProduct(_prev: FormResult, formData: FormData): Promise<FormResult> {
  const user = await requireUser();
  if (!hasPermission(user, "products.manage")) return { error: "شما مجوز مدیریت محصول ندارید." };

  const name = String(formData.get("name") ?? "").trim();
  const code = String(formData.get("code") ?? "").trim();
  const unitId = Number(formData.get("unit_id"));
  const sku = String(formData.get("sku") ?? "").trim();
  const variantTitle = String(formData.get("variant_title") ?? "").trim();
  const priceToman = String(formData.get("price") ?? "").trim();
  const costToman = String(formData.get("cost") ?? "").trim();
  const priceDate = String(formData.get("price_date") ?? "").trim();

  if (!name || !code) return { error: "نام و کد محصول الزامی است." };
  if (!unitId || !sku || !variantTitle) return { error: "واحد، SKU و عنوان بسته‌بندی الزامی است." };

  const priceDateGreg = priceDate ? parseJalaliInput(priceDate) : null;
  if (priceDate && !priceDateGreg) return { error: "تاریخ قیمت نامعتبر است (مثال: ۱۴۰۴/۰۹/۱۳)." };

  const admin = adminClient();

  const { data: product, error: pErr } = await admin
    .from("products")
    .insert({
      code,
      name,
      category_id: Number(formData.get("category_id")) || null,
      brand: String(formData.get("brand") ?? "").trim() || null,
      description: String(formData.get("description") ?? "").trim() || null,
      is_active: true,
      created_by: user.id,
    })
    .select("id")
    .single();
  if (pErr) {
    if (pErr.code === "23505") return { error: "کد محصول تکراری است." };
    return { error: "خطا در ثبت محصول: " + pErr.message };
  }

  const { data: variant, error: vErr } = await admin
    .from("product_variants")
    .insert({
      product_id: product.id,
      unit_id: unitId,
      sku,
      title: variantTitle,
      is_active: true,
    })
    .select("id")
    .single();
  if (vErr) {
    if (vErr.code === "23505") return { error: "این SKU قبلاً ثبت شده است." };
    return { error: "خطا در ثبت بسته‌بندی: " + vErr.message };
  }

  const priceRial = toRial(priceToman);
  if (priceToman && priceRial > 0) {
    const { error: prErr } = await admin.from("product_prices").insert({
      variant_id: variant.id,
      price_list_id: await consumerPriceListId(admin),
      price: priceRial,
      starts_on: priceDateGreg ?? new Date().toISOString().slice(0, 10),
      created_by: user.id,
    });
    if (prErr) return { error: "محصول ثبت شد اما قیمت ذخیره نشد: " + prErr.message };
  }

  const costRial = toRial(costToman);
  if (costToman && costRial > 0) {
    const { error: cErr } = await admin.from("product_cost_history").insert({
      variant_id: variant.id,
      cost: costRial,
      effective_on: priceDateGreg ?? new Date().toISOString().slice(0, 10),
      created_by: user.id,
    });
    if (cErr) return { error: "محصول ثبت شد اما بهای تمام‌شده ذخیره نشد: " + cErr.message };
  }

  revalidatePath("/products");
  redirect("/products");
}

async function consumerPriceListId(admin: ReturnType<typeof adminClient>): Promise<number> {
  const { data } = await admin.from("price_lists").select("id").eq("code", "consumer").single();
  if (!data) throw new Error("لیست قیمت مصرف‌کننده یافت نشد.");
  return data.id;
}

export async function createCategory(_prev: FormResult, formData: FormData): Promise<FormResult> {
  const user = await requireUser();
  if (!hasPermission(user, "products.manage")) return { error: "شما مجوز مدیریت محصول ندارید." };
  const name = String(formData.get("name") ?? "").trim();
  if (!name) return { error: "نام دسته الزامی است." };
  const slug = name
    .toLowerCase()
    .replace(/[^\w؀-ۿ]+/g, "-")
    .replace(/^-|-$/g, "");
  const admin = adminClient();
  const { error } = await admin.from("product_categories").insert({ name, slug, is_active: true });
  if (error) {
    if (error.code === "23505") return { error: "این دسته قبلاً ثبت شده است." };
    return { error: "خطا: " + error.message };
  }
  revalidatePath("/products");
  return {};
}
