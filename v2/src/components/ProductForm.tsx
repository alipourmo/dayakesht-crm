"use client";

import { useActionState } from "react";
import { createProduct, updateProduct, type FormResult } from "@/actions/products";
import { todayJalali } from "@/lib/jalali";
import { faNumber } from "@/lib/money";

export interface EditableProduct {
  id: number;
  code: string;
  name: string;
  category_id: number | null;
  brand: string | null;
  description: string | null;
}

export interface EditableVariant {
  sku: string;
  title: string;
  unit_id: number;
}

export default function ProductForm({
  units,
  categories,
  product,
  variant,
  currentPrice,
  currentCost,
  variantCount = 1,
}: {
  units: { id: number; name: string }[];
  categories: { id: number; name: string }[];
  /** در حالت ویرایش پر می‌شود؛ خالی = فرم ثبت */
  product?: EditableProduct;
  variant?: EditableVariant;
  /** مقادیر فعلی به تومان — فقط نمایشی */
  currentPrice?: string;
  currentCost?: string;
  variantCount?: number;
}) {
  const editing = !!product;
  const action = editing ? updateProduct : createProduct;
  const [state, formAction, pending] = useActionState<FormResult, FormData>(action, {});

  return (
    <form action={formAction} className="card max-w-3xl space-y-4">
      {editing && <input type="hidden" name="id" value={product.id} />}
      {state.error && (
        <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-bold text-red-700">{state.error}</p>
      )}
      {editing && variantCount > 1 && (
        <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs font-bold text-amber-800">
          این نهاده {faNumber(variantCount)} بسته‌بندی دارد؛ در این فرم فقط بسته‌بندی اول ویرایش می‌شود.
        </p>
      )}
      <div className="grid gap-3 md:grid-cols-2">
        <div>
          <label className="label">نام نهاده *</label>
          <input name="name" required className="input" defaultValue={product?.name ?? ""} placeholder="کود اوره ۴۶٪" />
        </div>
        <div>
          <label className="label">کد نهاده *</label>
          <input name="code" required className="input" dir="ltr" defaultValue={product?.code ?? ""} placeholder="FRT-001" />
        </div>
        <div>
          <label className="label">دسته‌بندی</label>
          <select name="category_id" className="input" defaultValue={product?.category_id ?? ""}>
            <option value="">— بدون دسته —</option>
            {categories.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </div>
        <div>
          <label className="label">برند / تولیدکننده</label>
          <input name="brand" className="input" defaultValue={product?.brand ?? ""} placeholder="کارخانه/برند" />
        </div>
        <div>
          <label className="label">واحد بسته‌بندی *</label>
          <select name="unit_id" required className="input" defaultValue={variant?.unit_id ?? ""}>
            <option value="">انتخاب کنید…</option>
            {units.map((u) => (
              <option key={u.id} value={u.id}>
                {u.name}
              </option>
            ))}
          </select>
        </div>
        <div>
          <label className="label">عنوان بسته/واریته *</label>
          <input
            name="variant_title"
            required
            className="input"
            defaultValue={variant?.title ?? ""}
            placeholder="کیسه ۵۰ کیلویی"
          />
        </div>
        <div>
          <label className="label">SKU *</label>
          <input
            name="sku"
            required
            className="input"
            dir="ltr"
            defaultValue={variant?.sku ?? ""}
            placeholder="UREA-50KG"
          />
        </div>
        <div>
          <label className="label">{editing ? "قیمت جدید (تومان)" : "قیمت (تومان)"}</label>
          <input
            name="price"
            className="input"
            inputMode="decimal"
            placeholder={editing ? "خالی = بدون تغییر" : "۲٬۵۰۰٬۰۰۰"}
          />
          {editing && currentPrice && (
            <p className="mt-1 text-[11px] text-slate-500">قیمت فعلی: {currentPrice} تومان</p>
          )}
        </div>
        <div>
          <label className="label">{editing ? "بهای تمام‌شده جدید (تومان)" : "بهای تمام‌شده (تومان)"}</label>
          <input
            name="cost"
            className="input"
            inputMode="decimal"
            placeholder={editing ? "خالی = بدون تغییر" : "۲٬۰۰۰٬۰۰۰"}
          />
          {editing && currentCost && (
            <p className="mt-1 text-[11px] text-slate-500">بهای فعلی: {currentCost} تومان</p>
          )}
        </div>
        <div>
          <label className="label">
            {editing ? "تاریخ اثر قیمت جدید (شمسی)" : "تاریخ اثر قیمت (شمسی)"}
          </label>
          <input name="price_date" className="input" defaultValue={todayJalali()} placeholder="۱۴۰۴/۰۹/۱۳" />
        </div>
        <div className="md:col-span-2">
          <label className="label">توضیحات</label>
          <textarea
            name="description"
            rows={2}
            className="input"
            defaultValue={product?.description ?? ""}
            placeholder="شرح فنی، درصد مواد مؤثر، مصرف و…"
          />
        </div>
      </div>
      <button type="submit" disabled={pending} className="btn-primary">
        {pending ? "در حال ذخیره…" : editing ? "ذخیره تغییرات" : "ثبت نهاده و بسته‌بندی"}
      </button>
    </form>
  );
}
