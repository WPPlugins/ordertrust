=== OrderTrust – COD Fake Order Protection for WooCommerce ===
Contributors: webdev151
Tags: cash on delivery, fake orders, fraud, blacklist, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stop fake and refused cash-on-delivery orders. Blocklist, phone checks, order limits, a "Refused delivery" status and a trust badge on every order.

== Description ==

Every refused cash-on-delivery (COD) order costs you shipping both ways, packing time and stock that sits on a courier's truck. OrderTrust stops the worst of them before you ship.

Try the settings in the [live demo](https://webdev151.com/en/demo.html) or read the [setup guide](https://webdev151.com/en/guide.html).

**What it does**

* **Trust badge on every order.** The orders list shows each customer's history at a glance: New, Trusted, Risky or Blocked, with delivered ✓ and refused ✗ counts.
* **"Refused delivery" order status.** Mark an order as refused when the customer does not accept it, one by one or in bulk. OrderTrust remembers the customer.
* **Hide cash on delivery for customers who refused before.** They can still pay online, so you keep the good sale and skip the risky one.
* **Blocklist.** Phone numbers, emails, whole email domains and IP addresses.
* **Block or unblock from anywhere.** One click on the order screen, a quick link in the orders list, a button on the customer's user profile, or many customers at once with the bulk actions on the orders and users lists.
* **Overview dashboard.** Orders stopped in the last 30 days, money saved, refused deliveries and the latest stopped orders, with customer details partly hidden.
* **Smart phone matching.** 01012345678, +20 101 234 5678 and ٠١٠١٢٣٤٥٦٧٨ are the same number, so a blocked customer cannot slip back in by typing it differently.
* **Phone check.** Refuses numbers with too few or too many digits, 0000000000 or 123456789.
* **Order limit.** No more than a set number of orders from the same phone, email or IP address in a set number of hours.
* **Your own messages** for the customer when an order is refused.

**Works with**

* The classic checkout and the new block checkout.
* High-Performance Order Storage (HPOS) and the legacy orders screen.
* Any language. Arabic translation included.

**For developers**

* `ordertrust_skip_checks` filter: skip the checks for some orders.
* `ordertrust_check_result` filter: add your own checks; return a `WP_Error` to refuse an order.
* `ordertrust_order_refused` action: fires when OrderTrust refuses an order at checkout.
* `ordertrust_order_marked_refused` action: fires when an order is marked "Refused delivery".
* `ordertrust_customer_blocked` and `ordertrust_customer_unblocked` actions: fire when a customer is blocked or unblocked from the admin.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. Go to **WooCommerce → OrderTrust** and check the settings. The defaults work for most stores.
3. When a customer refuses a delivery, change the order status to **Refused delivery**.

== Frequently Asked Questions ==

= Does it slow down my checkout? =

No. It runs a few small database lookups when the customer places the order, and none on other pages.

= My customers type phone numbers in different formats. Does matching still work? =

Yes. OrderTrust keeps only the digits, turns Arabic-Indic digits into 0–9 and compares the last nine digits, so local and international formats match.

= Does it see orders placed before I installed it? =

The trust badge and the refused count use orders placed after OrderTrust was installed, and older orders once they are saved again. The blocklist works on every new order from the first minute.

= Can a blocked customer still order? =

No. Their order is refused at checkout with your message. Remove them from the blocklist in **WooCommerce → OrderTrust** to let them order again.

= Does it send my data anywhere? =

No. Everything stays in your WordPress database. OrderTrust does not call any outside service.

== Screenshots ==

1. Overview: orders stopped, money saved and the latest stopped orders.
2. Trust badge and the Block / Unblock link on the orders list.
3. Customer history and the Block button on the order screen.
4. Rules, with switches and the order limit.
5. The message a blocked customer sees at checkout.

== Changelog ==

= 1.0.0 =
* First release.
