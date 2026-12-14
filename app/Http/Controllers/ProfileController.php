<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function index(Request $request): View
    {
        return view('profile.index', [
            'user' => $request->user(),
            'settings' => DB::table('parking_settings')->find(1),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if ($request->user()->role !== 'client') {
            $request->user()->update($request->validate(['name' => 'required|string|max:255']));

            return back()->with('success', 'Профиль сохранён');
        }
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'country' => 'required_if:apply,1,true|nullable|string|max:100',
            'city' => 'required_if:apply,1,true|nullable|string|max:100',
            'address' => 'required_if:apply,1,true|nullable|string|max:255',
            'apply' => 'sometimes|boolean',
        ]);
        DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $old = $user->resident_status;
            $user->name = $data['name'];
            foreach (['country', 'city', 'address'] as $field) {
                if (array_key_exists($field, $data)) {
                    $user->$field = $data[$field];
                }
            }
            if ($user->isDirty(['country', 'city', 'address'])) {
                $user->resident_status = 'none';
                $user->resident_reason = null;
            }
            if (($data['apply'] ?? false) && $user->resident_status !== 'approved') {
                $user->resident_status = 'pending';
                $user->resident_reason = null;
            }
            $user->save();
            if ($old !== $user->resident_status) {
                AuditLog::record('Заявка местного жителя', $user, $old, $user->resident_status);
            }
        });

        return back()->with('success', 'Профиль сохранён');
    }

    public function requests(): View
    {
        return view('profile.requests', [
            'users' => User::where('role', 'client')
                ->where('resident_status', 'pending')
                ->orderBy('id')
                ->paginate(20),
            'settings' => DB::table('parking_settings')->find(1),
        ]);
    }

    public function review(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'reason' => 'required_if:decision,rejected|nullable|string|max:500',
        ]);
        DB::transaction(function () use ($data, $user) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($user->role === 'client' && $user->resident_status === 'pending', 409);
            $user->resident_status = $data['decision'];
            $user->resident_reason = $data['reason'] ?? null;
            $user->save();
            AuditLog::record('Проверка адреса', $user, 'pending', $user->resident_status);
        });

        return back()->with('success', 'Решение сохранено');
    }
}
