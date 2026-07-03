<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class SqliteLeaveDataSeeder extends Seeder
{
    private const LEAVE_TYPE_CODES = [
        '事假' => 'personal_leave',
        '病假' => 'sick_leave',
        '婚假' => 'marriage_leave',
        '喪假' => 'bereavement_leave',
        '產假' => 'maternity_leave',
        '產檢假' => 'prenatal_checkup_leave',
        '陪產檢假' => 'paternity_prenatal_checkup_leave',
        '生理假' => 'menstrual_leave',
        '家庭照顧假' => 'family_care_leave',
        '公假' => 'official_leave',
        '特休假' => 'annual_leave',
    ];

    private const LEAVE_TYPE_RULES = [
        'personal_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 0.5, 'requires_attachment' => false],
        'sick_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 0.5, 'requires_attachment' => true],
        'marriage_leave' => ['display_unit' => 'day', 'request_unit' => 'day', 'min_request_hours' => 8, 'requires_attachment' => true],
        'bereavement_leave' => ['display_unit' => 'day', 'request_unit' => 'day', 'min_request_hours' => 8, 'requires_attachment' => true],
        'maternity_leave' => ['display_unit' => 'day', 'request_unit' => 'day', 'min_request_hours' => 8, 'requires_attachment' => false],
        'prenatal_checkup_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 1, 'requires_attachment' => true],
        'paternity_prenatal_checkup_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 1, 'requires_attachment' => false],
        'menstrual_leave' => ['display_unit' => 'day', 'request_unit' => 'day', 'min_request_hours' => 8, 'requires_attachment' => false],
        'family_care_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 1, 'requires_attachment' => true],
        'official_leave' => ['display_unit' => 'hour', 'request_unit' => 'hour', 'min_request_hours' => 0.5, 'requires_attachment' => false],
        'annual_leave' => ['display_unit' => 'hour', 'request_unit' => 'both', 'min_request_hours' => 0.5, 'requires_attachment' => false],
    ];

    public function run(): void
    {
        $jsonPath = storage_path('app/sqlite_leave_data.json');
        if (!is_file($jsonPath)) {
            throw new RuntimeException("Import JSON not found: {$jsonPath}. Run export_sqlite_leave_data.py first.");
        }

        $data = json_decode(file_get_contents($jsonPath), true, flags: JSON_THROW_ON_ERROR);
        $leaveYear = (int) now()->format('Y');

        $this->clearExistingData();
        $this->importDepartments($data['departments'] ?? []);
        $this->importLeaveTypes($data['leave_types'] ?? []);
        $this->importEmployeesAndUsers($data['employees'] ?? []);
        $this->importLeaveBalances($data['leave_balances'] ?? [], $leaveYear);
    }

    private function clearExistingData(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';
        DB::statement($isSqlite ? 'PRAGMA foreign_keys = OFF' : 'SET FOREIGN_KEY_CHECKS=0');

        foreach ([
            'personal_access_tokens',
            'mail_notifications',
            'approval_logs',
            'leave_request_approvals',
            'leave_request_attachments',
            'leave_requests',
            'employee_leave_balances',
            'users',
            'employees',
            'departments',
            'leave_types',
        ] as $table) {
            if ($isSqlite) {
                DB::table($table)->delete();
                DB::statement("DELETE FROM sqlite_sequence WHERE name = '{$table}'");
            } else {
                DB::table($table)->truncate();
            }
        }

        DB::statement($isSqlite ? 'PRAGMA foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS=1');
    }

    private function importDepartments(array $departments): void
    {
        foreach ($departments as $row) {
            Department::create(['name' => $row['name'] ?: '未分類']);
        }
    }

    private function importLeaveTypes(array $rows): void
    {
        foreach ($rows as $row) {
            $code = self::LEAVE_TYPE_CODES[$row['name']] ?? null;
            if (!$code) {
                continue;
            }
            $rules = self::LEAVE_TYPE_RULES[$code];
            LeaveType::create([
                'name' => $row['name'],
                'code' => $code,
                'default_hours' => (float) $row['total_hours'],
                'display_unit' => $rules['display_unit'],
                'request_unit' => $rules['request_unit'],
                'hours_per_day' => 8,
                'min_request_hours' => $rules['min_request_hours'],
                'requires_attachment' => $rules['requires_attachment'],
                'is_active' => (bool) $row['is_active'],
            ]);
        }
    }

    private function importEmployeesAndUsers(array $employees): void
    {
        foreach ($employees as $row) {
            $department = Department::firstOrCreate(['name' => $row['department'] ?: '未分類']);
            $employee = Employee::create([
                'employee_no' => $row['employee_no'],
                'name' => $row['name'],
                'email' => $row['email'],
                'department_id' => $department->id,
                'department' => $department->name,
                'role' => $row['role'] ?: 'employee',
                'manager_name' => $row['manager_name'] ?: null,
                'actual_approver_name' => $row['actual_approver_name'] ?? ($row['manager_name'] ?: null),
                'secondary_approver_name' => $row['secondary_approver_name'] ?? null,
                'hire_date' => $row['hire_date'] ?: null,
                'leave_date' => $row['leave_date'] ?: null,
                'employment_status' => $row['employment_status'] ?: 'active',
                'seniority_years' => (float) $row['seniority_years'],
                'gender' => $row['gender'] ?: '未填寫',
            ]);

            User::create([
                'username' => strtolower((string) $row['employee_no']),
                'password' => Hash::make('1234'),
                'employee_id' => $employee->id,
                'role' => $employee->role,
                'is_active' => $employee->employment_status === 'active',
            ]);
        }
    }

    private function importLeaveBalances(array $rows, int $leaveYear): void
    {
        foreach ($rows as $row) {
            $employee = Employee::where('employee_no', $row['employee_no'])->first();
            $leaveType = LeaveType::where('code', self::LEAVE_TYPE_CODES[$row['leave_type']] ?? '')->first();
            if (!$employee || !$leaveType) {
                continue;
            }

            EmployeeLeaveBalance::create([
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'leave_year' => $leaveYear,
                'total_hours' => (float) $row['total_hours'],
                'used_hours' => (float) $row['used_hours'],
            ]);
        }
    }
}
