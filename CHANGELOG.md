# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [1.3.0] - 2026-12-23

### Added
- Search Fixes: choose what visitors see when a search finds nothing, either a product, page or category, or the results of another search. Open it with Fix next to a search with no results, or from the new Search Fixes page.
- Suggestions in the Fix dialog: matching content and categories, and similarly spelled searches that find results.
- REST routes `vplens/v1/fixes` (POST, DELETE) and `vplens/v1/fixes/suggestions` (GET), for administrators only.

### Notes
- A fix applies only while a search finds nothing. Real results always win.
- A search answered by a fix is recorded with the number of results the visitor gets (1 for a single page or category), so it no longer counts as a search with no results. Searches recorded before the fix are not changed.
- Fixes are stored in the `vplens_search_fixes` option (up to 500) and removed on uninstall. "Clear Search Logs" and "Reset Plugin Settings" keep them.
- Popular and Trending lists leave out searches that have a fix, because their recorded results can come from the fix instead of your content.

## [1.2.0] - 2026-12-16

### Upgrade notes
- "Track guests" and "Track logged-in users" now take effect. In 1.1.0 they were saved but never read, so logged-in users' searches were recorded even with the setting off. Stored choices are kept; a one-time admin notice explains the change.
- Sites upgrading from 1.1.0 keep Standard tracking (session cookie). New installs default to Cookie-free.
- The Standard mode cookie `vplens_session` is now set only when a search is recorded (1.1.0 set it on every page view) and expires 30 minutes after the last search (sliding) instead of after 30 days.
- Searches by known bots and terms that look like URLs or email addresses are excluded by default.
- Live search uses exactly the selected post types (B8). In 1.1.0 a shorter selection was merged by index with the defaults, so unticked default types could stay searchable.
- Where a 1.1.0 Settings save had dropped the WooCommerce options (B2), the missing keys now fall back to their defaults, so SKU, category, tag and description search is on again.
- Hidden and shop-only WooCommerce products are excluded from live search (B14).
- Enter and the Search button in the live search form now open the results page (B5).
- `button_text`, `show_button` and `limit` on `[searchlens_ajax_form]` (and on `[searchlens_form]` when live search is on) now apply; `button_text` overrides the Design button text (B15).
- CSV export: the "Searched At" column is renamed "Searched At (UTC)" (same values), and "Searched At (Site Time)" is appended as the last column.
- Deleting a user account now deletes the searches and clicks linked to it.
- Design settings reset by a Settings save in 1.1.0 cannot be recovered; they must be set again once.
- The privacy policy guide entry is renamed to "SearchLens – Search Analytics & Insights" and its text now depends on the settings.
- Database version 1.2.0: a versioned migrator with a lock and retry backoff adds the `query_id` column and removes click rows whose search no longer exists or that predate their search. Existing search data is kept.

### Added
- Tracking modes: Cookie-free (default for new installs), Standard and Off.
- WP Consent API support: in Standard mode the cookie is set only with `statistics` consent.
- Exclusions: user roles, bots, URL and email-like terms, blocked terms with `*` wildcards. Filter `vplens_should_track_search`.
- Moderated Popular and Trending lists: results-only, minimum count (default 2), blocklist, URL/email hiding, optional approve-list mode, 15-minute cache. Filter `vplens_public_search_terms`.
- Date range presets (7, 30, 90 days, all time, custom) kept in the URL.
- Searches-over-time chart (daily up to 120 days, monthly beyond), with tooltip, keyboard navigation and a table view.
- Dashboard KPIs for no-results share and live search CTR; getting-started checklist on empty sites.
- "Searched from" filter built from recorded page types.
- Personal data exporters (searches, clicks) and an eraser.
- Privacy policy suggested text that follows the current settings.
- CSV column "Searched At (Site Time)".
- Admin notice with a retry link when a database migration fails.
- On `deleted_user`, the deleted account's searches and clicks are removed in batches, whatever screen, REST request or WP-CLI command deleted it.
- PHPUnit test suite (`composer test`) and a CI matrix: PHP 8.0–8.5 on WordPress latest, PHP 8.0–8.2 on WordPress 6.2.

### Changed
- Live search: one search intent is one row (`query_id` upsert), including the follow-up native search after Enter.
- Click tracking is signed per result (HMAC) and accepts any result the search returned.
- Guest nonces renew automatically on cached pages.
- Dates are stored in UTC and shown, filtered and grouped in the site's time zone (DST-aware).
- The live search form loads Dashicons only when it shows an icon.
- `admin.js` no longer depends on `wp-element`.
- Popular and Trending list links carry `vplens_list=popular` or `vplens_list=trending`. Those searches are stored with source `popular_list` or `trending_list` and are not counted toward the lists.

