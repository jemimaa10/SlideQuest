<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Backups;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Database backups: made by the command or the admin page, downloaded by admins only. */
class BackupTest extends TestCase
{
    // no transaction around the test: SQLite cannot VACUUM inside one
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath(sys_get_temp_dir().'/slidequest-backup-test-'.uniqid());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path());
        parent::tearDown();
    }

    public function test_the_command_makes_a_backup(): void
    {
        $this->artisan('slidequest:backup')->assertSuccessful();

        $this->assertCount(1, Backups::all());
        $this->assertGreaterThan(0, Backups::all()[0]['size']);
    }

    public function test_admins_make_and_download_backups_and_nobody_else_can(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $student = User::factory()->create();

        $this->actingAs($student)->post('/admin/backups')->assertForbidden();
        $this->actingAs($admin)->post('/admin/backups')->assertRedirect()->assertSessionHas('status');
        $name = Backups::all()[0]['name'];

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee($name);
        $this->actingAs($admin)->get("/admin/backups/{$name}")->assertOk()->assertDownload($name);
        $this->actingAs($student)->get("/admin/backups/{$name}")->assertForbidden();
        $this->actingAs($admin)->get('/admin/backups/..%2F.env')->assertNotFound();
    }
}
