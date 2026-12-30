<?php
/**
 * Whom to credit for a review's photo, and whether the shop may use it. Shown to the shop only (Admin\ReviewScreen).
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Reviews;

defined('ABSPATH') || exit;

final class Credit
{
    /**
     * comment_post, after Pictures::save(): a consent without a stored photo is not kept.
     *
     * @param int|string $commentId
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
            update_comment_meta($commentId, Kept::INSTAGRAM, $match[1]);
        }

        if (!empty($_POST['kaupang_review_image_consent']) && Kept::Photo->has($commentId)) {
            update_comment_meta($commentId, Kept::CONSENT, ['time' => time(), 'text' => Form::consentText()]);
        }
    }

    /** @return array{time: int, text: string}|null */
    public static function consent(int $commentId): ?array
    {
        $consent = get_comment_meta($commentId, Kept::CONSENT, true);

        return is_array($consent) ? ['time' => (int) ($consent['time'] ?? 0), 'text' => (string) ($consent['text'] ?? '')] : null;
    }

    /** The profile's address, or '' without a username. */
    public static function profile(int $commentId): string
    {
        $name = Kept::Instagram->value($commentId);

        return $name === '' ? '' : 'https://www.instagram.com/' . $name . '/';
    }
}
