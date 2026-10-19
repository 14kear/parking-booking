<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Rules\PasswordLength;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'parking:admin {email} {--name=Администратор} {--generate : Сгенерировать пароль}';

    protected $description = 'Создать администратора без изменения существующих аккаунтов';

    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        $password = $this->option('generate') ? Str::password(20) : $this->secret('Пароль администратора (от 8 символов)');
        $data = ['name' => $this->option('name'), 'email' => $email, 'password' => $password];
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8', new PasswordLength],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }
        $user = new User($data);
        $user->role = 'admin';
        $user->save();
        $this->info('Администратор создан: '.$email);
        if ($this->option('generate')) {
            $this->line('Пароль: '.$password);
        }

        return self::SUCCESS;
    }
}
