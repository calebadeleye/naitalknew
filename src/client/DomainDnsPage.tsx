import { useCallback, useEffect, useRef, useState } from "react";
import { ArrowLeft, Loader2, Lock, Pencil, Plus, RefreshCw, Trash2 } from "lucide-react";
import { laravelApi } from "../shared/api";
import type { useToast } from "../toast/ToastProvider";

/*
 * Client portal: self-service DNS for one domain. DNS records on NAI TALK's
 * nameservers, and which nameservers the domain points at. Only reachable
 * when the backend says DNS is enabled.
 */

export type DnsRecordRow = {
  id: string;
  name: string;
  type: string;
  content: string;
  ttl: number;
  priority: number | null;
  proxied: boolean | null;
  locked: boolean;
};

type Zone = {
  managed_by: "naitalk_nameservers" | "managed";
  delegation_status: string;
  delegation_checked_at: string | null;
  observed_nameservers: string[];
  expected_nameservers: string[];
};

type DnsPayload = {
  domain: { id: number; domain_name: string };
  zone: Zone | null;
  can_enable: boolean;
  enable_blocked_reason: string | null;
  records: DnsRecordRow[];
};

type NameserverPayload = {
  can_change: boolean;
  reason: string | null;
  current: { mode: string | null; hosts: string[] };
  naitalk_nameservers: string[];
};

type RecordForm = { type: string; name: string; content: string; ttl: string; priority: string };

const RECORD_HINTS: Record<string, { label: string; placeholder: string }> = {
  A: { label: "IPv4 address", placeholder: "203.0.113.10" },
  AAAA: { label: "IPv6 address", placeholder: "2001:db8::1" },
  CNAME: { label: "Points to", placeholder: "target.example.com" },
  MX: { label: "Mail server", placeholder: "mail.example.com" },
  TXT: { label: "Text", placeholder: "v=spf1 mx ~all" },
  SRV: { label: "Weight, port and target", placeholder: "5 5060 sip.example.com" },
  CAA: { label: "Value", placeholder: '0 issue "letsencrypt.org"' },
  NS: { label: "Nameserver", placeholder: "ns1.example.com" },
};

const TTL_OPTIONS = [
  { value: "300", label: "5 minutes" },
  { value: "3600", label: "1 hour" },
  { value: "14400", label: "4 hours" },
  { value: "86400", label: "1 day" },
];

const EMPTY_FORM: RecordForm = { type: "A", name: "", content: "", ttl: "3600", priority: "10" };

export function ttlLabel(ttl: number): string {
  return TTL_OPTIONS.find((option) => option.value === String(ttl))?.label ?? `${ttl} seconds`;
}

/** Where the domain points, in words. */
export function delegationMessage(status: string): { label: string; detail: string; tone: string } {
  if (status === "delegated") return { label: "Working", detail: "Your domain uses these DNS records.", tone: "text-emerald-300" };
  if (status === "elsewhere") {
    return { label: "Pointing elsewhere", detail: "Your domain uses other nameservers, so the records below are saved but not live yet.", tone: "text-yellow-200" };
  }
  return { label: "Not confirmed yet", detail: "We couldn't see your domain's nameservers yet. A change can take up to 48 hours to show.", tone: "text-white/60" };
}

