<?php
/**
 * Whom to credit for a review's photo, and whether the shop may use it.
 *
 * Shown to the shop only (Products → Reviews and the review's edit screen).
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Reviews;

defined('ABSPATH') || exit;

final class Credit
{
    public const string META_KEY_INSTAGRAM = '_review_instagram';

    /** ['time' => unix time, 'text' => what the customer said yes to]. */
    public const string META_KEY_CONSENT = '_review_image_consent';

    /**
     * comment_post, after Images::saveUpload(): a consent without a stored photo is not kept.
     *
     * @param int $commentId
     */
    public static function save($commentId): void
    {
        $commentId = (int) $commentId;
        if (get_post_type((int) (get_comment($commentId)->comment_post_ID ?? 0)) !== 'product') {
            return;
        }

        // No nonce, for the reason in Media::fromReview().
        $instagram = sanitize_text_field(wp_unslash($_POST['kaupang_review_instagram'] ?? ''));
        if (preg_match('~^' . Form::INSTAGRAM_PATTERN . '$~', $instagram, $match)) {
            update_comment_meta($commentId, self::META_KEY_INSTAGRAM, $match[1]);
        }

        if (!empty($_POST['kaupang_review_image_consent']) && Images::getImageIds($commentId)) {
            update_comment_meta($commentId, self::META_KEY_CONSENT, ['time' => time(), 'text' => Form::consentText()]);
        }
    }

    /**
     * wp_anonymize_comment: a customer's erasure request takes the name and the consent too.
     *
     * @param bool|string $anonymize
     * @param \WP_Comment $comment
     * @return bool|string
     */
    public static function erase($anonymize, $comment)
    {
        delete_comment_meta((int) $comment->comment_ID, self::META_KEY_INSTAGRAM);
        delete_comment_meta((int) $comment->comment_ID, self::META_KEY_CONSENT);

        return $anonymize;
    }

    /** For the admin: may the photo be used, since when, and whom to credit. */
    public static function adminHtml(int $commentId): string
    {
        $html = '';
        if (Images::getImageIds($commentId)) {
            $consent = get_comment_meta($commentId, self::META_KEY_CONSENT, true);
            $html   .= is_array($consent)
                ? sprintf(
                    '<div title="%s">✓ %s</div>',
                    esc_attr($consent['text']),
                    /* translators: %s: date */
                    esc_html(sprintf(__('May be used (%s)', 'kaupang-review-images'), wp_date((string) get_option('date_format'), (int) $consent['time'])))
                )
                : '<div>' . esc_html__('No consent to use', 'kaupang-review-images') . '</div>';
        }

        $instagram = (string) get_comment_meta($commentId, self::META_KEY_INSTAGRAM, true);
        if ($instagram !== '') {
            $html .= sprintf(
                '<div><a href="%s" target="_blank" rel="noopener">@%s</a></div>',
                esc_url('https://www.instagram.com/' . $instagram . '/'),
                esc_html($instagram)
            );
        }

        return $html;
    }
}
