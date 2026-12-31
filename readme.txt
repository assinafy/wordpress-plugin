=== Assinafy ===
Contributors: assinafy
Tags: electronic-signature, signature, pdf, contracts, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.14.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send PDFs for electronic signature with Assinafy, follow every signer from wp-admin, and download the certified file when it is signed.

== Description ==

Assinafy connects your WordPress site to the Assinafy electronic signature service. Choose a PDF you have already uploaded, name the people who must sign it, and send it for signature without leaving the admin. Each request stays on record inside WordPress, and its status is kept current until the document is signed and certified.

An Assinafy account is required. Connect your production workspace with OAuth from the settings screen. Existing API keys continue to work, and the sandbox still uses an API key.

= What it does =

* Send any PDF in the media library for signature, with a message and a deadline.
* Invite signers by name and email in the admin. The send hook also supports WhatsApp and existing workspace contacts.
* Control the order: signers sharing a number are invited together, a higher number waits for every lower number to sign.
* Track each request as its own record under **Assinafy &rarr; Documents**, with a status badge and a per-signer progress line.
* Copy a signing link when Assinafy provides one for the current step. Embedded and WhatsApp-only signers have no copyable link.
* Resend an invitation, move the deadline, rename the document before it is sent, or cancel the request.
* Download the original PDF, the signed PDF, the signature certificate page, the PAdES file and the complete bundle. Downloads are proxied through WordPress behind a capability check, so no Assinafy URL is ever exposed to a browser.
* Keep status current automatically: Assinafy can notify this site over a webhook, and an hourly background job reconciles anything a webhook missed.
* Three roles' worth of access control: separate capabilities to send, to manage and to view signature requests.
* Optional WooCommerce integration: attach a PDF to a product and the customer is asked to sign it when their order is completed. The order gets a note either way.
* The optional Elementor Pro Forms action sends an existing local PDF using the mapped name and email.
* WP-CLI supports `wp assinafy status`, `send`, `sync`, `webhook` and `contract`.
* Privacy tools: the WordPress personal data exporter reports a person's signature requests, and the eraser redacts their name, address and signing link while retaining the signature evidence.

= Form integrations =

The source repository also contains separate development add-ons for Gravity Forms, Contact Form 7 and WPForms. They are not bundled in this core ZIP. Each provides an existing-PDF workflow; none generates contracts or requires payment. CF7 and WPForms Lite have real-host tests. Gravity Forms, Elementor Pro and WPForms Pro still require licensed-host validation. See README.en.md and docs/integrations.en.md in that repository for exact scope and setup.

= Sending from your own code =

Any form plugin, theme or custom integration can send a document by firing one action:

`do_action( 'assinafy_send_document', array(
    'attachment_id' => 123,
    'signers'       => array( array( 'name' => 'Jane Doe', 'email' => 'jane@example.com' ) ),
) );`

Use `assinafy_send_document_async` for the same thing on a scheduled event. Status changes fire `assinafy_document_status_changed`, plus `assinafy_document_certificated`, `_rejected`, `_expired` and `_failed`.

= Verification methods =

Assinafy offers four, and a signer uses one of them:

* **Email** (the default) &mdash; the signer receives a one-time code by email. No credits.
* **WhatsApp** &mdash; the code arrives over WhatsApp. Requires a phone number and a paid Assinafy plan.
* **Digital certificate** &mdash; the signer signs with their own ICP-Brasil certificate. Requires a virtual assignment, the Digital Certificate feature on the Assinafy account, and the signer must be alone in their signing step. Collect certificate requests are rejected before they can be charged or invited. The SDK also supports templates without placed signer fields; templates with placed fields are rejected by the API. The signer requires a valid CPF or CNPJ.
* **Biometric** &mdash; `IdDocumentFaceMatchBasic` uses government ID photos and a liveness check on Assinafy's hosted page with explicit signer consent. Requires the account feature and an existing signer with a valid CPF. Certification waits for account approval if identity review is required.

The send screen and WP-CLI send command use email verification. All four methods are available to code that calls the `assinafy_send_document` action or shared send service. DigitalCertificate covers A1 and A3. Certificates and biometric verification allow either Email or WhatsApp notifications.

Assinafy hosts the signing page. The bundled SDK can open it in an iframe for embedded Email or WhatsApp signers. Creating a single-use session requires a registered origin and an API key or user session.

The SDK also supports envelopes, prior approval and changes of signer on eligible plans. Include reviewers in both the estimate and the assignment. Signing starts after every reviewer approves. A verified signer may transfer eligible documents once if the sender allows it. The original sender can preview the cost of a replacement before confirming it.

