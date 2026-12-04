// نقش‌های اشخاص — ماژول مشترک (کلاینت + سرور).
// نکته: این مقادیر نباید از ماژول‌های "use server" صادر شوند؛
// در کلاینت فقط توابع async از آن ماژول‌ها در دسترس‌اند.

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

export type PartyRole = (typeof PARTY_ROLES)[number];

export const PARTY_ROLE_LABELS: Record<string, string> = {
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

/** برچسب فارسی یا کد انگلیسی نقش → کد استاندارد؛ نامعتبر → null. */
export function resolvePartyRole(value: string): string | null {
  const v = value.trim();
  if (!v) return null;
  if ((PARTY_ROLES as readonly string[]).includes(v)) return v;
  for (const [code, label] of Object.entries(PARTY_ROLE_LABELS)) {
    if (label === v || label.replace(/\s*\(پورسانتی\)$/, "") === v) return code;
  }
  return null;
}
