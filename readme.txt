=== Maradigma ===
Contributors: maradigma
Tags: boat rental, yacht charter, booking, availability, fleet management
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.1.216
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WordPress with Maradigma to sync boats, build fleet pages, display availability and prices, and accept online bookings.

== Description ==

Maradigma connects WordPress with your Maradigma account so you can publish and manage your boat catalog directly from your website.

The plugin is designed for boat charter websites that need synchronized fleet data, editable boat pages, searchable listings, availability and pricing information, and an integrated booking flow.

Main capabilities:

* Connect WordPress to Maradigma using the API credentials provided with your account.
* Synchronize boats, boat data, media, and supported multilingual content.
* Create and update boat pages through a dedicated custom post type.
* Display responsive boat listings with filters, sorting, pagination, and editable boat cards.
* Render individual boat content through shortcodes, PHP templates, Gutenberg blocks, Elementor widgets, or WPBakery elements.
* Display galleries, videos, specifications, descriptions, equipment, included and excluded items, additional services, prices, PDF files, and availability calendars.
* Let visitors select dates, configure a booking, provide their contact details, choose an available payment method, and submit the booking to Maradigma.
* Build and propagate editable master layouts for synchronized boat pages.
* Link WooCommerce products to Maradigma boats when WooCommerce is installed and active.
* Provide compatibility layers for GeneratePress, GenerateBlocks, and Gutenverse where those products are active.
* Support multilingual sites using WPML or Polylang.
* Integrate synchronized boat metadata with Yoast SEO or Rank Math when either is installed and active.

An active Maradigma account and valid API credentials are required to retrieve fleet data and use the connected booking features.

= External service =

This plugin connects to the Maradigma platform to retrieve boat data, media, availability, prices, additional services, payment-method information, and booking-related content.

The connection is initiated after a website administrator configures the plugin with valid Maradigma credentials. Additional requests are made when an administrator synchronizes fleet content or when a visitor uses a connected catalog, availability, pricing, or booking feature.

Depending on the feature being used, requests may include:

* The website domain.
* The Maradigma API public key.
* Request signatures generated with the configured secret key.
* Boat identifiers, language codes, dates, filters, and catalog query parameters.
* Booking selections and contact details entered by the visitor, such as name, email address, telephone number, country, and other fields displayed in the booking form.

These data are used to return the requested catalog information, calculate availability and prices, and create or process the requested booking in the connected Maradigma account.

The plugin may also display or download boat images, videos, and PDF files from URLs returned by Maradigma. Frontend JavaScript and CSS dependencies bundled with the plugin are loaded locally rather than from public CDNs.

Service provider: Maradigma / BCH MULTISERVICES S.L.

Service API endpoint: https://app.maradigma.com/api/external/v1

Provider website: https://maradigma.com/

Provider privacy policy: https://maradigma.com/en/privacy-policy

Website administrators should ensure that their own privacy policy explains the use of this external service and the booking data collected through their website where required.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the plugin through the WordPress administration area.
2. Activate Maradigma.
3. Go to **Maradigma > Settings**.
4. Enter the API connection details supplied with your Maradigma account.
5. Save the settings and verify the connection.
6. Configure the boat-page synchronization options and synchronize your fleet.
7. Add the provided shortcodes to your pages, or build boat layouts using Gutenberg, Elementor, or WPBakery.

== Frequently Asked Questions ==

= Do I need a Maradigma account? =

Yes. An active Maradigma account and valid API credentials are required for the connected catalog, availability, pricing, and booking features.

= Does the plugin create boat pages in WordPress? =

Yes. The plugin registers a dedicated boat post type and can create or update synchronized boat pages. Administrators can choose how generated layouts and boat data are updated.

= Can I display a boat listing on any page? =

Yes. Add the fleet listing shortcode to a page, post, or compatible builder element:

`[maradigma_boats]`

The shortcode supports filters, sorting, pagination, configurable filter placement, and editable boat-card templates. A complete shortcode reference is included in `docs/MARADIGMA_SHORTCODES.md`.

For a home page or landing section, `[maradigma_boats_carousel featured="1"]` shows the same cards in a carousel that loads its boats in batches as visitors move through it.

= Can I display a single boat inside a page template or builder layout? =

Yes. The plugin provides a full single-boat shortcode and field-specific shortcodes.

Examples:

`[maradigma_boat slug="my-boat-slug"]`

`[maradigma_boat_title]`

`[maradigma_boat_booking]`

= Which page builders are supported? =

The plugin provides native Gutenberg blocks, dedicated Elementor widgets, and WPBakery elements for fleet listings and individual boat content. It also provides editable master layouts that can be propagated to synchronized boat pages.

= Does the plugin integrate with WooCommerce? =

