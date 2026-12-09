<?php

namespace App\Enums;

// Task collaboration state machine. Transitions are validated in TaskService.
enum TaskStatus: string
{
    case Requested = 'requested';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case Delivered = 'delivered';
    case Confirmed = 'confirmed';   // terminal (success)
    case Declined = 'declined';     // terminal
    case Disputed = 'disputed';
    case Resolved = 'resolved';     // terminal (after dispute)

    /**
     * Allowed transitions out of each state.
     *
     * @return array<int, self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Requested => [self::Accepted, self::Declined],
            self::Accepted => [self::InProgress, self::Delivered, self::Disputed],
            self::InProgress => [self::Delivered, self::Disputed],
            self::Delivered => [self::Confirmed, self::Disputed],
            self::Disputed => [self::Resolved],
            self::Confirmed, self::Declined, self::Resolved => [],
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Confirmed, self::Declined, self::Resolved], true);
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }
}
