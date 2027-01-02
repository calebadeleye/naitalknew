// Single source of truth for static-page SEO tags — imported both by the
// Node/Express server (server.js, for real server-rendered <title>/meta tags
// that social/crawler bots see without running JS) and by the React app's
// useSeo hook (for client-side document.title/meta updates during SPA
// navigation). Keeping this in one plain-JS file avoids duplicating copy
// between the two runtimes.
const SITE_NAME = "NAI TALK";
export const SITE_URL = "https://www.naitalk.com";
export const DEFAULT_OG_IMAGE = `${SITE_URL}/og-naitalk-home.png`;

export const pageSeoConfig = {
  "/": {
    title: "NAI TALK — Domains, Hosting, Website Design & Care for Nigerian Businesses",
    description: "Search domains, get reliable hosting, professional websites, business email and ongoing website care — all in one place for Nigerian businesses.",
  },
  "/domains": {
    title: "Search, Register, Transfer and Manage Domains | NAI TALK",
    description: "Find the right domain name for your business and manage everything — registration, transfer, renewal — from one simple NAI TALK dashboard.",
  },
  "/domain-registration": {
    title: "Domain Registration in Nigeria | NAI TALK",
    description: "Register a new domain name in Nigeria — .com, .com.ng, .org.ng and more. Check live availability, clear naira prices, and pay by card, transfer or wallet.",
  },
  "/domain-transfer": {
    title: "Transfer Your Domain to NAI TALK",
    description: "Move your domain to NAI TALK with your EPP/auth code. Simple eligibility checks, clear steps, and no downtime during transfer.",
  },
  "/domain-renewal": {
    title: "Domain Renewal — Renew Your Domain Name Online | NAI TALK",
    description: "Renew your domain name with NAI TALK: renewal prices, card, bank transfer or wallet payment, auto-renewal, expiry reminders and what happens after expiry.",
  },
  "/domain-pricing": {
    title: "Domain Pricing | NAI TALK",
    description: "Transparent registration, renewal and transfer pricing for every domain extension we support — no hidden fees.",
  },
  "/web-hosting": {
    title: "Reliable Web Hosting in Nigeria | NAI TALK",
    description: "Fast, secure, and supported hosting for small and medium businesses — with email and backups included.",
  },
  "/website-care-plans": {
    title: "Website Care Plans for Growing Businesses | NAI TALK",
    description: "No technical stress. We keep your website online, secure, backed up, and supported so you can focus on running your business.",
  },
  "/website-design": {
    title: "Website Design for Nigerian Businesses | NAI TALK",
    description: "Professional websites that help your business look credible, attract customers, and grow online — business, e-commerce, school, church and NGO sites.",
  },
  "/business-email-hosting": {
    title: "Professional Business Email Hosting | NAI TALK",
    description: "Business email on your own domain from ₦12,000 a year — no website needed. info@yourbusiness.com builds trust free Gmail or Yahoo can't.",
  },
  "/ssl-certificate": {
    title: "SSL Certificate for Your Website — ₦15,000 | NAI TALK",
    description: "Secure your website with SSL (HTTPS) for ₦15,000 a year. Order it on its own — our team reaches out after you order and sets it up for you.",
  },
  "/website-packages": {
    title: "Website Packages for Nigerian SMEs from ₦160,000 | NAI TALK",
    description: "Website, hosting, SSL and business email in one price. E-commerce ₦200,000, Business, School and Church and NGO plans ₦160,000 for the first year, then ₦40,000 a year. Order online.",
  },
  "/odoo-hosting": {
    title: "Odoo Hosting and Support in Nigeria | NAI TALK",
    description: "Odoo on its own cloud server with your own secure address, daily backups, updates, monitoring and support. ₦40,000 a month, set up within 24 hours.",
  },
  "/naitalk-call": {
    title: "Naitalk Call — Hosted LiveKit Voice Calls for Apps, from $20/month | NAI TALK",
    description: "Add voice calls and live audio rooms to your app with hosted LiveKit. Free to test, then Starter $20, Growth $49 or Business $99 a month, payable in Naira at the CBN official rate.",
  },
  "/green-mail": {
    title: "Green Mail — Free Business Webmail with Your Hosting | NAI TALK",
    description: "Green Mail is the webmail included free with NAI TALK hosting: your own domain, an AI assistant, calendar, tasks, notes, templates, campaigns, filters and an installable app.",
  },
  "/seo-services": {
    title: "SEO Services in Nigeria | NAI TALK",
    description: "SEO services for Nigerian businesses: technical, on-page, local and content SEO, with honest reporting on clicks, rankings and enquiries. Request a quote.",
  },
  "/blog": {
    title: "Blog | NAI TALK",
    description: "Practical guides on domains, hosting, website design and running your business online in Nigeria.",
  },
  "/knowledge-base": {
    title: "Knowledge Base for the Client Area | NAI TALK",
    description: "Step-by-step guides and tutorials to help you manage your account, services, domains, billing, and support with ease.",
  },
  "/faqs": {
    title: "Frequently Asked Questions | NAI TALK",
    description: "Answers to common questions about domains, hosting, website care, payments, wallet, support, website design and email.",
  },
  "/how-to-pay": {
    title: "How to Pay | NAI TALK",
    description: "A simple guide to paying with card, bank transfer, or your NAI TALK wallet, and what happens after you pay.",
  },
  "/service-status": {
    title: "Service Status | NAI TALK",
    description: "Live status for website services, hosting, domain registration, email and payments.",
  },
  "/about": {
    title: "About NAI TALK",
    description: "NAI TALK helps Nigerian businesses build a strong online presence with domains, hosting, website design, email and ongoing care.",
  },
  "/contact": {
    title: "Contact NAI TALK",
    description: "Reach NAI TALK by phone, email, WhatsApp or support ticket — we're here to help with domains, hosting and website care.",
  },
  "/portfolio": {
    title: "Portfolio | NAI TALK",
    description: "A selection of websites and projects NAI TALK has designed and built for businesses, schools, churches and NGOs.",
  },
  "/get-a-website": {
    title: "Professional Website Design in Nigeria | NAITALK",
    description: "Get a professional website designed, hosted and managed by NAITALK. Website design, domain, hosting, SSL and ongoing support for Nigerian businesses.",
  },
  "/get-business-email": {
    title: "Business Email on Your Own Domain — from ₦12,000/yr | NAI TALK",
    description: "Get you@yourbusiness.com with Green Mail. Keep your domain, no website needed. Choose a plan and order in minutes.",
  },
  "/get-a-website/thank-you": {
    title: "Request Received | NAITALK",
    description: "Thank you for requesting a website quote from NAITALK. Our team will be in touch shortly.",
  },
  "/privacy-policy": {
    title: "Privacy Policy | NAI TALK",
    description: "How NAI TALK collects, uses and protects your personal information across our websites, hosting and client account services.",
  },
  "/privacy-policy/green-mail": {
    title: "Green Mail Privacy Policy | NAI TALK",
    description: "How the Green Mail apps for Android and iPhone handle your email, calendar, tasks, notes, notifications and sign-in details.",
  },
  "/privacy-policy/green-mail/delete-account": {
    title: "Delete your Green Mail account and data | NAI TALK",
    description: "How to ask NAI TALK to delete your Green Mail mailbox and its data, or to delete only some of your data.",
  },
  "/terms-of-service": {
    title: "Terms of Service | NAI TALK",
    description: "The terms that govern your use of NAI TALK's domains, hosting, website design and website care services.",
  },
  "/refund-policy": {
    title: "Refund Policy | NAI TALK",
    description: "NAI TALK's refund and cancellation policy for domains, hosting, website design and website care plan purchases.",
  },
};

export function getPageSeo(pathname) {
  const normalized = pathname.replace(/\/$/, "") || "/";
  const entry = pageSeoConfig[normalized];

  return {
    title: entry?.title || `${SITE_NAME} — Domains, Hosting & Website Care`,
    description: entry?.description || "NAI TALK helps Nigerian businesses build a strong online presence with domains, hosting, website design, email and ongoing care.",
    canonical: `${SITE_URL}${normalized === "/" ? "" : normalized}`,
    ogImage: DEFAULT_OG_IMAGE,
    siteName: SITE_NAME,
  };
}
