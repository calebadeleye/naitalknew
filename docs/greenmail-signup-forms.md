# Green Mail sign-up forms

Any Green Mail mailbox can put a newsletter sign-up form on its own website.
Visitors who sign up get an email asking them to confirm (double opt-in). Once
they click it they join one of the mailbox's **contact groups**, and the owner
can send them **campaigns** from Green Mail as usual. Every campaign email has
an unsubscribe link, and the "you're subscribed" page has one as well.

## Setting one up (in Green Mail)

1. Sign in to Green Mail and open **Campaigns → Sign-up forms → New sign-up form**.
2. Give the list a name. Subscribers see it in the confirmation email ("Please
   confirm your subscription to *Our newsletter*").
3. Choose the group that people who sign up go into, or make a new one.
4. Optional:
   - **Thank-you page**: after a plain HTML form is sent, the visitor goes to this address with
     `?greenmail=pending` (or `subscribed` if they were already on the list).
     Without it, they see a short Green Mail page.
   - **Only accept sign-ups from these websites**: browsers sending from any
     other website are refused (checked against the `Origin` header).
   - **Only from my website's server**: requests must carry the form's secret.

Each form has:

| | Example | Public? |
|---|---|---|
| Key | `gmf_k3j…` (24 characters) | Yes: it is part of the form's address |
| Subscribe address | `https://<api>/api/v1/greenmail/forms/<key>/subscribe` | Yes |
| Secret | `gms_…` | **No**: keep it on your server only. You can make a new one at any time; the old one stops working at once |

## Option A: paste the HTML (any website, no code)

Green Mail shows this snippet with your form's address filled in:

```html
<form action="https://<api>/api/v1/greenmail/forms/<key>/subscribe" method="post">
  <input type="email" name="email" required placeholder="Your email address">
  <input type="text" name="name" placeholder="Your name (optional)">
  <!-- Leave this hidden field empty: it catches bots. -->
  <input type="text" name="gm_hp" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
  <button type="submit">Subscribe</button>
</form>
```

You can also post with `fetch()` from the browser. Send `Accept: application/json`
to get JSON back instead of a page (CORS is open for `/api/*`).

## Option B: from your website's own server (recommended for apps)

```bash
curl -X POST https://<api>/api/v1/greenmail/forms/<key>/subscribe \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -H "X-Greenmail-Form-Secret: $GREENMAIL_FORM_SECRET" \
  -d '{"email":"ada@example.com","name":"Ada","ip":"203.0.113.9"}'
```

With a valid secret, `ip` (the visitor's address) is used for rate limiting
and kept with the sign-up. Without the secret, the caller's own address is
used, which would put every visitor of your site in one shared limit.

### Request

`POST /api/v1/greenmail/forms/{key}/subscribe` accepts JSON or form fields:

| Field | |
|---|---|
| `email` | required |
| `name` | optional, up to 160 characters |
| `ip` | optional; honoured only with the secret |
| `gm_hp` | honeypot: must be empty. If filled, the reply looks successful but nothing happens |

### Responses (JSON)

| Status | Body | Meaning |
|---|---|---|
| 200 | `{"status":"pending","message":"Almost done — …"}` | Confirmation email sent (or one was sent in the last 10 minutes) |
| 200 | `{"status":"subscribed","message":"You’re already …"}` | Already confirmed and on the list; nothing sent |
| 422 | `{"message":"Please enter a valid email address.","errors":{…}}` | Bad input |
| 403 | `{"message":…}` | Website not allowed, or a server-only form without a valid secret |
| 404 | `{"message":…}` | No such form (deleted?) |
| 429 | | Too many sign-ups: 5 a minute per visitor, 300 an hour per form |

To avoid revealing who is on a list, the replies never say whether an address
exists beyond "already subscribed". Only the person who owns the address can
confirm.

## What happens next

- **Confirmation link** (`/forms/{key}/confirm/{token}`): works once, for 7
  days. Opening it shows a "Yes, subscribe me" button, because link scanners
  open every URL and must not subscribe anyone. Clicking adds the person to
  your contacts and the form's group. If they had unsubscribed from your
  campaigns before, signing up again counts as a fresh yes.
- **Unsubscribe link** (`/forms/{key}/unsubscribe/{token}`, shown after
  confirming): takes them out of the group and stops all campaigns from your
  mailbox to them. Campaign emails also carry the usual one-click unsubscribe.
- **Counts**: the Sign-up forms page shows how many people are subscribed and
  how many have not confirmed yet.
- **Deleting a form** stops it working. The group and its people stay.

The confirmation email is sent by NAI TALK's own mail service, with replies
going to your mailbox, so sign-ups work even when you are signed out.

## API for the Green Mail app (signed in, `X-Greenmail-Token`)

| | |
|---|---|
| `GET /api/v1/greenmail/signup-forms` | your forms, with secret, address and counts |
| `POST /api/v1/greenmail/signup-forms` | `group_id` or `group_name`, `title`, `redirect_url`, `allowed_origins`, `server_only` |
| `PUT /api/v1/greenmail/signup-forms/{id}` | change `title`, `redirect_url`, `allowed_origins`, `server_only` |
| `POST /api/v1/greenmail/signup-forms/{id}/secret` | new secret |
| `DELETE /api/v1/greenmail/signup-forms/{id}` | delete the form (keeps the group) |

Code: `backend/app/Http/Controllers/Api/Greenmail/SubscribeController.php`
(public), `SignupFormController.php` (signed in), `app/Services/Greenmail/SignupForms.php`;
tests in `backend/tests/Feature/GreenmailSignupFormsTest.php`.
