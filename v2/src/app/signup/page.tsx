"use client";

import { useActionState } from "react";
import Link from "next/link";
import { signUp } from "@/actions/auth";

export default function SignupPage() {
  const [state, formAction, pending] = useActionState(signUp, { message: null });
  return (
    <main className="flex min-h-screen items-center justify-center bg-brand p-4">
      <div className="w-full max-w-md rounded-2xl bg-white p-8 shadow-2xl">
        <div className="mb-6 text-center">
          <h1 className="text-xl font-black text-brand">ساخت اولین حساب مدیر کل</h1>
          <p className="mt-1 text-sm text-slate-500">فقط تا زمانی که هیچ کاربری ثبت نشده باز است</p>
        </div>
        <form action={formAction} className="space-y-4">
          <div>
            <label className="label" htmlFor="name">نام و نام خانوادگی</label>
            <input id="name" name="name" required className="input" />
          </div>
          <div>
            <label className="label" htmlFor="email">ایمیل</label>
            <input id="email" name="email" type="email" required className="input" dir="ltr" />
          </div>
          <div>
            <label className="label" htmlFor="password">گذرواژه (حداقل ۸ کاراکتر)</label>
            <input id="password" name="password" type="password" required minLength={8} className="input" dir="ltr" />
          </div>
          {state.message && (
            <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-bold text-red-700">{state.message}</p>
          )}
          <button type="submit" disabled={pending} className="btn-primary w-full">
            {pending ? "در حال ساخت…" : "ساخت حساب و ورود"}
          </button>
        </form>
        <p className="mt-5 text-center text-xs text-slate-400">
          حساب دارید؟{" "}
          <Link href="/login" className="font-bold text-brand hover:underline">ورود</Link>
        </p>
      </div>
    </main>
  );
}
