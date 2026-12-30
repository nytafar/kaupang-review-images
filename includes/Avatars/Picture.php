<?php
/**
 * Which picture stands beside a review: the one sent with it, else the local copy of the reviewer's Gravatar, else none.
 *
 * None is no <img> at all, not WordPress' grey silhouette, and never an address at gravatar.com: a page view reads comment
 * meta, which the comment loop has loaded, and asks nobody.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Avatars;

use Kaupang\ReviewImages\Reviews\Kept;
use Kaupang\ReviewImages\Support\Comments;

defined('ABSPATH') || exit;

final class Picture
{
    /** The size in CSS pixels, for both kinds; twice it is for dense screens. */
    public static function size(): int
    {
        return max(1, (int) apply_filters('kaupang/review-images/avatar_base_size', 120));
    }

    /**
     * @return array{class: string, src: string, src2x: string, full: string}|null
     */
    public static function of(\WP_Comment $comment): ?array
    {
        return self::uploaded($comment) ?? self::gravatar($comment);
    }

    private static function uploaded(\WP_Comment $comment): ?array
    {
        $id = apply_filters('kaupang/review-images/enable_avatar_display', true) ? (int) Kept::Portrait->value((int) $comment->comment_ID) : 0;
        if (!$id) {
            return null;
        }
        $size = self::size();
        $src  = (string) wp_get_attachment_image_url($id, [$size, $size]);

        return $src === '' ? null : [
            'class' => 'wcri-custom-avatar',
            'src'   => $src,
            'src2x' => (string) wp_get_attachment_image_url($id, [$size * 2, $size * 2]),
            'full'  => (string) wp_get_attachment_image_url($id, 'full'),
        ];
    }

    public static function gravatar(\WP_Comment $comment): ?array
    {
        $urls = self::localGravatars() ? Gravatar::urls($comment) : null;

        return $urls === null ? null : ['class' => 'wcri-gravatar', 'src' => $urls['1x'], 'src2x' => $urls['2x'], 'full' => $urls['full']];
    }

    private static function localGravatars(): bool
    {
        return (bool) apply_filters('kaupang/review-images/enable_conditional_gravatars', true);
    }

    /**
     * pre_get_avatar: the whole <img> for a review, or a reply to one, on a product. WordPress makes any other itself, and in
     * wp-admin all of them.
     *
     * @param string|null          $html      null: nobody has answered yet
     * @param mixed                $idOrEmail
     * @param array<string, mixed> $args
     */
    public static function html($html, $idOrEmail, $args): ?string
    {
        $comment = $html !== null || is_admin() ? null : Comments::onProduct($idOrEmail);
        if ($comment === null) {
            return $html;
        }

        $picture = self::of($comment);
        if ($picture === null) {
            return self::localGravatars() ? '' : null;
        }

        $html = sprintf(
            '<img alt="%1$s" src="%2$s" srcset="%3$s 2x" class="%4$s" height="%5$d" width="%5$d" loading="lazy" decoding="async">',
            esc_attr((string) ($args['alt'] ?? '')),
            esc_url($picture['src']),
            esc_url($picture['src2x']),
            esc_attr(implode(' ', ['avatar', 'photo', $picture['class'], ...array_filter((array) ($args['class'] ?? []))])),
            self::size()
        );
        if ($picture['class'] !== 'wcri-custom-avatar') {
            return $html;
        }
        $id = (int) $comment->comment_ID;

        /**
         * The <img> of a profile picture sent with a review.
         *
         * @param string $html
         * @param int    $commentId
         * @param int    $avatarId the attachment
         * @param int    $size     what was asked for
         */
        return (string) apply_filters('kaupang/review-images/custom_avatar_html', $html, $id, (int) Kept::Portrait->value($id), (int) ($args['size'] ?? 0));
    }
}
