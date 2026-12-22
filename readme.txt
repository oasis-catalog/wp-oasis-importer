=== Oasiscatalog Importer ===
Contributors: oasisvisheratinnikolay
Tags: Oasiscatalog, products, catalog, import
Requires at least: 5.8
Tested up to: 7.0
Stable tag: 3.0.5
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Plugin for downloading and updating products from www.oasiscatalog.com

== Description ==

**Oasiscatalog - Product Importer**

A professional solution for integrating your WordPress store with the OasisCatalog wholesale catalog. The plugin automatically imports products, prices, inventory, and descriptions, saving you time on manually populating your website.

**Requirements:**
- Active WordPress with WooCommerce
- API key and UserID from your [OasisCatalog account](https://www.oasiscatalog.com/cabinet/integrations)

**Main functions:**

🔄 **Automatic Sync**
- Regular product and inventory updates
- Automatic product creation in WooCommerce
- Price and promotion syncing

🎯 **Flexible settings**
- Select specific sections and categories in OasisCatalog
- Set up filters by manufacturer, price, and availability
- Flexible markup system (fixed, percentage)
- Convert features to WooCommerce attributes

⚡ **Performance Optimization**
- Background data loading
- Import process logging
- Processing large product volumes
- Support for variable products

**Quick Start:**
1. Install and activate the plugin
2. Obtain an API key in your OasisCatalog account
3. Configure import rules in the WordPress admin panel
4. Run synchronization

Automate your business with OasisCatalog!

== Frequently Asked Questions ==

= Don't have an API key? Not an Oasis partner? =

Become one! [More information here](https://www.oasiscatalog.com/site/become-dealer)

= Do you have questions about our catalogues? =

You can find detailed information on our [website](https://www.oasiscatalog.com/).
Or [contact us](https://www.oasiscatalog.com/contact).

= Where can I report bugs? =

Report bugs on the [GitHub repository](https://github.com/oasis-catalog/wp-oasis-importer)

== Installation ==

1. Install and activate the plugin
2. Obtain an API key in your [OasisCatalog account](https://www.oasiscatalog.com/cabinet/integrations). Not an Oasis partner? Become! [More information here](https://www.oasiscatalog.com/site/become-dealer)
3. Configure import rules in the WordPress admin panel
4. Run synchronization

== Changelog ==

= 3.0.5 - 2026-12-22 =
- added 1-to-many category mapping (one Oasis category to multiple WooCommerce categories)
- added WordPress Abilities API support (WP 6.9+ / MCP Adapter)

= 3.0.4 - 2026-06-15 =
- fix branding
- fix update price

= 3.0.3 - 2026-05-26 =
- when upgrading from the old version of the plugin, Oasis products will be deleted and reloaded. Please be prepared for this.
- fix select grouping
- optimization

= 3.0.2 - 2026-03-27 =
- added option show not available products
- added option to select grouping
- changed import mechanism using WordPress
- fix bug and optimization

= 3.0.1 - 2026-01-30 =
- fix bug and optimization

= 3.0.0 - 2025-12-23 =
- publication

== Screenshots ==

1. Launch settings
2. Select categories
3. Filters and price settings

== External services ==

This plugin connects to the API to retrieve data from the Oasis catalog. Product attributes, descriptions, brands, and logo application methods are included.

The plugin can also transfer information about orders from your website that include OasisCatalog products to your OasisCatalog personal account.

To connect to the API, you need a key from your [personal account](https://www.oasiscatalog.com/cabinet/integrations)

== External Libraries ==

The plugin includes/uses:
1. **Bootstrap**, Version: 5.3.3, License: MIT, [https://getbootstrap.com/](https://getbootstrap.com/)
2. **Oasis-catalog/branding-widget**, Version: 1.3.0, License: ISC, [https://www.npmjs.com/package/@oasis-catalog/branding-widget/](https://www.npmjs.com/package/@oasis-catalog/branding-widget/)