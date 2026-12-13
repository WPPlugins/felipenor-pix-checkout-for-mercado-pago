=== Felipenor PIX Checkout for Mercado Pago ===
Contributors: Felipenor
Author URI: https://linkbio.co/Felipenor
Tags: pix, mercadopago, payment, store, checkout
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.0
Stable tag: 1.15.31
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A lightweight independent WordPress store with products, cart, checkout, customer accounts, order management, and PIX payments for Mercado Pago.

== Description ==

Accept PIX payments through Mercado Pago with a lightweight independent storefront built into WordPress. The plugin provides products, a cart, checkout, stock, customer accounts, and order management without requiring WooCommerce. This is an independent integration and is not affiliated with or endorsed by Mercado Pago.
The plugin's administration and customer-facing interface is currently in Brazilian Portuguese.

Features:
* Automatically creates Shop, Cart, Checkout, and Customer Area pages when activated.
* Products with image galleries, short descriptions, current prices, optional regular prices for promotions, and stock settings.
* Automatic sale and savings display when a regular price is higher than the current price.
* Per-product installment display preferences for a future credit-card integration, including an optional buyer installment selector. The current checkout accepts PIX payments only.
* A multi-item cart saved in the customer's browser.
* PIX checkout with a generated QR Code and copy-and-paste payment code.
* Payment status updates through Mercado Pago webhooks and status checks.
* An administration panel for products, orders, customers, store pages, checkout pages, custom fields, and settings.
* A Customer Area with WordPress customer accounts for accessing new orders without relying on email delivery.
* Customer registration is available only when WordPress membership registration is enabled. Account creation and login use WordPress core user APIs and authentication hooks so security plugins can apply their normal protections.
* Dedicated customer login, password-recovery, and password-reset pages without sending buyers to the WordPress login screen.
* The recovery and reset pages, with their shortcodes, are automatically created on activation and repaired when needed.
* Manual password-assistance requests when recovery email delivery fails, including an administrator notification and a secure password generator while keeping manual password entry available.
* Physical-order delivery tracking with fixed status updates, a free-text current location, tracking code, and a customer message.
* Custom checkout fields, including text, textarea, select, and checkbox fields, saved with each order.
* A product catalog displayed with shortcodes.
* Mercado Pago test mode for validating the integration before using production credentials.
* Optional Dark Mode with a floating visitor toggle, disabled by default and fully configurable from the plugin's Dark Mode screen.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the plugin ZIP from the WordPress admin.
2. Activate the plugin under Plugins. The Loja (Shop), Carrinho (Cart), Checkout, and Portal do Cliente (Customer Portal) pages are created automatically if they do not already exist.
3. Go to Felipenor PIX Checkout > Configurações (Settings) and configure your Mercado Pago credentials.
4. Go to Felipenor PIX Checkout > Produtos PIX (PIX Products) and add products with prices, images, descriptions, and stock settings.
5. The Shop page will display your products. You can edit the generated pages if needed.

== Video tutorial ==

Watch the Portuguese tutorial showing how to create a store with Felipenor PIX Checkout for Mercado Pago: https://www.youtube.com/watch?v=41bkG4qX6qw

== Mercado Pago credentials ==

1. Sign in to your account at https://www.mercadopago.com.br.
2. Open Your integrations or go to https://www.mercadopago.com.br/developers/panel/app.
3. Create an application or select an existing one.
4. Open Test > Test credentials or Production > Production credentials.
5. Copy the Access Token for the mode you want to use.
6. Paste the token into Felipenor PIX Checkout > Settings.
7. For testing, enable Test mode and use your test credentials. Switch to production credentials only after validating the complete checkout flow.

PIX must be enabled for your Mercado Pago account. The plugin uses the Access Token to create and check payments. The settings screen also contains Public Key fields, but the current payment flow does not use them.

Payment processing depends on Mercado Pago's API and services. See the [Mercado Pago developer documentation](https://www.mercadopago.com.br/developers/pt/docs) and [terms and conditions](https://www.mercadopago.com.br/ajuda/termos-e-condicoes_299).

== Webhook ==

The plugin registers and sends this notification URL when creating a payment:
`https://YOUR-SITE/wp-json/fpay/v1/webhook`

