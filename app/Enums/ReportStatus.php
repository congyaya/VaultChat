<?php

namespace App\Enums;

// Report workflow states: submission -> triage -> investigation -> resolution.
enum ReportStatus: string
{
    case Submitted = 'submitted';
    case Triage = 'triage';
    case Investigation = 'investigation';
    case Resolved = 'resolved';

    public function allowedNext(): array
    {
        return match ($this) {
            self::Submitted => [self::Triage],
            self::Triage => [self::Investigation, self::Resolved],
            self::Investigation => [self::Resolved],
            self::Resolved => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }
}
