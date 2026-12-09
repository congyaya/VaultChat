<?php

namespace VaultChat\UnitTests;

use App\Services\Compliance\ContactMaskingService;

// Cross-department contact masking. Pure presentation logic, no DB.
class ContactMaskingServiceTest extends TestCase
{
    private ContactMaskingService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ContactMaskingService();
    }

    public function test_email_is_redacted(): void
    {
        $masked = $this->service->mask('Reach me at jane.doe@example.com please.');
        $this->assertStringNotContainsString('jane.doe@example.com', $masked);
        $this->assertStringContainsString('[redacted-email]', $masked);
    }

    public function test_phone_number_is_redacted(): void
    {
        $masked = $this->service->mask('Call my desk line 555-0142 today.');
        $this->assertStringNotContainsString('555-0142', $masked);
        $this->assertStringContainsString('[redacted-phone]', $masked);
    }

    public function test_short_digit_runs_are_not_treated_as_phone(): void
    {
        $masked = $this->service->mask('Room 42 at 9am.');
        $this->assertSame('Room 42 at 9am.', $masked);
    }

    public function test_masking_applies_across_departments(): void
    {
        $this->assertTrue($this->service->shouldMask(1, 2));
    }

    public function test_masking_does_not_apply_within_same_department(): void
    {
        $this->assertFalse($this->service->shouldMask(3, 3));
    }

    public function test_missing_department_context_masks_defensively(): void
    {
        $this->assertTrue($this->service->shouldMask(null, 2));
        $this->assertTrue($this->service->shouldMask(1, null));
    }
}
