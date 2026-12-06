# One admin sign-in for NAI TALK services (SSO)

Status: **design approved 2026-12-06** (recommended choices; GreenMail and webhost-manager included). **Phase 1 is built and tested locally; nothing is deployed.** No production server or live config is touched until the owner approves each step. Section 7 says what was built; section 8 is the rollout checklist.

## 1. Short answer: is one login a security risk?

Yes, if it is built carelessly: one stolen password would open every service. Built as described here, it is **safer than what you have now**, for four reasons:

- Today the main admin and NaiPay admin are protected by a **password alone**. There is no second factor, and the main admin's sign-in tokens **never expire**.
- With SSO, **one** sign-in page has to be hardened (password, authenticator code, lockout, alerts), and every service gets that protection.
- Signing in proves who you are. It does **not** give access to anything: each service must list you as one of its admins.
- Each service keeps its own emergency (break-glass) sign-in. It is off or limited to known IPs, and you get a phone alert whenever it is used. If the SSO page is down, you can still get in.

## 2. Inventory: every admin backend today

| Service | Where | Built with | Admin users | Roles | 2FA today | Sign-in |
|---|---|---|---|---|---|---|
| **Main admin** (hosting, domains, email, SSL, Naitalk Call, Services page) | www.naitalk.com/admin, prod server web9 | Laravel 12 + React SPA, Sanctum bearer tokens | `users` (role column, shared with clients) | `super_admin`, `admin_staff` (`EnsureRole`) | **None.** `two_factor_enabled` is stored, never checked | email + password → Sanctum token in sessionStorage; tokens **never expire** (`sanctum.expiration = null`); 6/min throttle; admin sign-ins **not audited** (only client sign-ins are) |
| **GreenMail** | www.naitalk.com/greenmail | same Laravel app | none: users are **mailboxes** | n/a | none | mailbox address + IMAP password (stored encrypted, X-Greenmail-Token) |
| **NaiPay escrow** | naipay.naitalk.com/admin, prod server web87 | Laravel 12, Blade, session cookie | `users.is_admin` (shared with customers) | one flag (`EnsureAdmin`) | **None** | email/phone + password, "remember me"; throttled |
| **NAI TALK Voice** | voice.naitalk.com/admin, **separate server** 62.169.24.155 | Node 22, no framework, no npm deps | own `admins` store, created only by CLI `naitalk-voice-admin` | single admin level | **Yes, TOTP** (replay-protected) | password + TOTP, `__Host-` cookie, 12 h session, audit log page |
| webhost-manager | ~/myprojects/webhost-manager | copy of the main app | same as main admin | same | none | **not deployed**, no remote, no domain yet |

Naitalk Call has no separate login: it is managed inside the main admin, so it is covered with it.

Only services NAI TALK itself owns and runs on naitalk.com domains are considered. Client websites are out of scope and are left untouched.

Not web logins, so out of scope: ISPConfig panel, Roundcube, SSH/root, Contabo, Cloudflare, Paystack/Flutterwave dashboards. Keep those in a password manager with their own 2FA.

### What this means for scope

- **In scope:** main admin (including Naitalk Call), NaiPay, Voice.
- **Questions for you (section 5):**
  - **GreenMail** is NAI TALK's webmail on www.naitalk.com. It has no admin of its own: its settings live in the main admin, so that part is covered already. Its users sign in to *their own mailbox* with the mailbox password. Putting the mailbox behind SSO would need a Dovecot "master user" that can open every mailbox, which is a much bigger risk. My recommendation: leave the mailbox sign-in as it is.
  - **webhost-manager** isn't deployed and has no naitalk.com address yet. It is a copy of the main app, so it can reuse the identity-provider code once it runs somewhere.

## 3. Design

