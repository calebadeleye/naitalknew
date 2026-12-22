import React, { useMemo } from "react";
import { ArrowRight, CheckCircle2, CreditCard, DatabaseBackup, Eye, Headphones, LifeBuoy, LockKeyhole, RefreshCw, Rocket, Server, Users } from "lucide-react";
import { PublicPage, PublicBreadcrumbs, FaqAccordionGroup } from "../shared/marketingWidgets";
import { useJsonLd } from "../seo/useJsonLd";
import { trackCtaClick } from "../lib/analytics";
import { startServiceOrder } from "../routing/pendingOrder";
import { formatKobo, useServiceOffering } from "../client/ServiceOrderPage";

/*
 * Public page for Odoo hosting and support: one fixed price (the live service
 * offering), ordered and paid online. Ordering signs in / up first, then the
 * client pays the invoice and the setup follows within 24 hours.
 */

const SLUG = "odoo-hosting";
const FALLBACK_PRICE_KOBO = 12000000;
const MONTHS = 3;

const INCLUDED: Array<[typeof Server, string, string]> = [
  [Server, "Its own cloud server", "Your Odoo runs on a server sized for your team, not squeezed into shared website hosting."],
  [LockKeyhole, "Your own secure address", "Odoo opens on your web address, such as erp.yourbusiness.com, with the HTTPS padlock."],
  [DatabaseBackup, "Daily backups", "Your database and files are backed up every day, so a mistake or a failure doesn't cost you your records."],
  [RefreshCw, "Updates and security fixes", "We keep the server, the database and Odoo itself up to date."],
  [Eye, "Watched for problems", "We monitor your server, so a problem is noticed and dealt with, not found by your staff on Monday morning."],
  [LifeBuoy, "Support when you're stuck", "Ask us when something doesn't work or your team needs help. You reach a person, not a ticket maze."],
];

const STEPS: Array<[typeof CreditCard, string, string]> = [
  [CreditCard, "Order and pay", "Pay online by card, bank transfer or wallet. No quote, no waiting for a reply."],
  [Rocket, "We set it up within 24 hours", "We install Odoo on its own server, put it on your own address, secure it and switch on the daily backups."],
  [Users, "Your team starts using it", "We email you and message you in a support ticket as soon as it's ready."],
  [RefreshCw, "We keep it running", "Backups, updates, monitoring and support for your whole term."],
];

const FAQS = [
  { question: "What is Odoo?", answer: "Odoo is a business system (an ERP) that brings your sales, invoices, stock, accounts, customers and staff into one program, instead of spreadsheets and paper." },
  { question: "How much does Odoo hosting cost?", answer: "₦40,000 a month, with a minimum of three months paid upfront (₦120,000). There is no setup fee. VAT is added where it applies." },
  { question: "How fast is it set up?", answer: "Within 24 hours of your payment. We email you and message you in a support ticket as soon as your Odoo is ready." },
  { question: "How do I pay?", answer: "Order online and pay the invoice by card, bank transfer or your NAI TALK wallet." },
  { question: "What happens after the three months?", answer: "We contact you before your three months are up to renew. You can also leave at any time and ask us for a full copy of your data." },
  { question: "Is Odoo free?", answer: "The Community edition of Odoo is free software. Odoo's Enterprise edition is paid and licensed per user by Odoo. Either way, your Odoo needs a server to run on and someone to look after it, which is what we provide." },
  { question: "Can you host my existing Odoo?", answer: "Yes. If you already use Odoo somewhere else, tell us where it is in the notes when you order, and we'll move your database and files to your new server." },
  { question: "Will my data be backed up?", answer: "Yes. Your database and files are backed up daily, and you can ask us for a full copy of your data at any time." },
  { question: "Do I need to be technical?", answer: "No. We handle the server, security and updates. Your team just opens Odoo in a web browser." },
  { question: "Is Odoo right for my business?", answer: "Maybe, maybe not. If a simpler tool would serve you better, we'll tell you." },
];

