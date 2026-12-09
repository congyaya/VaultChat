<?php

namespace App\Enums;

// Message content types.
enum MessageType: string
{
    case Text = 'text';
    case Image = 'image';
    case Voice = 'voice';
    case File = 'file';
    case System = 'system';
    case Notification = 'notification';
    case TaskCard = 'task_card';

    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }

    /**
     * Content types a client is allowed to submit directly. The privileged
     * types (system, notification, task_card) are created only by server-side
     * services and must never be accepted from a client payload.
     *
     * @return array<int, self>
     */
    public static function userAuthored(): array
    {
        return [self::Text, self::Image, self::Voice, self::File];
    }

    /**
     * @return array<int, string>
     */
    public static function userAuthoredValues(): array
    {
        return array_map(fn (self $t) => $t->value, self::userAuthored());
    }

    /**
     * Whether this type may originate from a client-submitted message.
     */
    public function isUserAuthored(): bool
    {
        return in_array($this, self::userAuthored(), true);
    }
}
