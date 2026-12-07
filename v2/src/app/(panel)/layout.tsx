import { requireUser, hasPermission } from "@/lib/auth";
import { signOut } from "@/actions/auth";
import Sidebar from "@/components/Sidebar";

export default async function PanelLayout({ children }: { children: React.ReactNode }) {
  const user = await requireUser();
  return (
    <div className="flex min-h-screen">
      <Sidebar permissions={[...user.permissions]} />
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex items-center justify-between border-b border-slate-200 bg-white px-6 py-3">
          <div className="text-xs text-slate-500">
            کاربر: <span className="font-bold text-slate-700">{user.name}</span>
            {user.roleCodes.length > 0 && (
              <span className="mr-2 rounded-full bg-brand-light px-2 py-0.5 font-bold text-brand-dark">
                {user.roleCodes.join("، ")}
              </span>
            )}
          </div>
          <form action={signOut}>
            <button className="btn-ghost !py-1 text-xs" type="submit">
              خروج
            </button>
          </form>
        </header>
        <main className="flex-1 p-6">{children}</main>
      </div>
    </div>
  );
}
