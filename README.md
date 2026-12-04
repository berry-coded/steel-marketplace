# Steel Marketplace OS

A standalone WordPress/WooCommerce extension for a steel buying and selling marketplace. Working name: Steel Marketplace. WCFM, Dokan, and B2BKing are functional references, not dependencies. No third-party plugin source has been copied.

## Current implementation

Version 0.2.0 is a development foundation, not a functioning multi-vendor marketplace. It includes the original steel specification fields and storefront tab, plus buyer/seller onboarding, private company profile editing, a seller dashboard shell, and an administrator supplier-review screen. Product specification saves use WooCommerce CRUD; onboarding uses authenticated WordPress users, nonces, a field allowlist, and escaped output.

Install the `steel-marketplace` directory into `wp-content/plugins` on a development WordPress installation with WooCommerce active, then activate Steel Marketplace. Edit a product, open **Product data → Steel specifications**, save, and inspect its storefront page. The declared WordPress/PHP minimums are initial targets, not a verified compatibility matrix.

No PHP executable, WordPress installation, or WooCommerce runtime is available in this workspace. PHP 7.4 syntax has been checked with the `php-parser` JavaScript parser; this does not replace PHP execution or WordPress integration tests. Block product templates, the new product editor, and per-variation specifications are not implemented. Do not deploy to production yet.

### Try onboarding on a development WordPress site

1. Activate the plugin with WooCommerce active. New roles are created with only the `read` capability; no seller receives product-editing or administrator capabilities.
2. Enable registration on WooCommerce's My Account page under **WooCommerce → Settings → Accounts & Privacy**. The plugin uses WooCommerce registration, password handling, and login. It does not change registration settings automatically.
3. Register and sign in as a customer. The My Account dashboard displays onboarding. Choose buyer or seller, then enter company, contact, country, and steel interests. Sellers also provide supplier type and destinations served. Country selection is worldwide, independently of store shipping restrictions.
4. Seller submissions enter **Awaiting review**. An administrator opens **Users → Steel suppliers** to approve, request changes, or suspend a supplier. Feedback is visible on the seller dashboard. A suspended seller must be returned to **Changes requested**, resubmit, and undergo review before approval.
5. Sellers see their application status and can correct their profile. Saving seller profile changes submits it for review again. Buyers can update their own company information. Existing marketplace accounts cannot self-switch account type; staff accounts are not converted.

Optional: place `[steel_marketplace_account]` on a separate page to show the same onboarding/dashboard. Do not add it alongside the WooCommerce My Account shortcode on the same page, which already renders it. Exclude account/onboarding pages from public page caching.

Membership assignment and verification workflows are not implemented: the dashboard explicitly shows both as unassigned/unrecorded. Approval is not verification. Product management, statistics, RFQs, messaging, and supplier discovery remain future modules; the dashboard does not show invented metrics. Company profiles are private in this version. Verification documents and billing are not collected.

The ownership guard is provided for future modules; those modules must load the resource's owner on the server and call the guard. It does not automatically secure third-party vendor plugins. Roles and company data are preserved on deactivation; automated erasure/export and multisite network activation support are not yet implemented. Use a single-site development install.

Review tokens reject forms whose profile/status snapshot has changed. Submissions and reviews for the same user are serialized using MySQL/MariaDB connection-scoped named locks; failures to obtain a lock reject the write. Validate `GET_LOCK`/`RELEASE_LOCK` support and connection affinity on the target host, especially with database proxies. These locks cover this plugin's handlers, not external code editing user metadata. The writes are not a transactional unit: database-failure recovery and a complete audit trail remain production requirements. Current review metadata records only the latest decision.

## Confirmed product scope

