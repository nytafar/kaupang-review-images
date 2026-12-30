<?php
/**
 * Gravatars, served from this site.
 *
 * A reviewer's Gravatar is downloaded in the background (GravatarCheck) and kept
 * under uploads/kaupang-review-images/gravatars/, at the theme's size and twice
 * it. A page view serves those copies: the visitor's browser never contacts
 * gravatar.com, so a visitor's IP address is not handed to a third party, and the
 * page carries no hash of the reviewer's email address. A review author with no
 * Gravatar, or no copy yet, gets no <img> at all.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Avatars;

defined('ABSPATH') || exit;

final class Gravatar
{
    /** Comment meta: 'yes', 'no' or REMOVED; never written on a page view. */
    public const string META_HAS = '_kaupang_review_images_gravatar';

    /**
     * Comment meta: the local copy, "{stem}.{ext}". The files are {stem}@1x.{ext} and {stem}@2x.{ext}
     * (the avatar size and twice it) and {stem}@full.{ext} (FULL_SIZE px).
     */
    public const string META_FILE = '_kaupang_review_images_gravatar_file';

    /** Comment meta: unix time of the last lookup. */
    public const string META_CHECKED = '_kaupang_review_images_gravatar_checked';

    /** Under the uploads base directory. */
    public const string SUBDIR = 'kaupang-review-images/gravatars';

    private const array TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    /** The largest size gravatar.com serves. There is no "original": it scales smaller uploads up to this. */
    public const int FULL_SIZE = 2048;

    /** The stored copies. fetch() downloads 2x first: its 404 answers "no Gravatar" before the larger download. */
    public const array DENSITIES = ['1x', '2x', 'full'];

    /** Per download. A 2048 px PNG can run to several MB; it is stored as WebP. */
    private const int MAX_BYTES = 8 * 1024 * 1024;

    /** META_HAS when the reviewer's copy was taken away on request: never fetched again, for any review by the address. */
    public const string REMOVED = 'removed';

    /**
     * The local copy's addresses, or null. Reads only comment meta.
     *
     * @return array{'1x': string, '2x': string, full: string}|null
     */
    public static function urls(\WP_Comment $comment): ?array
    {
        $id = (int) $comment->comment_ID;

        return get_comment_meta($id, self::META_HAS, true) === 'yes' ? self::copies((string) get_comment_meta($id, self::META_FILE, true), 'url') : null;
    }

    /**
     * Where each density of a META_FILE lies, or null for a value that isn't one.
     *
     * @param 'dir'|'url' $which
     * @return array<string, string>|null density => path or address
     */
    public static function copies(string $file, string $which): ?array
    {
        if (!preg_match('/^([a-f0-9]{16}-[a-f0-9]{8})\.(jpg|png|gif|webp)$/D', $file, $m)) {
            return null;
        }
        $base = self::base($which);

        return array_combine(self::DENSITIES, array_map(static fn (string $density): string => "{$base}/{$m[1]}@{$density}.{$m[2]}", self::DENSITIES));
    }

    /**
     * Download a Gravatar at the base size, twice it, and FULL_SIZE. Background only.
     *
     * @return array{ext: string, 1x: string, 2x: string, full: string}|false|null false when the address has no
     *                                                              Gravatar, null when unanswered
     */
    public static function fetch(string $email): array|false|null
    {
        $email = strtolower(trim($email));
        if ($email === '' || !is_email($email)) {
            return false;
        }

        $size = Picture::size();
        $out  = [];
        foreach (['2x' => $size * 2, '1x' => $size, 'full' => self::FULL_SIZE] as $density => $px) {
            $response = wp_remote_get(
                'https://www.gravatar.com/avatar/' . hash('sha256', $email) . '?s=' . $px . '&d=404',
                ['timeout' => $density === 'full' ? 15 : 5, 'limit_response_size' => self::MAX_BYTES]
            );
            if (is_wp_error($response)) {
                return null;
            }

            $code = (int) wp_remote_retrieve_response_code($response);
            if ($code === 404) {
                return false;
            }

            $type = strtolower(trim(explode(';', (string) wp_remote_retrieve_header($response, 'content-type'))[0]));
            $body = (string) wp_remote_retrieve_body($response);
            if ($code !== 200 || !isset(self::TYPES[$type]) || $body === '' || strlen($body) >= self::MAX_BYTES) {
                return null;
            }

            $out['ext']     = self::TYPES[$type];
            $out[$density] = $body;
        }

        return $out;
    }

    /**
     * Write a fetched Gravatar under uploads. The name hides the address and changes with the image.
     *
     * The stem is a keyed hash of the address (a plain md5/sha256 of an email is reversible
     * by lookup) plus a hash of the image, so a changed Gravatar gets a new URL and no cache
     * serves the old one.
     *
     * @param array{ext: string, 1x: string, 2x: string, full: string} $fetched
     * @return string|null "{stem}.{ext}" for META_FILE; null when the files could not be written
     */
    public static function store(string $email, array $fetched): ?string
    {
        $dir = self::base('dir');
        if (!wp_mkdir_p($dir)) {
            return null;
        }

        $stem = substr(hash_hmac('sha256', strtolower(trim($email)), wp_salt('auth')), 0, 16)
            . '-' . substr(md5($fetched['2x']), 0, 8);

        // WebP where the server's image editor can write it: Gravatar serves PNGs of 100 kB+
        // at avatar sizes. Same pixel size, re-encoded only; otherwise the file as served.
        $ext = wp_image_editor_supports(['mime_type' => 'image/webp']) ? 'webp' : $fetched['ext'];

        foreach (self::DENSITIES as $density) {
            $target = "{$dir}/{$stem}@{$density}.{$ext}";
            if (!self::write($fetched[$density], $target, $ext === $fetched['ext'] ? null : 'image/webp')) {
                return null;
            }
        }

        return $stem . '.' . $ext;
    }

    /** Write $body to $target, re-encoded to $mime when given. */
    private static function write(string $body, string $target, ?string $mime): bool
    {
        if ($mime === null) {
            return file_put_contents($target, $body) !== false;
        }

        $tmp = tempnam(get_temp_dir(), 'kri');
        if ($tmp === false || file_put_contents($tmp, $body) === false) {
            return false;
        }

        $editor = wp_get_image_editor($tmp);
        $saved  = !is_wp_error($editor) && !is_wp_error($editor->save($target, $mime));
        wp_delete_file($tmp);

        // An image the editor can't read: keep nothing rather than a file under the wrong extension.
        return $saved && is_file($target);
    }

    /** Delete a local copy no review has any more. */
    public static function release(string $file): void
    {
        $paths = self::copies($file, 'dir');
        if ($paths && !get_comments(['meta_key' => self::META_FILE, 'meta_value' => $file, 'post_type' => 'product', 'status' => 'any', 'count' => true])) {
            array_map('wp_delete_file', $paths);
        }
    }

    /** Take a reviewer's copy away for good, on every review by the same address: the daily job would fetch it again. */
    public static function remove(int $commentId): void
    {
        $comment = get_comment($commentId);
        $files   = [];
        foreach ($comment ? self::sameAuthor($comment) : [] as $id) {
            $files[] = (string) get_comment_meta($id, self::META_FILE, true);
            delete_comment_meta($id, self::META_FILE);
            update_comment_meta($id, self::META_HAS, self::REMOVED);
        }
        array_map(self::release(...), array_unique($files));
    }

    /**
     * The comment and every other review or reply on a product by the same author email.
     *
     * @return list<int>
     */
    public static function sameAuthor(\WP_Comment $comment): array
    {
        $others = (string) $comment->comment_author_email === '' ? [] : get_comments([
            'type__in'                  => ['review', 'comment'],
            'author_email'              => $comment->comment_author_email,
            'post_type'                 => 'product',
            'status'                    => 'any',
            'fields'                    => 'ids',
            'update_comment_meta_cache' => false,
        ]);

        return array_values(array_unique([(int) $comment->comment_ID, ...array_map('intval', $others)]));
    }

    /** @param 'dir'|'url' $which */
    public static function base(string $which): string
    {
        $uploads = wp_upload_dir(null, false);

        return untrailingslashit($uploads[$which === 'dir' ? 'basedir' : 'baseurl']) . '/' . self::SUBDIR;
    }
}
