=== DevLab Checkout Rules ===
Contributors: lucky2077
Tags: woocommerce, checkout blocks, checkout fields, conditional fields
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add conditional text, checkbox, dropdown, and date fields to WooCommerce Checkout Blocks.

== Description ==

Show additional checkout fields for every order, when the billing address has a company name, or when the cart matches selected products, product categories, an item count, a coupon, or a shipping requirement. Require an answer as needed. WooCommerce saves the answers with the order.

Requires WooCommerce 9.9 or later and a checkout page using the WooCommerce Checkout block. Date fields require WooCommerce 11.2 or later.

== Installation ==

1. Install and activate WooCommerce.
2. Activate DevLab Checkout Rules.
3. Open WooCommerce > Checkout Rules. Add a rule, enter the field label as the title, and choose the field type and condition.
4. Publish the rule to enable it.
5. Set the rule to Draft to disable it while keeping its label available for past orders. Trashing a rule retains its label until you permanently delete it.

Deleting the plugin preserves saved rules and order answers for reinstallation.

== Example rules ==

* Purchase order number. Set the field type to Short text, choose the billing company condition, and tick Required. Enable the Company field in the Checkout block settings.
* Gift message. Set the field type to Short text, choose the cart product condition, and select one or more eligible products. Leave Required unchecked to make the message optional.
* Delivery instructions. Set the field type to Dropdown, enter one choice per line, and choose the cart needs shipping condition.
* Gift message by category. Choose the condition that matches a product from any selected category, then choose Gifts. To hide a field when Gifts is present, use the condition that matches carts with no products from the selected categories. Variations use their parent product's categories, and parent categories include their subcategories.

== Screenshots ==

1. Review checkout rules and their conditions in WooCommerce admin.
2. Configure a gift message field for products in a selected category.
3. See the purchase order number and gift message on the Checkout block.

== Changelog ==

= 0.3.4 =
* Validate the minimum item count before retaining a rejected form and sanitize rule settings as they are read.

= 0.3.3 =
* Keep entered settings after an invalid save and show checkout rule messages when a save succeeds.
* Shorten the category search placeholder and simplify the rule list and editor.

= 0.3.2 =
* Add WooCommerce compatibility metadata, a translation template, and uninstall cleanup for temporary notices.

= 0.3.1 =
* Keep saved dropdown answers readable on past orders after choices are renamed or removed.

= 0.3.0 =
* Show or hide checkout fields based on selected product categories, including subcategories and product variations.

= 0.2.0 =
* Keep checkout field labels on past orders when a rule is trashed, pending, private, or scheduled.
* Flag unavailable products in the rule editor and list, and allow multiple products in a cart condition.
* Add dropdown fields and date fields on supported WooCommerce versions.
* Add conditions for minimum item count, coupon code, and shipping requirement.
* Add condition and status columns and show settings relevant to the selected rule.

= 0.1.0 =
* Add conditional text and checkbox fields for the WooCommerce Checkout block.
