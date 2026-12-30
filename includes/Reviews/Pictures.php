<?php
/**
 * The two pictures a customer can send with a review: a photo of the product, and one of themself.
 *
 * Both are ordinary attachments; the review holds their ids.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Reviews;

use Kaupang\ReviewImages\Support\Media;

defined('ABSPATH') || exit;

final class Pictures
{
    /**
     * What a review can be sent with here: the form's field, and the largest file.
     *
     * @return array<string, array{kept: Kept, field: string, bytes: int}>
     */
    public static function kinds(): array
    {
        return array_filter([
            'photo'    => ['kept' => Kept::Photo, 'field' => 'wcri_review_image_upload', 'bytes' => 2 * MB_IN_BYTES],
            'portrait' => apply_filters('kaupang/review-images/enable_avatar_upload', true) ? ['kept' => Kept::Portrait, 'field' => 'wcri_avatar_upload', 'bytes' => MB_IN_BYTES] : null,
        ]);
    }

    /**
     * comment_post: keep the pictures sent with a review, also one that waits for approval, as every new customer's first does.
     * Media::fromReview() says why there is no nonce.
     *
     * @param int|string $commentId
     * @param int|string $approved 1, 0 (waiting), 'spam' or 'trash'.
     */
    public static function save($commentId, $approved): void
    {
        $commentId = (int) $commentId;
        foreach (self::kinds() as ['kept' => $kept, 'field' => $field, 'bytes' => $bytes]) {
            $id = Media::fromReview($field, $commentId, $approved, $bytes);
            if (!$id) {
                continue;
            }
            update_comment_meta($commentId, $kept->keys()[0], $id);
            if ($kept === Kept::Portrait) {
                /* translators: %s: review author name. */
                update_post_meta($id, '_wp_attachment_image_alt', sprintf(__('Avatar for %s', 'kaupang-review-images'), get_comment_author($commentId)));
            }
        }
    }

    /** woocommerce_review_before: the product photo, above the review. */
    public static function show(\WP_Comment $comment): void
    {
        // Lazy always: reviews sit below the fold, and a review past the list cap is hidden, so its photo should not
        // download until the list is opened.
        echo self::photo((int) $comment->comment_ID, 'medium', ['style' => 'height:auto;width:100%;', 'loading' => 'lazy']);
    }

    /** The product photo as an <img>, or ''. */
    public static function photo(int $commentId, string|array $size, array $attributes = []): string
    {
        $id = (int) Kept::Photo->value($commentId);

        return $id ? wp_get_attachment_image($id, $size, false, $attributes) : '';
    }

    /** Whether a picture is another review's too, or one of the shop's product pictures: then its file stays. */
    public static function usedElsewhere(int $attachmentId): bool
    {
        return get_comments([
            'post_type'  => 'product', // without it WooCommerce leaves every review out
            'status'     => 'any',
            'count'      => true,
            'meta_query' => ['relation' => 'OR', ['key' => Kept::Photo->keys()[0], 'value' => $attachmentId], ['key' => Kept::Portrait->keys()[0], 'value' => $attachmentId]],
        ]) > 0 || get_posts([
            'post_type'   => ['product', 'product_variation'],
            'post_status' => 'any',
            'fields'      => 'ids',
            'numberposts' => 1,
            'meta_query'  => [
                'relation' => 'OR',
                ['key' => '_thumbnail_id', 'value' => $attachmentId],
                ['key' => '_product_image_gallery', 'value' => "(^|,){$attachmentId}(,|$)", 'compare' => 'REGEXP'],
            ],
        ]) !== [];
    }
}
