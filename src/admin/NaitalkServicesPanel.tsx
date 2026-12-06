import React from "react";
import { ArrowUpRight, CreditCard, ExternalLink, Globe2, Mail, PhoneCall, Server, Video } from "lucide-react";
import { adminPath, navigateAdmin, type AdminSectionId } from "../routing/useAdminRoute";

/**
 * Every service NAI TALK runs, with the way into its admin. Some live inside this admin
 * (`section`); the others have their own admin on their own site (`adminUrl`), with its own sign-in.
 * Add a row here when a new service launches.
 */
export type NaitalkService = {
  name: string;
  what: string;
  icon: typeof Server;
  /** Opens a page of this admin. */
  section?: AdminSectionId;
  /** Opens the service's own admin, in a new tab. */
  adminUrl?: string;
  /** The button's words when it is not "Open admin". */
  adminLabel?: string;
  /** Where its customers go. */
  siteUrl?: string;
  /** Who signs in there, or anything else worth remembering. */
  note?: string;
};

export const NAITALK_SERVICES: NaitalkService[] = [
  {
    name: "Hosting, domains, email and SSL",
    what: "Web hosting, domain names, business email and SSL certificates, with clients, invoices and payments.",
    icon: Globe2,
    section: "services",
    siteUrl: "https://www.naitalk.com",
    note: "This admin: Clients, Services, Domains, Invoices, SSL Certificates.",
  },
  {
    name: "NAI TALK Voice",
    what: "Nigerian business phone numbers answered in the browser: call queues, recordings, call logs, API and webhooks.",
    icon: PhoneCall,
    adminUrl: "https://voice.naitalk.com/admin",
    siteUrl: "https://voice.naitalk.com",
    note: "Its own sign-in: password and authenticator code.",
  },
  {
    name: "Naitalk Call",
    what: "Video and voice calls inside other apps (LiveKit call server), billed by plan and minutes.",
    icon: Video,
    section: "naitalkCall",
    siteUrl: "https://www.naitalk.com/naitalk-call",
    note: "In this admin, under Naitalk Call.",
  },
  {
    name: "NaiPay",
    what: "Escrow payments: buyers pay for an order or invoice, and sellers are paid when it is delivered.",
    icon: CreditCard,
    adminUrl: "https://naipay.naitalk.com/admin",
    siteUrl: "https://naipay.naitalk.com",
    note: "Its own sign-in: a NaiPay account with admin rights.",
  },
  {
    name: "GreenMail",
    what: "The email app for phones and the web, for NAI TALK mailboxes.",
    icon: Mail,
    adminUrl: "https://www.naitalk.com/greenmail",
    adminLabel: "Open app",
    siteUrl: "https://www.naitalk.com/green-mail",
    note: "No separate admin: mailboxes are managed under Services in this admin. The link opens the web app.",
  },
];

export function NaitalkServicesPanel() {
  return (
    <section className="admin-panel">
      <h2 className="flex items-center gap-2 text-2xl font-black"><Server className="h-6 w-6 text-primary" /> NAI TALK services</h2>
      <p className="mt-1 max-w-2xl text-sm text-white/55">
        Everything NAI TALK runs, and where each one is managed. Services with their own admin open in a new tab and ask for their own sign-in.
      </p>

      <div className="mt-5 grid gap-3 md:grid-cols-2" data-testid="naitalk-services">
        {NAITALK_SERVICES.map((service) => {
          const Icon = service.icon;
          return (
            <article key={service.name} className="flex flex-col rounded-lg border border-white/10 bg-black/20 p-4">
              <h3 className="flex items-center gap-2 text-base font-black text-white">
                <Icon className="h-5 w-5 text-primary" aria-hidden="true" /> {service.name}
              </h3>
              <p className="mt-1 text-sm text-white/65">{service.what}</p>
              {service.note && <p className="mt-2 text-xs text-white/45">{service.note}</p>}
              <div className="mt-auto flex flex-wrap gap-2 pt-4">
                {service.section && (
                  <button type="button" className="btn-primary !text-[11px]" onClick={() => navigateAdmin(adminPath(service.section!))}>
                    Open admin <ArrowUpRight className="h-4 w-4" />
                  </button>
                )}
                {service.adminUrl && (
                  <a className="btn-primary !text-[11px]" href={service.adminUrl} target="_blank" rel="noopener noreferrer">
                    {service.adminLabel ?? "Open admin"} <ExternalLink className="h-4 w-4" />
                  </a>
                )}
                {service.siteUrl && (
                  <a className="btn-outline !text-[11px]" href={service.siteUrl} target="_blank" rel="noopener noreferrer">
                    Public site <ExternalLink className="h-4 w-4" />
                  </a>
                )}
              </div>
            </article>
          );
        })}
      </div>
    </section>
  );
}
