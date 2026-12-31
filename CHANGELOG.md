# Changelog

All notable changes to the Assinafy WordPress plugin are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.14.1] - 2026-12-31

### Documentation

- Update the API request and response reference for current endpoint fields and errors.

## [1.14.0] - 2026-12-29

### Added

- Bundle PHP SDK 3.7.0 with idempotency keys for document uploads and contact creation.
- Send an idempotency key kept by each site when uploading a PDF and creating a contact, so a retry after a lost response returns the first document and contact.
- Show **Test connection** for OAuth connections.
- Ask for confirmation before cancelling a request and deleting its document.
- Show document names in the contract list.

### Changed

- Keep open signature requests out of the native WordPress trash. Cancel deletes the document in Assinafy first; records that no longer sync can still be trashed.
- Require `assinafy_send` to edit a document record through WordPress's forms or XML-RPC. Viewing still needs only `assinafy_view`.
- Limit `wp assinafy contract list --per-page` to 50, the API maximum.

### Fixed

- Keep TLS certificate verification on for Assinafy requests when a site-wide filter disables it.
- Refuse Word and OpenDocument files passed as `file_path` before any request.
- Refuse deadlines after the latest date the API accepts before uploading.
- Report one result per send when a result listener throws.
- Keep the stored webhook signing secret when the submitted value is malformed.
- Revoke a first OAuth grant that cannot be stored.
- Create a new record when a send runs while another document is open on screen.
- Hide the WooCommerce **Signature** tab from users who cannot send documents.

## [1.13.0] - 2026-12-24

### Added

- Bundle PHP SDK 3.6.0 with assignment idempotency keys, required signature images, signer document search filters and the signer email failure alert.
- Send the durable request key as `Idempotency-Key` when creating an assignment, so a retry after a lost response returns the same assignment without a second charge.

### Fixed

- Allow the same request key to upload again after Assinafy refuses the upload or the request never leaves the site. Uploads with an unknown outcome stay blocked.
- Return `assinafy_document_trashed` when a repeated request key belongs to a trashed record.
- Save the assignment when a webhook or scheduled refresh updates the record during a send.
- Offer cancellation during identity review when the status list is unavailable.
- Remove every plugin lock when the site opts in to data deletion on uninstall.

## [1.12.0] - 2026-12-22

### Added

- Bundle PHP SDK 3.5.0 for approval requests, participant roles, signer handoff and sender replacement.
- Subscribe to approval and signer transfer events when the workspace offers them.

### Fixed

- Keep workspace credentials off participant workflow, approval and handoff requests.
- Stop OAuth retries when the connected workspace changes.
- Reject identifiers with trailing line breaks and responses for another workspace or document.

## [1.11.0] - 2026-12-18

### Added

- Bundle PHP SDK 3.4.0 for document retention, restoration and monthly plan email preferences.

### Fixed

- Reject a signer with a CNPJ before uploading a PDF for biometric verification. Digital certificates still support a CPF or CNPJ.

## [1.10.0] - 2026-12-17

### Added

- Support embedded Email and WhatsApp signers and two distinct signing capacities for an existing contact through the document send hook.
- Bundle PHP SDK 3.3.0 with template team moves, workspace MFA policy, tag usage counts and scroll confirmation.

### Fixed

- Infer a matching notification channel for empty notification lists and reject invalid signing options before uploading a PDF.

## [1.9.0] - 2026-12-12

### Added

- Bundle PHP SDK 3.2.0 with team management, workspace identity, signer language preferences and guarded document deletion.
- Refresh the document when subscribed webhooks report email delivery or opening.

### Fixed

- Require an explicit balance decision before creating a signature assignment. An incomplete estimate leaves the upload available for retry.
- Reject malformed phone numbers and stop WhatsApp sends when the contact found by email has a different or missing number.
- Keep the local document when Assinafy cannot confirm deletion, including when a team limits access.

## [1.8.0] - 2026-12-08

### Added

- Expose signer-authenticated automatic-reminder opt-out through the bundled PHP SDK.

### Changed

