<?php
/**
 * Runnable check for the Curated Review block. Exits non-zero on failure.
 *
 *   sudo -u myrvann wp --path=/var/www/staging.myrvann.no/htdocs \
 *     eval-file wp-content/plugins/kaupang-review-images/bin/check-review-block.php
 *
 * Seeds its own fixture, asserts, and trashes it again -- including when an
 * assertion fails, so a red run does not leave a review behind. No PHPUnit, no
 * fixtures framework: this is the smallest thing that goes red if the block,
 * the accessor or the avatar chain breaks.
 *
 * The Gravatar half of the avatar chain is made deterministic by pre-seeding
 * the comment meta Gravatar::urls() reads, and every lookup is answered
 * by a pre_http_request stub, so the check never depends on a network round
 * trip to gravatar.com.
 *
 * @package KaupangReviewImages
 */

PHP_SAPI === 'cli' || exit; // a check, never a web page (conventions.md: tests and tools)

// No declare(strict_types=1): `wp eval-file` evals the source, and a declare
// must be the first statement of a script.

// wp-fail2ban's syslog writer reads $_SERVER['HTTP_HOST'] unguarded and fatals
// under WP-CLI without it. Not our bug, but it takes the whole check down.
// ponytail: drop this line if wp-fail2ban ever guards its own getHost().
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? (string) wp_parse_url(home_url(), PHP_URL_HOST);

// What a fully booted request (plugins_loaded and init done, nothing rendered) has loaded
// from this plugin. Taken before anything below touches a module class.
$GLOBALS['kri_boot_files'] = array_values(array_map(
    static fn(string $f): string => substr($f, strlen(KAUPANG_REVIEW_IMAGES_DIR)),
    array_filter(get_included_files(), static fn(string $f): bool => strpos($f, KAUPANG_REVIEW_IMAGES_DIR) === 0)
));

define('KRI_FIXTURES_LIB', true);
require_once __DIR__ . '/seed-review-fixtures.php';

use Kaupang\ReviewImages\Avatars\Gravatar;
use Kaupang\ReviewImages\Avatars\GravatarCheck;
use Kaupang\ReviewImages\Avatars\Picture;
use Kaupang\ReviewImages\Block\CuratedReview;
use Kaupang\ReviewImages\Plugin;
use Kaupang\ReviewImages\Admin\ReviewScreen;
use Kaupang\ReviewImages\Reviews\Credit;
use Kaupang\ReviewImages\Reviews\Form;
use Kaupang\ReviewImages\Reviews\Kept;
use Kaupang\ReviewImages\Reviews\ListCap;
use Kaupang\ReviewImages\Reviews\Personal;
use Kaupang\ReviewImages\Reviews\Pictures;
use Kaupang\ReviewImages\Support\Media;

// $GLOBALS, not `global`: `wp eval-file` evals this inside a method, so the
// top-level scope here is function scope and `global` would bind elsewhere.
// That silently made every failure invisible and the exit code always 0.
$GLOBALS['kri_failures'] = [];
$GLOBALS['kri_checks']   = 0;

function kri_check(string $name, bool $ok, string $detail = ''): void
{
    $GLOBALS['kri_checks']++;

    if ($ok) {
        echo "  ok   $name\n";

        return;
    }

    echo "  FAIL $name" . ($detail !== '' ? " -- $detail" : '') . "\n";
    $GLOBALS['kri_failures'][] = $name;
}

/** A 1×1 PNG: what the stubbed gravatar.com returns. */
function kri_png(): string
{
    return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
}

/** Seed the answer GravatarCheck would store: with $exists, a real local copy. */
function kri_gravatar_cache(int $commentId, bool $exists): void
{
    $file = $exists ? Gravatar::store('kri-' . $commentId . '@kaupang-review-images.invalid', ['ext' => 'png', '1x' => kri_png(), '2x' => kri_png(), 'full' => kri_png()]) : '';
    update_comment_meta($commentId, Gravatar::META_HAS, $exists ? 'yes' : 'no');
    update_comment_meta($commentId, Gravatar::META_CHECKED, time());
    $file ? update_comment_meta($commentId, Gravatar::META_FILE, $file) : delete_comment_meta($commentId, Gravatar::META_FILE);
}

/** Absolute paths of a META_FILE value's two copies. */
function kri_gravatar_paths(string $file): array
{
    [$stem, $ext] = explode('.', $file, 2);

    return array_map(static fn($d) => Gravatar::base('dir') . "/{$stem}@{$d}.{$ext}", Gravatar::DENSITIES);
}

/**
 * Answer every outgoing HTTP request with $status (or a WP_Error for null); count those to gravatar.com.
 *
 * @return callable the filter, to remove again
 */
function kri_stub_http(?int $status): callable
{
    $GLOBALS['kri_http_calls'] = 0;
    $stub = static function ($pre, $args, $url) use ($status) {
        // Other plugins make requests of their own when a comment is inserted; count only ours.
        if (strpos((string) $url, 'gravatar.com') !== false) {
            $GLOBALS['kri_http_calls']++;
        }

        return $status === null
            ? new WP_Error('kri_offline', 'stubbed')
            : [
                'headers'  => $status === 200 ? ['content-type' => 'image/png'] : [],
                'body'     => $status === 200 ? kri_png() : '',
                'response' => ['code' => $status, 'message' => ''],
                'cookies'  => [],
            ];
    };
    add_filter('pre_http_request', $stub, 10, 3);

    return $stub;
}

/** Every toggle on, so nothing is hidden from the assertions. */
function kri_all_on(int $reviewId): array
{
    return [
        'reviewId'         => $reviewId,
        'showBody'         => true,
        'showReviewImages' => true,
        'showRating'       => true,
        'showAuthor'       => true,
        'showAvatar'       => true,
        'showVerified'     => true,
        'showDate'         => true,
        'showProductName'  => true,
        'showProductImage' => true,
    ];
}

function kri_all_off(int $reviewId): array
{
    return array_merge(kri_all_on($reviewId), array_fill_keys([
        'showBody',
        'showReviewImages',
        'showRating',
        'showAuthor',
        'showAvatar',
        'showVerified',
        'showDate',
        'showProductName',
        'showProductImage',
    ], false));
}

