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
        $this->assertStringContainsString('<details class="tg-card tg-details"', $view);
        $this->assertStringContainsString('Browse all school operations', $view);
        $this->assertStringContainsString('Complete role-scoped module directory', $view);
        $this->assertStringContainsString("route('tagore.cbt.manage')", $view);
        $this->assertStringContainsString('Admissions pipeline & campus visits', $view);
        $this->assertStringContainsString('Events & gallery', $view);
        $this->assertStringContainsString('Academics & learning', $view);
        $this->assertStringContainsString('Students, admissions & growth', $view);
        $this->assertStringContainsString('Finance & workforce', $view);
        $this->assertStringContainsString('Campus & facilities', $view);
        $this->assertStringContainsString('Communication & digital services', $view);
        $this->assertStringContainsString('Governance & intelligence', $view);
        $this->assertStringContainsString('Attendance today', $view);
        $this->assertStringContainsString('Attendance trend', $view);
        $this->assertStringContainsString('Ecosystem hub', $view);
        $this->assertStringContainsString('tg-dashboard-hub', $view);
        $this->assertStringContainsString('tg-dashboard-launch-grid', $view);
        $this->assertStringContainsString('Recent activity', $view);
        $this->assertStringContainsString("route('tagore.students.index')", $view);
        $studentDirectory = File::get(resource_path('views/tagore/students/index.blade.php'));
        $this->assertStringContainsString('Student directory', $studentDirectory);
        $this->assertStringContainsString('Students with dues', $studentDirectory);
        $this->assertStringContainsString('Parent / guardian', $studentDirectory);
        $this->assertStringContainsString('Total assigned', $studentDirectory);
        $this->assertStringContainsString("@if(\$roles->intersect(['OWNER','PRINCIPAL'])->isNotEmpty())", $studentDirectory);
        $this->assertStringContainsString('Open profile', $studentDirectory);
        $studentProfile = File::get(resource_path('views/tagore/child.blade.php'));
        $this->assertStringContainsString('Personal details', $studentProfile);
        $this->assertStringContainsString('Academic placement', $studentProfile);
        $this->assertStringContainsString('Parents & guardians', $studentProfile);
        $this->assertStringContainsString('function students(Request $request): View', File::get(app_path('Http/Controllers/Tagore/DashboardController.php')));
        $this->assertStringContainsString("whereIn('sa.standardLink_id', \$assignedStandardIds)", File::get(app_path('Http/Controllers/Tagore/DashboardController.php')));
        $this->assertStringContainsString("dashboardPanels['recent_activity']", File::get(app_path('Http/Controllers/Tagore/DashboardController.php')));
        $this->assertStringContainsString("DB::table('tagore_payments as p')", File::get(app_path('Http/Controllers/Tagore/DashboardController.php')));
        $this->assertStringContainsString("DB::table('tagore_admission_leads as l')", File::get(app_path('Http/Controllers/Tagore/DashboardController.php')));
        $this->assertStringContainsString('Live school operations', $view);
        $this->assertStringContainsString('Class-wise attendance today', $view);
        $this->assertStringContainsString('Top outstanding fee balances', $view);
        $this->assertStringContainsString('Today\'s timetable', $view);
        $this->assertStringContainsString('Upcoming campus events', $view);
        $this->assertStringContainsString('Transport trips in progress', $view);
        $quickLaunch = strpos($view, 'Ecosystem hub');
        $attendance = strpos($view, 'Class-wise attendance today');
        $this->assertNotFalse($quickLaunch, 'The role-scoped quick-launch module grid must be present.');
        $this->assertNotFalse($attendance, 'The attendance summary must remain present.');
        $this->assertLessThan($attendance, $quickLaunch, 'Quick-launch modules should appear directly after the dashboard KPIs, before analytics.');
        $this->assertStringContainsString("\$roles->intersect(", $view);
    }

    public function test_school_dashboard_module_directory_links_resolve_to_registered_routes(): void
    {
        $routes = [
            'tagore.examinations.index',
            'tagore.attendance.corrections.index',
            'tagore.parity-workflows.index',
            'tagore.transport.index',
            'tagore.gallery.index',
            'tagore.cbt.index',
            'tagore.learning.index',
            'tagore.diary.index',
            'tagore.students.index',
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
            'tagore.hostel.rooms.store',
            'tagore.hostel.allocations.store',
            'tagore.hostel.allocations.checkout',
            'tagore.hostel.roll-call.store',
            'tagore.hostel.outpasses.store',
            'tagore.hostel.outpasses.decision',
            'tagore.hostel.mess.menu',
            'tagore.hostel.mess.attendance',
            'tagore.hostel.laundry.store',
            'tagore.hostel.laundry.update',
            'tagore.hostel.incidents.store',
            'tagore.hostel.incidents.update',
            'tagore.hostel.maintenance.store',
            'tagore.hostel.maintenance.update',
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

    public function test_hostel_module_link_is_role_scoped_not_a_new_global_admin_surface(): void
    {
        $view = File::get(resource_path('views/tagore/dashboard.blade.php'));

        $this->assertStringContainsString("route('tagore.hostel.index')", $view);
        $this->assertStringContainsString("['OWNER','PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE']", $view);
    }
}
