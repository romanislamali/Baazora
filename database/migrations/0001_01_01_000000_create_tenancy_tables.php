<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('subdomain', 63)->unique();
            $table->string('status', 20)->index();
            $table->json('config')->nullable();
            $table->timestamps();
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('hostname', 253);
            $table->string('verification_token', 64);
            $table->timestamp('verified_at')->nullable();
            // Unique only once verified, so nobody can block a domain they do not own.
            $table->string('verified_hostname', 253)->nullable()
                ->storedAs('IF(verified_at IS NULL, NULL, hostname)')->unique();
            $table->timestamps();

            $table->unique(['tenant_id', 'hostname']);
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->string('name');
            $table->string('email');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();

            $table->unique(['tenant_id', 'email']);
            // Target for composite foreign keys such as orders (tenant_id, user_id).
            $table->unique(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('domains');
        Schema::dropIfExists('tenants');
    }
};
