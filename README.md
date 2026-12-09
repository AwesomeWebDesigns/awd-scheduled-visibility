# AWD Scheduled Visibility

A WordPress plugin that hides any element by class, ID or CSS selector during a date window. Useful for holiday closures, expiring promos, hello bars and anything else that should switch off and back on by itself.

Built by [AWD Digital](https://awddigital.ca/).

## What it does

- **Rules** under **AWD Digital > Scheduled Visibility**: a label, one or more selectors (one per line), the pages it applies to (empty = whole site), an optional "Repeat every year" switch for annual windows (they may run past New Year), "Hide from", "Show again at" and an on/off switch, with a status per rule (Hidden now, Scheduled, Expired, Disabled).
- **Beaver Builder and Themer**: rows, columns and modules matched by a simple `.class` or `#id` are removed from the page HTML (Class or ID field under Advanced > HTML Element, or the default `fl-node-xxxx` ID).
- **Everything else** is hidden with a `display: none !important` rule in the page head.
- **Editor-safe**: nothing is hidden while the Beaver Builder editor is open.
- **Site timezone**: all dates use Settings > General.
- **Cache purging** at every start and end time (via WP-Cron), on save, and with a "Purge caches now" button. Supports WP Rocket, W3 Total Cache, WP Super Cache, SiteGround Optimizer, Autoptimize, LiteSpeed Cache and Breeze. Add others with:

```php
add_action( 'awd_sv_purge_cache', function () {
	// e.g. Cloudflare API purge
} );
```

WP-Cron runs on the next visit after the scheduled time. On low-traffic sites, or if WP-Cron is disabled, set up a real cron job for `wp-cron.php`.

## Requirements

- WordPress 5.8+
- PHP 7.4+

## Updates

Sites check this GitHub repository for new versions, which then show up in **Plugins** like any other update.

**Releasing a new version**

1. Bump the version in `awd-scheduled-visibility.php` (header and `AWD_SV_VERSION`) and the `Stable tag` in `readme.txt`. Add a changelog entry.
2. Commit and push to `main`.

That's it. The **Auto release on version bump** workflow sees the new version, creates the `vX.Y.Z` tag and release, and attaches `awd-scheduled-visibility.zip`. Pushes that don't change the version do nothing. Sites see the update within about 12 hours, or right away with "Check for updates".

Manual releases still work: publishing a release from **Releases > Draft a new release** triggers the **Build release zip** workflow, which attaches the zip. Do not mark a release as a pre-release unless you want sites to ignore it.

**Optional `wp-config.php` constants**

- `AWD_SV_GITHUB_TOKEN`: read-only token, needed only if this repository is private.
- `AWD_SV_DISABLE_UPDATES`: set to `true` to turn update checks off on a site.