- Bundle PHP SDK 3.1.0 and document assignment reminders, copy recipients and guarded document deletion.
- Update the local WordPress test harness and browser runner to their current supported releases, and validate WordPress 7.2.
- Refresh the complete REST and webhook request/response reference from the current API contract.

## [1.7.1] - 2026-12-03

### Fixed

- Stop before assignment creation when cost estimation is unavailable, preserving the uploaded document for retry.
- Reject ambiguous OAuth workspace discovery and require revisions on every existing-contract mutation.
- Refuse certificate and biometric sends before upload when the existing signer explicitly has no CPF/CNPJ.
- Keep workspace credentials off signer-authenticated document, render and field-validation requests.
- Refuse a PDF upload recoverably when the current PHP request cannot assemble its multipart body safely.

### Changed

- Recheck a contract 404 before creating terms or a first relationship, and gate sensitive SDK surface changes in tests.
- Require Node.js 24.18.0 or newer for the current development dependencies and pin that version in browser CI.
- Bundle PHP SDK 3.0.1 and document its signer-authenticated document delivery methods.
- Refresh the complete REST and webhook request/response reference from the current API contract.

## [1.7.0] - 2026-11-30

### Added

- Handle document expiry, signature reminder and signature delivery-failure webhook events.

### Changed

- Bundle PHP SDK 3.0.0 with current document, envelope, contract, embedded-signing, scheduling and delivery APIs.
- Remove user sign-in, password, MFA and API-key management methods from the bundled SDK.
- Refresh the complete SDK and REST request/response references.

## [1.6.1] - 2026-11-24

### Fixed

- Preserve literal backslashes in synchronized document names.
- Reject invalid WooCommerce billing addresses without changing the intended recipient.
- Report malformed webhook registration responses before claiming success.
- Restore local WordPress startup with js-yaml 4.

### Changed

- Refresh REST payload documentation for production and staging and correct SDK method signatures.

## [1.6.0] - 2026-11-11

### Added

- Bundle PHP SDK 2.9.2 with envelopes, embedded signing, certified-copy delivery, branding, usage and notification policy resources.
- Run native admin browser workflows on desktop and mobile viewports.

### Fixed

- Suppress workspace credentials on public signing, branding and download-token requests.
- Refresh only the configured OAuth token, preserving explicit per-request user credentials on 401 responses.
- Interpret date-only deadlines as 23:59 UTC and timezone-free datetimes as UTC before expiry validation.
- Disable Contact Form 7 workflows whose PDF file is missing or unreadable.

### Changed

- Update development dependencies with security fixes and require Node.js 22.13.0 or newer.
- Keep concise setup and document flows in the README files, with full guides and current REST/SDK payload references under docs.

## [1.5.0] - 2026-10-28

### Added

- Track workspace contracts in the native admin: terms, renewal, termination, amendment links and related documents.
- Expose all six contract methods through `wp assinafy contract` and support contract lifecycle webhooks.

### Changed

- Bundle Assinafy PHP SDK 2.8.0, including certificate templates without placed signer fields.
- Update development harness dependencies with security fixes.
- Recover missing OAuth webhook secrets by rotation and bind stored secrets to their endpoint, workspace and environment.

### Fixed

- Prevent stale document responses from announcing duplicate status transitions.
- Check PDF read permission for WooCommerce REST and import configuration changes.
- Report incomplete CF7 and WPForms receipt storage without interrupting accepted submissions.
- Report this site's webhook state in WP-CLI and hide deadline edits on closed documents.
- Exclude local credentials from core and add-on archives.

## [1.4.2] - 2026-10-19

### Fixed

- Require virtual assignments for digital-certificate signers before estimating cost or
  requesting signatures, and reject template certificate requests whose method cannot be known.

## [1.4.1] - 2026-10-16

### Fixed

- Bind local document mirrors to their Assinafy workspace and API environment before remote
  synchronization, actions or downloads, without blocking the active workspace's reconcile queue.
- Serialize projection writes, reject older API snapshots and report failed local metadata/title
  writes instead of returning a corrupt success.
