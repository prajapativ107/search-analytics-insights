=== SearchLens – Search Analytics & Insights ===
Contributors: vivek34
Tags: search, ajax search, woocommerce search, search Product, search insights
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Search analytics, live AJAX search, blocks, widgets and CSV export for WordPress. Privacy-friendly: all data stays in your own database.

== Description ==

SearchLens – Search Analytics & Insights helps you understand exactly what your visitors are searching for on your WordPress website.

Monitor search activity, discover popular search terms, identify searches with no results, and improve your website's content using actionable analytics.

Unlike third-party analytics services, SearchLens stores all search data locally inside your WordPress database, making it lightweight, privacy-friendly, and easy to use.

Whether you use the default WordPress search or AJAX-powered search, SearchLens records every search and presents meaningful insights through a clean analytics dashboard.

= Why SearchLens? =

Search analytics help you understand visitor intent and improve your website experience.

With SearchLens you can:

* Discover what users are searching for.
* Identify missing or unavailable content.
* Find searches returning no results.
* Improve navigation and search experience.
* Optimize your content strategy.
* Make data-driven decisions.
* Keep all analytics inside WordPress.
* No external analytics service required.

= Key Features =

* Native WordPress search tracking.
* AJAX search tracking.
* Three tracking modes: Cookie-free (default), Standard (session cookie) or Off.
* WP Consent API support in Standard mode.
* Exclude bots, user roles, link and email-like terms, and your own blocked terms.
* Powerful analytics dashboard.
* Date range presets and a searches-over-time chart.
* Total searches overview.
* Unique searches overview.
* No-result search tracking.
* Recent search activity.
* Top searched keywords.
* Trending searches.
* Moderated Popular and Trending lists: minimum search count, blocked terms and an optional approved list.
* Search result count tracking.
* Track page title.
* Track page URL.
* Track page type.
* Track referrer.
* Advanced analytics filters.
* Filter by search term.
* Filter by page title.
* Filter by page type.
* Filter by date range.
* CSV export with UTC and site-time columns.
* Personal data export and erasure through the WordPress privacy tools.
* Suggested privacy policy text that follows your settings.
* Search widget.
* Gutenberg Search Widget block.
* Search shortcodes.
* Configurable searchable post types.
* Configurable AJAX search settings.
* Responsive admin interface.
* Lightweight and fast.
* Privacy-friendly.
* Stores data locally.
* No third-party services.
* Built following WordPress Coding Standards.

= Included Shortcodes =

Display search forms and analytics anywhere using shortcodes.

Search Form

`[searchlens_form placeholder="Search..." button_text="Search"]`

AJAX Search Form

`[searchlens_ajax_form placeholder="Search..." limit="10"]`

Popular Searches

`[searchlens_popular limit="5" show_count="true"]`

Trending Searches