// --- loading (README "Load map") -------------------------------------------
echo "loading\n";
kri_check(
    'boot loads only the main file and Plugin',
    $GLOBALS['kri_boot_files'] === ['kaupang-review-images.php', 'includes/Plugin.php'],
    implode(', ', $GLOBALS['kri_boot_files'])
);

// Every hook that can fire outside a page view (wp-comments-post.php, REST comment
// creation, admin) is registered in this CLI request too, with a class-string callable.
$kriHooks = [
    ['comment_post', [Pictures::class, 'save'], 10],
    ['comment_post', [Credit::class, 'save'], 20],
    ['wp_anonymize_comment', [Personal::class, 'erase'], PHP_INT_MAX],
    ['wp_privacy_personal_data_exporters', [Personal::class, 'exporters'], 10],
    ['wp_privacy_personal_data_erasers', [Personal::class, 'erasers'], 10],
    ['woocommerce_review_before', [Pictures::class, 'show'], 10],
    ['woocommerce_product_review_comment_form_args', [Form::class, 'args'], 20],
    ['pre_get_avatar', [Picture::class, 'html'], 10],
    ['comment_post', [GravatarCheck::class, 'onCommentPost'], 10],
    ['transition_comment_status', [GravatarCheck::class, 'onStatusChange'], 10],
    ['edit_comment', [GravatarCheck::class, 'onEdit'], 10],
    ['delete_comment', [GravatarCheck::class, 'onDelete'], 10],
    [GravatarCheck::HOOK_CHECK, [GravatarCheck::class, 'check'], 10],
    [GravatarCheck::HOOK_REFRESH, [GravatarCheck::class, 'refresh'], 10],
    ['action_scheduler_ensure_recurring_actions', [GravatarCheck::class, 'ensureSchedule'], 10],
];
foreach ($kriHooks as [$hook, $cb, $prio]) {
    kri_check("$hook → {$cb[0]}::{$cb[1]} at $prio", has_filter($hook, $cb) === $prio && is_callable($cb));
}

$kriType = WP_Block_Type_Registry::get_instance()->get_registered(Plugin::BLOCK_NAME);
kri_check('block registered with its render callback', $kriType && $kriType->render_callback === [CuratedReview::class, 'render']);
kri_check(
    'view script is a module core enqueues on render',
    $kriType && $kriType->view_script_module_ids === ['kaupang-review-images-curated-review-view-script-module'] && $kriType->view_script_handles === []
);
kri_check('style is registered for core to enqueue on render', $kriType && $kriType->style_handles === ['kaupang-review-images-curated-review-style']);
kri_check('no editor script outside wp-admin', $kriType && $kriType->editor_script_handles === []);

// In wp-admin the editor gets its script and the translated title. is_admin() follows
// the current screen; CLI has none, so lend it one and take it back.
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
$kriMeta = wp_json_file_decode(KAUPANG_REVIEW_IMAGES_DIR . 'block/block.json', ['associative' => true]);
kri_check('front end drops editorScript and textdomain', !isset(Plugin::blockMetadata($kriMeta)['editorScript']) && !isset(Plugin::blockMetadata($kriMeta)['textdomain']));
set_current_screen('post');
$kriAdmin = Plugin::blockMetadata($kriMeta);
kri_check('wp-admin keeps editorScript and textdomain', isset($kriAdmin['editorScript'], $kriAdmin['textdomain']));

// Pattern E: on a foreign admin screen none of this plugin's handles is queued.
$kriBefore = array_merge(wp_scripts()->queue, wp_styles()->queue);
foreach ($GLOBALS['wp_filter']['admin_enqueue_scripts']->callbacks ?? [] as $kriCbs) {
    foreach ($kriCbs as $kriCb) {
        $fn = $kriCb['function'];
        if (is_array($fn) && is_string($fn[0]) && strpos($fn[0], 'Kaupang\\ReviewImages\\') === 0) {
            call_user_func($fn, 'index.php');
        }
    }
}
$kriLeaked = array_filter(
    array_diff(array_merge(wp_scripts()->queue, wp_styles()->queue), $kriBefore),
    static fn(string $h): bool => strpos($h, 'kaupang-review-images') === 0
);
kri_check('no admin assets on a foreign screen', $kriLeaked === [], implode(', ', $kriLeaked));
$GLOBALS['current_screen'] = null;

$fixture = kri_fixture_create();
$id      = $fixture['comment_id'];