export function DomainDnsPage({
  token,
  domainId,
  navigate,
  toast,
}: {
  token: string;
  domainId: number | null;
  navigate: (path: string) => void;
  toast: ReturnType<typeof useToast>;
}) {
  const base = `/api/v1/client/domains/${domainId}`;
  const [tab, setTab] = useState<"records" | "nameservers">("records");
  const [data, setData] = useState<DnsPayload | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [form, setForm] = useState<RecordForm | null>(null);
  const [editingId, setEditingId] = useState<string | null>(null);
  const formRef = useRef<HTMLFormElement>(null);
  const formOpen = form !== null;

  // The form opens above the list, which can be out of sight when editing a record further down.
  useEffect(() => {
    if (!formOpen) return;
    formRef.current?.scrollIntoView?.({ block: "center" });
    formRef.current?.querySelector("select")?.focus({ preventScroll: true });
  }, [formOpen, editingId]);

  const load = useCallback(async () => {
    try {
      setData(await laravelApi<DnsPayload>(`${base}/dns`, token));
      setError(null);
    } catch (problem) {
      setError(problem instanceof Error ? problem.message : "Could not load DNS for this domain.");
    }
  }, [base, token]);

  useEffect(() => {
    if (domainId) void load();
  }, [domainId, load]);

  /** Runs one change, says how it went, and reloads what the DNS server now holds. */
  const run = async (action: () => Promise<unknown>, success: string): Promise<boolean> => {
    setBusy(true);
    try {
      await action();
      toast.push({ type: "success", message: success });
      await load();
      return true;
    } catch (problem) {
      toast.push({ type: "error", message: problem instanceof Error ? problem.message : "Something went wrong. Please try again." });
      return false;
    } finally {
      setBusy(false);
    }
  };

  const closeForm = () => {
    setForm(null);
    setEditingId(null);
  };

  const saveRecord = async () => {
    if (!form) return;
    const body = JSON.stringify({
      type: form.type,
      name: form.name.trim() || "@",
      content: form.content,
      ttl: Number(form.ttl),
      priority: form.type === "MX" || form.type === "SRV" ? Number(form.priority) : null,
    });
    const saved = await run(
      () => laravelApi(editingId ? `${base}/dns/records/${editingId}` : `${base}/dns/records`, token, { method: editingId ? "PUT" : "POST", body }),
      editingId ? "Record updated." : "Record added.",
    );
    if (saved) closeForm();
  };

  const deleteRecord = (record: DnsRecordRow) => {
    if (!window.confirm(`Delete the ${record.type} record for "${record.name}"? Anything using it will stop working.`)) return;
    void run(() => laravelApi(`${base}/dns/records/${record.id}`, token, { method: "DELETE" }), "Record deleted.");
  };

  const back = (
    <button type="button" className="mb-4 inline-flex items-center gap-2 text-sm font-bold text-white/60 hover:text-white" onClick={() => navigate("/client/domains")}>
      <ArrowLeft className="h-4 w-4" /> My Domains
    </button>
  );

  if (!domainId || (error && !data)) {
    return (
      <section>
        {back}
        <div className="portal-card text-center" role="alert">
          <p className="text-sm text-white/60">{error || "Domain not found."}</p>
          {domainId && (
            <button type="button" className="btn-outline mt-4 justify-center" onClick={() => void load()}>
              Try again
            </button>
          )}
        </div>
      </section>
    );
  }

  if (!data) {
    return (
      <div className="flex min-h-[40vh] items-center justify-center text-white/50">
        <Loader2 className="h-6 w-6 animate-spin" aria-label="Loading DNS" />
      </div>
    );
  }

  const delegation = data.zone ? delegationMessage(data.zone.delegation_status) : null;

  return (
    <section>
      {back}
      <h2 className="break-words text-2xl font-black text-white">DNS for {data.domain.domain_name}</h2>

      <div className="mt-5 flex gap-2" role="tablist" aria-label="DNS settings">
        {(["records", "nameservers"] as const).map((name) => (
          <button
            key={name}
            type="button"
            role="tab"
            aria-selected={tab === name}
            className={`${tab === name ? "btn-primary" : "btn-outline"} justify-center !text-[11px]`}
            onClick={() => setTab(name)}
          >
            {name === "records" ? "DNS Records" : "Nameservers"}
          </button>
        ))}
      </div>

      {tab === "nameservers" && <NameserversTab base={base} token={token} hasZone={data.zone !== null} busy={busy} run={run} navigate={navigate} />}

      {tab === "records" && !data.zone && (
        <div className="portal-card mt-5">
          <h3 className="text-lg font-black text-white">Manage this domain's DNS here</h3>
          {data.can_enable ? (
            <>
              <p className="mt-2 text-sm text-white/60">
                We'll set up starting records for a NAI TALK website and email. Your website and email keep working as they do now until you change the domain's
                nameservers.
              </p>
              <button
                type="button"
                className="btn-primary mt-4 justify-center"
                disabled={busy}
                onClick={() => void run(() => laravelApi(`${base}/dns`, token, { method: "POST", body: JSON.stringify({ template: "hosting" }) }), "DNS is ready to manage.")}
              >
                {busy ? "Setting up..." : "Turn on DNS"}
              </button>
            </>
          ) : (
            <p className="mt-2 text-sm text-white/60">{data.enable_blocked_reason}</p>
          )}
        </div>
      )}

      {tab === "records" && data.zone && delegation && (
        <>
          <div className="portal-card mt-5 flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
              <p className={`text-sm font-black ${delegation.tone}`}>{delegation.label}</p>
              <p className="mt-1 text-sm text-white/60">{delegation.detail}</p>
              {data.zone.delegation_status !== "delegated" && data.zone.expected_nameservers.length > 0 && (
                <p className="mt-2 text-xs text-white/60">
                  To use these records, check they are complete, then set your nameservers to{" "}
                  <strong className="break-words text-white">{data.zone.expected_nameservers.join(" and ")}</strong>.
                </p>
              )}
            </div>
            <button
              type="button"
              className="btn-outline justify-center !text-[11px]"
              disabled={busy}
              onClick={() => void run(() => laravelApi(`${base}/dns/check-delegation`, token, { method: "POST" }), "Checked just now.")}
            >
              <RefreshCw className="h-3.5 w-3.5" /> Check now
            </button>
          </div>

          <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
            <p className="text-sm text-white/55">Changes can take as long as the old record's TTL to reach everyone.</p>
            {!form && (
              <button type="button" className="btn-primary justify-center !text-[11px]" onClick={() => setForm(EMPTY_FORM)}>
                <Plus className="h-3.5 w-3.5" /> Add record
              </button>
            )}
          </div>

          {form && (
            <form
              ref={formRef}
              className="portal-card mt-4"
              aria-label={editingId ? "Edit record" : "Add record"}
              onSubmit={(event) => {
                event.preventDefault();
                void saveRecord();
              }}
            >
              <div className="grid gap-4 sm:grid-cols-2">
                <label className="admin-field">
                  <span>Type</span>
                  <select value={form.type} onChange={(event) => setForm({ ...form, type: event.target.value })}>
                    {Object.keys(RECORD_HINTS).map((type) => (
                      <option key={type}>{type}</option>
                    ))}
                  </select>
                </label>
                <label className="admin-field">
                  <span>Name (@ for the domain itself)</span>
                  <input value={form.name} placeholder="www" onChange={(event) => setForm({ ...form, name: event.target.value })} />
                </label>
                <label className="admin-field sm:col-span-2">
                  <span>{RECORD_HINTS[form.type].label}</span>
                  <input required value={form.content} placeholder={RECORD_HINTS[form.type].placeholder} onChange={(event) => setForm({ ...form, content: event.target.value })} />
                </label>
                {(form.type === "MX" || form.type === "SRV") && (
                  <label className="admin-field">
                    <span>Priority (lowest is tried first)</span>
                    <input required type="number" min={0} max={65535} value={form.priority} onChange={(event) => setForm({ ...form, priority: event.target.value })} />
                  </label>
                )}
                <label className="admin-field">
                  <span>TTL (how long others remember it)</span>
                  <select value={form.ttl} onChange={(event) => setForm({ ...form, ttl: event.target.value })}>
                    {!TTL_OPTIONS.some((option) => option.value === form.ttl) && <option value={form.ttl}>{form.ttl} seconds</option>}
                    {TTL_OPTIONS.map((option) => (
                      <option key={option.value} value={option.value}>
                        {option.label}
                      </option>
                    ))}
                  </select>
                </label>
              </div>
              <div className="mt-5 flex gap-2">
                <button type="submit" className="btn-primary justify-center" disabled={busy}>
                  {busy ? "Saving..." : "Save record"}
                </button>
                <button type="button" className="btn-outline justify-center" disabled={busy} onClick={closeForm}>
                  Cancel
                </button>
              </div>
            </form>
          )}

          <ul className="mt-4 grid gap-2" aria-label="DNS records">
            {data.records.map((record) => (
              <li key={record.id} className="portal-card flex flex-wrap items-center gap-3 !p-4">
                <span className="w-14 shrink-0 text-xs font-black text-primary">{record.type}</span>
                <div className="min-w-0 flex-1 basis-48">
                  <p className="break-words text-sm font-bold text-white">{record.name}</p>
                  <p className="break-all text-xs text-white/60">{record.content}</p>
                  <p className="mt-1 text-[11px] text-white/45">
                    TTL {ttlLabel(record.ttl)}
                    {record.priority !== null ? ` • Priority ${record.priority}` : ""}
                  </p>
                </div>
                {record.locked ? (
                  <span className="inline-flex items-center gap-1 text-xs text-white/45">
                    <Lock className="h-3.5 w-3.5" /> Managed for you
                  </span>
                ) : (
                  <div className="flex gap-2">
                    <button
                      type="button"
                      className="btn-outline justify-center !px-3 !text-[11px]"
                      aria-label={`Edit ${record.type} record ${record.name}`}
                      disabled={busy}
                      onClick={() => {
                        setEditingId(record.id);
                        setForm({ type: record.type, name: record.name, content: record.content, ttl: String(record.ttl), priority: String(record.priority ?? 10) });
                      }}
                    >
                      <Pencil className="h-3.5 w-3.5" />
                    </button>
                    <button
                      type="button"
                      className="btn-outline justify-center !px-3 !text-[11px]"
                      aria-label={`Delete ${record.type} record ${record.name}`}
                      disabled={busy}
                      onClick={() => deleteRecord(record)}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </button>
                  </div>
                )}
              </li>
            ))}
          </ul>
        </>
      )}
    </section>
  );
}

