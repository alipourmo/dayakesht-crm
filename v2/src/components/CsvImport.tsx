"use client";

import { useActionState } from "react";
import { faNumber } from "@/lib/money";

export interface CsvImportState {
  error?: string;
  message?: string;
  errors?: string[];
}

/**
 * آپلودر CSV — فایل را با فرم به اکشن سرور می‌فرستد و نتیجه/خطاهای ردیفی را نمایش می‌دهد.
 * هدر فایل باید مانند خروجی CSV همان بخش باشد.
 */
export default function CsvImport({
  action,
  label,
}: {
  action: (prev: CsvImportState, formData: FormData) => Promise<CsvImportState>;
  label: string;
}) {
  const [state, formAction, pending] = useActionState<CsvImportState, FormData>(action, {});

  return (
    <form action={formAction} className="flex flex-wrap items-center gap-2">
      <input
        type="file"
        name="file"
        accept=".csv,text/csv"
        required
        className="text-xs file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-bold"
      />
      <button type="submit" disabled={pending} className="btn-ghost">
        {pending ? "در حال ایمپورت…" : label}
      </button>
      {state.error && (
        <span className="text-xs font-bold text-red-700">{state.error}</span>
      )}
      {state.message && (
        <span className="text-xs font-bold text-green-700">{state.message}</span>
      )}
      {state.errors && state.errors.length > 0 && (
        <details className="text-xs text-amber-700">
          <summary className="cursor-pointer font-bold">
            {faNumber(state.errors.length)} ردیف با خطا
          </summary>
          <ul className="mt-1 max-w-md list-inside list-disc space-y-0.5">
            {state.errors.map((e) => (
              <li key={e}>{e}</li>
            ))}
          </ul>
        </details>
      )}
    </form>
  );
}