Yes, when WooCommerce is installed and active. Public WooCommerce products can be linked to Maradigma boats and used as boat-detail pages. The integration does not replace WooCommerce checkout and does not modify WooCommerce system pages such as Cart, Checkout, or My Account.

= Does it support multilingual websites? =

Yes. The plugin includes compatibility layers for WPML and Polylang and can synchronize language-specific boat pages and metadata according to the active multilingual configuration.

= Does it work with Yoast SEO and Rank Math? =

Yes. When Yoast SEO or Rank Math is installed and active, each sync fills the SEO title and description of the boat pages from the SEO templates in the plugin settings, and keeps the canonical URL on the boat's current address. Titles and descriptions edited by hand in the SEO plugin are kept. Rank Math variables such as `%sep%` can be used in the templates.

= Can synchronized boat URLs include their destination and boat type? =

Yes. The boat base slug setting accepts the `{{destination}}` and `{{boat_type}}` placeholders. For example, `es:{{destination}}/alquiler-{{boat_type}},en:{{destination}}/boat-rental-{{boat_type}}` generates localized paths such as `/mallorca/alquiler-yate/boat-slug/` and `/ibiza/alquiler-lancha/boat-slug/`. The values are synchronized from the connected Maradigma account. Re-synchronize existing boats after enabling this route format.

= Does the plugin load frontend libraries from public CDNs? =

No. The supported frontend libraries distributed with the plugin are bundled locally. Boat media returned by the connected Maradigma account may still be displayed from Maradigma-provided URLs.

== Third-party libraries ==

This plugin bundles local copies of third-party frontend libraries instead of loading JavaScript or CSS from public CDNs in production.

See `docs/THIRD-PARTY-NOTICES.md` for library names, versions, licenses, and source URLs.

== Source code and build ==

The complete human-readable source code and build tooling are publicly maintained at:

https://github.com/JonatanMachoMaza/maradigma-wordpress

JavaScript and CSS sources are located in `assets/js` and `assets/css`. Compiled production assets are written to `assets/dist`.

To reproduce the distributed assets from a clean checkout:

1. Run `npm ci`.
2. Run `npm run build`.

The repository includes `package.json`, `package-lock.json`, and the Vite configuration used for the build.

== Screenshots ==

1. Maradigma connection and configuration settings.
2. Boat listing displayed on the public website.
3. Individual boat page with synchronized content.
4. Elementor widgets for Maradigma boat layouts.
5. Gutenberg blocks and editable boat master template.
6. Boat synchronization workflow and status.

== Changelog ==

= 0.1.216 =
* Visitors can search for boats for a full day, a morning or an afternoon. Half-day searches use one date and each boat's own schedule.
* Search forms and boat listings keep the selected time of day when visitors change pages or share a search link.
* Boat cards show the total for the selected period, including taxes and mandatory extras. The listing omits unverified half-day availability.

= 0.1.215 =
* Boat pages and boat listings keep working when the Maradigma service cannot be reached. They show the last information received instead of an error.
* When there is no earlier information to show, the boat details are left out of the page until the service answers again.
* Elementor and the block editor open normally in that situation, and tell the page author when a boat block is empty because the service could not be reached.
* The additional services of a boat are kept between visits in the shortcode and the block, instead of being requested again on every visit.

= 0.1.214 =
* Booking form: customers can enter promotional codes. Maradigma checks the code and the discount appears in the price.
* Booking form: boats rented by the hour show their durations, prices and free start times.
* Booking form: extras such as catering can ask for the menu of each passenger, with one button to choose the same menu for everyone.
* Booking form: ticket services show their departures, free places, and individual and group tickets.
* Booking form: clearer messages when a price is not available, and the chosen extras are kept after a payment that did not go through.
* Booking form: it opens on the first available day instead of a day that is already booked, and no longer continues with dates that are not available.
* The booking success page shows "Reservation confirmed" only when Maradigma reports the booking as paid.
* Settings: the content types chosen for linking boats, such as WooCommerce products, are kept the first time you save. Before, they had to be saved twice.

= 0.1.213 =
* Fixed a payment return issue that could show a confirmed reservation when the API returned the text "false". The booking form now requires an explicit paid status for the matching cart and rejects conflicting payment details.
* The booking form no longer restores customer details from a different cart.

= 0.1.212 =
* Multilingual settings such as the SEO templates accept commas inside each language's text: "es:…,en:…" is split only where the next language code starts, and a value that does not start with a language code is used for every language.

= 0.1.211 =
* Rank Math: each sync fills the SEO title and description of boat pages from the plugin's SEO templates, keeps values edited by hand, and keeps the canonical URL on the boat's current address. The settings show whether Rank Math is detected.

= 0.1.210 =
* Boat filters: boat type names come in the language of the page, also on sites whose plugin settings name another default language.

= 0.1.209 =
* Boat filters: a boat type, builder or other choice preselected on a listing shows its name instead of a placeholder such as "Type #41".

