=== Checkout Shipping Gap Monitor ===
Contributors: clarkmason
Tags: woocommerce, shipping, checkout, shipping zones, postcode
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which checkout areas found no shipping method, how often, and what those carts were worth — aggregated, without storing personal data.

== Description ==

Shipping zone testers tell you whether an address you already suspect works. They cannot tell you which real customers reached checkout, entered their postcode, and were told there are no shipping options available.

Checkout Shipping Gap Monitor records those real moments — classic and block checkout — and aggregates them by coarse postcode area:

* Event count (a lower bound: session rate caching can hide repeats, so read it as "at least N").
* Cart value sum and amount bucket: possible missed checkout opportunity, not lost revenue.
* Reason category: no zone match, zone has no methods, methods returned no rate, country not shippable, or pickup only (kept separate, never counted as a gap).
* Admin notice when gaps happen today, CSV export, ignore list for countries you deliberately do not ship to.

Privacy by design: only a coarse postcode prefix (UK outward code, Canadian FSA, US ZIP3, otherwise first 3 characters), country/state, day, reason and cart totals are stored. No full postcode, name, email, street address, IP or session. Nothing leaves your site. Default retention 90 days, one-click clear, recording can be switched off.

Honest limits: counts are a lower bound, not exact lost orders; intermediate address-editing states during checkout can add a small amount of noise rows; a gap event does not prove the customer would have completed the order; deliberate no-ship areas should be added to the ignore list.

== Installation ==

1. Install and activate WooCommerce first.
2. Upload and activate this plugin, then open WooCommerce > Shipping Gaps.
3. Events appear as real customers check out. To verify, place a test checkout with a postcode outside your shipping zones.

== Frequently Asked Questions ==

= Does this store customer personal data? =

No full postcode, name, email, address, IP or session is stored — only a coarse postcode prefix aggregated by day, with cart totals. See the description for the exact fields.

= Why is the count a lower bound? =

WooCommerce caches shipping rates per session package; repeat refreshes with the same package may not recalculate, so some gap moments are not observed. The report says "at least N" for this reason.

= Does a gap event mean a lost order? =

No. It means checkout offered no shipping method for that area at that moment. Cart value is possible missed opportunity, not lost revenue.

== Changelog ==

= 0.1.2 =
* Declare High-Performance Order Storage (HPOS) compatibility. The plugin never reads or writes orders; it only observes checkout shipping rates and stores aggregates in its own table.

= 0.1.1 =
* Fix: ignore mid-typing checkout states with an empty postcode (noise rows with no area).

= 0.1.0 =
* Initial release: gap event capture, area aggregation, admin report, CSV, retention cleanup.
