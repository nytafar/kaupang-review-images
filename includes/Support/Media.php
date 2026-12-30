<?php
/**
 * A file sent with a review, into the media library; and the version of the plugin's own files.
 *
 * @package KaupangReviewImages
 */

declare(strict_types=1);

namespace Kaupang\ReviewImages\Support;

defined('ABSPATH') || exit;

final class Media
{
    /**
     * Both upload paths accept the same four types.
     *
     * @var array<string, string>
     */
    public const array ALLOWED_MIME_TYPES = [
        'jpg|jpeg|jpe' => 'image/jpeg',
        'gif'          => 'image/gif',
        'png'          => 'image/png',
        'webp'         => 'image/webp',
    ];

    /**
     * The file sent with a product review that was just stored, or null.
     *
     * No nonce, like core's own comment form: the product page is cached for longer than a
     * nonce lives, so checking one dropped the pictures of every visitor who got an old copy.
     * A review the site calls spam stores nothing.
     *
     * @param int|string $approved 1, 0 (waiting), 'spam' or 'trash'.
     */
    public static function fromReview(string $field, int $commentId, $approved, int $maxBytes): ?int
    {
        if (empty($_FILES[$field]['name']) || in_array($approved, ['spam', 'trash'], true)) {
            return null;
        }

        $comment = get_comment($commentId);
        if (!$comment || get_post_type((int) $comment->comment_post_ID) !== 'product') {
            return null;
        }

        $kept = self::ingest($field, (int) $comment->comment_post_ID, $maxBytes);
        if (is_string($kept)) {
            Log::warning('picture.refused', ['comment_id' => $commentId, 'field' => $field, 'reason' => $kept, 'bytes' => (int) ($_FILES[$field]['size'] ?? 0)]);

            return null;
        }

        return $kept;
    }

    /**
     * Put one uploaded file into the media library.
     *
     * @return int|string the attachment's id, or why the file was refused
     */
    private static function ingest(string $field, int $postId, int $maxBytes): int|string
    {
        $file = $_FILES[$field];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return "upload_error_{$file['error']}";
        }
        if ((int) $file['size'] > $maxBytes) {
            return 'too_large';
        }
        $type = wp_check_filetype(sanitize_file_name((string) $file['name']), self::ALLOWED_MIME_TYPES);
        if (!$type['ext'] || !$type['type']) {
            return 'type';
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        $id = media_handle_upload($field, $postId);

        return is_wp_error($id) ? (string) $id->get_error_code() : $id;
    }

    /**
     * Cache-busting version for a bundled asset.
     *
     * filemtime beats the plugin version string, which drifts from the header
     * the moment someone edits CSS without bumping it.
     */
    public static function assetVersion(string $relativePath): string
    {
        $mtime = @filemtime(KAUPANG_REVIEW_IMAGES_DIR . ltrim($relativePath, '/'));

        return $mtime ? (string) $mtime : KAUPANG_REVIEW_IMAGES_VERSION;
    }
}