= 0.1.208 =
* Boat pages sync: choose which site languages get boat pages. The default language is always included, and a new language is included automatically while every language stays selected. Developers can also use the `maradigma_boat_page_languages` filter.

= 0.1.207 =
* Boat pages on WPML sites: links carry the language the way WPML is set up (no folder for the default language, a language folder, or the `lang` parameter), and the boat pages open under those addresses.

= 0.1.206 =
* Boat listings return to page one when visitors submit new filters or choose a different sort order.
* Boat card templates can use `calendar_can_render` alongside `booking_can_render` to distinguish instant booking, requests with a calendar, and requests without a calendar.

= 0.1.205 =
* Boats carousel: new `max_width` for `bleed="full"`. On wider screens the view of cards stays centered at that width and the cards before and after it peek in from the sides.
* Boats carousel: new `arrows="chevron"`, thin arrows without a background beside the first and last card of the view. They only show while the screen leaves them room there and never cover the cards.
* Boats carousel: new `gap_mobile` and `gap_tablet` for a different space between cards on phones and tablets.
* Boats carousel: new `shadow_space`, `track_class` and `slide_class`, so a theme's own card list styles and hover effects (a card that lifts, a panel under it) apply to the carousel with room to show.
* Boats carousel: the previous button stays visible, dimmed, at the start, as the next button at the end.
* Boats carousel: the content right above and below the carousel can be clicked again; the room for card shadows took those clicks since 0.1.201. Swiping or scrolling between two cards still moves the carousel.
* Boats carousel: the buttons stay above a card that a theme raises on hover.

= 0.1.204 =
* New `bleed="full"` value for the boats carousel: the carousel takes the whole width of the screen, as in a full-width section. From 768px the cards of one view fill the screen from edge to edge; on phones the first card keeps the margin of the content. `bleed="1"` still keeps the first card aligned with the content.
* Boats carousel in right-to-left languages: the previous button sits on the right and the next button on the left, with their arrows turned round.

= 0.1.203 =
* Boats carousel with `bleed="1"`: the row of cards no longer passes the edge of the screen by a pixel when the carousel sits at a fractional position, which could give the page a horizontal scrollbar.

= 0.1.202 =
* Boats carousel: every card is as tall as the tallest one, also with themes that size boat cards to their content, and the card shadows are no longer cut off by the edges of the carousel. The cards of one view now fill the carousel's width exactly.
* New `bleed="1"` attribute for the boats carousel: in a full-width section the row of cards reaches both edges of the screen while the first card stays aligned with the content. It is off by default; leave it off in columns or next to a sidebar.

= 0.1.201 =
* New `[maradigma_boats_carousel]` shortcode: a carousel of boat cards for home pages and landing sections. It takes the same selection as `[maradigma_boats]` (featured boats with `featured="1"`, a portfolio with `portfolio="UUID"`, a boat type, a destination…) and the same card templates. The page only renders the first batch of boats; the next batches load while the visitor moves through the carousel, so a long selection does not slow down the page. It is a native scroller with scroll snap that works with swipe and keyboard, needs no carousel library, and its cards per view, gap, batch size and maximum number of boats are set with attributes. See `docs/MARADIGMA_SHORTCODES.md`.

= 0.1.200 =
* Boats of an external owner now follow their own "Instant booking on the website" setting, which you choose when you add or edit the boat in Maradigma. Before, they could be booked online as soon as they had an iCal calendar, because Maradigma marks them as rentable online for that reason alone. With the setting on and an iCal calendar they can be booked and paid online; with it off they keep showing their iCal availability and can only be requested. Without an iCal calendar they are never bookable online, as before.
* The booking endpoint now checks on the server that the boat can be booked online, with the same rule as the "Book now" button, before it calls Maradigma. A request for any other boat is refused with a translated message and never reaches the payment.

