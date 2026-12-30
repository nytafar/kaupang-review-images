<?php
declare(strict_types=1);

namespace Kaupang\ReviewImages\Support;

defined('ABSPATH') || exit;

/**
 * The plugin's log (WooCommerce → Status → Logs), where only what is listed below can be written.
 *
 * An event has a stable code and a context of short values. A key that is not on the plugin's own list is dropped, an
 * array or an object becomes nothing, and text is cut, so a customer's name, a token or a whole answer from an API
 * can't reach the disk by accident. Logging never throws and never changes what the caller does.
 *
 * @kit Log v1 e93d160e (a copy: change kaupang-docs kit/src/Log.php, then run kit/copy.php)
 */
final class Log {

    // @own the log's name, and the only context keys that reach the disk: nothing personal
    public const string SOURCE = 'kaupang-review-images';

    public const array ALLOWED_KEYS = [
        'comment_id', // int: the review
        'field',      // the form's field
        'reason',     // short token: why a picture was not kept
        'bytes',      // int
    ];

    /** key => pattern: a value that doesn't match is dropped. For a key the browser fills in. */
    private const array SHAPES = [];
    // @/own

    private const int LONGEST = 200;

    public static function info(string $event, array $context = []): void {
        self::write('info', $event, $context);
    }

    public static function notice(string $event, array $context = []): void {
        self::write('notice', $event, $context);
    }

    public static function warning(string $event, array $context = []): void {
        self::write('warning', $event, $context);
    }

    public static function error(string $event, array $context = []): void {
        self::write('error', $event, $context);
    }

    private static function write(string $level, string $event, array $context): void {
        try {
            $safe = ['event' => self::short($event)];
            foreach (self::ALLOWED_KEYS as $key) {
                if (array_key_exists($key, $context)) {
                    $value      = self::short($context[$key]);
                    $safe[$key] = !isset(self::SHAPES[$key]) || preg_match(self::SHAPES[$key], (string) $value) === 1 ? $value : '';
                }
            }
            if (\function_exists('wc_get_logger')) {
                \wc_get_logger()->{$level}((string) $safe['event'], ['source' => self::SOURCE, 'context' => $safe]);
            }
        } catch (\Throwable) {
            // nothing: a log that cannot be written must not become the caller's problem
        }
    }

    private static function short(mixed $value): int|string {
        if (is_int($value) || is_bool($value)) {
            return (int) $value;
        }
        $text = is_scalar($value) ? trim((string) preg_replace('/\s+/', ' ', (string) $value)) : '';
        return mb_strlen($text) > self::LONGEST ? mb_substr($text, 0, self::LONGEST) . '…' : $text;
    }
}
