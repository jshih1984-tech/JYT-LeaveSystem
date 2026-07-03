<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $leaveYear = (int) now()->format('Y');
        $departments = collect(['產品部', '行銷部', '管理部'])->mapWithKeys(
            fn (string $name) => [$name => Department::firstOrCreate(['name' => $name])]
        );

        $leaveTypes = [
            ['name' => '事假', 'code' => 'personal_leave', 'default_hours' => 112, 'display_unit' => 'hour', 'request_unit' => 'hour', 'hours_per_day' => 8, 'min_request_hours' => 0.5],
            ['name' => '婚假', 'code' => 'marriage_leave', 'default_hours' => 0, 'display_unit' => 'day', 'request_unit' => 'day', 'hours_per_day' => 8, 'min_request_hours' => 8],
            ['name' => '喪假', 'code' => 'bereavement_leave', 'default_hours' => 64, 'display_unit' => 'day', 'request_unit' => 'day', 'hours_per_day' => 8, 'min_request_hours' => 8],
            ['name' => '產假', 'code' => 'maternity_leave', 'default_hours' => 448, 'display_unit' => 'day', 'request_unit' => 'day', 'hours_per_day' => 8, 'min_request_hours' => 8],
            ['name' => '產檢假', 'code' => 'prenatal_checkup_leave', 'default_hours' => 56, 'display_unit' => 'hour', 'request_unit' => 'hour', 'hours_per_day' => 8, 'min_request_hours' => 1],
            ['name' => '陪產檢假', 'code' => 'paternity_prenatal_checkup_leave', 'default_hours' => 56, 'display_unit' => 'hour', 'request_unit' => 'hour', 'hours_per_day' => 8, 'min_request_hours' => 1],
            ['name' => '生理假', 'code' => 'menstrual_leave', 'default_hours' => 96, 'display_unit' => 'day', 'request_unit' => 'day', 'hours_per_day' => 8, 'min_request_hours' => 8],
            ['name' => '家庭照顧假', 'code' => 'family_care_leave', 'default_hours' => 56, 'display_unit' => 'hour', 'request_unit' => 'hour', 'hours_per_day' => 8, 'min_request_hours' => 1],
            ['name' => '公假', 'code' => 'official_leave', 'default_hours' => 80, 'display_unit' => 'hour', 'request_unit' => 'hour', 'hours_per_day' => 8, 'min_request_hours' => 0.5],
            ['name' => '特休假', 'code' => 'annual_leave', 'default_hours' => 112, 'display_unit' => 'hour', 'request_unit' => 'both', 'hours_per_day' => 8, 'min_request_hours' => 0.5],
        ];

        foreach ($leaveTypes as $leaveType) {
            LeaveType::updateOrCreate(['code' => $leaveType['code']], $leaveType);
        }

        LeaveType::whereIn('code', [
            'sick_leave',
            'marriage_leave',
            'bereavement_leave',
            'prenatal_checkup_leave',
            'family_care_leave',
        ])->update(['requires_attachment' => true]);

        $employees = [
            ['employee_no' => 'EMP0001', 'name' => '小石', 'username' => 'stone', 'department' => '產品部', 'email' => 'stone@example.com', 'role' => 'employee', 'manager_name' => 'Jarvis', 'seniority_years' => 3.5, 'gender' => 'M'],
            ['employee_no' => 'EMP0002', 'name' => '小朱', 'username' => 'zhu', 'department' => '行銷部', 'email' => 'zhu@example.com', 'role' => 'employee', 'manager_name' => 'Jarvis', 'seniority_years' => 2, 'gender' => 'F'],
            ['employee_no' => 'EMP0003', 'name' => 'Jarvis', 'username' => 'jarvis', 'department' => '管理部', 'email' => 'jarvis@example.com', 'role' => 'manager', 'manager_name' => null, 'seniority_years' => 10, 'gender' => 'M'],
            ['employee_no' => 'EMP0004', 'name' => 'Admin', 'username' => 'admin', 'department' => '管理部', 'email' => 'admin@example.com', 'role' => 'admin', 'manager_name' => null, 'seniority_years' => 18, 'gender' => 'M'],
        ];

        foreach ($employees as $row) {
            $employee = Employee::updateOrCreate(
                ['name' => $row['name']],
                [
                    'email' => $row['email'],
                    'employee_no' => $row['employee_no'],
                    'department_id' => $departments[$row['department']]->id,
                    'department' => $row['department'],
                    'role' => $row['role'],
                    'manager_name' => $row['manager_name'],
                    'seniority_years' => $row['seniority_years'],
                    'gender' => $row['gender'],
                ],
            );

            User::updateOrCreate(
                ['username' => $row['username']],
                [
                    'employee_id' => $employee->id,
                    'password' => Hash::make('1234'),
                    'role' => $row['role'],
                    'is_active' => true,
                ],
            );

            foreach (LeaveType::all() as $leaveType) {
                $hours = $leaveType->code === 'annual_leave'
                    ? $employee->annualLeaveHoursForYear($leaveYear)
                    : LeaveType::defaultHoursFor($row['gender'], $leaveType);
                EmployeeLeaveBalance::firstOrCreate(
                    ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'leave_year' => $leaveYear],
                    ['total_hours' => $hours, 'used_hours' => 0],
                );
            }
        }
    }
}