= 0.1.199 =
* Fixed a fatal error ("Cannot assign false to property SettingsPage::$adminApiBoatsHook") that broke the WordPress dashboard for users without the `manage_options` capability, such as editors. Administrators and the public site were not affected.
* German boat URLs now use German boat type segments (`/yachten/`, `/motorboot/`, `/schlauchboote/`, `/katamaran/`, `/segelboote/`, `/superyachten/`, `/wasserspielzeug/`) instead of the Spanish names (`/yates/`, `/lanchas/`…). Standard boat types always use the fixed localized slug of their type ID, so existing boat pages get the right URL without a new sync, and the old URLs redirect with a 301 to the new ones.
* The cached boat type, builder and base port lists now take the language and the API key into account, so one language can no longer serve its names to another.
= 0.1.198 =
* Boats of an external owner can now be booked online when Maradigma marks them as rentable online and they have an iCal calendar. Without an iCal calendar they are never bookable, even when marked online, because their availability is unknown. Showing the availability calendar is a separate rule and is unchanged: these boats show it only when they have an iCal calendar.
* The boat selector of the Gutenberg panel and the classic metabox now warns when the assigned boat was deleted, unpublished or is no longer shared in Maradigma ("The boat with ID #3006 is no longer available"), instead of silently showing "Boat #3006".
* Translated the Gutenberg editor interface. The plugin now ships the JSON translation files that the block editor needs, and `compile-translations.php --all` generates them.
* Completed the bundled translations (Spanish, Catalan, German, French, Italian, Dutch and British English) for every interface text, including the search and select messages of the listing filters ("Select boat type", "Searching…"), which showed in English on non-English sites.
= 0.1.197 =
* Fixed the card token `{{booking_has_rent_online}}` always returning 0 in boat cards. The Maradigma API only sends the online-booking answer with the boat detail, not with the rows of a listing, which is what cards are built from. When the answer is missing, the token now applies the same rule as the API: an own boat accepts online booking, a boat of an external owner needs an iCal calendar, and a shared boat of another member needs instant booking. `{{booking_can_render}}` and the "Instant booking" badge are unchanged.
= 0.1.196 =
* Added **Portfolio** listings. Choose a Maradigma boat portfolio in the boat listing (Elementor and Gutenberg have a selector, WPBakery a Portfolio UUID field, and the shortcode takes `portfolio="UUID"`) and the listing shows only the published boats of that portfolio, in the portfolio's order. The other filters (dates, price, type, destination…), the card template and the pagination keep working, and "Specific boats" narrows the portfolio further. An empty, removed, foreign or invalid portfolio shows no boats instead of falling back to the whole fleet. Only the portfolio UUID is accepted; old numeric portfolio values are rejected and must be replaced by choosing the portfolio again.
= 0.1.195 =
* Fixed boats priced above 5,000 € a day (for example the De Antonio D60) missing from listings built with the Elementor widget. When "Min price" and "Max price" were left empty the widget filled in 0 and 5,000 and sent them to the search as real filters, even when the price slider was not shown. An empty limit now means no limit, as it already did in the shortcode. A limit only applies when you type one.
* The price slider of a listing now takes its ends from the prices of your own boats (rounded to the slider step) instead of a fixed 0 to 5,000 €, so the most expensive boat is never left above the slider. A range typed in the widget or shortcode still wins.
= 0.1.194 =
* Fixed boat pages created from the Elementor master template not keeping its **Page Layout** (for example "Elementor Full Width") and its page settings. The plugin copied only the widgets, so those pages were drawn inside the theme's default template and looked different from the master. The Page Layout and the page settings are now copied when a boat page is created, when the master template is applied to all boats, and when a boat layout is imported into the master template. Boats marked as custom layout are still left alone. To fix pages that already exist, import the layout of a boat you like into the master template and apply it to all boats again.
* Fixed the page settings of an imported boat layout losing their backslashes (for example in custom CSS) when they were saved to the master template.
= 0.1.193 =
* Added **Destination** and **Base port** filters to boat listings. List `destination` or `boat_base_port` in `filters_ui_fields` (or in the "More filters" drawer) and visitors get a searchable selector. Both lists are built from your own boats — with the number of boats in each place — so they only offer places that return results.
* Rewrote the filters section of the shortcode documentation. It now has a visible table of every filter field a visitor can use, with the control they see and the `md_*` parameter it sends, the real default values, the search attributes of the listing (including base port and skipper), and examples that use length, cabins, skipper and online booking. The fields were already there; the documentation buried them.
* Fixed the navigation of the HTML documentation: a leftover tag in its header sent every index link and every "Back to top" link to a blank page, so the manual could not be browsed.
* Fixed the price slider when a filtered address is shared or reloaded (`allow_url_filters="1"`): the slider took the visitor's own values as its ends, so the range could not be widened again except with "Reset".
= 0.1.192 =
* Stopped the public boat address (`/wp-json/maradigma/v1/boats/{id}`) from answering visitors with internal data. On request it returned the boat owner's record (e-mail, tax id), the accounting data and, on every call, the commission and the private calendar (iCal) address of the boat. It now returns only the customer-facing fields the booking modal needs. The shop cart address also returns only the fields the booking flow reads, and is no longer cached by intermediaries.
* Made "Specific boats" work in boat listings (shortcode, Elementor widget, Gutenberg block and WPBakery). The Maradigma search cannot filter by a list of boat IDs, so the plugin now applies the selection itself: the other filters (boat type, destination, dates…) still apply, and with the default order the boats keep the order of your list.
* Removed the unused `/wp-json/maradigma/v1/booking` address, which forwarded the "booking without payment" call of the API.
* Stopped sending a payment method the API does not know ("card") when online booking starts before the payment step is shown, which made the API reject the request. The plugin now lets the API apply the online payment method configured in Maradigma, and no longer forwards a customer ID coming from the browser.
* Requested the rental conditions in the language of the page: the language never reached the API, so they always came back in the site's default language.
* Made the obsolete-page cleanup safer: a boat that is only unpublished in Maradigma now has its page unpublished (never trashed or deleted) and published again when the boat returns; the cleanup is skipped when the API connection changed since the last sync, or when most of the site's boats are missing from the API list (usually another API key).
* Kept the filters set by the page author (such as the full-catalogue option) when visitors paginate or change a filter; the AJAX refresh dropped them.
* Listed the same catalogue in the visitor's "Specific boat" selector as in the listing, which showed only boats bookable online.
* Removed the tags selector from the filters bar: the API publishes no tag catalogue, so it was always empty. The `tags="3,7"` attribute still filters by tag ID.
* Refreshed the availability of the booking calendar every 2 minutes instead of every hour, and stopped the Elementor boat widgets from calling the API again on every render.
* Fixed the base ports search in the admin, which pointed at a missing function.
* Ignored the legacy `port="<place name>"` attribute of `[maradigma_boats]` instead of searching the name as text, which returned nothing: use `destination="1704"` (or `port="port:12"`) to limit a listing to a place.
* Removed the "Featured first" option from the listing order selectors: the Maradigma search sorts that option with the featured boats at the end. The first option is now "Fleet order", the order you set in Maradigma, and a page that still carries the old value falls back to it. For a featured section use `featured="1"`, and to show featured boats first move them to the top of your fleet order in Maradigma.
* Corrected the shortcode documentation: the licence filter is inverted (`boat_licence_required="0"` are the boats that require a licence), the text search only looks at model, trade name, builder and reference (not places), and the attributes the API ignores are now marked as such.

