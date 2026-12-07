import { adminClient } from "@/lib/supabase/admin";
import { requireUser, hasPermission } from "@/lib/auth";
import SettingsForm from "@/components/SettingsForm";

export const dynamic = "force-dynamic";

export default async function SettingsPage() {
  const user = await requireUser();
  const admin = adminClient();
  const { data: settingsRows } = await admin.from("settings").select("setting_key, setting_value");
  const settings = Object.fromEntries((settingsRows ?? []).map((r) => [r.setting_key, r.setting_value ?? ""]));

  const canEdit = hasPermission(user, "settings.manage");

  return (
    <div className="space-y-6">
      <h1 className="text-xl font-black text-brand">تنظیمات</h1>

      <section>
        <h2 className="mb-3 text-sm font-black text-slate-700">اطلاعات حقوقی شرکت (روی فاکتورها درج می‌شود)</h2>
        {!canEdit && (
          <p className="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-bold text-amber-700">
            فقط مشاهده — برای ویرایش به مدیر سامانه مراجعه کنید.
          </p>
        )}
        <SettingsForm settings={settings} disabled={!canEdit} />
      </section>

      <section className="card text-xs text-slate-500">
        <h2 className="mb-2 text-sm font-black text-slate-700">سیاست پولی و امنیت</h2>
        <ul className="space-y-1">
          <li>• ذخیره‌سازی مبالغ: <b>ریال</b> — نمایش: <b>تومان</b> (تبدیل فقط در لایه ورودی/نمایش)</li>
          <li>• تاریخ‌ها: میلادی در دیتابیس، شمسی در رابط کاربری</li>
          <li>• اسناد صادرشده قابل ویرایش/حذف نیستند؛ اصلاح فقط با سند معکوس</li>
          <li>• کنترل دسترسی سمت بک‌اند روی همه عملیات اعمال می‌شود</li>
          <li>• تنظیمات پیامک: نسخه ۲ فعلاً پیامک ارسال نمی‌کند (فقط اعلان داخلی)</li>
        </ul>
      </section>
    </div>
  );
}
