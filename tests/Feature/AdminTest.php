<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_only_admins_reach_admin_pages(): void
    {
        $student = User::factory()->create();
        $lecturer = User::factory()->lecturer()->create();

        foreach (['/admin/users', '/admin/users/import', '/admin/activity', '/admin/settings'] as $url) {
            $this->actingAs($student)->get($url)->assertForbidden();
            $this->actingAs($lecturer)->get($url)->assertForbidden();
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
    }

    public function test_admin_creates_a_user(): void
    {
        $this->actingAs($this->admin)->post('/admin/users', [
            'name' => 'Siti Rahma', 'nrp_nip' => '5025231002', 'email' => '', 'role' => 'student', 'locale' => 'id',
            'password' => 'secret-123', 'password_confirmation' => 'secret-123', 'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $user = User::where('nrp_nip', '5025231002')->firstOrFail();
        $this->assertTrue(Hash::check('secret-123', $user->password));
        $this->assertTrue($user->is_active);
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.created', 'subject_id' => $user->id]);
    }

    public function test_nrp_must_be_unique(): void
    {
        User::factory()->create(['nrp_nip' => '5025231002']);

        $this->actingAs($this->admin)->post('/admin/users', [
            'name' => 'Dup', 'nrp_nip' => '5025231002', 'role' => 'student', 'locale' => 'id',
            'password' => 'secret-123', 'password_confirmation' => 'secret-123',
        ])->assertSessionHasErrors('nrp_nip');
    }

    public function test_admin_edits_user_and_keeps_password_when_empty(): void
    {
        $user = User::factory()->create();
        $hash = $user->password;

        $this->actingAs($this->admin)->put("/admin/users/{$user->id}", [
            'name' => 'Ganti Nama', 'nrp_nip' => $user->nrp_nip, 'role' => 'lecturer', 'locale' => 'en', 'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $user->refresh();
        $this->assertSame('lecturer', $user->role);
        $this->assertSame($hash, $user->password);
    }

    public function test_admin_cannot_demote_or_deactivate_self(): void
    {
        $this->actingAs($this->admin)->put("/admin/users/{$this->admin->id}", [
            'name' => 'Me', 'nrp_nip' => $this->admin->nrp_nip, 'role' => 'student', 'locale' => 'id', 'is_active' => '0',
        ]);
        $this->assertTrue($this->admin->fresh()->isAdmin());
        $this->assertTrue($this->admin->fresh()->is_active);

        $this->actingAs($this->admin)->post("/admin/users/{$this->admin->id}/toggle-active")->assertStatus(422);
    }

    public function test_admin_deactivates_and_reactivates(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->post("/admin/users/{$user->id}/toggle-active");
        $this->assertFalse($user->fresh()->is_active);

        $this->actingAs($this->admin)->post("/admin/users/{$user->id}/toggle-active");
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_user_list_searches_and_filters(): void
    {
        User::factory()->create(['name' => 'Budi Santoso', 'nrp_nip' => '5025231001']);
        User::factory()->lecturer()->create(['name' => 'Dr. Sari']);

        $this->actingAs($this->admin)->get('/admin/users?q=5025231001')->assertSee('Budi Santoso')->assertDontSee('Dr. Sari');
        $this->actingAs($this->admin)->get('/admin/users?role=lecturer')->assertSee('Dr. Sari')->assertDontSee('Budi Santoso');
    }

    public function test_csv_import_creates_skips_and_reports_errors(): void
    {
        User::factory()->create(['nrp_nip' => '5025231003', 'name' => 'Old Name']);

        $csv = "nrp_nip,name,email,role,password\n"
            ."5025231001,Budi Santoso,budi@example.com,student,\n"
            ."198503152010121002,Dr. Sari,,lecturer,custom-pass\n"
            ."5025231003,New Name,,student,\n"
            ."5025231004,Bad Role,,teacher,\n"
            ."\n";

        $this->actingAs($this->admin)->post('/admin/users/import', [
            'file' => UploadedFile::fake()->createWithContent('users.csv', $csv),
            'default_password' => 'welcome-2026',
        ])->assertRedirect(route('admin.users.import'))->assertSessionHas('importResult');

        $result = session('importResult');
        $this->assertSame(2, $result['created']);
        $this->assertSame(1, $result['skipped']);
        $this->assertCount(1, $result['errors']);

        $this->assertTrue(Hash::check('welcome-2026', User::where('nrp_nip', '5025231001')->value('password')));
        $this->assertTrue(Hash::check('custom-pass', User::where('nrp_nip', '198503152010121002')->value('password')));
        $this->assertSame('Old Name', User::where('nrp_nip', '5025231003')->value('name'));
    }

    public function test_csv_import_reads_semicolons_and_updates_existing(): void
    {
        User::factory()->create(['nrp_nip' => '5025231003', 'name' => 'Old Name']);
        $csv = "\u{FEFF}NRP_NIP;Name;Email;Role\n5025231003;New Name;;student\n5025231005;Nadia;;student\n";

        $this->actingAs($this->admin)->post('/admin/users/import', [
            'file' => UploadedFile::fake()->createWithContent('users.csv', $csv),
            'update_existing' => '1',
        ]);

        $result = session('importResult');
        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame('New Name', User::where('nrp_nip', '5025231003')->value('name'));
        // No password column and no default: the NRP is the password.
        $this->assertTrue(Hash::check('5025231005', User::where('nrp_nip', '5025231005')->value('password')));
    }

    public function test_csv_template_downloads(): void
    {
        $this->actingAs($this->admin)->get('/admin/users/import/template')
            ->assertOk()
            ->assertDownload('moodie-users-template.csv');
    }

    public function test_admin_updates_site_settings_and_logo(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin)->put('/admin/settings', [
            'site_name' => 'Moodie ITS', 'current_semester' => 'Genap 2026/2027',
            'logo' => UploadedFile::fake()->image('logo.png', 128, 128),
        ])->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('Moodie ITS', setting('site_name'));
        $this->assertSame('Genap 2026/2027', setting('current_semester'));
        Storage::disk('public')->assertExists(Setting::get('site_logo'));

        $this->actingAs($this->admin)->get('/dashboard')->assertSee('Moodie ITS')->assertSee('Genap 2026/2027');
    }

    public function test_activity_log_lists_and_filters(): void
    {
        activity('auth.login', $this->admin, 'Admin logged in');
        activity('user.created', null, 'Created student Budi');

        $this->actingAs($this->admin)->get('/admin/activity')->assertSee('Admin logged in')->assertSee('Created student Budi');
        $this->actingAs($this->admin)->get('/admin/activity?action=user')->assertSee('Created student Budi')->assertDontSee('Admin logged in');
    }
}
