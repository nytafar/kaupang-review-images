<?php
/**
 * What is kept about the person who wrote a review, beyond WordPress' own comment.
 *
 * The one list: the shop can remove each on its own (Admin\ReviewScreen), and WordPress' erasure of a person's data
 * removes them all, its export shows them all (Personal).
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Reviews;

use Kaupang\ReviewImages\Avatars\Gravatar;

defined('ABSPATH') || exit;

enum Kept: string
{
    case Portrait  = 'portrait';
    case Photo     = 'photo';
    case Instagram = 'instagram';
    case Gravatar  = 'gravatar';

    public const string INSTAGRAM = '_review_instagram';

    /** ['time' => unix time, 'text' => what the customer said yes to]. */
    public const string CONSENT = '_review_image_consent';

    /** The comment meta it lives in; the first says whether there is one. A consent is for a photo, with a credit: it goes with either. */
    public function keys(): array
    {
        return match ($this) {
            self::Portrait  => ['_review_author_avatar_id'],
            self::Photo     => ['_review_image_id', self::CONSENT],
            self::Instagram => [self::INSTAGRAM, self::CONSENT],
            self::Gravatar  => [Gravatar::META_FILE, Gravatar::META_HAS, Gravatar::META_CHECKED],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Portrait  => __('Profile picture', 'kaupang-review-images'),
            self::Photo     => __('Product photo', 'kaupang-review-images'),
            self::Instagram => __('Instagram username and consent', 'kaupang-review-images'),
            self::Gravatar  => __('Copy of the Gravatar', 'kaupang-review-images'),
        };
    }

    /** What is stored: an attachment's id, a username or a file's name; '' for nothing. */
    public function value(int $commentId): string
    {
        return (string) get_comment_meta($commentId, $this->keys()[0], true);
    }

    /** Whether there is something to remove: a consent stands without a username too. */
    public function has(int $commentId): bool
    {
        return array_any($this === self::Instagram ? $this->keys() : [$this->keys()[0]], static fn (string $key): bool => !empty(get_comment_meta($commentId, $key, true)));
    }

    public function forget(int $commentId): void
    {
        if ($this === self::Gravatar) {
            Gravatar::remove($commentId);

            return;
        }

        $picture = $this === self::Instagram ? 0 : (int) $this->value($commentId);
        foreach ($this->keys() as $key) {
            delete_comment_meta($commentId, $key);
        }
        if ($picture && get_post_type($picture) === 'attachment' && !Pictures::usedElsewhere($picture)) {
            wp_delete_attachment($picture, true);
        }
    }
}
