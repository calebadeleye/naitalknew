import React, { useEffect, useMemo, useState } from "react";
import { AnimatePresence, motion } from "motion/react";
import type { LucideIcon } from "lucide-react";
import {
  ArrowRight,
  ArrowRightLeft,
  ArrowUp,
  ArrowUpRight,
  Activity,
  BadgeCheck,
  BarChart3,
  Bell,
  BookOpen,
  Bot,
  Briefcase,
  Building2,
  CalendarClock,
  CheckCircle2,
  ChevronDown,
  ChevronRight,
  Clock,
  Code2,
  CreditCard,
  Database,
  Download,
  ExternalLink,
  Eye,
  Facebook,
  FileText,
  Gift,
  Globe2,
  HardDrive,
  Headphones,
  HelpCircle,
  Home,
  Image as ImageIcon,
  KeyRound,
  LayoutDashboard,
  Link2,
  Linkedin,
  List,
  Loader2,
  LockKeyhole,
  LogOut,
  Mail,
  MapPin,
  Menu,
  MessageCircle,
  MonitorSmartphone,
  MousePointer2,
  MoreVertical,
  PackageCheck,
  Palette,
  Pencil,
  Phone,
  Plus,
  Power,
  Puzzle,
  RefreshCw,
  Rocket,
  Save,
  Search,
  Send,
  Server,
  Settings,
  ShieldCheck,
  Smile,
  Star,
  Trash2,
  Twitter,
  Upload,
  User,
  Users,
  Wallet,
  Wifi,
  X,
  Zap,
} from "lucide-react";
import { useToast } from "../toast/ToastProvider";
import { useSeo } from "../seo/useSeo";
import { useClientRoute, navigateClient, type ClientRouteName } from "../routing/useClientRoute";
import { useAdminRoute, adminPath, adminClientDetailPath, adminServiceDetailPath, type AdminSectionId } from "../routing/useAdminRoute";
import {
  consumePendingOrder,
  hasClientToken,
  savePendingOrder,
  startHostingOrder,
  savePendingPayment,
  peekPendingPayment,
  clearPendingPayment,
} from "../routing/pendingOrder";
import {
  trackPageView,
  trackEvent,
  trackViewOnce,
  trackGoogleAdsConversion,
  trackCtaClick,
  trackFormSubmission,
  trackDomainSearch,
  trackPlanSelection,
  trackCheckout,
  trackPurchase,
  initScrollDepthTracking,
} from "../lib/analytics";
import { captureAdAttribution } from "../lib/adAttribution";
import type { LogoImage, ClientLogo, Project, Review, SiteContent, HostingPlanCard, ServiceCatalogItem, ClientOrderSummary, BankTransferDetails, PricingPackage, AdminDashboardMetric, AdminDashboardSnapshot, ClientDashboardSnapshot, ClientAuthMode, LaravelPage, AdminRecordsSectionId } from "../shared/types";
import { LARAVEL_API_BASE_URL, laravelApi } from "../shared/api";
import { parseNairaAmount, formatNaira, formatKobo, toDateInputValue, formatDate, formatDateTime, accountTypeLabel, clientStatusPillClass, hostingStatusPillClass, formatMb, catalogCategoryIcon, ISO_DATE_PATTERN } from "../shared/format";
import { fallbackClientLogos, fallbackProjects, fallbackReviews, fallbackSiteContent, whatsappUrl } from "../shared/siteDefaults";
import { Logo, Navbar, Footer, FloatingWhatsApp, SectionHeader, socialLinks, paymentBadges, footerColumns } from "../shared/PublicLayout";
import { PublicPage, PublicBreadcrumbs, usePublicImage, MarketingHero, MarketingCtaBand, FaqAccordionItem, FaqAccordionGroup } from "../shared/marketingWidgets";
import { useJsonLd } from "../seo/useJsonLd";
import { SITE_URL, DEFAULT_OG_IMAGE } from "../seo/pageSeoConfig.mjs";
import { goToDomainCheckout, DomainPromoBadge, TldPriceCard, DomainFeatureItem, DomainSearchBar, DomainSearchSection, DomainGlobeIllustration } from "../shared/domainWidgets";
import type { DomainFeature, PublicTldPricingRow } from "../shared/domainWidgets";