try {
    echo "fixture: review {$id} on product {$fixture['product_id']}\n";

    // --- accessor -----------------------------------------------------------
    kri_check(
        'a review with a photo has its id',
        Kept::Photo->has($id) && Kept::Photo->value($id) === (string) $fixture['image_id'],
        Kept::Photo->value($id)
    );

    $bare = wp_insert_comment([
        'comment_post_ID'  => $fixture['product_id'],
        'comment_author'       => 'Kaupang Fixture (no image)',
        'comment_author_email' => 'no-avatar@kaupang-review-images.invalid',
        'comment_type'         => 'review',
        'comment_approved' => 1,
        'comment_content'  => 'Fixture without an image.',
    ]);
    $bare = (int) $bare;
    update_comment_meta($bare, KRI_FIXTURE_META, 1);

    kri_check('a review without one has nothing', !Kept::Photo->has($bare) && Pictures::photo($bare, 'medium') === '');

    // --- render: happy path -------------------------------------------------
    kri_gravatar_cache($id, true);
    $html = CuratedReview::render(kri_all_on($id));

    // Assert against the OPENING <article> TAG, not the whole document: a
    // substring search for class="kaupang-review passes on any child element,
    // and state attributes would pass wherever they sat.
    preg_match('#^<article\b[^>]*>#', $html, $rootMatch);
    $root = $rootMatch[0] ?? '';

    kri_check('root element is <article> with the block class', (bool) preg_match('#\bclass="[^"]*\bkaupang-review\b#', $root), $root);
    kri_check('root carries data-review-id', strpos($root, 'data-review-id="' . $id . '"') !== false, $root);
    kri_check('root carries data-rating', strpos($root, 'data-rating="5"') !== false, $root);
    kri_check('root carries data-verified', strpos($root, 'data-verified="1"') !== false, $root);
    kri_check('root carries data-has-images', strpos($root, 'data-has-images="1"') !== false, $root);
    kri_check('review image renders', strpos($html, 'kaupang-review__image') !== false);
    kri_check('rating renders WooCommerce star markup', strpos($html, 'class="star-rating"') !== false);

    // Document order is part of the contract: body, images, rating, author,
    // product. Toggles decide presence, never position.
    $order = [];
    foreach (['kaupang-review__body', 'kaupang-review__images', 'kaupang-review__rating', 'kaupang-review__author', 'kaupang-review__product'] as $class) {
        $order[$class] = strpos($html, $class);
    }
    // strpos() returns false for an absent element, and false sorts before every
    // integer -- so a missing section used to make this assertion vacuously
    // true. Every section must be present AND in order.
    $missing   = array_keys($order, false, true);
    $positions = array_values($order);
    $sorted    = $positions;
    sort($sorted);
    kri_check(
        'document order is body, images, rating, author, product',
        !$missing && $positions === $sorted,
        $missing ? 'missing: ' . implode(', ', $missing) : wp_json_encode($order)
    );

    // --- read more ----------------------------------------------------------
    $plain = CuratedReview::render(kri_all_on($id));
    kri_check('no expand button unless asked for', strpos($plain, 'kaupang-review__more') === false);
    kri_check('no data-expandable unless asked for', strpos($plain, 'data-expandable') === false);

    $expand = CuratedReview::render(array_merge(kri_all_on($id), ['expandable' => true]));
    kri_check('expandable marks the root', strpos($expand, 'data-expandable') !== false);
    kri_check('expand button ships hidden', (bool) preg_match('#<button[^>]*kaupang-review__more[^>]*\bhidden\b#', $expand), $expand);
    kri_check('expand button starts collapsed', strpos($expand, 'aria-expanded="false"') !== false);

    // aria-controls must point at THIS instance's body, and two instances on one
    // page must not collide -- the same review can legitimately appear twice.
    preg_match('#<blockquote class="kaupang-review__body" id="([^"]+)"#', $expand, $bodyIdMatch);
    preg_match('#<button[^>]*aria-controls="([^"]+)"#', $expand, $controlsMatch);
    kri_check(
        'aria-controls points at this instance\'s body',
        !empty($bodyIdMatch[1]) && ($bodyIdMatch[1] ?? null) === ($controlsMatch[1] ?? null),
        wp_json_encode([$bodyIdMatch[1] ?? null, $controlsMatch[1] ?? null])
    );

    $second = CuratedReview::render(array_merge(kri_all_on($id), ['expandable' => true]));
    preg_match('#<blockquote class="kaupang-review__body" id="([^"]+)"#', $second, $secondIdMatch);
    kri_check(
        'a second instance of the same review gets its own id',
        !empty($secondIdMatch[1]) && $secondIdMatch[1] !== ($bodyIdMatch[1] ?? null),
        wp_json_encode([$bodyIdMatch[1] ?? null, $secondIdMatch[1] ?? null])
    );

    kri_check(
        'both label states travel with the button',
        strpos($expand, 'data-label-more=') !== false && strpos($expand, 'data-label-less=') !== false
    );

    kri_check(
        'expandable is inert when the body is hidden',
        strpos(CuratedReview::render(array_merge(kri_all_on($id), ['expandable' => true, 'showBody' => false])), 'kaupang-review__more') === false
    );

    // --- render: empty states ----------------------------------------------
    kri_check('deleted id renders empty on the frontend', CuratedReview::render(['reviewId' => 999999999]) === '');
    kri_check('id 0 renders empty on the frontend', CuratedReview::render(['reviewId' => 0]) === '');

    // Created unapproved rather than transitioned: wp_set_comment_status() fires
    // the post-author notification chain, which is what drags wp-fail2ban in.
    $unapproved = (int) wp_insert_comment([
        'comment_post_ID'  => $fixture['product_id'],
        'comment_author'   => 'Kaupang Fixture (unapproved)',
        'comment_type'     => 'review',
        'comment_approved' => 0,
        'comment_content'  => 'Fixture awaiting moderation.',
    ]);
    update_comment_meta($unapproved, KRI_FIXTURE_META, 1);
    kri_check('unapproved review renders empty', CuratedReview::render(kri_all_on($unapproved)) === '');

    // --- render: a product nobody can visit --------------------------------
    $kriDraft  = static fn($status, $post): mixed => (int) $post->ID === (int) $fixture['product_id'] ? 'draft' : $status;
    add_filter('get_post_status', $kriDraft, 10, 2);
    $kriHidden = CuratedReview::render(kri_all_on($id));
    remove_filter('get_post_status', $kriDraft, 10);
    kri_check('a review of a product that isn\'t published names it without a link', str_contains($kriHidden, 'kaupang-review__product-name')
        && !str_contains($kriHidden, 'kaupang-review__product-link') && !str_contains($kriHidden, ' cite='));
    kri_check('... and with one when it is', str_contains($html, 'kaupang-review__product-link'));

    // --- render: all toggles off -------------------------------------------
    $off = CuratedReview::render(kri_all_off($id));
    preg_match('#^<article\b[^>]*>#', $off, $offRoot);
    kri_check('all toggles off keeps the state attributes', strpos($offRoot[0] ?? '', 'data-rating="5"') !== false, $off);
    kri_check(
        'all toggles off emits no children',
        (bool) preg_match('#^<article [^>]*></article>$#', trim($off)),
        trim($off)
    );

    // --- no structured data, no inline style we authored ---------------------
    kri_check('no itemprop', stripos($html, 'itemprop') === false);
    kri_check('no itemscope', stripos($html, 'itemscope') === false);
    kri_check('no JSON-LD', stripos($html, 'application/ld') === false);

    // WooCommerce's own star span carries style="width:X%" -- that is its data
    // encoding of the rating, not markup this block authored. Everything
    // outside it must be style-free.
    $outsideStars = (string) preg_replace('#<span class="star-rating".*?</span></span>#s', '', $html);
    kri_check('no inline style outside WooCommerce\'s star span', stripos($outsideStars, 'style=') === false, $outsideStars);

    // --- the stylesheet keeps its side of the split -------------------------
    // Structure here, chrome in the theme. Three rules, each one a promise a
    // theme is entitled to rely on, and each one a thing a hurried edit breaks
    // without any test noticing.
    $css = (string) file_get_contents(KAUPANG_REVIEW_IMAGES_DIR . 'block/build/style-index.css');

    // 1. Zero specificity throughout: every selector wrapped in :where(), so a
    //    theme always wins on a single class regardless of load order. The lone
    //    exception is the margin reset, whose job IS to out-rank a theme's
    //    element-level `article > *` -- see the comment on it in style.scss.
    preg_match_all('#(^|\})\s*([^{}@]+)\{#', $css, $selectors);
    $specific = array_values(array_filter(
        array_map('trim', $selectors[2] ?? []),
        static fn($sel) => $sel !== ''
            && strpos($sel, ':where') === false
            && strpos($sel, '.kaupang-review:is(') !== 0
    ));
    kri_check('every selector is zero-specificity', $specific === [], implode(' | ', $specific));

    // 2. No custom property declared, with one exception: Compact states the
    //    line count that IS its identity. Everything else is a slot, read as
    //    var(--slot, var(--upstream, literal)) so a theme's scale wins untouched.
    preg_match_all('#(--kaupang-review-[a-z-]+)\s*:#', $css, $declared);
    $unexpected = array_values(array_diff(
        array_unique($declared[1] ?? []),
        ['--kaupang-review-body-lines']
    ));
    kri_check('declares no slot but Compact\'s own', $unexpected === [], implode(', ', $unexpected));

    // 3. No chrome. The three allowed strings are resets and structure, not
    //    decoration: `background:none`/`border:0` strip UA button and blockquote
    //    chrome, `border-radius:50%` is what makes an avatar an avatar.
    preg_match_all('#(?:background|border|box-shadow|font-family)[a-z-]*\s*:\s*[^;}]+#', $css, $paint);
    $chrome = array_values(array_diff(
        array_unique(array_map(
            static fn($d) => preg_replace('/\s+/', '', $d),
            $paint[0] ?? []
        )),
        ['background:none', 'border:0', 'border-radius:50%']
    ));
    kri_check('ships no chrome', $chrome === [], implode(' | ', $chrome));

    // --- avatar chain -------------------------------------------------------
    // Upload must beat a real Gravatar.
    kri_gravatar_cache($id, true);
    $withUpload = CuratedReview::render(kri_all_on($id));
    $avatarUrl  = (string) wp_get_attachment_image_url($fixture['avatar_id'], [120, 120]);
    kri_check('custom upload wins over a real Gravatar', $avatarUrl !== '' && strpos($withUpload, $avatarUrl) !== false);
    kri_check('avatar carries the block class', strpos($withUpload, 'kaupang-review__avatar') !== false);

    // Neither an upload nor a Gravatar must produce no <img> at all.
    $noAvatar = array_merge(kri_all_on($bare), ['showReviewImages' => false, 'showProductImage' => false]);
    kri_gravatar_cache($bare, false);
    $bareHtml = CuratedReview::render($noAvatar);
    kri_check('no upload and no Gravatar renders no <img>', stripos($bareHtml, '<img') === false, $bareHtml);

    // A review with no author address at all: no Gravatar can exist, so the
    // default silhouette must not survive either.
    $anon = (int) wp_insert_comment([
        'comment_post_ID'  => $fixture['product_id'],
        'comment_author'   => 'Kaupang Fixture (no email)',
        'comment_type'     => 'review',
        'comment_approved' => 1,
        'comment_content'  => 'Fixture with no author email.',
    ]);
    update_comment_meta($anon, KRI_FIXTURE_META, 1);
    $anonHtml = CuratedReview::render(array_merge(kri_all_on($anon), ['showReviewImages' => false, 'showProductImage' => false]));
    kri_check('review with no author email renders no <img>', stripos($anonHtml, '<img') === false, $anonHtml);

    // --- Gravatar: downloaded in the background, served from uploads ---------
    echo "gravatar\n";
    // Strip the answer the avatar-chain block above seeded: $bare is now "never checked".
    foreach ([Gravatar::META_HAS, Gravatar::META_FILE, Gravatar::META_CHECKED] as $kriKey) {
        delete_comment_meta($bare, $kriKey);
    }

    $stub = kri_stub_http(200);
    $neverChecked = CuratedReview::render($noAvatar);
    kri_check('render never calls gravatar.com', $GLOBALS['kri_http_calls'] === 0, $GLOBALS['kri_http_calls'] . ' requests');
    kri_check('a review never checked renders no <img>', stripos($neverChecked, '<img') === false, $neverChecked);
    kri_check('a review never checked is due', in_array($bare, GravatarCheck::due(PHP_INT_MAX), true));

    // A second review by the same address shares the download.
    $twin = (int) wp_insert_comment([
        'comment_post_ID'      => $fixture['product_id'],
        'comment_author'       => 'Kaupang Fixture (twin)',
        'comment_author_email' => get_comment($bare)->comment_author_email,
        'comment_type'         => 'review',
        'comment_approved'     => 1,
        'comment_content'      => 'Fixture by the same address.',
    ]);
    update_comment_meta($twin, KRI_FIXTURE_META, 1);

    kri_check('check stores a copy on 200', GravatarCheck::check($bare) === true && get_comment_meta($bare, Gravatar::META_HAS, true) === 'yes');
    kri_check('one download per address: three sizes', $GLOBALS['kri_http_calls'] === 3, $GLOBALS['kri_http_calls'] . ' requests');
    $kriFile  = (string) get_comment_meta($bare, Gravatar::META_FILE, true);
    $kriPaths = $kriFile !== '' ? kri_gravatar_paths($kriFile) : ['', ''];
    kri_check('all three copies are on disk', $kriFile !== '' && count(array_filter($kriPaths, 'is_file')) === 3, $kriFile);
    kri_check('the file name carries no plain email hash', strpos($kriFile, md5((string) get_comment($bare)->comment_author_email)) === false && strpos($kriFile, hash('sha256', (string) get_comment($bare)->comment_author_email)) === false);
    kri_check('the same address shares the copy', get_comment_meta($twin, Gravatar::META_FILE, true) === $kriFile);
    kri_check('check stamps the time', abs((int) get_comment_meta($bare, Gravatar::META_CHECKED, true) - time()) < 60);
    kri_check('a fresh answer is not due', !in_array($bare, GravatarCheck::due(PHP_INT_MAX), true));
    kri_check('--all includes fresh answers', in_array($bare, GravatarCheck::due(PHP_INT_MAX, true), true));

    $GLOBALS['kri_http_calls'] = 0;
    $withGravatar = CuratedReview::render(array_merge($noAvatar, ['showAvatar' => true]));
    kri_check('a stored copy renders, marked wcri-gravatar', strpos($withGravatar, 'wcri-gravatar') !== false, $withGravatar);
    kri_check('src and srcset point at this site', strpos($withGravatar, Gravatar::base('url')) !== false && stripos($withGravatar, 'gravatar.com') === false, $withGravatar);
    kri_check('rendering a copy makes no request', $GLOBALS['kri_http_calls'] === 0);
    kri_check('the full copy is known too', str_contains((string) (Picture::of(get_comment($bare))['full'] ?? ''), '@full.'));
    remove_filter('pre_http_request', $stub, 10);

    // A copy recorded but gone from disk must not fall back to gravatar.com.
    update_comment_meta($twin, Gravatar::META_FILE, 'garbage');
    $broken = CuratedReview::render(array_merge(kri_all_on($twin), ['showReviewImages' => false, 'showProductImage' => false]));
    kri_check('no valid copy renders no <img>, never a hotlink', stripos($broken, '<img') === false, $broken);
    update_comment_meta($twin, Gravatar::META_FILE, $kriFile);

    update_comment_meta($bare, Gravatar::META_CHECKED, time() - (GravatarCheck::RECHECK_DAYS + 1) * DAY_IN_SECONDS);
    kri_check('an answer older than RECHECK_DAYS is due', in_array($bare, GravatarCheck::due(PHP_INT_MAX), true));

    $stub = kri_stub_http(null);
    kri_check('a network error keeps the copy', GravatarCheck::check($bare) === null && get_comment_meta($bare, Gravatar::META_FILE, true) === $kriFile && is_file($kriPaths[1]));
    $retry = (int) get_comment_meta($bare, Gravatar::META_CHECKED, true);
    kri_check('a network error is retried on the next daily run, not in a month', $retry > time() - GravatarCheck::RECHECK_DAYS * DAY_IN_SECONDS && $retry < time() - (GravatarCheck::RECHECK_DAYS - 2) * DAY_IN_SECONDS);
    remove_filter('pre_http_request', $stub, 10);
    update_comment_meta($bare, Gravatar::META_CHECKED, time() - (GravatarCheck::RECHECK_DAYS + 1) * DAY_IN_SECONDS);

    $stub = kri_stub_http(404);
    kri_check('check stores no on 404', GravatarCheck::check($bare) === false && get_comment_meta($bare, Gravatar::META_HAS, true) === 'no');
    kri_check('a removed Gravatar deletes the copy for every review', array_filter($kriPaths, 'is_file') === [] && get_comment_meta($twin, Gravatar::META_FILE, true) === '');
    remove_filter('pre_http_request', $stub, 10);

    // Deleting a review deletes its copy only once no other review uses it.
    $stub = kri_stub_http(200);
    GravatarCheck::check($bare);
    $kriPaths = kri_gravatar_paths((string) get_comment_meta($bare, Gravatar::META_FILE, true));
    remove_filter('pre_http_request', $stub, 10);
    wp_delete_comment($twin, true);
    kri_check('deleting one of two reviews keeps the shared copy', is_file($kriPaths[1]));

    kri_check('check ignores a non-review', GravatarCheck::check(0) === null);

    // The shop's reply to a review renders in the same list: its Gravatar is local too.
    $reply = (int) wp_insert_comment([
        'comment_post_ID'      => $fixture['product_id'],
        'comment_parent'       => $id,
        'comment_author'       => 'Kaupang Fixture (shop reply)',
        'comment_author_email' => 'shop-reply@kaupang-review-images.invalid',
        'comment_type'         => 'comment',
        'comment_approved'     => 1,
        'comment_content'      => 'Fixture reply.',
    ]);
    update_comment_meta($reply, KRI_FIXTURE_META, 1);
    // KRI_FIXTURE_META is read with type 'review' by the fixture cleanup; this one is removed here.
    kri_check('a reply with no copy renders no <img>, never a hotlink', get_avatar(get_comment($reply), 60) === '' );
    $stub = kri_stub_http(200);
    kri_check('a reply is checked like a review', GravatarCheck::check($reply) === true);
    remove_filter('pre_http_request', $stub, 10);
    $replyAvatar = (string) get_avatar(get_comment($reply), 60);
    kri_check('a reply\'s copy is served from this site', strpos($replyAvatar, Gravatar::base('url')) !== false && stripos($replyAvatar, 'gravatar.com') === false, $replyAvatar);
    wp_delete_comment($reply, true);

    if (function_exists('as_has_scheduled_action')) {
        GravatarCheck::onStatusChange('approved', 'unapproved', get_comment($bare));
        $queued = as_has_scheduled_action(GravatarCheck::HOOK_CHECK, ['comment_id' => $bare], GravatarCheck::GROUP);
        kri_check('approving a review queues its check', $queued !== false);
        as_unschedule_all_actions(GravatarCheck::HOOK_CHECK, ['comment_id' => $bare], GravatarCheck::GROUP);

        GravatarCheck::onCommentPost($bare, 0);
        kri_check('a held review queues nothing', as_has_scheduled_action(GravatarCheck::HOOK_CHECK, ['comment_id' => $bare], GravatarCheck::GROUP) === false);
    } else {
        echo "  skip queue: Action Scheduler is not loaded\n";
    }

    // --- list cap -------------------------------------------------------------
    echo "list cap\n";
    $capRef = new ReflectionClass(ListCap::class);
    $capRef->setStaticPropertyValue('cap', 2);
    $capRef->setStaticPropertyValue('listing', false);
    $top   = get_comment($id);
    $reply = clone $top;
    $reply->comment_parent = (string) $id;

    kri_check('nothing is marked outside the review list', ListCap::markOverflow(['review'], '', $id, $top) === ['review']);
    ListCap::startList([]);
    $marks = [];
    foreach ([$top, $top, $reply, $top, $top] as $c) {
        $marks[] = in_array(ListCap::CLASS_OVERFLOW, ListCap::markOverflow(['review'], '', $id, $c), true);
    }
    kri_check('top-level reviews past the cap are marked, replies never', $marks === [false, false, false, true, true], wp_json_encode($marks));
    $capRef->setStaticPropertyValue('lines', 8);
    kri_check('the hide and clamp rules only apply with scripting', strpos(ListCap::css(), '@media (scripting: enabled)') === 0, ListCap::css());
    kri_check('the clamp is 8 lines and lifts on an expanded review', strpos(ListCap::css(), '-webkit-line-clamp:8') !== false && strpos(ListCap::css(), ':not(.' . ListCap::CLASS_EXPANDED . ')') !== false, ListCap::css());
    $capRef->setStaticPropertyValue('cap', 0);
    $capRef->setStaticPropertyValue('lines', 0);
    kri_check('neither on, no rule', ListCap::css() === '');
    $capRef->setStaticPropertyValue('listing', false);

    // maybeWire() decides from the product's review count; pretend it is long, then short.
    $GLOBALS['wp_query'] = new WP_Query(['p' => $fixture['product_id'], 'post_type' => 'product']);
    $GLOBALS['wp_query']->get_queried_object();
    $count = 0;
    $countFilter = static function () use (&$count) {
        return $count;
    };
    add_filter('woocommerce_product_get_review_count', $countFilter);

    $count = 8 + ListCap::MIN_HIDDEN - 1;
    ListCap::maybeWire();
    kri_check('no cap when fewer than MIN_HIDDEN would hide (default cap 8)', has_filter('comment_class', [ListCap::class, 'markOverflow']) === false);
    kri_check('the clamp still wires a short list', wp_script_is(ListCap::HANDLE, 'enqueued') && strpos((string) wp_scripts()->get_data(ListCap::HANDLE, 'data'), 'readAll') !== false);
    wp_dequeue_script(ListCap::HANDLE);
    wp_dequeue_style(ListCap::HANDLE);

    $count = 40;
    ListCap::maybeWire();
    kri_check('a long list wires the cap', has_filter('comment_class', [ListCap::class, 'markOverflow']) === 10 && has_filter('woocommerce_product_review_list_args', [ListCap::class, 'startList']) === 10);
    kri_check('its script is queued, deferred', wp_script_is(ListCap::HANDLE, 'enqueued') && wp_scripts()->get_data(ListCap::HANDLE, 'strategy') === 'defer');
    kri_check('its hide rule is inline, no file', wp_style_is(ListCap::HANDLE, 'enqueued') && wp_styles()->registered[ListCap::HANDLE]->src === false);
    kri_check('the button labels travel with the script', strpos((string) wp_scripts()->get_data(ListCap::HANDLE, 'data'), '%d') !== false);

    remove_filter('woocommerce_product_get_review_count', $countFilter);
    remove_filter('comment_class', [ListCap::class, 'markOverflow'], 10);
    remove_filter('woocommerce_product_review_list_args', [ListCap::class, 'startList']);
    wp_dequeue_script(ListCap::HANDLE);
    wp_dequeue_style(ListCap::HANDLE);

    $capOff = static fn() => 0;
    add_filter('kaupang/review-images/review_list_cap', $capOff);
    add_filter('woocommerce_product_get_review_count', $countFilter);
    ListCap::maybeWire();
    kri_check('cap 0 turns the cap off', has_filter('comment_class', [ListCap::class, 'markOverflow']) === false);
    wp_dequeue_script(ListCap::HANDLE);
    wp_dequeue_style(ListCap::HANDLE);
    add_filter('kaupang/review-images/review_clamp_lines', $capOff);
    ListCap::maybeWire();
    kri_check('cap 0 and clamp 0 load nothing', !wp_script_is(ListCap::HANDLE, 'enqueued'));
    remove_filter('kaupang/review-images/review_clamp_lines', $capOff);
    remove_filter('woocommerce_product_get_review_count', $countFilter);
    remove_filter('kaupang/review-images/review_list_cap', $capOff);

    // --- review form ----------------------------------------------------------
    // Rendered through core's comment_form(), so the summary, the moved title and the submit
    // button's formenctype are checked as a visitor gets them.
    $GLOBALS['wp_query'] = new WP_Query(['p' => $fixture['product_id'], 'post_type' => 'product']);
    $GLOBALS['post']     = get_post($fixture['product_id']);
    if (comments_open()) {
        ob_start();
        comment_form(apply_filters('woocommerce_product_review_comment_form_args', [
            'title_reply'   => 'KRI title',
            'comment_field' => '<p><textarea name="comment"></textarea></p>',
        ]));
        $form = (string) ob_get_clean();
        kri_check('the form is a <details> under its own title', (bool) preg_match('#^\s*<details class="kaupang-review-form"><summary><h3 [^>]*>KRI title</h3></summary>.*</details>\s*$#s', $form), $form);
        kri_check('both upload fields follow the review text', (bool) preg_match('#</textarea>.*wcri_review_image_upload.*wcri_avatar_upload#s', $form));
        kri_check('the submit button sends files', (bool) preg_match('#<input formenctype="multipart/form-data" name="submit"#', $form));

        ob_start();
        comment_form(['title_reply' => 'Blog']);
        kri_check('another comment form is left alone', strpos((string) ob_get_clean(), 'kaupang-review-form') === false);
    } else {
        echo "  skip review form: reviews closed on product {$fixture['product_id']}\n";
    }

    // --- credit and consent ------------------------------------------------------
    $kriId   = (int) $fixture['comment_id'];
    $kriPost = $_POST;
    foreach (['ola.n', '@ola.n', 'https://www.instagram.com/ola.n/?hl=nb', ' @ola.n '] as $typed) {
        delete_comment_meta($kriId, Kept::INSTAGRAM);
        $_POST = ['kaupang_review_instagram' => $typed];
        Credit::save($kriId);
        kri_check("«{$typed}» is stored as ola.n", get_comment_meta($kriId, Kept::INSTAGRAM, true) === 'ola.n');
    }
    delete_comment_meta($kriId, Kept::INSTAGRAM);
    $_POST = ['kaupang_review_instagram' => 'ola@example.com'];
    Credit::save($kriId);
    kri_check('an email address is not stored as a username', get_comment_meta($kriId, Kept::INSTAGRAM, true) === '');
    kri_check('no consent unless the box is ticked', get_comment_meta($kriId, Kept::CONSENT, true) === '');

    $_POST = ['kaupang_review_image_consent' => '1', 'kaupang_review_instagram' => 'ola.n'];
    Credit::save($kriId);
    $kriConsent = get_comment_meta($kriId, Kept::CONSENT, true);
    $kriCell    = static function () use ($kriId): string {
        ob_start();
        ReviewScreen::cell(get_comment($kriId));

        return (string) ob_get_clean();
    };
    kri_check('a consent keeps its time and its text', is_array($kriConsent) && $kriConsent['text'] === Form::consentText() && $kriConsent['time'] > time() - 60);
    kri_check('the admin shows both', (bool) preg_match('#✓.*instagram\.com/ola\.n/#s', $kriCell()), $kriCell());
    Kept::Instagram->forget($kriId);
    kri_check('taking the credit away takes username and consent, not the photo', !Credit::consent($kriId) && Credit::profile($kriId) === '' && Kept::Photo->has($kriId));

    $kriImage = get_comment_meta($kriId, '_review_image_id', true);
    delete_comment_meta($kriId, '_review_image_id');
    Credit::save($kriId);
    kri_check('no photo, no consent', get_comment_meta($kriId, Kept::CONSENT, true) === '');
    update_comment_meta($kriId, '_review_image_id', $kriImage);
    $_POST = $kriPost;

    // --- uploads ---------------------------------------------------------------
    // A review waiting for approval keeps its picture; spam stores none. The file is too large on
    // purpose: is_uploaded_file() refuses a CLI file, so reaching the size check is the proof.
    $_FILES['kri'] = ['name' => 'a.jpg', 'type' => 'image/jpeg', 'tmp_name' => '', 'error' => UPLOAD_ERR_OK, 'size' => 2];
    $kriSaid = [];
    $kriHear = static function ($message, $level, $context) use (&$kriSaid) {
        if (($context['source'] ?? '') === 'kaupang-review-images') {
            $kriSaid[] = $context['context']['reason'] ?? '';
        }

        return $message;
    };
    add_filter('woocommerce_logger_log_message', $kriHear, 10, 3);
    Media::fromReview('kri', $fixture['comment_id'], 'spam', 1);
    $kriSpam = $kriSaid;
    Media::fromReview('kri', $fixture['comment_id'], 0, 1);
    remove_filter('woocommerce_logger_log_message', $kriHear, 10);
    unset($_FILES['kri']);
    kri_check('a spam review stores no picture', $kriSpam === []);
    kri_check('a review waiting for approval does, and the log says why not', array_unique($kriSaid) === ['too_large'], wp_json_encode($kriSaid));

    // --- what a review keeps, taken away ----------------------------------------
    echo "kept\n";
    require_once ABSPATH . 'wp-admin/includes/template.php';
    // Two reviews by one person, each with everything; they share the Gravatar copy.
    $kriMake = static function (int $photo, int $portrait) use ($fixture): int {
        $made = (int) wp_insert_comment([
            'comment_post_ID'      => $fixture['product_id'],
            'comment_author'       => 'Kaupang Fixture (kept)',
            'comment_author_email' => 'kept@kaupang-review-images.invalid',
            'comment_type'         => 'review',
            'comment_approved'     => 1,
            'comment_content'      => 'Fixture with everything a review can keep.',
        ]);
        foreach ([KRI_FIXTURE_META => 1, '_review_image_id' => $photo, '_review_author_avatar_id' => $portrait, Kept::INSTAGRAM => 'ola.n', Kept::CONSENT => ['time' => 1700000000, 'text' => 'Ja']] as $key => $value) {
            update_comment_meta($made, $key, $value);
        }

        return $made;
    };
    $kriPhoto = kri_fixture_attachment('kri-kept-photo.png', 300, [10, 20, 30]);
    $kriFace  = kri_fixture_attachment('kri-kept-face.png', 300, [30, 20, 10]);
    $kriFace2 = kri_fixture_attachment('kri-kept-face-2.png', 300, [30, 20, 60]);
    $kriOne   = $kriMake($kriPhoto, $kriFace);
    $kriTwo   = $kriMake($kriPhoto, $kriFace2);
    $stub     = kri_stub_http(200);
    GravatarCheck::check($kriOne);
    $kriCopies = Gravatar::copies(Kept::Gravatar->value($kriOne), 'dir') ?? [];
    $kriThere  = static fn (int $review): array => array_values(array_map(static fn (Kept $kept): string => $kept->value, array_filter(Kept::cases(), static fn (Kept $kept): bool => $kept->has($review))));
    kri_check('both reviews keep all four', $kriThere($kriOne) === ['portrait', 'photo', 'instagram', 'gravatar'] && $kriThere($kriTwo) === $kriThere($kriOne), wp_json_encode($kriThere($kriTwo)));

    $kriExport = Personal::export('kept@kaupang-review-images.invalid');
    kri_check('the export has every one of them, for each review', $kriExport['done'] && count($kriExport['data']) === 2 && str_contains(wp_json_encode($kriExport['data'][0], JSON_UNESCAPED_SLASHES), 'instagram.com/ola.n'), wp_json_encode($kriExport));
    kri_check('with the name and the text WordPress itself exports', str_contains(wp_json_encode($kriExport['data'][0]), 'Fixture with everything'));
    kri_check('and nothing for a stranger', Personal::export('stranger@kaupang-review-images.invalid') === ['data' => [], 'done' => true]);

    ob_start();
    ReviewScreen::photo(get_comment($kriOne));
    ReviewScreen::portrait(get_comment($kriOne));
    $kriBoxes = (string) ob_get_clean();
    kri_check('the review\'s screen offers to remove each on its own', preg_match_all('#what=(portrait|photo|instagram|gravatar)&#', html_entity_decode($kriBoxes), $kriWhat) === 4 && count(array_unique($kriWhat[1])) === 4, $kriBoxes);
    kri_check('nothing is offered for a review without', (static function () use ($bare): bool {
        Gravatar::remove($bare);
        ob_start();
        ReviewScreen::photo(get_comment($bare));
        ReviewScreen::portrait(get_comment($bare));

        return !str_contains((string) ob_get_clean(), 'what=');
    })());

    // The link itself: without its own nonce nothing goes, for another person nothing goes, with it one thing does.
    $kriClick = static function (int $user, string $what, string $nonce) use ($kriOne): string {
        wp_set_current_user($user);
        $_GET = $_REQUEST = ['c' => $kriOne, 'what' => $what, '_wpnonce' => $nonce === 'own' ? wp_create_nonce(ReviewScreen::REMOVE . "-{$what}-{$kriOne}") : $nonce];
        $stop = static fn () => static function ($message, $title = '', $args = []): void {
            throw new RuntimeException('refused');
        };
        $gone = static fn () => throw new RuntimeException('redirected');
        add_filter('wp_die_handler', $stop);
        add_filter('wp_redirect', $gone);
        try {
            ReviewScreen::remove();
        } catch (RuntimeException $e) {
            return $e->getMessage();
        } finally {
            remove_filter('wp_die_handler', $stop);
            remove_filter('wp_redirect', $gone);
            $_GET = $_REQUEST = [];
            wp_set_current_user(0);
        }

        return '';
    };
    $kriAdminId = (int) (get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0] ?? 0);
    kri_check('a link without its nonce removes nothing', $kriClick($kriAdminId, 'portrait', 'x') === 'refused' && Kept::Portrait->has($kriOne));
    kri_check('nor does one from somebody who may not edit the review', $kriClick(0, 'portrait', 'own') === 'refused' && Kept::Portrait->has($kriOne));
    kri_check('nor an unknown thing', $kriClick($kriAdminId, 'rating', 'own') === 'refused');
    kri_check('the shop\'s click removes that one thing', $kriClick($kriAdminId, 'photo', 'own') === 'redirected' && !Kept::Photo->has($kriOne) && Kept::Portrait->has($kriOne));
    kri_check('a photo another review has too keeps its file', get_post($kriPhoto) !== null && $kriThere($kriOne) === ['portrait', 'instagram', 'gravatar'], wp_json_encode($kriThere($kriOne)));
    kri_check('the consent went with the photo, the username stayed', Credit::consent($kriOne) === null && Credit::profile($kriOne) !== '');
    Kept::Portrait->forget($kriOne);
    kri_check('a portrait of its own is deleted with its file', get_post($kriFace) === null && !Kept::Portrait->has($kriOne));

    Kept::Gravatar->forget($kriOne);
    kri_check('the Gravatar copy goes for both reviews, and from the disk', !Kept::Gravatar->has($kriTwo) && $kriCopies && array_filter($kriCopies, 'is_file') === []);
    $GLOBALS['kri_http_calls'] = 0;
    kri_check('and is not fetched again', GravatarCheck::check($kriTwo) === false && $GLOBALS['kri_http_calls'] === 0 && !Kept::Gravatar->has($kriTwo));
    $kriLater = $kriMake(0, 0);
    kri_check('nor for a later review by the same address', GravatarCheck::check($kriLater) === false && $GLOBALS['kri_http_calls'] === 0 && Picture::of(get_comment($kriLater)) === null);
    remove_filter('pre_http_request', $stub, 10);

    kri_check('a review another plugin keeps as it is keeps these too', Personal::erase('kept', get_comment($kriTwo)) === 'kept' && Kept::Photo->has($kriTwo));
    // WordPress' own eraser, from the address to the last row.
    foreach (apply_filters('wp_privacy_personal_data_erasers', []) as $kriEraser) {
        if (str_contains($kriEraser['eraser_friendly_name'], 'eview') || str_contains($kriEraser['eraser_friendly_name'], 'omment')) {
            ($kriEraser['callback'])('kept@kaupang-review-images.invalid', 1);
        }
    }
    clean_comment_cache([$kriTwo, $kriLater]);
    kri_check('WordPress\' erasure reaches a product review: name and address are gone', get_comment($kriTwo)->comment_author_email === '' && !str_contains(get_comment($kriTwo)->comment_author, 'Kaupang'));
    kri_check('WordPress\' erasure takes everything, files included', $kriThere($kriTwo) === [] && $kriThere($kriLater) === [] && get_post($kriPhoto) === null && get_post($kriFace2) === null);

    kri_check('a picture of the product itself keeps its file', (static function () use ($fixture): bool {
        $thumb = (int) get_post_thumbnail_id($fixture['product_id']);

        return $thumb === 0 || Pictures::usedElsewhere($thumb);
    })());

    // uninstall.php runs without the plugin's classes, so it names the keys itself.
    $kriUninstall = (string) file_get_contents(KAUPANG_REVIEW_IMAGES_DIR . 'uninstall.php');
    kri_check('uninstalling removes every key the Gravatar copy has', array_filter(Kept::Gravatar->keys(), static fn (string $key): bool => !str_contains($kriUninstall, "'{$key}'")) === []);
} finally {
    $kriLeft = array_filter(array_map(
        static fn($c) => (string) get_comment_meta((int) $c->comment_ID, Gravatar::META_FILE, true),
        get_comments(['meta_key' => KRI_FIXTURE_META, 'status' => 'all', 'type' => 'review'])
    ));
    kri_fixture_delete();
    echo "fixture removed\n";
    $kriOrphans = array_filter(array_merge(...array_map('kri_gravatar_paths', array_values(array_unique($kriLeft)) ?: [])), 'is_file');
    kri_check('deleting the fixture reviews deletes their copies', $kriOrphans === [], implode(', ', $kriOrphans));
}

// Storefront load budget (conventions.md §5B).
if (class_exists('WP_CLI') && is_array(WP_CLI::get_runner()->find_command_to_run(['kaupang-assets', 'audit']))) {
    $audit = WP_CLI::runcommand('kaupang-assets audit --plugins=kaupang-review-images --budget', ['return' => 'all', 'exit_error' => false]);
    echo $audit->stdout . "\n";
    kri_check('kaupang-assets audit --plugins=kaupang-review-images --budget exits 0', $audit->return_code === 0 && $audit->stdout !== '', trim($audit->stderr));
} else {
    echo "  skip storefront budget: `wp kaupang-assets audit` is not available here\n";
}

printf("\n%d checks, %d failed\n", $GLOBALS['kri_checks'], count($GLOBALS['kri_failures']));

if ($GLOBALS['kri_failures']) {
    foreach ($GLOBALS['kri_failures'] as $name) {
        echo "  - $name\n";
    }
    exit(1);
}

exit(0);