- China launch with international sourcing: buyers can source from suppliers in any country. Do not restrict supplier eligibility or directory results to China.
- Two marketplace account types: buyer and seller. WordPress administrators operate the platform separately.
- Buyer and seller onboarding, seller company profiles, and a seller dashboard with statistics.
- Direct buyer–seller messaging, including enquiries before an RFQ exists.
- Seller tiers unlock progressively more perks and more detailed analytics. Tier names, prices, limits, and billing model remain undecided.
- Agreed: membership tier and supplier verification are independent. Payment or a tier upgrade never automatically grants a verification badge. Badges identify checks actually passed; a basic-tier seller may be verified and a premium-tier seller may be unverified. Verification may be a paid service or included in a membership, but the badge still requires passing the checks. Verification pricing and the required checks remain undecided.
- Public supplier profiles with that supplier's products, and a filterable vendor directory.
- RFQs for the first release; both RFQs and direct purchasing in the longer-term product.

These requirements describe the target product; only the subset listed under Current implementation exists in version 0.2.0.

## Proposed first release

1. Separate buyer and seller onboarding; supplier applications and administrator approval; company profiles; explicit ownership and access controls for every supplier resource.
2. Structured steel catalogue: forms, grades, standards, dimensions and tolerances, finish, stock location, minimum quantities, and explicit sales units. Distinguish theoretical from actual weight. Current free-text fields are a prototype, not the final searchable schema.
3. Searchable supplier directory and individual supplier storefronts showing only that supplier's published products.
4. Direct buyer–seller conversations, with optional product or RFQ context, unread indicators, notifications, and reporting/blocking.
5. Buyer RFQs with line items, delivery destination and requested date; invite approved suppliers; isolate supplier replies from competitors.
6. Versioned quotes with currency, quantity, unit price, freight, tax treatment, lead time, validity, and payment terms. Compare landed totals only when all costs are available. Track buyer selection and enquiry outcomes without requiring checkout in the first release.
7. Configurable seller tiers with server-enforced feature entitlements and usage limits; seller dashboards that expose the appropriate analytics for the active tier.

### Onboarding and account boundaries

Buyer onboarding collects contact and company details, country, and sourcing interests. Seller onboarding collects company identity, location, supplier type, steel categories, export destinations, and supporting verification information. Proposed seller lifecycle: draft → submitted → approved or changes requested → suspended when necessary. Approval and verification are separate from commercial tier membership.

The ability for one person to operate both account types is undecided. Do not silently grant seller capabilities to buyers. Sellers manage only their company, listings, quotes, conversations, and analytics. Pending and suspended suppliers must not appear as active suppliers in discovery.

### Supplier discovery

Proposed directory filters: country/region, supplier type (mill, distributor, fabricator), steel product category, grades/standards, verification status, and destination served. Product-derived filters must match published products owned by the returned supplier. Use pagination and indexed queries; never load the entire catalogue to filter it in the browser.

Supplier profiles show company information, location, capabilities, verification details, and their product catalogue, with **Contact supplier** and **Request quote** actions. Supplier-specific product search must always retain the supplier ownership constraint. Paid placement, if introduced, should be labelled; paid membership must not imply verification.

### Messaging

Use private conversation and message records with explicit participants. Check participant access on every read, send, attachment download, and notification action. Support messages initiated from a supplier profile, product, or RFQ. Each supplier's RFQ discussion remains private from competing suppliers. Provide pagination, unread counts, spam rate limits, and report/block controls. Attachments require private storage/access checks, size/type validation, and a retention policy before being enabled.

Start with text messages and in-app/email notifications; real-time delivery, translation, and attachments are optional later increments. Email delivery is an implementation feature, not authorization to send messages during development.

### Seller tiers and dashboards

Model tiers as configurable entitlements rather than hard-coded role names. Candidate perks include listing limits, storefront customization, RFQ access limits, additional team seats, and analytics depth. Final packaging requires a product decision; no prices or tier names have been committed.

Proposed analytics progression:

- Basic: published listings, incoming enquiries, open RFQs, quotes sent, and response times.
- Intermediate: profile/product views, enquiry conversion, product performance, and date comparisons.
- Advanced: source and country trends, quote funnel analysis, longer history, and exports.

