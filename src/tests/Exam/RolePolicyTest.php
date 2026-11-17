<?php

declare(strict_types=1);

namespace Tests\Exam;

use App\Libraries\RolePolicy;
use App\Libraries\StateRegistry;
use PHPUnit\Framework\TestCase;

final class RolePolicyTest extends TestCase
{
    public function testStaffAndExemptionPoliciesCoverProctorCorrectly(): void
    {
        $this->assertTrue(RolePolicy::isValid('admin'));
        $this->assertTrue(RolePolicy::isValid('guru'));
        $this->assertTrue(RolePolicy::isValid('proctor'));
        $this->assertTrue(RolePolicy::isValid('siswa'));
        $this->assertFalse(RolePolicy::isValid('superadmin'));

        $this->assertSame('/admin/dashboard', RolePolicy::homePath('admin'));
        $this->assertSame('/admin/dashboard', RolePolicy::homePath('guru'));
        $this->assertSame('/proctor', RolePolicy::homePath('proctor'));
        $this->assertSame('/student/dashboard', RolePolicy::homePath('siswa'));

        foreach (['admin', 'guru', 'proctor'] as $staff) {
            $this->assertTrue(RolePolicy::isStaff($staff));
            $this->assertTrue(RolePolicy::isExemptFromStudentSessionRules($staff));
            $this->assertTrue(RolePolicy::canAccessProctor($staff));
        }

        $this->assertFalse(RolePolicy::isStaff('siswa'));
        $this->assertFalse(RolePolicy::isExemptFromStudentSessionRules('siswa'));
        $this->assertFalse(RolePolicy::canAccessProctor('siswa'));
    }

    public function testProctorCapabilitiesAreStrictlyLeastPrivilege(): void
    {
        $this->assertFalse(RolePolicy::canAccessAdminPanel('proctor'));
        $this->assertFalse(RolePolicy::canAccessStudentArea('proctor'));
        $this->assertFalse(RolePolicy::isTestOwnerScoped('proctor'));
        $this->assertFalse(RolePolicy::canEjectInLiveProctor('proctor'));
        $this->assertTrue(RolePolicy::canReportToAdmin('proctor'));
        $this->assertFalse(RolePolicy::canReceiveProctorReports('proctor'));
        $this->assertFalse(RolePolicy::canReceiveAccessRequests('proctor'));
        $this->assertFalse(RolePolicy::bypassesAntiCheat('proctor'));

        $this->assertTrue(RolePolicy::canAccessAdminPanel('admin'));
        $this->assertTrue(RolePolicy::canEjectInLiveProctor('admin'));
        $this->assertFalse(RolePolicy::canReportToAdmin('admin'));
        $this->assertTrue(RolePolicy::canReceiveProctorReports('admin'));
        $this->assertTrue(RolePolicy::canReceiveAccessRequests('admin'));

        $this->assertTrue(RolePolicy::canAccessAdminPanel('guru'));
        $this->assertTrue(RolePolicy::isTestOwnerScoped('guru'));
        $this->assertFalse(RolePolicy::canEjectInLiveProctor('guru'));
        $this->assertTrue(RolePolicy::canReportToAdmin('guru'));
        $this->assertFalse(RolePolicy::canReceiveProctorReports('guru'));
        $this->assertTrue(RolePolicy::canReceiveAccessRequests('guru'));
    }

    public function testStateRegistryMatchesRolePolicyMatrix(): void
    {
        $consistency = StateRegistry::verifyConsistency();
        $this->assertTrue($consistency['ok'], implode('; ', $consistency['errors']));

        $defs = StateRegistry::definitions();
        $this->assertSame(
            RolePolicy::ALL_ROLES,
            array_keys($defs['proctor_role_policy']['states'])
        );
    }
}
