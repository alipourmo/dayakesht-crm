// برچسب و رنگ وضعیت‌ها — پورت status_badge از helpers.php

const MAP: Record<string, [string, string]> = {
  draft: ["bg-slate-100 text-slate-600", "پیش‌نویس"],
  issued: ["bg-blue-100 text-blue-700", "صادر شده"],
  partial: ["bg-amber-100 text-amber-700", "پرداخت جزئی"],
  paid: ["bg-emerald-100 text-emerald-700", "تسویه شده"],
  cancelled: ["bg-red-100 text-red-700", "لغو شده"],
  posted: ["bg-emerald-100 text-emerald-700", "قطعی"],
  active: ["bg-emerald-100 text-emerald-700", "فعال"],
  inactive: ["bg-slate-100 text-slate-600", "غیرفعال"],
  pending: ["bg-amber-100 text-amber-700", "در انتظار"],
  cleared: ["bg-emerald-100 text-emerald-700", "وصول شده"],
  bounced: ["bg-red-100 text-red-700", "برگشتی"],
  registered: ["bg-blue-100 text-blue-700", "ثبت شده"],
  calculated: ["bg-blue-100 text-blue-700", "محاسبه شده"],
  eligible: ["bg-blue-100 text-blue-700", "واجد پرداخت"],
  approved: ["bg-amber-100 text-amber-700", "تأیید شده"],
  reversed: ["bg-slate-200 text-slate-700", "معکوس"],
  void: ["bg-red-100 text-red-700", "باطل"],
  transferred: ["bg-blue-100 text-blue-700", "انتقال شده"],
  returned: ["bg-slate-200 text-slate-700", "عودت شده"],
  receipt: ["bg-emerald-100 text-emerald-700", "دریافت"],
  payment: ["bg-orange-100 text-orange-700", "پرداخت"],
  direct: ["bg-blue-100 text-blue-700", "فروش مستقیم"],
  partner: ["bg-violet-100 text-violet-700", "پورسانتی"],
  collaboration: ["bg-teal-100 text-teal-700", "همکاری/عمده"],
};

export function statusInfo(status: string): { className: string; label: string } {
  const [className, label] = MAP[status] ?? ["bg-slate-100 text-slate-600", status];
  return { className, label };
}
