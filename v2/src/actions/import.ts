"use server";

import { revalidatePath } from "next/cache";
import { requireUser, hasPermission } from "@/lib/auth";
import { adminClient } from "@/lib/supabase/admin";
import { parseCsv, headerMap, cellAt, isEmptyRow } from "@/lib/csv";
import { resolvePartyRole } from "@/lib/partyRoles";
import { toRial, faNumber } from "@/lib/money";
import { parseJalaliInput } from "@/lib/jalali";

export interface ImportResult {
  error?: string;
  message?: string;
  errors?: string[];
}

const MAX_ROWS = 2000;
const MAX_BYTES = 2 * 1024 * 1024;

async function readFile(formData: FormData): Promise<{ text: string } | { error: string }> {
  const file = formData.get("file");
  if (!(file instanceof File)) return { error: "فایل CSV انتخاب نشده است." };
  if (file.size > MAX_BYTES) return { error: "حجم فایل بیش از ۲ مگابایت است." };
  return { text: await file.text() };
}

function todayGreg(): string {
  return new Date().toISOString().slice(0, 10);
}

// ---------- اشخاص ----------

const PARTY_ALIASES: Record<string, string> = {
  type: "نوع",
  name: "نام",
  family: "نام خانوادگی",
  mobile: "موبایل",
  phone: "تلفن",
  national_id: "کد ملی",
  economic_code: "کد اقتصادی",
  province: "استان",
  city: "شهر",
  address: "نشانی",
  description: "توضیحات",
  roles: "نقش‌ها",
};

export async function importPartiesCsv(_prev: ImportResult, formData: FormData): Promise<ImportResult> {
  const user = await requireUser();
  if (!hasPermission(user, "parties.create")) return { error: "شما مجوز ایجاد شخص ندارید." };

  const read = await readFile(formData);
  if ("error" in read) return read;
  const rows = parseCsv(read.text);
  if (rows.length < 2) return { error: "فایل خالی است یا فقط هدر دارد." };
  if (rows.length - 1 > MAX_ROWS) return { error: `حداکثر ${faNumber(MAX_ROWS)} ردیف در هر فایل پذیرفته می‌شود.` };

  const map = headerMap(rows[0], PARTY_ALIASES);
  if (!map.has("نام")) {
    return { error: "هدر فایل شناخته نشد (ستون «نام» یافت نشد). از خروجی CSV همین صفحه استفاده کنید." };
  }

  const admin = adminClient();
  const errors: string[] = [];
  let created = 0;

  for (let r = 1; r < rows.length; r++) {
    const row = rows[r];
    if (isEmptyRow(row)) continue;
    const line = r + 1;
    try {
      const name = cellAt(row, map, "نام", "name");
      if (!name) throw new Error("نام خالی است");

      const typeRaw = cellAt(row, map, "نوع", "type");
      const isOrg = typeRaw === "حقوقی" || typeRaw.toLowerCase() === "organization";

      const roles: string[] = [];
      const rolesRaw = cellAt(row, map, "نقش‌ها", "roles");
      if (rolesRaw) {
        for (const part of rolesRaw.split(/[;,|،]+/)) {
          const p = part.trim();
          if (!p) continue;
          const code = resolvePartyRole(p);
          if (!code) throw new Error(`نقش نامشخص «${p}»`);
          if (!roles.includes(code)) roles.push(code);
        }
      }

      const { data, error } = await admin
        .from("parties")
        .insert({
          type: isOrg ? "organization" : "person",
          name,
          family: cellAt(row, map, "نام خانوادگی", "family") || null,
          mobile: cellAt(row, map, "موبایل", "mobile") || null,
          phone: cellAt(row, map, "تلفن", "phone") || null,
          national_id: cellAt(row, map, "کد ملی", "national_id") || null,
          economic_code: cellAt(row, map, "کد اقتصادی", "economic_code") || null,
          province: cellAt(row, map, "استان", "province") || null,
          city: cellAt(row, map, "شهر", "city") || null,
          address: cellAt(row, map, "نشانی", "address") || null,
          description: cellAt(row, map, "توضیحات", "description") || null,
          is_active: true,
          created_by: user.id,
        })
        .select("id")
        .single();
      if (error || !data) throw new Error(error?.message ?? "خطای نامشخص");

      if (roles.length > 0) {
        const { error: roleError } = await admin
          .from("party_roles")
          .insert(roles.map((role_code) => ({ party_id: data.id, role_code })));
        if (roleError) throw new Error("ثبت نقش‌ها: " + roleError.message);
      }
      created++;
    } catch (e) {
      errors.push(`ردیف ${faNumber(line)}: ${e instanceof Error ? e.message : String(e)}`);
    }
  }

  if (created === 0) return { error: "هیچ ردیفی ثبت نشد.", errors };

  revalidatePath("/parties");
  const message =
    `${faNumber(created)} شخص ثبت شد` +
    (errors.length ? ` — ${faNumber(errors.length)} ردیف نادیده گرفته شد` : "");
  return errors.length ? { message, errors } : { message };
}

