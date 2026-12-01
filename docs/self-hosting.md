# Self-hosting

## Server requirements

| Requirement | Minimum | Notes |
|---|---|---|
| WordPress | 6.9 | |
| PHP | 8.2 | |
| Single-site WordPress | | Multisite networks are not supported. The plugin is not tested on them, and caching, uninstall and deactivation act on one site only |
| `ext-openssl` | | Generates the key pair and reads it back. Enabled in almost every PHP build |
| Outbound DNS | | **Check DNS record**, the setup progress check, the daily re-check and zone detection use PHP's `dns_get_record()`, through the server's resolver |
| Outbound HTTPS to `api.github.com` and `raw.githubusercontent.com` | Optional | Used by the bundled updater, which sends the user agent `WordPress`, so GitHub sees only the server's IP address. Turn it off with the [`wpdkm_updater_enabled`](developers/hooks-and-filters.md#wpdkm_updater_enabled) filter where outbound HTTPS isn't allowed |

## What the plugin stores

**Options:**

- `wpdkm_settings`: the settings, around 250 bytes, autoloaded
- `wpdkm_keypair`: the private key, the public key and the creation date, around 3 KB, not autoloaded
- `wpdkm_setup_state`: how far setup has got, one of `unconfigured`, `key-generated`, `dns-validated` or `signing-enabled`; autoloaded, because every admin page reads it for its notice. See [Setup progress and notices](state-machine.md)
- `wpdkm_dns_monitor`: the daily re-check's failure count, last check time and last result, not autoloaded
- `wpdkm_dns_validated`: a hash of the record name and public key last confirmed to match, so a DNS lookup that fails doesn't undo a confirmed setup; not autoloaded

**Transients:**

| Transient | Lifetime | Holds |
|---|---|---|
| `wpdkm_capture_<user_id>` | 30 minutes | The last **Send test email** result for that user |
| `wpdkm_dns_check_<user_id>` | 30 minutes | The last **Check DNS record** result for that user |
| `wpdkm_zone_<md5 of domain>` | 24 hours | The detected DNS zone for the signing domain, or a marker that detection failed |
| `wpmail_dkim_sign_github_release` | 12 hours | The latest release found on GitHub |
| `wpmail_dkim_sign_github_failed` | 1 hour | Set after a failed GitHub lookup, to hold off retrying |

**Cron event:** `wpdkm_daily_dns_check`, daily, re-checks the published DNS record with one `dns_get_record()` lookup while setup is complete or one step short. It makes no lookup otherwise, and never changes the settings.

There are no custom tables, files or other background processes. Deactivating unschedules the cron event and deletes the two Verify tab transients, and keeps everything else. Uninstalling always unschedules the cron event, and removes every `wpdkm_` option and all of the transients above only if **Remove all plugin data** is ticked; see [Configuration](configuration.md#setup-tab-data-retention).

## Chroot OpenSSL configuration

If PHP-FPM runs the site in a `chroot`, OpenSSL inside PHP can't find its configuration file, and **Generate key pair** fails. The PHP error log shows lines like:

```
error:10000080:BIO routines::no such file
error:FFFFFFFF80000002:system library::No such file or directory
```

### Cause

On Debian, Ubuntu and their derivatives, OpenSSL is built with `OPENSSLDIR=/usr/lib/ssl`. On the host, `/usr/lib/ssl/openssl.cnf` is a symlink to `/etc/ssl/openssl.cnf`. Inside a chroot only the files you have copied in exist, so neither path resolves.

### Fix

Run as root, replacing `/var/www/example.com` with the chroot's root directory:

```bash
# Copy openssl.cnf into the chroot.
mkdir -p /var/www/example.com/etc/ssl
cp /etc/ssl/openssl.cnf /var/www/example.com/etc/ssl/openssl.cnf

# Add the symlink at the path OpenSSL was built to look in.
mkdir -p /var/www/example.com/usr/lib/ssl
ln -s /etc/ssl/openssl.cnf /var/www/example.com/usr/lib/ssl/openssl.cnf
```

The symlink's target is absolute, and inside the chroot the kernel resolves it relative to the chroot's root, so it lands on the copied file. No PHP-FPM restart is needed: OpenSSL looks for the file again on the next attempt.

Click **Generate key pair** to confirm. Success shows the *New key pair generated* notice.

### `/dev/urandom`

OpenSSL also needs `/dev/urandom` inside the chroot. Most chroot setups already provide it; check with:

```bash
ls -la /var/www/example.com/dev/urandom
```

If it's missing, the chroot needs `/dev` populated, usually with a bind mount in the PHP-FPM service unit. Your distribution's PHP-FPM chroot documentation covers the details.

### Scripting it for many sites

The fix is needed once per chroot. As a script for a provisioning system:

```bash
#!/bin/bash
# Stage the OpenSSL config for wpmail-dkim-sign inside a PHP-FPM chroot.
# Usage: ./stage-openssl.sh /var/www/example.com
set -euo pipefail

CHROOT_ROOT="${1:?chroot root required}"

install -d "${CHROOT_ROOT}/etc/ssl"
install -m 0644 /etc/ssl/openssl.cnf "${CHROOT_ROOT}/etc/ssl/openssl.cnf"

install -d "${CHROOT_ROOT}/usr/lib/ssl"
ln -sf /etc/ssl/openssl.cnf "${CHROOT_ROOT}/usr/lib/ssl/openssl.cnf"

if [ ! -e "${CHROOT_ROOT}/dev/urandom" ]; then
    echo "WARNING: /dev/urandom is missing from the chroot. Key generation will fail until /dev is populated." >&2
fi

echo "OpenSSL config staged in ${CHROOT_ROOT}."
```

## Performance

Signing is local and quick. PHPMailer hashes the body and the signed headers with SHA-256 and signs the result with the RSA-2048 key. With a 5 KB message body, that takes well under a millisecond on a modern server.

The plugin's own work is small next to that: a few comparisons in the pre-flight checks, and one read of the `wpdkm_keypair` option the first time a request signs a message. Later messages in the same request reuse the key already in memory.

No network calls happen while mail is being sent. The only outbound requests are **Check DNS record**, which you run by hand, the zone detection behind the DNS record panel (cached for 24 hours), and the update check, at most once every 12 hours on admin, cron and WP-CLI requests.
