=== TryOn Virtual – AI Virtual Try-On for WooCommerce ===
Contributors: virtualtryon
Tags: virtual try-on, woocommerce, fitting room, ai, try before you buy
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let shoppers see your products on themselves. AI virtual try-on on your WooCommerce product pages, set up in minutes.

== Description ==

TryOn Virtual adds a virtual try-on button to your WooCommerce product pages. A shopper uploads a photo and, a few seconds later, sees your product on themselves. It answers the question product photos cannot: how will this look on me?

It works with the product photos you already have. No photoshoot, no 3D models, nothing for shoppers to install.

= How it works =

1. Install the plugin and connect your TryOn account (free to create).
2. Tell TryOn what you sell: clothing, shoes, jewelry, eyewear, watches or bags.
3. Switch try-on on for your products: all of them, some store categories, or one by one.
4. The try-on button appears under Add to cart once each product is ready, usually within a couple of minutes.

= Features =

* AI photo try-on for clothing, shoes, jewelry, eyewear, watches, bags and luggage
* Works with block themes (a TryOn Button block placed under Add to cart for you) and classic themes
* `[tryon_virtual_button]` shortcode for page builders and custom templates
* Switch try-on on for the whole catalog or by store category, and see each product's status at a glance
* Map your store categories to TryOn categories once; new products follow automatically
* Style the button (text, colors, corner radius, size, alignment) with a live preview
* Plan and monthly usage right in WP Admin
* Fast product pages: nothing waits on TryOn while a page loads, and TryOn's script loads only on product pages with try-on

= Who it is for =

Fashion, footwear, jewelry, eyewear and accessories stores that want fewer "will it suit me?" doubts and fewer returns.

== Installation ==

1. In WP Admin, go to Plugins → Add New, search for "TryOn Virtual" and install the plugin. WooCommerce must be active.
2. Activate it and open TryOn in the WP Admin menu. Setup starts.
3. Open TryOn and click Connect with TryOn; sign up or log in, then confirm.
4. Choose your main product category and switch try-on on for your products.
5. Open a product page: the try-on button is under Add to cart once the product is ready.

If your theme or page builder uses its own product template and the button does not appear, add the `[tryon_virtual_button]` shortcode to that template.

== Frequently Asked Questions ==

= Do I need a TryOn account? =

Yes. TryOn creates the try-on images on its servers, and your account holds your plan and usage. The account is free to create, and the free plan includes AI try-ons every month.

= How much does it cost? =

The plugin is free. TryOn has a free plan and paid plans with more try-on opens and AI try-ons per month. See https://tryonvirtual.com/pricing.

= Does it work with my theme? =

Block themes get the TryOn Button block under Add to cart automatically; you can move it in the Site Editor. Classic themes show the button under Add to cart. For page builders with a custom product template, use the `[tryon_virtual_button]` shortcode.

= Which products work best? =

Products shoppers wear: clothing, shoes, jewelry, eyewear, watches and bags. A clear photo of the product on its own, on a plain background, gives the best results.

= Will it slow down my store? =

No. Whether a product has try-on is stored in your site, so product pages never wait for TryOn. TryOn's script loads deferred, and only on product pages where try-on is on.

= The button does not appear. What should I check? =

Open TryOn → Products and check the product shows "Live". Clear your page cache. On block themes, check the TryOn Button block is still in the product template. With a page builder, add the shortcode.

= Where do shoppers' photos go? =

A shopper's photo goes from their browser to TryOn to create their try-on image. Nothing is stored in your WordPress site. Suggested privacy policy text is added under Settings → Privacy.

== External services ==

This plugin connects your store to TryOn Virtual, a virtual try-on service run by TryOn Virtual (https://tryonvirtual.com). The try-on images are created on TryOn's servers, so the plugin does not work without a TryOn account.

= TryOn Virtual API (api.integration.tryonvirtual.com) =

Used from WP Admin and from your site's background jobs, never during a shopper's page view.

* When you connect: the one-time code you get back from TryOn is exchanged for an API key and your shop ID. If you connect with a pasted API key instead, the key is checked and your shop ID is looked up.
* When you switch try-on on for a product, and when you later save that product: its title, its URL slug, its WooCommerce product ID, its TryOn category and up to four of its images are sent, so TryOn can prepare the try-on.
* Every ten minutes while connected, and when you open the TryOn screens: the status of your try-on products and your plan's usage are read.
* When you switch try-on off, or trash or delete a product: TryOn is told to switch try-on off for it.
* When you disconnect a store that was connected with Connect with TryOn: TryOn is asked to revoke that store's key.
* Every request carries your API key and identifies the plugin version and your site's address.

= TryOn Virtual storefront (widget.tryonvirtual.com, widget.tryoncdn.com, assets.tryoncdn.com) =

Used only on product pages where try-on is on. On each view of such a page, the shopper's browser loads the try-on script from widget.tryonvirtual.com; the request names your shop ID and the WooCommerce product ID. The script loads the try-on window from widget.tryoncdn.com and product images from assets.tryoncdn.com. As with any web request, these servers receive the shopper's IP address and browser details. When a shopper uses try-on, the photo they choose and the product they are viewing are sent to TryOn to create their try-on image.

= TryOn Virtual panel (panel.tryonvirtual.com) =

Links open there in a new tab: billing and analytics, API keys. Nothing is sent from your site by these links.

When you click Connect with TryOn, your browser goes to panel.tryonvirtual.com carrying your site's WordPress address and site name, so you can sign up or log in and confirm the connection. The one-time code TryOn returns is exchanged at api.integration.tryonvirtual.com. Nothing is sent until you click Connect.

TryOn Virtual terms of service: https://tryonvirtual.com/terms-of-service
TryOn Virtual privacy policy: https://tryonvirtual.com/privacy-policy

== Source code ==

The admin screens and the block are built from the `src` folder in this plugin with `@wordpress/scripts` (`npm install && npm run build`). The built files are in `build`. Development happens on GitHub: https://github.com/tryonvirtual/tryon-virtual-try-on

Documentation: https://docs.tryonvirtual.com/woocommerce/install/

== Screenshots ==

1. A shopper sees the product on their own photo.
2. The try-on button under Add to cart.
3. Setup: click Connect with TryOn, then sign up or log in and confirm.
4. Products: switch try-on on and see each product's status.
5. Style the button, with a live preview.
6. Dashboard: products live, being prepared, and this month's usage.

== Changelog ==

= 1.1.0 =
* One-click connect: click Connect with TryOn, sign up or log in, and confirm. No copying keys. Pasting an API key still works.
* Disconnecting revokes the key of a one-click connection on the site that made it. A pasted key, or a copy of the site (staging), never revokes it.
* The dashboard shows Connect with TryOn when the store is not connected, in place of the old numbers.

= 1.0.0 =
* First release: AI photo try-on for WooCommerce, setup wizard, products screen, category mapping, button styling, TryOn Button block and shortcode, plan and usage.

== Upgrade Notice ==

= 1.1.0 =
Adds one-click Connect with TryOn.

= 1.0.0 =
First release.
