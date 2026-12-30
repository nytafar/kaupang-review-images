=== Kaupang Review Images ===
Contributors: lassejellum
Tags: woocommerce, reviews, review images, avatar, gravatar
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.5
Stable tag: 2.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Customers attach a product photo and a profile picture to their WooCommerce review; default Gravatars stay off the page.

== Description ==

Review image and avatar uploads for WooCommerce product reviews — customers attach a product photo and a profile picture to their review, stored as ordinary media attachments; conditional Gravatar loading keeps default avatars off the page. Part of the Kaupang suite.

== Installation ==

1. Upload the `kaupang-review-images` folder to `/wp-content/plugins/`
2. Activate through the Plugins menu
3. The upload fields appear in the product review form automatically

`block/build/` is committed, so deploys are copy-only — no `node` on the server. See
[Building](#building) if you change the editor JS.

== Usage ==

= For customers =

1. Open the review form (it sits closed behind its title) and write a review as usual
2. **Product Image** (optional) — upload a photo of the product. Once one is chosen, a checkbox asks
   whether the shop may use it in its own content and credit the customer
3. **Your Photo** (optional) — upload an avatar
4. **Instagram username** (optional) — `name`, `@name` or a profile link
5. Submit. Both pictures appear with the review once it is approved; the username and the consent
   are shown to the shop only.

= For administrators =

Go to **Products → Reviews**. The "Image" column shows the review photo, whether the customer lets the shop use it,
and their Instagram username; opening a review shows the
"Review Image" and "Review Author Avatar" meta boxes. Under each stands a link that removes
what is kept, one thing at a time: the photo, the profile picture, the username and consent, the copy of the Gravatar
([What a review keeps](#what-a-review-keeps)).

= For editors — the Curated Review block =

Editorial, not a feed. An editor picks *one* review and places it: a testimonial on the home
page, a callout in a blog post, a trust signal on a landing page. The same review can appear in
three places looking completely different, because the block decides only **which data elements
are present** and the theme decides how they look.

Insert **Curated Review** (Widgets category), pick a product in the sidebar, then one of its
reviews. On a product page the product is pre-filled — an editor convenience, not a different
default.

The review picker reads `GET /wc/v3/products/reviews`, whose permission is `moderate_comments`.
Administrator, Editor and Shop manager pass; Author and Contributor get a 403 and the picker says
so. The frontend renders for everyone — only *choosing* is gated.

Known cap: the picker requests `per_page=100`, so a product with more than 100 approved reviews
truncates the list.

== Changelog ==

= 2.2.0 – 2026-12-04 =

**Added**
* An Instagram username on the review form, and, once a product photo is chosen, a box asking whether the shop may use it with credit. The consent is stored with its time and text. An erasure request removes both.
* Products → Reviews has an "Image" column: the photo, whether it may be used, and the username. It replaces the column on the Comments screen, where WooCommerce lists no reviews.

**Changed**
* The review form is native markup a theme can style: a `<details>` under the form's own title, two plain file fields after the review text, a stylesheet that is only a zero-specificity floor. One script module replaces the jQuery inline scripts and `review-form-toggle.js`; the form works without script. The `wcri-upload-*` and `wcri-accordion-*` classes are gone (README "The review form").
* A phone photo over the size limit is scaled down in the browser instead of being dropped without a word.

**Fixed**
* A picture sent with a review that waits for approval (every new customer's first) was never attached to it.
* A picture sent from a cached product page older than a day was dropped: the upload nonce had expired. Uploads now follow the review itself, as core's comment form does, and are stored after the review is, not before it is accepted.

**Security**
* `bin/check-review-block.php` and `bin/seed-review-fixtures.php` open with `PHP_SAPI === 'cli' || exit;`, so a web request to one runs nothing (kaupang-docs#41).

= 2.1.0 – 2026-11-26 =

**Added**
* "Vis alle" on long product review lists (#18): every review stays in the HTML, past a cap (default 8, `kaupang/review-images/review_list_cap`) the rest are hidden until the button opens them. No-JS shows all; a `#comment-…` link opens the list.
* "Les hele" on long reviews: review text clamped to 8 lines (`kaupang/review-images/review_clamp_lines`), with a button only where the clamp cuts. The theme places the button in its card.
* Gravatars served from this site: downloaded in the background, stored as WebP under `uploads/kaupang-review-images/gravatars/`, one copy per reviewer address, covering the shop's replies too. Kept at the avatar size, twice it, and 2048 px (`Gravatar::fullUrl()`); a failed refresh is retried the next day. No page links to gravatar.com any more.
* `wp kaupang-review-images gravatars [--all]`, and a daily Action Scheduler job that keeps the copies fresh (30 days).
* `uninstall.php`: removes the Gravatar copies and meta, the legacy transients and the jobs; review photos and avatars stay.
* check.php runs the load budget audit.
* Curated Review block style variations: Quote, Compact, and an unstyled default.
* `expandable` block attribute: "Read more / Les mer" for long reviews (`block/view.js`).
* `bin/seed-review-fixtures.php decorate|undecorate` for judging styles against real reviews.

**Fixed**
* `wcri-gravatar` was never added to a real Gravatar's class: `get_avatar()` single-quotes its class attribute.
* Star rating rendered as overlapping text on themes without WooCommerce's star CSS; the block now ships a structural star-rating floor.
* The block build had been failing silently.

**Changed**
* Gravatars no longer touch a page view: rendering was a synchronous 2 s `HEAD` per uncached reviewer, cached one day, then a hotlink to gravatar.com (#18). **After deploy run `wp kaupang-review-images gravatars`**, or reviews show no Gravatar until the daily job reaches them.
* `Gravatar::hasGravatar()` takes the `WP_Comment`, not an email; `Display::getAvatarUrl()` returns the local copy, never a gravatar.com URL.
* Review photos render `loading="lazy"`.
* Loading (conventions §5A): every hook is registered in `Plugin::boot()` with a class-string callable; the module singletons are gone. A guest page with no review and no block loads 2 files (was 9) and no assets; review submit (`preprocess_comment`, `comment_post`) and the avatar filters stay registered in every context.
* Curated Review block: `block.json` has a `version`, and `view.js` is a `viewScriptModule` that core prints only where the block renders (#17). Outside wp-admin the block registers without `editorScript`/`textdomain`, so ordinary pages no longer read `build/index.asset.php` or the translation catalogue.
* The review-form enctype footer script prints only once the upload fields have rendered, not on every product page.
* `tools/load-budget.php` and a README "Load map"; `bin/check-review-block.php` now also asserts the load map, the cross-context hooks and the admin foreign-screen rule.
* Adopted suite kit v1: `tools/pre-commit` version-sync hook, this CHANGELOG.md as the one changelog, `WC tested up to: 11.1` with `cart_checkout_blocks` declared alongside HPOS.
* Adopted suite kit v2: `readme.txt` generated from header + README.md + CHANGELOG.md (`readme.meta.json` for registry fields), `tools/release`.

= 2.0.0 – 2026-09-01 =

Two breaking changes — the rename and the hook removal — hence the major bump.

* **BREAKING**: renamed `woocommerce-review-images` → `kaupang-review-images`. Folder, entry
  file, text domain, GitHub repo. Every `wcri_*` filter is now `kaupang/review-images/*`.
* **BREAKING**: the five `woocommerce_review_meta_{start,author,after_author,after_verified,end}`
  actions **no longer exist**. `custom-review-meta.php` replaced WooCommerce's
  `woocommerce_review_display_meta` renderer wholesale just to emit them, and the only consumer
  anywhere was the myrvann theme moving a gravatar. WooCommerce's own renderer runs again and the
  avatar returns to `woocommerce_review_before`. They are not renamed, deprecated or shimmed:
  no third party fires or consumes them, and impersonating a core hook only misleads whoever
  greps WooCommerce for it. `kaupang/review-images/display_avatar_in_meta` and
  `WC_Review_Images_Avatar_Display::display_avatar_in_review_meta()` go with them.
* **NEW**: the **Curated Review** block (`kaupang-review-images/curated-review`) — one
  hand-picked review, nine toggles, the `kaupang-review__*` class contract, and three
  style variations of which the default ships no CSS.
  Kill switch: `kaupang/review-images/enable_block`.
* **FIXED**: a review whose author has **no email address** rendered the default mystery-person.
  The conditional-Gravatar branch only suppressed when an address was present and had no
  Gravatar — but no address means no Gravatar can exist, so that was the case most in need of
  suppressing.
* **FIXED**: the avatar gate asked the wrong question. Both `get_avatar` filters early-returned
  unless `is_product()`, so the custom-upload → real-Gravatar → nothing chain never ran off a
  product page — exactly where the default silhouette this plugin exists to suppress would show.
  The gate now tests whether the *comment* is a product review (`Support\Comments`). A latent bug
  went with it: a numeric `$id_or_email` in `get_avatar()` is a *user* id, and the old code read
  it as a comment id.
* **CHANGED**: Composer-less PSR-4 (`Kaupang\ReviewImages\` → `includes/`), `strict_types=1`,
  `KAUPANG_REVIEW_IMAGES_{VERSION,FILE,DIR,URL}`, boot wiring in `includes/Plugin.php`.
* **CHANGED**: requirements raised to PHP 8.1 / WordPress 6.7 / WooCommerce 9.0.
* **NEW**: `Reviews\Images::getImageIds()` accessor; every `_review_image_id` call site routes
  through it and loop, so multi-image support is a storage change away.
* **NEW**: `Support\Media::ingest()` — one shared size → MIME → `media_handle_upload()` path
  replacing the two near-identical upload handlers, and one copy of the MIME allowlist.
* **CHANGED**: asset versions come from `filemtime()` instead of a frozen `'1.2.1'` literal that
  had already drifted from the header.
* **REMOVED**: the ~30-line bespoke `.mo` candidate-probing loader, the dead
  `display_avatar_upload_field()`, and the `WP_DEBUG` footer probe.
* **DOCS**: two defaults were documented wrongly before this release —
  `display_avatar_in_meta` was documented `true` but was always `false` (moot: it is deleted),
  and `gravatar_base_size` was documented `200` but has always been `120`.

= 1.2.1 – 2025-12-17 =

* Frontend styles and a toggle script for the review image/avatar upload form (accordion form now displays correctly when open)
* Improved translation loading and updated Norwegian translations
* Declared HPOS (custom order tables) compatibility
* Gravatar existence check extracted into one shared helper (`wcri_has_gravatar()`); duplicate implementations removed
* Removed debug logging and the unused `display_avatar_upload_field()` method

= 1.2.0 – 2025-10-27 =

* **NEW**: Added custom avatar upload functionality for review authors
* **NEW**: Custom avatars take precedence over Gravatar images
* **NEW**: Extended conditional display logic to custom avatars
* **NEW**: Separate modular classes for avatar upload and display
* **IMPROVED**: Better code organization with dedicated includes directory
* **IMPROVED**: Enhanced extensibility with new filters and hooks
* Added `wcri_enable_avatar_upload` filter
* Added `wcri_avatar_upload_field_label_text` filter
* Added `wcri_avatar_base_size` filter
* Added `wcri_custom_avatar_html` filter
* Added `wcri_display_avatar_in_meta` filter

= 1.1.1 – 2025-05-22 =

* Fixed critical bug in conditional Gravatar display
* Improved Gravatar detection and caching mechanism
* Fixed HTTP status code validation for Gravatar existence check
* Enhanced error handling for Gravatar display

= 1.1.0 – 2025-05-20 =

* Added granular hooks for customizing review meta output
* New hooks: `woocommerce_review_meta_start`, `woocommerce_review_meta_author`, 
  `woocommerce_review_meta_after_author`, `woocommerce_review_meta_after_verified`,
  and `woocommerce_review_meta_end`
* Improved customization options for review display

= 1.0.3 – 2025-05-20 =

* Added ability to completely disable review images functionality via filter
* Improved documentation for all available filters
* Reorganized filter documentation for better readability

= 1.0.2 – 2025-05-19 =

* Added configurable Gravatar size via filter
* Added option to completely disable Gravatar functionality
* Improved Gravatar handling and documentation
* Updated WordPress and WooCommerce version requirements
* Added proper documentation and filters

= 1.0.1 – 2025-05-19 =

* Added conditional Gravatar loading (only shows for users with custom Gravatars)
* Fixed image display in admin comments list
* Added basic security checks
* Improved code documentation

= 1.0.0 – 2025-05-19 =

* Initial release
* Basic image upload functionality
* Admin interface for managing review images

== Upgrade Notice ==

= 2.0.0 =
The plugin folder, text domain and every filter name changed, and the five
`woocommerce_review_meta_*` actions were deleted. If anything in your theme hooks them — the
myrvann child theme did — that code must move to `woocommerce_review_before` in the same
deploy window, or the byline avatar silently disappears.