= Contract tracking =

Open Assinafy, Contracts to list workspace contracts or enter a document ID. The Manage contract link on a local document keeps its workspace binding. Contract controls require assinafy_manage; edits, renewals and termination require a plan with contract tracking.

Save counterparty details, value/currency, start/end dates, automatic renewal, renewal months and notice days. Blank form fields clear their current values. Each existing contract write includes its revision; reload after a conflict. Renewal sends the current term so repeating a request cannot renew twice. Termination stops lifecycle alerts without changing the signed PDF.

Link a new document as an amendment, renewal or termination of an existing contract. View its proposed value/date and related documents; a pending link can be removed. Assinafy applies changes after certification. Advanced metadata, external references and all six contract methods are available through the SDK and wp assinafy contract.

OAuth uses documents:read and documents:write, already requested by the plugin. Contract state is read from Assinafy rather than copied into local WordPress records.

== Installation ==

1. In wp-admin go to **Plugins &rarr; Add New**, search for Assinafy, then install and activate. To install manually, upload the plugin folder to `wp-content/plugins/` and activate it from the Plugins screen.
2. Create a free account at assinafy.com.br and use an HTTPS WordPress admin page.
3. In wp-admin open **Assinafy &rarr; Settings**, choose Production, and press **Connect Assinafy**. Approve access in the new tab, then copy the displayed code into the original WordPress settings tab within 60 seconds. The plugin selects the workspace you approved.
4. For Sandbox, choose Sandbox and enter its account id and API key. Existing production API-key connections continue to work until you connect with OAuth.
5. Press **Register this site with Assinafy** to receive status updates over a webhook. This is optional: status is reconciled hourly regardless.
6. Set a default deadline and an optional default message, and choose which capability is allowed to send.

Activation grants administrators all three Assinafy capabilities, editors send and view, and authors view; registers the Documents post type; generates the webhook token; and schedules the hourly reconcile job. Nothing is deleted on deactivation.

For a legacy or sandbox API-key connection, you may define credentials in `wp-config.php`:

`define( 'ASSINAFY_ACCOUNT_ID', '...' );
define( 'ASSINAFY_API_KEY', '...' );`

Otherwise the API key is stored encrypted, and the settings field never renders it back to the browser. OAuth access and refresh tokens are also encrypted in WordPress; you can disconnect from the settings screen.
New stored credentials require unique WordPress security keys and salts in `wp-config.php`, or a random `ASSINAFY_ENCRYPTION_KEY` constant. WordPress-generated database salts alone cannot protect credentials in a database backup. Existing credentials remain readable; if you add a new encryption key, reconnect Assinafy or re-enter the API key.
If the site sends HTTP requests through a proxy (`WP_PROXY_HOST` in `wp-config.php`), Assinafy requests need the PHP cURL extension: without it, WordPress cannot carry HTTPS through the proxy securely, so the plugin refuses the request. Enable cURL, or add `api.assinafy.com.br` (and `sandbox.assinafy.com.br` for Sandbox) to `WP_PROXY_BYPASS_HOSTS`.

== Frequently Asked Questions ==

= Do I need an Assinafy account? =

Yes. Connect your production workspace with OAuth, or use an API key for Sandbox or an existing legacy connection. Assinafy has a free plan.

= Can I try it without spending a document? =

Yes. Set the environment to Sandbox. Sandbox documents have no legal effect and are billed separately from your plan.

= Where do people actually sign? =

On Assinafy's hosted signing pages. The plugin sends the invitation and shows you the link; it cannot sign on anyone's behalf and cannot read past the signer's one-time code.

= Do I have to set up webhooks? =

No. An hourly job re-checks every open document. The webhook only makes the update immediate.

= Is the webhook endpoint secure? =

The endpoint carries a 32-character secret token generated for this site, compared in constant time. Registration stores the Standard Webhooks signing secret returned on creation, including for OAuth connections. API-key sites can also retrieve it later. With a secret configured, unsigned, stale or unverifiable deliveries are refused. OAuth cannot re-read a lost secret: register the site again to rotate it. A delivery never writes state from its body: the plugin re-fetches the document from the API.

= Does it need WooCommerce? =

No. The WooCommerce tab only appears when WooCommerce is active.

= How do I send more than one document per order? =

Each product carries its own PDF. The plugin records what it already sent per order and per file, so re-completing an order does not send the same document twice.

= Where is the signed PDF stored? =

