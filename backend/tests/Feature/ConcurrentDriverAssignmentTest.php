<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TenantTestCase;

class ConcurrentDriverAssignmentTest extends TenantTestCase
{
    public function test_concurrent_assignment_and_deactivation_cannot_both_succeed(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Independent concurrent HTTP requests require MySQL/MariaDB.');
        }

        $admin = $this->makeUser('company_admin');
        [$driverUser, $driver, $vehicle] = $this->makeReadyDriver();
        $this->actingAsTenantUser($admin);

        $job = $this->postJson('/api/v1/jobs', $this->jobPayload())
            ->assertCreated()
            ->json('data');
        $token = $this->tokenFor($admin);

        $assignmentMarker = tempnam(sys_get_temp_dir(), 'navira-assignment-');
        $deactivationMarker = tempnam(sys_get_temp_dir(), 'navira-deactivation-');
        $assignmentProcess = null;
        $deactivationProcess = null;
        $connection = null;
        $tenancyStarted = false;

        try {
            tenancy()->initialize($this->tenant);
            $tenancyStarted = true;
            $connection = DB::connection();
            $connection->beginTransaction();
            Driver::query()->whereKey($driver->id)->lockForUpdate()->firstOrFail();

            $environment = $this->concurrentRequestEnvironment();
            $assignmentProcess = $this->makeKernelProcess(
                $environment,
                $token,
                $this->tenant->id,
                'POST',
                '/api/v1/jobs/'.$job['id'].'/assign',
                ['driver_id' => $driver->id, 'vehicle_id' => $vehicle->id],
                $assignmentMarker,
            );
            $deactivationProcess = $this->makeKernelProcess(
                $environment,
                $token,
                $this->tenant->id,
                'PUT',
                '/api/v1/drivers/'.$driver->id,
                ['is_active' => false],
                $deactivationMarker,
            );

            $assignmentProcess->start();
            $deactivationProcess->start();

            $deadline = microtime(true) + 15;
            while (microtime(true) < $deadline) {
                $assignmentReady = is_file($assignmentMarker) && filesize($assignmentMarker) > 0;
                $deactivationReady = is_file($deactivationMarker) && filesize($deactivationMarker) > 0;

                if ($assignmentReady && $deactivationReady) {
                    break;
                }

                if (!$assignmentProcess->isRunning() || !$deactivationProcess->isRunning()) {
                    break;
                }

                usleep(10_000);
            }

            $assignmentReady = is_file($assignmentMarker) && filesize($assignmentMarker) > 0;
            $deactivationReady = is_file($deactivationMarker) && filesize($deactivationMarker) > 0;

            $this->assertTrue(
                $assignmentReady && $deactivationReady,
                'Both independent requests must reach the driver row lock before the parent releases it. '
                    .'Assignment: '.$assignmentProcess->getErrorOutput().' '.$assignmentProcess->getOutput()
                    .' Deactivation: '.$deactivationProcess->getErrorOutput().' '.$deactivationProcess->getOutput(),
            );
            $this->assertTrue($assignmentProcess->isRunning() && $deactivationProcess->isRunning(), 'Both requests should be waiting on the held driver lock.');

            usleep(200_000);
            $connection->commit();
            tenancy()->end();
            $tenancyStarted = false;

            $assignmentProcess->wait();
            $deactivationProcess->wait();

            $this->assertSame(0, $assignmentProcess->getExitCode(), $assignmentProcess->getErrorOutput());
            $this->assertSame(0, $deactivationProcess->getExitCode(), $deactivationProcess->getErrorOutput());

            $assignmentResult = json_decode($assignmentProcess->getOutput(), true);
            $deactivationResult = json_decode($deactivationProcess->getOutput(), true);

            $this->assertIsArray($assignmentResult, $assignmentProcess->getOutput());
            $this->assertIsArray($deactivationResult, $deactivationProcess->getOutput());

            $assignmentStatus = (int) $assignmentResult['status'];
            $deactivationStatus = (int) $deactivationResult['status'];

            $this->assertContains($assignmentStatus, [200, 422], $assignmentProcess->getOutput());
            $this->assertContains($deactivationStatus, [200, 422], $deactivationProcess->getOutput());
            $this->assertSame(
                1,
                count(array_filter([$assignmentStatus, $deactivationStatus], fn (int $status): bool => $status === 200)),
                'Exactly one of assignment or deactivation may win the race.',
            );
            $this->assertSame(
                1,
                count(array_filter([$assignmentStatus, $deactivationStatus], fn (int $status): bool => $status === 422)),
                'The losing operation must observe the committed state and reject.',
            );

            $state = $this->tenant->run(fn (): array => [
                'job' => DB::table('jobs')->where('id', $job['id'])->first(),
                'driver' => DB::table('drivers')->where('id', $driver->id)->first(),
                'user' => DB::table('users')->where('id', $driverUser->id)->first(),
            ]);

            if ($assignmentStatus === 200) {
                $this->assertSame(422, $deactivationStatus);
                $this->assertSame($driver->id, (int) $state['job']->driver_id);
                $this->assertSame('assigned', $state['job']->status);
                $this->assertTrue((bool) $state['user']->is_active);
            } else {
                $this->assertSame(200, $deactivationStatus);
                $this->assertSame(422, $assignmentStatus);
                $this->assertNull($state['job']->driver_id);
                $this->assertFalse((bool) $state['user']->is_active);
                $this->assertNull($state['driver']->current_vehicle_id);
            }
        } finally {
            if ($connection && $connection->transactionLevel() > 0) {
                $connection->rollBack();
            }

            if ($tenancyStarted) {
                tenancy()->end();
            }

            foreach ([$assignmentProcess, $deactivationProcess] as $process) {
                if ($process instanceof Process && $process->isRunning()) {
                    $process->stop(1);
                }
            }

            @unlink($assignmentMarker);
            @unlink($deactivationMarker);
        }
    }

    private function concurrentRequestEnvironment(): array
    {
        $connectionName = config('tenancy.database.central_connection');
        $connection = config('database.connections.'.$connectionName);
        $adminConnection = config('database.connections.mysql_admin', []);

        return [
            'APP_ENV' => 'testing',
            'APP_KEY' => config('app.key'),
            'APP_DEBUG' => 'false',
            'APP_URL' => config('app.url'),
            'APP_PREVIOUS_KEYS' => implode(',', config('app.previous_keys', [])),
            'DB_CONNECTION' => $connectionName,
            'DB_URL' => $connection['url'] ?? '',
            'DB_HOST' => $connection['host'] ?? '127.0.0.1',
            'DB_PORT' => (string) ($connection['port'] ?? '3306'),
            'DB_DATABASE' => $connection['database'] ?? '',
            'DB_USERNAME' => $connection['username'] ?? '',
            'DB_PASSWORD' => $connection['password'] ?? '',
            'DB_SOCKET' => $connection['unix_socket'] ?? '',
            'DB_CHARSET' => $connection['charset'] ?? 'utf8mb4',
            'DB_COLLATION' => $connection['collation'] ?? 'utf8mb4_unicode_ci',
            'DB_ADMIN_CONNECTION' => config('database.admin_connection') ?? '',
            'DB_ADMIN_USERNAME' => $adminConnection['username'] ?? '',
            'DB_ADMIN_PASSWORD' => $adminConnection['password'] ?? '',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'SESSION_DRIVER' => 'array',
            'LOG_CHANNEL' => 'stderr',
            'LOG_LEVEL' => 'error',
            'FILESYSTEM_DISK' => 'local',
            'MAIL_MAILER' => 'array',
            'BROADCAST_CONNECTION' => 'log',
        ];
    }

    private function makeKernelProcess(
        array $environment,
        string $token,
        string $tenantId,
        string $method,
        string $uri,
        array $body,
        string $marker,
    ): Process {
        $script = <<<'PHP'
$input = json_decode(base64_decode($argv[1]), true, 512, JSON_THROW_ON_ERROR);
require $input['base_path'].'/vendor/autoload.php';
$app = require $input['base_path'].'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$tenant = new \App\Models\Tenant();
$tenant->setAttribute('id', $input['tenant_id']);
tenancy()->initialize($tenant);
\DB::connection()->beforeExecuting(function (string $query) use ($input): void {
    $sql = strtolower($query);
    if (str_contains($sql, 'from `drivers`') && str_contains($sql, 'for update')) {
        file_put_contents($input['marker'], 'waiting');
    }
});

\Illuminate\Support\Facades\Http::fake();
$request = \Illuminate\Http\Request::create(
    $input['uri'],
    $input['method'],
    [],
    [],
    [],
    [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'],
        'CONTENT_TYPE' => 'application/json',
        'REMOTE_ADDR' => '127.0.0.1',
    ],
    json_encode($input['body'], JSON_UNESCAPED_UNICODE),
);

$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$response = $kernel->handle($request);
echo json_encode([
    'status' => $response->getStatusCode(),
    'body' => $response->getContent(),
], JSON_UNESCAPED_UNICODE);
$kernel->terminate($request, $response);
PHP;

        $input = base64_encode(json_encode([
            'base_path' => base_path(),
            'tenant_id' => $tenantId,
            'token' => $token,
            'method' => $method,
            'uri' => $uri,
            'body' => $body,
            'marker' => $marker,
        ], JSON_THROW_ON_ERROR));

        $process = new Process([PHP_BINARY, '-r', $script, $input], base_path(), $environment);
        $process->setTimeout(30);

        return $process;
    }
}
