<?php
/**
 * WordPress' export and erasure of a person's data, for product reviews and what they keep (Kept).
 *
 * WooCommerce leaves product reviews out of every comment query that doesn't ask for them, and WordPress' own exporter and
 * eraser of comments don't ask. So they are run once more here, over the reviews only.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Reviews;

use Kaupang\ReviewImages\Avatars\Picture;

defined('ABSPATH') || exit;

final class Personal
{
    /**
     * wp_anonymize_comment, last: WordPress takes the name and the address off a review, and everything kept goes with them.
     * Another plugin that keeps the review as it is (its answer is not true) keeps this too.
     *
     * @param bool|string $anonymize
     * @param \WP_Comment $comment
     * @return bool|string
     */
    public static function erase($anonymize, $comment)
    {
        if ($anonymize === true) {
            foreach (Kept::cases() as $kept) {
                $kept->forget((int) $comment->comment_ID);
            }
        }

        return $anonymize;
    }

    /** wp_privacy_personal_data_exporters */
    public static function exporters($exporters): array
    {
        return (array) $exporters + ['kaupang-review-images' => [
            'exporter_friendly_name' => __('Product reviews', 'kaupang-review-images'),
            'callback'               => [self::class, 'export'],
        ]];
    }

    /** wp_privacy_personal_data_erasers */
    public static function erasers($erasers): array
    {
        return (array) $erasers + ['kaupang-review-images' => [
            'eraser_friendly_name' => __('Product reviews', 'kaupang-review-images'),
            'callback'             => static fn (string $email, int $page = 1): array => self::overReviews(static fn (): array => wp_comments_personal_data_eraser($email, $page)),
        ]];
    }

    /** WordPress' rows about each review, and after them what is kept with it. */
    public static function export(string $email, int $page = 1): array
    {
        $export = self::overReviews(static fn (): array => wp_comments_personal_data_exporter($email, $page));
        foreach ($export['data'] as &$item) {
            $review       = get_comment((int) substr((string) $item['item_id'], strlen('comment-')));
            $item['data'] = [...$item['data'], ...($review ? self::rows($review) : [])];
        }

        return $export;
    }

    private static function overReviews(\Closure $run): array
    {
        $only = static function (\WP_Comment_Query $query): void {
            $query->query_vars['post_type'] = 'product';
        };
        add_action('pre_get_comments', $only);
        try {
            return $run();
        } finally {
            remove_action('pre_get_comments', $only);
        }
    }

    /** @return list<array{name: string, value: string}> */
    private static function rows(\WP_Comment $review): array
    {
        $id      = (int) $review->comment_ID;
        $consent = Credit::consent($id);
        $values  = [
            Kept::Portrait->label()                                   => (string) wp_get_attachment_url((int) Kept::Portrait->value($id)),
            Kept::Photo->label()                                      => (string) wp_get_attachment_url((int) Kept::Photo->value($id)),
            __('Instagram username', 'kaupang-review-images')         => Credit::profile($id),
            __('Consent to use the photo', 'kaupang-review-images')   => $consent ? $consent['text'] . ' (' . wp_date('c', $consent['time']) . ')' : '',
            Kept::Gravatar->label()                                   => (string) (Picture::gravatar($review)['full'] ?? ''),
        ];

        return array_values(array_map(static fn (string $name, string $value): array => ['name' => $name, 'value' => $value], array_keys(array_filter($values)), array_filter($values)));
    }
}