In your Assinafy account. WordPress stores the identifiers and streams the file on demand through its own download handler, which refuses any file not listed on the document record.

= What does it cost to send? =

One document from your Assinafy plan allowance. Email invitations cost no credits; WhatsApp pricing depends on the plan and a digital-certificate signature costs 0.45 credits in addition to notification cost. Biometric pricing comes from the account's estimate. The plugin estimates after upload and before requesting signatures; if the balance is short, the uploaded PDF remains available and no assignment is created.

== External services ==

This plugin connects to the Assinafy electronic signature service, which is where documents are uploaded, signed, certified and stored. It is required for the plugin to do anything.

API requests use one of two hosts, chosen by the Environment setting:

* `api.assinafy.com.br` &mdash; Production. Real, legally effective signatures.
* `sandbox.assinafy.com.br` &mdash; Sandbox. Test signatures with no legal effect.

Production OAuth connection opens `auth.assinafy.com.br` for consent. A new tab first visits `integrations.assinafy.com.br/wordpress/oauth-start` with the public client ID, requested permissions, random state and PKCE challenge. Assinafy sends a short-lived authorization code to `integrations.assinafy.com.br/wordpress/oauth-callback`. That page validates the browser session, state and issuer, then shows the code for the admin to copy into the original WordPress settings tab. It does not forward the code to a site or receive the PKCE verifier, access token or refresh token. The plugin exchanges the code directly with `api.assinafy.com.br` using the verifier stored on this WordPress site. WordPress stores both tokens encrypted and renews them as needed. Each renewal is valid for another 30 days, so you only reconnect after 30 days without one, when Assinafy rejects the connection, or when a renewal was interrupted after leaving the site: a refresh token Assinafy may have retired is never sent again.

Production API requests use `Authorization: Bearer` after OAuth connection. Existing API-key connections and Sandbox requests use `X-Api-Key`. The signer-side token route needs neither credential.
Disconnect, and deleting the plugin with "Delete data on uninstall" enabled, revoke the connection at `api.assinafy.com.br` and remove this site's OAuth tokens even if remote revocation fails. In that case, revoke the app in Assinafy Connected Apps. Both wait for a renewal in progress, so the latest token is the one revoked; Disconnect asks you to try again shortly.

What is sent, and when:

* **Testing the connection, or registering the webhook** (when you press either button): your account id. Registering also sends this site's webhook URL and the site administrator email, which receives delivery failure alerts.
* **Pricing a request** (immediately before a send): the number of signers and the verification method chosen for each. No file and no personal data.
* **Sending a document for signature** (when you press Send, when a WooCommerce order is completed, when an enabled form adapter processes an eligible submission, or when the `assinafy_send_document` action fires): the PDF file, the document name, and for every signer their full name, email address and/or WhatsApp number, signing order, verification method, notification method, optional capacity and embedded signing preference, plus your optional message and the deadline.
* **Checking status** (hourly, on a webhook delivery, when you open a document, and on `wp assinafy sync`): the Assinafy document id.
* **Resending, moving a deadline, cancelling or renaming** (when you press the button): the Assinafy document or assignment id, and the new deadline or name.
* **Downloading a file** (when you press a download link): the Assinafy document id and the name of the file requested.

No site visitor data, no post content and no WordPress user account data leaves the site beyond the connection details above and what you enter or explicitly map into a signature request.

Assinafy delivers status notifications back to this site over the webhook endpoint, if you register one. Those deliveries are used only as a signal to re-check a document.

