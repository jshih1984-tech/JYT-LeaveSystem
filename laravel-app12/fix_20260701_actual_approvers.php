<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$apply = in_array('--apply', $argv, true);
$now = now();
$approverRoles = ['manager', 'Deputy Manager', 'Deputy General Manager', 'General Manager'];
$specialActualApprovers = [
    'AJ167' => '駱啟銘',
    'AJ172' => '駱啟銘',
];

echo $apply ? "Applying actual approver fixes\n" : "Dry run: actual approver fixes\n";

$invalidRows = DB::table('employees as e')
    ->leftJoin('employees as ap', 'ap.name', '=', 'e.actual_approver_name')
    ->leftJoin('users as au', 'au.employee_id', '=', 'ap.id')
    ->leftJoin('employees as m', 'm.name', '=', 'e.manager_name')
    ->leftJoin('users as mu', 'mu.employee_id', '=', 'm.id')
    ->whereNotNull('e.actual_approver_name')
    ->where(function ($query) use ($approverRoles) {
        $query->whereNull('au.role')->orWhereNotIn('au.role', $approverRoles);
    })
    ->orderBy('e.employee_no')
    ->get([
        'e.id',
        'e.employee_no',
        'e.name',
        'e.department',
        'e.manager_name',
        'e.actual_approver_name',
        'mu.role as manager_user_role',
    ]);

echo "invalid actual approvers: {$invalidRows->count()}\n";

DB::transaction(function () use ($apply, $now, $approverRoles, $invalidRows, $specialActualApprovers) {
    if ($apply) {
        DB::statement('CREATE TABLE IF NOT EXISTS employees_backup_before_fix_actual_approver_20260701 AS SELECT * FROM employees');
    }

    foreach ($invalidRows as $row) {
        $nextApprover = null;
        if (in_array($row->manager_user_role, $approverRoles, true)) {
            $nextApprover = $row->manager_name;
        }

        if ($row->employee_no === 'AJ164') {
            $nextApprover = '李莉琴';
        }

        if (!$nextApprover) {
            echo "skip {$row->employee_no} {$row->name}: no valid replacement\n";
            continue;
        }

        echo "{$row->employee_no} {$row->name}: {$row->actual_approver_name} -> {$nextApprover}\n";
        if ($apply) {
            $updates = [
                'actual_approver_name' => $nextApprover,
                'updated_at' => $now,
            ];
            if ($row->employee_no === 'AJ164') {
                $updates['manager_name'] = $nextApprover;
            }
            DB::table('employees')->where('id', $row->id)->update($updates);
        }
    }

    foreach ($specialActualApprovers as $employeeNo => $approverName) {
        $employee = DB::table('employees')->where('employee_no', $employeeNo)->first();
        if (!$employee) {
            echo "missing special employee {$employeeNo}\n";
            continue;
        }

        echo "{$employeeNo} {$employee->name}: {$employee->actual_approver_name} -> {$approverName}\n";
        if ($apply) {
            DB::table('employees')->where('id', $employee->id)->update([
                'actual_approver_name' => $approverName,
                'updated_at' => $now,
            ]);
        }
    }
});

$remainingInvalid = DB::table('employees as e')
    ->leftJoin('employees as ap', 'ap.name', '=', 'e.actual_approver_name')
    ->leftJoin('users as au', 'au.employee_id', '=', 'ap.id')
    ->whereNotNull('e.actual_approver_name')
    ->where(function ($query) use ($approverRoles) {
        $query->whereNull('au.role')->orWhereNotIn('au.role', $approverRoles);
    })
    ->count();

echo "remaining invalid actual approvers: {$remainingInvalid}\n";
echo $apply ? "done\n" : "dry run only; rerun with --apply to write changes\n";
