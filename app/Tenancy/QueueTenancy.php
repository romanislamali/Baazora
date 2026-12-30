<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/** Carries the current tenant into queued jobs, mail and notifications. */
class QueueTenancy
{
    /** @var list<Tenant|null> Tenants to restore; more than one deep when sync jobs nest. */
    private array $previous = [];

    public static function register(): void
    {
        Queue::createPayloadUsing(fn (): array => [
            'tenant_id' => app(TenantContext::class)->current()?->id,
        ]);

        $tenancy = new self;

        Event::listen(JobProcessing::class, $tenancy->start(...));
        Event::listen([JobProcessed::class, JobExceptionOccurred::class], $tenancy->finish(...));
    }

    public function start(JobProcessing $event): void
    {
        $context = app(TenantContext::class);
        $this->previous[] = $context->current();

        // Clear first: a job must never inherit the tenant of the one before it.
        $context->set(null);

        if ($id = $event->job->payload()['tenant_id'] ?? null) {
            $context->set(Tenant::findOrFail($id));
        }
    }

    public function finish(JobProcessed|JobExceptionOccurred $event): void
    {
        app(TenantContext::class)->set(array_pop($this->previous));
    }
}
