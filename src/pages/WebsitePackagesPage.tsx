import React, { useMemo } from "react";
import { ArrowRight, Briefcase, CheckCircle2, CreditCard, Church, GraduationCap, Globe, Hammer, Mail, ShieldCheck, ShoppingBag, Sparkles } from "lucide-react";
import { PublicPage, PublicBreadcrumbs, FaqAccordionGroup } from "../shared/marketingWidgets";
import { useJsonLd } from "../seo/useJsonLd";
import { trackCtaClick } from "../lib/analytics";
import { startServiceOrder } from "../routing/pendingOrder";
import { formatKobo, useServiceOffering } from "../client/ServiceOrderPage";

/*
 * Public page for the four fixed-price SME website packages. Each one is a live
 * service offering (website-package-*) ordered and paid online: the build,
 * hosting, SSL and business email in one first-year price, then ₦40,000 a year.
 */

type PackageDef = {
  slug: string;
  icon: typeof ShoppingBag;
  name: string;
  audience: string;
  fallbackKobo: number;
  features: string[];
  popular?: boolean;
};

const PACKAGES: PackageDef[] = [
  {
    slug: "website-package-ecommerce",
    icon: ShoppingBag,
    name: "E-commerce Plan",
    audience: "For shops and vendors who sell online.",
    fallbackKobo: 20000000,
    features: [
      "An online store with your products, prices and photos",
      "A cart and online payments, with NaiPay available for buyers who want their money held until delivery",
      "Order buttons that send customers straight to your WhatsApp",
    ],
  },
  {
    slug: "website-package-business",
    icon: Briefcase,
    name: "Business Website Plan",
    audience: "For service businesses like spas, clinics, salons, consultants and trades.",
    fallbackKobo: 16000000,
    popular: true,
    features: [
      "A professional website with your services, prices and contact details",
      "WhatsApp and call buttons on every page, so enquiries reach you directly",
      "A booking or enquiry form",
    ],
  },
  {
    slug: "website-package-school",
    icon: GraduationCap,
    name: "School Plan",
    audience: "For schools, creches and training centres.",
    fallbackKobo: 16000000,
    features: [
      "A school website with your programs, fees information and contact details",
      "An admissions or enquiry form for parents",
      "A news and announcements page",
    ],
  },
  {
    slug: "website-package-church-ngo",
    icon: Church,
    name: "Church and NGO Plan",
    audience: "For churches, mosques and nonprofits.",
    fallbackKobo: 16000000,
    features: [
      "A website with your story, programs and contact details",
      "An events page",
      "A donations page, with NaiPay available if you want it",
    ],
  },
];

const EVERY_PLAN = [
  "Hosting on our servers, with weekly backups",
  "SSL security (the padlock) for your domain",
  "Business email on your own domain",
  "A domain name, at the price for the extension you choose",
  "Support from a real person, by ticket, email, call or WhatsApp",
];

const STEPS: Array<[typeof CreditCard, string, string]> = [
  [CreditCard, "Choose and pay online", "Pick your plan, enter your domain name and pay by card, bank transfer or wallet. No quote, no waiting."],
  [Mail, "We send you a short list", "We message you in a support ticket asking for your logo, photos, text and prices."],
  [Hammer, "We build it", "We build your website, set up hosting and SSL, and create your business email."],
  [Sparkles, "You approve, then it goes live", "You see it, ask for changes, and we put it live within 7 working days after we receive your content."],
];

const FAQS = [
  { question: "What is included in the first-year price?", answer: "Building your website, hosting for a year, SSL security for a year and business email on your own domain. The domain name is added at the price for the extension you choose (for example a .com.ng costs less than a .com)." },
  { question: "How much does it cost after the first year?", answer: "₦40,000 a year: ₦25,000 for hosting and ₦15,000 for SSL, plus the domain renewal if we registered your domain. It includes backups, support and renewal reminders." },
  { question: "How long does it take?", answer: "We put your website live within 7 working days after we receive your content (logo, photos, text and prices). The sooner you send it, the sooner you are live." },
  { question: "Do I need to buy the domain first?", answer: "No. When you order, choose \"please register it for me\" and the price for your extension is added to the same invoice. If you already own a domain, choose \"I already own it\" and we will point it to your new website." },
  { question: "How do I take online payments with the E-commerce Plan?", answer: "Your shop can take card payments through your own Paystack or Flutterwave business account, or through NaiPay, where the buyer's money is held safely until delivery. We connect it for you. Payment provider fees come from the provider, not from us." },
  { question: "Can my customers message me on WhatsApp?", answer: "Yes. Every plan has WhatsApp buttons, and the E-commerce Plan has order buttons that send a customer's order straight to your WhatsApp." },
  { question: "Can I change things after the website is live?", answer: "Yes. Small changes are part of your support. For a bigger redesign or new features we will tell you the price before we start." },
  { question: "Can I get a fully custom website instead?", answer: "Yes. If you need something bigger than these plans, ask for a custom quote on our website design page." },
  { question: "How do I pay?", answer: "Online, by card, bank transfer or your NAI TALK wallet. VAT is added where it applies." },
];

