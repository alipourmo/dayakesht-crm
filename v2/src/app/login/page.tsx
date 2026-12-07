"use client";

import { useActionState } from "react";
import Link from "next/link";
import { signIn } from "@/actions/auth";

export default function LoginPage({
  searchParams,
}: {
  searchParams: Promise<{ next?: string }>;
}) {
  const [state, formAction, pending] = useActionState(signIn, { message: null });
  return (
    <main className="flex min-h-screen items-center justify-center bg-brand p-4">
      <div className="w-full max-w-md rounded-2xl bg-white p-8 shadow-2xl">
        <div className="mb-6 text-center">
          <div className="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-light text-2xl font-black text-brand">
            د
          </div>
          <h1 className="text-xl font-black text-brand">سامانه مدیریت دایا‌کشت</h1>
          <p className="mt-1 text-sm text-slate-500">ورود کاربران سامانه</p>
        </div>
        <form action={formAction} className="space-y-4">
          <div>
            <label className="label" htmlFor="email">ایمیل</label>
            <input id="email" name="email" type="email" required className="input" dir="ltr" autoComplete="email" />
          </div>
          <div>
            <label className="label" htmlFor="password">گذرواژه</label>
            <input id="password" name="password" type="password" required className="input" dir="ltr" autoComplete="current-password" />
          </div>
          {state.message && (
            <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-bold text-red-700">{state.message}</p>
          )}
          <button type="submit" disabled={pending} className="btn-primary w-full">
            {pending ? "در حال ورود…" : "ورود"}
          </button>
        </form>
        <p className="mt-5 text-center text-xs text-slate-400">
          کاربر اول با ثبت‌نام، مدیر کل می‌شود —{" "}
          <Link href="/signup" className="font-bold text-brand hover:underline">ثبت‌نام</Link>
        </p>
      </div>
    </main>
  );
}
