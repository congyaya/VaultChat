<?php

namespace App\Services\Security;

use App\Support\DomainException;

// Organization-scoped AES-256-CBC encryption for message bodies at rest.
// The key is provided at construction (from config/vaultchat.php). Each
// ciphertext uses a fresh random IV; ciphertext and IV are stored separately.
class EncryptionService
{
    private const CIPHER = 'AES-256-CBC';

    private string $key;

    public function __construct(string $configuredKey)
    {
        $this->key = $this->normalizeKey($configuredKey);
    }

    /**
     * Encrypt plaintext. Returns ['ciphertext' => base64, 'iv' => base64].
     *
     * @return array{ciphertext: string, iv: string}
     */
    public function encrypt(string $plaintext): array
    {
        $ivLength = openssl_cipher_iv_length(self::CIPHER);
        $iv = random_bytes($ivLength);

        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv);

        if ($ciphertext === false) {
            throw new DomainException('Message encryption failed.', 500);
        }

        return [
            'ciphertext' => base64_encode($ciphertext),
            'iv' => base64_encode($iv),
        ];
    }

    /**
     * Decrypt a stored ciphertext + IV pair back to plaintext.
     */
    public function decrypt(?string $ciphertextB64, ?string $ivB64): string
    {
        if ($ciphertextB64 === null || $ivB64 === null) {
            return '';
        }

        $ciphertext = base64_decode($ciphertextB64, true);
        $iv = base64_decode($ivB64, true);

        if ($ciphertext === false || $iv === false) {
            throw new DomainException('Stored message is corrupted.', 500);
        }

        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv);

        if ($plaintext === false) {
            throw new DomainException('Message decryption failed.', 500);
        }

        return $plaintext;
    }

    /**
     * Accepts a "base64:..." value or a raw key string and produces a 32-byte
     * key suitable for AES-256.
     */
    private function normalizeKey(string $configuredKey): string
    {
        if ($configuredKey === '') {
            throw new DomainException('VAULTCHAT_ENCRYPTION_KEY is not configured.', 500);
        }

        if (str_starts_with($configuredKey, 'base64:')) {
            $decoded = base64_decode(substr($configuredKey, 7), true);
            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }
        }

        // Derive a deterministic 32-byte key from an arbitrary-length secret.
        return hash('sha256', $configuredKey, true);
    }
}
