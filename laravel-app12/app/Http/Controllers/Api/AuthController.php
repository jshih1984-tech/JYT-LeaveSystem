<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $loginId = trim($data['username']);
        $user = User::with('employee')
            ->where('is_active', true)
            ->where(function ($query) use ($loginId) {
                $query->whereRaw('LOWER(username) = LOWER(?)', [$loginId])
                    ->orWhereHas('employee', function ($employeeQuery) use ($loginId) {
                        $employeeQuery
                            ->where('employee_no', strtoupper($loginId))
                            ->orWhere('name', $loginId);
                    });
            })
            ->first();
        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['username' => '帳號或密碼錯誤']);
        }

        return response()->json([
            'token' => $user->createToken('leave-approval')->plainTextToken,
            'user' => $this->publicUser($user),
        ]);
    }

    public function me(Request $request)
    {
        return response()->json(['user' => $this->publicUser($request->user()->load('employee'))]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    private function publicUser(User $user): array
    {
        return [
            'username' => $user->username,
            'name' => $user->employee->name,
            'role' => $user->role,
            'department' => $user->employee->department,
            'email' => $user->employee->email,
        ];
    }
}
