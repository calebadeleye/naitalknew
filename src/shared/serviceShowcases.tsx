import React from "react";
import type { LucideIcon } from "lucide-react";
import {
  ArrowRight,
  BarChart3,
  Boxes,
  CheckCircle2,
  Database,
  DatabaseBackup,
  FileText,
  Globe2,
  Headphones,
  LockKeyhole,
  Mic,
  Palette,
  PhoneCall,
  Receipt,
  RefreshCw,
  Rocket,
  Search,
  ShieldCheck,
  Store,
  Users,
  Wallet,
} from "lucide-react";
import { trackCtaClick } from "../lib/analytics";

/*
 * Homepage showcases: one full-width section per service, in the same shape
 * as the Green Mail section (eyebrow, heading, short pitch, four highlights,
 * buttons, and a visual on the other side), each with its own colour and
 * background so visitors can tell the services apart as they scroll. A chip
 * row at the top jumps straight to any of them.
 *
 * Only facts from our own service pages go in here. The visuals are
 * illustrations, so none shows real customers, rankings or availability.
 */

type Theme = { accent: string; accentText: string; background: string; pattern?: string };
type Highlight = [LucideIcon, string];
type Showcase = {
  id: string;
  chip: string;
  eyebrow: string;
  title: string;
  text: string;
  highlights: Highlight[];
  cta: { label: string; href: string };
  secondary?: { label: string; href: string };
  theme: Theme;
  flip?: boolean;
  visual: React.ReactNode;
};

function Panel({ theme, children, className = "" }: { theme: Theme; children: React.ReactNode; className?: string }) {
  return (
    <div
      className={`rounded-3xl border p-5 shadow-[0_30px_80px_rgba(0,0,0,0.35)] backdrop-blur ${className}`}
      style={{ borderColor: `${theme.accent}40`, background: "rgba(6,10,14,0.62)" }}
    >
      {children}
    </div>
  );
}

function BrowserBar({ url, theme }: { url: string; theme: Theme }) {
  return (
    <div className="flex items-center gap-2 rounded-xl border border-white/10 bg-black/30 px-3 py-2 font-mono text-xs text-white/75">
      <LockKeyhole className="h-3.5 w-3.5 shrink-0" style={{ color: theme.accent }} />
      <span className="truncate">{url}</span>
    </div>
  );
}

const DOMAINS: Theme = {
  accent: "#38bdf8",
  accentText: "#04121c",
  background:
    "radial-gradient(circle at 12% 20%, rgba(56,189,248,0.22), transparent 42%), radial-gradient(circle at 90% 85%, rgba(14,116,144,0.28), transparent 45%), linear-gradient(180deg, #05121c 0%, #071a29 100%)",
  pattern: "radial-gradient(rgba(125,211,252,0.16) 1px, transparent 1px)",
};
const DESIGN: Theme = {
  accent: "#e879f9",
  accentText: "#1c0720",
  background:
    "radial-gradient(circle at 85% 10%, rgba(232,121,249,0.24), transparent 40%), radial-gradient(circle at 5% 90%, rgba(99,102,241,0.26), transparent 45%), linear-gradient(135deg, #12071c 0%, #1a0b2e 55%, #0d0a24 100%)",
  pattern: "repeating-linear-gradient(135deg, rgba(232,121,249,0.07) 0 2px, transparent 2px 22px)",
};
const VOICE: Theme = {
  accent: "#a78bfa",
  accentText: "#120a26",
  background:
    "radial-gradient(circle at 80% 50%, rgba(167,139,250,0.22), transparent 48%), linear-gradient(180deg, #0a0820 0%, #0f0b2c 100%)",
  pattern:
    "repeating-radial-gradient(circle at 80% 50%, rgba(167,139,250,0.14) 0 1px, transparent 1px 46px)",
};
const NAIPAY: Theme = {
  accent: "#fbbf24",
  accentText: "#1f1500",
  background:
    "radial-gradient(circle at 10% 15%, rgba(251,191,36,0.2), transparent 40%), radial-gradient(circle at 92% 90%, rgba(217,119,6,0.22), transparent 45%), linear-gradient(180deg, #140e03 0%, #1c1405 100%)",
  pattern: "repeating-linear-gradient(45deg, rgba(251,191,36,0.06) 0 1px, transparent 1px 18px)",
};
const ODOO: Theme = {
  accent: "#f472b6",
  accentText: "#220614",
  background:
    "radial-gradient(circle at 88% 12%, rgba(244,114,182,0.2), transparent 40%), radial-gradient(circle at 8% 88%, rgba(147,51,234,0.24), transparent 45%), linear-gradient(180deg, #14081a 0%, #1b0a22 100%)",
  pattern:
    "linear-gradient(rgba(244,114,182,0.07) 1px, transparent 1px), linear-gradient(90deg, rgba(244,114,182,0.07) 1px, transparent 1px)",
};
const SEO: Theme = {
  accent: "#2dd4bf",
  accentText: "#03171a",
  background:
    "radial-gradient(circle at 15% 85%, rgba(45,212,191,0.2), transparent 42%), radial-gradient(circle at 90% 10%, rgba(8,145,178,0.22), transparent 42%), linear-gradient(180deg, #04161a 0%, #061f24 100%)",
  pattern: "linear-gradient(0deg, rgba(45,212,191,0.07) 1px, transparent 1px)",
};