- Keep privacy erasure safe during concurrent synchronization, export and cancel matching deferred
  sends, and stop caching remote activity payloads in WordPress.
- Reject signer rows that resolve to the same remote contact, validate sends before OAuth/client
  construction, and report a local trash failure after remote cancellation.

## [1.4.0] - 2026-10-16

### Added

- Biometric verification (`IdDocumentFaceMatchBasic`) through the shared send service, with Email or WhatsApp notifications, identity-review events and an awaiting-review status.

### Fixed

- Store webhook signing secrets returned on creation for OAuth and API-key connections, and report secret-storage failures.
- Refuse webhook deliveries when the configured signing secret cannot be decrypted.
- Preserve workspace authentication for signer document lists and keep workspace credentials off signer-facing biometric routes.
- Infer Email or WhatsApp verification when a signer supplies only its notification channel.
- Resolve the site's current webhook endpoint before disabling deliveries, so stale endpoint IDs cannot disable another integration.

### Changed

- Bundle Assinafy PHP SDK 2.7.0 and update its method and REST payload references.
- Update development harness dependencies with security fixes.

## [1.3.1] - 2026-10-12

### Fixed

- Disconnecting OAuth after an interrupted token refresh again reports that revocation is unconfirmed and asks the administrator to revoke the app in Assinafy Connected Apps, because the rotated grant may still be active.

## [1.3.0] - 2026-10-12

### Added

- Webhook deliveries are signed following the Standard Webhooks specification. Registration creates or updates this site's own webhook endpoint with signing enabled, and an unsigned, badly signed or stale delivery is refused once a signing secret is configured. API-key sites store the endpoint's secret automatically; OAuth sites paste it from the Assinafy dashboard into the new encrypted Signing secret field.
- Every site manages its own webhook endpoint — an account has one, or up to three on paid plans — so registering no longer replaces another integration's endpoint, and `wp assinafy webhook status` lists every endpoint on the account.
- Brazilian Portuguese translations for the new settings strings.

### Changed

- Update the bundled Assinafy SDK to 2.6.2.
- The signature deadline must be at least one hour in the future, matching the API's rule.
- Update the API payload and SDK references to the current published contract.

### Fixed

- A rate-limited OAuth token refresh no longer disconnects the site; the refresh is retried later with the same grant.
- The rename action is offered only while the API allows it (`uploaded` or `metadata_ready`).
- Document activities name the signer from the event field the API actually sends.
- The fallback list of deletable statuses no longer keeps answering for a day after the API recovers.

## [1.2.1] - 2026-10-11

### Security

- Update development dependencies to fix the proxy-addr advisory.

## [1.2.0] - 2026-10-07

### Fixed

- After a document is sent from the compose screen, the confirmation appears on the document screen it opens.
- WooCommerce orders whose personal data was erased are not sent to their placeholder billing address.

### Changed

- `wp assinafy webhook off` asks before stopping deliveries to an endpoint that belongs to another site or integration. `--yes` answers the prompt.
- Starting or completing an OAuth connection reports the specific reason OAuth is unavailable: sandbox environment, unregistered app, missing HTTPS or missing encryption material.
- Webhook documentation describes accounts with one endpoint, or up to three on paid plans. The plugin manages the account's oldest endpoint and authenticates deliveries with its URL token.

## [1.1.3] - 2026-10-05

### Fixed

- OAuth token requests use form encoding without API authorization headers.
- Document sending rejects unsupported signer verification methods and returns the local document ID when the cost check refuses sending.
- CLI requests without an explicit key use the shared content and options digest for idempotency.

### Added

- Complete SDK method and HTTP API payload references.

## [1.1.2] - 2026-09-25

### Fixed