### Fixed
- B1: tracking switches for guests and logged-in users were ignored.
- B2: saving Settings removed all WooCommerce options except two.
- B3: saving Settings reset the Design section.
- B4: live search wrote a row per debounced request, plus one more on Enter.
- B5: Enter and the Search button never reached the results page.
- B6: clicks survived deletion of their searches and re-attached after `TRUNCATE`; uninstall kept the clicks table.
- B7: an expired nonce (`-1`) was shown as "No results found".
- B8: list settings were merged by index, so post types and WooCommerce fields could not be narrowed.
- B9: aborted requests showed errors and could overwrite newer results.
- B10: clicks on products matched by category, tag or attribute were rejected.
- B11: widget results never reported clicks, understating CTR.
- B12: dates, filters and daily groups used UTC days.
- B13: the page type filter compared slugs with stored labels.
- B14: hidden and shop-only products appeared in live search.
- B15: `button_text`, `show_button` and `limit` were ignored by the AJAX form.
- B16: the unused WooCommerce "focus overlay" option was removed.
- B17: two different "Total Searches" values on the Analytics screen.
- B18: the recent searches label stated "latest 20".
- B19: duplicate element IDs with two live search forms on one page.
- B20: paging and reloads recorded the search again.
- B21: two ignored block attributes and an internal name in the editor. Blocks saved by 1.1.0 still load as valid.
- B22: `%` and `_` in analytics filters were not escaped for `LIKE`.
- B23: a debug HTML comment was printed on admin pages.
- B25: the classic widget hooked `widgets_init` after it had fired and was never registered.
- "Load all public post types" disabled every checkbox on the page, including WooCommerce options.
- "Settings saved" was not shown, and admin notices rendered inside the plugin header.
- The "Most Clicked Products" panel overflowed its grid.
- Searches opened from Popular or Trending links counted toward the lists, so listed terms kept rising.
- A deleted account's searches and clicks stayed linked to its old user ID, out of reach of the personal data eraser.
- On WordPress 6.2 to 6.4, a shortcode without attributes (for example `[searchlens_popular]`) caused a fatal `TypeError`, because those versions pass an empty string instead of an array.
- Uninstall left the classic widget's `widget_vplens_search_widget` option behind.
- CSV export relied on `fputcsv()`'s default escape character, which PHP 8.4 deprecates, so every exported row raised a deprecation notice.

### Known limitations
- B24 (multisite: cron and uninstall only for the activating site) is planned for 1.3.0.
- Multisite: WordPress reports removing a user from one site as `deleted_user`, so that site's searches and clicks for the user are deleted. Deleting a user from the whole network cleans only the tables of the site where the deletion runs (part of B24).
- Popular and Trending count searches, not visitors, so one visitor repeating a search raises its count. Raise the minimum or use approve-list mode on busy sites.
- Accounts deleted before 1.2.0 keep their linked searches and clicks; nothing removes them retroactively.

## [1.1.0] - 2026-08-27

### Added
* Search Form Design Customizer page in the admin menu.
* Real-time live-preview sidebar with state controls and viewport simulators.
* Automatic generation and output of customizable `--vplens-*` CSS variables.
* Multi-layout settings supporting Inline, Stacked (Full-Width), and expandable Compact form designs.
* Styling overrides for input placeholders, borders, padding, and sizes.
* Styling overrides for button colors, icons, borders, and typography.
* Styling overrides for suggestion dropdown shadows, radius, and margins.
* Styling overrides for WooCommerce search suggestions, prices, categories, SKU, stock status, and badges.
* Reverted to standard WordPress Dashicons in forms and widgets.

### Changed
- Adapted widgets and shortcodes to inherit styles from the Design Customizer's CSS properties.

### Removed
- Removed the old `form_style` settings parameter from widgets, blocks, and shortcodes.
- Removed custom SVG markups from widgets and form structures.
- Removed suggestion box focus overlay options from AJAX search script.

## [1.0.0] - 2026-07-29

### Added
* Native WordPress search tracking (captures default site search events).
* Real-time AJAX search tracking and analytics capabilities.
* Interactive administration Analytics Dashboard.
* Aggregate overview boxes (Total searches, Unique searches, No-result searches).
* Log feeds showing recent search queries.
* Aggregated views for top searched keywords and rising trending searches.
* Result count tracker logging standard query sizes.
* Extensible page details logging (page title, page URL, page type, and referrer).
* Advanced logs filters (filtering by date range, search terms, and page metadata).
* CSV Export for search statistics inside the Tools menu.
* Classic WordPress widget support.
* Gutenberg block rendering matching search forms.
* Public Shortcode integrations:
  * `[searchlens_form]`
  * `[searchlens_ajax_form]`
  * `[searchlens_popular]`
  * `[searchlens_trending]`
* Configuration options to manage searchable public post types.
* Customizable AJAX search threshold and bounds parameters.
* Fully responsive layout design matching WordPress admin dashboard styles.
* Data privacy-first design storing all logs locally (no IP logging, no third-party APIs).
* PSR-4 autoloader structures and clean DI container setups.
* WordPress Coding Standards (WPCS) rules compliance.
