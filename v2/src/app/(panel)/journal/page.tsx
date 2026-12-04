import { adminClient } from "@/lib/supabase/admin";
import { requireUser } from "@/lib/auth";
import { money, formatJalali, faNumber } from "@/lib";
import { statusInfo } from "@/lib/status";

export const dynamic = "force-dynamic";

export default async function JournalPage({
  searchParams,
}: {
  searchParams: Promise<{ from?: string; to?: string }>;
}) {
  await requireUser();
  const params = await searchParams;
  const year = new Date().getUTCFullYear();
  const from = params.from ?? `${year}-01-01`;
  const to = params.to ?? `${year}-12-31`;
  const admin = adminClient();

  const [{ data: entries }, { data: lines }, { data: trial }, { data: accounts }] = await Promise.all([
    admin
      .from("journal_entries")
      .select("*")
      .gte("entry_date", from)
      .lte("entry_date", to)
      .order("id", { ascending: false })
      .limit(100),
    admin
      .from("journal_lines")
      .select("id, journal_entry_id, account_id, debit, credit, description, party:parties(display_name), account:accounts(code, name)")
      .order("id"),
    admin.rpc("trial_balance", { p_from: from, p_to: to }),
    admin.from("accounts").select("id, code, name, type").order("code"),
  ]);

  const linesByEntry = new Map<number, typeof lines>();
  for (const line of lines ?? []) {
    const arr = linesByEntry.get(line.journal_entry_id) ?? [];
    arr.push(line);
    linesByEntry.set(line.journal_entry_id, arr);
  }
  const accountName = new Map((accounts ?? []).map((a) => [a.id, a.name]));
  const trialRows = (trial ?? []) as {
    account_code: string;
    account_name: string;
    account_type: string;
    total_debit: number;
    total_credit: number;
  }[];
  const trialTotalDebit = trialRows.reduce((s, r) => s + Number(r.total_debit), 0);
  const trialTotalCredit = trialRows.reduce((s, r) => s + Number(r.total_credit), 0);

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-black text-brand">دفتر حساب</h1>
        <form className="flex items-center gap-2" method="get">
          <label className="text-xs font-bold text-slate-500">از</label>
          <input name="from" defaultValue={from} className="input !w-36 !py-1.5 text-xs" dir="ltr" placeholder="2026-01-01" />
          <label className="text-xs font-bold text-slate-500">تا</label>
          <input name="to" defaultValue={to} className="input !w-36 !py-1.5 text-xs" dir="ltr" placeholder="2026-12-31" />
          <button className="btn-ghost !py-1.5 text-xs">اعمال</button>
        </form>
      </div>

      <div className="grid gap-6 xl:grid-cols-2">
        <section className="card overflow-x-auto !p-0">
          <h2 className="border-b border-slate-100 px-5 py-3 text-sm font-black text-slate-700">
            اسناد ({faNumber((entries ?? []).length)} اخیر)
          </h2>
          <ul className="divide-y divide-slate-50">
            {(entries ?? []).map((entry) => {
              const entryLines = linesByEntry.get(entry.id) ?? [];
              const badge = statusInfo(entry.status);
              return (
                <li key={entry.id} className="px-5 py-3">
                  <div className="flex items-center justify-between gap-2">
                    <div>
                      <span className="text-sm font-black">{entry.number}</span>
                      <span className={`badge mr-2 ${badge.className}`}>{badge.label}</span>
                      <div className="text-xs text-slate-500">
                        {formatJalali(entry.entry_date)} — {entry.description}
                      </div>
                    </div>
                    <div className="text-left text-[11px] text-slate-400">
                      {entry.source_type}
                      <div>{accountName.get(entryLines[0]?.account_id ?? 0) ?? ""}</div>
                    </div>
                  </div>
                  <table className="mt-2 w-full text-xs">
                    <tbody>
                      {entryLines.map((line) => (
                        <tr key={line.id}>
                          <td className="py-0.5 text-slate-600">
                            {(line.account as unknown as { code: string; name: string }).code}{" "}
                            {(line.account as unknown as { name: string }).name}
                            {(line.party as unknown as { display_name?: string } | null)?.display_name && (
                              <span className="text-slate-400">
                                {" "}
                                — {(line.party as unknown as { display_name: string }).display_name}
                              </span>
                            )}
                          </td>
                          <td className="w-28 py-0.5 text-left font-black">{line.debit ? money(line.debit, false) : ""}</td>
                          <td className="w-28 py-0.5 text-left font-black">{line.credit ? money(line.credit, false) : ""}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </li>
              );
            })}
            {(entries ?? []).length === 0 && (
              <li className="px-5 py-8 text-center text-sm text-slate-400">سندی در این بازه نیست</li>
            )}
          </ul>
        </section>

        <section className="card overflow-x-auto !p-0">
          <h2 className="border-b border-slate-100 px-5 py-3 text-sm font-black text-slate-700">
            تراز آزمایشی ({formatJalali(from)} تا {formatJalali(to)})
          </h2>
          <table className="w-full">
            <thead className="bg-slate-50">
              <tr>
                <th className="th">حساب</th>
                <th className="th">بدهکار</th>
                <th className="th">بستانکار</th>
              </tr>
            </thead>
            <tbody>
              {trialRows.map((row) => (
                <tr key={row.account_code} className="border-t border-slate-50">
                  <td className="td text-xs">
                    <span className="font-mono" dir="ltr">{row.account_code}</span> {row.account_name}
                  </td>
                  <td className="td text-left text-xs font-black">
                    {Number(row.total_debit) ? money(row.total_debit, false) : "—"}
                  </td>
                  <td className="td text-left text-xs font-black">
                    {Number(row.total_credit) ? money(row.total_credit, false) : "—"}
                  </td>
                </tr>
              ))}
              <tr className="border-t-2 border-slate-300 bg-slate-50">
                <td className="td text-xs font-black">جمع کل</td>
                <td className="td text-left text-xs font-black">{money(trialTotalDebit, false)}</td>
                <td className="td text-left text-xs font-black">{money(trialTotalCredit, false)}</td>
              </tr>
            </tbody>
          </table>
          {trialTotalDebit !== trialTotalCredit && (
            <p className="bg-red-50 px-5 py-2 text-xs font-bold text-red-700">
              ⚠ تراز نیست! اختلاف {money(Math.abs(trialTotalDebit - trialTotalCredit), false)}
            </p>
          )}
        </section>
      </div>
    </div>
  );
}