Define metrics before implementation: an enquiry is a new buyer conversation, not every message; response time measures the first seller reply to a buyer enquiry; enquiry conversion needs an explicit view/session denominator. Filter bots and duplicate events, show timezone and reporting period, and avoid identifying individual visitors in analytics. Do not report revenue from accepted quotes as paid revenue during the RFQ-only phase.

Enforce entitlements on APIs and exports as well as dashboard navigation. Specify expiry, upgrades, downgrades, and over-limit behavior; preserve existing business records on downgrade. Aggregate analytics asynchronously instead of scanning message/event histories on dashboard requests.

## Later modules

Direct purchasing and quote-to-order conversion using a frozen commercial snapshot, expiry/availability checks, and idempotency; supplier fulfilment tracking; an auditable commission ledger; automated tier billing if memberships are paid; company buyer teams and approvals; customer-specific and volume pricing; credit terms; private mill certificates and inspection documents; freight integrations; dispute workflows; and migration adapters for existing marketplaces. Document uploads need access control and file validation before release. No escrow or automatic payouts are assumed.

## Engineering direction

Keep modules independently enabled and avoid global frontend assets. Reuse WooCommerce products, taxes, checkout, and order APIs. Use dedicated indexed tables for RFQs, quote revisions, supplier ownership, and ledger records as those modules are built; include schema migrations and explicit retention behavior. Use decimal-safe money calculations and explicit units. Benchmark representative catalogue and quote volumes before making efficiency claims.

All supplier-facing APIs must enforce server-side ownership checks. Verify concurrent acceptance, stale prices, quote expiry, duplicate requests, and cross-supplier access before payments go live. Declare HPOS and checkout compatibility only after relevant integration validation.

## Decisions pending

- Launch languages, supported quote currencies, and cross-border delivery terms.
- Operator-owned marketplace versus a plugin distributed to other marketplace operators.
- Seller tier names, entitlements, limits, prices, and whether membership is paid, earned, or a combination.
- Whether one person may hold both buyer and seller accounts.
- Platform commission, supplier subscriptions, or another commercial model.
- Payment recipient, settlement responsibility, freight ownership, and tax treatment.

## Verification checklist for the current foundation

The standalone policy suite is `php tests/account-policy-test.php`. It covers allowed review transitions, suspension, account conversion eligibility, and cross-supplier ownership. It has not been executed here because PHP is unavailable. It does not replace the integration checks below.

- With WooCommerce inactive, confirm a clear dependency notice and no fatal error.
- Save each specification, reload, and verify the storefront values.
- Clear every field and confirm the storefront tab disappears.
- Submit markup and confirm it cannot execute on either editor or storefront.
- Confirm missing/invalid nonces and unauthorized accounts cannot update specifications.
- Confirm ordinary WooCommerce product edits still save correctly.
- Register separate buyer and seller users through WooCommerce; verify country options include China and international suppliers.
- Complete onboarding with Chinese company names and confirm Unicode field limits work.
- Confirm arbitrary role, status, tier, verification, and target-user fields in requests have no effect.
- Confirm administrators and shop managers cannot self-convert through onboarding.
- Request changes, resubmit, approve, and suspend; verify seller feedback and editing restrictions at each step.
- Open a review form, change the supplier profile in another session, then confirm the stale review is rejected.
- Race profile saves with suspension/review requests and verify locks prevent suspension bypass or approval of unreviewed content. Confirm lock failures fail closed and locks release after both success and validation errors.
- Confirm an approved seller profile edit returns the application to review.
- Verify anonymous requests, missing/invalid nonces, and non-administrator review requests are rejected.
- Verify the supplier list paginates beyond 20 applications and profile contents are escaped.

Development references: [WordPress input/output security](https://developer.wordpress.org/plugins/wordpress-org/common-issues/) and [WooCommerce extension compatibility](https://developer.woocommerce.com/docs/best-practices/compatibility).
