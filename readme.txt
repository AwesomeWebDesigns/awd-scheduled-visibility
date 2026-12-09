=== AWD Scheduled Visibility ===
Contributors: awddigital
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPLv2 or later

Hide any element by class, ID or CSS selector during a date window.

== Description ==

AWD Digital > Scheduled Visibility. Each rule has:

* Label (for your reference)
* Selectors, one per line: .class-name, #element-id or any CSS selector
* Pages: limit the rule to selected pages (empty = whole site)
* Repeat every year: the window repeats annually and may run past New Year
* Hide from (empty = starts immediately)
* Show again at (empty = hidden indefinitely)
* On/off switch

How it hides things:

* Beaver Builder / Themer rows, columns and modules matched by a simple .class or #id are removed from the page HTML (server-side), using the Class or ID field under Advanced > HTML Element, or the default fl-node-xxxx ID.
* Everything else is hidden with a display:none rule in the page head.
* Nothing is hidden while the Beaver Builder editor is open.

Dates use the site timezone (Settings > General).

== Caching ==

At every start and end time the plugin purges WP Rocket, W3 Total Cache, WP Super Cache, SiteGround Optimizer, Autoptimize, LiteSpeed Cache and Breeze, using WP-Cron. It also purges when rules are saved, and there is a "Purge caches now" button.

For anything else (e.g. Cloudflare full-page caching), hook into:

    add_action( 'awd_sv_purge_cache', function () { /* purge here */ } );

WP-Cron runs on the next visit after the scheduled time. On low-traffic sites, or if WP-Cron is disabled, run a real cron job against wp-cron.php.

== Changelog ==

= 1.2.2 =
* The AWD Digital menu is hidden when the current user cannot open any page in it, and the Overview no longer names plugins that are hidden from that user.

= 1.2.1 =
* AWD Digital menu icon is now the AWD Digital favicon.

= 1.2.0 =
* The settings page moved to the new AWD Digital menu (below AWD Theme in the admin sidebar): AWD Digital > Scheduled Visibility.

= 1.1.0 =
* New: "Repeat every year" option for windows that recur annually, including ones that run past New Year.

= 1.0.1 =
* New: Pages field per rule, to apply a rule only on selected pages.
* Fix: an empty new rule no longer shows a red "Check dates/selectors" badge.

= 1.0.0 =
* Initial release.
