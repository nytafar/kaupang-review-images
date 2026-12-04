<?php
/**
 * The product review form: closed behind its own title, with the two upload fields.
 *
 * Markup only, and native: <details>, <label>, <input type="file">. The form works
 * without script and without this plugin's stylesheet; a theme styles the native
 * elements (README "The review form").
 *
 * Everything hangs on WooCommerce's own review-form filter, so a blog's comment form
 * is never touched.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Reviews;

use Kaupang\ReviewImages\Avatars\Upload;
use Kaupang\ReviewImages\Support\Media;

defined('ABSPATH') || exit;

final class Form
{
    public const MODULE = '@kaupang/review-images/form';

    private static string $title = '';

    public static function enqueueStyle(): void
    {
        if (apply_filters('kaupang/review-images/enqueue_styles', true)) {
            wp_enqueue_style(
                'kaupang-review-images',
                KAUPANG_REVIEW_IMAGES_URL . 'assets/css/kaupang-review-images.css',
                [],
                Media::assetVersion('assets/css/kaupang-review-images.css')
            );
        }
    }

    /**
     * woocommerce_product_review_comment_form_args: runs right before the review form renders.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public static function args($args)
    {
        $args['comment_field'] = ($args['comment_field'] ?? '') . self::fields();

        // The form needs multipart for the files, and comment_form() has no argument for it.
        $args['submit_button'] = preg_replace(
            '/<(input|button)\b/',
            '<$1 formenctype="multipart/form-data"',
            $args['submit_button'] ?? '<input name="%1$s" type="submit" id="%2$s" class="%3$s" value="%4$s" />',
            1
        );

        // The title moves to the <summary>. What is left of its old wrapper holds only
        // core's cancel-reply link, which a product review never shows.
        self::$title                = (string) ($args['title_reply'] ?? '');
        $args['title_reply']        = '';
        $args['title_reply_before'] = '<div hidden>';
        $args['title_reply_after']  = '</div>';

        add_action('comment_form_before', [self::class, 'open']);
        add_action('comment_form_after', [self::class, 'close']);

        wp_enqueue_script_module(
            self::MODULE,
            KAUPANG_REVIEW_IMAGES_URL . 'assets/js/review-form.js',
            [],
            Media::assetVersion('assets/js/review-form.js')
        );

        return $args;
    }

    public static function open(): void
    {
        remove_action('comment_form_before', [self::class, 'open']);
        echo '<details class="kaupang-review-form"><summary><h3 id="reply-title" class="comment-reply-title">'
            . wp_kses_post(self::$title) . '</h3></summary>';
    }

    public static function close(): void
    {
        remove_action('comment_form_after', [self::class, 'close']);
        echo '</details>';
    }

    private static function fields(): string
    {
        $html = self::field(
            'wcri_review_image_upload',
            'comment-form-image-upload',
            (string) apply_filters('kaupang/review-images/upload_field_label', __('Product Image', 'kaupang-review-images'), get_post()),
            Images::MAX_FILE_SIZE_BYTES
        );

        if (apply_filters('kaupang/review-images/enable_avatar_upload', true)) {
            $html .= self::field(
                'wcri_avatar_upload',
                'comment-form-avatar-upload',
                (string) apply_filters('kaupang/review-images/avatar_upload_field_label', __('Your Photo', 'kaupang-review-images'), get_post()),
                Upload::MAX_AVATAR_SIZE_BYTES
            );
        }

        return '<div class="kaupang-review-form__uploads">' . $html . '</div>';
    }

    /** The <template> is what review-form.js shows once a picture is chosen. */
    private static function field(string $name, string $class, string $label, int $maxBytes): string
    {
        return sprintf(
            '<p class="%1$s"><label for="%2$s">%3$s</label>'
            . '<input type="file" id="%2$s" name="%2$s" accept="%4$s" data-max-bytes="%5$d" data-too-large="%6$s">'
            . '<template><img alt=""><button type="button">%7$s</button></template></p>',
            esc_attr($class),
            esc_attr($name),
            esc_html($label),
            esc_attr(implode(',', Media::ALLOWED_MIME_TYPES)),
            $maxBytes,
            /* translators: %s: file size, e.g. "2 MB" */
            esc_attr(sprintf(__('The image is larger than %s. Choose a smaller one.', 'kaupang-review-images'), size_format($maxBytes))),
            esc_html__('Remove', 'kaupang-review-images')
        );
    }
}
