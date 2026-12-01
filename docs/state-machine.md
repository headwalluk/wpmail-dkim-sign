# Setup progress and notices

Setting up DKIM signing takes four steps, and it's easy to stop one short: the DNS record is published and checked, but signing was never turned on. The plugin keeps track of how far setup has got and shows a notice for the next step until it's done.

## The four states

| State | Means | What you see |
|---|---|---|
| `unconfigured` | No key pair yet | An info notice on the **Plugins** screen. The settings page already shows **Generate key pair** |
| `key-generated` | A key exists, but its DNS record hasn't been confirmed | A warning on every admin screen: publish the record, then press **Check DNS record**. If signing is already turned on, an **error** instead; see below |
| `dns-validated` | The record is published and matches the key, but signing is off | A warning on every admin screen: signing is ready, tick **Enabled** and save |
| `signing-enabled` | The record matches and signing is on | No notice. Setup is complete |

Notices are shown only to users who can manage the site's settings (`manage_options`). They can't be dismissed; each one goes away when its step is done.

## How the plugin moves between states

Setup always moves forward in that order, and the plugin works out the state from the facts rather than remembering individual steps:

1. Is a key pair stored? If not, `unconfigured`
2. Does the published DNS record match the stored key? If not, `key-generated`
3. Is signing turned on? If not, `dns-validated`; if so, `signing-enabled`

Whenever the settings or the key change, by any means, the plugin forgets the state and works it out again from step 1. So:

- **Saving the settings** works the state out again. Changing the signing domain or selector means the record has to be confirmed again at its new name
- **Generating a new key pair** drops the state to `key-generated`, because the published record holds the old key
- **Deleting the key pair** drops it to `unconfigured`
- **Check DNS record** on the Verify tab moves the state on as soon as the record matches

If the DNS lookup itself fails at one of those moments (a resolver timeout, say), the plugin doesn't take that as a missing record. When the same record name and key were confirmed before, setup stays confirmed; otherwise it stays at `key-generated` until a check gets an answer. A new key, or a changed signing domain or selector, always needs a fresh confirmation.

Working the state out involves a DNS lookup. The plugin makes one only at those moments, and once on the first admin page load after an update to 1.2.0. Showing a notice never looks anything up, so admin pages don't wait on DNS.

## Signing turned on before the record is confirmed

If signing is on but the record hasn't been confirmed, mail is being signed with a key that receiving servers may not find, or may find with a different value. That fails DKIM at the receiver. The plugin shows an error notice on every admin screen until the record is confirmed. Press **Check DNS record** on the Verify tab; [Troubleshooting](troubleshooting.md#dns-issues) explains each result.

This happens most often after **Regenerate key** on a working site, until the new record is published.

## The daily DNS re-check

Once the record has been confirmed, the plugin checks it again once a day through WP-Cron, in case it is deleted or changed at the DNS provider.

- A check that finds the record matching changes nothing
- A check that gets a definite wrong answer (no record, a different key, or one of the [publishing mistakes](troubleshooting.md#dns-issues)) is counted. After **two in a row**, the state drops back to `key-generated`, the error or warning notice comes back, and the site's admin email address gets one email saying so
- A check where the DNS lookup itself fails isn't counted. It is written to the PHP error log, and the next day's check tries again

**The daily check never turns signing off.** With a wrong or missing record, signed mail fails DKIM and unsigned mail has no DKIM; receivers treat the two much the same, so turning signing off wouldn't help delivery. A DNS lookup that fails for reasons unrelated to the record, such as a resolver timeout, could on the other hand switch off signing on a site where everything is fine. So the plugin warns and leaves the decision to you.

The check runs only while the state is `dns-validated` or `signing-enabled`. WP-Cron runs when the site gets traffic, or from the server's cron if `DISABLE_WP_CRON` is set.
