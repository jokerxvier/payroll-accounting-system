# Payroll and accounting server deployment specification

**Date:** 30 November 2026  
**Status:** Proposed deployment design and procurement estimate  
**Application:** Laravel 13, PHP 8.4, Inertia 3, React 19, MySQL, Redis and Laravel Horizon

## Recommended configuration

Deploy on **one Ubuntu production server on Hetzner Cloud in Singapore (SIN1)**, with the application, MySQL and Redis on the same server. Use the implementation team's **existing Laravel Forge account**, with no Forge subscription included in the client's hosting costs. Use the client's existing SMTP service if available and suitable, with Postmark as an optional fallback, and PayMongo for Philippine collections. Use a subdomain of the organisation's existing domain with Cloudflare DNS. No dedicated staging server is included; validate releases separately using an isolated test environment.

This is a starting configuration for one organisation, up to approximately 1,000 employees, and 25–50 concurrent interactive users. These are planning assumptions, not measured capacity. Parent payment traffic, document volumes and simultaneous payroll runs must be included in pre-release load testing. The application also supports UAE organisations; their online-payment limitation is covered below.

| Component | Recommendation | Reason |
| --- | --- | --- |
| Production server | Hetzner CPX32: 4 shared AMD vCPU, 8 GB RAM, 160 GB NVMe SSD | Shared capacity for web requests, MySQL, payroll jobs, PDFs and Redis |
| Location | Singapore, with application and database on the same Ubuntu server | Starting choice for Philippine users; verify actual LMS connectivity and user latency |
| Server management | Implementation team's existing Laravel Forge account | No additional Forge subscription in the client's hosting costs |
| Application database | MySQL 8.4 on the same Ubuntu server | Shares RAM and disk; no separate database-hosting charge |
| Queues, sessions and cache | Redis on the application server, processed by Horizon | Matches the existing application |
| Email / SMTP | Client's existing SMTP if available and suitable; Postmark optional | No added email subscription assumed until existing service suitability is confirmed |
| Philippine payments | PayMongo hosted checkout | Existing integration for cards, GCash, Maya and GrabPay |
| Domain | Existing organisation domain with a `finance` subdomain | Keeps ownership and branding with the organisation |
| DNS and HTTPS | Cloudflare DNS; valid origin certificate; strict end-to-end HTTPS | Central DNS management and encrypted access |
| Application files | Persistent storage on the production server | Required by attachments and bulk payslip downloads; backup services are outside the hosting estimate |

