import { redirect } from "next/navigation";
import { adminClient } from "@/lib/supabase/admin";
import { createClient } from "@/lib/supabase/server";

export interface SessionUser {
  id: number;
  authUid: string;
  name: string;
  username: string;
  email: string | null;
  roleCodes: string[];
  permissions: Set<string>;
}

interface UserRow {
  id: number;
  auth_uid: string | null;
  name: string;
  username: string;
  email: string | null;
  is_active: boolean;
  user_roles: { role: { id: number; code: string } | null }[];
}

/**
 * کاربر جاری سشن + نقش‌ها و مجوزهایش (از دیتابیس، نه کلاینت).
 * همه‌ی عملیات سرور از اینجا عبور می‌کنند — کنترل دسترسی سمت بک‌اند.
 */
export async function getSessionUser(): Promise<SessionUser | null> {
  const supabase = await createClient();
  const {
    data: { user },
  } = await supabase.auth.getUser();
  if (!user) return null;

  const admin = adminClient();
  const { data, error } = await admin
    .from("users")
    .select("id, auth_uid, name, username, email, is_active, user_roles(role:roles(id, code))")
    .eq("auth_uid", user.id)
    .eq("is_active", true)
    .maybeSingle();
  if (error || !data) return null;

  const row = data as unknown as UserRow;
  const roleIds = row.user_roles.map((ur) => ur.role?.id).filter((v): v is number => typeof v === "number");
  const roleCodes = row.user_roles.map((ur) => ur.role?.code).filter((v): v is string => typeof v === "string");

  const permissions = new Set<string>();
  if (roleIds.length > 0) {
    const { data: rps } = await admin
      .from("role_permissions")
      .select("permission:permissions(code)")
      .in("role_id", roleIds);
    for (const rp of (rps ?? []) as unknown as { permission: { code: string } | null }[]) {
      if (rp.permission?.code) permissions.add(rp.permission.code);
    }
  }

  return {
    id: row.id,
    authUid: row.auth_uid ?? user.id,
    name: row.name,
    username: row.username,
    email: row.email,
    roleCodes,
    permissions,
  };
}

export async function requireUser(): Promise<SessionUser> {
  const user = await getSessionUser();
  if (!user) redirect("/login");
  return user;
}

/** کنترل مجوز سمت بک‌اند — هر اکشن/صفحه‌ی نوشتنی باید این را صدا بزند. */
export async function requirePermission(code: string): Promise<SessionUser> {
  const user = await requireUser();
  if (!user.permissions.has(code) && !user.permissions.has("*")) {
    throw new Error("شما مجوز انجام این عملیات را ندارید.");
  }
  return user;
}

export function hasPermission(user: SessionUser, code: string): boolean {
  return user.permissions.has(code) || user.permissions.has("*");
}
