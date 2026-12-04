import { createClient as createSupabaseClient } from "@supabase/supabase-js";

/**
 * کلاینت service_role — فقط سمت سرور (server actions / route handlers).
 * از RLS عبور می‌کند؛ به همین دلیل هیچ‌وقت به مرورگر منتقل نمی‌شود
 * و هر فراخوانی باید از طریق بررسی session/permission در lib/auth عبور کرده باشد.
 */
export function adminClient() {
  const url = process.env.NEXT_PUBLIC_SUPABASE_URL;
  const key = process.env.SUPABASE_SERVICE_ROLE_KEY;
  if (!url || !key) {
    throw new Error("پیکربندی Supabase روی سرور موجود نیست (NEXT_PUBLIC_SUPABASE_URL / SUPABASE_SERVICE_ROLE_KEY).");
  }
  return createSupabaseClient(url, key, { auth: { persistSession: false, autoRefreshToken: false } });
}
