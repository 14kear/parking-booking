<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\ServiceOrder;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $query = User::query();
        if ($request->boolean('employees')) {
            $query->where('role', 'employee');
        }

        return view('users.index', ['users' => $query->orderBy('id')->paginate(20)->withQueryString()]);
    }

    public function create(): View
    {
        return view('users.form', ['user' => new User(['name' => ''])]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $user = new User($request->safe()->only(['name', 'email', 'password']));
        $user->role = $request->validated('role');
        $user->save();

        return to_route('users.index')->with('success', 'Пользователь создан');
    }

    public function edit(User $user): View
    {
        return view('users.form', compact('user'));
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user) {
            User::where('role', 'admin')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);
            abort_unless($request->user()->fresh()?->role === 'admin', 403);
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $role = $request->validated('role');
            if ($user->role === 'admin' && $role !== 'admin' && User::where('role', 'admin')->count() <= 1) {
                throw ValidationException::withMessages([
                    'role' => 'В системе должен остаться хотя бы один администратор',
                ]);
            }
            if ($user->role === 'employee' && $role !== 'employee') {
                if (ServiceOrder::active()->where('employee_id', $user->id)->exists()) {
                    throw ValidationException::withMessages([
                        'role' => 'Сначала завершите или переназначьте задания сотрудника',
                    ]);
                }
                $this->checkShifts($user);
            }
            $user->fill($request->safe()->only(['name', 'email']));
            $user->role = $role;
            if ($request->filled('password')) {
                $user->password = $request->validated('password');
            }
            $user->save();
            if ($request->filled('password')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        }, 3);

        return to_route($request->user()->fresh()->role === 'admin' ? 'users.index' : 'home')->with(
            'success',
            'Пользователь обновлён',
        );
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user) {
            User::where('role', 'admin')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);
            abort_unless($request->user()->fresh()?->role === 'admin', 403);
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($request->user()->id === $user->id) {
                throw ValidationException::withMessages(['user' => 'Нельзя удалить собственный аккаунт']);
            }
            if ($user->role === 'admin' && User::where('role', 'admin')->count() <= 1) {
                throw ValidationException::withMessages([
                    'user' => 'Нельзя удалить последнего администратора',
                ]);
            }
            if ($user->vehicles()->exists() || $user->bookings()->exists()) {
                throw ValidationException::withMessages([
                    'user' => 'Пользователь связан с автомобилями или бронями. Сначала удалите зависимые записи',
                ]);
            }
            $this->checkShifts($user);
            if (ServiceOrder::where('employee_id', $user->id)->exists()) {
                throw ValidationException::withMessages([
                    'user' => 'Сотрудник связан с историей заказов услуг',
                ]);
            }
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        }, 3);

        return to_route('users.index')->with('success', 'Пользователь удалён');
    }

    private function checkShifts(User $user): void
    {
        if (Shift::where('employee_id', $user->id)->where('ends_at', '>', now())->exists()) {
            throw ValidationException::withMessages([
                'role' => 'Сначала освободите сотрудника от текущих и будущих смен',
            ]);
        }
    }
}
