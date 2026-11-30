<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Демонстрационные пользователи доступны в локальной среде');
        }
        foreach (User::ROLES as $role => $label) {
            $email = $role.'@demo.parking.test';
            if (User::where('email', $email)->exists()) {
                continue;
            }
            $password = Str::password(20);
            $user = new User(['name' => $label, 'email' => $email, 'password' => $password]);
            $user->role = $role;
            $user->save();
            $this->command?->line($email.'  '.$password);
        }
    }
}