- OAuth connections no longer expire 30 days after approval. Every refresh returns a refresh token valid for another 30 days, so a connection ends only after 30 days without a refresh, or when Assinafy rejects it.
- An API `401` now refreshes the OAuth token once and resends the request; if the refresh fails, the plugin asks you to reconnect.
- The OAuth refresh lock is an atomic `INSERT IGNORE`, and the connection is re-read from the database after locking, so simultaneous requests can no longer send the same rotating refresh token twice and end the connection.
- A refresh token that may already have been used is never sent again. The lock records which token a refresh is sending; when that refresh dies, or outlives the lock's 45 seconds, before saving the new token, the next request asks you to reconnect instead of retrying. Failures that provably happened before sending, such as DNS or a refused connection, still retry.
- Deleting the plugin with "Delete data on uninstall" revokes the OAuth connection before removing it.
- Disconnect and uninstall revoke the latest refresh token. They wait for a refresh in progress instead of revoking the token it is replacing (Disconnect asks you to try again shortly), read the token from the database rather than a cache, and remove only the connection they revoked.

### Changed

- Upgrade the Assinafy PHP SDK to 2.4.2.

### Security

- Without cURL, the plugin's own HTTPS requests to Assinafy are pinned to TLS 1.2 instead of PHP's defaults, so TLS 1.0 and 1.1 are refused on the streams transport too.
- Without cURL, Assinafy requests are refused when a WordPress HTTP proxy (`WP_PROXY_*`) applies to them: the streams transport cannot tunnel HTTPS through a proxy, so tokens and documents could reach the proxy unencrypted. Enable cURL, which tunnels with `CONNECT`, or add the Assinafy API host to `WP_PROXY_BYPASS_HOSTS`.

## [1.1.1] - 2026-09-25

### Security

- The plugin's own HTTPS requests to Assinafy now require TLS 1.2 or newer when WordPress uses its cURL transport; TLS 1.0 and 1.1 connections are refused. Other HTTP requests on the site are unchanged.

## [1.1.0] - 2026-09-24

### Added

- Public OAuth authorization-code and PKCE connection for production WordPress sites, with a dedicated Assinafy callback, encrypted tokens, refresh rotation, and disconnect/revoke.

### Changed

- Existing API-key connections remain usable; fresh production connections use OAuth. Sandbox continues to use an API key.
- New stored credentials require file-backed key material. Failed remote revocation still disconnects the site, and refresh requests that never left WordPress can be retried.
- Upgrade the Assinafy PHP SDK to 2.4.0 for OAuth support.

## [1.0.1] - 2026-09-22

### Changed

- Translations come from wordpress.org language packs. The package ships only the
  `languages/assinafy.pot` template and no longer bundles or loads a pt_BR catalogue.
- The Plugin URI points at the source repository rather than the company site, and
  `Tested up to` is declared only in `readme.txt`.

### Fixed

- Kept pending signer details through unassigned uploads, preserved native metadata escaping,
  and retained email-based privacy redaction before a remote signer ID exists.

- Matched webhook account validation to configured credential constants, and refreshed the
  README against the current API, workflow, testing and release behavior.

- Restored the native PDF chooser and signer repeater, rejected incomplete/duplicate signer
  lists before sending, and isolated document action forms from WordPress's editor form.
- Preserved webhook tokens when saving settings and reset cached credentials when switching
  multisite blogs. Credential encryption now uses WordPress's resolved authentication salt.
- Added network activation/new-site provisioning, per-site uninstall retention, trash cleanup,
  native document read permissions, and persistent privacy redaction through later syncs.
- Serialized concurrent sends with a native database lock, scoped keys to account/environment,
  and recorded uploads before requesting signatures so failed assignments can resume safely.
- Validated signer methods, steps and deadlines before upload, and rejected malformed or
  mismatched document responses without overwriting the local mirror.
- Populated WooCommerce completion emails before rendering, supported plain-text emails and
  duplicate document names, and retained older selected PDFs when saving product data.
- Required CI and Plugin Check before release; corrected clean build dependency setup and
  enforced all three package version markers. Excluded local tooling from distribution zips.

### Added

- Separate 0.1.0 development adapters for native Gravity Forms feeds, Contact Form 7 and
  WPForms, with original-request recovery and shared core document records.
- Bundled Elementor Pro Forms action with native save authorization and contract tests;
  licensed Gravity Forms/Elementor Pro and WPForms Pro validation remains pending.