Replace `YOUR-SITE` with your WordPress site domain. The site must allow REST API requests and outbound connections to `api.mercadopago.com`. You can also use this URL when configuring notifications in the Mercado Pago dashboard.

== Shortcodes ==

* `[fpay]` — Displays the product catalog with image slides, descriptions, quantity selection, and an Add to cart button.
* `[fpay_products]` — Displays the product catalog with image slides, descriptions, quantity selection, and an Add to cart button.
* `[fpay_products limit="12"]` — Limits the number of products displayed.
* `[fpay_cart]` — Displays the cart and its checkout button.
* `[fpay_checkout]` — Displays the cart checkout form and PIX QR Code.
* `[fpay_checkout_novo]` — Displays the new standalone Checkout page.
* `[fpay_checkout id="123"]` — Displays a single product with direct checkout; replace `123` with the product ID.
* `[fpay_portal_cliente]` — Displays the new Customer Portal where buyers create an account, log in, and view orders linked to their account.
* `[fpay_portal_cliente_novo]` — Displays the new standalone Customer Portal page.
* `[fpay_login_cliente_novo]` — Displays the new standalone customer Login page.
* `[fpay_login_cliente_publico]` — Displays the public customer Login page created automatically at `/login-cliente/`.
* `[fpay_recuperar_senha_cliente]` — Displays the password-recovery page created automatically at `/recuperar-senha/`.
* `[fpay_redefinir_senha_cliente]` — Displays the password-reset page created automatically at `/redefinir-senha/`.

The yellow "Forgot password" button opens the recovery form through the public customer Login page. This keeps the recovery flow available even when a theme, permalink configuration, or page cache interferes with auxiliary page URLs.

If the hosting provider cannot deliver a recovery email, the buyer can submit a manual password-assistance request from the same recovery page. The request is saved in Felipenor PIX Checkout > Password Requests and the plugin attempts to notify the WordPress administration email configured in Settings > General. An administrator can update the customer's email address, enter a password or generate a secure password, then copy a prepared message to send to the buyer manually.

== Privacy ==

To create and manage orders, the plugin stores the purchased items, amounts, order status, buyer name, email address, CPF (Brazilian taxpayer ID), shipping details when applicable, and custom checkout field responses in the WordPress database. When a buyer chooses to create an account, the plugin creates a standard WordPress customer account with the supplied email and password; WordPress stores the password as a secure hash. Manual password-assistance requests store the account email address, request date, and completion status in the WordPress database until an administrator completes the request. Mercado Pago credentials are saved in the WordPress settings.

When a buyer starts a payment or the plugin checks its status, the plugin communicates with the Mercado Pago API. To create a payment, it sends the transaction amount, purchase description, and payer details required for processing, including the buyer's name, email address, and CPF. The plugin does not send usage analytics to the developer.

The site administrator is responsible for informing customers about this data processing and keeping the site's privacy policy up to date. The Customer Area displays orders linked to the logged-in customer account. Customer account registration must be enabled in WordPress Settings > General > Membership.

== Changelog ==

= 1.15.31 =
* Renamed the internal product identity to FPay across PHP classes, hooks, options, database metadata, REST namespace, styles, scripts, and administrative interfaces.
* Added the `[fpay]` shortcode as the compact storefront shortcode. All FPay storefront, cart, checkout, customer account, and recovery shortcodes now use the `fpay_` prefix.
* Removed registration of all former shortcodes. Existing plugin pages are migrated during upgrade so their content uses the new FPay shortcodes.
* Added a one-time safe migration for existing settings, orders, product post type and metadata, managed pages, and stored page identifiers.

= 1.15.30 =
* Added configurable payment methods: PIX, cards, and boleto. PIX remains available directly in the store, while cards and boleto use Mercado Pago's official Checkout Pro flow.
* Added a server-side payment-method allowlist. A payment method disabled by the administrator cannot be requested from the checkout endpoint.
* Added configurable maximum card installments. The actual installments, interest, and availability are securely calculated and displayed by Mercado Pago for the buyer's card and the seller account.
* Redesigned the Felipenor PIX Dark Mode with isolated selectors, improved contrast, modern controls, and no styling changes to unrelated theme content.
* Added an admin donation notice button linking to the official WordPress.org review page.