export function NewsletterSignup() {
  const toast = useToast();
  const [email, setEmail] = useState("");

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    if (!email.trim()) return;
    // There's no email marketing platform wired up yet — this simply
    // acknowledges interest rather than pretending to subscribe anywhere.
    toast.push({ type: "success", message: "Thanks! We'll be in touch." });
    setEmail("");
  };

  return (
    <div className="pub-card !bg-[#0b1210] !border-white/10">
      <h3 className="text-lg font-black text-white">Get business tips in your inbox</h3>
      <p className="mt-2 text-sm leading-6 text-white/60">Practical guides on domains, hosting, and growing your business online.</p>
      <form className="mt-4 flex flex-col gap-2 sm:flex-row" onSubmit={submit}>
        <input
          type="email"
          required
          value={email}
          onChange={(event) => setEmail(event.target.value)}
          placeholder="you@yourbusiness.com"
          className="w-full rounded-lg border border-white/15 bg-white/5 px-4 py-3 text-sm text-white outline-none placeholder:text-white/35 focus:border-primary/50"
        />
        <button type="submit" className="btn-primary shrink-0 justify-center">Subscribe</button>
      </form>
    </div>
  );
}

export type PublicBlogSummary = {
  title: string;
  slug: string;
  excerpt: string | null;
  featured_image_url: string | null;
  featured_image_alt: string | null;
  author_name: string;
  published_at: string | null;
  updated_at: string | null;
  reading_time_minutes: number;
  views_count: number;
};

export const BlogCard: React.FC<{ post: PublicBlogSummary }> = ({ post }) => {
  return (
    <a href={`/blog/${post.slug}`} className="pub-card group flex flex-col overflow-hidden !p-0">
      <img
        src={post.featured_image_url || "/images/placeholder-business.svg"}
        alt={post.featured_image_alt || post.title}
        loading="lazy"
        className="aspect-[16/10] w-full object-cover"
      />
      <div className="flex flex-1 flex-col p-5">
        <h3 className="text-lg font-black text-[#07111f] transition group-hover:text-primary">{post.title}</h3>
        <p data-written-content className="mt-2 flex-1 text-sm leading-6 text-[#596273]">{post.excerpt}</p>
        <div className="mt-4 flex items-center justify-between border-t border-black/8 pt-4 text-xs font-bold text-[#596273]">
          <span>{post.author_name} · {post.published_at ? <time dateTime={post.published_at}>{formatDate(post.published_at)}</time> : ""}</span>
          <span className="inline-flex items-center gap-1 text-primary">
            Read more
            <ArrowRight className="h-3.5 w-3.5" />
          </span>
        </div>
      </div>
    </a>
  );
};