- Separate add-on packaging, free-host integration CI setup and updated adapter guides.

- A core `assinafy_ready` adapter registration hook, independent bundled WooCommerce
  bootstrap, and documented integration ownership and rollout.
- Validated document source references saved before upload and preserved across status
  synchronization and retries, with existing WooCommerce recovery keys retained.
- Browser regressions, HPOS/legacy order coverage, multisite/privacy/settings/recovery tests,
  supported WordPress/WooCommerce CI pairs, and packaging regression checks.
- An explicit failure for empty sandbox test runs and WordPress privacy-policy guidance.
- Explicit WooCommerce HPOS/Checkout Blocks compatibility and cleanup of queued sends on
  deactivation, plus updated pt_BR translations for all current messages.
- Development-only Playwright tests and a fixed `qs` override for the wp-env dependency tree.

## [1.0.0] - 2026-09-13

### Added

- Send any PDF in the media library for electronic signature from the WordPress admin, with a
  signer repeater, a custom message and an expiry date.
- `assinafy_document` post type mirroring the remote document: status, signers, per-signer
  progress, artifacts and the Assinafy document id.
- Signature status panel on the document screen, with per-signer signing links, resend, expiry
  extension, cancellation, rename before assignment, and the document's activity trail read
  from the API.
- Capability-gated download proxy. Artifact URLs carry the account API key and are never
  rendered, stored or handed to a browser; the plugin streams the bytes instead.
- `do_action( 'assinafy_send_document', $args )` as the universal integration point, with a
  matching asynchronous variant scheduled through WP-Cron.
- WooCommerce integration: send a document when an order completes, with an order note on
  success and on failure. High-Performance Order Storage is declared compatible.
- Token-authenticated webhook receiver. Deliveries are never trusted as a source of state — the
  referenced document is re-fetched through the API before anything is written.
- Hourly reconcile task, so webhooks are optional and a missed delivery cannot strand a record.
- WP-CLI commands: `wp assinafy status`, `send`, `sync` and `webhook`.
- Cost and plan gate before every send, refusing when the account has insufficient resources and
  surfacing the reason.
- Credentials encrypted at rest with libsodium, with `ASSINAFY_API_KEY` and
  `ASSINAFY_ACCOUNT_ID` wp-config constants taking precedence over the stored values.
- Custom capabilities `assinafy_send`, `assinafy_manage` and `assinafy_view`.
- Privacy exporter and eraser registered with the WordPress privacy tools. The eraser redacts
  signer identity while retaining signature evidence.
- Brazilian Portuguese translation.

### Security

- The plugin ships no HTTP client of its own: requests go through `wp_remote_request()`, so a
  site's proxy, TLS and request filters all apply, and no vendored HTTP library can collide with
  another plugin's copy.
- Request URIs are constrained to the configured API origin. A URI naming its own scheme, host
  or parent path is rejected before a request is built, so a credentialled request cannot be
  redirected off-origin.
- Webhook routes authenticate with a rotatable high-entropy token compared using
  `hash_equals()`, and deliveries are de-duplicated by delivery id.

[1.8.0]: https://github.com/assinafy/wordpress-plugin/releases/tag/v1.8.0
[1.7.1]: https://github.com/assinafy/wordpress-plugin/releases/tag/v1.7.1
[1.7.0]: https://github.com/assinafy/wordpress-plugin/releases/tag/v1.7.0
[1.1.3]: https://github.com/assinafy/wordpress-plugin/releases/tag/v1.1.3
[1.1.2]: https://github.com/assinafy/wordpress-plugin/releases/tag/v1.1.2
[1.1.1]: https://github.com/assinafy/wordpress-plugin/releases/tag/v1.1.1
[1.1.0]: https://github.com/assinafy/wordpress-plugin/releases/tag/v1.1.0
[1.0.1]: https://github.com/assinafy/wordpress-plugin/releases/tag/v1.0.1
[1.0.0]: https://github.com/assinafy/wordpress-plugin/releases/tag/v1.0.0
