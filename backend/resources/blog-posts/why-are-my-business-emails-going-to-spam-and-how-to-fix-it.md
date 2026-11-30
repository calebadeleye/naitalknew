You sent the quotation on Monday. By Thursday there is still no reply, so you call the customer. "Oh, I found it," they say. "It was in my spam folder."

If that sounds familiar, you are not alone. Business emails landing in spam is one of the most common problems we hear from Nigerian businesses, and it quietly costs them sales, invoices that never get paid on time, and customers who think they were ignored.

In this guide, we explain why emails go to spam, how to check what is wrong with yours, and the practical steps that get your emails back into the inbox.

## Why Do Emails Go to Spam?

Gmail, Outlook, Yahoo and other email providers receive billions of messages every day, and a large share of them are scams. To protect their users, they score every incoming email and decide whether it belongs in the inbox or in spam.

They mostly look at three things:

- **Who is sending it**, and whether the sender can prove the email really came from that domain.
- **The reputation** of the domain and the server that sent it.
- **What the email looks like**: its subject, its content, its links and attachments.

If your email fails on one of these, it may land in spam even though you are a genuine business writing to a genuine customer.

## The Most Common Reasons Your Emails Land in Spam

### 1. You are sending from a free email address

When a business writes from **yourbusiness@gmail.com** or **yourbusiness2024@yahoo.com**, anyone could have created that address. Scammers do it all the time. Many filters, and many customers, treat business messages from free addresses with suspicion, and your emails look like everybody else's.

A professional address on your own domain, such as **info@yourbusiness.com**, can be authenticated. A free address used for business cannot.

### 2. Your domain has no SPF, DKIM or DMARC records

These are three short pieces of text added to your domain's DNS settings. They are the single biggest reason legitimate business email goes to spam.

- **SPF** lists the servers that are allowed to send email for your domain.
- **DKIM** adds a digital signature to every email, so the receiver can check it was not forged or changed on the way.
- **DMARC** tells receivers what to do with emails that fail SPF and DKIM, and lets you receive reports about who is sending in your name.

Without them, Gmail and Outlook cannot tell your real emails apart from someone pretending to be you. Since 2024, Google and Yahoo have required authentication from bulk senders, and even everyday business email is far more likely to land in spam without it.

### 3. The server sending your email has a poor reputation

If your email comes from shared web hosting where other websites send spam, or from a server that was hacked, the whole server's reputation suffers, and so does your email.

### 4. Your email content looks like spam

Some things raise red flags with filters:

- Subjects in ALL CAPITALS or full of "!!!", "FREE" and "URGENT"
- A single large image with almost no text
- Link shorteners, or many links to different websites
- Attachments people did not expect, especially .zip or .exe files
- A display name that does not match the address, such as "First Bank" sent from a Gmail address

### 5. You are sending too much, too fast

Sending a newsletter or price list to hundreds of people at once from an ordinary mailbox, especially to people who never asked for it, damages your reputation quickly. When many recipients mark your email as spam, providers start sending even your normal one-to-one emails there too.

### 6. Your website or mailbox has been hacked

If a password was guessed or leaked, criminals may be using your mailbox or website to send spam. Your domain then gets reported, and your genuine emails suffer for it.

## How to Check Why Your Email Is Going to Spam

### Look at the email headers in Gmail

Send an email from your business address to a Gmail account. Open it, click the three dots and choose **"Show original"**. Gmail shows whether **SPF, DKIM and DMARC** say **PASS** or **FAIL**. If any of them fail or are missing, you have found your problem.

### Check your DNS records

Ask whoever manages your domain to show you its TXT records. You should see one starting with **v=spf1**, a DKIM record and a **_dmarc** record. If you do not, they need to be added.

### Ask a recipient what they see

Ask a customer who received your email in spam to tell you what warning, if any, Gmail or Outlook showed above it. Messages such as "This message seems dangerous" or "Be careful with this message" give you a strong hint.

## How to Stop Your Business Emails Going to Spam

### Use email on your own domain

Move your business email to an address on your own domain. This is the foundation for everything else, and it also makes you look like an established business rather than a side hustle.

### Set up SPF and DKIM, then DMARC

Add the SPF and DKIM records your email provider gives you. Once they pass, add a DMARC record. Start with a monitoring policy (**p=none**) so nothing is blocked while you confirm everything is working, then tighten it later.

### Send from a proper email service, not your web server

A dedicated business email service with its own spam protection and sending limits keeps your reputation separate from whatever else happens on your web hosting.

### Write emails like a person, not an advert

Use a clear subject, plain words, your full name and your business details in the signature. Send attachments only when the customer expects them.

### Send newsletters and promotions properly

Only email people who agreed to hear from you, include an **unsubscribe link** in every campaign, and send in batches rather than to everyone at once.

### Secure your mailboxes

Use strong, unique passwords for every mailbox and change them immediately if you suspect anything. Remove accounts for staff who have left.

> Getting into the inbox is not one big trick. It is a handful of small things done properly, and most of them only have to be set up once.

## How NAI TALK Can Help

Our **[business email hosting](/business-email-hosting)**, called **[Green Mail](/green-mail)**, gives you professional email on your own domain, from **₦12,000 a year**, with no website or hosting package needed.

- **Email on your own domain**, wherever your domain is registered and wherever your website is hosted.
- **Authentication set up properly.** After you order, we email you the DNS records to add (MX, SPF and DKIM). If your domain is registered with NAI TALK, our team adds them for you.
- **Spam and virus protection**, so the junk stays out of your own inbox too.
- **Campaigns done the right way**, with unsubscribe links included and sending spread out over time, so a newsletter does not damage your everyday email.
- **A modern web and mobile email app**, so your team can read and reply from anywhere.

If your emails are already going to spam and you are not sure why, **[talk to us](/contact)**. We will look at your domain's records and tell you what needs to change.

## Frequently Asked Questions

### Why do my emails go to spam in Gmail but not in other inboxes?

Each provider uses its own filters. Gmail is strict about authentication, so missing or failing SPF, DKIM or DMARC records are the most likely cause. Use "Show original" in Gmail to check.

### Will business email on my own domain stop all my emails going to spam?

It removes the biggest cause, especially once SPF, DKIM and DMARC are in place. No one can promise that every email will always reach every inbox, because content, recipients' own settings and how people react to your emails also count.

### What is the difference between SPF, DKIM and DMARC?

SPF says which servers may send for your domain. DKIM signs each email so it cannot be forged. DMARC tells receivers what to do when an email fails those checks and sends you reports about it.

### Can I keep my website where it is and only move my email?

Yes. Green Mail works with your domain wherever your website is hosted. You only change the email records in your domain's DNS.

### My domain expired recently. Could that be why my emails bounce?

Yes. When a domain expires, email on it stops working completely. Read [what to do when your domain expires](/blog/domain-expired-how-to-get-your-website-and-email-back).

### How long does it take for the fix to work?

Once the correct records are added, new emails can pass authentication within hours. If your domain's reputation was damaged, it can take some weeks of normal, wanted email for providers to trust it fully again.

## Get Your Emails Into the Inbox

Every email in a spam folder is a reply you will not get. **[See Green Mail plans](/green-mail#email-plans)** and get business email on your own domain, set up properly from day one.