```
   You ──(1) open naipay.naitalk.com/admin
                │ not signed in
                ▼
   (2) redirect → www.naitalk.com/sso/authorize?client_id=naipay&redirect_uri=…&state=…&nonce=…&code_challenge=…(S256)
                │
   (3) NAI TALK sign-in page: password → authenticator code (always) → "is this user granted naipay?" → audit + ntfy on a new device
                │
   (4) redirect back with a one-time code (60 s) ──► NaiPay swaps code + PKCE verifier for an ID token (back channel)
                │
   (5) NaiPay checks signature, issuer, audience, nonce, expiry → finds ITS OWN admin row linked to that SSO id → its own session
```

**Identity provider (IdP) = the main naitalknew app.** It already holds your admin account and is the hub that links to every service.

- **Protocol:** OpenID Connect authorization-code flow with **PKCE (S256) required** for every client, plus a client secret for the server-side clients. This is the standard, so each client can use well-tested verification code.
- **Implementation (as built):** a small OIDC provider written in this app, with **no new dependencies**. Only the authorization-code flow exists: no implicit flow, no refresh tokens, no consent screens. It uses PHP's own openssl for RS256 and RFC 6238 for authenticator codes. Passport would have added an OAuth server and token tables this design doesn't use, and it still has no ID tokens of its own. The code is about 900 lines, checked against the RFC 6238 and RFC 7636 test vectors, with tests for every refusal path (section 7).
- **Where:** `https://www.naitalk.com/api/v1/sso/*`. Everything under `/api/v1` already reaches Laravel, so no DNS, vhost or Apache change is needed. A dedicated `id.naitalk.com` can come later.
- **IdP session:** a server-side Laravel session cookie, host-only on www.naitalk.com, `Secure; HttpOnly; SameSite=Lax`. It is used **only** by the sign-in page, never shared with other domains, and separate from the SPA's tokens. Lifetime: 12 h absolute, 2 h idle.
- **Clients never see your password** or any shared password table. Each service keeps its own users and roles. It stores only the SSO subject id (`sso_sub`) on its own admin row, and only a CLI command on that service sets it.

### Security requirements and how each is met

| Requirement | How |
|---|---|
| Mandatory 2FA | TOTP (authenticator app) required for **every** account that has any service grant. A grant cannot be given until TOTP is set up. 10 one-time recovery codes, stored hashed. Replay-protected (each code step used once). Passkeys/WebAuthn as phase 2, optional extra. |
| Short-lived tokens | Auth code 60 s, single use, bound to client + redirect URI + PKCE. ID token 5 min, used once at sign-in. **No refresh tokens** for admins. Each service then runs its own short session (8 h); afterwards it goes back to the IdP, which re-prompts once the IdP session has expired. |
| `state` / `nonce` / redirect allow-list | Each client stores `state` and `nonce` in its own session and rejects mismatches. The IdP accepts only **exact** pre-registered redirect URIs (no wildcards, https only, `localhost` only in local env). |
| Per-service authorization | Two locks. (1) IdP: `sso_grants(user_id, client_id)`. No grant → no code is issued, and the attempt is logged. (2) Service: a local admin row must already be linked to that `sso_sub`. A valid SSO identity with no local link gets 403. |
| Rate limit + lockout | 5 attempts/min per email+IP. 10 failures in 15 min → that account is locked for 15 min, with an ntfy alert. TOTP attempts are limited separately. |
| Audit log | `sso_audit_events`: user, client, event (`signin_ok`, `signin_failed`, `totp_failed`, `no_grant`, `token_issued`, `signout`, `revoked`, `locked`, `breakglass_used`), IP, user agent, device id, time. Visible in the main admin. Each client also logs its own sign-in. |
| Single sign-out / revoke | "Sign out everywhere" and admin-side "Revoke sessions" bump `users.sso_session_version` and send an **OIDC back-channel logout** token to each client's `/sso/backchannel-logout`. The client deletes local sessions for that `sub`. A client that is offline still expires within 8 h. |
| ntfy on new device | Device = random long-lived cookie id (hashed) + user agent. Push on first sight per user via the same ntfy topic the watchdogs use, read from server config and never written to logs. Also pushes on lockout and on every break-glass use. |
| Break-glass | Each service keeps its local sign-in behind `LOCAL_ADMIN_LOGIN=off|allowlist|on` (+ `LOCAL_ADMIN_IPS`). After rollout it defaults to `allowlist`. Every use → audit + ntfy. Voice's local sign-in already has TOTP. Main admin break-glass = current password login **plus** TOTP. |

