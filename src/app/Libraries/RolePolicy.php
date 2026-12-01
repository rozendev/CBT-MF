<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Single source of truth for role capabilities and routing across Web, API,
 * Filters, and StateRegistry AX introspection.
 */
final class RolePolicy
{
    public const ROLE_ADMIN   = 'admin';
    public const ROLE_GURU    = 'guru';
    public const ROLE_PROCTOR = 'proctor';
    public const ROLE_SISWA   = 'siswa';

    public const ALL_ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_GURU,
        self::ROLE_PROCTOR,
        self::ROLE_SISWA,
    ];

    public const STAFF_ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_GURU,
        self::ROLE_PROCTOR,
    ];

    public static function normalize(?string $role): string
    {
        return strtolower(trim((string) $role));
    }

    public static function isValid(?string $role): bool
    {
        return in_array(self::normalize($role), self::ALL_ROLES, true);
    }

    public static function homePath(?string $role): string
    {
        return match (self::normalize($role)) {
            self::ROLE_ADMIN, self::ROLE_GURU => '/admin/dashboard',
            self::ROLE_PROCTOR                => '/proctor',
            default                           => '/student/dashboard',
        };
    }

    public static function isStaff(?string $role): bool
    {
        return in_array(self::normalize($role), self::STAFF_ROLES, true);
    }

    public static function isExemptFromStudentSessionRules(?string $role): bool
    {
        return self::isStaff($role);
    }

    public static function canAccessAdminPanel(?string $role): bool
    {
        return in_array(self::normalize($role), [self::ROLE_ADMIN, self::ROLE_GURU], true);
    }

    public static function canAccessProctor(?string $role): bool
    {
        return self::isStaff($role);
    }

    public static function canAccessStudentArea(?string $role): bool
    {
        return in_array(self::normalize($role), [self::ROLE_SISWA, self::ROLE_ADMIN, self::ROLE_GURU], true);
    }

    public static function isTestOwnerScoped(?string $role): bool
    {
        return self::normalize($role) === self::ROLE_GURU;
    }

    public static function canEjectInLiveProctor(?string $role): bool
    {
        return self::normalize($role) === self::ROLE_ADMIN;
    }

    /**
     * Proktor, Guru (pemilik ujian), dan Admin boleh melepas ban otomatis ujian
     * (`cheat_ban`, `proctor_eject`, reset sesi) di ruang Live Proctor.
     * Ban manual akun (`account_ban`) dan ban perangkat EXAMBRO (`device_ban_eject`)
     * tetap khusus Admin.
     */
    public static function canUnbanExamInLiveProctor(?string $role): bool
    {
        return self::isStaff($role);
    }

    /**
     * Admin & Guru (pemilik ujian) boleh Paksa Kumpul langsung.
     * Proktor hanya bila sakelar opt-in `allow_proctor_force_finish` aktif di Pengaturan Admin.
     */
    public static function canForceFinishInLiveProctor(?string $role, bool $allowProctorForceFinish = false): bool
    {
        $norm = self::normalize($role);
        if ($norm === self::ROLE_ADMIN || $norm === self::ROLE_GURU) {
            return true;
        }
        return $norm === self::ROLE_PROCTOR && $allowProctorForceFinish;
    }

    /** Hanya Admin yang boleh membuka kembali (Undo) attempt hasil Paksa Kumpul. */
    public static function canUndoForceFinish(?string $role): bool
    {
        return self::normalize($role) === self::ROLE_ADMIN;
    }

    public static function canReportToAdmin(?string $role): bool
    {
        return in_array(self::normalize($role), [self::ROLE_GURU, self::ROLE_PROCTOR], true);
    }

    public static function canReceiveProctorReports(?string $role): bool
    {
        return self::normalize($role) === self::ROLE_ADMIN;
    }

    public static function canReceiveAccessRequests(?string $role): bool
    {
        return in_array(self::normalize($role), [self::ROLE_ADMIN, self::ROLE_GURU], true);
    }

    public static function bypassesAntiCheat(?string $role): bool
    {
        return self::normalize($role) === self::ROLE_ADMIN;
    }

    /**
     * Declarative matrix exported to StateRegistry and `states:check --json`.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function allDefinitions(): array
    {
        $defs = [];
        foreach (self::ALL_ROLES as $role) {
            $defs[$role] = [
                'home_path'                    => self::homePath($role),
                'exempt_student_session_rules' => self::isExemptFromStudentSessionRules($role),
                'can_access_admin_panel'       => self::canAccessAdminPanel($role),
                'can_access_proctor'           => self::canAccessProctor($role),
                'can_access_student_area'      => self::canAccessStudentArea($role),
                'test_owner_scoped'            => self::isTestOwnerScoped($role),
                'can_eject_in_live_proctor'    => self::canEjectInLiveProctor($role),
                'can_unban_exam_in_live_proctor' => self::canUnbanExamInLiveProctor($role),
                'can_force_finish_default'     => self::canForceFinishInLiveProctor($role, false),
                'can_undo_force_finish'        => self::canUndoForceFinish($role),
                'can_report_to_admin'          => self::canReportToAdmin($role),
                'can_receive_proctor_reports'  => self::canReceiveProctorReports($role),
                'can_receive_access_requests'  => self::canReceiveAccessRequests($role),
                'bypasses_anti_cheat'          => self::bypassesAntiCheat($role),
            ];
        }
        return $defs;
    }
}
