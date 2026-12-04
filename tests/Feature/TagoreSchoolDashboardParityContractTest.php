<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TagoreSchoolDashboardParityContractTest extends TestCase
{
    public function test_school_dashboard_exposes_the_role_scoped_module_directory(): void
    {
        $view = File::get(resource_path('views/tagore/dashboard.blade.php'));

        $this->assertStringContainsString('aria-label="Full school module directory"', $view);
        $this->assertStringContainsString('Academics & learning', $view);
        $this->assertStringContainsString('Students, admissions & growth', $view);
        $this->assertStringContainsString('Finance & workforce', $view);
        $this->assertStringContainsString('Campus & facilities', $view);
        $this->assertStringContainsString('Communication & digital services', $view);
        $this->assertStringContainsString('Governance & intelligence', $view);
        $this->assertStringContainsString("\$roles->intersect(", $view);
    }

    public function test_school_dashboard_module_directory_links_resolve_to_registered_routes(): void
    {
        $routes = [
            'tagore.examinations.index',
            'tagore.cbt.index',
            'tagore.learning.index',
            'tagore.diary.index',
            'tagore.students.promotion.index',
            'tagore.fieldwork.studio',
            'tagore.admissions.index',
            'tagore.crm.index',
            'tagore.crm.telephony.index',
            'tagore.fees.manage',
            'tagore.fees.accounts',
            'tagore.fees.import',
            'tagore.cashier.index',
            'tagore.fees.editor',
            'tagore.payroll.index',
            'tagore.staff.self',
            'tagore.staff.leave',
            'tagore.inventory.index',
            'tagore.transport.index',
            'tagore.operations.index',
            'tagore.hostel.index',
            'tagore.biometric.index',
            'tagore.security.index',
            'tagore.communication.index',
            'tagore.website.index',
            'tagore.documents.index',
            'tagore.support.index',
            'tagore.reports.index',
            'tagore.reports.usage',
            'tagore.platform.index',
            'tagore.performance',
            'tagore.admin',
            'tagore.academic.structure',
        ];

        foreach ($routes as $name) {
            $this->assertTrue(Route::has($name), "Dashboard module link references missing route [{$name}].");
        }
    }

    public function test_hostel_module_link_is_institution_operations_not_a_new_global_admin_surface(): void
    {
        $view = File::get(resource_path('views/tagore/dashboard.blade.php'));

        $this->assertStringContainsString("route('tagore.hostel.index')", $view);
        $this->assertStringContainsString("['OWNER','PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE']", $view);
    }
}
