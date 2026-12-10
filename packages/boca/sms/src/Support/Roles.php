<?php

namespace Boca\Sms\Support;

use Boca\Sms\Models\UserRole;

/**
 * technician  = reply, add notes
 * pharmacist  = + bulk send, see full phone numbers
 * manager     = + templates, automations, settings, roles
 */
class Roles
{
    public const ALL = ['technician' => 'Technician', 'pharmacist' => 'Pharmacist', 'manager' => 'Manager'];

    public static function of($user): string
    {
        if (! $user) {
            return 'technician';
        }
        $resolver = config('sms.role_resolver');
        if (is_callable($resolver)) {
            return (string) $resolver($user);
        }
        $managers = array_map('mb_strtolower', (array) config('sms.managers', []));
        foreach (['email', 'name', 'username'] as $field) {
            if (isset($user->{$field}) && in_array(mb_strtolower((string) $user->{$field}), $managers, true)) {
                return 'manager';
            }
        }
        if (method_exists($user, 'hasRole')) { // e.g. spatie/laravel-permission
            if ($user->hasRole('sms-manager')) {
                return 'manager';
            }
            if ($user->hasRole('sms-pharmacist')) {
                return 'pharmacist';
            }
        }

        return UserRole::where('user_id', $user->getAuthIdentifier())->value('role') ?? 'technician';
    }

    public static function canBulk($user): bool
    {
        return in_array(self::of($user), ['pharmacist', 'manager'], true);
    }

    public static function canManage($user): bool
    {
        return self::of($user) === 'manager';
    }

    public static function canSeeFullNumbers($user): bool
    {
        return self::canBulk($user);
    }

    public static function displayName($user): string
    {
        foreach (['name', 'full_name', 'username', 'email'] as $f) {
            if (! empty($user->{$f})) {
                return (string) $user->{$f};
            }
        }

        return 'User #'.$user->getAuthIdentifier();
    }

    public static function firstName($user): string
    {
        return explode(' ', self::displayName($user))[0];
    }
}
