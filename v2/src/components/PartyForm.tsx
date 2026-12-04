"use client";

import { useActionState } from "react";
import { createParty, updateParty, PARTY_ROLES, type FormResult } from "@/actions/parties";

const ROLE_LABELS: Record<string, string> = {
  customer: "مشتری",
  farmer: "کشاورز",
  store: "فروشگاه",
  distributor: "توزیع‌کننده",
  supplier: "تأمین‌کننده",
  sales_partner: "همکار فروش (پورسانتی)",
  expert: "کارشناس/متخصص",
  service_provider: "ارائه‌دهنده خدمات",
  laboratory: "آزمایشگاه",
};

interface PartyRow {
  id: number;
  type: string;
  name: string;
  family: string | null;
  mobile: string | null;
  phone: string | null;
  national_id: string | null;
  economic_code: string | null;
  province: string | null;
  city: string | null;
  address: string | null;
  description: string | null;
}

export default function PartyForm({
  party,
  roles,
}: {
  party?: PartyRow;
  roles?: string[];
}) {
  const action = party ? updateParty : createParty;
  const [state, formAction, pending] = useActionState<FormResult, FormData>(action, {});
  const selectedRoles = new Set(roles ?? []);

  return (
    <form action={formAction} className="card max-w-3xl space-y-4">
      {party && <input type="hidden" name="id" value={party.id} />}
      {state.error && (
        <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-bold text-red-700">{state.error}</p>
      )}

      <div className="grid gap-4 md:grid-cols-2">
        <div>
          <label className="label">نوع شخص</label>
          <select name="type" defaultValue={party?.type ?? "person"} className="input">
            <option value="person">حقیقی</option>
            <option value="organization">حقوقی</option>
          </select>
        </div>
        <div>
          <label className="label">شماره موبایل</label>
          <input name="mobile" defaultValue={party?.mobile ?? ""} className="input" dir="ltr" placeholder="09xx" />
        </div>
        <div>
          <label className="label">نام *</label>
          <input name="name" required defaultValue={party?.name ?? ""} className="input" />
        </div>
        <div>
          <label className="label">نام خانوادگی</label>
          <input name="family" defaultValue={party?.family ?? ""} className="input" />
        </div>
        <div>
          <label className="label">تلفن</label>
          <input name="phone" defaultValue={party?.phone ?? ""} className="input" dir="ltr" />
        </div>
        <div>
          <label className="label">کد ملی</label>
          <input name="national_id" defaultValue={party?.national_id ?? ""} className="input" dir="ltr" />
        </div>
        <div>
          <label className="label">کد اقتصادی</label>
          <input name="economic_code" defaultValue={party?.economic_code ?? ""} className="input" dir="ltr" />
        </div>
        <div>
          <label className="label">استان</label>
          <input name="province" defaultValue={party?.province ?? ""} className="input" />
        </div>
        <div>
          <label className="label">شهر</label>
          <input name="city" defaultValue={party?.city ?? ""} className="input" />
        </div>
        <div className="md:col-span-2">
          <label className="label">نشانی</label>
          <textarea name="address" defaultValue={party?.address ?? ""} className="input" rows={2} />
        </div>
        <div className="md:col-span-2">
          <label className="label">توضیحات</label>
          <textarea name="description" defaultValue={party?.description ?? ""} className="input" rows={2} />
        </div>
      </div>

      <div>
        <label className="label">نقش‌ها (چندتایی — با انتخاب صریح)</label>
        <div className="flex flex-wrap gap-3">
          {PARTY_ROLES.map((role) => (
            <label key={role} className="flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold">
              <input
                type="checkbox"
                name="roles"
                value={role}
                defaultChecked={selectedRoles.has(role)}
                className="accent-brand"
              />
              {ROLE_LABELS[role]}
            </label>
          ))}
        </div>
      </div>

      <div className="flex gap-2">
        <button type="submit" disabled={pending} className="btn-primary">
          {pending ? "در حال ذخیره…" : party ? "ذخیره تغییرات" : "ثبت شخص"}
        </button>
      </div>
    </form>
  );
}
