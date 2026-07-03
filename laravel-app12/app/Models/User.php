<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use Notifiable;

    public const MANAGER_ROLES = ['manager', 'Deputy Manager', 'Deputy General Manager', 'General Manager', 'admin'];
    public const ADMIN_ROLES = ['admin'];
    public const APPROVER_ROLES = ['manager', 'Deputy Manager', 'Deputy General Manager', 'General Manager'];
    public const DEPARTMENT_APPROVER_ROLES = ['manager', 'Deputy Manager'];

    protected $fillable = ['username', 'password', 'employee_id', 'role', 'is_active'];
    protected $hidden = ['password', 'remember_token'];
    protected $casts = ['is_active' => 'boolean'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function canManage(): bool
    {
        return in_array($this->role, self::MANAGER_ROLES, true);
    }

    public function canAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }

    public function canApproveAcrossDepartments(): bool
    {
        return in_array($this->role, ['Deputy General Manager', 'General Manager', 'admin'], true);
    }

    public function canApproveWithinDepartment(): bool
    {
        return in_array($this->role, self::DEPARTMENT_APPROVER_ROLES, true);
    }
}
