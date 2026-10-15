<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Encrypts an account number or holder name at rest. Tolerant on purpose:
 * a legacy plaintext value reads back as itself until the claims:bank-encrypt
 * command converts it, and a value that is already ciphertext is never
 * encrypted twice. The encrypted columns are never searched or sorted on.
 */
class EncryptedBankField implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return static::decrypted((string) $value) ?? $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $value = (string) $value;
        $stored = $attributes[$key] ?? null;

        // Same value as already stored: keep the existing ciphertext, so an
        // unchanged save is not seen as a change (a fresh IV would differ).
        if ($stored !== null && $stored !== '' && static::decrypted((string) $stored) === $value) {
            return $stored;
        }

        // Already ciphertext: never encrypt twice.
        if (static::decrypted($value) !== null) {
            return $value;
        }

        return Crypt::encryptString($value);
    }

    /** The plaintext of a stored value, or null when it is not ciphertext. */
    public static function decrypted(string $stored): ?string
    {
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * Every digit masked except the last four, separators dropped, e.g.
     * "1234 5678 90" becomes "******7890" in bullets. The one place
     * masking lives.
     */
    public static function mask(?string $accountNumber): ?string
    {
        if (! $accountNumber) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $accountNumber);

        if ($digits === null || $digits === '') {
            return $accountNumber;
        }

        if (strlen($digits) <= 4) {
            return $digits;
        }

        return str_repeat('•', strlen($digits) - 4).substr($digits, -4);
    }
}
