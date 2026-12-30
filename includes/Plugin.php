<?php
/**
 * Boot wiring.
 *
 * One file registers every module, suite convention (conventions.md §5A): hooks are
 * registered here with class-string callables, so a module's class loads only when its
 * hook fires. A guest page that shows no review and no Curated Review block loads this
 * file and the main file, nothing else (README "Load map").
 *
 * The enable_* filters are asked once, late in after_setup_theme: a theme, a plugin or an
 * mu-plugin can switch a part off.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages;

use Kaupang\ReviewImages\Admin\ReviewScreen;
use Kaupang\ReviewImages\Avatars\GravatarCheck;
use Kaupang\ReviewImages\Avatars\Picture;
use Kaupang\ReviewImages\Block\CuratedReview;
use Kaupang\ReviewImages\Reviews\Credit;
use Kaupang\ReviewImages\Reviews\Form;
use Kaupang\ReviewImages\Reviews\ListCap;
use Kaupang\ReviewImages\Reviews\Personal;
use Kaupang\ReviewImages\Reviews\Pictures;

defined('ABSPATH') || exit;

final class Plugin
{
    // Here, not on CuratedReview: reading CuratedReview::BLOCK_NAME would load the class on every request.
    public const string BLOCK_NAME = 'kaupang-review-images/curated-review';

    public static function boot(): void
    {
        // Late in after_setup_theme, so that a theme's functions.php has a say in the switches below.
        add_action('after_setup_theme', [self::class, 'wire'], 20);
    }

    public static function wire(): void
    {
        load_plugin_textdomain('kaupang-review-images', false, dirname(plugin_basename(KAUPANG_REVIEW_IMAGES_FILE)) . '/languages');
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', static function (): void {
                echo '<div class="notice notice-error"><p>' . esc_html__('Kaupang Review Images requires WooCommerce to be installed and active.', 'kaupang-review-images') . '</p></div>';
            });

            return;
        }

        $gravatars = (bool) apply_filters('kaupang/review-images/enable_conditional_gravatars', true);
        if ($gravatars) {
            self::wireGravatarCheck();
        }
        if ($gravatars || apply_filters('kaupang/review-images/enable_avatar_display', true)) {
            add_filter('pre_get_avatar', [Picture::class, 'html'], 10, 3);
        }
        if (apply_filters('kaupang/review-images/enable_review_images', true)) {
            self::wireReviews();
        }

        // Whatever is switched off, what was kept before can be asked for, and removed.
        add_filter('wp_anonymize_comment', [Personal::class, 'erase'], PHP_INT_MAX, 2);
        add_filter('wp_privacy_personal_data_exporters', [Personal::class, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [Personal::class, 'erasers']);
        // is_admin() includes admin-ajax, where a comment reply draws the list's row again.
        if (is_admin()) {
            add_filter('woocommerce_product_reviews_table_columns', [ReviewScreen::class, 'column']);
            add_action('woocommerce_product_reviews_table_column_review_image', [ReviewScreen::class, 'cell']);
            add_action('add_meta_boxes_comment', [ReviewScreen::class, 'boxes']);
            add_action('admin_post_kaupang_review_images_remove', [ReviewScreen::class, 'remove']); // =ReviewScreen::REMOVE
        }

        add_filter('block_type_metadata', [self::class, 'blockMetadata']);
        add_action('init', [self::class, 'registerBlock']);
    }

    /**
     * Gravatar lookups happen here, never on a page view (README "Gravatars").
     *
     * Approve, submit and edit are cross-context events (admin, REST, wp-comments-post.php):
     * registered everywhere, lazy handlers. The job hooks fire in cron, async requests and CLI.
     */
    private static function wireGravatarCheck(): void
    {
        add_action('comment_post', [GravatarCheck::class, 'onCommentPost'], 10, 2);
        add_action('transition_comment_status', [GravatarCheck::class, 'onStatusChange'], 10, 3);
        add_action('edit_comment', [GravatarCheck::class, 'onEdit']);
        add_action('delete_comment', [GravatarCheck::class, 'onDelete']);
        // Literals, not GravatarCheck::HOOK_*: reading a class constant loads the class on every request.
        add_action('kaupang_review_images_check_gravatar', [GravatarCheck::class, 'check']);
        add_action('kaupang_review_images_refresh_gravatars', [GravatarCheck::class, 'refresh']);
        add_action('action_scheduler_ensure_recurring_actions', [GravatarCheck::class, 'ensureSchedule']);

        if (defined('WP_CLI') && WP_CLI) {
            // A closure, not [GravatarCheck::class, 'cli']: WP-CLI reflects a method callable at
            // registration, which would load the class on every CLI run.
            \WP_CLI::add_command(
                'kaupang-review-images gravatars',
                /**
                 * Download reviewers' Gravatars now instead of waiting for the daily job.
                 *
                 * Pages serve local copies and never contact gravatar.com. Run this after
                 * deploying, or with --all to refresh every copy.
                 *
                 * [--all]
                 * : Check every approved review, not only those never checked or checked over 30 days ago.
                 *
                 * @when after_wp_load
                 */
                static function (array $args, array $assoc): void {
                    GravatarCheck::cli($args, $assoc);
                }
            );
        }
    }

    private static function wireReviews(): void
    {
        // A product page with reviews open, decided once the main query is known.
        add_action('wp_enqueue_scripts', static function (): void {
            if (is_product() && comments_open()) {
                Form::enqueueStyle();
                ListCap::maybeWire();
            }
        });

        // Fires only where WooCommerce renders its review form.
        add_filter('woocommerce_product_review_comment_form_args', [Form::class, 'args'], 20);
        // A review is posted through wp-comments-post.php, not wp-admin.
        add_action('comment_post', [Pictures::class, 'save'], 10, 2);
        add_action('comment_post', [Credit::class, 'save'], 20); // after the photo
        add_action('woocommerce_review_before', [Pictures::class, 'show']);
    }

    /**
     * Outside wp-admin the block needs no editor script and no translated title.
     *
     * Registering `editorScript: file:` reads build/index.asset.php, and translating the
     * title loads the text-domain catalogue, on every request. Only the editor (always a
     * wp-admin screen) uses either, so the front end and REST register the block without
     * them; its render callback still translates its own strings when it runs.
     *
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    public static function blockMetadata($metadata)
    {
        if (is_array($metadata) && ($metadata['name'] ?? '') === self::BLOCK_NAME && !is_admin()) {
            unset($metadata['editorScript'], $metadata['textdomain']);
        }

        return $metadata;
    }

    public static function registerBlock(): void
    {
        /**
         * Kill switch for the whole block.
         *
         * __return_false removes it from the inserter entirely.
         *
         * @param bool $enabled
         */
        if (!apply_filters('kaupang/review-images/enable_block', true)) {
            return;
        }

        // Core enqueues `style` and the `viewScriptModule` only where the block renders.
        $type = register_block_type(
            KAUPANG_REVIEW_IMAGES_DIR . 'block',
            ['render_callback' => [CuratedReview::class, 'render']]
        );

        /**
         * Drop the block's own stylesheet.
         *
         * The sheet ships structure only -- reading order, a round avatar, a
         * photo that stays inside its column, stars that are not broken -- and
         * no chrome, at zero specificity. A theme that would rather own even
         * that returns false here and styles .is-style-quote /
         * .is-style-stacked / .is-style-compact itself. The variations stay
         * registered either way, so the editor still offers them.
         *
         * @param bool $enqueue
         */
        if ($type && !apply_filters('kaupang/review-images/enqueue_block_styles', true)) {
            $type->style_handles = [];
        }

        // Editor strings ship in the plugin's own .mo files.
        if ($type && !empty($type->editor_script_handles)) {
            foreach ($type->editor_script_handles as $handle) {
                wp_set_script_translations(
                    $handle,
                    'kaupang-review-images',
                    KAUPANG_REVIEW_IMAGES_DIR . 'languages'
                );
            }
        }
    }
}
