=== Kodlo Klaviyo for Elementor Forms ===
Contributors: kodlo
Donate link: https://github.com/Kodlo-dev/kodlo-klaviyo-for-elementor-forms#donations
Tags: elementor, klaviyo, forms, newsletter, email marketing
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send fields from Elementor Pro Form and Elementor 4 Atomic Form to Klaviyo using the native form editor.

== Description ==

= Donations =

Use the address for the asset and network listed below.

* **USDT (TRC20)** `TZ6pz6UJBqjzQtVLTw4SL2WYQ9owfhAt1H`
* **USDC (Solana)** `H8tHSrYPjQM4K8S3WaXidM3mekqszUWF4LKXPsFecxvV`
* **BTC (Bitcoin)** `14hqnFoLyzNnYqf6849HK2mZqhEnLxKWRm`
* **ZEC (Zcash)** `t1JywZkZjFYwTA6roXhE2EzTAmcUruYHh1L`
* **ETH (Ethereum)** `0xaa7d6941200262354ea3eb286f8252f646f8e3af`

== Installation ==

1. Copy the kodlo-klaviyo-for-elementor-forms directory into wp-content/plugins/ and activate it in WordPress.
2. Activate Elementor and Elementor Pro. Atomic Form also requires the corresponding Elementor experiments and widgets to be available.
3. Open Elementor > Settings > Integrations > Klaviyo, enter a private API key, and save changes.
4. Add Klaviyo to Actions After Submit in either form editor. Select an operation, map Email, and map any additional fields.
5. Select a list for list membership or email subscription. Use Load more to fetch further pages and Refresh lists to reload the account lists.
6. For subscriptions, map a dedicated acceptance field or a single checkbox. A classic checkbox must have exactly one option; an Atomic checkbox must not belong to a group with other checkboxes.

The native adapters were developed against the supplied Elementor 4.2.4 and Elementor Pro 4.2.3 sources. Atomic Form is an evolving Elementor feature; validate the editor and submissions after Elementor upgrades.

== API permissions ==

Create a private Klaviyo key with:

* Lists: Read for the editor list selector and connection check.
* Profiles: Write for creating or updating profiles.
* Lists: Write for list membership and email subscription with a list.
* Subscriptions: Write for email subscription.

Validate API Key verifies Lists Read only. It does not send a profile or confirm write permissions.
The official Klaviyo WordPress plugin, WooCommerce and Bit Integrations are not required.

When replacing an earlier Elementor Klaviyo build, deactivate it before activating this plugin. Stored options, form mappings and the action ID remain compatible. The legacy SOEKL_PRIVATE_API_KEY constant is still accepted; use KODLO_KLAVIYO_PRIVATE_API_KEY for new installations.

== Operations ==

Create / update profile: upserts mapped attributes and custom properties without changing marketing consent.

Create / update profile and add to list: upserts the profile and adds it to the chosen list, including existing profiles. Membership does not grant marketing consent.

Create / update profile and subscribe to email: upserts the profile, then requests email subscription according to Email consent source. Consent checkbox (the default, including existing forms) requires the configured checkbox to be checked; otherwise only the profile is updated. Newsletter form submission requests subscription without a checkbox and is intended for dedicated newsletter forms whose text and button clearly explain the subscription. Existing subscriptions are not revoked. Double opt-in follows the selected list; API acceptance is not proof of confirmed subscription. SMS subscription is never requested.

== Field mapping ==

Email is required. Phone numbers must use E.164 format, for example +4512345678.
Standard fields: email, first name, last name, phone, organization, job title, address, city, region, postal code and country.

In Atomic Form, Email is always visible. Use Add profile field to choose each optional attribute, then select its form field. Remove stops mapping that attribute; existing Klaviyo profile data is not erased. Previously configured mappings appear automatically. Newly added empty mappings remain available when reopening the editor.

Custom property settings appear vertically: Klaviyo property, Form field, then Value type.

Custom properties support text, number, boolean, list of text values, and dates in YYYY-MM-DD format. Property names are case sensitive. Blank optional values are omitted; zero and false are retained. Empty values do not clear an existing profile property. Duplicate property names and names beginning with $ are rejected.

Map checkbox groups and multiple selects to List of values. Values containing commas are preserved as individual choices. A text field mapped to List becomes a one-item list; comma-separated text is not split automatically. A single checkbox mapped to Boolean uses its configured checked value, and unchecked means false.

Password, upload, HTML, step, honeypot and CAPTCHA fields cannot be mapped. Hidden fields can provide profile properties but cannot provide email consent.

Atomic mapping uses CSS IDs when set, otherwise element IDs, and supports named checkbox/radio groups. After cloning or importing a form, recheck its mapping; regenerated IDs require reselecting the field. Deleted and unavailable fields remain visibly marked in the selector and block delivery.

== Credentials and exports ==

The key is stored as a non-autoloaded WordPress option, protected by WordPress admin access. The saved key is never returned to the browser, inserted into form settings or exported in templates. Database administrators and backups can access the option; it is not encrypted at rest.

An empty key input preserves the saved value. Use Remove the saved key to delete it. Alternatively, define KODLO_KLAVIYO_PRIVATE_API_KEY in wp-config.php; the constant overrides the saved option and disables editing in the settings page.

List selection is bound to the site's URL, WordPress authentication salt and API key using a non-secret HMAC token. After changing any of these or importing to another site, reselect the list. Classic exports remove the selection. Atomic exports retain the token, and the server rejects a foreign binding.

== Delivery and diagnostics ==

Requests run synchronously, with a 12-second timeout per API call and no automatic retries. Klaviyo 429 responses apply a server-side cooldown using Retry-After. The API revision is pinned to 2026-07-15.

If profile upsert succeeds and the next step fails, the form reports an error and the saved profile remains. Earlier Elementor actions (such as email or stored submissions) may already have completed; retrying the whole form can repeat those actions.

Subscription requests have a 30-minute duplicate guard per site connection, email and list. Accepted requests are not resent during this window. Timeouts and server errors retain a pending guard because Klaviyo may have accepted the request. This is not an exactly-once delivery guarantee. WP-Cron must run to expire guards; if cron is disabled, execute due WordPress cron events through the site's normal cron setup.

Elementor Integrations displays the last error category, operation, HTTP status, time and document ID when available. The plugin does not store request/response bodies or form values in its diagnostics. WordPress stores only hashed identifiers for temporary subscription guards. Elementor's own submission storage remains subject to its configured actions.

The small Atomic frontend script preserves checkbox groups and multiple selects through native AJAX, including dynamically inserted forms. Its transport field is removed before other form actions run. Forms created entirely through custom rendering or unresolved Elementor Components require separate compatibility verification.

== External service ==

Configured forms send their mapped personal data to Klaviyo at https://a.klaviyo.com/api/ using the administrator's private key. The editor fetches list IDs and names through the same service. Sending occurs only when the Klaviyo action is enabled on the submitted form; connection and list checks run when requested in the administrator/editor interface.

API documentation: https://developers.klaviyo.com/en/reference/api_overview
Terms: https://www.klaviyo.com/legal/terms-of-service
Privacy: https://www.klaviyo.com/legal/privacy/privacy-notice

== Local validation ==

Behavioral tests in the development workspace use the supplied Elementor base classes and prop schemas, with WordPress persistence and HTTP mocked. JavaScript tests use actual Elementor schema and editor-props bundles. Syntax checks use PHP 8.2.30 and Node 26.4.0. Authenticated WordPress editors, PHP 8.3 runtime, real Klaviyo permissions, and double opt-in delivery still require live verification.

See README.md for setup and troubleshooting.
