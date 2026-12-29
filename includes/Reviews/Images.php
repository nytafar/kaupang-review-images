<?php
/**
 * Review image upload, storage and display.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Reviews;

use Kaupang\ReviewImages\Support\Media;

defined('ABSPATH') || exit;

final class Images
{
    public const string META_KEY_IMAGE_ID = '_review_image_id';

    public const int MAX_FILE_SIZE_BYTES = 2 * 1024 * 1024; // 2MB

    public static function woocommerceMissingNotice(): void
    {
        ?>
        <div class="notice notice-error">
            <p><?php esc_html_e('Kaupang Review Images requires WooCommerce to be installed and active.', 'kaupang-review-images'); ?></p>
        </div>
        <?php
    }

    /**
     * comment_post: store the photo sent with a review.
     *
     * Also for a review that waits for approval, which is every new customer's first one.
     * See Media::fromReview() for why there is no nonce.
     *
     * @param int        $commentId
     * @param int|string $approved 1, 0 (waiting), 'spam' or 'trash'.
     */
    public static function saveUpload($commentId, $approved): void
    {
        $imageId = Media::fromReview('wcri_review_image_upload', (int) $commentId, $approved, self::MAX_FILE_SIZE_BYTES);
        if ($imageId) {
            update_comment_meta((int) $commentId, self::META_KEY_IMAGE_ID, $imageId);
        }
    }

    /**
     * Attachment ids of the images on a review.
     *
     * Zero or one element today. An array from day one so that multi-image
     * upload later is a storage change only -- no block change, no theme CSS
     * change. The meta key stays _review_image_id: existing data keeps working.
     *
     * @return array<int, int>
     */
    public static function getImageIds(int $commentId): array
    {
        $imageId = get_comment_meta($commentId, self::META_KEY_IMAGE_ID, true);

        return $imageId ? [absint($imageId)] : [];
    }

    public static function displayReviewImage(\WP_Comment $comment): void
    {
        $imageIds = self::getImageIds((int) $comment->comment_ID);

        foreach ($imageIds as $imageId) {
            // Lazy always: reviews sit below the fold, and a review past the list cap is hidden,
            // so its photo should not download until the list is opened.
            $html = wp_get_attachment_image($imageId, 'medium', false, ['style' => 'height:auto;width:100%;', 'loading' => 'lazy']);
            if ($html) {
                echo $html;
            }
        }
    }

    /**
     * woocommerce_product_reviews_table_columns: Products → Reviews, where WooCommerce lists reviews.
     *
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public static function adminColumn($columns)
    {
        return $columns + ['review_image' => __('Image', 'kaupang-review-images')];
    }

    /** @param \WP_Comment $comment */
    public static function adminColumnContent($comment): void
    {
        foreach (self::getImageIds((int) $comment->comment_ID) as $imageId) {
            printf(
                '<a href="%s" target="_blank">%s</a>',
                esc_url((string) wp_get_attachment_url($imageId)),
                wp_get_attachment_image($imageId, [80, 80], true, ['style' => 'max-width:80px;height:auto'])
            );
        }

        echo Credit::adminHtml((int) $comment->comment_ID);
    }

    public static function addReviewImageMetaBox(): void
    {
        global $comment;

        if ($comment && get_post_type($comment->comment_post_ID) === 'product') {
            add_meta_box(
                'kaupang_review_image_meta_box',
                __('Review Image', 'kaupang-review-images'),
                [self::class, 'renderReviewImageMetaBox'],
                'comment',
                'normal',
                'high'
            );
        }
    }

    public static function renderReviewImageMetaBox(\WP_Comment $comment): void
    {
        $imageIds = self::getImageIds((int) $comment->comment_ID);

        if (!$imageIds) {
            echo '<p>' . esc_html__('No image was uploaded with this review.', 'kaupang-review-images') . '</p>'
                . Credit::adminHtml((int) $comment->comment_ID);

            return;
        }

        $html = '';
        foreach ($imageIds as $imageId) {
            $html .= wp_get_attachment_image($imageId, 'medium', false, ['style' => 'max-width:100%; height:auto;']);
        }

        if ($html) {
            echo $html . Credit::adminHtml((int) $comment->comment_ID);
        } else {
            echo '<p>' . esc_html__('Image data found, but the image could not be displayed. It might have been deleted from the media library.', 'kaupang-review-images') . '</p>';
        }
    }
}