= 0.1.191 =
* Added a Destination filter to boat listings: the Elementor Boats Archive widget and the Gutenberg block list the destinations of your boats (islands, localities, regions…) with how many boats each has, and the `destination` shortcode attribute limits a listing to them. Combined with the boat type, it gives one page per boat type in each destination, and it stays applied when visitors filter or paginate.
* Fixed the Boat type, Builders and Specific boats selectors of the Elementor Boats Archive widget, which stayed empty when the "Listing defaults" section was opened, and showed saved values by name instead of their ID. Opening the section no longer marks the page as modified.
* Redirected an old boat address to the boat's page in the language of the address. When the old slug had become the current slug of another language's page, visitors were sent to that other language.
* Counted each boat once in the sync progress. The obsolete-page cleanup now skips runs that saw fewer boats than the API reported, and only removes the pages of boats that Maradigma confirms no longer exist or are unpublished.

= 0.1.190 =
* Preselected "Move duplicates to trash" in the boat sync form, so the next sync retires the duplicate boat pages left by earlier versions. Retired copies can be restored from the trash, and their addresses redirect to the kept page. "Only report them" is still available.
* Kept duplicate boat pages whose layout was edited by hand, even without the custom-layout option: the sync only retires copies whose layout is still the one it created.

= 0.1.189 =
* Stopped the boat sync from creating a second page for the same boat and language when it runs from the admin screen on Polylang sites. Polylang filtered the sync's page lookup by the admin's language, so pages in the other languages were not found and were created again.
* Detected duplicate boat pages (same boat and language) during the sync and listed them in the sync panel. A new sync option moves them to the trash or unpublishes them, and their addresses redirect to the page that is kept. Pages with a custom layout or marked as no-sync are kept and never retired.
* Linked boat listings, boat cards, and related boats to the same page the sync keeps (a customized page first, then the one in the translation group), and never to drafts or private pages.
* Kept boat page slugs stable between syncs. A slug now changes only when the boat's name changes in Maradigma.
* Redirected old boat addresses to the published page in the same language when several pages once used that address.
* Kept regional languages such as pt-BR and pt-PT apart when matching boat pages.
* Added the WPBakery layout to new boat pages in "overwrite" mode, and treated an empty Elementor layout as missing so the sync adds it.
* Counted and cleaned up boat pages in every language, whatever language filter is selected in the admin.
* Moved boats to the trash with "Delete all boats" unless "Delete permanently" is checked; they were always deleted permanently.
* Translated two booking error messages that the translation compiler had been dropping.

= 0.1.188 =
* Rendered the "No boats found" message, the boat cards, and the pagination returned by listing refreshes in the language of the page instead of the site language.
* Used the translations bundled with the plugin when WordPress does not have the language pack of the page installed.
* Rendered boat cards in Dutch on Dutch pages.

