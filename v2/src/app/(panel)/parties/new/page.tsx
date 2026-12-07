import PartyForm from "@/components/PartyForm";
import { requireUser } from "@/lib/auth";
import { redirect } from "next/navigation";

export default async function NewPartyPage() {
  const user = await requireUser();
  if (!user.permissions.has("parties.create") && !user.permissions.has("*")) redirect("/parties");
  return (
    <div className="space-y-4">
      <h1 className="text-xl font-black text-brand">شخص جدید</h1>
      <PartyForm />
    </div>
  );
}