Service terms: [Terms of Use](https://www.assinafy.com.br/termos-de-uso) and [Privacy Policy](https://www.assinafy.com.br/politica-de-privacidade).

== Changelog ==

= 1.14.1 =

* Update the API request and response reference for current endpoint fields and errors.

= 1.14.0 =

* Repeat a send after a lost upload response without creating a second document or contact.
* Keep certificate verification on for Assinafy requests when another plugin turns it off for the site.
* Test an OAuth connection from the settings screen.
* Keep open signature requests out of the WordPress trash. Use Cancel, which also deletes the document in Assinafy.
* Reject a malformed webhook signing secret and keep the saved one.
* Use PHP SDK 3.7.0.

= 1.13.0 =

* Retry a signature request without creating or charging a second assignment when the first response is lost.
* Send again with the same request after Assinafy refuses an upload or the site cannot connect.
* Report an error instead of success when a repeated request belongs to a document in the trash.
* Save the signature request when a status refresh runs during sending.
* Use PHP SDK 3.6.0 with required signature images and paged signer document search.

= 1.12.0 =

* Use PHP SDK 3.5.0 to request approvals, transfer pending documents and replace a signer.
* Refresh document status after approvals, rejections and signer changes on subscribed endpoints.
* Stop an OAuth retry if the site connects to another workspace.
* Reject mismatched document and assignment responses before updating local records.

= 1.11.0 =

* Manage document retention and monthly plan email alerts through PHP SDK 3.4.0.
* Reject a company ID for biometric verification before uploading the PDF.

= 1.10.0 =
* Send a virtual assignment with two capacities for one existing contact or enable embedded signing for Email and WhatsApp through the send hook.
* Infer the notification channel when a signer supplies an empty list.
* Includes PHP SDK 3.3.0 with template team moves, tag usage counts and scroll confirmation.

= 1.9.0 =
* Includes PHP SDK 3.2.0 with teams, workspace identity and signer language preferences.
* Handles email delivery and opening events on subscribed webhook endpoints.
* Keeps the uploaded PDF for retry when the estimate lacks a valid balance decision.
* Checks WhatsApp numbers before sending and preserves local records when deletion is unconfirmed.

= 1.8.0 =
* Includes PHP SDK 3.1.0 with signer-authenticated automatic-reminder opt-out.
* Updates assignment reminder, copy-recipient and guarded document-deletion request documentation.
* Updates the complete REST and webhook request/response reference from the current API contract.

= 1.7.1 =
* Includes PHP SDK 3.0.1 with signer-authenticated document, render and field-validation requests isolated from workspace credentials.
* Refuses uploads safely when the current PHP request lacks enough memory to assemble the PDF body.
* Stops before assignment creation when cost estimation is unavailable, preserving the uploaded document for retry.
* Rejects ambiguous OAuth workspace discovery and stale contract mutations without a current revision.
* Refuses certificate and biometric sends before upload when the signer explicitly has no CPF/CNPJ.
* Prevents removed SDK login, password, MFA and API-key management operations from returning in release packages.
* Updates the complete REST and webhook request/response reference from the current API contract.
* Documents signer-authenticated document metadata and file delivery methods.

= 1.7.0 =
* Includes PHP SDK 3.0.0 with current document, envelope, contract, embedded-signing, scheduling and delivery APIs.
* Removes user sign-in, password, MFA and API-key management methods from the bundled SDK.
* Handles document expiry, signature reminder and signature delivery-failure webhook events.
* Updates the complete SDK and REST request/response references.

= 1.6.1 =
* Preserves backslashes in synchronized document names.
* Rejects invalid WooCommerce billing addresses without repairing them into another recipient.
* Reports malformed webhook registration responses.
* Restores local WordPress startup with js-yaml 4.

= 1.6.0 =
* Includes PHP SDK 2.9.2 with envelopes, embedded signing, certified-copy delivery and workspace notification APIs.
* Keeps workspace credentials off public signing, branding and download-token requests, and preserves explicit user tokens on authorization failures.
* Aligns date-only and timezone-free deadlines with the API's UTC behavior.
* Updates development dependencies and adds mobile browser coverage.

= 1.5.0 =
* Adds native contract tracking, lifecycle controls, amendment links and WP-CLI commands.
* Includes Assinafy PHP SDK 2.8.0 and contract lifecycle webhooks.
* Recovers OAuth webhook secrets and binds them to the endpoint and workspace.
* Prevents duplicate status notifications and unauthorized PDF selection through WooCommerce REST/imports.
* Keeps local credentials out of core and add-on archives.

= 1.4.2 =
* Requires virtual assignments for digital-certificate signers and rejects collect or template certificate requests before estimating cost or requesting signatures.
* Includes Assinafy PHP SDK 2.7.1.

= 1.4.1 =
* Prevents local document records from being used with a different Assinafy workspace or API environment.
* Keeps privacy erasure safe during synchronization and includes pending asynchronous sends in WordPress privacy tools.
* Prevents older API responses and local storage failures from silently corrupting document progress.
* Rejects duplicate resolved signers and reports failed local cleanup after remote cancellation.

= 1.4.0 =
* Adds biometric verification, Email/WhatsApp notifications for identity methods, and identity-review status updates.
* Stores signing secrets returned at webhook creation, including for OAuth, and refuses deliveries with an unreadable secret.
* Fixes workspace/signer authentication and protects foreign webhook endpoints from stale stored IDs.
* Includes Assinafy PHP SDK 2.7.0.

= 1.3.1 =
* Disconnecting OAuth after an interrupted token refresh again asks you to revoke the app in Assinafy Connected Apps, because that grant may still be active.

= 1.3.0 =
* Webhook deliveries are signed (Standard Webhooks): registration manages this site's own endpoint with signing enabled, and unsigned or stale deliveries are refused once a secret is configured — stored automatically on API-key sites, pasted from the Assinafy dashboard on OAuth sites.
* Registering the webhook no longer replaces another integration's endpoint; each site manages its own (accounts support up to three endpoints on paid plans).
* Updates the bundled Assinafy SDK to 2.6.2.
* The signature deadline must be at least one hour in the future, matching the API's rule.
* A rate-limited OAuth token refresh no longer disconnects the site.
* Fixes the rename action's availability, signer names in document activities, and the deletable-status fallback after an API outage.

= 1.2.1 =
* Security: updates development dependencies to fix the proxy-addr advisory.

= 1.2.0 =
* After a document is sent, the confirmation appears on its document screen.
* `wp assinafy webhook off` asks before stopping deliveries to an endpoint that belongs to another site or integration; `--yes` answers the prompt.
* WooCommerce orders whose personal data was erased are not sent for signature.
* Starting or completing an OAuth connection reports the specific reason OAuth is unavailable.
* Webhook documentation describes accounts with up to three endpoints on paid plans; the plugin manages the account's oldest endpoint.

= 1.1.3 =
* Fixes OAuth token requests, document sending, and signer validation.
* Includes complete SDK and API references.

= 1.1.2 =
* OAuth connections stay active while they are used: every refresh returns a refresh token valid for another 30 days, so a connection ends only after 30 days without a refresh.
* A refresh token that may already have been used is never sent again; the plugin asks you to reconnect instead. An API 401 refreshes once and resends the request.
* Disconnect and uninstall revoke the latest token, and uninstall revokes the connection before deleting it.
* Without cURL, requests to Assinafy use TLS 1.2 and are refused through an HTTP proxy that cannot tunnel HTTPS.
* Assinafy PHP SDK 2.4.2.

= 1.1.1 =
* The plugin's own HTTPS requests to Assinafy now require TLS 1.2 or newer; TLS 1.0 and 1.1 connections are refused. Other HTTP requests on the site are unchanged.

= 1.1.0 =
* Adds OAuth connection for production WordPress sites, with encrypted rotating tokens, a dedicated callback and disconnect control.
* Existing API-key connections continue to work; Sandbox still uses an API key.

= 1.0.1 =
* Translations are delivered as wordpress.org language packs.
* Fixes across sending, webhooks, multisite, privacy and WooCommerce. CHANGELOG.md has the full list.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.7.1 =
Security-hardens OAuth, contract mutations, identity signers and cost estimation. Requires PHP 8.2 or newer.

= 1.7.0 =
Updates the bundled SDK and webhook event catalog. Requires PHP 8.2 or newer.

= 1.6.1 =
Improves document name preservation, WooCommerce recipient validation and webhook registration errors.

= 1.6.0 =
Adds current SDK resources and fixes credential isolation and UTC deadlines. Requires PHP 8.2 or newer.

= 1.5.0 =
Adds contract tracking with the existing OAuth document scopes. Register the webhook again to enable contract events and recover a missing signing secret.

= 1.4.2 =
Prevents digital-certificate requests that the signer cannot complete from being estimated, charged or invited.

= 1.4.1 =
Protects document ownership and privacy state during account changes, concurrent synchronization and deferred sends.

= 1.4.0 =
Adds biometric verification and signed OAuth webhook registration. Register the site again if its signing secret is lost.

= 1.3.1 =
Restores the manual revocation notice when disconnecting OAuth after an interrupted token refresh.

= 1.2.1 =
Maintenance release with dependency security updates.

= 1.2.0 =
Shows the send confirmation on the document screen, protects other webhook endpoints from `webhook off`, and skips erased WooCommerce orders.

= 1.1.3 =
Improves OAuth token requests, document sending, and signer validation.

= 1.1.2 =
OAuth connections now renew with use instead of expiring 30 days after approval. Sites using a WordPress HTTP proxy without the PHP cURL extension must enable cURL or bypass the proxy for Assinafy.

= 1.1.1 =
Requests to Assinafy now require TLS 1.2 or newer.

= 1.1.0 =
Connect your production workspace through Assinafy OAuth. Existing API-key connections remain usable.

= 1.0.0 =
First release. Requires PHP 8.2, WordPress 6.8, and an Assinafy account with an API key.
