import React, { useCallback, useEffect, useState } from "react";
import { ArrowLeft, Check, Copy, KeyRound, Loader2, Plus, Trash2, UserPlus } from "lucide-react";
import { gm, type ContactGroup, type SignupForm } from "./api";
import { useFeedback } from "./feedback";

const input = "w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-[#1f9d4c]";

/** The HTML to paste into any website: a plain form, no script needed. */
export function htmlSnippet(form: Pick<SignupForm, "subscribe_url" | "title">): string {
  return [
    `<form action="${form.subscribe_url}" method="post">`,
    `  <input type="email" name="email" required placeholder="Your email address" aria-label="Email address">`,
    `  <input type="text" name="name" placeholder="Your name (optional)" aria-label="Your name">`,
    `  <!-- Leave this hidden field empty: it catches bots. -->`,
    `  <input type="text" name="gm_hp" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">`,
    `  <button type="submit">Subscribe to ${escapeAttribute(form.title)}</button>`,
    `</form>`,
  ].join("\n");
}

/** For a website's own server: the secret stays there, and the visitor's IP is passed on. */
export function serverSnippet(form: Pick<SignupForm, "subscribe_url">): string {
  return [
    `curl -X POST ${form.subscribe_url} \\`,
    `  -H "Accept: application/json" -H "Content-Type: application/json" \\`,
    `  -H "X-Greenmail-Form-Secret: $GREENMAIL_FORM_SECRET" \\`,
    `  -d '{"email":"ada@example.com","name":"Ada","ip":"203.0.113.9"}'`,
  ].join("\n");
}

function escapeAttribute(value: string): string {
  return value.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
}

type Draft = { title: string; group: number | "new"; group_name: string; redirect_url: string; allowed_origins: string; server_only: boolean };