### Fixes worth doing first, with or without SSO

1. Admin Sanctum tokens never expire. Set an expiry (e.g. 12 h) and delete old admin tokens.
2. The client "two-factor" toggle is cosmetic: clients think they have 2FA and they don't. Either make it real (the TOTP code built here can serve clients too) or hide it.
3. Admin sign-ins are not audited. They will be in phase 1.

## 4. Phases

| Phase | What | Where | Needs your OK for prod? |
|---|---|---|---|
| 1 | IdP in naitalknew: TOTP enrolment, sign-in page, grants, audit, ntfy, back-channel logout. **Pilot client = the main admin itself**: the /admin SPA signs in through /sso as a public client with PKCE, and password-only admin login is removed except as break-glass. Tests. | local only | yes, before deploy |
| 2 | NaiPay as the first separate client (Laravel, same stack, handles money, no 2FA today). Tests. | local | yes |
| 3 | Voice (Node, other server; verify RS256 with Node `crypto`, no new deps). Tests. | local | yes |
| 4 | Turn break-glass to `allowlist` everywhere, rotate old admin passwords, remove unused admin accounts. | prod | yes |

Why the main admin and not GreenMail as pilot: GreenMail has no admin login (section 2). The main admin is where the biggest gap is (no 2FA, endless tokens), and it exercises the whole flow end to end.

## 5. Decisions (answered 2026-12-06)

1. Design: **approved**.
2. Scope: main admin (incl. Naitalk Call), NaiPay, Voice, **plus GreenMail and webhost-manager**. GreenMail is included through mailbox linking, not a master user (8.1).
3. 2FA: authenticator codes (TOTP) now, passkeys later.
4. IdP address: on www.naitalk.com. As built it is `/api/v1/sso`, so no server change is needed.
5. Token expiry: admin tokens now end after 12 hours (built in phase 1). Client tokens are unchanged.

## 6. Generic checklist for any new service

