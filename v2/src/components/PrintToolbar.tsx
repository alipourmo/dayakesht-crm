"use client";

/** نوار ابزار صفحه چاپ فاکتور — در خروجی چاپ/PDF پنهان می‌شود (کلاس no-print). */
export default function PrintToolbar({ id, size }: { id: number; size: "a4" | "a5" }) {
  const tab = (s: "a4" | "a5") =>
    `rounded-lg px-4 py-2 text-sm font-black transition ${
      size === s ? "bg-brand text-white" : "border border-slate-300 bg-white text-slate-600 hover:bg-slate-50"
    }`;

  return (
    <div className="no-print sticky top-0 z-10 mx-auto w-fit rounded-b-xl border border-t-0 border-slate-200 bg-white px-4 py-2.5 shadow-md">
      <div className="flex items-center gap-2">
        <a href={`/invoices/${id}/print?size=a4`} className={tab("a4")}>
          A4
        </a>
        <a href={`/invoices/${id}/print?size=a5`} className={tab("a5")}>
          A5
        </a>
        <button onClick={() => window.print()} className="btn-primary">
          چاپ / ذخیره PDF
        </button>
        <a href={`/invoices/${id}`} className="btn-ghost">
          بازگشت
        </a>
      </div>
      <p className="mt-1.5 text-center text-[11px] text-slate-500">
        در پنجره بازشده، مقصد را «ذخیره به‌صورت PDF» و اندازه کاغذ را {size === "a4" ? "A4" : "A5"} انتخاب کنید.
      </p>
    </div>
  );
}
