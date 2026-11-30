<?php

use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || $app['db']->connection()->getDatabaseName() !== 'parking_test') {
    throw new RuntimeException('Worker разрешён только в parking_test');
}
[$script, $input, $ready, $start] = $argv;
$data = json_decode(file_get_contents($input), true, flags: JSON_THROW_ON_ERROR);
file_put_contents($ready, 'ready');
$deadline = microtime(true) + 10;
while (! file_exists($start)) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Не получен сигнал старта');
    }
    usleep(10000);
}
try {
    app(ReservationService::class)->create(User::findOrFail($data['user_id']), $data['booking'], 'worker');
    echo 'held';
} catch (ValidationException $error) {
    echo 'rejected';
}