function NameserversTab({
  base,
  token,
  hasZone,
  busy,
  run,
  navigate,
}: {
  base: string;
  token: string;
  hasZone: boolean;
  busy: boolean;
  run: (action: () => Promise<unknown>, success: string) => Promise<boolean>;
  navigate: (path: string) => void;
}) {
  const [info, setInfo] = useState<NameserverPayload | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [mode, setMode] = useState("naitalk");
  const [hosts, setHosts] = useState("");

  const load = useCallback(async () => {
    try {
      const response = await laravelApi<NameserverPayload>(`${base}/nameservers`, token);
      setInfo(response);
      setError(null);
      if (response.current.mode === "cloudflare" || response.current.mode === "custom") {
        setMode(response.current.mode);
        setHosts(response.current.hosts.join("\n"));
      }
    } catch (problem) {
      setError(problem instanceof Error ? problem.message : "Could not load the nameservers.");
    }
  }, [base, token]);

  useEffect(() => {
    void load();
  }, [load]);

  if (error) {
    return (
      <p className="portal-card mt-5 text-sm text-white/60" role="alert">
        {error}
      </p>
    );
  }

  if (!info) {
    return (
      <div className="mt-8 flex justify-center text-white/50">
        <Loader2 className="h-6 w-6 animate-spin" aria-label="Loading nameservers" />
      </div>
    );
  }

  const needsZone = mode === "naitalk" && !hasZone;

  const save = async () => {
    const warning =
      mode === "naitalk"
        ? "Switch this domain to NAI TALK's nameservers? Your website and email will use the records on the DNS Records tab, so check they are complete first."
        : "Switch this domain to these nameservers? The records on the DNS Records tab will stop being used, so set your records up at the new provider first.";
    if (!window.confirm(warning)) return;

    const changed = await run(
      () => laravelApi(`${base}/nameservers`, token, { method: "PUT", body: JSON.stringify({ mode, hosts: mode === "naitalk" ? [] : hosts.split(/[\s,]+/).filter(Boolean) }) }),
      "Nameservers updated. It can take up to 48 hours to reach everyone.",
    );
    if (changed) await load();
  };

  return (
    <div className="portal-card mt-5">
      <h3 className="text-lg font-black text-white">Nameservers</h3>
      <p className="mt-2 text-sm text-white/60">
        Now: <strong className="break-words text-white">{info.current.hosts.length > 0 ? info.current.hosts.join(", ") : "not known"}</strong>
      </p>

      {!info.can_change ? (
        <>
          <p className="mt-3 text-sm text-white/60">{info.reason}</p>
          <button type="button" className="btn-outline mt-4 justify-center !text-[11px]" onClick={() => navigate("/client/support/new")}>
            Raise a ticket
          </button>
        </>
      ) : (
        <form
          onSubmit={(event) => {
            event.preventDefault();
            void save();
          }}
        >
          <fieldset className="mt-4 grid gap-3">
            <legend className="sr-only">Choose nameservers</legend>
            {[
              { id: "naitalk", label: "NAI TALK", detail: info.naitalk_nameservers.join(" and ") || "Not available yet" },
              { id: "cloudflare", label: "My own Cloudflare account", detail: "Enter the two names Cloudflare gave you" },
              { id: "custom", label: "Another provider", detail: "Enter 2 to 12 nameservers" },
            ].map((option) => (
              <label key={option.id} className={`client-service-row cursor-pointer ${mode === option.id ? "border-primary/50" : ""}`}>
                <input type="radio" name="nameserver-mode" className="h-4 w-4" checked={mode === option.id} onChange={() => setMode(option.id)} />
                <div className="min-w-0 flex-1">
                  <p>{option.label}</p>
                  <small className="break-words text-white/50">{option.detail}</small>
                </div>
              </label>
            ))}
          </fieldset>

          {mode !== "naitalk" && (
            <label className="admin-field mt-4">
              <span>Nameservers, one per line</span>
              <textarea required rows={3} value={hosts} onChange={(event) => setHosts(event.target.value)} />
            </label>
          )}

          {needsZone && <p className="mt-4 text-sm text-yellow-200">Turn on DNS on the DNS Records tab first, so your records are ready before the domain switches.</p>}

          <button type="submit" className="btn-primary mt-5 justify-center" disabled={busy || needsZone}>
            {busy ? "Saving..." : "Change nameservers"}
          </button>
        </form>
      )}
    </div>
  );
}
