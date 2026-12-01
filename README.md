# WP Mail DKIM Sign

[![Version](https://img.shields.io/github/v/release/headwalluk/wpmail-dkim-sign?label=version&color=blue)](https://github.com/headwalluk/wpmail-dkim-sign/releases/latest)
[![PHP](https://img.shields.io/badge/PHP-8.2+-purple.svg)](https://www.php.net/)
[![WordPress](https://img.shields.io/badge/WordPress-6.9+-21759B.svg)](https://wordpress.org/)
[![License](https://img.shields.io/badge/license-GPL--2.0+-green.svg)](LICENSE)

WP Mail DKIM Sign adds a DKIM signature to the mail WordPress sends through `wp_mail()`, before it leaves the site for the upstream mail server. It generates the key in the admin, shows the DNS record to publish, and checks both the record and a signed test message without leaving the settings page.

It is for WordPress sites whose outbound mail goes through a relay that doesn't sign DKIM for them, such as a shared hosting MTA or a mail service where per-domain signing isn't set up. Microsoft (Outlook.com, Hotmail, Microsoft 365) tightened its authentication requirements in early 2026 and now rejects or junks unsigned mail even when SPF and DMARC pass. If a site's mail lands in Microsoft's Junk folder despite SPF and DMARC being green, this is usually why.

## Documentation

For site administrators:

- [Installation walkthrough](docs/installation.md): from install to a verified `dkim=pass` at a real mailbox
- [How it works](docs/how-it-works.md): what gets signed, the pre-flight checks, canonicalisation and key storage
- [Configuration](docs/configuration.md): every setting, key rotation, the Verify tab and data retention
- [Setup progress and notices](docs/state-machine.md): the four setup states, the admin notices, and the daily DNS re-check
- [Troubleshooting](docs/troubleshooting.md): DNS mistakes, unsigned mail, body-rewriting relays

For server administrators:

- [Self-hosting](docs/self-hosting.md): requirements, stored data, OpenSSL inside a PHP-FPM chroot

For developers:

- [Hooks and filters](docs/developers/hooks-and-filters.md): the public extension surface
- [Changelog](CHANGELOG.md): what changed in each release

## Licence

GPL v2 or later. See [LICENSE](LICENSE).