export function OdooHostingPage() {
  const { offering } = useServiceOffering(SLUG);
  const priceKobo = offering?.price_kobo ?? FALLBACK_PRICE_KOBO;
  const price = formatKobo(priceKobo);
  const perMonth = formatKobo(Math.round(priceKobo / MONTHS));

  const order = (section: string) => {
    trackCtaClick({ button_text: "Order Odoo hosting", page_section: section, destination_url: `/client/order/service?offering=${SLUG}` });
    startServiceOrder(SLUG);
  };

  const jsonLd = useMemo(
    () => ({
      "@context": "https://schema.org",
      "@type": "Service",
      name: "Odoo Hosting and Support",
      serviceType: "Managed Odoo hosting",
      description: "Odoo set up on its own cloud server with your own secure address, daily backups, updates, monitoring and support, set up within 24 hours of payment.",
      provider: { "@type": "Organization", name: "NAI TALK" },
      areaServed: "NG",
      url: "https://www.naitalk.com/odoo-hosting",
      offers: { "@type": "Offer", price: String(priceKobo / 100), priceCurrency: "NGN", availability: "https://schema.org/InStock", url: "https://www.naitalk.com/odoo-hosting" },
    }),
    [priceKobo],
  );
  const faqJsonLd = useMemo(
    () => ({ "@context": "https://schema.org", "@type": "FAQPage", mainEntity: FAQS.map((f) => ({ "@type": "Question", name: f.question, acceptedAnswer: { "@type": "Answer", text: f.answer } })) }),
    [],
  );
  useJsonLd("jsonld-odoo-service", jsonLd);
  useJsonLd("jsonld-odoo-faq", faqJsonLd);

  return (
    <PublicPage>
      <PublicBreadcrumbs items={[{ label: "Services", href: "/web-hosting" }, { label: "Odoo Hosting" }]} dark />

      <section className="relative overflow-hidden" style={{ background: "radial-gradient(circle at 80% 20%, rgba(155,234,22,0.16), transparent 45%)" }}>
        <div className="mx-auto grid max-w-7xl gap-12 px-4 pb-20 pt-10 sm:px-6 lg:grid-cols-[1.1fr_0.9fr] lg:items-center lg:px-8">
          <div>
            <span className="eyebrow">Odoo Hosting &amp; Support</span>
            <h1 className="mt-5 text-4xl font-black leading-[1.08] text-white sm:text-5xl">Run your business on Odoo. We keep it running.</h1>
            <p className="mt-5 max-w-xl text-lg leading-8 text-white/65">
              Odoo puts your sales, invoices, stock and accounts in one place. We host it on its own cloud server, back it up every day, keep it updated and help your team when they need it, for <strong className="text-white">{perMonth} a month</strong>. <strong className="text-white">Order online and it's set up within 24 hours.</strong>
            </p>
            <div className="mt-8 flex flex-col gap-3 sm:flex-row">
              <button type="button" className="btn-primary justify-center" onClick={() => order("odoo_hero")}>
                Order now — {price} <ArrowRight className="h-4 w-4" />
              </button>
              <a href="/blog/best-hosting-for-odoo-in-nigeria-what-to-look-for" className="btn-outline justify-center">Read the hosting guide</a>
            </div>
          </div>

          <div className="rounded-3xl border border-primary/25 bg-white/[0.035] p-7 shadow-[0_30px_80px_rgba(0,0,0,0.35)]">
            <div className="flex items-center gap-2 rounded-xl border border-white/10 bg-black/30 px-3 py-2 font-mono text-sm text-white/80">
              <LockKeyhole className="h-4 w-4 text-primary" /> https://<span className="text-white">erp.yourbusiness.com</span>
            </div>
            <p className="mt-6 text-sm font-bold uppercase tracking-wide text-white/50">Odoo Managed Hosting</p>
            <p className="mt-1 flex items-baseline gap-2">
              <span className="text-5xl font-black text-primary">{perMonth}</span>
              <span className="text-sm text-white/55">/ month</span>
            </p>
            <p className="mt-1 text-sm text-white/60">Minimum {MONTHS} months, paid upfront: <strong className="text-white">{price}</strong> · no setup fee</p>
            <ul className="mt-5 grid gap-2.5">
              {(offering?.benefits ?? ["Odoo installed on its own cloud server", "Your own secure web address (HTTPS)", "Daily backups of your data", "Updates, security fixes and monitoring", "Support from a real person", "Three months minimum, setup fee waived", "Set up within 24 hours of payment"]).map((item) => (
                <li key={item} className="flex gap-2.5 text-sm leading-6 text-white/75">
                  <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-primary" /> {item}
                </li>
              ))}
            </ul>
            <button type="button" className="btn-primary mt-7 w-full justify-center" onClick={() => order("odoo_price_card")}>
              Order now <ArrowRight className="h-4 w-4" />
            </button>
            <p className="mt-3 text-center text-xs text-white/45">Pay by card, bank transfer or wallet. VAT added where it applies.</p>
          </div>
        </div>
      </section>

      <section id="included" className="pub-section-tint-dark scroll-mt-24 border-y border-white/8">
        <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
          <div className="mx-auto max-w-2xl text-center">
            <span className="eyebrow">What's included</span>
            <h2 className="mt-4 text-3xl font-black text-white">Everything your Odoo needs to stay up</h2>
          </div>
          <div className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {INCLUDED.map(([Icon, title, text]) => (
              <div key={title} className="pub-card-dark">
                <div className="flex h-11 w-11 items-center justify-center rounded-lg border border-primary/30 bg-primary/10 text-primary"><Icon className="h-5 w-5" /></div>
                <h3 className="mt-4 text-base font-black text-white">{title}</h3>
                <p className="mt-2 text-sm leading-6 text-white/62">{text}</p>
              </div>
            ))}
          </div>
        </div>
      </section>

      <section className="pub-section-dark">
        <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
          <div className="mx-auto max-w-2xl text-center">
            <span className="eyebrow">How it works</span>
            <h2 className="mt-4 text-3xl font-black text-white">From first message to your team using Odoo</h2>
          </div>
          <ol className="mt-10 grid gap-4 md:grid-cols-2 lg:grid-cols-4">
            {STEPS.map(([Icon, title, text], index) => (
              <li key={title} className="pub-card-dark">
                <span className="flex items-center gap-3">
                  <span className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-base font-black text-[#031006]">{index + 1}</span>
                  <Icon className="h-5 w-5 text-primary" />
                </span>
                <h3 className="mt-4 text-lg font-black text-white">{title}</h3>
                <p className="mt-2 text-sm leading-6 text-white/62">{text}</p>
              </li>
            ))}
          </ol>
          <p className="mx-auto mt-8 max-w-2xl text-center text-sm leading-7 text-white/60">
            <Headphones className="mr-1 inline h-4 w-4 text-primary" /> Already using Odoo somewhere else? Say so in the notes when you order and we'll move it for you.
          </p>
        </div>
      </section>

      <section className="pub-section-tint-dark border-y border-white/8">
        <div className="mx-auto max-w-3xl px-4 py-16 sm:px-6 lg:px-8">
          <div className="text-center">
            <span className="eyebrow">FAQ</span>
            <h2 className="mt-4 text-3xl font-black text-white">Odoo hosting questions, answered</h2>
          </div>
          <div className="mt-8">
            <FaqAccordionGroup dark items={FAQS} />
          </div>
        </div>
      </section>

      <section className="pub-section-dark">
        <div className="mx-auto flex max-w-5xl flex-col items-center gap-5 px-4 py-16 text-center sm:px-6 lg:px-8">
          <h2 className="text-3xl font-black text-white sm:text-4xl">Get Odoo running by tomorrow</h2>
          <p className="max-w-2xl text-base leading-7 text-white/62">{price} for the first three months ({perMonth} a month), no setup fee. Order now and it's set up within 24 hours.</p>
          <button type="button" className="btn-primary justify-center" onClick={() => order("odoo_footer_cta")}>
            Order Odoo hosting <ArrowRight className="h-4 w-4" />
          </button>
        </div>
      </section>
    </PublicPage>
  );
}
