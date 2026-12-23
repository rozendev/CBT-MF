<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Single source of truth untuk cakupan ruang/grup akun Proktor (`user_groups`).
 *
 * Aturan:
 * - Role selain `proctor` (`admin`, `guru`) tidak dibatasi grup proktor (`null`).
 * - Akun `proctor` yang memiliki >= 1 grup di `user_groups` dibatasi ketat hanya
 *   pada ujian, peserta, dan perangkat Kiosk milik grup tersebut.
 * - Akun `proctor` tanpa penugasan grup di `user_groups` berlaku sebagai
 *   Pengawas Umum (akses semua ruang/grup) demi kompatibilitas mundur.
 */
final class ProctorScope
{
    /**
     * @return list<array{id:int, name:string}>
     */
    public static function assignedGroups(string $role, int $actorUserId, ?object $db = null): array
    {
        if (RolePolicy::normalize($role) !== RolePolicy::ROLE_PROCTOR || $actorUserId <= 0) {
            return [];
        }

        $db   = $db ?? \Config\Database::connect();
        $rows = $db->table('user_groups')
            ->select('groups.id, groups.name')
            ->join('groups', 'groups.id = user_groups.group_id')
            ->where('user_groups.user_id', $actorUserId)
            ->orderBy('groups.name', 'ASC')
            ->get()
            ->getResultArray();

        $result = [];
        $seen   = [];
        foreach ($rows as $row) {
            $gid = (int) ($row['id'] ?? 0);
            if ($gid <= 0 || isset($seen[$gid])) {
                continue;
            }
            $seen[$gid] = true;
            $result[]   = [
                'id'   => $gid,
                'name' => (string) ($row['name'] ?? ('Grup #' . $gid)),
            ];
        }

        return $result;
    }

    /**
     * Mengembalikan null bila tidak dibatasi grup (admin, guru, atau proctor umum),
     * atau non-empty int[] bila proctor dibatasi ke ruang/grup tertentu.
     *
     * @return list<int>|null
     */
    public static function assignedGroupIds(string $role, int $actorUserId, ?object $db = null): ?array
    {
        $groups = self::assignedGroups($role, $actorUserId, $db);
        if ($groups === []) {
            return null;
        }

        return array_values(array_map(static fn (array $g): int => $g['id'], $groups));
    }

    /**
     * @return list<string>
     */
    public static function assignedGroupNames(string $role, int $actorUserId, ?object $db = null): array
    {
        $groups = self::assignedGroups($role, $actorUserId, $db);
        return array_values(array_map(static fn (array $g): string => $g['name'], $groups));
    }

    /**
     * Cek apakah pengawas boleh mengakses ujian tertentu.
     */
    public static function canAccessTest(string $role, int $actorUserId, int $testId, ?object $db = null): bool
    {
        if ($testId <= 0) {
            return false;
        }

        $groupIds = self::assignedGroupIds($role, $actorUserId, $db);
        if ($groupIds === null) {
            return true;
        }

        $db = $db ?? \Config\Database::connect();

        $linkedToGroup = $db->table('test_groups')
            ->select('test_id')
            ->where('test_id', $testId)
            ->whereIn('group_id', $groupIds)
            ->limit(1)
            ->get()
            ->getRow();

        if ($linkedToGroup !== null) {
            return true;
        }

        // Fallback: ujian yang sudah memiliki attempt dari siswa di grup pengawas.
        $hasScopedAttempt = $db->table('test_attempts')
            ->select('test_attempts.id')
            ->join('user_groups', 'user_groups.user_id = test_attempts.user_id')
            ->where('test_attempts.test_id', $testId)
            ->whereIn('user_groups.group_id', $groupIds)
            ->limit(1)
            ->get()
            ->getRow();

        return $hasScopedAttempt !== null;
    }

    /**
     * Saring daftar test_id untuk Dashboard Proktor.
     * Mengembalikan null bila tidak perlu filter (bukan proctor ter-scope).
     *
     * @param list<int> $testIds
     * @return list<int>|null
     */
    public static function filterTestIds(string $role, int $actorUserId, array $testIds, ?object $db = null): ?array
    {
        $groupIds = self::assignedGroupIds($role, $actorUserId, $db);
        if ($groupIds === null) {
            return null;
        }

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $testIds), static fn (int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return [];
        }

        $db = $db ?? \Config\Database::connect();

        $allowed = [];
        $tgRows  = $db->table('test_groups')
            ->select('test_id')
            ->whereIn('test_id', $cleanIds)
            ->whereIn('group_id', $groupIds)
            ->get()
            ->getResultArray();
        foreach ($tgRows as $row) {
            $tid = (int) ($row['test_id'] ?? 0);
            if ($tid > 0) {
                $allowed[$tid] = true;
            }
        }

        $taRows = $db->table('test_attempts')
            ->select('test_attempts.test_id')
            ->join('user_groups', 'user_groups.user_id = test_attempts.user_id')
            ->whereIn('test_attempts.test_id', $cleanIds)
            ->whereIn('user_groups.group_id', $groupIds)
            ->get()
            ->getResultArray();
        foreach ($taRows as $row) {
            $tid = (int) ($row['test_id'] ?? 0);
            if ($tid > 0) {
                $allowed[$tid] = true;
            }
        }

        return array_values(array_filter($cleanIds, static fn (int $id): bool => isset($allowed[$id])));
    }

    /**
     * Cek apakah siswa target berada di dalam ruang/grup pengawas.
     */
    public static function canAccessStudent(string $role, int $actorUserId, int $studentUserId, ?object $db = null): bool
    {
        if ($studentUserId <= 0) {
            return false;
        }

        $groupIds = self::assignedGroupIds($role, $actorUserId, $db);
        if ($groupIds === null) {
            return true;
        }

        $db  = $db ?? \Config\Database::connect();
        $row = $db->table('user_groups')
            ->select('user_id')
            ->where('user_id', $studentUserId)
            ->whereIn('group_id', $groupIds)
            ->limit(1)
            ->get()
            ->getRow();

        return $row !== null;
    }

    /**
     * Ambil daftar user_id siswa dalam grup tertentu.
     *
     * @param list<int> $groupIds
     * @return list<int>
     */
    public static function studentIdsInGroups(array $groupIds, ?object $db = null): array
    {
        $cleanGroupIds = array_values(array_unique(array_filter(array_map('intval', $groupIds), static fn (int $id): bool => $id > 0)));
        if ($cleanGroupIds === []) {
            return [];
        }

        $db   = $db ?? \Config\Database::connect();
        $rows = $db->table('user_groups')
            ->select('DISTINCT user_groups.user_id', false)
            ->join('users', 'users.id = user_groups.user_id')
            ->whereIn('user_groups.group_id', $cleanGroupIds)
            ->where('users.role', RolePolicy::ROLE_SISWA)
            ->where('users.deleted_at', null)
            ->get()
            ->getResultArray();

        $ids = [];
        foreach ($rows as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid > 0) {
                $ids[] = $uid;
            }
        }

        return $ids;
    }
}
