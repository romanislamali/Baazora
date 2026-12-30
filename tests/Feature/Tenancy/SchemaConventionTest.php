<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Tenancy\BelongsToTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Fails when a new table or model forgets tenant isolation. */
class SchemaConventionTest extends TestCase
{
    use RefreshDatabase;

    /** Tables that hold no tenant-owned rows. Adding to this list needs a good reason. */
    private const PLATFORM_TABLES = ['tenants', 'migrations', 'jobs', 'job_batches', 'failed_jobs'];

    private const PLATFORM_MODELS = [Tenant::class];

    public function test_every_other_table_has_an_indexed_required_tenant_id(): void
    {
        $tables = array_diff(Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false), self::PLATFORM_TABLES);
        $this->assertContains('users', $tables);

        foreach ($tables as $table) {
            $column = collect(Schema::getColumns($table))->firstWhere('name', 'tenant_id');
            $this->assertNotNull($column, "{$table} has no tenant_id.");
            $this->assertFalse($column['nullable'], "{$table}.tenant_id is nullable.");

            $this->assertTrue(
                collect(Schema::getIndexes($table))->contains(fn ($index) => $index['columns'][0] === 'tenant_id'),
                "{$table} has no index starting with tenant_id.",
            );
            $this->assertTrue(
                collect(Schema::getForeignKeys($table))->contains(fn ($key) => $key['columns'][0] === 'tenant_id'),
                "{$table}.tenant_id has no foreign key.",
            );
        }
    }

    public function test_every_other_model_is_tenant_scoped(): void
    {
        foreach (File::allFiles(app_path('Models')) as $file) {
            $model = 'App\\Models\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

            if (! in_array($model, self::PLATFORM_MODELS, true)) {
                $this->assertContains(BelongsToTenant::class, class_uses_recursive($model), "{$model} is not tenant-scoped.");
            }
        }
    }
}
