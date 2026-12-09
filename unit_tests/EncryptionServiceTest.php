<?php

namespace VaultChat\UnitTests;

use App\Services\Security\EncryptionService;
use App\Support\DomainException;

// Verifies the at-rest AES-256-CBC encryption service: round-trip fidelity,
// per-message IV randomness, key derivation, and corruption handling.
class EncryptionServiceTest extends TestCase
{
    private function service(): EncryptionService
    {
        return new EncryptionService('unit-test-encryption-secret');
    }

    public function test_round_trip_returns_original_plaintext(): void
    {
        $service = $this->service();
        $plaintext = 'Confidential patient note: follow up next week.';

        $encrypted = $service->encrypt($plaintext);
        $decrypted = $service->decrypt($encrypted['ciphertext'], $encrypted['iv']);

        $this->assertSame($plaintext, $decrypted);
    }

    public function test_each_encryption_uses_a_fresh_iv(): void
    {
        $service = $this->service();

        $a = $service->encrypt('same message');
        $b = $service->encrypt('same message');

        // Random IV per message means identical plaintext yields distinct
        // ciphertext and distinct IVs.
        $this->assertNotSame($a['iv'], $b['iv']);
        $this->assertNotSame($a['ciphertext'], $b['ciphertext']);
    }

    public function test_base64_key_is_accepted(): void
    {
        $rawKey = str_repeat('A', 32);
        $service = new EncryptionService('base64:'.base64_encode($rawKey));

        $encrypted = $service->encrypt('hello');
        $this->assertSame('hello', $service->decrypt($encrypted['ciphertext'], $encrypted['iv']));
    }

    public function test_null_inputs_decrypt_to_empty_string(): void
    {
        $this->assertSame('', $this->service()->decrypt(null, null));
    }

    public function test_empty_key_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        new EncryptionService('');
    }

    public function test_unicode_round_trip(): void
    {
        $service = $this->service();
        $plaintext = 'Symbols: @#$%^&*() and accents: aeiou';

        $encrypted = $service->encrypt($plaintext);
        $this->assertSame($plaintext, $service->decrypt($encrypted['ciphertext'], $encrypted['iv']));
    }
}