= 1.15.29 =
* Fixed a legacy page-association issue that could cause a third-party page, including BuddyPress Members, to be treated as a Felipenor PIX Checkout page.
* The plugin now validates its managed-page metadata or its own shortcode before loading templates, redirects, or assets on a configured page.
* During activation and upgrades, stale page IDs from external pages are safely discarded and replaced with dedicated Felipenor PIX pages.

= 1.15.28 =
* Added drag-and-drop product ordering and an editable numeric Position field to the Products PIX administration list.
* Updated the storefront to display products according to the saved manual position instead of publication date.
* Prevented long product descriptions from breaking product-card layouts by trimming and clamping card descriptions.
* Improved product price input: administrators can now use Brazilian or international formats, including thousands separators (for example, 1.299,90 or 1,299.90).

= 1.15.27 =
* Updated the WordPress tested-up-to header for WordPress 7.2 compatibility.
* Improved sanitization documentation and handling for Dark Mode settings, cart data, and customer registration notices to satisfy Plugin Check security validation.

= 1.15.26 =
* Fixed the Dark Mode settings form being blocked by an invalid default border-radius value. The valid default is now 80 and old saved values above the limit are automatically repaired.
* Fixed Dark Mode activation saving so the floating toggle can be enabled reliably and displayed on the site.
* Added a secure Delete request button for completed manual password-assistance requests.
* Bumped the plugin version so WordPress can detect and notify sites about this corrective update.

= 1.15.25 =
* Fixed Dark Mode activation persistence by storing its settings separately from the plugin's general payment and page settings.
* Added an explicit confirmation after saving, stating whether Dark Mode is active or inactive.
* Added an optional Dark Mode feature, disabled by default so existing sites keep their current appearance after updating.
* Added a Dark Mode administration screen with controls for activation, default mode, visitor preference persistence, desktop and mobile position, sizing, colors, shapes, animations, tooltips, and a live preview.
* Added a floating Dark Mode toggle that can align above the existing cart button and switches modes without reloading the page.
* Added support for selecting separate light and dark custom button images through the WordPress Media Library.
* Added the official plugin icon for the WordPress.org directory.

= 1.15.24 =
* Replaced the basic privacy-policy template with a complete, structured, and editable privacy page covering customer accounts, orders, delivery data, PIX, Mercado Pago, data use, sharing, retention, and customer rights.
* Added a Pages and Privacy button that lets administrators explicitly apply the complete model to an existing generated privacy page.
* Fixed a cart issue where products could be removed and the cart shown as empty immediately after being added when an AJAX or cache response was temporarily unavailable.
* Improved cart item parsing and added a browser-side fallback so selected products remain visible while server-side totals are refreshed.

= 1.15.23 =
* Added customer self-service profile editing for name, email address, saved address details, and password changes.
* Added customer refund-request forms for paid orders. Requests are stored for store-owner review and do not trigger an automatic Mercado Pago refund.
* Added a Pages and Privacy admin screen for selecting an existing page for every public shortcode or creating a new dedicated plugin page.
* Added a one-click, editable privacy-policy page generator describing store, customer-account, order, and Mercado Pago data processing.
* Kept automatic page creation while ensuring plugin pages use dedicated `fpay-` slugs and never overwrite, publish, or modify pre-existing site pages.

= 1.15.22 =
* Replaced the internal plugin prefix with the distinct `fpay` prefix for classes, hooks, options, metadata, scripts, styles, and public shortcodes.
* Added a safe automatic migration for data created by earlier versions, including products, orders, settings, managed pages, and product metadata.
* Moved customer-page and admin JavaScript/CSS output to WordPress enqueue APIs.
* Added an `edit_user` capability check before an administrator can update a customer account through a password-assistance request.

= 1.15.21 =
* Added an optional regular/original product price. When it is higher than the current price, the storefront displays the crossed-out regular price, the sale price, and the savings amount and percentage.
* Added per-product installment display settings for a future credit-card payment integration. Administrators can set from 2 to 12 installments and choose either a fixed maximum preview or a buyer-choice preview.
* Clarified in the storefront and documentation that this release continues to process PIX payments only; no credit-card charge is enabled yet.

