<?php

namespace App\Enums;

// Application roles governing org/department/channel scope.
enum RoleEnum: string
{
    case SuperAdmin = 'super_admin';
    case DepartmentAdmin = 'department_admin';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::DepartmentAdmin => 'Department Admin',
            self::Member => 'Member',
        };
    }

    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}