export function WebsitePackagesPage() {
  const ecommerce = useServiceOffering(PACKAGES[0].slug).offering;
  const business = useServiceOffering(PACKAGES[1].slug).offering;
  const school = useServiceOffering(PACKAGES[2].slug).offering;
  const church = useServiceOffering(PACKAGES[3].slug).offering;
  const live = [ecommerce, business, school, church];
  const prices = PACKAGES.map((pkg, index) => live[index]?.price_kobo ?? pkg.fallbackKobo);

  const order = (slug: string, section: string) => {
    trackCtaClick({ button_text: "Order website package", page_section: section, destination_url: `/client/order/service?offering=${slug}` });
    startServiceOrder(slug);
  };

  const jsonLd = useMemo(
    () => ({
      "@context": "https://schema.org",
      "@type": "ItemList",
      name: "NAI TALK SME website packages",
      itemListElement: PACKAGES.map((pkg, index) => ({
        "@type": "ListItem",
        position: index + 1,
        item: {
          "@type": "Service",
          name: pkg.name,
          description: `${pkg.audience} Website build, hosting, SSL and business email included.`,
          provider: { "@type": "Organization", name: "NAI TALK" },
          areaServed: "NG",
          offers: { "@type": "Offer", price: String(prices[index] / 100), priceCurrency: "NGN", availability: "https://schema.org/InStock", url: "https://www.naitalk.com/website-packages" },
        },
      })),
    }),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [prices.join(",")],
  );
  const faqJsonLd = useMemo(
    () => ({ "@context": "https://schema.org", "@type": "FAQPage", mainEntity: FAQS.map((f) => ({ "@type": "Question", name: f.question, acceptedAnswer: { "@type": "Answer", text: f.answer } })) }),
    [],
  );
  useJsonLd("jsonld-packages-list", jsonLd);
  useJsonLd("jsonld-packages-faq", faqJsonLd);

  return (
    <PublicPage>
      <PublicBreadcrumbs items={[{ label: "Services", href: "/website-design" }, { label: "Website Packages" }]} dark />

      <section className="relative overflow-hidden" style={{ background: "radial-gradient(circle at 80% 20%, rgba(155,234,22,0.16), transparent 45%)" }}>
        <div className="mx-auto max-w-7xl px-4 pb-12 pt-10 text-center sm:px-6 lg:px-8">
          <span className="eyebrow">SME Website Packages</span>
          <h1 className="mx-auto mt-5 max-w-3xl text-4xl font-black leading-[1.08] text-white sm:text-5xl">A website for your business, ready in one week</h1>
          <p className="mx-auto mt-5 max-w-2xl text-lg leading-8 text-white/65">
            The website build, hosting, SSL security and business email in one price. Pick the plan that fits your business, pay online and we get to work. From year two it's just <strong className="text-white">₦40,000 a year</strong>.
          </p>
        </div>
      </section>

      <section id="plans" className="scroll-mt-24 pb-16">
        <div className="mx-auto grid max-w-7xl gap-5 px-4 sm:px-6 md:grid-cols-2 lg:px-8 xl:grid-cols-4">
          {PACKAGES.map((pkg, index) => {
            const Icon = pkg.icon;
            const price = formatKobo(prices[index]);
            return (
              <div key={pkg.slug} className={`pub-card-dark flex flex-col ${pkg.popular ? "border-primary/50 shadow-[0_0_40px_rgba(155,234,22,0.12)]" : ""}`}>
                {pkg.popular && <span className="mb-3 w-fit rounded-full bg-primary px-3 py-1 text-xs font-black text-[#031006]">Most popular</span>}
                <div className="flex h-11 w-11 items-center justify-center rounded-lg border border-primary/30 bg-primary/10 text-primary"><Icon className="h-5 w-5" /></div>
                <h2 className="mt-4 text-xl font-black text-white">{pkg.name}</h2>
                <p className="mt-1 text-sm leading-6 text-white/60">{pkg.audience}</p>
                <p className="mt-5 flex items-baseline gap-2">
                  <span className="text-4xl font-black text-primary">{price}</span>
                </p>
                <p className="text-xs text-white/55">for the first year{pkg.slug === "website-package-ecommerce" ? ", domain added at the price for your extension" : ", plus your domain"}</p>
                <ul className="mt-5 grid flex-1 content-start gap-2.5">
                  {pkg.features.map((item) => (
                    <li key={item} className="flex gap-2.5 text-sm leading-6 text-white/75">
                      <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-primary" /> {item}
                    </li>
                  ))}
                  <li className="flex gap-2.5 text-sm leading-6 text-white/75">
                    <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-primary" /> Hosting, SSL and business email on your own domain
                  </li>
                </ul>
                <button type="button" className="btn-primary mt-6 w-full justify-center" onClick={() => order(pkg.slug, `packages_${pkg.slug}`)}>
                  Order now <ArrowRight className="h-4 w-4" />
                </button>
              </div>
            );
          })}
        </div>
        <p className="mx-auto mt-6 max-w-3xl px-4 text-center text-sm leading-7 text-white/55">
          Renews from year two at <strong className="text-white">₦40,000 a year</strong> (₦25,000 hosting + ₦15,000 SSL), plus the domain renewal if we registered your domain. Includes backups, support and renewal reminders. VAT added where it applies.
        </p>
      </section>

      <section className="pub-section-tint-dark border-y border-white/8">
        <div className="mx-auto max-w-5xl px-4 py-16 sm:px-6 lg:px-8">
          <div className="text-center">
            <span className="eyebrow">Price summary</span>
            <h2 className="mt-4 text-3xl font-black text-white">What you pay, and when</h2>
          </div>
          <div className="mt-8 overflow-x-auto rounded-2xl border border-white/10">
            <table className="w-full min-w-[520px] text-left text-sm text-white/80">
              <thead className="bg-white/5 text-xs uppercase text-white/50">
                <tr><th className="px-4 py-3">Package</th><th className="px-4 py-3">First year</th><th className="px-4 py-3">From year two</th></tr>
              </thead>
              <tbody>
                {PACKAGES.map((pkg, index) => (
                  <tr key={pkg.slug} className="border-t border-white/10">
                    <td className="px-4 py-3 font-bold text-white">{pkg.name}</td>
                    <td className="px-4 py-3">{formatKobo(prices[index])}, plus domain</td>
                    <td className="px-4 py-3">₦40,000, plus domain if registered with NAI TALK</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p className="mt-4 text-center text-sm leading-7 text-white/55">
            The first-year price of the Business, School and Church and NGO plans is ₦120,000 for building the website, ₦15,000 for SSL and ₦25,000 for hosting.
          </p>
        </div>
      </section>

      <section className="pub-section-dark">
        <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
          <div className="mx-auto max-w-2xl text-center">
            <span className="eyebrow">In every plan</span>
            <h2 className="mt-4 text-3xl font-black text-white">Everything you need to be online</h2>
          </div>
          <ul className="mx-auto mt-8 grid max-w-3xl gap-3">
            {EVERY_PLAN.map((item) => (
              <li key={item} className="flex gap-3 rounded-xl border border-white/10 bg-white/[0.03] px-4 py-3 text-sm leading-6 text-white/75">
                <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0 text-primary" /> {item}
              </li>
            ))}
          </ul>
        </div>
      </section>

      <section className="pub-section-tint-dark border-y border-white/8">
        <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
          <div className="mx-auto max-w-2xl text-center">
            <span className="eyebrow">How it works</span>
            <h2 className="mt-4 text-3xl font-black text-white">From your order to a live website</h2>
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
            <Globe className="mr-1 inline h-4 w-4 text-primary" /> Need something bigger than these plans? <a className="font-bold text-primary" href="/website-design">Ask for a custom website quote</a>.
          </p>
        </div>
      </section>

      <section className="pub-section-dark">
        <div className="mx-auto max-w-3xl px-4 py-16 sm:px-6 lg:px-8">
          <div className="text-center">
            <span className="eyebrow">FAQ</span>
            <h2 className="mt-4 text-3xl font-black text-white">Website package questions, answered</h2>
          </div>
          <div className="mt-8">
            <FaqAccordionGroup dark items={FAQS} />
          </div>
        </div>
      </section>

      <section className="pub-section-tint-dark border-t border-white/8">
        <div className="mx-auto flex max-w-5xl flex-col items-center gap-5 px-4 py-16 text-center sm:px-6 lg:px-8">
          <h2 className="text-3xl font-black text-white sm:text-4xl">Get your business online this week</h2>
          <p className="max-w-2xl text-base leading-7 text-white/62">Choose your plan, pay online and send us your content. We'll have your website live within 7 working days.</p>
          <a href="#plans" className="btn-primary justify-center">See the plans <ArrowRight className="h-4 w-4" /></a>
        </div>
      </section>
    </PublicPage>
  );
}