= 1.15.20 =
* Added an email notification to the WordPress administrator when a customer submits a manual password-assistance request.
* Added clear customer feedback that distinguishes an email notification from a request saved only in the admin panel.
* Added a secure password generator button to the admin password-assistance screen while preserving manual password entry.
* Ensured the password-assistance delivery result is displayed even when the earlier password-recovery error remains in the URL.
* Added admin menu notification counts for new orders and pending password-assistance requests.

= 1.15.19 =
* Added a manual password-assistance request on the customer recovery page when email delivery fails.
* Added an admin Password Requests page where store owners can change a customer's email and password and copy a prepared message to send manually.

= 1.15.18 =
* Changed customer password recovery to use WordPress's native password-recovery delivery flow while keeping the reset link on the public customer page.

= 1.15.17 =
* Updated the bundled project information page to reflect the new plugin name, customer accounts, and current WordPress requirements.

= 1.15.16 =
* Renamed the plugin to Felipenor PIX Checkout for Mercado Pago and prepared the intended `felipenor-pix-checkout-for-mercado-pago` text domain and slug.
* Prevented activation and upgrades from overwriting, publishing, or modifying existing pages that use the same slug.
* Added cached order reads with invalidation after order changes and improved administrative action verification.
* Made the yellow "Forgot password" button open the recovery form through the standalone customer-login page, avoiding permalink and cache conflicts.
* Ensured the customer recovery and reset shortcodes/pages are created or repaired on every WordPress initialization.
* Added a clear error message when the hosting server cannot send the password-recovery email.

= 1.5.16 =
* Replaced the WordPress login-screen password recovery link with standalone customer recovery and password-reset pages.
* The password-reset email now links to the plugin's customer reset page instead of `wp-login.php`.

= 1.5.15 =
* Added a yellow "Forgot password" button to the customer Login page, using WordPress's secure password-recovery flow.
* Updated the documentation for the customer login and account experience.

= 1.5.14 =
* Guaranteed creation and repair of the `/login-cliente/` customer Login page on every site initialization.
* Turned the Customer Portal login text into a dedicated button linked to the customer Login page.

= 1.5.13 =
* Added the `[fpay_login_cliente_publico]` shortcode and automatically created the Login do Cliente page.
* Made customer registration and login styling self-contained when used on any WordPress page.

= 1.5.12 =
* Applied the new isolated Checkout, Customer Portal, and customer Login templates to legacy shortcode pages too.
* Fixed legacy menu/page destinations still rendering the old theme-constrained layout.
* Added the dedicated customer Login page to menus that already contain the Customer Portal.

= 1.5.11 =
* Rebuilt Checkout, Customer Portal, and customer Login as separate fresh pages with independent templates and isolated layouts.
* Existing legacy page and menu destinations now redirect to their corresponding new pages.

= 1.5.10 =
* Automatically migrated WordPress menu links from the legacy Customer Area page to the new Customer Portal URL.
* Added the current Customer Portal URL to the plugin Settings screen.

= 1.5.9 =
* Fixed the Customer Portal and customer Login layout being shifted to the right by the full-width template rule.

= 1.5.8 =
* Redesigned the Customer Portal with a responsive, polished account interface and inline style fallback for cached sites.
* Added a separate, branded customer Login page. Customers no longer need to use the WordPress administration login page.

= 1.5.7 =
* Created a new, independent Customer Portal page at a fresh URL to bypass legacy cached customer-area HTML.
* The old Customer Area URL redirects to the new portal whenever WordPress receives the request.

= 1.5.6 =
* Added a Settings button to clear WordPress object cache and caches from supported cache plugins after an update.
* Added guidance for external caches and CDNs, which must be purged through their own dashboards.

= 1.5.5 =
* Rebuilt the Customer Area as a dedicated account portal with a standard WordPress registration form and no legacy customer-area JavaScript.
* Customer Area rendering no longer depends on the saved page content or the old shortcode output path.

= 1.5.4 =
* Removed SMTP configuration, test-email tools, email verification codes, and their related public endpoint.
* Customer order access is now exclusively through a WordPress customer account.
* Added no-cache headers for Checkout and Customer Area pages so guest visitors receive the current interface.

