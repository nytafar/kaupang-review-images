# Changelog

All notable changes to this plugin. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versions: [SemVer](https://semver.org/).
Entries below 2.0.0 are history: the hooks and `wcri_*` filter names they mention no longer exist — the current API
is the filter table in README.md.

## [Unreleased]

### Added
- On a review's own screen the shop can remove each thing kept about the reviewer on its own: the product photo, the profile picture, the Instagram username and consent, and the copy of the Gravatar, which is then not fetched again.
- WordPress' export of a person's data has their product reviews, with the pictures, the username and the consent.

### Changed
- Requires PHP 8.5. Every class constant has its type.
- One class answers which picture stands beside a review (`Avatars\Picture`), before WordPress makes an address at gravatar.com; it was two filters on the finished `<img>`. The class `avatar-custom` is gone from it; `wcri-custom-avatar` and `wcri-gravatar` stay.
- `kaupang/review-images/avatar_base_size` counts for Gravatars too; `gravatar_base_size` is gone.
- The `enable_*` filters are asked in `after_setup_theme`, so a theme can use them.
- A refused picture is written to WooCommerce's log (`kaupang-review-images`), with the reason, not to PHP's.

### Fixed
- A curated review of a product that isn't published no longer links to a page that isn't there. The product's name and picture still show.
- WordPress' erasure of a person's data never reached their product reviews, since WooCommerce leaves those out of comment queries: name, address and pictures stayed. They are erased now, with the pictures' files and the copy of the Gravatar.

## [2.2.0] - 2026-12-04

### Added
- An Instagram username on the review form, and, once a product photo is chosen, a box asking whether the shop may use it with credit. The consent is stored with its time and text. An erasure request removes both.
- Products → Reviews has an "Image" column: the photo, whether it may be used, and the username. It replaces the column on the Comments screen, where WooCommerce lists no reviews.

### Changed
- The review form is native markup a theme can style: a `<details>` under the form's own title, two plain file fields after the review text, a stylesheet that is only a zero-specificity floor. One script module replaces the jQuery inline scripts and `review-form-toggle.js`; the form works without script. The `wcri-upload-*` and `wcri-accordion-*` classes are gone (README "The review form").
- A phone photo over the size limit is scaled down in the browser instead of being dropped without a word.

### Fixed
- A picture sent with a review that waits for approval (every new customer's first) was never attached to it.
- A picture sent from a cached product page older than a day was dropped: the upload nonce had expired. Uploads now follow the review itself, as core's comment form does, and are stored after the review is, not before it is accepted.

### Security
- `bin/check-review-block.php` and `bin/seed-review-fixtures.php` open with `PHP_SAPI === 'cli' || exit;`, so a web request to one runs nothing (kaupang-docs#41).

## [2.1.0] - 2026-11-26

### Added
- "Vis alle" on long product review lists (#18): every review stays in the HTML, past a cap (default 8, `kaupang/review-images/review_list_cap`) the rest are hidden until the button opens them. No-JS shows all; a `#comment-…` link opens the list.
- "Les hele" on long reviews: review text clamped to 8 lines (`kaupang/review-images/review_clamp_lines`), with a button only where the clamp cuts. The theme places the button in its card.
- Gravatars served from this site: downloaded in the background, stored as WebP under `uploads/kaupang-review-images/gravatars/`, one copy per reviewer address, covering the shop's replies too. Kept at the avatar size, twice it, and 2048 px (`Gravatar::fullUrl()`); a failed refresh is retried the next day. No page links to gravatar.com any more.
- `wp kaupang-review-images gravatars [--all]`, and a daily Action Scheduler job that keeps the copies fresh (30 days).
- `uninstall.php`: removes the Gravatar copies and meta, the legacy transients and the jobs; review photos and avatars stay.
- check.php runs the load budget audit.
- Curated Review block style variations: Quote, Compact, and an unstyled default.
- `expandable` block attribute: "Read more / Les mer" for long reviews (`block/view.js`).
- `bin/seed-review-fixtures.php decorate|undecorate` for judging styles against real reviews.

### Fixed
- `wcri-gravatar` was never added to a real Gravatar's class: `get_avatar()` single-quotes its class attribute.
- Star rating rendered as overlapping text on themes without WooCommerce's star CSS; the block now ships a structural star-rating floor.
- The block build had been failing silently.

### Changed
- Gravatars no longer touch a page view: rendering was a synchronous 2 s `HEAD` per uncached reviewer, cached one day, then a hotlink to gravatar.com (#18). **After deploy run `wp kaupang-review-images gravatars`**, or reviews show no Gravatar until the daily job reaches them.
- `Gravatar::hasGravatar()` takes the `WP_Comment`, not an email; `Display::getAvatarUrl()` returns the local copy, never a gravatar.com URL.
- Review photos render `loading="lazy"`.
- Loading (conventions §5A): every hook is registered in `Plugin::boot()` with a class-string callable; the module singletons are gone. A guest page with no review and no block loads 2 files (was 9) and no assets; review submit (`preprocess_comment`, `comment_post`) and the avatar filters stay registered in every context.
- Curated Review block: `block.json` has a `version`, and `view.js` is a `viewScriptModule` that core prints only where the block renders (#17). Outside wp-admin the block registers without `editorScript`/`textdomain`, so ordinary pages no longer read `build/index.asset.php` or the translation catalogue.
- The review-form enctype footer script prints only once the upload fields have rendered, not on every product page.
- `tools/load-budget.php` and a README "Load map"; `bin/check-review-block.php` now also asserts the load map, the cross-context hooks and the admin foreign-screen rule.
- Adopted suite kit v1: `tools/pre-commit` version-sync hook, this CHANGELOG.md as the one changelog, `WC tested up to: 11.1` with `cart_checkout_blocks` declared alongside HPOS.
- Adopted suite kit v2: `readme.txt` generated from header + README.md + CHANGELOG.md (`readme.meta.json` for registry fields), `tools/release`.

## [2.0.0] - 2026-09-01

Two breaking changes — the rename and the hook removal — hence the major bump.

- **BREAKING**: renamed `woocommerce-review-images` → `kaupang-review-images`. Folder, entry
  file, text domain, GitHub repo. Every `wcri_*` filter is now `kaupang/review-images/*`.
- **BREAKING**: the five `woocommerce_review_meta_{start,author,after_author,after_verified,end}`
  actions **no longer exist**. `custom-review-meta.php` replaced WooCommerce's
  `woocommerce_review_display_meta` renderer wholesale just to emit them, and the only consumer
  anywhere was the myrvann theme moving a gravatar. WooCommerce's own renderer runs again and the
  avatar returns to `woocommerce_review_before`. They are not renamed, deprecated or shimmed:
  no third party fires or consumes them, and impersonating a core hook only misleads whoever
  greps WooCommerce for it. `kaupang/review-images/display_avatar_in_meta` and
  `WC_Review_Images_Avatar_Display::display_avatar_in_review_meta()` go with them.
- **NEW**: the **Curated Review** block (`kaupang-review-images/curated-review`) — one
  hand-picked review, nine toggles, the `kaupang-review__*` class contract, and three
  style variations of which the default ships no CSS.
  Kill switch: `kaupang/review-images/enable_block`.
- **FIXED**: a review whose author has **no email address** rendered the default mystery-person.
  The conditional-Gravatar branch only suppressed when an address was present and had no
  Gravatar — but no address means no Gravatar can exist, so that was the case most in need of
  suppressing.
- **FIXED**: the avatar gate asked the wrong question. Both `get_avatar` filters early-returned
  unless `is_product()`, so the custom-upload → real-Gravatar → nothing chain never ran off a
  product page — exactly where the default silhouette this plugin exists to suppress would show.
  The gate now tests whether the *comment* is a product review (`Support\Comments`). A latent bug
  went with it: a numeric `$id_or_email` in `get_avatar()` is a *user* id, and the old code read
  it as a comment id.
- **CHANGED**: Composer-less PSR-4 (`Kaupang\ReviewImages\` → `includes/`), `strict_types=1`,
  `KAUPANG_REVIEW_IMAGES_{VERSION,FILE,DIR,URL}`, boot wiring in `includes/Plugin.php`.
- **CHANGED**: requirements raised to PHP 8.1 / WordPress 6.7 / WooCommerce 9.0.
- **NEW**: `Reviews\Images::getImageIds()` accessor; every `_review_image_id` call site routes
  through it and loop, so multi-image support is a storage change away.
- **NEW**: `Support\Media::ingest()` — one shared size → MIME → `media_handle_upload()` path
  replacing the two near-identical upload handlers, and one copy of the MIME allowlist.
- **CHANGED**: asset versions come from `filemtime()` instead of a frozen `'1.2.1'` literal that
  had already drifted from the header.
- **REMOVED**: the ~30-line bespoke `.mo` candidate-probing loader, the dead
  `display_avatar_upload_field()`, and the `WP_DEBUG` footer probe.
- **DOCS**: two defaults were documented wrongly before this release —
  `display_avatar_in_meta` was documented `true` but was always `false` (moot: it is deleted),
  and `gravatar_base_size` was documented `200` but has always been `120`.

## [1.2.1] - 2025-12-17
- Frontend styles and a toggle script for the review image/avatar upload form (accordion form now displays correctly when open)
- Improved translation loading and updated Norwegian translations
- Declared HPOS (custom order tables) compatibility
- Gravatar existence check extracted into one shared helper (`wcri_has_gravatar()`); duplicate implementations removed
- Removed debug logging and the unused `display_avatar_upload_field()` method

## [1.2.0] - 2025-10-27
- **NEW**: Added custom avatar upload functionality for review authors
- **NEW**: Custom avatars take precedence over Gravatar images
- **NEW**: Extended conditional display logic to custom avatars
- **NEW**: Separate modular classes for avatar upload and display
- **IMPROVED**: Better code organization with dedicated includes directory
- **IMPROVED**: Enhanced extensibility with new filters and hooks
- Added `wcri_enable_avatar_upload` filter
- Added `wcri_avatar_upload_field_label_text` filter
- Added `wcri_avatar_base_size` filter
- Added `wcri_custom_avatar_html` filter
- Added `wcri_display_avatar_in_meta` filter

## [1.1.1] - 2025-05-22
- Fixed critical bug in conditional Gravatar display
- Improved Gravatar detection and caching mechanism
- Fixed HTTP status code validation for Gravatar existence check
- Enhanced error handling for Gravatar display

## [1.1.0] - 2025-05-20
- Added granular hooks for customizing review meta output
- New hooks: `woocommerce_review_meta_start`, `woocommerce_review_meta_author`, 
  `woocommerce_review_meta_after_author`, `woocommerce_review_meta_after_verified`,
  and `woocommerce_review_meta_end`
- Improved customization options for review display

## [1.0.3] - 2025-05-20
- Added ability to completely disable review images functionality via filter
- Improved documentation for all available filters
- Reorganized filter documentation for better readability

## [1.0.2] - 2025-05-19
- Added configurable Gravatar size via filter
- Added option to completely disable Gravatar functionality
- Improved Gravatar handling and documentation
- Updated WordPress and WooCommerce version requirements
- Added proper documentation and filters

## [1.0.1] - 2025-05-19
- Added conditional Gravatar loading (only shows for users with custom Gravatars)
- Fixed image display in admin comments list
- Added basic security checks
- Improved code documentation

## [1.0.0] - 2025-05-19
- Initial release
- Basic image upload functionality
- Admin interface for managing review images