// ---------- نهاده‌ها (محصولات) ----------

const PRODUCT_ALIASES: Record<string, string> = {
  code: "کد محصول",
  name: "نام محصول",
  category: "دسته",
  brand: "برند",
  description: "توضیحات",
  unit: "واحد",
  variant_title: "عنوان بسته",
  sku: "SKU",
  price_toman: "قیمت (تومان)",
  cost_toman: "بهای تمام‌شده (تومان)",
  price_date: "تاریخ قیمت",
};

function makeSlug(name: string): string {
  return name
    .toLowerCase()
    .replace(/[^\w؀-ۿ]+/g, "-")
    .replace(/^-|-$/g, "");
}

export async function importProductsCsv(_prev: ImportResult, formData: FormData): Promise<ImportResult> {
  const user = await requireUser();
  if (!hasPermission(user, "products.manage")) return { error: "شما مجوز مدیریت نهاده ندارید." };

  const read = await readFile(formData);
  if ("error" in read) return read;
  const rows = parseCsv(read.text);
  if (rows.length < 2) return { error: "فایل خالی است یا فقط هدر دارد." };
  if (rows.length - 1 > MAX_ROWS) return { error: `حداکثر ${faNumber(MAX_ROWS)} ردیف در هر فایل پذیرفته می‌شود.` };

  const map = headerMap(rows[0], PRODUCT_ALIASES);
  if (!map.has("کد محصول")) {
    return { error: "هدر فایل شناخته نشد (ستون «کد محصول» یافت نشد). از خروجی CSV همین صفحه استفاده کنید." };
  }

  const admin = adminClient();

  const [{ data: unitRows }, { data: listRow }, { data: catRows }] = await Promise.all([
    admin.from("units").select("id, code, name"),
    admin.from("price_lists").select("id").eq("code", "consumer").single(),
    admin.from("product_categories").select("id, name, slug"),
  ]);
  if (!listRow) return { error: "لیست قیمت مصرف‌کننده یافت نشد." };
  const consumerListId = listRow.id;

  const unitByName = new Map<string, number>();
  for (const u of (unitRows ?? []) as { id: number; code: string; name: string }[]) {
    unitByName.set(u.name.trim(), u.id);
    unitByName.set(u.code.trim().toLowerCase(), u.id);
  }
  const catByName = new Map<string, number>();
  for (const c of (catRows ?? []) as { id: number; name: string }[]) {
    catByName.set(c.name.trim(), c.id);
  }

  const productByCode = new Map<string, { id: number }>();
  const variantBySku = new Map<string, { id: number; product_id: number }>();
  const errors: string[] = [];
  let created = 0;

  const resolveCategory = async (catName: string): Promise<number> => {
    const hit = catByName.get(catName);
    if (hit) return hit;
    const slug = makeSlug(catName);
    const { data: inserted, error } = await admin
      .from("product_categories")
      .insert({ name: catName, slug, is_active: true })
      .select("id")
      .single();
    if (error) {
      const { data: existing } = await admin
        .from("product_categories")
        .select("id")
        .eq("slug", slug)
        .maybeSingle();
      if (!existing) throw new Error("ایجاد دسته: " + error.message);
      catByName.set(catName, existing.id);
      return existing.id;
    }
    catByName.set(catName, inserted.id);
    return inserted.id;
  };

  for (let r = 1; r < rows.length; r++) {
    const row = rows[r];
    if (isEmptyRow(row)) continue;
    const line = r + 1;
    try {
      const code = cellAt(row, map, "کد محصول", "code");
      if (!code) throw new Error("کد محصول خالی است");

      let product = productByCode.get(code);
      if (!product) {
        const { data: existing } = await admin
          .from("products")
          .select("id")
          .eq("code", code)
          .maybeSingle();
        if (existing) product = { id: existing.id };
      }

      if (!product) {
        const name = cellAt(row, map, "نام محصول", "name");
        if (!name) throw new Error("نام محصول برای کد جدید الزامی است");
        const catName = cellAt(row, map, "دسته", "category");
        const categoryId = catName ? await resolveCategory(catName) : null;
        const { data: inserted, error } = await admin
          .from("products")
          .insert({
            code,
            name,
            category_id: categoryId,
            brand: cellAt(row, map, "برند", "brand") || null,
            description: cellAt(row, map, "توضیحات", "description") || null,
            is_active: true,
            created_by: user.id,
          })
          .select("id")
          .single();
        if (error || !inserted) throw new Error(error?.message ?? "خطا در ثبت نهاده");
        product = { id: inserted.id };
      }
      productByCode.set(code, product);

      const sku = cellAt(row, map, "SKU", "sku");
      const unitName = cellAt(row, map, "واحد", "unit");
      const variantTitle = cellAt(row, map, "عنوان بسته", "variant_title");
      const priceStr = cellAt(row, map, "قیمت (تومان)", "price_toman");
      const costStr = cellAt(row, map, "بهای تمام‌شده (تومان)", "cost_toman");
      const dateStr = cellAt(row, map, "تاریخ قیمت", "price_date");
      const hasVariantCells = !!(unitName || variantTitle || priceStr || costStr);

      if (!sku && hasVariantCells) throw new Error("SKU خالی است");
      if (hasVariantCells && sku) {
        let variant = variantBySku.get(sku);
        if (!variant) {
          const { data: existingVariant } = await admin
            .from("product_variants")
            .select("id, product_id")
            .eq("sku", sku)
            .maybeSingle();
          if (existingVariant) {
            if (existingVariant.product_id !== product.id) {
              throw new Error(`SKU «${sku}» متعلق به نهاده دیگری است`);
            }
            variant = { id: existingVariant.id, product_id: existingVariant.product_id };
          } else {
            const unitId = unitName ? unitByName.get(unitName) ?? unitByName.get(unitName.toLowerCase()) : undefined;
            if (!unitId) throw new Error(unitName ? `واحد «${unitName}» یافت نشد` : "واحد بسته‌بندی خالی است");
            if (!variantTitle) throw new Error("عنوان بسته خالی است");
            const { data: insertedVariant, error } = await admin
              .from("product_variants")
              .insert({ product_id: product.id, unit_id: unitId, sku, title: variantTitle, is_active: true })
              .select("id, product_id")
              .single();
            if (error || !insertedVariant) throw new Error(error?.message ?? "خطا در ثبت بسته‌بندی");
            variant = { id: insertedVariant.id, product_id: insertedVariant.product_id };
          }
          variantBySku.set(sku, variant);
        }

        const priceRial = toRial(priceStr);
        if (priceRial > 0) {
          const startsOn = (dateStr ? parseJalaliInput(dateStr) : null) ?? todayGreg();
          if (dateStr && !parseJalaliInput(dateStr)) {
            throw new Error(`تاریخ قیمت نامعتبر «${dateStr}» (مثال: ۱۴۰۴/۰۹/۱۳)`);
          }
          const { data: dup } = await admin
            .from("product_prices")
            .select("id")
            .eq("variant_id", variant.id)
            .eq("price_list_id", consumerListId)
            .eq("starts_on", startsOn)
            .maybeSingle();
          if (!dup) {
            const { error } = await admin.from("product_prices").insert({
              variant_id: variant.id,
              price_list_id: consumerListId,
              price: priceRial,
              starts_on: startsOn,
              created_by: user.id,
            });
            if (error) throw new Error("ثبت قیمت: " + error.message);
          }
        }

        const costRial = toRial(costStr);
        if (costRial > 0) {
          const effectiveOn = (dateStr ? parseJalaliInput(dateStr) : null) ?? todayGreg();
          const { data: dupCost } = await admin
            .from("product_cost_history")
            .select("id")
            .eq("variant_id", variant.id)
            .eq("effective_on", effectiveOn)
            .maybeSingle();
          if (!dupCost) {
            const { error } = await admin.from("product_cost_history").insert({
              variant_id: variant.id,
              cost: costRial,
              effective_on: effectiveOn,
              created_by: user.id,
            });
            if (error) throw new Error("ثبت بهای تمام‌شده: " + error.message);
          }
        }
      }
      created++;
    } catch (e) {
      errors.push(`ردیف ${faNumber(line)}: ${e instanceof Error ? e.message : String(e)}`);
    }
  }

  if (created === 0) return { error: "هیچ ردیفی ثبت نشد.", errors };

  revalidatePath("/products");
  const message =
    `${faNumber(created)} ردیف نهاده ثبت شد` +
    (errors.length ? ` — ${faNumber(errors.length)} ردیف نادیده گرفته شد` : "");
  return errors.length ? { message, errors } : { message };
}