/** Sign-up forms: people subscribe on the mailbox's own website, confirm by email, and join a contact group. */
export function SignupFormsView({ token, onSessionError, onBack }: { token: string; onSessionError: (error: unknown) => void; onBack: () => void }) {
  const { toast, confirm } = useFeedback();
  const [forms, setForms] = useState<SignupForm[] | null>(null);
  const [groups, setGroups] = useState<ContactGroup[]>([]);
  const [draft, setDraft] = useState<Draft | null>(null);
  const [saving, setSaving] = useState(false);

  const load = useCallback(() => {
    gm<{ forms: SignupForm[] }>("/signup-forms", token)
      .then((response) => setForms(response.forms))
      .catch((error) => {
        onSessionError(error);
        setForms([]);
      });
    gm<{ groups: ContactGroup[] }>("/contacts?all=1", token)
      .then((response) => setGroups(response.groups))
      .catch(() => setGroups([]));
  }, [token, onSessionError]);

  useEffect(load, [load]);

  const replace = (form: SignupForm) => setForms((current) => (current ?? []).map((f) => (f.id === form.id ? form : f)));

  const create = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!draft) return;
    setSaving(true);
    try {
      const body = {
        title: draft.title,
        redirect_url: draft.redirect_url || null,
        allowed_origins: draft.allowed_origins || null,
        server_only: draft.server_only,
        ...(draft.group === "new" ? { group_name: draft.group_name } : { group_id: draft.group }),
      };
      const { form } = await gm<{ form: SignupForm }>("/signup-forms", token, { method: "POST", body: JSON.stringify(body) });
      setForms((current) => [...(current ?? []), form]);
      setDraft(null);
      toast("Sign-up form ready. Copy the code onto your website.");
    } catch (error) {
      onSessionError(error);
      toast(error instanceof Error ? error.message : "The form could not be saved.", "error");
    } finally {
      setSaving(false);
    }
  };

  const update = async (form: SignupForm, changes: Partial<SignupForm>) => {
    try {
      replace((await gm<{ form: SignupForm }>(`/signup-forms/${form.id}`, token, { method: "PUT", body: JSON.stringify(changes) })).form);
      toast("Saved.");
    } catch (error) {
      onSessionError(error);
      toast(error instanceof Error ? error.message : "Could not save.", "error");
    }
  };

  const rotate = async (form: SignupForm) => {
    if (!(await confirm({ title: "Make a new secret?", message: "The old secret stops working straight away. Update your website's server with the new one.", confirmLabel: "New secret", danger: true }))) return;
    try {
      replace((await gm<{ form: SignupForm }>(`/signup-forms/${form.id}/secret`, token, { method: "POST" })).form);
      toast("New secret made.");
    } catch (error) {
      onSessionError(error);
    }
  };

  const remove = async (form: SignupForm) => {
    if (!(await confirm({ title: `Delete the sign-up form “${form.title}”?`, message: "It stops working on your website. The group and the people in it stay in your contacts.", confirmLabel: "Delete form", danger: true }))) return;
    try {
      await gm(`/signup-forms/${form.id}`, token, { method: "DELETE" });
      setForms((current) => (current ?? []).filter((f) => f.id !== form.id));
      toast("Sign-up form deleted.");
    } catch (error) {
      onSessionError(error);
    }
  };

  const freeGroups = groups.filter((g) => !forms?.some((f) => f.group?.id === g.id));

  return (
    <section className="flex min-h-0 flex-1 flex-col overflow-y-auto bg-white p-3 sm:p-6">
      <div className="mx-auto w-full max-w-3xl">
        <button type="button" onClick={onBack} className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-slate-600 hover:text-slate-900">
          <ArrowLeft className="h-4 w-4" /> Campaigns
        </button>
        <div className="flex flex-wrap items-center gap-2">
          <div className="mr-auto">
            <h1 className="flex items-center gap-2 text-xl font-black text-slate-900 sm:text-2xl"><UserPlus className="h-6 w-6 text-[#1f9d4c]" /> Sign-up forms</h1>
            <p className="text-sm text-slate-500">Let people subscribe on your own website. They confirm by email, then join a group you can send campaigns to.</p>
          </div>
          {!draft && (
            <button type="button" className="inline-flex items-center gap-1.5 rounded-lg bg-[#1f9d4c] px-3 py-2 text-sm font-bold text-white" onClick={() => setDraft({ title: "", group: freeGroups[0]?.id ?? "new", group_name: "Newsletter", redirect_url: "", allowed_origins: "", server_only: false })}>
              <Plus className="h-4 w-4" /> New sign-up form
            </button>
          )}
        </div>

        {draft && (
          <form onSubmit={create} className="mt-5 grid gap-3 rounded-xl border border-slate-200 p-4">
            <label className="grid gap-1 text-sm font-semibold text-slate-700">
              Name of your list (shown in the confirmation email)
              <input className={input} value={draft.title} maxLength={120} placeholder="e.g. Our monthly newsletter" onChange={(e) => setDraft({ ...draft, title: e.target.value })} />
            </label>
            <label className="grid gap-1 text-sm font-semibold text-slate-700">
              Put people who sign up in
              <select className={input} value={draft.group} onChange={(e) => setDraft({ ...draft, group: e.target.value === "new" ? "new" : Number(e.target.value) })}>
                {freeGroups.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                <option value="new">A new group…</option>
              </select>
            </label>
            {draft.group === "new" && (
              <input className={input} aria-label="New group name" value={draft.group_name} maxLength={80} onChange={(e) => setDraft({ ...draft, group_name: e.target.value })} />
            )}
            <label className="grid gap-1 text-sm font-semibold text-slate-700">
              Thank-you page on your website (optional)
              <input className={input} type="url" value={draft.redirect_url} placeholder="https://www.example.com/thanks" onChange={(e) => setDraft({ ...draft, redirect_url: e.target.value })} />
            </label>
            <label className="grid gap-1 text-sm font-semibold text-slate-700">
              Only accept sign-ups from these websites (optional)
              <input className={input} value={draft.allowed_origins} placeholder="https://www.example.com" onChange={(e) => setDraft({ ...draft, allowed_origins: e.target.value })} />
            </label>
            <label className="flex items-center gap-2 text-sm text-slate-700">
              <input type="checkbox" checked={draft.server_only} onChange={(e) => setDraft({ ...draft, server_only: e.target.checked })} />
              Only from my website's server (needs the secret)
            </label>
            <div className="flex gap-2">
              <button type="submit" disabled={saving} className="inline-flex items-center gap-1.5 rounded-lg bg-[#1f9d4c] px-3 py-2 text-sm font-bold text-white disabled:opacity-60">
                {saving && <Loader2 className="h-4 w-4 animate-spin" />} Create form
              </button>
              <button type="button" className="rounded-lg px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100" onClick={() => setDraft(null)}>Cancel</button>
            </div>
          </form>
        )}

        {forms === null ? (
          <Loader2 className="mt-6 h-5 w-5 animate-spin text-slate-400" />
        ) : forms.length === 0 && !draft ? (
          <div className="mt-12 flex flex-col items-center gap-2 text-center text-slate-500">
            <UserPlus className="h-10 w-10 text-slate-300" />
            <p className="text-sm">No sign-up forms yet.</p>
          </div>
        ) : (
          <ul className="mt-5 grid gap-4">
            {forms.map((form) => <li key={form.id} className="rounded-xl border border-slate-200 p-4"><FormCard form={form} onUpdate={(changes) => void update(form, changes)} onRotate={() => void rotate(form)} onDelete={() => void remove(form)} /></li>)}
          </ul>
        )}
      </div>
    </section>
  );
}