= 0.1.187 =
* Added cabins, bathrooms, boat length, and skipper options to the boat listing filters, and turned the minimum-passengers field of the "More filters" drawer into a - / + selector.
* Kept the attributes fixed in a boat listing shortcode, such as the boat type, applied after filter and pagination refreshes by carrying them in a signed listing scope.
* Kept internal listing settings out of the browser address bar, pagination links, and the reset link.
* Translated the "Price per day" label and the VAT texts of the boat prices shortcode, and renamed the builder filter to "Brand".
* Fixed the Clear button of the price dropdown so it resets the slider.

= 0.1.186 =
* Confirmed compatibility with WordPress 7.1.

= 0.1.185 =
* Restored full boat photo galleries on the boat detail view by falling back to the synchronized image service when the cached boat record only included a single photo.
* Loaded the gallery lightbox assets whenever the lightbox option is enabled, not only for the slider layout, fixing photos that opened as plain links instead of the lightbox.
* Added the bathrooms field to the boat specifications catalog, including its label and icon.

= 0.1.184 =
* Prevented dynamic boat rewrite rules from intercepting static destination and boat-type pages.
* Required complete dynamic boat paths and retained the unambiguous `/boats/` fallback when routing data is incomplete.
* Regenerated persisted WordPress rewrite rules automatically after plugin updates and route-setting changes.

= 0.1.183 =
* Added destination- and boat-type-aware URL templates with `{{destination}}` and `{{boat_type}}` placeholders.
* Preferred commercial island destinations such as Ibiza and Mallorca over localities and ports in boat URLs.
* Redirected stale dynamic boat routes to the current localized permalink and aligned Yoast canonical URLs.
* Preserved synchronized JSON payloads correctly when storing them as WordPress post metadata.

= 0.1.182 =
* Replaced the half-day dropdown with visible, accessible schedule cards.
* Kept unavailable schedules visible, marked them as occupied, and prevented their selection.
* Improved spacing between the schedule heading, help text, and available choices.

= 0.1.181 =
* Reduced the rental-terms text and toggle typography to match the booking modal hierarchy.

= 0.1.180 =
* Refreshed booking availability without browser cache whenever the modal opens.
* Removed occupied half-day schedules from the selector and disabled full-day rental when any required schedule is unavailable.
* Revalidated selected schedules against the live price response and refreshed the options when availability changes.

= 0.1.179 =
* Added an explicit translated reload action when silent booking-token renewal and its retry both fail.

= 0.1.178 =
* Prevented browser AbortSignal implementation messages from being exposed to customers.
* Added a dedicated 45-second timeout for booking and payment operations while retaining the standard timeout for regular API reads.

= 0.1.177 =
* Prevented the rental-terms toggle from resetting the modal scroll position on small screens.
* Replaced the terms anchor with an accessible button and retained loaded terms while toggling.

= 0.1.176 =
* Improved the booking modal heading hierarchy and typography.

= 0.1.175 =
* Added a theme-colored directional indicator to the payment breakdown toggles.

= 0.1.174 =
* Updated the booking modal overlay with a darker translucent background and an 8px backdrop blur.

= 0.1.173 =
* Added the missing localized “Loading terms…” message to the booking modal.

= 0.1.172 =
* Added a non-cacheable booking security-token refresh endpoint.
* Automatically refreshes an invalid booking nonce and retries the protected request once.
* Preserves the original idempotency key during the retry to prevent duplicate bookings or payments.

= 0.1.171 =
* Fixed built-in boat-card labels so `From`, `day`, and `Charter` use the bundled gettext translations.
* Corrected Spanish translations for boat details and cabins.
* Added the missing minimum-passengers translation to every bundled language catalog.

= 0.1.170 =
* Replaced the single anonymous booking counter with fixed-window IP, browser-session, cart, and payment policies.
* Added standards-compatible HTTP 429 retry metadata and filterable policy limits.
* Added idempotency protection to payment-producing booking requests to prevent duplicates after retries or timeouts.

= 0.1.169 =
* Replaced the executable uploads log index with an inert HTML index and removed the legacy generated PHP file.
* Added explicit nonce authorization and anonymous rate limiting to public booking write endpoints.

= 0.1.168 =
* Updated the bundled Select2 library to the stable 4.1.0 release.
* Sanitized dynamic Gutenberg block output and legacy page-listing shortcode output with an explicit frontend HTML allowlist.
* Restricted pricing diagnostics and cache bypasses to the server-side `MARADIGMA_PLUGIN_DEBUG` constant.
* Removed direct writes to Elementor, GenerateBlocks, and Gutenverse-owned options.
* Simplified the GeneratePress template nonce flow and retained capability checks.

= 0.1.167 =
* Fixed excessive vertical space around archive filters on mobile layouts.
* Included compiled runtime translation catalogs in release packages while keeping PO source files excluded.
* Added localized date-range placeholder and clear-button labels.

