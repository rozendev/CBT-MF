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

    /**
     * Admin selalu boleh Eject di Live Proctor.
     * Proktor boleh bila sakelar `allow_proctor_eject` aktif (default ON, ter-scope ruang/grup).
     */
    public static function canEjectInLiveProctor(?string $role, bool $allowProctorEject = true): bool
    {
        $norm = self::normalize($role);
        if ($norm === self::ROLE_ADMIN) {
            return true;
        }
        return $norm === self::ROLE_PROCTOR && $allowProctorEject;
    }

    /**
     * Proktor, Guru (pemilik ujian), dan Admin boleh melepas ban otomatis ujian
     * (`cheat_ban`, `proctor_eject`, reset sesi) di ruang Live Proctor.
     */
    public static function canUnbanExamInLiveProctor(?string $role): bool
    {
        return self::isStaff($role);
    }

    /**
     * Admin selalu boleh Paksa Kumpul langsung.
     * Proktor boleh bila `allow_proctor_force_finish` aktif (default ON).
     * Guru (pemilik ujian) hanya bila `allow_guru_force_finish` aktif (default OFF).
     */
    public static function canForceFinishInLiveProctor(
        ?string $role,
        bool $allowProctorForceFinish = true,
        bool $allowGuruForceFinish = false
    ): bool {
        $norm = self::normalize($role);
        if ($norm === self::ROLE_ADMIN) {
            return true;
        }
        if ($norm === self::ROLE_PROCTOR) {
            return $allowProctorForceFinish;
        }
        if ($norm === self::ROLE_GURU) {
            return $allowGuruForceFinish;
        }
        return false;
    }

    /**
     * Akses menu Suspend & Lock (/proctor/suspend untuk Proktor, /admin/suspend untuk Admin).
     * Proktor mengikuti toggle `allow_proctor_suspend` (default ON, ter-scope ruang/grup).
     */
    public static function canAccessProctorSuspend(?string $role, bool $allowProctorSuspend = true): bool
    {
        $norm = self::normalize($role);
        if ($norm === self::ROLE_ADMIN) {
            return true;
        }
        return $norm === self::ROLE_PROCTOR && $allowProctorSuspend;
    }

    /**
     * Akses menu Perangkat Kiosk Terkunci (/proctor/kiosk/devices untuk Proktor, /admin/kiosk/devices untuk Admin).
     * Proktor mengikuti toggle `allow_proctor_kiosk_unlock` (default ON, ter-scope ruang/grup).
     */
    public static function canAccessProctorKioskDevices(?string $role, bool $allowProctorKioskUnlock = true): bool
    {
        $norm = self::normalize($role);
        if ($norm === self::ROLE_ADMIN) {
            return true;
        }
        return $norm === self::ROLE_PROCTOR && $allowProctorKioskUnlock;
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
                'home_path'                       => self::homePath($role),
                'exempt_student_session_rules'    => self::isExemptFromStudentSessionRules($role),
                'can_access_admin_panel'          => self::canAccessAdminPanel($role),
                'can_access_proctor'              => self::canAccessProctor($role),
                'can_access_student_area'         => self::canAccessStudentArea($role),
                'test_owner_scoped'               => self::isTestOwnerScoped($role),
                'can_eject_in_live_proctor'       => self::canEjectInLiveProctor($role),
                'can_unban_exam_in_live_proctor'  => self::canUnbanExamInLiveProctor($role),
                'can_force_finish_default'        => self::canForceFinishInLiveProctor($role),
                'can_access_proctor_suspend'      => self::canAccessProctorSuspend($role),
                'can_access_proctor_kiosk_unlock' => self::canAccessProctorKioskDevices($role),
                'can_undo_force_finish'           => self::canUndoForceFinish($role),
                'can_report_to_admin'             => self::canReportToAdmin($role),
                'can_receive_proctor_reports'     => self::canReceiveProctorReports($role),
                'can_receive_access_requests'     => self::canReceiveAccessRequests($role),
                'bypasses_anti_cheat'             => self::bypassesAntiCheat($role),
            ];
        }
        return $defs;
    }
}
