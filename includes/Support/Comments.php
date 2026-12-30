<?php
/**
 * Comment resolution.
 *
 * One place that answers "is this a review on a product", so the pictures, the
 * block and the jobs ask it the same way.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Support;

defined('ABSPATH') || exit;

final class Comments
{
    /**
     * A comment on a product: a review, or a reply to one, as the shop's own are.
     *
     * Takes what get_avatar() takes, and only a comment counts: a number there is a user's id.
     */
    public static function onProduct(mixed $comment): ?\WP_Comment
    {
        if (is_object($comment) && !$comment instanceof \WP_Comment) {
            $comment = isset($comment->comment_ID) ? get_comment((int) $comment->comment_ID) : null;
        }

        return $comment instanceof \WP_Comment && in_array($comment->comment_type, ['review', 'comment'], true)
            && get_post_type((int) $comment->comment_post_ID) === 'product' ? $comment : null;
    }

    /**
     * A review itself. Deliberately strict about the type: a 'comment' on a product is an ordinary comment, not an old review.
     */
    public static function review(\WP_Comment $comment): ?\WP_Comment
    {
        return $comment->comment_type === 'review' ? self::onProduct($comment) : null;
    }
}
