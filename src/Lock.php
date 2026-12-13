<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromSource;

/**
 * Per-post lock with a 120 second expiry (case 19), kept in one options row.
 *
 * The row holds "<expiry>:<token>", where the token is random per take.
 * Taking a free lock is one INSERT IGNORE on the unique option_name, so the
 * database lets exactly one of several racing processes in. `add_option()`
 * is not used: it checks for the row first and then upserts, so two racing
 * callers could both be told they won. Taking over an expired lock is one
 * UPDATE that matches the exact expired value, so only one taker succeeds.
 * Release deletes the row only if it still holds this process's value, so a
 * holder that overran the expiry cannot remove the lock a later taker holds.
 */
final class Lock
{
    public const TTL = 120;

    /** @var array<int, string> post id => the value this process wrote */
    private static array $held = [];

    public static function name(int $postId): string
    {
        return 'ffs_lock_' . $postId;
    }

    public static function acquire(int $postId): bool
    {
        $db = self::db();
        if ($db === null) {
            return false;
        }
        $name = self::name($postId);
        $value = (Clock::now() + self::TTL) . ':' . bin2hex(random_bytes(8));
        if (self::insert($db, $name, $value)) {
            return self::took($postId, $value);
        }
        $current = self::read($db, $name);
        if ($current === null) {
            // Released between the insert and the read: one more try.
            return self::insert($db, $name, $value) && self::took($postId, $value);
        }
        if (self::expiry($current) > Clock::now()) {
            return false;
        }
        // Expired: take it over only if nobody else did since the read.
        $updated = self::write(
            $db,
            'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s',
            $db->options,
            $value,
            $name,
            $current
        );
        return $updated === 1 && self::took($postId, $value);
    }

    public static function release(int $postId): void
    {
        $value = self::$held[$postId] ?? null;
        unset(self::$held[$postId]);
        $db = self::db();
        if ($value === null || $db === null) {
            return;
        }
        $name = self::name($postId);
        self::write($db, 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $db->options, $name, $value);
        wp_cache_delete($name, 'options');
    }

    /**
     * Remove every lock row, held or expired. Returns how many went.
     */
    public static function clearAll(): int
    {
        global $wpdb;
        if (!$wpdb instanceof \wpdb) {
            return 0;
        }
        $names = $wpdb->get_col($wpdb->prepare(
            'SELECT option_name FROM %i WHERE option_name LIKE %s',
            $wpdb->options,
            $wpdb->esc_like('ffs_lock_') . '%'
        ));
        $count = 0;
        foreach ((array) $names as $name) {
            if (delete_option((string) $name)) {
                $count++;
            }
        }
        return $count;
    }

    public static function isHeld(int $postId): bool
    {
        $db = self::db();
        $current = $db === null ? null : self::read($db, self::name($postId));
        return $current !== null && self::expiry($current) > Clock::now();
    }

    /**
     * The expiry in a stored value: "<expiry>:<token>", or a bare expiry
     * written by version 0.1.0. 0 when unreadable, so it counts as expired.
     */
    private static function expiry(string $value): int
    {
        $expiry = explode(':', $value, 2)[0];
        return ctype_digit($expiry) ? (int) $expiry : 0;
    }

    /**
     * @phpstan-impure
     */
    private static function insert(\wpdb $db, string $name, string $value): bool
    {
        $inserted = self::write(
            $db,
            'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)',
            $db->options,
            $name,
            $value,
            'no'
        );
        return $inserted === 1;
    }

    /**
     * Run one write statement; the number of rows it changed, 0 on error.
     *
     * @param literal-string $sql
     * @phpstan-impure
     */
    private static function write(\wpdb $db, string $sql, string ...$args): int
    {
        $query = $db->prepare($sql, ...$args);
        $result = is_string($query) ? $db->query($query) : false;
        return is_int($result) ? $result : 0;
    }

    /**
     * @phpstan-impure
     */
    private static function read(\wpdb $db, string $name): ?string
    {
        $query = $db->prepare('SELECT option_value FROM %i WHERE option_name = %s', $db->options, $name);
        $value = is_string($query) ? $db->get_var($query) : null;
        return is_scalar($value) ? (string) $value : null;
    }

    private static function took(int $postId, string $value): bool
    {
        self::$held[$postId] = $value;
        wp_cache_delete(self::name($postId), 'options');
        return true;
    }

    private static function db(): ?\wpdb
    {
        global $wpdb;
        return $wpdb instanceof \wpdb ? $wpdb : null;
    }
}