= 0.1.166 =
* Added destination-aware boat permalinks through the `{{destination}}` route placeholder.
* Synchronized localized service destinations and exposed destination tokens to boat cards and SEO templates.
* Added matching rewrite rules, safe fallback routes, and WooCommerce-compatible route sanitization.
* Added `service_destination` to the supported single-boat API expansions.

= 0.1.165 =
* Added complete GPL, MIT, Apache-2.0, and ODbL license texts to release packages.
* Documented Tom Select, its OrchidJS dependencies, and the bundled geographic dataset.
* Fixed damaged UTF-8 text in the boat-card and Elementor administration scripts.
* Restricted payment return URLs to destinations approved by WordPress.
* Replaced HEREDOC/NOWDOC syntax and excluded unused legacy Select2 translations from releases.
* Clarified repository security reporting and licensing.

= 0.1.164 =
* Hardened boat-card template storage and shortcode output escaping.
* Replaced inline admin assets with WordPress-enqueued files.
* Updated Select2 to the stable 4.0.13 release.
* Removed dynamic gettext calls and improved failed-nonce responses.
* Documented the public source repository and reproducible asset build.
* Excluded repository translation binaries from WordPress.org release packages.

= 0.1.163 =
* Updated the Plugin URI to point to the dedicated Maradigma WordPress plugin page.
* Kept the Author URI separate so WordPress.org can distinguish plugin information from author information.

= 0.1.162 =
* Localized the plugin description for Catalan, German, British English, Spanish, French, Italian, and Dutch WordPress installations.
* Aligned the plugin header and WordPress.org short description across all supported languages.
* Improved WordPress.org discovery tags to focus on boat rental, yacht charter, booking, availability, and fleet management.
* Expanded and clarified the public documentation for integrations, external services, privacy, and supported workflows.

= 0.1.161 =
* Added native Elementor Style controls for boat equipment, description, gallery, included items, and additional services widgets.
* Preserved existing gallery spacing and radius defaults while exposing them through Elementor controls.
* Added a stable description wrapper for scoped typography, spacing, background, and border controls.
* Improved WordPress.org Plugin Check compatibility for multilingual boat synchronization.
* Normalized the single-boat template source formatting.
* Aligned the WordPress.org readme with the plugin's current version and supported integrations.

= 0.1.44 =
* Bundled frontend dependencies locally instead of loading Swiper, Flatpickr, noUiSlider, or jQuery UI theme CSS from public CDNs.
* Added third-party library notices for bundled frontend dependencies.
* Updated WordPress.org readme metadata and external service disclosure.
* Documented current Gutenberg block support.

= 0.1.41 =
* Updated plugin metadata for WordPress.org readiness.
* Added a WordPress.org-compatible license declaration.
* Aligned the stable tag with the plugin version.
* Improved readme documentation for the current feature set.

== Upgrade Notice ==

= 0.1.216 =
Visitors can filter boats by full day, morning or afternoon and see the total price for the selected period.

= 0.1.215 =
Boat pages keep working when the Maradigma service cannot be reached.

= 0.1.214 =
Adds promotional codes, hourly rentals, menus per passenger and tickets to the booking form, and confirms bookings only after payment.

= 0.1.213 =
Update to prevent incorrect booking confirmations after online payment.

= 0.1.212 =
Multilingual SEO templates can contain commas.

= 0.1.211 =
Adds Rank Math support for boat page titles, descriptions and canonical URLs.

= 0.1.210 =
Boat type filters use the language of the page.

= 0.1.209 =
Shows the name of preselected boat types and builders in the filters.

= 0.1.208 =
Choose the languages that get synchronized boat pages.

= 0.1.207 =
Fixes boat page addresses on WPML sites.

= 0.1.206 =
Fixes the page reset when applying listing filters or sort order and adds a calendar availability flag for custom boat card templates.

= 0.1.205 =
Boats carousel: maximum width for full-width carousels, thin arrows beside the cards, gaps for phones and tablets, theme card list classes, and the content around the carousel can be clicked again.
= 0.1.204 =
Adds `bleed="full"` to the boats carousel, so it can take the whole width of the screen with the cards of one view from edge to edge.
= 0.1.203 =
Fixes a one-pixel overflow of the boats carousel with `bleed="1"` that could add a horizontal scrollbar to the page.
= 0.1.202 =
Boats carousel cards share the same height and keep their shadows, and the new `bleed="1"` attribute lets the carousel reach both edges of the screen.
= 0.1.201 =
Adds the `[maradigma_boats_carousel]` shortcode, a boats carousel that loads its boats in batches as visitors move through it.
= 0.1.200 =
Third-party boats can only be booked online when their "Instant booking on the website" setting is on, and the booking endpoint now refuses boats that are not bookable online.
= 0.1.199 =
Fixes a dashboard fatal error for non-administrator users and translates the boat type segment of German boat URLs, with 301 redirects from the old URLs.
= 0.1.198 =
Third-party boats with an iCal calendar can be booked online, the editor warns about boats that are no longer available, and the interface is fully translated.
= 0.1.197 =
The card token {{booking_has_rent_online}} now returns the real value in boat cards instead of always 0.
= 0.1.196 =
Boat listings can now show a Maradigma portfolio: pick it in the listing controls or use portfolio="UUID" in the shortcode.
= 0.1.195 =
Boats priced above 5,000 € a day are no longer hidden from Elementor listings, and the price slider now covers your most expensive boat.
= 0.1.194 =
Boat pages now keep the Page Layout (such as Elementor Full Width) and the page settings of the Elementor master template, so new and re-applied pages look like the master.
= 0.1.193 =
Adds Destination and Base port filters to boat listings, rewrites the filters section of the documentation, and fixes the price slider on shared filtered addresses.
= 0.1.192 =
The public boat address no longer exposes owner, accounting or private calendar data. "Specific boats" now really filters listings, online booking no longer sends an invalid payment method, and the obsolete-page cleanup no longer removes the pages of boats that are only unpublished.

