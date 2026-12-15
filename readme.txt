=== DrTalks AI: AI Chat Assistant for Your Website ===
Contributors: drtalkstech
Tags: chatbot, ai chatbot, ai assistant, chat widget, product recommendations
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.0
Stable tag: 1.1.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI chat assistant that answers visitor questions from your website content and recommends products from your connected store.

== Description ==

DrTalks AI puts a chat assistant on your WordPress site that knows your content and your store. Visitors ask a question in their own words and get an answer drawn from your pages. When the answer involves something you sell, the assistant shows the product and sends them to your store to buy it.

It was built with health practitioners and experts in mind, for practices that publish a lot of content and sell supplements or other products alongside it.

= Connect your store =

Link your store in your DrTalks AI dashboard and the assistant learns your catalog. Visitors who ask about a product, a protocol or what you recommend get an answer with the product and a link straight to its page in your store.

* Works with Shopify, Fullscript and GetHealthy.store.
* Your catalog stays in sync, so the assistant recommends what you sell today.
* Visitors buy on your store. The chat sends them to the product page and your store handles checkout.
* Purchase tracking shows which orders started in a chat.

= What your visitors get =

* Answers at any hour, based on your pages, articles and FAQs.
* A link to the right page in each answer, so they don't have to dig through menus.
* Suggested questions to start from, written by you or generated from your content.

= What you control =

* The content. DrTalks AI reads your website and builds a knowledge base from it. You can add documents and extra pages of your own.
* The goal. Choose what the assistant leans toward: recommending your products, sending people to your booking page, answering questions, or pointing to your articles and guides.
* The look. Set the colors, welcome message and position in your DrTalks AI dashboard.
* Where it appears. Hide the chat on any page from the plugin settings.

= What the plugin does =

The plugin connects your WordPress site to your DrTalks AI account. You paste in two values and it loads the chat on your site. There are no theme files to edit.

* Setup takes two fields: your Widget ID and your website domain.
* The script loads with `defer` by default, so it doesn't hold up your page.
* Hide the chat on the homepage, search results, 404 pages, the blog index or archives.
* With WooCommerce active, hide it on the cart, checkout, My Account and order confirmation pages.
* With WooCommerce active, the plugin adds DrTalks purchase tracking to your store pages and order confirmation page. You can turn it off in the plugin settings.
* Hide it on specific URLs or paths, with `*` wildcards for sub-paths (for example `/my-account/*`).

= What you need =

A DrTalks AI account with an active subscription. Sign up at drtalks.ai. The chat itself is provided by the DrTalks service, which is described in the External services section below.

== Installation ==

1. In your WordPress admin, go to Plugins → Add New, search for "DrTalks AI", then install and activate it.
2. Log in to your DrTalks AI account at drtalks.ai and open Setup & Docs → Installation Docs for your site.
3. Copy the Widget ID and Website URL shown there.
4. In WordPress, go to Settings → DrTalks AI, paste both values and click Save Settings.
5. Open your site in a new tab. The chat button appears in the corner.
6. To recommend your products, connect your store under Integrations in your DrTalks AI dashboard.

== Frequently Asked Questions ==

= Do I need a DrTalks AI account? =

Yes. The plugin connects your site to the DrTalks AI service, which needs an account and an active subscription. You can sign up at drtalks.ai.

= Can the assistant recommend my products? =

Yes. Connect your Shopify, Fullscript or GetHealthy.store store in your DrTalks AI dashboard. The assistant learns your catalog and includes the right product, with a link to your store, when a visitor asks about it.

= Can visitors buy inside the chat? =

No. The chat links to the product page in your store, and the purchase happens there.

= Does it work with a WooCommerce store? =

Not yet. Store connections are available for Shopify, Fullscript and GetHealthy.store. On a WooCommerce site the assistant still answers questions from your content, and you can hide it on your cart, checkout and account pages. The plugin also adds DrTalks purchase tracking to a WooCommerce store, so there is no tracking code to paste in by hand.

= Where do the answers come from? =

From your own content. DrTalks AI reads your website and builds a knowledge base from your pages, posts and FAQs. You can add more content to that knowledge base from your dashboard.

= Can I decide what the assistant focuses on? =

Yes. In your DrTalks AI dashboard you set the goal, such as recommending your products, sending visitors to your booking page, answering questions about your services, or pointing people to your articles.

= Will it slow down my site? =

The script loads with `defer` by default, which lets your page render first and loads the chat afterward.

= Where do I find my Widget ID? =

Log in at drtalks.ai and open Setup & Docs → Installation Docs for your site. The plugin's settings page links straight to it. The Widget ID looks like `widget_yoursite-com_xxxxxxxx`.

= Do I need to enter http:// or www. in the domain field? =

No. Paste the full website URL if you like. The plugin keeps only the domain when you save, and removes `http://`, `https://`, `www.` and anything after the domain.

= The chat isn't showing. What should I check? =

Check that both the Widget ID and the website domain are saved, and that the domain matches the one your site runs on. Then check that the page you're viewing isn't hidden by a page type or URL rule in the plugin settings.

= What does purchase tracking do on a WooCommerce site? =

