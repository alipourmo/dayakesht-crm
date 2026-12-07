"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

const NAV = [
  { href: "/dashboard", label: "داشبورد", perm: "dashboard.view", icon: "▦" },
  { href: "/parties", label: "اشخاص", perm: "parties.view", icon: "◉" },
  { href: "/products", label: "نهاده‌ها", perm: "products.view", icon: "⬡" },
  { href: "/invoices", label: "فاکتورها", perm: "invoices.view", icon: "▤" },
  { href: "/payments", label: "دریافت و پرداخت", perm: "payments.view", icon: "◆" },
  { href: "/journal", label: "دفتر حساب", perm: "accounting.view", icon: "≡" },
  { href: "/settings", label: "تنظیمات", perm: "settings.manage", icon: "⚙" },
];

export default function Sidebar({ permissions }: { permissions: string[] }) {
  const pathname = usePathname();
  const has = (p: string) => permissions.includes("*") || permissions.includes(p);
  return (
    <aside className="flex w-60 shrink-0 flex-col bg-brand text-white">
      <div className="flex items-center gap-2 border-b border-white/10 px-5 py-4">
        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-light font-black text-brand">
          د
        </span>
        <div>
          <div className="text-sm font-black">دایا‌کشت</div>
          <div className="text-[11px] text-white/60">سامانه مدیریت داخلی</div>
        </div>
      </div>
      <nav className="flex-1 space-y-1 overflow-y-auto p-3">
        {NAV.filter((item) => has(item.perm)).map((item) => {
          const active = pathname === item.href || pathname.startsWith(item.href + "/");
          return (
            <Link
              key={item.href}
              href={item.href}
              className={`flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-bold transition ${
                active ? "bg-brand-light text-brand-dark" : "text-white/80 hover:bg-white/10 hover:text-white"
              }`}
            >
              <span className="w-4 text-center">{item.icon}</span>
              {item.label}
            </Link>
          );
        })}
      </nav>
      <div className="border-t border-white/10 px-4 py-3 text-[11px] text-white/50">
        نسخه ۲ — Vercel + Supabase
      </div>
    </aside>
  );
}