function FormCard({ form, onUpdate, onRotate, onDelete }: { form: SignupForm; onUpdate: (changes: Partial<SignupForm>) => void; onRotate: () => void; onDelete: () => void }) {
  const [showSecret, setShowSecret] = useState(false);

  return (
    <>
      <div className="flex items-start gap-2">
        <div className="min-w-0 flex-1">
          <p className="truncate font-bold text-slate-900">{form.title}</p>
          <p className="text-xs text-slate-500">
            Into the group “{form.group?.name}” · {form.subscribed_count} subscribed{form.pending_count ? ` · ${form.pending_count} waiting to confirm` : ""}
          </p>
        </div>
        <button type="button" aria-label={`Delete the sign-up form ${form.title}`} title="Delete form" onClick={onDelete} className="rounded-full p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600">
          <Trash2 className="h-4 w-4" />
        </button>
      </div>

      <p className="mt-3 text-xs font-bold uppercase tracking-wide text-slate-500">Paste into your website</p>
      <CodeBox code={htmlSnippet(form)} label="Copy HTML" />

      <details className="mt-3 text-sm">
        <summary className="cursor-pointer font-semibold text-slate-700">From your website's server, and settings</summary>
        <p className="mt-2 text-xs text-slate-500">Send JSON with the secret to keep sign-ups server-side; pass the visitor's IP address as "ip". Keep the secret out of web pages.</p>
        <CodeBox code={serverSnippet(form)} label="Copy example" />
        <div className="mt-2 flex flex-wrap items-center gap-2">
          <code className="rounded bg-slate-100 px-2 py-1 text-xs">{showSecret ? form.secret : "gms_••••••••••••"}</code>
          <button type="button" className="text-xs font-semibold text-[#14632f]" onClick={() => setShowSecret((v) => !v)}>{showSecret ? "Hide" : "Show"} secret</button>
          {showSecret && <CopyButton text={form.secret} label="Copy secret" />}
          <button type="button" className="inline-flex items-center gap-1 text-xs font-semibold text-slate-600" onClick={onRotate}><KeyRound className="h-3.5 w-3.5" /> New secret</button>
        </div>
        <label className="mt-3 flex items-center gap-2 text-sm text-slate-700">
          <input type="checkbox" checked={form.server_only} onChange={(e) => onUpdate({ server_only: e.target.checked })} />
          Only from my website's server (needs the secret)
        </label>
        <p className="mt-2 text-xs text-slate-500">
          Thank-you page: {form.redirect_url || "none (people see a Green Mail page)"} · Websites allowed: {form.allowed_origins || "any"}
        </p>
      </details>
    </>
  );
}

function CodeBox({ code, label }: { code: string; label: string }) {
  return (
    <div className="mt-1">
      <pre className="max-h-48 overflow-auto rounded-lg bg-slate-900 p-3 text-xs leading-relaxed text-slate-100"><code>{code}</code></pre>
      <CopyButton text={code} label={label} />
    </div>
  );
}

function CopyButton({ text, label }: { text: string; label: string }) {
  const [copied, setCopied] = useState(false);
  return (
    <button
      type="button"
      className="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-[#14632f]"
      onClick={() => {
        void navigator.clipboard?.writeText(text).then(() => {
          setCopied(true);
          window.setTimeout(() => setCopied(false), 1500);
        });
      }}
    >
      {copied ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />} {copied ? "Copied" : label}
    </button>
  );
}
