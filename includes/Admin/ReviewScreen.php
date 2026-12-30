<?php
/**
 * What the shop sees of a review's pictures and credit: the column in Products → Reviews, and two boxes on the review's own
 * screen, where each thing kept can be removed on its own.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Admin;

use Kaupang\ReviewImages\Avatars\Picture;
use Kaupang\ReviewImages\Reviews\Credit;
use Kaupang\ReviewImages\Reviews\Kept;
use Kaupang\ReviewImages\Reviews\Pictures;
use Kaupang\ReviewImages\Support\Comments;

defined('ABSPATH') || exit;

final class ReviewScreen
{
    /** admin_post_{this}. Plugin has it as a literal, so that no class loads. */
    public const string REMOVE = 'kaupang_review_images_remove';

    /**
     * woocommerce_product_reviews_table_columns
     *
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public static function column($columns): array
    {
        return (array) $columns + ['review_image' => __('Image', 'kaupang-review-images')];
    }

    /** woocommerce_product_reviews_table_column_review_image */
    public static function cell(\WP_Comment $comment): void
    {
        $id    = (int) $comment->comment_ID;
        $image = Pictures::photo($id, [80, 80], ['style' => 'max-width:80px;height:auto']);
        if ($image !== '') {
            printf('<a href="%s" target="_blank">%s</a>', esc_url((string) wp_get_attachment_url((int) Kept::Photo->value($id))), $image);
        }
        echo self::credit($id);
    }

    /** add_meta_boxes_comment */
    public static function boxes(\WP_Comment $comment): void
    {
        if (Comments::onProduct($comment)) {
            // The ids are what a user's own arrangement of the boxes is stored by.
            add_meta_box('kaupang_review_image_meta_box', __('Review Image', 'kaupang-review-images'), [self::class, 'photo'], 'comment', 'normal', 'high');
            add_meta_box('kaupang_review_avatar_meta_box', __('Review Author Avatar', 'kaupang-review-images'), [self::class, 'portrait'], 'comment', 'normal', 'high');
        }
    }

    public static function photo(\WP_Comment $comment): void
    {
        $id = (int) $comment->comment_ID;
        echo match (true) {
            !Kept::Photo->has($id) => self::say(__('No image was uploaded with this review.', 'kaupang-review-images')),
            default                => Pictures::photo($id, 'medium', ['style' => 'max-width:100%; height:auto;'])
                ?: self::say(__('Image data found, but the image could not be displayed. It might have been deleted from the media library.', 'kaupang-review-images')),
        };
        echo self::credit($id) . self::removers($id, Kept::Photo, Kept::Instagram);
    }

    public static function portrait(\WP_Comment $comment): void
    {
        $id    = (int) $comment->comment_ID;
        $shown = Picture::of($comment);
        if ($shown) {
            printf('<img src="%s" width="120" height="120" alt="" style="object-fit:cover">', esc_url($shown['src2x']));
        }
        echo self::say(match (true) {
            !Kept::Portrait->has($id)                            => __('No custom avatar was uploaded with this review.', 'kaupang-review-images'),
            ($shown['class'] ?? '') === 'wcri-custom-avatar'     => __('This custom avatar takes precedence over Gravatar.', 'kaupang-review-images'),
            default                                              => __('Avatar data found, but the image could not be displayed. It might have been deleted from the media library.', 'kaupang-review-images'),
        }) . self::removers($id, Kept::Portrait, Kept::Gravatar);
    }

    private static function say(string $text): string
    {
        return '<p>' . esc_html($text) . '</p>';
    }

    /** May the photo be used, since when, and whom to credit. */
    private static function credit(int $commentId): string
    {
        $html = '';
        if (Kept::Photo->has($commentId)) {
            $consent = Credit::consent($commentId);
            $html   .= $consent === null
                ? '<div>' . esc_html__('No consent to use', 'kaupang-review-images') . '</div>'
                : sprintf(
                    '<div title="%s">✓ %s</div>',
                    esc_attr($consent['text']),
                    /* translators: %s: date */
                    esc_html(sprintf(__('May be used (%s)', 'kaupang-review-images'), wp_date((string) get_option('date_format'), $consent['time'])))
                );
        }
        $profile = Credit::profile($commentId);

        return $profile === '' ? $html : $html . sprintf('<div><a href="%s" target="_blank" rel="noopener">@%s</a></div>', esc_url($profile), esc_html(Kept::Instagram->value($commentId)));
    }

    /** A link for each that is there. A link, since the box stands inside WordPress' own form. */
    private static function removers(int $commentId, Kept ...$all): string
    {
        $links = [];
        foreach ($all as $kept) {
            if ($kept->has($commentId)) {
                $url     = add_query_arg(['action' => self::REMOVE, 'c' => $commentId, 'what' => $kept->value], admin_url('admin-post.php'));
                $links[] = sprintf(
                    '<a class="submitdelete" style="color:#b32d2e" href="%s" onclick="return showNotice.warn()">%s</a>',
                    esc_url(wp_nonce_url($url, self::nonce($commentId, $kept))),
                    /* translators: %s: what is removed from a review: "Profile picture", "Product photo" … */
                    esc_html(sprintf(__('Remove: %s', 'kaupang-review-images'), $kept->label()))
                );
            }
        }

        return $links ? '<p>' . implode(' &nbsp; ', $links) . '</p>' : '';
    }

    private static function nonce(int $commentId, Kept $kept): string
    {
        return self::REMOVE . "-{$kept->value}-{$commentId}";
    }

    /** admin_post_kaupang_review_images_remove */
    public static function remove(): void
    {
        $id   = absint($_GET['c'] ?? 0);
        $kept = Kept::tryFrom((string) wp_unslash($_GET['what'] ?? ''));
        if (!$kept || !Comments::onProduct(get_comment($id))) {
            wp_die(esc_html__('Not found.', 'kaupang-review-images'), '', ['response' => 404]);
        }
        check_admin_referer(self::nonce($id, $kept));
        if (!current_user_can('edit_comment', $id)) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.'), '', ['response' => 403]);
        }

        $kept->forget($id);
        wp_safe_redirect(get_edit_comment_link($id, 'url') ?: admin_url('edit-comments.php'));
        exit;
    }
}
