<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\PasswordLength;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function registerForm(): View
    {
        return view('auth.form', ['registering' => true]);
    }

    public function loginForm(): View
    {
        return view('auth.form', ['registering' => false]);
    }

    public function register(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);

        $data = $request->validate(
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
                'password' => ['required', 'string', 'min:8', new PasswordLength, 'confirmed'],
            ],
            [
                'required' => 'Заполните поле «:attribute».',
                'email' => 'Введите корректный email.',
                'unique' => 'Пользователь с таким email уже существует.',
                'min' => 'Поле «:attribute» должно содержать не менее :min символов.',
                'max' => 'Поле «:attribute» должно содержать не более :max символов.',
                'confirmed' => 'Пароли не совпадают.',
            ],
            [
                'name' => 'Имя',
                'email' => 'Email',
                'password' => 'Пароль',
            ],
        );

        $user = new User($data);
        $user->role = 'client';
        $user->save();

        Auth::login($user);
        $request->session()->regenerate();

        return to_route('parkings.index')->with('success', 'Регистрация прошла успешно.');
    }

    public function login(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);

        $credentials = $request->validate(
            [
                'email' => ['required', 'string', 'email'],
                'password' => ['required', 'string', new PasswordLength],
            ],
            [
                'required' => 'Заполните поле ":attribute".',
                'email' => 'Введите корректный email.',
            ],
            [
                'email' => 'Email',
                'password' => 'Пароль',
            ],
        );

        if (! Auth::attempt($credentials)) {
            return back()
                ->withErrors([
                    'email' => 'Неверный email или пароль.',
                ])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return to_route('home')->with('success', 'Вы успешно вошли в аккаунт.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('success', 'Вы вышли из аккаунта');
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }
    }
}
