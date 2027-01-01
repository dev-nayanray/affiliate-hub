<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * Encrypts network credentials with keys kept outside the database (HUB_CREDENTIAL_KEYS).
 * Each ciphertext stores the key version, so keys can be rotated with hub:rotate-keys.
 */
class CredentialVault
{
    private const CIPHER = 'aes-256-gcm';

    /** @var array<int, string> */
    private array $keys;

    public function __construct(?string $keySpec = null)
    {
        $this->keys = self::parse($keySpec ?? (string) config('hub.credential_keys'));
        if ($this->keys === []) {
            throw new RuntimeException('HUB_CREDENTIAL_KEYS is not set. Run php artisan hub:make-key and add it to .env.');
        }
    }

    /** @return array{0: string, 1: int} */
    public function encrypt(string $plain): array
    {
        $version = $this->currentVersion();

        return [$this->encrypter($version)->encryptString($plain), $version];
    }

    public function decrypt(string $ciphertext, int $version): string
    {
        return $this->encrypter($version)->decryptString($ciphertext);
    }

    public function currentVersion(): int
    {
        return max(array_keys($this->keys));
    }

    public static function mask(string $value): string
    {
        $tail = mb_substr($value, -4);

        return '••••'.(mb_strlen($value) > 8 ? $tail : '');
    }

    public static function generateKey(): string
    {
        return 'base64:'.base64_encode(Encrypter::generateKey(self::CIPHER));
    }

    private function encrypter(int $version): Encrypter
    {
        if (! isset($this->keys[$version])) {
            throw new RuntimeException("Credential key version {$version} is missing from HUB_CREDENTIAL_KEYS.");
        }

        return new Encrypter($this->keys[$version], self::CIPHER);
    }

    /** @return array<int, string> */
    private static function parse(string $spec): array
    {
        $keys = [];
        foreach (array_filter(array_map('trim', explode(',', $spec))) as $part) {
            [$version, $key] = array_pad(explode(':', $part, 2), 2, null);
            if (! ctype_digit((string) $version) || ! $key) {
                continue;
            }
            $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
            if ($raw !== false && strlen($raw) === 32) {
                $keys[(int) $version] = $raw;
            }
        }

        return $keys;
    }
}