`[searchlens_trending limit="5" title="Trending Searches"]`

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/` directory, or install the plugin directly through the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Open **SearchLens** from the WordPress admin menu.
4. Configure your preferred search settings.
5. Add the search widget, Gutenberg block, or shortcode wherever required.

== Frequently Asked Questions ==

= Does SearchLens support AJAX search? =

Yes. SearchLens supports AJAX search tracking and analytics.

= Does it work with Custom Post Types? =

Yes. You can select which public post types should be searchable.

= Does it support Gutenberg? =

Yes. A dedicated Gutenberg Search Widget block is included.

= Does it support classic widgets? =

Yes. SearchLens includes a classic WordPress widget.

= Can I export analytics? =

Yes. Search analytics can be exported as CSV.

= Can I filter search logs? =

Yes. Filter analytics by search term, page title, page type, and date range.

= Does SearchLens store IP addresses? =

No. Raw IP addresses are never stored.

= What does SearchLens store? =

For each search: the search term, the date and time, the number of results, and the page it was made from (title, URL and page type) with its referrer. If you track logged-in users, their user ID is stored too. In Standard mode a random session ID is added. Clicks on live search results are stored with the result's position. Raw IP addresses are never stored.

= Does SearchLens set cookies? =

Only in Standard mode. It sets `vplens_session`, a random ID that links the searches of one visit and expires 30 minutes after the visitor's last search. Cookie-free mode, the default for new sites, and Off set no cookies.

= Does it work with consent plugins? =

Yes, with plugins that support the WP Consent API. In Standard mode, SearchLens sets its cookie only after the visitor allows statistics; without that consent the search is recorded without a session ID. If no WP Consent API plugin is active, Standard mode sets the cookie for every visitor, so choose Cookie-free mode if your site needs consent first.

= Does SearchLens help with privacy requests? =

Yes. Searches and clicks made by a logged-in user are included in Tools > Export Personal Data and removed by Tools > Erase Personal Data. When a user account is deleted, its searches and clicks are deleted too. Searches by visitors who were not logged in are not linked to a name or email address, so these tools cannot find them; they are deleted by the automatic cleanup you set in "Search retention period" (0 keeps them indefinitely). SearchLens also adds suggested text to Settings > Privacy > Policy Guide. Whether your site meets the GDPR or other laws depends on your whole setup, so review the settings with your own privacy adviser.

= Why don't I see my own searches? =

Searches by logged-in users are not recorded unless "Track logged-in users" is turned on under SearchLens > Search Settings > Analytics. Searches by bots, and terms that look like links or email addresses, are also left out by default.

= Can I control what appears in the Popular and Trending lists? =

Yes. Under Popular & Trending Lists, set the minimum number of searches a term needs, or show only terms from your approved list. Only searches that found results are listed, and blocked terms and link or email-like terms are always hidden. Searches made by clicking a term in a list are not counted again. The lists count searches, not people, so one visitor repeating a search raises its count; on busy sites, raise the minimum or use the approved list. Developers can adjust the final list with the `vplens_public_search_terms` filter.

= Does it require any third-party service? =

No. Everything runs entirely inside WordPress.

= Is it lightweight? =

Yes. SearchLens is optimized for performance and minimal overhead.

= Will it work with my theme? =

Yes. SearchLens works with most modern WordPress themes.

== Screenshots ==

1. Search analytics dashboard overview.
2. Advanced search filters and analytics.
3. Search activity and top search terms.
4. Search settings and AJAX configuration.

== Changelog ==

= 1.2.0 =

**Please read before updating**

* "Track guests" and "Track logged-in users" now take effect. In 1.1.0 they were saved but ignored, so logged-in users' searches were recorded even when the setting was off. Your saved choices are kept, and a one-time notice explains the change.
* Sites updating from 1.1.0 stay in Standard tracking mode. New installs start in Cookie-free mode.
* In Standard mode, the `vplens_session` cookie is now set only when a search is recorded, not on every page view, and expires 30 minutes after the visitor's last search instead of after 30 days.
* Searches by known bots, and terms that look like links or email addresses, are no longer recorded. Turn off "Exclude bots" or "Exclude links and emails" to record them again.
* Live search now uses only the post types you selected. In 1.1.0, some selections were ignored; for example, choosing only Posts still searched Pages. Live search may now show fewer kinds of content.
* If Search Settings were saved in 1.1.0, WooCommerce product search by SKU, category, tag and description was switched off. 1.2.0 switches these fields back on. Check them under Search Settings > WooCommerce Search Settings.
* Hidden and shop-only WooCommerce products no longer appear in live search.
* Pressing Enter or the Search button in the live search form now opens the search results page.
* The `button_text`, `show_button` and `limit` attributes of `[searchlens_ajax_form]`, and of `[searchlens_form]` when live search is on, now take effect. `button_text` replaces the button text set on the Search Form Design screen.
* In CSV exports, the "Searched At" column is now named "Searched At (UTC)" (the values are unchanged), and a "Searched At (Site Time)" column is added at the end.
* When a user account is deleted, the searches and clicks linked to it are now deleted too.
* Design settings that a Settings save reset in 1.1.0 cannot be recovered. Set them again once on the Search Form Design screen; saving Settings no longer resets them.
* The privacy policy guide entry is now named "SearchLens – Search Analytics & Insights" and its text follows your settings. Copy it to your policy again.

Added

* Tracking mode setting: Cookie-free, Standard or Off.
* WP Consent API support: in Standard mode the cookie is set only after the visitor allows statistics.
* Exclusions: user roles, bots, link and email-like terms, and a blocked terms list with `*` wildcards. Developers can skip a search with the `vplens_should_track_search` filter.
* Popular and Trending lists show only searches that found results and reached a minimum count (default 2), hide blocked, link and email-like terms, and can be limited to an approved list. New filter: `vplens_public_search_terms`.
* Date range presets (last 7, 30 and 90 days, all time and custom) on the Dashboard and Analytics screens.
* Searches-over-time chart with tooltips, keyboard support and a table view.
* Dashboard: no-results share, live search click-through rate, and a getting-started checklist on sites with no searches yet.
* "Searched from" filter built from the page types your site has recorded.
* Personal data exporters and an eraser for the WordPress privacy tools.
* CSV export adds a "Searched At (Site Time)" column.
* An admin notice with a retry link if a database update fails.

Fixed

* Saving Search Settings reset every Design setting.
* Saving Search Settings reset the WooCommerce options, which turned off SKU, category and tag search.
* Post types and WooCommerce search fields could not be narrowed below the defaults.
* Turning on "Automatically load all public post types" also disabled the WooCommerce options, so saving cleared them.
* The classic SearchLens widget was never registered, so it did not appear under Appearance > Widgets.
* Live search recorded a row for each pause while typing, and pressing Enter added another. One search is now one row.
* Pressing Enter or the Search button in the live search form did not open the full results page.
* Live search showed "No results found" on cached pages once its security token expired. The token now renews itself.
* A cancelled live search request could show an error or replace newer results.
* Clicks on products found by category, tag or attribute were not recorded.
* Clicks in classic widget results were not recorded, which lowered the click-through rate.
* Clicks were kept after their searches were deleted and could attach to new searches. Uninstalling now removes the clicks table too.
* Dates, date filters and daily totals used UTC instead of the site's time zone.
* The page type filter did not match stored values, and failed on translated sites.
* Hidden and shop-only WooCommerce products appeared in live search.
* The live search shortcode ignored its `button_text`, `show_button` and `limit` attributes.
* Moving to the next page of search results recorded the search again.
* Two live search forms on one page shared element IDs.
* `%` and `_` in analytics filters acted as wildcards.
* The Analytics screen showed two different search totals.
* The recent searches label gave the wrong number of rows.
* The block editor showed an internal name and two settings that did nothing.
* "Settings saved" did not appear after saving, and admin notices appeared inside the SearchLens header.
* Removed a debug comment from the admin page source and the unused WooCommerce "focus overlay" option.
* Searches opened from a Popular or Trending list link counted toward the lists, so listed terms kept rising. They are still recorded, with `popular_list` or `trending_list` in the CSV Source column, but no longer counted.
* Deleting a user account left that user's searches and clicks behind, where Erase Personal Data could no longer find them.
* Shortcodes used without attributes, such as `[searchlens_popular]`, caused a fatal error on WordPress 6.2 to 6.4.
* Uninstalling now also removes the saved settings of the classic SearchLens widget.
* On PHP 8.4 and later, CSV export logged a deprecation notice for every exported row.

= 1.1.0 =

* Added Search Form Design Customizer in the admin menu.
* Added real-time design preview simulator with state and device controls.
* Added dynamic CSS custom properties (variables) generation and injection.
* Added layout options supporting Inline, stacked Full-Width, and compact expandable Search forms.
* Added granular customization options for input background, text, placeholders, heights, and borders.
* Added granular customization options for button sizes, colors, icons, and fonts.
* Added granular customization options for suggestions dropdown shadow, borders, padding, and results spacing.
* Added granular customization options for WooCommerce results, pricing, category label, SKU, and badges.
* Replaced inline search SVG icons with standard WordPress Dashicons.
* Removed the old layout template styles (rounded, rectangle, underlined).
* Removed suggestions dropdown focus overlay backdrop.

= 1.0.0 =

* Initial public release.
* Native WordPress search tracking.
* AJAX search tracking.
* Analytics dashboard.
* Search statistics overview.
* Top searched keywords.
* Trending searches.
* Recent search activity.
* No-result search tracking.
* Page tracking (title, URL, type, and referrer).
* Advanced analytics filters.
* CSV export.
* Search widget.
* Gutenberg Search Widget block.
* Search shortcode support.
* Configurable searchable post types.
* Configurable AJAX search settings.
* Responsive admin interface.
* Performance improvements.
* Security improvements.
* WordPress Coding Standards compliant.

== Upgrade Notice ==

= 1.2.0 =

Fixes settings that reset on save, duplicate search rows and time zone errors. Guest and logged-in tracking switches now apply, and bots are excluded. Adds tracking modes, privacy tools and a chart. Live search and CSV exports change too: read the changelog notes before updating.

= 1.1.0 =

This version adds a live-preview Search Form Design Customizer, dynamic CSS styling variable generation, layout presets, and code cleanups.

= 1.0.0 =

Initial public release of SearchLens – Search Analytics & Insights.