= 1.5.3 =
* Forced the current Checkout and Customer Area interfaces on their official pages, preventing stale page content from rendering.
* Added a full-width protected page template so theme sidebars cannot shift the Checkout or Customer Area to the left.

= 1.5.2 =
* Made customer account creation the primary Customer Area flow, without email verification-code forms.
* Added a Settings notice and direct link explaining how administrators enable WordPress user registration for customer accounts.
* Kept account creation available during checkout when site registration is enabled.

= 1.5.1 =
* Added a dedicated Checkout template that bypasses theme sidebars and keeps the checkout centered for all visitors.
* Added physical-order delivery tracking with a status selector, free-text current location, tracking code, and customer update message.

= 1.5.0 =
* Final corrected release: added customer account creation directly on the site without requiring SMTP.
* New orders are securely linked to accounts created during checkout or in the Customer Area.
* Added product search to the Shop page.
* Improved the Shop, Cart, Checkout, and Customer Area with centered, responsive layouts.
* Fixed the Shop page to ensure it is published and contains the product catalog shortcode.
* Kept SMTP settings as an optional feature for administrators who want to use email verification codes.

= 1.4.9 =
* Added SMTP settings and a test-email tool so site administrators can configure reliable delivery for Customer Area verification codes.

= 1.4.8 =
* Added account-based access to the Customer Area for customers already logged in to the site.
* Improved the customer email delivery error message with the required SMTP configuration guidance.

= 1.4.7 =
* Added administrator controls to edit customer data or permanently remove a customer and their associated orders.

= 1.4.6 =
* Fixed existing Store pages so they are published and always contain the product catalog shortcode.
* Improved the storefront and added a quick cart drawer.

= 1.4.5 =
* Fixed the security, internationalization, sanitization, and custom-table database findings reported by Plugin Check.

= 1.4.4 =
* Added administrator controls to manually set an order as paid, cancelled, refunded, pending, or rejected.
* Orders marked as paid are included in the Dashboard revenue total.

= 1.4.3 =
* Added permanent order deletion controls to the Orders screen and Dashboard for administrators.
* Restored the donation notice on the plugin's administrative screens.

= 1.4.2 =
* Fixed a critical error in the WordPress admin caused by a callback registered after its method had been removed.

= 1.4.1 =
* The Customer Area now requires a temporary email verification code before displaying orders.
* Added information about data stored by the plugin and shared with Mercado Pago.
* Clarified that the current payment flow uses the Access Token.

= 1.4.0 =
* Products can now be marked as physical (requires a shipping address at checkout) or digital (does not require an address).
* Added complete shipping address fields to checkout when the cart contains a physical product.
* Shipping addresses are saved with orders and displayed in the Orders list.
* Added an Address section for store address settings.
* Added a Digital Delivery section for delivery instructions and a default message.
* Added Physical or Digital labels to product cards.
* Updated the Mercado Pago credentials link.

= 1.3.1 =
* Fixed existing Shop, Checkout, and Cart pages so they receive the correct shortcode automatically.
* Updated the Mercado Pago credentials link.
* Added the donation notice to the plugin's admin pages.

= 1.3.0 =
* Added an administration panel for the dashboard, products, orders, customers, store pages, checkout, cart, Customer Area, custom forms, and settings.
* Added the `[fpay_area_cliente]` Customer Area shortcode and automatically created its page.
* Added custom checkout fields saved with each order.
* Added custom field values to the Orders list and added a Customers section.
* Fixed product page 404 errors by refreshing rewrite rules during activation.

= 1.2.0 =
* Automatically created the Shop, Cart, and Checkout pages on plugin activation.
* Added the `[fpay_checkout]` cart checkout page and a checkout button to the cart.
* Added a Checkout page setting.

= 1.1.0 =
* Added product image galleries, short descriptions, and quantity/stock controls.
* Added a shopping cart, Add to cart button, and `[fpay_cart]` page.
* Added a donation notice to the product list.

= 1.0.0 =
* Initial release with Mercado Pago PIX checkout, product catalog, order management, and webhook support.