When WooCommerce is active and the chat is set up, the plugin loads the DrTalks purchase tracking script on your store pages, cart and checkout, and reports each order on the order confirmation page. It sends the order number, total, currency and the products bought, and no customer details. It keeps running on pages where the chat is hidden. To turn it off, untick Purchase tracking on the settings page.

= How do I hide the chat on certain pages? =

On the settings page, tick the page types to hide it on, or list URLs or paths (one per line) in the Specific URLs box. Use `*` as a wildcard to match any sub-path, for example `/my-account/*`.

= What happens to my settings if I delete the plugin? =

They're kept. Deleting the plugin removes only its files, so your settings are picked up again if you reinstall. Deactivating keeps them too.

= Where can I get help? =

Setup guides are at drtalks.ai/docs. For anything else, email support@drtalks.com.

== External services ==

This plugin connects to the DrTalks chat widget service, provided by DrTalks, to display the chat widget on your site.

What is loaded, and when: the plugin loads the DrTalks chat widget script from `cdn.drtalks.ai` (https://cdn.drtalks.ai/v1_0_4/drtalks-doctors-widget.min.js) on front-end pages of your site that are not excluded on the settings page. Nothing is loaded until a site administrator has entered a Widget ID (and website domain) on the settings page. The script is not loaded in the WordPress admin.

What data is sent: the Widget ID and the site domain entered on the settings page are added to the script tag as the `data-widget-id` and `data-site-domain` attributes, so they are available to the DrTalks service. As with any script loaded from a third-party server, the visitor's browser requests the file from `cdn.drtalks.ai`, which exposes standard request information such as the visitor's IP address and browser user agent to that server.

With WooCommerce active, the plugin also connects to the DrTalks purchase tracking service, provided by DrTalks, to show which orders started in a chat. It can be turned off with the Purchase tracking option on the settings page.

What is loaded, and when: the plugin loads the DrTalks purchase tracking script (https://drtalks.ai/dtai-pixel.js) on every front-end page of your site, including the cart, checkout and order confirmation pages, and including pages where the chat is hidden. Nothing is loaded unless WooCommerce is active, a Widget ID and website domain are saved, and Purchase tracking is on. The script is not loaded in the WordPress admin.

What data is sent: when a visitor arrives from a chat product link, the script saves the chat click ID from the link in a first-party cookie named `dtai_cid` for 30 days. On the WooCommerce order confirmation page, the script sends the order to `drtalks.ai`: the order number, order total, currency, and the SKU (or product ID), quantity and price of each item, along with the address of the page, your site's domain, and the chat click ID if the visitor has one. No customer name, email or address is sent. As with any script loaded from a third-party server, the visitor's browser requests the file from `drtalks.ai`, which exposes standard request information such as the visitor's IP address and browser user agent to that server.

Only if the site owner agrees, the plugin also tells DrTalks which sites run it, so DrTalks knows which versions are in use and can support them. The settings page asks first, with Share and Skip. Nothing is sent unless Share is chosen, and it can be turned off at any time with the "Share plugin and site version with DrTalks" switch on the settings page.

What is sent, and when: your site's address, the plugin version, the WordPress and PHP versions, and whether the plugin was just connected, updated, checked in or deactivated, sent to `https://account.drtalks.com/wp-json/drtalks/v1/plugin-installs/ping`. Once sharing is on and a Widget ID is saved, it is sent right away, after the plugin, WordPress or PHP is updated, once a day, and when the plugin is deactivated. No content, visitor or customer data is sent.

DrTalks AI terms of service: https://drtalks.ai/terms
DrTalks AI privacy policy: https://drtalks.ai/privacy
DrTalks privacy policy (account.drtalks.com): https://drtalks.com/privacy-policy

== Changelog ==

= 1.1.2 =
* Changed: sharing your plugin and site version with DrTalks is now off until you agree. The settings page asks first, with Share and Skip, and a Sharing switch lets you change it later. Nothing is sent until you choose Share.

= 1.1.1 =
* New: once a Widget ID is saved, the plugin tells DrTalks which version this site runs (site address, plugin, WordPress and PHP versions). See External services.

= 1.1.0 =
* New: with WooCommerce active, the plugin adds DrTalks purchase tracking to your store pages, cart and checkout, and reports orders on the order confirmation page.
* New: a Purchase tracking option on the settings page to turn it off.
* New: a redesigned settings page, with a status at the top that tells you when the saved domain doesn't match your site.
* New: links from the settings page straight to your site's Installation Docs and store integrations in the DrTalks AI dashboard.

= 1.0.1 =
* New: the settings page explains how to connect your Shopify, Fullscript or GetHealthy.store store.
* Improved: URL rules now ignore capital letters and a missing leading slash, and accept your domain without `https://`.
* Improved: a rule ending in `/*` also covers the parent page.
* Improved: the Website Domain field keeps only the domain, so a pasted URL with a path no longer stops the chat from loading.
* Fixed: URL rules on sites installed in a subdirectory.
* Fixed: a rule with a query string no longer hides the chat on every page with the same path.
* Removed: the Login page and RSS feed options, which had no effect.

= 1.0.0 =
* Initial release.
