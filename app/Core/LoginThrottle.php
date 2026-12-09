<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Private, locked state shared across sessions and PHP processes on one server. */
final class LoginThrottle
{
    public const WINDOW = 900;
    public const ACCOUNT_LIMIT = 5;
    public const IP_LIMIT = 30;
    private const MAX_KEYS = 10000;

    public function __construct(private string $path) {}

    /** Returns seconds to wait, or 0 if an attempt was reserved. */
    public function reserve(string $username, string $ip, ?int $now = null): int
    {
        $now ??= time();
        $keys = $this->keys($username, $ip);
        return $this->update($now, static function (array &$entries) use ($keys, $now): int {
            $wait = 0;
            foreach ($keys as $key => $limit) {
                if (($entries[$key]['count'] ?? 0) >= $limit) {
                    $wait = max($wait, $entries[$key]['until'] - $now);
                }
            }
            if ($wait > 0) return $wait;
            foreach ($keys as $key => $limit) {
                $entries[$key] ??= ['count' => 0, 'until' => $now + self::WINDOW];
                $entries[$key]['count']++;
            }
            return 0;
        });
    }

    public function success(string $username, string $ip, ?int $now = null): void
    {
        $key = array_key_first($this->keys($username, $ip));
        $this->update($now ?? time(), static function (array &$entries) use ($key): int {
            unset($entries[$key]); // IP-wide attempt limit still applies.
            return 0;
        });
    }

    private function keys(string $username, string $ip): array
    {
        $address = filter_var($ip, FILTER_VALIDATE_IP) !== false ? inet_pton($ip) : 'unknown';
        // Ignore client-supplied forwarding headers; configure trusted proxies separately.
        return [
            'account:' . hash('sha256', strtolower(trim($username)) . "\0" . $address) => self::ACCOUNT_LIMIT,
            'ip:' . hash('sha256', $address) => self::IP_LIMIT,
        ];
    }

    private function update(int $now, callable $callback): int
    {
        $file = @fopen($this->path, 'c+b');
        if ($file === false) throw new RuntimeException('Login protection unavailable.');
        try {
            if (!flock($file, LOCK_EX)) throw new RuntimeException('Login protection unavailable.');
            $raw = stream_get_contents($file, 2 * 1024 * 1024 + 1);
            if ($raw === false || strlen($raw) > 2 * 1024 * 1024) throw new RuntimeException('Login protection unavailable.');
            $entries = $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($entries)) throw new RuntimeException('Login protection unavailable.');
            foreach ($entries as $key => $entry) {
                if (!is_array($entry) || !is_int($entry['until'] ?? null) || !is_int($entry['count'] ?? null)) {
                    throw new RuntimeException('Login protection unavailable.');
                }
                if ($entry['until'] <= $now) unset($entries[$key]);
            }
            $result = $callback($entries);
            if (count($entries) > self::MAX_KEYS) throw new RuntimeException('Login protection temporarily at capacity.');
            $data = json_encode($entries, JSON_THROW_ON_ERROR);
            if (!rewind($file) || !ftruncate($file, 0) || fwrite($file, $data) !== strlen($data) || !fflush($file)) {
                throw new RuntimeException('Login protection unavailable.');
            }
            return $result;
        } finally {
            fclose($file); // releases lock even on error
        }
    }
}