Select the x86-64 **CPX32 in Singapore**, with a Primary IPv4 address and 2 TB of included monthly traffic. Confirm stock and the final region-specific price before purchase; European prices do not apply to Singapore. CPX uses shared CPU resources, so validate payroll and PDF peaks before launch and consider dedicated CPU capacity if sustained usage warrants it. See [Hetzner Regular Performance plans](https://www.hetzner.com/cloud/regular-performance/). Connect the client's Hetzner project to the team's existing Forge account; Hetzner is a [supported Forge provider](https://forge.laravel.com/api-documentation).

Before provisioning, confirm the organisation's permitted hosting and backup locations and where its LMS runs. For a UAE-led deployment, choose the region after those checks; this proposal does not establish a data-residency requirement.

## Architecture and availability

```mermaid
flowchart TD
    Users[Staff and parents] --> DNS[Organisation domain and Cloudflare]
    subgraph Production[Single Ubuntu production server]
        App[Nginx and PHP]
        DB[Local MySQL: payroll and accounting]
        Redis[Local Redis]
        Jobs[Horizon workers]
        Files[Persistent private files and public logos]
        App --> DB
        App --> Redis
        Redis --> Jobs
        Jobs --> DB
        App --> Files
        Jobs --> Files
    end
    DNS --> App
    App --> LMS[Existing LMS: restricted read-only connection]
    Jobs --> LMS
    App --> Pay[PayMongo hosted checkout]
    Pay --> Hook[Signed HTTPS webhook]
    Hook --> App
    Jobs --> Email[Client SMTP or optional Postmark]
    DB --> Backup[Separately arranged backups and binary logs]
    Files --> Backup
```

The launch design has **one server containing the application, MySQL, Redis and local files**. It does not provide high availability: server or disk failure interrupts all of these services. Accept it only where a tested recovery target of up to four hours is acceptable. Off-server backups are required so recovery does not depend on the failed machine.

If uninterrupted collections are a launch requirement, price a different design: two application servers, a load balancer, shared durable file storage, shared Redis with failover, and a database standby. File-handling changes are required before distributing this application's jobs across servers.

The operator owns MySQL installation, patching, backup scheduling, monitoring and recovery. Install the selected MySQL 8.4 series using a supported Ubuntu package source and rehearse the exact version before launch. See the [MySQL APT repository guide](https://dev.mysql.com/doc/mysql-apt-repo-quick-guide/en/).

## Runtime and server settings

Use Ubuntu 24.04 LTS, Nginx, PHP 8.4 FPM and CLI, Composer 2, and Node 22 for asset builds. Use npm with the committed lockfile. The current production frontend is built static assets; it does not require a separate Node application server.

Install Laravel's required PHP extensions and this project's additional requirements: PDO MySQL, Redis, BCMath, Intl, PCNTL/POSIX, GD and Zip. Enable OPcache. Verify the locked dependencies with `composer check-platform-reqs --no-dev` on the target host. The repository's Composer platform pin is still PHP 8.3.27; production should match CI's PHP 8.4 and pass the actual platform check. See [Laravel deployment requirements](https://laravel.com/framework/docs/13.x/deployment).

Recommended initial operating settings:

- Serve only the `public/` directory. Keep `.env`, application storage and repository metadata outside the public document root.
- Start with PHP memory limits of 256 MiB for web requests and 512 MiB for CLI work; tune from representative PDF and Excel workloads.
- Start with two Horizon workers and an initial 2 GiB MySQL InnoDB buffer pool on the shared 8 GB server. These are tuning starting points, not reserved resources; MySQL uses additional memory beyond the buffer pool. Limit PHP-FPM concurrency from measured memory use and leave room for Redis, the operating system and file caching. The checked-in production configuration currently allows 10 workers, so this requires an explicit configuration change before deployment. Benchmark before increasing concurrency.
- Preserve the timeout relationship: each job's timeout must be below the supervisor timeout, which must be below Redis `retry_after`. The current supervisor and retry values are 60 and 90 seconds. Keep remote mail/network timeouts below the job timeout.
- Supervise Horizon so it starts after reboots. Run Laravel's scheduler every minute. The current recurring-invoice schedule is 19:00 UTC, equivalent to 03:00 Manila; preserve UTC and verify the intended business date for each organisation.
- Keep Redis bound to loopback or private networking with authentication, durable persistence and a `noeviction` policy while it also stores queues. Alert before memory exhaustion; cache and queue workloads can be split later.
- Match upload settings to the existing supplier-attachment limits: 10 MiB per file, 20 MiB combined per upload, and 10 files per bill. Allow multipart overhead at PHP/Nginx while retaining the application limits.

Keep at least 30% free disk capacity. Inspect CPU, memory, queue wait and database latency during payroll and document-generation peaks before resizing.

## Database and LMS integration

Use **MySQL on the same Ubuntu server as the application** for the payroll/accounting database. The deployed code, connection configuration and recent concurrency validation use MySQL; changing database engines is a separate migration project. Use InnoDB, `utf8mb4` and the application's existing collation. Rehearse the exact production MySQL version in an isolated test environment.

Keep application-owned `pas_*` tables in a dedicated database. Provide separate credentials for the application runtime and migration operator. The runtime account should have only the permissions it needs on the application database.

Keep the existing LMS on its current supported engine and host unless its owner separately approves migration. Configure `LMS_DB_*` and any per-school connection settings using a **SELECT-only database account** limited to the required LMS tables. Application-level read-only models supplement these database permissions.

Use private networking or a controlled VPN/tunnel for remote LMS access. Do not expose MySQL or Redis openly to the internet. Test staff login, employee lookup and student/contact import over the actual network path: LMS latency can dominate otherwise fast payroll requests.

Connect to local MySQL through a Unix socket or loopback address; bind it locally and block public access to port 3306. Verify TLS for remote database connections. The application and LMS connections both read `MYSQL_ATTR_SSL_CA`; if remote LMS access needs a different trust configuration from the local connection, adjust and test this before launch.

The database stores issued document archives, including base64-encoded PDF content. Monitor archive growth as well as transaction counts. A small initial database is not a permanent storage allocation.

## SMTP and transactional email

Use **the client's existing SMTP service if available and suitable** for transactional messages. Confirm the SMTP host, supported port, encrypted authentication method, allowed sender, sending quotas, attachment limits and any additional licensing or usage costs. Obtain credentials securely during deployment. Verify the sending domain's provider-supplied authentication records and use a monitored finance address for replies. Do not assume that having a business mailbox automatically permits application sending.

Validate connectivity from the actual production host before confirming the existing SMTP service. **Hetzner blocks outbound ports 25 and 465 by default; port 587 is permitted** for external mail services. Prefer the client's existing SMTP on port 587 with STARTTLS and authenticated sending. A provider limited to blocked ports requires Hetzner approval or an alternative connection. A Hetzner Cloud server does not itself include a business mailbox or SMTP relay subscription. Postmark supports **`smtp.postmarkapp.com` on port 2525 using STARTTLS** as an optional fallback. Require encrypted transport. See [Postmark SMTP configuration](https://postmarkapp.com/developer/user-guide/send-email-with-smtp) and [Hetzner SMTP restrictions](https://docs.hetzner.com/cloud/servers/faq/#why-can-i-not-send-any-mails-from-my-server).

Postmark's HTTPS API on port 443 is another optional fallback if SMTP connectivity is unsuitable. The repository has a Postmark mailer configuration, but its API transport packages are not installed in the current lockfile; switching `MAIL_MAILER` alone is insufficient.

The base budget assumes the existing SMTP service has **no incremental subscription cost**. If it is unavailable or unsuitable, Postmark Basic currently lists **US$15/month for 10,000 emails**, with overages, as an optional additional charge. Count billing messages, reminders and account mail as well as payroll messages when selecting the plan. See [Postmark pricing](https://postmarkapp.com/pricing).

Production acceptance requires successful delivery to an authorised real inbox, working attachments/links, a failed-delivery exercise, and a documented bounce-handling process. SMTP acceptance does not prove inbox delivery. Test environments must use test delivery or an enforced recipient allowlist, so queued jobs cannot contact real employees or parents.

## Payment provider

For Philippine invoice collections, use **PayMongo**. The current driver requests cards, GCash, Maya and GrabPay. Complete merchant verification and activate the required methods under the organisation receiving the funds. Each school already has encrypted gateway settings; preserve the correct school-to-merchant mapping.

Current published standard rates include **GCash 2.23%, Maya 1.79%, and domestic cards 3.125% + ₱13.39**, excluding 12% VAT on the processing fee. Actual merchant terms, settlement options and other charges govern the final cost. See [PayMongo pricing](https://www.paymongo.com/en/pricing).

QR Ph and online banking are potential additions, but the current checkout request does not enable them. Their availability in the provider catalogue does not make them implemented application features.

For a UAE organisation, **Stripe is a candidate after merchant eligibility and AED support are implemented and tested**. Stripe lists the UAE among its supported account countries; the Philippines is not listed for direct account onboarding. The existing Stripe driver, like PayMongo, explicitly rejects non-PHP invoices. AED organisations must therefore use the existing manual-payment workflow until an AED integration is delivered. See [Stripe availability](https://stripe.com/global).

Before enabling collections:

1. Configure the live HTTPS endpoint `/schools/{slug}/webhooks/paymongo` with the correct per-school signing secret and live mode. Keep test and live credentials separate.
2. Ensure proxy authentication, browser challenges and caching do not interfere with webhooks. Retain application signature verification.
3. Test provider-realistic webhook payloads, retries, duplicate events, amount/currency checks and wrong-school rejection. A successful browser return must not be the basis for recording payment.
4. Reconcile gross payment, fee, net settlement and invoice allocation. Exercise the selected provider's exact event type; parser support must be demonstrated with its actual payload shape.
5. Document refunds, disputes and settlement reconciliation. The current drivers do not implement a complete automated refund/chargeback accounting workflow.

These gateways collect invoice payments. They do not establish automated salary disbursement to employee bank accounts; payroll payouts require a separately agreed bank/export integration.

## Domain and DNS

Prefer `finance.<existing-organisation-domain>` for production. A finance name fits the combined payroll, invoicing and accounting scope. For multiple organisations, assign a deliberate hostname per organisation and register it in the application's school settings. No dedicated staging domain or server is included in this deployment.

DNS alone is insufficient: tenant resolution matches the hostname against `pas_schools.domain`, with explicit school-path handling for public payment routes. A missing mapping can produce a 404 even when DNS and HTTPS are correct. Set `APP_URL` to the production HTTPS address and verify generated email, payment and logo links.

Use Cloudflare for DNS. If a new domain is necessary, Cloudflare Registrar is a reasonable choice for a supported extension; it offers at-cost registration and renewal. Keep an existing domain with its current registrar if transfer provides no benefit. A subdomain does not require another registration. See [Cloudflare Registrar](https://www.cloudflare.com/domains/).

The organisation should own the registrar, hosting and payment accounts, with MFA, renewal billing and recovery contacts recorded. Use a valid origin certificate, strict HTTPS and securely scoped session cookies. Cache static assets only; financial pages, private downloads and token-bearing payment pages must not be publicly cached. Test forwarded headers and generated HTTPS URLs behind the proxy.

## Files, backups and recovery

The current storage model has three parts:

| Data | Current location | Deployment requirement |
| --- | --- | --- |
| Issued document PDF archives and accounting records | MySQL | Include in database backup and restore validation |
| Supplier attachments and generated bulk payslip files | Private local storage | Preserve across releases; back up privately |
| School logos | Public local storage | Preserve across releases and run `storage:link` |

Use a persistent shared `storage/` directory across release directories on the single server. Back up private and public storage with client-side encryption. Object storage can receive backups through a backup tool without changing the application's active filesystem.

Server backups, external backup storage and an independent backup copy are **outside this hosting estimate**. No paid backup service is included in the proposed server subscription. Agree the backup destination, retention, permitted storage location and operating responsibilities separately before confirming the recovery targets below.

**Do not switch `FILESYSTEM_DISK=s3` as a deployment shortcut.** The ZIP builder and download controller use local filesystem paths, supplier attachments explicitly select the local disk, and the S3 filesystem adapter is not installed. Moving active files to object storage needs code changes and tests.

Laravel Cloud is a future managed-hosting alternative once these file paths and LMS networking are adapted. Its application filesystems are ephemeral and separate between replicas, so the current local-file workflow requires changes first. See [Laravel Cloud filesystem behaviour](https://laravel.com/cloud/docs/environments#filesystem).

Proposed recovery objectives, dependent on separately arranged backups and a timed restore rehearsal:

- **Recovery point:** database and durable uploaded files no more than 15 minutes behind. Take consistent database backups with the binary-log position or equivalent recovery metadata, enable binary logging, and continuously stream the logs off-server with a maximum verified lag of 15 minutes. Preserve every log needed to recover from the selected base backup. Run encrypted incremental file backups at least every 15 minutes and monitor completion and lag. Daily server snapshots alone do not meet this target.
- **Recovery time:** service restored within four hours after a server-loss incident. This is a target, not a provider guarantee.
- **Retention:** agree the backup retention policy separately, including the binary-log chain needed for the chosen point-in-time recovery window.
- **Recovery secrets:** preserve `APP_KEY` and recovery secrets separately; database backups alone cannot recover encrypted gateway/LMS credentials without the original key.
- **Verification:** monitor backups daily, inspect samples weekly, and perform a full isolated restore at least monthly. Check financial totals, archive hashes, attachments, roles and tenant boundaries.

Self-hosted MySQL does not include a managed recovery service. The operator must configure, monitor and test restoration from a consistent backup followed by binary-log replay. Do not treat server snapshots as a substitute for database-consistent backups; validate recovered financial totals and document archives. See [MySQL point-in-time recovery](https://dev.mysql.com/doc/refman/8.4/en/point-in-time-recovery.html).

## Estimated monthly budget

Prices checked on 30 November 2026. The estimate covers the production server and its IPv4 address. Amounts below are USD, before applicable taxes, payment transaction fees, exchange-rate charges, excess usage and administration labour.

| Item | Monthly amount | Basis |
| --- | --- | --- |
| Hetzner CPX32, Singapore: 4 vCPU / 8 GB / 160 GB | $57.99 | Published monthly price, excluding IPv4 and tax |
| Primary IPv4 address | $0.60 | Published monthly price, separately billed |
| **Estimated base total** | **$58.59** | Production server and one Primary IPv4 address |

MySQL uses the production server's resources and has no separate hosting charge. The implementation team's existing Forge account is excluded from the client's hosting costs. There is no staging-server charge. Existing SMTP is assumed to have no additional subscription cost; confirm any licensing or sending fees before launch. Use the client's existing domain or subdomain. Server backups, external backup storage, an independent backup copy, paid monitoring and domain registration have no allowance in this estimate; backup and monitoring arrangements are handled separately.

**Optional Postmark fallback adds $15/month**, bringing the base estimate to **$73.59/month**, before tax and overages. It is not included in the $58.59 base total.

Pricing sources: [Hetzner regional price schedule](https://docs.hetzner.com/general/infrastructure-and-availability/price-adjustment/), [Primary IPv4](https://docs.hetzner.com/general/infrastructure-and-availability/ipv4-pricing/), and [optional Postmark](https://postmarkapp.com/pricing). Reconfirm prices, billing currency, plan availability and taxes at purchase.

Using **₱60 per US$1 solely as a budgeting assumption**, the base estimate is approximately **₱3,515/month** before taxes and usage charges. Optional Postmark adds ₱900/month, making the estimate approximately **₱4,415/month**. This is not a live exchange-rate quote. Existing LMS hosting, new VPN/network services, business mailboxes, HA infrastructure and implementation/support work are additional if needed.

A lower-cost pilot can use a **Hetzner CPX22 in Singapore: 2 vCPU / 4 GB / 80 GB**, with MySQL and Redis colocated and one or two workers. Its listed server price is $30.99/month, or **$31.59/month including IPv4**, before taxes and usage. The same exclusions and existing Forge/SMTP assumptions apply, and no staging server is included. It has less memory for the shared database and background jobs. Retain the recommended 8 GB server for the proposed launch workload unless capacity tests justify downsizing.

## Release procedure and acceptance

Prepare a reviewed release revision and validate it in an isolated test environment before production. No dedicated staging server is provisioned or billed. Build using locked Composer/npm dependencies, run the application checks and tests, and build assets/Wayfinder bindings before frontend type checks. Install production dependencies without development packages. Keep test credentials, synthetic data and payment mode isolated from production.

For production, take and verify a recovery checkpoint, preserve the existing `APP_KEY`, and rehearse incremental migrations/backfills. Use an atomic release deployment with persistent storage. Run approved additive migrations and only the explicitly required reference seeders; never run demo seeders or destructive migration/reset commands. Rebuild configuration/routes/views, verify the public storage link, and restart Horizon gracefully. Drain incompatible queued payloads before replacing code; do not delete queued work to make deployment easier.

Retain the prior release for application rollback only where it remains compatible with the migrated schema. Financial-data recovery requires a reconciled recovery or roll-forward plan, not an automatic schema rollback. No reference LMS dump is to be imported as part of deployment.

Set `APP_ENV=production`, `APP_DEBUG=false`, the correct HTTPS `APP_URL`, Redis queue/cache/session drivers, `SESSION_SECURE_COOKIE=true`, and `SESSION_SAME_SITE=lax`. Configure real mail and database credentials through protected environment settings. Limit SSH to authorised operators and protect Horizon with its application access gate. Patch the server and keep secrets and financial details out of logs.

The release is ready only after the following evidence is recorded:

- Reviewed release passes hosted CI. The current project plan still records missing synthetic LMS fixtures for CI and outstanding dependency-advisory remediation; these remain release work.
- Migrations and backfills preserve reconciled counts, balances, currency and organisation ownership on representative nonproduction data.
- Login, school switching, approval separation, posted-record immutability and cross-tenant access checks pass.
- A full payroll run, PDF ZIP and Excel exports complete at the expected launch size. Existing project budgets include 100-employee payroll under two minutes and 100-payslip PDF generation under five minutes; test the larger assumed workload explicitly.
- Scheduler, queue restart, email delivery, private attachments, archived documents and payment webhook/reconciliation exercises pass on the target infrastructure.
- Recovery rehearsal meets the agreed recovery point and time, including both database and local files.
- Uptime, failed jobs, overdue scheduled work, database/storage capacity, mail failures and webhook failures alert a named operator. `/up` checks application boot; monitor database, LMS, queue and mail health separately.
- Finance/HR accept the documents and workflows, the hosting region and merchant accounts are confirmed, and the client authorises cutover under the existing rollout gate.

Scale based on measured sustained CPU/memory pressure, database latency, growing queue delay and restore duration. Split workers or add application replicas only after shared-file access and Redis coordination are ready.

## Repository evidence

The deployment-specific conclusions above are grounded in the current working tree:

- [Runtime dependencies](../composer.json), [frontend build](../package.json), and [CI configuration](../.github/workflows/ci.yml).
- [Database connections](../config/database.php), [queue settings](../config/queue.php), [Horizon](../config/horizon.php), and [scheduled commands](../routes/console.php).
- [PayMongo driver](../app/Services/Payments/PayMongoGateway.php), [Stripe driver](../app/Services/Payments/StripeGateway.php), and [tenant hostname resolution](../app/Multitenancy/Finders/SchoolTenantFinder.php).
- [Database document archives](../app/Services/Documents/DocumentArchiveStore.php), [private attachments](../app/Services/Accounting/InvoiceAttachments.php), and [local ZIP creation](../app/Actions/Payroll/BuildBulkPayslipsZipAction.php).
- [Project rollout gates](../rules/PLAN.md) and [client-request acceptance record](improvement/payroll-accounting-client-requests.md).

This specification does not provision services or change application behaviour. Capacity and recovery objectives become acceptance evidence only after target-environment tests.
