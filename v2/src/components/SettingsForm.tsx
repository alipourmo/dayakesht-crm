"use client";

import { useActionState } from "react";
import { updateSettings, type FormResult } from "@/actions/settings";

export default function SettingsForm({
  settings,
  disabled,
}: {
  settings: Record<string, string>;
  disabled: boolean;
}) {
  const [state, formAction, pending] = useActionState<FormResult, FormData>(updateSettings, {});

  return (
    <form action={formAction} className="card max-w-3xl space-y-4">
      {state.error && (
        <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-bold text-red-700">{state.error}</p>
      )}
      <div className="grid gap-4 md:grid-cols-2">
        <div>
          <label className="label">نام حقوقی</label>
          <input name="company_legal_name" defaultValue={settings.company_legal_name ?? ""} disabled={disabled} className="input" />
        </div>
        <div>
          <label className="label">شماره ثبت</label>
          <input name="company_registration_no" defaultValue={settings.company_registration_no ?? ""} disabled={disabled} className="input" dir="ltr" />
        </div>
        <div>
          <label className="label">کد ملی / شناسه ملی</label>
          <input name="company_national_id" defaultValue={settings.company_national_id ?? ""} disabled={disabled} className="input" dir="ltr" />
        </div>
        <div>
          <label className="label">تلفن</label>
          <input name="company_phone" defaultValue={settings.company_phone ?? ""} disabled={disabled} className="input" dir="ltr" />
        </div>
        <div className="md:col-span-2">
          <label className="label">نشانی</label>
          <textarea name="company_address" defaultValue={settings.company_address ?? ""} disabled={disabled} rows={2} className="input" />
        </div>
        <div className="md:col-span-2">
          <label className="label">متن پاورقی فاکتور</label>
          <textarea name="invoice_footer" defaultValue={settings.invoice_footer ?? ""} disabled={disabled} rows={2} className="input" />
        </div>
      </div>
      {!disabled && (
        <button type="submit" disabled={pending} className="btn-primary">
          {pending ? "در حال ذخیره…" : "ذخیره تنظیمات"}
        </button>
      )}
    </form>
  );
}
