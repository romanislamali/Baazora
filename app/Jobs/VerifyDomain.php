<?php

namespace App\Jobs;

use App\Models\Domain;
use App\Tenancy\DnsTxtLookup;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class VerifyDomain implements ShouldQueue
{
    use Queueable;

    public function __construct(public Domain $domain) {}

    public function handle(DnsTxtLookup $dns): void
    {
        if ($this->domain->verified_at !== null
            || ! in_array($this->domain->verification_token, $dns->values($this->domain->challengeName()), true)) {
            return;
        }

        try {
            $this->domain->forceFill(['verified_at' => now()])->save();
        } catch (UniqueConstraintViolationException) {
            Log::warning('Domain is already verified by another tenant.', ['domain_id' => $this->domain->id]);
        }
    }
}
