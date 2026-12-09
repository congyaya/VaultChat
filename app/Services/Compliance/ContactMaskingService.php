<?php

namespace App\Services\Compliance;

// Redacts personal phone numbers and external email addresses from message
// display when a conversation crosses department boundaries. Masking is applied
// at presentation only; stored content is never destructively altered.
class ContactMaskingService
{
    // Candidate matcher for phone-like runs. Kept deliberately loose (a 7-digit
    // number such as "555-0142" spans only 8 characters); the digit-count guard
    // in mask() makes the authoritative >=7-digit decision and rejects short runs.
    private const PHONE_PATTERN = '/(?<!\d)(\+?\d[\d\s().-]{5,}\d)(?!\d)/';
    private const EMAIL_PATTERN = '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/';

    /**
     * Mask phone numbers and emails in the given text.
     */
    public function mask(string $text): string
    {
        $masked = preg_replace_callback(self::EMAIL_PATTERN, function ($m) {
            return $this->maskEmail($m[0]);
        }, $text);

        $masked = preg_replace_callback(self::PHONE_PATTERN, function ($m) {
            $digits = preg_replace('/\D/', '', $m[0]);

            // Only treat sequences of 7+ digits as phone numbers.
            return strlen((string) $digits) >= 7 ? '[redacted-phone]' : $m[0];
        }, (string) $masked);

        return (string) $masked;
    }

    /**
     * Decide whether masking applies for a viewer relative to a sender, based
     * on whether they belong to different departments.
     */
    public function shouldMask(?int $viewerDepartmentId, ?int $senderDepartmentId): bool
    {
        if ($viewerDepartmentId === null || $senderDepartmentId === null) {
            return true; // missing department context -> err on the safe side
        }

        return $viewerDepartmentId !== $senderDepartmentId;
    }

    private function maskEmail(string $email): string
    {
        return '[redacted-email]';
    }
}