const SHOWCASES: Showcase[] = [
  {
    id: "domains-showcase",
    chip: "Domains",
    eyebrow: "Your name online",
    title: "A domain that is yours, and email to match.",
    text: "Register your business name, move a domain you already own to us, or renew one before it lapses. Search any name and extension in seconds.",
    highlights: [
      [Search, "Search names and extensions in seconds"],
      [Globe2, "Register .com, .ng, .com.ng and more"],
      [RefreshCw, "Renew in a few clicks so it never expires"],
      [ShieldCheck, "Transfer a domain you already own to NAI TALK"],
    ],
    cta: { label: "Search a domain", href: "/domains" },
    secondary: { label: "See domain prices", href: "/domain-pricing" },
    theme: DOMAINS,
    visual: (
      <Panel theme={DOMAINS}>
        <p className="text-[10px] font-black uppercase tracking-wider text-white/45">Example search</p>
        <div className="mt-3 flex items-center gap-3 rounded-2xl border border-white/10 bg-black/35 px-4 py-3">
          <Search className="h-5 w-5 shrink-0" style={{ color: DOMAINS.accent }} />
          <span className="truncate text-lg font-bold text-white">yourbusiness</span>
        </div>
        <div className="mt-4 flex flex-wrap gap-2">
          {[".com", ".ng", ".com.ng", ".org.ng"].map((ext) => (
            <span key={ext} className="rounded-full border px-4 py-1.5 text-sm font-black text-white" style={{ borderColor: `${DOMAINS.accent}66`, background: `${DOMAINS.accent}1f` }}>
              {ext}
            </span>
          ))}
        </div>
        <div className="mt-5 grid grid-cols-3 gap-3 text-center">
          {["Register", "Transfer", "Renew"].map((item) => (
            <div key={item} className="rounded-2xl border border-white/10 bg-white/[0.04] px-2 py-3 text-xs font-black uppercase tracking-wide text-white/80">{item}</div>
          ))}
        </div>
      </Panel>
    ),
  },
  {
    id: "websites-showcase",
    chip: "Websites",
    eyebrow: "Website design",
    title: "A website that makes customers trust you.",
    text: "Website, hosting, SSL and business email in one price, from ₦160,000 for the first year, then ₦40,000 a year. Made for businesses, shops, schools, churches and NGOs.",
    highlights: [
      [Palette, "Ready in about a week, built around your brand"],
      [Store, "Plans for shops, businesses, schools, churches and NGOs"],
      [ShieldCheck, "Care Plans keep it online, secure and backed up"],
      [Search, "Built to be found on Google"],
    ],
    cta: { label: "See website packages", href: "/website-packages" },
    secondary: { label: "Need a custom website?", href: "/get-a-website" },
    theme: DESIGN,
    flip: true,
    visual: (
      <Panel theme={DESIGN}>
        <BrowserBar url="https://yourbusiness.com" theme={DESIGN} />
        <div className="mt-4 overflow-hidden rounded-2xl border border-white/10">
          <div className="h-24" style={{ background: "linear-gradient(120deg, #e879f9, #6366f1)" }} />
          <div className="grid grid-cols-3 gap-2 bg-black/30 p-3">
            {[0, 1, 2].map((n) => (
              <div key={n} className="rounded-xl border border-white/10 bg-white/[0.05] p-3">
                <div className="h-2 w-3/4 rounded-full bg-white/40" />
                <div className="mt-2 h-2 w-1/2 rounded-full bg-white/20" />
                <div className="mt-3 h-6 rounded-lg" style={{ background: `${DESIGN.accent}33` }} />
              </div>
            ))}
          </div>
        </div>
        <div className="mt-4 flex flex-wrap gap-2">
          {["Business", "E-commerce", "School", "Church", "NGO"].map((kind) => (
            <span key={kind} className="rounded-full border border-white/12 bg-white/[0.05] px-3 py-1 text-xs font-bold text-white/80">{kind}</span>
          ))}
        </div>
      </Panel>
    ),
  },
  {
    id: "voice-showcase",
    chip: "Voice",
    eyebrow: "NAI TALK Voice",
    title: "A business phone line your whole team answers.",
    text: "Get a Nigerian number, such as a 0201 Lagos line, that your team answers in a web browser. No desk phones, no missed calls.",
    highlights: [
      [Headphones, "Several people answer at once, in the browser"],
      [PhoneCall, "Callers hold when everyone is busy"],
      [Mic, "Calls can be recorded, with a log of every call"],
      [Wallet, "Prepaid per minute, with an API for developers"],
    ],
    cta: { label: "Request a number", href: "https://voice.naitalk.com" },
    secondary: { label: "How it works", href: "/blog/introducing-nai-talk-voice-business-phone-line-in-your-browser" },
    theme: VOICE,
    visual: (
      <Panel theme={VOICE}>
        <div className="flex items-center justify-between">
          <p className="text-[10px] font-black uppercase tracking-wider text-white/45">Business line</p>
          <span className="rounded-full px-3 py-1 text-[10px] font-black uppercase" style={{ background: `${VOICE.accent}26`, color: VOICE.accent }}>0201 Lagos</span>
        </div>
        <ul className="mt-4 grid gap-3">
          {[
            [PhoneCall, "Incoming call", "Answered in the browser"],
            [Users, "Another caller", "On hold until someone is free"],
            [Mic, "Finished call", "Recording and log saved"],
          ].map(([Icon, title, sub]) => {
            const I = Icon as LucideIcon;
            return (
              <li key={title as string} className="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/[0.04] px-4 py-3">
                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full" style={{ background: `${VOICE.accent}26`, color: VOICE.accent }}><I className="h-5 w-5" /></span>
                <span className="min-w-0">
                  <span className="block text-sm font-black text-white">{title as string}</span>
                  <span className="block text-xs text-white/55">{sub as string}</span>
                </span>
              </li>
            );
          })}
        </ul>
      </Panel>
    ),
  },
  {
    id: "naipay-showcase",
    chip: "NaiPay",
    eyebrow: "NaiPay Escrow",
    title: "Pay safely. Get paid safely.",
    text: "NaiPay holds the buyer's money until the buyer confirms delivery, so nobody has to trust a stranger first. One 2% fee, never more than ₦2,000, shared by buyer and seller.",
    highlights: [
      [ShieldCheck, "Money is held until delivery is confirmed"],
      [Receipt, "One 2% fee, at most ₦2,000, shared by buyer and seller"],
      [Users, "Made for online buyers and sellers"],
      [CheckCircle2, "Milestone deals for bigger jobs"],
    ],
    cta: { label: "Open NaiPay", href: "https://naipay.naitalk.com" },
    secondary: { label: "How NaiPay works", href: "/blog/introducing-naipay-escrow-safe-payments-for-nigerian-buyers-and-sellers" },
    theme: NAIPAY,
    flip: true,
    visual: (
      <Panel theme={NAIPAY}>
        <p className="text-[10px] font-black uppercase tracking-wider text-white/45">How a deal flows</p>
        <ol className="mt-4 grid gap-3">
          {["Buyer pays into NaiPay", "NaiPay holds the money", "Seller delivers the item", "Buyer confirms, seller is paid"].map((step, index) => (
            <li key={step} className="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/[0.04] px-4 py-3">
              <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-black" style={{ background: NAIPAY.accent, color: NAIPAY.accentText }}>{index + 1}</span>
              <span className="text-sm font-bold text-white">{step}</span>
            </li>
          ))}
        </ol>
      </Panel>
    ),
  },
  {
    id: "odoo-showcase",
    chip: "Odoo",
    eyebrow: "Odoo hosting & support",
    title: "Run your whole business on Odoo. We keep it running.",
    text: "Sales, invoices, stock and accounts in one place, on its own cloud server with your own secure address. ₦40,000 a month, three months minimum, no setup fee.",
    highlights: [
      [Database, "Odoo on its own cloud server"],
      [DatabaseBackup, "Daily backups of your data"],
      [RefreshCw, "Updates, security fixes and monitoring"],
      [Rocket, "Order online and it is set up within 24 hours"],
    ],
    cta: { label: "Order Odoo hosting", href: "/odoo-hosting" },
    secondary: { label: "See what is included", href: "/odoo-hosting#included" },
    theme: ODOO,
    visual: (
      <Panel theme={ODOO}>
        <BrowserBar url="https://erp.yourbusiness.com" theme={ODOO} />
        <div className="mt-4 grid grid-cols-3 gap-3">
          {[
            [Store, "Sales"],
            [FileText, "Invoicing"],
            [Boxes, "Inventory"],
            [BarChart3, "Accounting"],
            [Users, "CRM"],
            [Receipt, "Purchasing"],
          ].map(([Icon, label]) => {
            const I = Icon as LucideIcon;
            return (
              <div key={label as string} className="flex flex-col items-center gap-2 rounded-2xl border border-white/10 bg-white/[0.04] px-2 py-4 text-center">
                <I className="h-6 w-6" style={{ color: ODOO.accent }} />
                <span className="text-xs font-black text-white/85">{label as string}</span>
              </div>
            );
          })}
        </div>
        <p className="mt-4 flex items-center gap-2 text-xs font-bold text-white/65"><DatabaseBackup className="h-4 w-4" style={{ color: ODOO.accent }} /> Backed up every day</p>
      </Panel>
    ),
  },
  {
    id: "seo-showcase",
    chip: "SEO",
    eyebrow: "SEO services",
    title: "Be the business customers find on Google.",
    text: "We fix the technical problems, improve your pages and content, and report honestly on the results. We never promise first-page rankings, because Google decides those.",
    highlights: [
      [Search, "Technical SEO: fix what stops Google ranking your site"],
      [FileText, "On-page SEO aimed at what customers type into Google"],
      [Store, "Local SEO and a well-set-up Google Business Profile"],
      [BarChart3, "Honest reporting on clicks, rankings and enquiries"],
    ],
    cta: { label: "Request an SEO quote", href: "/contact?service=SEO%20Services" },
    secondary: { label: "See SEO services", href: "/seo-services" },
    theme: SEO,
    flip: true,
    visual: (
      <Panel theme={SEO}>
        <p className="text-[10px] font-black uppercase tracking-wider text-white/45">Illustration</p>
        <div className="mt-3 flex items-center gap-3 rounded-full border border-white/10 bg-black/35 px-4 py-3">
          <Search className="h-4 w-4 shrink-0" style={{ color: SEO.accent }} />
          <span className="truncate text-sm font-bold text-white/85">your service near me</span>
        </div>
        <div className="mt-4 rounded-2xl border bg-white/[0.04] p-4" style={{ borderColor: `${SEO.accent}55` }}>
          <p className="text-xs font-bold" style={{ color: SEO.accent }}>yourbusiness.com</p>
          <p className="mt-1 text-sm font-black text-white">Your business: the service customers are looking for</p>
          <div className="mt-2 h-2 w-4/5 rounded-full bg-white/20" />
          <div className="mt-1.5 h-2 w-3/5 rounded-full bg-white/12" />
        </div>
        <svg viewBox="0 0 240 70" className="mt-5 h-16 w-full" aria-hidden="true">
          <polyline points="0,60 40,52 80,54 120,36 160,30 200,14 240,6" fill="none" stroke={SEO.accent} strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
      </Panel>
    ),
  },
];

