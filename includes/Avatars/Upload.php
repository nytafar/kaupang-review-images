<?php
/**
 * Avatar upload and storage.
 *
 * An alternative to Gravatar that takes precedence in display.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Avatars;

use Kaupang\ReviewImages\Support\Media;

defined('ABSPATH') || exit;

final class Upload
{
    public const string META_KEY_AVATAR_ID = '_review_author_avatar_id';

    public const int MAX_AVATAR_SIZE_BYTES = 1 * 1024 * 1024; // 1MB

    /**
     * comment_post: store the profile picture sent with a review.
     *
     * @param int        $commentId
     * @param int|string $approved 1, 0 (waiting), 'spam' or 'trash'.
     */
    public static function saveUpload($commentId, $approved): void
    {
        $avatarId = Media::fromReview('wcri_avatar_upload', (int) $commentId, $approved, self::MAX_AVATAR_SIZE_BYTES);
        if (!$avatarId) {
            return;
        }

        update_comment_meta((int) $commentId, self::META_KEY_AVATAR_ID, $avatarId);
        update_post_meta($avatarId, '_wp_attachment_image_alt', sprintf(
            /* translators: %s: review author name. */
            __('Avatar for %s', 'kaupang-review-images'),
            get_comment_author((int) $commentId)
        ));
    }

    /**
     * @return int|false Avatar attachment ID, or false when there is none.
     */
    public static function getCommentAvatarId(int $commentId)
    {
        $avatarId = get_comment_meta($commentId, self::META_KEY_AVATAR_ID, true);

        return $avatarId ? absint($avatarId) : false;
    }

    /**
     * @param int|\WP_Comment $comment
     */
    public static function hasCustomAvatar($comment): bool
    {
        $commentId = is_object($comment) ? (int) $comment->comment_ID : absint($comment);

        return (bool) self::getCommentAvatarId($commentId);
    }

    /**
     * @param string|array<int, int> $size
     * @return string|false
     */
    public static function getCommentAvatarUrl(int $commentId, $size = 'thumbnail')
    {
        $avatarId = self::getCommentAvatarId($commentId);
        if (!$avatarId) {
            return false;
        }

        return wp_get_attachment_image_url($avatarId, $size) ?: false;
    }

    public static function addAvatarMetaBox(): void
    {
        global $comment;

        if ($comment && get_post_type($comment->comment_post_ID) === 'product') {
            add_meta_box(
                'kaupang_review_avatar_meta_box',
                __('Review Author Avatar', 'kaupang-review-images'),
                [self::class, 'renderAvatarMetaBox'],
                'comment',
                'normal',
                'high'
            );
        }
    }

    public static function renderAvatarMetaBox(\WP_Comment $comment): void
    {
        $avatarId = self::getCommentAvatarId((int) $comment->comment_ID);

        if (!$avatarId) {
            echo '<p>' . esc_html__('No custom avatar was uploaded with this review.', 'kaupang-review-images') . '</p>';

            return;
        }

        $html = wp_get_attachment_image($avatarId, 'thumbnail', false, [
            'style' => 'max-width:150px; height:auto; border-radius: 50%;',
        ]);

        if ($html) {
            echo '<div style="text-align:center;">' . $html . '</div>';
            echo '<p style="text-align:center;"><small>' . esc_html__('This custom avatar takes precedence over Gravatar.', 'kaupang-review-images') . '</small></p>';
        } else {
            echo '<p>' . esc_html__('Avatar data found, but the image could not be displayed. It might have been deleted from the media library.', 'kaupang-review-images') . '</p>';
        }
    }
}