= 0.1.191 =
Adds a Destination filter to boat listings (widget, block and shortcode), fixes the empty selectors of the Elementor Boats Archive widget, and keeps old boat addresses in their language.

= 0.1.190 =
The boat sync form now moves duplicate boat pages to the trash by default, with redirects to the kept page; pages edited or customized by hand are never retired.

= 0.1.189 =
Stops the boat sync from duplicating translated boat pages on multilingual sites, links listings to the right page, keeps boat addresses stable, and can move existing duplicates to the trash.

= 0.1.188 =
Shows the "No boats found" message and the boat cards in the page language after filtering a listing, even without the WordPress language pack.

= 0.1.187 =
Adds cabins, bathrooms, length, and skipper filters, and keeps the boat type and other shortcode attributes applied when filtering a listing.

= 0.1.186 =
Confirms compatibility with WordPress 7.1.

= 0.1.185 =
Restores full boat photo galleries and fixes the lightbox on grid layouts.

= 0.1.184 =
Prevents dynamic boat routes from shadowing static destination and boat-type landing pages.

= 0.1.183 =
Adds localized destination and boat-type routes and redirects stale boat URLs to their current canonical permalink.

= 0.1.182 =
Makes half-day availability clearer by showing every schedule and identifying occupied options.

= 0.1.181 =
Improves the visual hierarchy and readability of the rental-terms card.

= 0.1.180 =
Prevents an occupied half-day schedule or full-day rental from being offered again after availability changes.

= 0.1.179 =
Provides a clear recovery path when a booking session can no longer be renewed automatically.

= 0.1.178 =
Improves resilience and customer-facing error handling when booking or payment creation takes longer than expected.

= 0.1.177 =
Keeps customers at the terms control when opening or closing rental conditions on mobile.

= 0.1.176 =
Makes the booking title and current-step heading clearer and more consistent with the modal design.

= 0.1.175 =
Improves the visual affordance and open-state feedback of payment breakdown controls.

= 0.1.174 =
Refreshes the booking modal backdrop to improve focus and visual separation from the page.

= 0.1.173 =
Ensures the rental-terms loading state is shown in the active site language.

= 0.1.172 =
Prevents customers from being blocked by a stale booking security token while retaining duplicate-payment protection.

= 0.1.171 =
Fixes untranslated labels in custom boat cards and archive passenger filters.

= 0.1.170 =
Improves public booking abuse protection without imposing the previous low global threshold and prevents duplicate payment submissions.

= 0.1.169 =
Hardens public booking requests and removes executable files previously generated in the uploads log directory.

= 0.1.168 =
Security and compatibility hardening requested during the WordPress.org plugin review, including Select2 4.1.0.

= 0.1.167 =
Fixes mobile archive-filter sizing and restores bundled frontend translations in direct plugin installations.

= 0.1.166 =
Adds localized destination-aware URLs for synchronized boat pages. Re-save permalinks and re-synchronize existing boats when enabling `{{destination}}`.

= 0.1.165 =
Licensing, text-encoding, payment-return security, and release-package hardening for public distribution.

= 0.1.164 =
Security, compatibility, source-code documentation, and WordPress.org review-readiness update.

= 0.1.163 =
Plugin and author metadata now use distinct URLs, resolving the WordPress.org directory validation warning.

= 0.1.162 =
Plugin metadata and public documentation are now aligned, with localized descriptions for every language distributed with Maradigma.

= 0.1.161 =
Boat content widgets now provide native Elementor styling controls, and the public plugin documentation reflects the current integrations and external-service behavior.

= 0.1.44 =
Frontend dependencies are now bundled locally and the public readme metadata has been updated for the current release.

= 0.1.41 =
Metadata and directory-readiness update for the first public release workflow.
