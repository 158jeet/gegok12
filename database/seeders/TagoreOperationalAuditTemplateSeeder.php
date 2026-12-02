<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TagoreOperationalAuditTemplateSeeder extends Seeder
{
    public function run(): void
    {
        if (!DB::getSchemaBuilder()->hasTable('tagore_operational_audit_templates')) {
            return;
        }

        $now = now();
        $definitions = [
            ['OWNER_DAILY', 'OWNER', 'Owner — daily group assurance', ['group_portfolio_review'=>'Review institution exceptions and unresolved risks', 'fee_collection_review'=>'Review group collections, arrears and reconciliation exceptions', 'staffing_exceptions_review'=>'Review staffing, attendance and approval exceptions', 'priority_alert_review'=>'Review and assign all critical and high priority alerts', 'backup_freshness_review'=>'Confirm the latest backup and recovery evidence']],
            ['PRINCIPAL_DAILY', 'PRINCIPAL', 'Principal — daily campus assurance', ['attendance_exceptions'=>'Review student and staff attendance exceptions', 'class_coverage'=>'Confirm every scheduled class has teacher coverage', 'student_safety'=>'Review safety, discipline and safeguarding incidents', 'admissions_followup'=>'Review pending admissions and parent follow-ups', 'fee_arrears_review'=>'Review high-risk fee arrears and approved concessions']],
            ['COORDINATOR_DAILY', 'COORDINATOR', 'Coordinator — daily academic assurance', ['timetable_coverage'=>'Confirm timetable and substitution coverage', 'lesson_plan_review'=>'Review teacher lesson-plan completion', 'homework_review'=>'Review homework assignment and checking completion', 'student_followup'=>'Review absent and academically at-risk students']],
            ['TEACHER_DAILY', 'TEACHER', 'Teacher — daily teaching assurance', ['attendance_submitted'=>'Submit attendance for assigned classes', 'lesson_plan_submitted'=>'Record the lesson delivered against the plan', 'homework_assigned'=>'Record homework and checking status', 'syllabus_progress'=>'Update syllabus progress and learning gaps', 'student_followup'=>'Record follow-up for absent or at-risk students']],
            ['CASHIER_DAILY', 'CASHIER', 'Cashier — daily collection assurance', ['receipt_reconciliation'=>'Reconcile receipts against the fee collection ledger', 'cashbook_balance'=>'Confirm cashbook and payment-mode closing balances', 'pending_dues_followup'=>'Record follow-up on pending and partial dues', 'discount_approval_review'=>'Confirm every discount has the required approval', 'deposit_confirmation'=>'Record bank or payment-gateway deposit confirmation']],
            ['ACCOUNTS_DAILY', 'ACCOUNTS', 'Accounts — daily financial assurance', ['bank_reconciliation'=>'Review bank and payment-gateway reconciliation', 'fee_receivables_review'=>'Review fee receivables and unmatched receipts', 'expense_voucher_review'=>'Review expense vouchers and supporting approvals', 'payroll_reconciliation'=>'Review payroll inputs and variance exceptions', 'statutory_due_review'=>'Review upcoming statutory and vendor obligations']],
            ['HR_DAILY', 'HR', 'HR — daily people assurance', ['staff_attendance_review'=>'Review staff attendance and biometric exceptions', 'leave_queue_review'=>'Review leave requests and pending approvals', 'staff_document_review'=>'Review expiring staff documents and qualifications', 'payroll_inputs_review'=>'Confirm attendance and leave inputs for payroll']],
            ['HOSTEL_SUPERINTENDENT_DAILY', 'HOSTEL_SUPERINTENDENT', 'Hostel Superintendent — daily hostel assurance', ['hostel_roll_call'=>'Confirm resident roll call and unexplained absences', 'occupancy_room_check'=>'Review room occupancy and room inspection exceptions', 'hygiene_inspection'=>'Record sanitation, water and common-area checks', 'food_quality_review'=>'Review food quality and student feedback', 'laundry_grievance_review'=>'Review laundry, complaints and student welfare follow-ups']],
            ['WARDEN_DAILY', 'WARDEN', 'Warden — daily resident safety assurance', ['night_roll_call'=>'Confirm night roll call and late returns', 'student_safety_check'=>'Record student safety and wellbeing checks', 'room_inspection'=>'Record room and facility inspection exceptions', 'complaint_followup'=>'Close or escalate resident complaints']],
            ['MESS_INCHARGE_DAILY', 'MESS_INCHARGE', 'Mess Incharge — daily mess assurance', ['meal_menu_compliance'=>'Confirm meals served against the approved menu', 'food_stock_reconciliation'=>'Reconcile food stock and consumption', 'food_quality_hygiene'=>'Record food quality and kitchen hygiene checks', 'wastage_review'=>'Record food wastage and corrective action', 'mess_material_review'=>'Review pending mess material and purchase requirements']],
            ['TRANSPORT_INCHARGE_DAILY', 'TRANSPORT_INCHARGE', 'Transport Incharge — daily transport assurance', ['vehicle_pre_trip_inspection'=>'Confirm pre-trip vehicle safety checks', 'driver_document_review'=>'Review driver licence and document validity', 'route_gps_review'=>'Review route adherence and GPS exceptions', 'boarding_reconciliation'=>'Reconcile student boarding and deboarding', 'maintenance_followup'=>'Review vehicle maintenance and breakdown follow-up']],
            ['TRANSPORT_VEHICLE_DAILY', 'TRANSPORT_INCHARGE', 'Transport Incharge — vehicle safety assurance', ['vehicle_pre_trip_inspection'=>'Confirm vehicle pre-trip safety inspection', 'registration_fitness_insurance'=>'Verify registration, fitness and insurance validity', 'driver_licence_check'=>'Verify assigned driver licence validity', 'maintenance_followup'=>'Review vehicle maintenance and breakdown follow-up']],
        ];
        $scopeTypes = [
            'HOSTEL_SUPERINTENDENT_DAILY' => 'HOSTEL',
            'WARDEN_DAILY' => 'ROOM',
            'MESS_INCHARGE_DAILY' => 'HOSTEL',
            'TRANSPORT_INCHARGE_DAILY' => 'TRANSPORT',
            'TRANSPORT_VEHICLE_DAILY' => 'VEHICLE',
        ];

        foreach ($definitions as [$code, $roleCode, $title, $controls]) {
            $scopeType = $scopeTypes[$code] ?? 'INSTITUTION';
            $existing = DB::table('tagore_operational_audit_templates')
                ->whereNull('institution_id')
                ->where('template_code', $code)
                ->where('version', 1)
                ->first();

            if ($existing) {
                if ($existing->created_by === null && (string) $existing->scope_type === 'INSTITUTION') {
                    DB::table('tagore_operational_audit_templates')->where('id', $existing->id)->update([
                        'scope_type' => $scopeType,
                        'updated_at' => $now,
                    ]);
                }
                continue;
            }

            $controlDefinitions = [];
            foreach ($controls as $key => $label) {
                $controlDefinitions[] = [
                    'key' => $key,
                    'label' => $label,
                    'evidence_class' => 'C',
                    'required' => true,
                ];
            }

            DB::table('tagore_operational_audit_templates')->insert([
                'institution_id' => null,
                'template_code' => $code,
                'version' => 1,
                'title' => $title,
                'role_code' => $roleCode,
                'scope_type' => $scopeType,
                'cadence' => 'daily',
                'schedule_json' => json_encode(['due_time' => '17:00'], JSON_THROW_ON_ERROR),
                'controls_json' => json_encode($controlDefinitions, JSON_THROW_ON_ERROR),
                'status' => 'active',
                'effective_from' => $now->toDateString(),
                'effective_until' => null,
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}