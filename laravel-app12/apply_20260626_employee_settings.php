<?php

use App\Models\Employee;
use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$apply = in_array('--apply', $argv, true);
$now = now();

function departmentId(string $name, bool $apply)
{
    $id = DB::table('departments')->where('name', $name)->value('id');
    if ($id || !$apply) {
        return $id;
    }

    return DB::table('departments')->insertGetId([
        'name' => $name,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function employeeByNo(string $employeeNo)
{
    return DB::table('employees')
        ->whereRaw('LOWER(employee_no) = LOWER(?)', [$employeeNo])
        ->first();
}

function showChange(string $label, $before, $after): void
{
    if ((string) $before !== (string) $after) {
        echo "  {$label}: {$before} -> {$after}" . PHP_EOL;
    }
}

$departmentByName = [
    '孫敬桓' => '總經理',
    '江俞臻' => '管理部',
    '王憲樟' => '工程部',
    '鄭宇玲' => '工程部',
    '駱啟銘' => '製造部',
    '蔡雅雲' => '工程部',
    '包國沅' => '海外工程部',
    '羅佳寧' => '海外工程部',
];

$manufacturingEmployees = [
    'AJ009', 'AJ015', 'AJ028', 'AJ058', 'AJ073', 'AJ085', 'AJ091', 'AJ095',
    'AJ111', 'AJ114', 'AJ133', 'AJ136', 'AJ142', 'AJ143', 'AJ147', 'AJ152',
    'AJ153', 'AJ154', 'AJ155', 'AJ157', 'AJ158', 'AJ159', 'AJ160', 'AJ161',
    'AJ165',
];

$roleByEmployeeNo = [
    'JYTAdmin' => 'admin',
    'AJ002' => 'General Manager',
    'AJ003' => 'manager',
    'AJ004' => 'manager',
    'AJ009' => 'manager',
    'AJ045' => 'manager',
    'AJ048' => 'Deputy Manager',
    'AJ013' => 'Deputy Manager',
];

$managerByDepartment = [
    '製造部' => '駱啟銘',
    '工程部' => '王憲樟',
];

$managerByEmployeeNo = [
    'AJ004' => '孫敬桓',
    'AJ009' => '孫敬桓',
    'AJ045' => '孫敬桓',
    'AJ094' => '孫敬桓',
    'AJ146' => '孫敬桓',
    'AJ162' => '孫敬桓',
    'AJ172' => '孫敬桓',
];

$actualApproverByEmployeeNo = [
    'AJ167' => '駱啟銘',
    'AJ172' => '駱啟銘',
];

echo $apply ? "Applying 2026-06-26 employee settings\n" : "Dry run: 2026-06-26 employee settings\n";

if ($apply) {
    DB::statement('CREATE TABLE IF NOT EXISTS employees_backup_before_20260626_settings AS SELECT * FROM employees');
    DB::statement('CREATE TABLE IF NOT EXISTS users_backup_before_20260626_settings AS SELECT * FROM users');
}

DB::transaction(function () use (
    $apply,
    $now,
    $departmentByName,
    $manufacturingEmployees,
    $roleByEmployeeNo,
    $managerByDepartment,
    $managerByEmployeeNo,
    $actualApproverByEmployeeNo
) {
    echo PHP_EOL . "[JYTAdmin]" . PHP_EOL;
    $adminDepartmentId = departmentId('管理部', $apply);
    $adminEmployee = Employee::where('employee_no', 'JYTAdmin')->orWhere('name', 'JYTAdmin')->first();
    if (!$adminEmployee) {
        echo "  create employee/user JYTAdmin" . PHP_EOL;
        if ($apply) {
            $adminEmployee = Employee::create([
                'employee_no' => 'JYTAdmin',
                'name' => 'JYTAdmin',
                'email' => 'jytadmin@jytechs.com',
                'department_id' => $adminDepartmentId,
                'department' => '管理部',
                'role' => 'admin',
                'manager_name' => null,
                'actual_approver_name' => null,
                'hire_date' => $now->toDateString(),
                'leave_date' => null,
                'employment_status' => 'active',
                'seniority_years' => 0,
                'gender' => 'M',
            ]);
        }
    } else {
        showChange('department', $adminEmployee->department, '管理部');
        showChange('role', $adminEmployee->role, 'admin');
        if ($apply) {
            $adminEmployee->update([
                'employee_no' => 'JYTAdmin',
                'email' => 'jytadmin@jytechs.com',
                'department_id' => $adminDepartmentId,
                'department' => '管理部',
                'role' => 'admin',
                'manager_name' => null,
                'actual_approver_name' => null,
                'employment_status' => 'active',
            ]);
        }
    }

    if ($apply) {
        $adminEmployee = Employee::where('employee_no', 'JYTAdmin')->first();
        User::updateOrCreate(
            ['username' => 'JYTAdmin'],
            [
                'password' => Hash::make('1234'),
                'employee_id' => $adminEmployee->id,
                'role' => 'admin',
                'is_active' => true,
            ]
        );

        foreach (LeaveType::where('is_active', true)->get() as $leaveType) {
            $hours = $leaveType->code === 'annual_leave'
                ? $adminEmployee->annualLeaveHoursForYear((int) $now->format('Y'))
                : LeaveType::defaultHoursFor($adminEmployee->gender, $leaveType);

            EmployeeLeaveBalance::updateOrCreate(
                [
                    'employee_id' => $adminEmployee->id,
                    'leave_type_id' => $leaveType->id,
                    'leave_year' => (int) $now->format('Y'),
                ],
                [
                    'total_hours' => $hours,
                    'used_hours' => 0,
                ]
            );
        }
    }

    echo PHP_EOL . "[Departments from employee sheet]" . PHP_EOL;
    foreach ($departmentByName as $name => $department) {
        $employee = DB::table('employees')->where('name', $name)->first();
        if (!$employee) {
            echo "  missing: {$name}" . PHP_EOL;
            continue;
        }
        showChange("{$employee->employee_no} {$name}", $employee->department, $department);
        if ($apply) {
            DB::table('employees')->where('id', $employee->id)->update([
                'department_id' => departmentId($department, $apply),
                'department' => $department,
                'updated_at' => $now,
            ]);
        }
    }

    echo PHP_EOL . "[Manufacturing department]" . PHP_EOL;
    foreach ($manufacturingEmployees as $employeeNo) {
        $employee = employeeByNo($employeeNo);
        if (!$employee) {
            echo "  missing: {$employeeNo}" . PHP_EOL;
            continue;
        }
        showChange("{$employeeNo} {$employee->name} department", $employee->department, '製造部');
        $managerName = $managerByEmployeeNo[$employeeNo] ?? '駱啟銘';
        showChange("{$employeeNo} {$employee->name} manager", $employee->manager_name, $managerName);
        if ($apply) {
            DB::table('employees')->where('id', $employee->id)->update([
                'department_id' => departmentId('製造部', $apply),
                'department' => '製造部',
                'manager_name' => $managerName,
                'updated_at' => $now,
            ]);
        }
    }

    echo PHP_EOL . "[Rename department]" . PHP_EOL;
    $adminDepartmentRows = DB::table('employees')->where('department', '行政管理')->get();
    echo "  行政管理 -> 管理部 rows: {$adminDepartmentRows->count()}" . PHP_EOL;
    if ($apply && $adminDepartmentRows->isNotEmpty()) {
        DB::table('employees')->where('department', '行政管理')->update([
            'department_id' => departmentId('管理部', $apply),
            'department' => '管理部',
            'updated_at' => $now,
        ]);
    }

    echo PHP_EOL . "[Department managers]" . PHP_EOL;
    foreach ($managerByDepartment as $department => $managerName) {
        $rows = DB::table('employees')->where('department', $department)->get(['id', 'employee_no', 'name', 'manager_name']);
        echo "  {$department}: {$rows->count()} rows -> {$managerName}" . PHP_EOL;
        if ($apply) {
            DB::table('employees')->where('department', $department)->update([
                'manager_name' => $managerName,
                'updated_at' => $now,
            ]);
        }
    }

    echo PHP_EOL . "[Specific managers]" . PHP_EOL;
    foreach ($managerByEmployeeNo as $employeeNo => $managerName) {
        $employee = employeeByNo($employeeNo);
        if (!$employee) {
            echo "  missing: {$employeeNo}" . PHP_EOL;
            continue;
        }
        showChange("{$employeeNo} {$employee->name}", $employee->manager_name, $managerName);
        if ($apply) {
            DB::table('employees')->where('id', $employee->id)->update([
                'manager_name' => $managerName,
                'updated_at' => $now,
            ]);
        }
    }

    echo PHP_EOL . "[Actual approvers]" . PHP_EOL;
    foreach ($actualApproverByEmployeeNo as $employeeNo => $approverName) {
        $employee = employeeByNo($employeeNo);
        if (!$employee) {
            echo "  missing: {$employeeNo}" . PHP_EOL;
            continue;
        }
        showChange("{$employeeNo} {$employee->name}", $employee->actual_approver_name, $approverName);
        if ($apply) {
            DB::table('employees')->where('id', $employee->id)->update([
                'actual_approver_name' => $approverName,
                'updated_at' => $now,
            ]);
        }
    }

    echo PHP_EOL . "[Roles]" . PHP_EOL;
    if ($apply) {
        DB::table('employees')->update(['role' => 'employee', 'updated_at' => $now]);
        DB::table('users')->update(['role' => 'employee', 'updated_at' => $now]);
    }
    foreach ($roleByEmployeeNo as $employeeNo => $role) {
        $employee = employeeByNo($employeeNo);
        if (!$employee) {
            echo "  missing: {$employeeNo}" . PHP_EOL;
            continue;
        }

        $user = DB::table('users')->where('employee_id', $employee->id)->first();
        showChange("{$employeeNo} {$employee->name} employee_role", $employee->role, $role);
        showChange("{$employeeNo} {$employee->name} user_role", $user->role ?? '(no user)', $role);
        if ($apply) {
            DB::table('employees')->where('id', $employee->id)->update([
                'role' => $role,
                'updated_at' => $now,
            ]);
            DB::table('users')->where('employee_id', $employee->id)->update([
                'role' => $role,
                'updated_at' => $now,
            ]);
        }
    }
});

echo PHP_EOL . "[Shortcut accounts]" . PHP_EOL;
foreach (['JYTAdmin', 'aj002', 'aj003', 'aj009', 'aj152', 'aj156'] as $account) {
    $row = DB::table('users')
        ->leftJoin('employees', 'employees.id', '=', 'users.employee_id')
        ->whereRaw('LOWER(users.username) = LOWER(?)', [$account])
        ->select('users.username', 'users.role as user_role', 'users.is_active', 'employees.employee_no', 'employees.name', 'employees.department', 'employees.role as employee_role')
        ->first();

    if (!$row) {
        echo "{$account}: not found" . PHP_EOL;
        continue;
    }

    echo "{$row->username}: {$row->employee_no} {$row->name}, dept={$row->department}, user_role={$row->user_role}, employee_role={$row->employee_role}, active={$row->is_active}" . PHP_EOL;
}

echo PHP_EOL . ($apply ? "done" : "dry run only; rerun with --apply to write changes") . PHP_EOL;
