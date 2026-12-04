=== Smart Traffic Source Filter for WordPress ===
Contributors: mediuminteractive
Tags: referer, referrer, redirect, cookie, hide-content
Requires at least: 5.6
Tested up to: 7.1
Stable tag: 1.0.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Hide elements or redirect users based on referrer domains. Useful for blocking partners, scrapers, or altering content per source.

== Description ==

Tired of spam form submissions from suspicious referral sources? Want to block or redirect traffic from specific ad networks that send low-quality leads? Managing traffic quality shouldn't require a developer. We made it easy!

Smart Traffic Source Filter gives WordPress site owners complete control over user experience based on traffic origin. By analyzing the HTTP referrer (both server-side via PHP and client-side via JavaScript when headers are missing), this plugin makes it easy to detect where visitors come from and apply different behavior—whether you need to filter spam, protect forms, redirect unwanted traffic, or optimize conversions for high-quality sources.

You can define specific referrer domains or patterns, and when a visitor matches those conditions, the plugin can:

* Display a small notification (server-side) showing the detected referrer host or path.
* Hide or reveal specific elements on your site using CSS selectors.
* Redirect visitors from certain sources to a different URL.

This gives marketers, advertisers, and site owners fine control over how different audiences see the site.

Example use cases:

* Hide contact forms when users arrive through syndicated search traffic to prevent spam or low-quality leads.
* Hide pricing details when a user comes from social media to encourage engagement before pricing exposure.
* Redirect visitors from affiliate networks to a dedicated landing page.
* Show a simple banner confirming that the user arrived via a partner campaign.

The plugin sets a tracking cookie (`mdihtreb_syndicated_ref`) to remember the detected source for the configured number of days, ensuring consistent visibility rules on repeat visits.

MDI HTTP Referer Block helps you tailor on-site experiences dynamically based on real visitor origin — simple, server-side controlled, and privacy-respecting.

For a full guide on blocking syndicated search traffic (e.g., Google Ads Performance Max), see:  
https://mediuminteractive.com/how-to-block-syndicated-search-traffic-from-performance-max-campaigns-in-google-ads/

== Installation ==

1. Upload the `mdi-http-referer` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Configure settings at: Settings <span aria-hidden="true" class="wp-exclude-emoji">→</span> Smart Traffic Source Filter.

== Frequently Asked Questions ==

= Will this expose the full referrer URL publicly? =
No. The plugin only outputs host and path in the notification to avoid leaking query parameters. Referrer data is sanitized.

= Does the plugin support regex matching? =
The client-side code treats configured domain strings as patterns and will try to use them as regex. Keep patterns simple (example: `example\.com` or `partner.example`).

== Changelog ==

= 1.0 =
* Initial public release.

= 1.0.1 =
* Update assets

= 1.0.2 =
* Update assets

= 1.0.3 =
* Update assets

= 1.0.4 =
* Compatible with WP 7.1

= 1.0.5 =
* Fix front-end asset enqueue timing so matching visitors receive the hide rule and optional JavaScript check.
* Use a consistent tracking cookie name across PHP and JavaScript.

= 1.0.6 =
* Add dashboard guidance, referrer availability warning, and a Support tab.