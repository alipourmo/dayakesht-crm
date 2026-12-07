"use server";

import { redirect } from "next/navigation";
import { createClient } from "@/lib/supabase/server";
import { adminClient } from "@/lib/supabase/admin";

export interface AuthFormState {
  message: string | null;
}

export async function signIn(_prev: AuthFormState, formData: FormData): Promise<AuthFormState> {
  const email = String(formData.get("email") ?? "").trim().toLowerCase();
  const password = String(formData.get("password") ?? "");
  if (!email || !password) {
    return { message: "ایمیل و گذرواژه را وارد کنید." };
  }
  const supabase = await createClient();
  const { error } = await supabase.auth.signInWithPassword({ email, password });
  if (error) {
    return { message: "ایمیل یا گذرواژه نادرست است." };
  }
  redirect("/dashboard");
}

export async function signUp(_prev: AuthFormState, formData: FormData): Promise<AuthFormState> {
  const name = String(formData.get("name") ?? "").trim();
  const email = String(formData.get("email") ?? "").trim().toLowerCase();
  const password = String(formData.get("password") ?? "");
  if (!name || !email || password.length < 8) {
    return { message: "نام، ایمیل و گذرواژه (حداقل ۸ کاراکتر) را کامل وارد کنید." };
  }

  // فقط تا زمانی که هیچ کاربری وجود ندارد (کاربر اول = مدیر کل)
  const admin = adminClient();
  const { count } = await admin.from("users").select("id", { count: "exact", head: true });
  if ((count ?? 0) > 0) {
    return { message: "ثبت‌نام باز بسته است؛ کاربران را مدیر سامانه می‌سازد." };
  }

  const supabase = await createClient();
  const { error } = await supabase.auth.signUp({
    email,
    password,
    options: { data: { name } },
  });
  if (error) {
    return { message: "خطا در ثبت‌نام: " + error.message };
  }
  redirect("/dashboard");
}

export async function signOut(): Promise<void> {
  const supabase = await createClient();
  await supabase.auth.signOut();
  redirect("/login");
}