- [ ] Register client at the IdP: id, secret (stored only in that service's `.env`), exact redirect URI(s), back-channel logout URI.
- [ ] Add OIDC client code: authorize redirect with state/nonce/PKCE; callback verifies sig/iss/aud/exp/nonce; `sso_sub` lookup; local session; back-channel logout endpoint.
- [ ] Migration: `sso_sub` (unique, nullable) on that service's admin table.
- [ ] CLI to link a local admin to an SSO subject; no web UI for it.
- [ ] `LOCAL_ADMIN_LOGIN` flag + IP allow-list + ntfy on use.
- [ ] Tests: wrong state, wrong nonce, replayed code, expired token, wrong audience, unknown sub, no grant, revoked session.
- [ ] Grant yourself at the IdP; link your local admin; sign in end to end locally.
- [ ] **Your OK** → deploy, verify sign-in live, then switch break-glass to `allowlist`.
- [ ] Write a memory/ops note: client id, where the secret lives, how to break-glass.

## 7. What phase 1 built (local only, not committed, not deployed)

**Identity provider in naitalknew/backend**

| Piece | Where |
|---|---|
| Tables: clients, grants, sign-in sessions, one-time codes, recovery codes, known devices, audit events; TOTP columns on `users` | `database/migrations/2026_12_06_000100_create_sso_tables.php` |
| Settings (issuer, lifetimes, lockout, break-glass mode) | `config/sso.php`; ntfy in `config/services.php` (`NTFY_URL`, `NTFY_TOKEN`) |
| Authenticator codes (RFC 6238, replay-protected), RS256 tokens + JWKS verify, signing key file (0600) | `app/Services/Sso/{Totp,Jwt,SigningKey}.php` |
| Codes, ID tokens, sessions, sign-out everywhere, back-channel logout, new-device push | `app/Services/Sso/IdentityProvider.php` |
| Sign-in pages: password → code (or first-time set-up with an email code) → recovery codes → back to the service | `app/Http/Controllers/Sso/SignInController.php`, `resources/views/sso/*` |
| Discovery, JWKS, token endpoint | `app/Http/Controllers/Sso/OidcController.php` |
| Pages can't be framed or cached, no Referer | `app/Http/Middleware/SsoPageHeaders.php` |
| Server commands | `sso:install`, `sso:client`, `sso:grant [--revoke]`, `sso:reset-totp`, `sso:sign-out-everywhere` |

**Pilot client: the main admin**

- The admin login screen now leads with **Sign in with NAI TALK**. The password form moved under "Emergency password sign-in" and gained an authenticator-code field (`src/pages/AdminApp.tsx`, `src/admin/adminSso.ts`).
- `/admin/sso/callback` checks `state` in the browser, then `POST /api/v1/auth/sso` swaps the code. The server checks PKCE, then verifies the ID token's signature, issuer, audience, expiry and nonce, as an outside service would. It then requires an admin role and issues a **12-hour** token named `admin-sso:<session id>`.
- Break-glass: `POST /api/v1/auth/login` for admins honours `ADMIN_LOCAL_LOGIN=on|allowlist|off` and `ADMIN_LOCAL_LOGIN_IPS`. It asks for the authenticator code once one is set up, issues a 12-hour token, and every use is audited and pushed to ntfy. Client logins are unchanged.
- The old shared site-content password in `server.js` (`/api/admin/login`, `ADMIN_USERNAME`/`ADMIN_PASSWORD`) is **off** unless `LEGACY_CONTENT_ADMIN_LOGIN=on`. Nothing in the app used it: the content editor already accepts Laravel admin tokens.
- `GET /api/v1/admin/sso/audit` (super admin) lists the last 200 sign-in events. Nothing in the admin app shows it yet.

**Tests:** `tests/Unit/SsoPrimitivesTest.php` (4) and `tests/Feature/SsoFlowTest.php` (22) cover the full flow, replayed, expired and wrong-PKCE codes, a wrong nonce, unknown redirects, bad authorize parameters, no grant, a grant for another service only, a non-admin with a grant, a wrong code, lockout and its push, first-time set-up needing the email code, single-use recovery codes, sign-out everywhere with back-channel logout, idle expiry, the confidential-client token endpoint, unsafe redirect registration, all three break-glass modes, page headers and new-device pushes. `src/admin/adminSso.test.ts` (5) covers the RFC 7636 vector, state mismatch and refusal handling. The full backend suite shows the same 21 failures as before this work and nothing new.

**Browser click-through (2026-12-06, local, throwaway SQLite database, test admin):**

- Admin → "Sign in with NAI TALK" → NAI TALK sign-in page ("to continue to NAI TALK admin") → password → first-time authenticator set-up (email code + app code) → recovery codes → back to the admin dashboard, signed in. The signed-in page lists the whole audit trail.
- "Sign out on every device and service" → the admin's token was ended and the admin showed the login screen again.
- Second sign-in: password → code page; a wrong code was refused ("Email, password or code is wrong.", HTTP 422); the right code went straight to the dashboard.
- GreenMail → "NAI TALK staff? Sign in with NAI TALK" → already signed in, so it came straight back → "No mailbox is linked…" (correct: none linked; no local mail server to link a real mailbox).
- Found and fixed during the click-through: React StrictMode (development) ran the callback twice, so a stray "Sign-in expired" banner showed after a successful sign-in. Each callback is now handled once (with a test). An "Unauthenticated." note now shows as an error.
- Not clicked through: NaiPay and Voice. Running them against the local IdP would mean editing their `.env`s; they are covered by tests against a fake IdP instead.

## 8. Rollout checklist

### 8.0 Main admin to production (needs the owner's OK; nothing done yet)

- [ ] Commit; back up the production database; `bash deploy.sh` (runs the migration).
- [ ] `php artisan sso:install` as the site user. The key lands in `backend/storage/app/sso/private.pem` (git-ignored). Make sure server backups include it; losing it only forces every service to sign in again.
- [ ] `.env`: `SSO_ISSUER=https://www.naitalk.com/api/v1/sso`, `SSO_ADMIN_REDIRECT_URI=https://www.naitalk.com/admin/sso/callback`, `SESSION_SECURE_COOKIE=true`, `NTFY_URL=<the watchdog topic URL from /etc/mail-watchdog/config; never print it>`, `ADMIN_LOCAL_LOGIN=on` for now. Then `config:cache`.
- [ ] Check `https://www.naitalk.com/api/v1/sso/login` opens through Cloudflare without being cached. The `/admin/sso/callback` page is served by the SPA.
- [ ] `php artisan sso:grant <owner email> naitalk-admin`. The owner signs in, sets up the authenticator (email code + app) and saves the recovery codes in a password manager.
- [ ] Each other admin (`admin_staff`): grant, first sign-in, authenticator.
- [ ] Switch `ADMIN_LOCAL_LOGIN=allowlist` with the owner's fixed IPs, or `off`. Production sees real visitor IPs (mod_remoteip trusts CF-Connecting-IP only from Cloudflare), so the allow-list is reliable.
- [ ] Remove `ADMIN_PASSWORD`/`ADMIN_USERNAME` from the Node app's env; leave `LEGACY_CONTENT_ADMIN_LOGIN` unset.
- [ ] Delete old never-expiring admin tokens: `personal_access_tokens` rows of admin users whose name is not `admin-sso:%` / `admin-breakglass`.
- [ ] Follow-up: make the client "two-factor" toggle real, using the same TOTP code, or hide it.

### 8.1 GreenMail: built and tested locally (in naitalknew)

How it works: someone signed in to a mailbox **with its password** opens Settings → Security → "Link to NAI TALK sign-in". After that, "NAI TALK staff? Sign in with NAI TALK" on the GreenMail sign-in screen opens **only the mailboxes linked to that person**. There is no master login.

- Built: table `greenmail_sso_links` (mailbox password encrypted, as GreenMail sessions already store it); `greenmail_sessions.sso_user_id/sso_session_id`; `POST /api/v1/greenmail/sso/session|link|unlink`, `GET /sso/config`; `greenmail` registered by `sso:install` (public client + PKCE); `src/greenmail/greenmailSso.ts`, a button on `LoginScreen`, and the link/unlink box in `SecurityTab`. Shared browser code is in `src/shared/ssoBrowser.ts`.
- A mailbox whose password changed elsewhere drops its link and tells the person to link it again.
- Sign-out everywhere ends GreenMail sessions opened through SSO, and only those (password sessions stay).
- Tests: `tests/Feature/GreenmailSsoTest.php` (7) and `src/greenmail/greenmailSso.test.ts` (4).
- To go live (owner's OK): deploy with the main admin; `.env` `SSO_GREENMAIL_REDIRECT_URI=https://www.naitalk.com/greenmail/sso/callback`; `sso:install` again (adds the client); `sso:grant <email> greenmail` for staff only.

### 8.2 NaiPay: built and tested locally (`~/myprojects/naipay`, not committed)

- Built: `config/sso.php` (off unless `SSO_ENABLED=true`), `users.sso_sub`, `app/Services/Sso/{Jwt,OidcClient}.php`, `SsoController` (`/admin/sso/start`, `/admin/sso/callback`, `POST /admin/sso/backchannel-logout`, CSRF-exempt), `php artisan naipay:link-sso <email> <sub> [--unlink]`, and a "Sign in with NAI TALK" link on the login page when enabled.
- The callback checks state, then swaps the code with Basic client auth. It verifies the token's signature, issuer, audience, expiry and nonce, and requires `amr` to contain `otp`. The NAI TALK identity must be linked to an `is_admin` NaiPay user who isn't suspended. Admins are never "remembered".
- Break-glass: admin password login follows `ADMIN_LOCAL_LOGIN` (+ `ADMIN_LOCAL_LOGIN_IPS`) and pushes to `NTFY_URL`. Customers are unaffected.
- Back-channel logout deletes that admin's rows in the database `sessions` table and clears their remember token.
- Tests: `tests/Feature/SsoTest.php` (9). The full suite passes (79).
- **Finding:** NaiPay has `trustProxies(at: '*')`, so `$request->ip()` takes `X-Forwarded-For` from anyone. The IP allow-list (and the existing login throttle) can be fooled. Until that's fixed, use `ADMIN_LOCAL_LOGIN=off` for NaiPay after rollout, not `allowlist`. Fixing it means trusting only 127.0.0.1, since Apache's mod_remoteip already supplies the real IP; that is a separate change for the owner's OK.
- To go live (owner's OK): IdP `sso:client naipay --name=NaiPay --redirect=https://naipay.naitalk.com/admin/sso/callback --backchannel=https://naipay.naitalk.com/admin/sso/backchannel-logout` → NaiPay `.env` `SSO_ENABLED=true`, `SSO_CLIENT_SECRET=…` → migrate → `sso:grant <email> naipay` → `naipay:link-sso <email> <NAI TALK user id>` → sign in → `ADMIN_LOCAL_LOGIN=off` → rotate admin `remember_token`s.

### 8.3 NAI TALK Voice: built and tested locally (`~/myprojects/naitalk-voice`, not committed)

- Built: `gateway/src/sso.mjs` (RS256 check with Node's `crypto`, no new dependencies); store column `admins.sso_sub` (added automatically at start); `/admin/sso/start`, `/admin/sso/callback`, `POST /admin/sso/backchannel-logout` in `admin.mjs`; a "Sign in with NAI TALK" button; CLI `naitalk-voice-admin link-sso <email> <id>` / `unlink-sso <email>`.
- On when `SSO_CLIENT_SECRET` is set (`SSO_ISSUER`, `SSO_CLIENT_ID=voice`, `SSO_REDIRECT_URI` optional). Pending sign-ins are kept in memory behind a `__Host-nv_sso` cookie (SameSite=Lax, 10 min); the session cookie is unchanged (`__Host-nv_admin`, Strict, 12 h).
- Break-glass: the existing password + authenticator login stays, controlled by `ADMIN_LOCAL_LOGIN`/`ADMIN_LOCAL_LOGIN_IPS`. Each use goes to the audit log and to the ntfy topic in `/etc/voice-watchdog/ntfy`. With `off`, the password form isn't shown.
- Tests: 4 new in `gateway/test/platform.test.mjs`. The full suite passes (63).
- Note: `clientIp` reads `X-Forwarded-For` from Caddy. Recent Caddy versions replace that header from untrusted clients, so it should be reliable, but check the Caddy config before relying on `allowlist`. The Voice password login already needs an authenticator code either way.
- To go live (owner's OK): IdP `sso:client voice --name="NAI TALK Voice" --redirect=https://voice.naitalk.com/admin/sso/callback --backchannel=https://voice.naitalk.com/admin/sso/backchannel-logout` → put the secret in `/etc/naitalk-voice/gateway.env` → restart → `sso:grant <email> voice` → `naitalk-voice-admin link-sso <email> <id>` → sign in. The voice server must reach `https://www.naitalk.com` over HTTPS.

### 8.4 webhost-manager: not started, waiting on a decision

- `~/myprojects/webhost-manager` has about 330 files of **uncommitted** changes from 17–18 Oct 2026 (ISPConfig removal, a new Servers panel). Every file the sign-in work would touch (`AuthController`, `User`, `routes/api.php`, `AdminApp.tsx`, `AppServiceProvider`) is part of that unfinished work.
- Plan once the owner decides how to handle that work (commit it first, or build on top): port the NaiPay-style client (HTTP token endpoint with its own secret, `users.sso_sub`, link command, break-glass gate) plus `src/shared/ssoBrowser.ts`, all behind `SSO_ENABLED` so the product still works without NAI TALK's sign-in. It isn't deployed, so nothing changes for anyone today.