export function BlogIndexPage() {
  const [posts, setPosts] = useState<PublicBlogSummary[] | null>(null);
  const [popular, setPopular] = useState<Array<{ title: string; slug: string }>>([]);
  const [search, setSearch] = useState("");
  const [meta, setMeta] = useState<{ current_page: number; last_page: number }>({ current_page: 1, last_page: 1 });
  const [page, setPage] = useState(1);

  useEffect(() => {
    setPosts(null);
    const params = new URLSearchParams();
    if (search) params.set("search", search);
    if (page > 1) params.set("page", String(page));

    laravelApi<{ data: PublicBlogSummary[]; meta: typeof meta; popular: Array<{ title: string; slug: string }> }>(`/api/v1/public/blog?${params.toString()}`)
      .then((response) => {
        setPosts(response.data);
        setMeta(response.meta);
        setPopular(response.popular);
      })
      .catch(() => setPosts([]));
  }, [search, page]);

  return (
    <PublicPage>
      <section className="pub-section">
        <div className="mx-auto max-w-3xl px-4 pt-14 text-center sm:px-6 lg:px-8">
          <span className="pub-eyebrow">Blog</span>
          <h1 className="mt-4 text-4xl font-black text-[#07111f] sm:text-5xl">Guides for growing your business online</h1>
          <p className="mt-4 text-base leading-7 text-[#596273]">Practical, jargon-free articles on domains, hosting, website design, and email — written for Nigerian business owners.</p>
          <div className="mx-auto mt-8 flex max-w-md items-center gap-2 rounded-full border border-black/10 bg-white px-4 py-2 shadow-[0_10px_30px_rgba(16,24,16,0.06)]">
            <Search className="h-4 w-4 shrink-0 text-[#596273]" />
            <input
              value={search}
              onChange={(event) => { setSearch(event.target.value); setPage(1); }}
              placeholder="Search articles..."
              className="w-full bg-transparent text-sm text-[#07111f] outline-none placeholder:text-[#9aa39a]"
            />
          </div>
        </div>

        <div className="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
          <div className="grid gap-10 lg:grid-cols-[1fr_320px]">
            <div>
              {posts === null ? (
                <p className="text-sm text-[#596273]">Loading articles...</p>
              ) : posts.length === 0 ? (
                <p className="pub-card text-sm text-[#596273]">No articles found{search ? ` for "${search}"` : ""}.</p>
              ) : (
                <>
                  <div className="grid gap-6 sm:grid-cols-2">
                    {posts.map((post) => (
                      <BlogCard key={post.slug} post={post} />
                    ))}
                  </div>
                  {meta.last_page > 1 && (
                    <div className="mt-8 flex items-center justify-center gap-3">
                      <button type="button" className="btn-outline-light !min-h-10 !px-4 !text-[11px]" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>Previous</button>
                      <span className="text-xs font-bold text-[#596273]">Page {meta.current_page} of {meta.last_page}</span>
                      <button type="button" className="btn-outline-light !min-h-10 !px-4 !text-[11px]" disabled={page >= meta.last_page} onClick={() => setPage((current) => current + 1)}>Next</button>
                    </div>
                  )}
                </>
              )}
            </div>

            <aside className="grid gap-6">
              <div className="pub-card">
                <h3 className="text-base font-black text-[#07111f]">Popular Posts</h3>
                <ul className="mt-4 grid gap-3 text-sm">
                  {popular.map((item) => (
                    <li key={item.slug}>
                      <a href={`/blog/${item.slug}`} className="font-bold text-[#07111f] transition hover:text-primary">{item.title}</a>
                    </li>
                  ))}
                </ul>
              </div>
              <NewsletterSignup />
            </aside>
          </div>
        </div>
      </section>
    </PublicPage>
  );
}

/**
 * Blog post content is stored as light markdown (## / ### headings, plain
 * paragraphs) but until now had no inline formatting support at all --
 * `[label](url)` rendered as literal bracket text. This parses just enough
 * to make internal/external links inside article prose actually clickable.
 * Bold text is rendered the same way, so a bold link (`**[label](url)**`)
 * is a link too, not literal brackets.
 */
export function renderInlineMarkdown(text: string): React.ReactNode[] {
  // **bold** and [label](url)
  const parts = text.split(/(\*\*[^*]+\*\*|\[[^\]]+\]\([^)]+\))/g);

  return parts.map((part, index) => {
    const bold = part.match(/^\*\*([^*]+)\*\*$/);
    if (bold) {
      return (
        <strong key={index} className="font-black text-[#07111f]">
          {renderInlineMarkdown(bold[1])}
        </strong>
      );
    }

    const match = part.match(/^\[([^\]]+)\]\(([^)]+)\)$/);
    if (!match) return part;

    const [, label, href] = match;
    const isExternal = /^https?:\/\//.test(href) && !href.includes("naitalk.com");

    return (
      <a
        key={index}
        href={href}
        className="font-bold text-primary hover:underline"
        {...(isExternal ? { target: "_blank", rel: "noopener noreferrer" } : {})}
      >
        {label}
      </a>
    );
  });
}

