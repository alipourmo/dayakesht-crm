import { requireUser, hasPermission } from "@/lib/auth";
import { adminClient } from "@/lib/supabase/admin";
import { buildCsv } from "@/lib/csv";
import { PARTY_ROLE_LABELS } from "@/lib/partyRoles";

export const dynamic = "force-dynamic";

interface PartyExportRow {
  type: string;
  name: string;
  family: string | null;
  mobile: string | null;
  phone: string | null;
  national_id: string | null;
  economic_code: string | null;
  province: string | null;
  city: string | null;
  address: string | null;
  description: string | null;
  party_roles: { role_code: string }[];
}

const HEADERS = [
  "نوع",
  "نام",
  "نام خانوادگی",
  "موبایل",
  "تلفن",
  "کد ملی",
  "کد اقتصادی",
  "استان",
  "شهر",
  "نشانی",
  "توضیحات",
  "نقش‌ها",
];

/** خروجی CSV اشخاص — همان هدرهایی که ایمپورت می‌پذیرد (round-trip). */
export async function GET() {
  const user = await requireUser();
  if (!hasPermission(user, "parties.view")) return new Response("forbidden", { status: 403 });

  const admin = adminClient();
  const { data, error } = await admin
    .from("parties")
    .select(
      "type, name, family, mobile, phone, national_id, economic_code, province, city, address, description, party_roles(role_code)"
    )
    .order("id", { ascending: false })
    .limit(10000);
  if (error) return new Response("query failed", { status: 500 });

  const rows: string[][] = [HEADERS];
  for (const p of (data ?? []) as unknown as PartyExportRow[]) {
    const roles = (p.party_roles ?? [])
      .map((r) => PARTY_ROLE_LABELS[r.role_code] ?? r.role_code)
      .join("; ");
    rows.push([
      p.type === "organization" ? "حقوقی" : "حقیقی",
      p.name,
      p.family ?? "",
      p.mobile ?? "",
      p.phone ?? "",
      p.national_id ?? "",
      p.economic_code ?? "",
      p.province ?? "",
      p.city ?? "",
      p.address ?? "",
      p.description ?? "",
      roles,
    ]);
  }

  return new Response("\uFEFF" + buildCsv(rows), {
    headers: {
      "Content-Type": "text/csv; charset=utf-8",
      "Content-Disposition": 'attachment; filename="dayakesht-parties.csv"',
    },
  });
}
