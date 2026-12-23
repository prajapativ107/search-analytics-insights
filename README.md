# SearchLens – Search Analytics & Insights

Track WordPress search activity with powerful analytics, AJAX search support, Gutenberg blocks, widgets, CSV export, and privacy-friendly reporting—all inside your WordPress dashboard.

[![WordPress Version](https://img.shields.io/wordpress/v/search-analytics-insights.svg)](https://wordpress.org/plugins/search-analytics-insights/)
[![WordPress Tested Version](https://img.shields.io/wordpress/plugin/tested/search-analytics-insights.svg)](https://wordpress.org/plugins/search-analytics-insights/)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D%208.0-8892bf.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

---

## Description

**SearchLens – Search Analytics & Insights** helps you understand exactly what your visitors are searching for on your WordPress website.

Monitor search activity, discover popular search terms, identify searches with no results, and improve your website's content using actionable analytics.

Unlike third-party analytics services, SearchLens stores all search data locally inside your WordPress database, making it lightweight, privacy-friendly, and easy to use.

Whether you use the default WordPress search or AJAX-powered search, SearchLens records every search and presents meaningful insights through a clean analytics dashboard.

### Why SearchLens?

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

---

## Features

* **Native WordPress search tracking** - Track and log default WordPress searches.
* **AJAX search tracking** - Capture and monitor AJAX-powered search queries.
* **Powerful analytics dashboard** - View overall search metrics and statistics.
* **Total searches overview** - Track the total number of searches performed.
* **Unique searches overview** - Monitor unique search terms and counts.
* **No-result search tracking** - Identify search terms that returned zero results.
* **Search Fixes** - When a search finds nothing, send visitors to a chosen product, page or category, or show the results of another search.
* **Recent search activity** - Review a live feed of recent search queries.
* **Top searched keywords** - Identify the most frequently searched terms.
* **Trending searches** - Spot rising search terms and popularity trends.
* **Search result count tracking** - Log the number of search results returned for each query.
* **Track page details** - Log the page title, page URL, page type, and referrer for every search.
* **Advanced analytics filters** - Filter search logs by search term, page title, page type, and date range.
* **Date range presets and chart** - Last 7, 30 or 90 days, all time or a custom range, with a searches-over-time chart and table view.
* **Tracking modes** - Cookie-free (default), Standard with a 30-minute session cookie, or Off. Standard mode respects the WP Consent API.
* **Exclusions** - Leave out bots, chosen user roles, link and email-like terms, and your own blocked terms.
* **Moderated public lists** - Popular and Trending lists show only searches that found results, meet a minimum count and are not blocked, with an optional approved list.
* **Privacy tools** - Personal data export and erasure, and suggested privacy policy text that follows your settings.
* **CSV export** - Export search data reports to CSV format for external analysis, with UTC and site-time columns.
* **Search widget** - Use the classic SearchLens widget to display search forms.
* **Gutenberg Search Widget block** - Easily add a search block to pages and posts.
* **Search shortcodes** - Insert search forms and lists using simple shortcodes.
* **Configurable searchable post types** - Select which post types are searchable.
* **Configurable AJAX search settings** - Fine-tune thresholds, search limits, and behaviors.
* **Responsive admin interface** - Access your search insights on any device.
* **Lightweight and fast** - Optimized query performance to ensure zero impact on site speed.
* **Privacy-friendly** - Keeps all search data local without storing IP addresses.
* **Stores data locally** - Self-host your analytics data directly within WordPress.
* **No third-party services** - Runs 100% independently without external API connections.
* **Built following WordPress Coding Standards** - Secure, structured, and compliant code.

---

## Screenshots

*Screenshots are located in the `assets/` directory.*

1. **Dashboard Overview** - Modern and responsive WordPress admin interface displaying aggregate search charts, totals, and unique queries.
2. **Detailed Analytics** - Filters by date, keyword, and result counts, displaying individual search logs.
3. **Top Terms & Activity** - Overview of popular keywords and recent activity.
4. **Configuration Settings** - Controls for custom post types and AJAX thresholds.

---

## Installation

1. Upload the plugin files to the `/wp-content/plugins/search-analytics-insights/` directory, or install the plugin directly through the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Open **SearchLens** from the WordPress admin menu.
4. Configure your preferred search settings in the **Search Settings** tab.
5. Add the SearchLens widget, Gutenberg block, or shortcode wherever required.

---

## Usage & Integration

### Gutenberg Block

SearchLens includes a dedicated **Gutenberg Search Widget** block. 
1. Open the Block Editor on any page/post.
2. Search for the **SearchLens** block and add it to your page layout.
3. Use the block sidebar options to customize placeholders, button text, and AJAX behaviors.

### Shortcodes

You can display search forms and popular/trending queries anywhere on your site using the following shortcodes:

#### Standard Search Form
```text
[searchlens_form placeholder="Search..." button_text="Search"]
```

#### AJAX Search Form
```text
[searchlens_ajax_form placeholder="Search..." limit="10"]
```

#### Popular Searches
```text
[searchlens_popular limit="5" show_count="true"]
```

#### Trending Searches
```text
[searchlens_trending limit="5" title="Trending Searches"]
```

---

## Frequently Asked Questions

### Does SearchLens support AJAX search?
Yes. SearchLens supports real-time AJAX search tracking and analytics.

### Does it work with Custom Post Types?
Yes. Under the Settings tab, you can select which public post types (e.g., portfolio, products) are allowed to be searched.

### Does it support Gutenberg?
Yes. A native Gutenberg block is included to drop search inputs onto any block-enabled layout.

### Can I export analytics?
Yes. You can export the search analytics logs to CSV under the **Tools** tab.

### Does SearchLens store IP addresses?
No. To protect visitor privacy and maintain compliance with data privacy regulations (like GDPR), raw IP addresses are never recorded or stored.

### Does SearchLens set cookies?
Only in Standard mode, which sets `vplens_session` to link the searches of one visit. It expires 30 minutes after the visitor's last search. When a WP Consent API plugin is active, the cookie is set only after the visitor allows statistics. Cookie-free mode (the default for new sites) and Off set no cookies.

### Does it help with GDPR requests?
SearchLens keeps its data in your WordPress database and sends nothing to outside services. Searches and clicks by logged-in users are included in the WordPress personal data export and erasure tools, and they are deleted when the user account is deleted. Suggested privacy policy text is added to the Policy Guide. Compliance depends on your whole site, so review the settings with your privacy adviser.

---

## Contributing

Contributions are welcome! Please read our [CONTRIBUTING.md](CONTRIBUTING.md) for details on our code of conduct and the process for submitting pull requests to the project.

### Local Development Setup
1. Clone the repository into your local WordPress plugin directory.
2. Run `composer install` to set up the linting and test tools.
3. Build frontend assets if modifying Gutenberg blocks.

### Running the tests
The PHPUnit suite uses the WordPress test library and a MySQL database that it may empty:

```bash
bash bin/install-wp-tests.sh wordpress_tests root root 127.0.0.1 latest
composer test
```

Use a database created only for the tests. Set `WP_TESTS_DIR` if the test library is not in the system temp folder.

---

## Bug Reports

Found a bug? Please report it using our GitHub issue tracker. Make sure to use the Bug Report template and search existing issues first.

For security-related issues, please refer to our [Security Policy](SECURITY.md) instead of creating a public issue.

---

## Security Policy

We take security seriously. Please read our [SECURITY.md](SECURITY.md) to understand supported versions and how to report vulnerabilities responsibly.

---

## Changelog

### 1.3.0 (December 23, 2026)
* **Search Fixes**: when a search finds nothing, send visitors to a chosen product, page or category, or show the results of another search. Use **Fix** next to a search with no results, or manage every fix on the new Search Fixes page.
* **Suggestions**: matching content and categories, and similarly spelled searches that find content on their own.
* **Reporting**: a search answered by a fix is recorded with the results the visitor gets. Popular and Trending lists leave out searches that have a fix.

### 1.2.0 (December 16, 2026)
* **Reliable data**: one live search is one row, dates follow the site's time zone, clicks are cleaned up with their searches, and settings no longer reset other sections on save.
* **Privacy controls**: Cookie-free, Standard and Off tracking modes, WP Consent API support, exclusions, personal data export and erasure, and settings-aware privacy policy text.
* **Moderated public lists**: minimum count, blocklist and approved-list mode for Popular and Trending searches. Searches opened from the lists are not counted again.
* **Reporting**: date range presets, a searches-over-time chart, no-results share and live search click-through rate.
* **WooCommerce**: hidden and shop-only products are excluded from live search, and SKU, category and tag search work again after a settings save.
* **Testing**: PHPUnit suite and a CI matrix for PHP 8.0–8.5 on WordPress 6.2 and latest.
* **Before updating**: tracking, live search, WooCommerce and CSV export behave differently. See the upgrade notes in [CHANGELOG.md](CHANGELOG.md).

### 1.1.0 (August 27, 2026)
* **Design Customizer**: Added a live-preview Design Customizer page allowing admin users to dynamically customize search input, search button, layouts (inline, full-width, compact), suggestions dropdown list, WooCommerce product results, hover styles, and sale/featured badges.
* **Dynamic CSS Variables**: Implemented automatic dynamic CSS variables generation and injection on frontend (`wp_head`) and admin (`admin_head`) hooks.
* **Layout Improvements**: Introduced a new collapsible sidebar customizer, state toggles for suggestions in the preview panel, and support for desktop and mobile preview boundaries.
* **Cleanups**: Removed the old static search form styles, focus overlay backdrops, and replaced custom inline SVGs with standard WordPress Dashicons.

### 1.0.0 (July 29, 2026)
* Initial public release containing native search tracking, real-time AJAX search suggestions, aggregate analytics dashboard, Gutenberg blocks, classic widgets, and CSV export.

See the full history of changes in [CHANGELOG.md](CHANGELOG.md).

---

## Development Workflow

To contribute to SearchLens, please follow this simple development workflow:

1. **Clone the Repository**:
   ```bash
   git clone https://github.com/prajapativ107/search-analytics-insights.git
   cd search-analytics-insights
   ```
2. **Create a Feature Branch**:
   ```bash
   git checkout -b feature/your-feature-name
   ```
3. **Make Changes**:
   Implement your enhancements, bug fixes, or modifications inside the plugin.
4. **Run Local Validations**:
   Ensure dependencies are installed and run lint tests locally to verify coding standards compliance:
   ```bash
   composer install
   composer run lint
   composer test
   ```
5. **Commit Changes**:
   Write a clear, descriptive commit message and commit your changes:
   ```bash
   git commit -am "Add descriptive message about your changes"
   ```
6. **Push to GitHub**:
   Push the feature branch to your fork or origin repository:
   ```bash
   git push origin feature/your-feature-name
   ```
7. **Open a Pull Request**:
   Go to the GitHub repository and open a Pull Request targeting the `main` branch. GitHub Actions will automatically run the CI pipeline to validate your contribution.

---

## Credits

* Maintained by [Vivek Prajapati](https://github.com/prajapativ107)
* All Contributors and Open Source projects used.

---

## License

This project is licensed under the GPL-2.0-or-later License - see the [LICENSE](LICENSE) file for details.
