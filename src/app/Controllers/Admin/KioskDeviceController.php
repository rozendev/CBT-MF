<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\DeviceBan;
use App\Libraries\ProctorScope;
use App\Libraries\RolePolicy;
use App\Models\KioskBannedDeviceModel;
use App\Models\SettingModel;

/**
 * Daftar perangkat yang diblokir dari menjalankan aplikasi ujian, dan tombol
 * untuk membukanya.
 *
 * Dapat diakses Admin selalu, atau Proktor bila `allow_proctor_kiosk_unlock`
 * aktif (ter-scope ke siswa di ruang/grup proktor bila `last_user_id` tercatat).
 */
class KioskDeviceController extends BaseController
{
    private function currentActorRole(): string
    {
        return RolePolicy::normalize((string) (session('role') ?? ''));
    }

    private function currentActorId(): int
    {
        return (int) (session('user_id') ?? 0);
    }

    private function guardKioskDeviceAccess(bool $json = false)
    {
        $role  = $this->currentActorRole();
        $allow = (bool) (new SettingModel())->getValue('allow_proctor_kiosk_unlock', true);
        if (RolePolicy::canAccessProctorKioskDevices($role, $allow)) {
            return null;
        }

        $msg = 'Akses buka kunci perangkat Kiosk tidak aktif untuk peran Anda. Aktifkan di Pengaturan Keamanan Admin.';
        if ($json || $this->request->isAJAX()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => $msg]);
        }

        return redirect()->to(RolePolicy::homePath($role))->with('error', $msg);
    }

    public function index()
    {
        if ($deny = $this->guardKioskDeviceAccess()) {
            return $deny;
        }

        $role            = $this->currentActorRole();
        $actorId         = $this->currentActorId();
        $allowedGroupIds = ProctorScope::assignedGroupIds($role, $actorId);
        $scopeGroupNames = ProctorScope::assignedGroupNames($role, $actorId);
        $devices         = (new KioskBannedDeviceModel())->allActive();

        // Jika proktor ter-scope ke grup/ruang tertentu, tampilkan hanya perangkat milik
        // siswa dalam ruangnya atau perangkat bergilir tanpa catatan last_user_id.
        if ($allowedGroupIds !== null) {
            $scopedStudentSet = array_flip(ProctorScope::studentIdsInGroups($allowedGroupIds));
            $devices          = array_values(array_filter(
                $devices,
                static function ($device) use ($scopedStudentSet): bool {
                    $lastUid = $device->last_user_id !== null ? (int) $device->last_user_id : 0;
                    return $lastUid <= 0 || isset($scopedStudentSet[$lastUid]);
                }
            ));
        }

        // Nama pengunci dilengkapi supaya pengawas tahu harus bertanya kepada
        // siapa, bukan sekadar melihat angka id.
        $db = \Config\Database::connect();
        foreach ($devices as $device) {
            $device->banned_by_name = $this->userLabel($db, (int) $device->banned_by);
            $device->last_user_name = $device->last_user_id !== null
                ? $this->userLabel($db, (int) $device->last_user_id)
                : '—';
        }

        $isProctor = ($role === RolePolicy::ROLE_PROCTOR);

        return view('admin/kiosk/devices', [
            'title'           => 'Perangkat Terkunci',
            'devices'         => $devices,
            'layout'          => $isProctor ? 'layouts/proctor' : 'layouts/admin',
            'unlockUrl'       => $isProctor ? base_url('/proctor/kiosk/devices/unlock') : base_url('/admin/kiosk/devices/unlock'),
            'backUrl'         => $isProctor ? base_url('/proctor') : base_url('/admin/kiosk/live'),
            'backLabel'       => $isProctor ? 'Dashboard Pengawas' : 'Monitoring Kiosk',
            'scopeGroupNames' => $scopeGroupNames,
        ]);
    }

    public function unlock()
    {
        if ($deny = $this->guardKioskDeviceAccess(true)) {
            return $deny;
        }

        $body = $this->request->getJSON(true);
        if (!is_array($body)) {
            $body = $this->request->getPost();
        }

        $deviceId = (string) ($body['device_id'] ?? '');
        $role     = $this->currentActorRole();
        $actorId  = $this->currentActorId();

        // Guard scope ruang proktor bila perangkat tercatat terakhir dipakai siswa tertentu.
        if ($role === RolePolicy::ROLE_PROCTOR && $deviceId !== '') {
            $row = (new KioskBannedDeviceModel())->activeFor($deviceId);
            if ($row !== null && $row->last_user_id !== null && (int) $row->last_user_id > 0) {
                if (!ProctorScope::canAccessStudent($role, $actorId, (int) $row->last_user_id)) {
                    return $this->response->setStatusCode(403)->setJSON([
                        'status'  => 'error',
                        'message' => 'Perangkat ini terakhir digunakan siswa di luar ruang/grup yang Anda awasi.',
                    ]);
                }
            }
        }

        $result = DeviceBan::unlock($deviceId, $actorId);

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 400)
            ->setJSON([
                'status'  => $result['ok'] ? 'success' : 'error',
                'message' => $result['message'],
            ]);
    }

    private function userLabel($db, int $userId): string
    {
        $row = $db->table('users')
            ->select('username, firstname, lastname')
            ->where('id', $userId)
            ->get()
            ->getRow();

        if ($row === null) {
            return 'user #' . $userId;
        }

        return trim($row->firstname . ' ' . $row->lastname) . ' (' . $row->username . ')';
    }
}
