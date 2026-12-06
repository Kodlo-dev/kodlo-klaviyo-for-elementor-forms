# Kodlo Klaviyo for Elementor Forms

Add Klaviyo to Actions After Submit in the native Elementor form editor. Map the fields you need and choose whether a submission updates a profile, adds a list member, or requests an email subscription.

This plugin is distributed through GitHub. [Kodlo](https://kodlo.dev/)

## Three ways to handle a submission

- **Create or update a profile.** Map an email address and optional standard fields or custom properties. Profile updates leave marketing consent unchanged.
- **Add the profile to a list.** Choose a list directly in the form editor. Adding a list member leaves marketing consent unchanged.
- **Request an email subscription.** Map a dedicated consent field, or choose the newsletter submission consent source for a dedicated signup form. The selected Klaviyo list controls double opt-in.
- **Map typed custom properties.** Send text, numbers, booleans, dates, and lists of values. An unchecked checkbox can supply a boolean false, and a multi-select can supply a list.
- **Check the connection and diagnose errors.** Fetch available lists in Elementor and check the saved key’s list-read access. Settings show the latest failure category and status without storing form values in diagnostics.

## Requirements

WordPress 6.6 or later, PHP 8.2 or later, active Elementor and Elementor Pro, and a Klaviyo private API key. Atomic Form requires the applicable Elementor 4 features to be available.

## Installation

1. On the repository page, select **Code → Download ZIP** and extract the archive.
2. Rename the extracted folder to `kodlo-klaviyo-for-elementor-forms`. Upload that folder to `wp-content/plugins/` so `kodlo-klaviyo-for-elementor-forms.php` sits directly inside it.
3. In WordPress, go to **Plugins → Installed Plugins** and activate **Kodlo Klaviyo for Elementor Forms**.
4. Open **Elementor → Settings → Integrations → Klaviyo** and add your private API key.
5. Edit a Pro Form or Atomic Form and add **Klaviyo** under **Actions After Submit**.
6. Choose an operation, map Email and any other fields, and select a list if the operation requires one.
7. For subscriptions, choose the consent source and map a dedicated acceptance field or single checkbox when using checkbox consent. Test the configured form and subscription behavior in staging.

## Frequently asked questions

### Which permissions does the API key need?

Lists Read is needed for the editor selector and connection check. Profiles Write is needed for profile updates, Lists Write for list membership or a list subscription, and Subscriptions Write for email subscription requests.

### Does the connection check test write permissions?

The connection check verifies Lists Read. Use a controlled test submission to confirm the selected write operation and the list’s opt-in behavior.

### Do I need the official Klaviyo WordPress plugin?

This integration connects Elementor directly to Klaviyo’s API. It requires neither the official Klaviyo WordPress plugin nor WooCommerce.

## Privacy and external services

Configured submissions send mapped fields to Klaviyo, and the editor uses the same service to fetch list names and IDs. The private key stays on the server and is excluded from Elementor template exports. Review Klaviyo’s terms and privacy notice for your site.

- [Klaviyo API documentation](https://developers.klaviyo.com/en/reference/api_overview)
- [Klaviyo terms](https://www.klaviyo.com/legal/terms-of-service)
- [Klaviyo privacy notice](https://www.klaviyo.com/legal/privacy/privacy-notice)

## Support and security

Use [GitHub Issues](https://github.com/Kodlo-dev/kodlo-klaviyo-for-elementor-forms/issues) for reproducible bugs and feature requests.

Report suspected vulnerabilities privately through the contact option on [Kodlo.dev](https://kodlo.dev/). Include the affected version and reproduction steps with sensitive data removed.

## Donations

- **USDT (TRON (TRC20))** `TZ6pz6UJBqjzQtVLTw4SL2WYQ9owfhAt1H`
- **USDC (Solana)** `H8tHSrYPjQM4K8S3WaXidM3mekqszUWF4LKXPsFecxvV`
- **BTC (Bitcoin)** `14hqnFoLyzNnYqf6849HK2mZqhEnLxKWRm`
- **ZEC (Zcash)** `t1JywZkZjFYwTA6roXhE2EzTAmcUruYHh1L`
- **ETH (Ethereum)** `0xaa7d6941200262354ea3eb286f8252f646f8e3af`

Use the network listed for each asset.

## License

GPL-2.0-or-later.
