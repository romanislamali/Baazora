<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class QueueTenancyTest extends TestCase
{
    use RefreshDatabase;

    private const QUEUE = 'phpunit-tenancy';

    protected function setUp(): void
    {
        parent::setUp();

        RecordTenant::$seen = [];
        Queue::connection('redis')->clear(self::QUEUE);
    }

    public function test_a_real_worker_runs_each_job_as_the_tenant_that_queued_it(): void
    {
        [$a, $b] = Tenant::factory(2)->create()->all();
        $dispatch = fn (bool $fail = false) => RecordTenant::dispatch($fail)->onConnection('redis')->onQueue(self::QUEUE);

        $this->asTenant($a, fn () => $dispatch());
        $this->asTenant($b, fn () => $dispatch(fail: true));
        $dispatch(); // No tenant: must not inherit the previous job's.
        $this->asTenant($a, fn () => $dispatch());

        $this->artisan('queue:work', [
            'connection' => 'redis', '--queue' => self::QUEUE, '--stop-when-empty' => true, '--tries' => 1, '--sleep' => 0,
        ]);

        $this->assertSame([$a->id, $b->id, null, $a->id], RecordTenant::$seen);
        $this->assertNull(app(TenantContext::class)->current());
    }

    public function test_sync_jobs_restore_the_callers_tenant(): void
    {
        [$a, $b] = Tenant::factory(2)->create()->all();

        $this->asTenant($a, function () use ($a, $b) {
            $this->asTenant($b, fn () => RecordTenant::dispatchSync());

            try {
                RecordTenant::dispatch(true)->onConnection('sync');
            } catch (RuntimeException) {
            }

            $this->assertTrue($a->is(app(TenantContext::class)->current()));
        });

        $this->assertSame([$b->id, $a->id], RecordTenant::$seen);
    }
}

class RecordTenant implements ShouldQueue
{
    use Queueable;

    /** @var list<int|null> */
    public static array $seen = [];

    public function __construct(public bool $fail = false) {}

    public function handle(TenantContext $context): void
    {
        self::$seen[] = $context->current()?->id;

        if ($this->fail) {
            throw new RuntimeException('Expected test failure.');
        }
    }
}