/**
 * The questions and answers under a post's "## Frequently Asked Questions"
 * heading: each "### question" with the paragraphs after it as the answer,
 * up to the next "## " heading. Markdown links and bold are reduced to their
 * text, since this feeds FAQPage structured data, not the page.
 */
export function faqFromContent(content: string): { question: string; answer: string }[] {
  const section = content.split(/^## Frequently Asked Questions[^\n]*$/m)[1];
  if (!section) return [];

  const body = section.split(/^## /m)[0];
  const plain = (text: string) => text.replace(/\[([^\]]+)\]\([^)]+\)/g, "$1").replace(/\*\*([^*]+)\*\*/g, "$1").replace(/\s+/g, " ").trim();

  return body
    .split(/^### /m)
    .slice(1)
    .map((chunk) => {
      const [question, ...rest] = chunk.split("\n");
      return { question: plain(question), answer: plain(rest.join("\n")) };
    })
    .filter((item) => item.question && item.answer);
}

type PostCta = { title: string; text: string; primary: { label: string; href: string }; secondary: { label: string; href: string } };

const DEFAULT_POST_CTA: PostCta = {
  title: "Ready to get started?",
  text: "Search a domain or explore our Website Care Plans.",
  primary: { label: "View Website Care Plans", href: "/website-care-plans" },
  secondary: { label: "Search Domain", href: "/domains" },
};

/** Posts about something specific end with a call to action for it, not the generic website one. */
const POST_CTAS: Record<string, PostCta> = {
  "my-website-was-hacked-what-to-do-now": {
    title: "Want your website online, secure and backed up?",
    text: "Website Care Plans from ₦25,000 a year: hosting, SSL, backups and recovery support. Hacked right now? Contact us.",
    primary: { label: "See Website Care Plans", href: "/website-care-plans" },
    secondary: { label: "Get Help Now", href: "/contact" },
  },
  "how-to-avoid-online-shopping-scams-in-nigeria": {
    title: "Buying from someone you don't know?",
    text: "NaiPay holds the money until you confirm delivery. One 1.5% fee, shared by buyer and seller.",
    primary: { label: "Open NaiPay", href: "https://naipay.naitalk.com" },
    secondary: { label: "How NaiPay Works", href: "/blog/introducing-naipay-escrow-safe-payments-for-nigerian-buyers-and-sellers" },
  },
  "missing-customer-calls-how-to-stop-losing-business": {
    title: "Ready for a business line your whole team can answer?",
    text: "A Nigerian number answered in the browser, with call queues, missed-call lists and recordings. Prepaid per minute.",
    primary: { label: "Request a Number", href: "https://voice.naitalk.com" },
    secondary: { label: "Talk to Us", href: "/contact" },
  },
  "web-designer-disappeared-how-to-take-back-control-of-your-website": {
    title: "Locked out of your own website?",
    text: "We'll help you find where your domain and hosting are, move them into your name and keep them safe.",
    primary: { label: "Get Help Now", href: "/contact" },
    secondary: { label: "Transfer Your Domain", href: "/domain-transfer" },
  },
  "why-does-my-website-say-not-secure-and-how-to-fix-it": {
    title: "Want the padlock without the stress?",
    text: "One year of SSL for one website, ₦15,000. Hosted anywhere. Our team sets it up for you.",
    primary: { label: "Order SSL", href: "/ssl-certificate" },
    secondary: { label: "Talk to Us", href: "/contact" },
  },
  "best-hosting-for-odoo-in-nigeria-what-to-look-for": {
    title: "Want Odoo hosted and looked after for you?",
    text: "Odoo on its own cloud server with your own address, daily backups, updates and support. ₦40,000 a month, set up within 24 hours.",
    primary: { label: "Order Odoo Hosting", href: "/odoo-hosting" },
    secondary: { label: "Talk to Us", href: "/contact?service=Odoo%20Hosting" },
  },
  "domain-expired-how-to-get-your-website-and-email-back": {
    title: "Is your domain expired or about to expire?",
    text: "Renew in a few clicks, turn on auto-renewal, or contact us now if it has already lapsed.",
    primary: { label: "Renew Your Domain", href: "/domain-renewal" },
    secondary: { label: "Get Help Now", href: "/contact" },
  },
  "why-are-my-business-emails-going-to-spam-and-how-to-fix-it": {
    title: "Ready for business email that reaches the inbox?",
    text: "Green Mail on your own domain from ₦12,000 a year, with SPF and DKIM set up properly.",
    primary: { label: "See Green Mail Plans", href: "/green-mail#email-plans" },
    secondary: { label: "Business Email", href: "/business-email-hosting" },
  },
  "why-cant-customers-find-my-business-on-google": {
    title: "Want customers to find you on Google?",
    text: "We review your website first and tell you plainly what's holding it back. Then you get a plan and a quote.",
    primary: { label: "Request an SEO Quote", href: "/contact?service=SEO%20Services" },
    secondary: { label: "Our SEO Services", href: "/seo-services" },
  },
  "introducing-naipay-escrow-safe-payments-for-nigerian-buyers-and-sellers": {
    title: "Buying or selling with someone you don't know?",
    text: "NaiPay holds the money until delivery is confirmed. One 1.5% fee, shared by buyer and seller.",
    primary: { label: "Open NaiPay", href: "https://naipay.naitalk.com" },
    secondary: { label: "Talk to Us", href: "/contact" },
  },
  "introducing-nai-talk-voice-business-phone-line-in-your-browser": {
    title: "Ready for a business line your team answers in the browser?",
    text: "Get a Nigerian number with call queues, recordings and call logs, on prepaid per-minute billing.",
    primary: { label: "Request a Number", href: "https://voice.naitalk.com" },
    secondary: { label: "Read the API Docs", href: "https://voice.naitalk.com/docs" },
  },
  "introducing-naitalk-call-voice-calls-for-developers": {
    title: "Ready to add voice calls to your app?",
    text: "Start free while you build. Paid plans from $20 a month, with Naira pricing at the CBN official rate.",
    primary: { label: "See Naitalk Call Plans", href: "/naitalk-call#naitalk-call-plans" },
    secondary: { label: "Talk to Us", href: "/contact?service=Naitalk%20Call" },
  },
  "from-webmail-to-green-mail-professional-business-email": {
    title: "Ready for business email that looks the part?",
    text: "Get Green Mail on your own domain from ₦12,000 a year. No website or hosting package needed.",
    primary: { label: "See Green Mail Plans", href: "/green-mail#email-plans" },
    secondary: { label: "About Green Mail", href: "/green-mail" },
  },
};

export function BlogDetailPage({ slug }: { slug: string }) {
  const cta = POST_CTAS[slug] ?? DEFAULT_POST_CTA;
  const toast = useToast();
  const [post, setPost] = useState<(PublicBlogSummary & { content: string; seo_title: string; seo_description: string; og_image: string | null }) | null>(null);
  const canonicalUrl = `${SITE_URL}/blog/${slug}`;
  const [related, setRelated] = useState<PublicBlogSummary[]>([]);
  const [notFound, setNotFound] = useState(false);

  useEffect(() => {
    laravelApi<{ data: typeof post; related: PublicBlogSummary[] }>(`/api/v1/public/blog/${slug}`)
      .then((response) => {
        setPost(response.data);
        setRelated(response.related);
        if (response.data) trackViewOnce(`blog_post_view:${slug}`, "blog_post_view", { content_title: response.data.title, content_slug: slug });
      })
      .catch(() => {
        setNotFound(true);
        toast.push({ type: "error", message: "That article could not be found." });
      });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [slug]);

  useSeo(post ? { title: post.seo_title, description: post.seo_description, ogImage: post.og_image || undefined, canonical: canonicalUrl } : undefined);

  const blogPostingJsonLd = useMemo(() => {
    if (!post) return null;
    const imageUrl = post.og_image || post.featured_image_url;
    return {
      "@context": "https://schema.org",
      "@type": "BlogPosting",
      headline: post.title,
      description: post.seo_description || post.excerpt || undefined,
      image: imageUrl ? (imageUrl.startsWith("http") ? imageUrl : `${SITE_URL}${imageUrl}`) : DEFAULT_OG_IMAGE,
      datePublished: post.published_at || undefined,
      dateModified: post.updated_at || post.published_at || undefined,
      author: { "@type": "Person", name: post.author_name },
      publisher: {
        "@type": "Organization",
        name: "NAI TALK",
        logo: { "@type": "ImageObject", url: `${SITE_URL}/logo.png` },
      },
      mainEntityOfPage: { "@type": "WebPage", "@id": canonicalUrl },
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [post, canonicalUrl]);
  useJsonLd("naitalk-blog-posting-schema", blogPostingJsonLd);

  const faqJsonLd = useMemo(() => {
    const faq = post ? faqFromContent(post.content) : [];
    if (faq.length === 0) return null;
    return {
      "@context": "https://schema.org",
      "@type": "FAQPage",
      mainEntity: faq.map((item) => ({
        "@type": "Question",
        name: item.question,
        acceptedAnswer: { "@type": "Answer", text: item.answer },
      })),
    };
  }, [post]);
  useJsonLd("naitalk-blog-faq-schema", faqJsonLd);

  if (notFound) {
    return (
      <PublicPage>
        <div className="pub-section flex min-h-[40vh] items-center justify-center">
          <p className="text-sm text-[#596273]">Article not found. <a href="/blog" className="font-bold text-primary">Back to Blog</a></p>
        </div>
      </PublicPage>
    );
  }

  if (!post) {
    return (
      <PublicPage>
        <div className="pub-section flex min-h-[40vh] items-center justify-center">
          <Loader2 className="h-6 w-6 animate-spin text-[#596273]" />
        </div>
      </PublicPage>
    );
  }

  return (
    <PublicPage>
      <PublicBreadcrumbs items={[{ label: "Blog", href: "/blog" }, { label: post.title }]} />
      <article className="pub-section">
        <div className="mx-auto max-w-3xl px-4 py-10 sm:px-6 lg:px-8">
          <h1 className="text-3xl font-black leading-tight text-[#07111f] sm:text-4xl">{post.title}</h1>
          <div className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs font-bold text-[#596273]">
            <span>{post.author_name}</span>
            {post.published_at && <time dateTime={post.published_at}>{formatDate(post.published_at)}</time>}
            <span>{post.reading_time_minutes} min read</span>
            <span className="inline-flex items-center gap-1">
              <Eye className="h-3.5 w-3.5" aria-hidden="true" />
              {post.views_count.toLocaleString()} views
            </span>
          </div>

          <img
            src={post.featured_image_url || "/images/placeholder-business.svg"}
            alt={post.featured_image_alt || post.title}
            className="mt-6 aspect-[16/9] w-full rounded-2xl object-cover"
          />

          <div data-written-content className="prose-content mt-8 grid gap-5 text-base leading-8 text-[#334138]">
            {post.content.split(/\n{2,}/).map((block, index) => {
              const trimmed = block.trim();
              const image = trimmed.match(/^!\[([^\]]*)\]\(([^)]+)\)$/);
              if (image) {
                return (
                  <img
                    key={index}
                    src={image[2]}
                    alt={image[1]}
                    loading="lazy"
                    className="aspect-[16/9] w-full rounded-2xl object-cover"
                  />
                );
              }
              // "> text" is a pull-quote
              if (/^>\s+/.test(trimmed)) {
                return (
                  <blockquote key={index} className="border-l-4 border-primary bg-primary/5 px-5 py-4 text-lg font-bold italic leading-8 text-[#07111f]">
                    {renderInlineMarkdown(trimmed.replace(/^>\s+/gm, "").replace(/\n/g, " "))}
                  </blockquote>
                );
              }
              const h3 = trimmed.match(/^###\s+(.+)$/);
              if (h3) {
                return (
                  <h3 key={index} className="mt-2 text-lg font-black text-[#07111f] sm:text-xl">
                    {renderInlineMarkdown(h3[1])}
                  </h3>
                );
              }
              const h2 = trimmed.match(/^##\s+(.+)$/);
              if (h2) {
                return (
                  <h2 key={index} className="mt-4 text-2xl font-black text-[#07111f] sm:text-3xl">
                    {renderInlineMarkdown(h2[1])}
                  </h2>
                );
              }
              const lines = trimmed.split("\n").map((line) => line.trim());
              if (lines.length > 0 && lines.every((line) => /^[-*]\s+/.test(line))) {
                return (
                  <ul key={index} className="grid list-disc gap-2 pl-5 marker:text-primary">
                    {lines.map((line, lineIndex) => (
                      <li key={lineIndex}>{renderInlineMarkdown(line.replace(/^[-*]\s+/, ""))}</li>
                    ))}
                  </ul>
                );
              }
              // "1. step" lines are a numbered list
              if (lines.length > 0 && lines.every((line) => /^\d+[.)]\s+/.test(line))) {
                return (
                  <ol key={index} className="grid list-decimal gap-2 pl-5 marker:font-bold marker:text-primary">
                    {lines.map((line, lineIndex) => (
                      <li key={lineIndex}>{renderInlineMarkdown(line.replace(/^\d+[.)]\s+/, ""))}</li>
                    ))}
                  </ol>
                );
              }
              return <p key={index}>{renderInlineMarkdown(block)}</p>;
            })}
          </div>

          <div className="mt-10 grid gap-4 rounded-2xl border border-primary/25 bg-primary/5 p-6 sm:grid-cols-2">
            <div>
              <h3 className="text-base font-black text-[#07111f]">{cta.title}</h3>
              <p className="mt-1 text-sm text-[#596273]">{cta.text}</p>
            </div>
            <div className="flex flex-wrap gap-3 sm:justify-end">
              <a href={cta.secondary.href} className="btn-outline-light !min-h-10 !text-[11px]">{cta.secondary.label}</a>
              <a href={cta.primary.href} className="btn-primary !min-h-10 !text-[11px]">{cta.primary.label}</a>
            </div>
          </div>
        </div>
      </article>

      {related.length > 0 && (
        <section className="pub-section-tint border-y border-black/5">
          <div className="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:px-8">
            <h2 className="text-2xl font-black text-[#07111f]">Related articles</h2>
            <div className="mt-6 grid gap-6 sm:grid-cols-3">
              {related.map((item) => (
                <BlogCard key={item.slug} post={item} />
              ))}
            </div>
          </div>
        </section>
      )}

      <section className="pub-section">
        <div className="mx-auto max-w-3xl px-4 py-14 sm:px-6 lg:px-8">
          <NewsletterSignup />
        </div>
      </section>
    </PublicPage>
  );
}

export function BlogRouter() {
  const slug = window.location.pathname.replace(/^\/blog\/?/, "").replace(/\/$/, "");

  return slug ? <BlogDetailPage slug={slug} /> : <BlogIndexPage />;
}
