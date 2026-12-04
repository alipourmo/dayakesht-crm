"use client";

import { useActionState } from "react";
import { createProduct, type FormResult } from "@/actions/products";
import { todayJalali } from "@/lib/jalali";

export default function ProductForm({
  units,
  categories,
}: {
  units: { id: number; name: string }[];
  categories: { id: number; name: string }[];
}) {
  const [state, formAction, pending] = useActionState<FormResult, FormData>(createProduct, {});

  return (
    <form action={formAction} className="card space-y-4">
      {state.error && (
        <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-bold text-red-700">{state.error}</p>
      )}
      <div className="grid gap-3 md:grid-cols-2">
        <div>
          <label className="label">نام نهاده *</label>
          <input name="name" required className="input" placeholder="کود اوره ۴۶٪" />
        </div>
        <div>
          <label className="label">کد نهاده *</label>
          <input name="code" required className="input" dir="ltr" placeholder="FRT-001" />
        </div>
        <div>
          <label className="label">دسته‌بندی</label>
          <select name="category_id" className="input" defaultValue="">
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
          <input name="brand" className="input" placeholder="کارخانه/برند" />
        </div>
        <div>
          <label className="label">واحد بسته‌بندی *</label>
          <select name="unit_id" required className="input">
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
          <input name="variant_title" required className="input" placeholder="کیسه ۵۰ کیلویی" />
        </div>
        <div>
          <label className="label">SKU *</label>
          <input name="sku" required className="input" dir="ltr" placeholder="UREA-50KG" />
        </div>
        <div>
          <label className="label">قیمت (تومان)</label>
          <input name="price" className="input" inputMode="decimal" placeholder="۲٬۵۰۰٬۰۰۰" />
        </div>
        <div>
          <label className="label">بهای تمام‌شده (تومان)</label>
          <input name="cost" className="input" inputMode="decimal" placeholder="۲٬۰۰۰٬۰۰۰" />
        </div>
        <div>
          <label className="label">تاریخ اثر قیمت (شمسی)</label>
          <input name="price_date" className="input" defaultValue={todayJalali()} placeholder="۱۴۰۴/۰۹/۱۳" />
        </div>
        <div className="md:col-span-2">
          <label className="label">توضیحات</label>
          <textarea name="description" rows={2} className="input" placeholder="شرح فنی، درصد مواد مؤثر، مصرف و…" />
        </div>
      </div>
      <button type="submit" disabled={pending} className="btn-primary">
        {pending ? "در حال ثبت…" : "ثبت نهاده و بسته‌بندی"}
      </button>
    </form>
  );
}