const ShowcaseSection: React.FC<{ item: Showcase }> = ({ item }) => {
  const { theme } = item;
  return (
    <section id={item.id} className="relative scroll-mt-24 overflow-hidden border-y border-white/8 py-20" style={{ background: theme.background }}>
      {theme.pattern && <div aria-hidden="true" className="pointer-events-none absolute inset-0 opacity-70 [mask-image:linear-gradient(180deg,transparent,#000_20%,#000_80%,transparent)]" style={{ backgroundImage: theme.pattern, backgroundSize: theme.pattern.includes("radial-gradient(rgba") ? "22px 22px" : theme.pattern.includes("linear-gradient(rgba") ? "34px 34px" : undefined }} />}
      <div className="relative mx-auto grid max-w-7xl gap-12 px-4 sm:px-6 lg:grid-cols-[1.05fr_0.95fr] lg:items-center lg:px-8">
        <div className={`min-w-0 ${item.flip ? "lg:order-2" : ""}`}>
          <span className="inline-flex rounded-full border px-4 py-2 text-[10px] font-black uppercase" style={{ borderColor: `${theme.accent}59`, background: `${theme.accent}1a`, color: theme.accent }}>{item.eyebrow}</span>
          <h2 className="mt-5 text-3xl font-black leading-tight text-white sm:text-4xl">{item.title}</h2>
          <p className="mt-4 max-w-xl text-base leading-7 text-white/65">{item.text}</p>
          <ul className="mt-6 grid gap-3 sm:grid-cols-2">
            {item.highlights.map(([Icon, text]) => (
              <li key={text} className="flex gap-3 text-sm leading-6 text-white/78">
                <Icon className="mt-0.5 h-5 w-5 shrink-0" style={{ color: theme.accent }} /> {text}
              </li>
            ))}
          </ul>
          <div className="mt-8 flex flex-col gap-3 sm:flex-row">
            <a
              href={item.cta.href}
              className="inline-flex min-h-12 items-center justify-center gap-3 rounded-full px-7 py-3 text-xs font-black uppercase transition hover:brightness-110 active:scale-[0.98]"
              style={{ background: theme.accent, color: theme.accentText, boxShadow: `0 10px 34px ${theme.accent}47` }}
              onClick={() => trackCtaClick({ button_text: item.cta.label, page_section: `home_${item.id}`, destination_url: item.cta.href })}
            >
              {item.cta.label} <ArrowRight className="h-4 w-4" />
            </a>
            {item.secondary && (
              <a href={item.secondary.href} className="btn-outline justify-center" onClick={() => trackCtaClick({ button_text: item.secondary!.label, page_section: `home_${item.id}`, destination_url: item.secondary!.href })}>
                {item.secondary.label}
              </a>
            )}
          </div>
        </div>
        <div className={`min-w-0 ${item.flip ? "lg:order-1" : ""}`}>{item.visual}</div>
      </div>
    </section>
  );
};

/** A row of chips that jump to each service section below it. */
function ServiceJumpBar() {
  const chips: Array<[string, string]> = [["Green Mail", "#green-mail"], ...SHOWCASES.map((s): [string, string] => [s.chip, `#${s.id}`])];
  return (
    <div className="border-b border-white/8 bg-[#05080b] py-6">
      <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <p className="text-center text-xs font-black uppercase tracking-wider text-white/45">Everything your business needs, in one place</p>
        <nav aria-label="Jump to a service" className="mt-4 flex flex-wrap justify-center gap-2">
          {chips.map(([label, href]) => (
            <a key={href} href={href} className="rounded-full border border-white/12 bg-white/[0.04] px-4 py-2 text-xs font-black uppercase tracking-wide text-white/80 transition hover:border-primary/50 hover:text-primary">
              {label}
            </a>
          ))}
        </nav>
      </div>
    </div>
  );
}

/** The service showcases that follow the Green Mail section on the homepage. */
export function ServiceShowcases() {
  return (
    <>
      <ServiceJumpBar />
      {SHOWCASES.map((item) => (
        <ShowcaseSection key={item.id} item={item} />
      ))}
    </>
  );
}
