<?php

declare(strict_types=1);

namespace Tests\Feature\Organizations;

use App\Domain\Organizations\Jobs\GenerateMemberExport;
use App\Domain\Organizations\Models\DataExport;
use App\Domain\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class MemberExportTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private Organization $org;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedAccessCatalog();
        [$this->org, $this->owner] = $this->createOrganization();
    }

    public function test_csv_cells_cannot_inject_spreadsheet_formulas(): void
    {
        $attacker = User::factory()->create(['name' => '=HYPERLINK("http://evil.test","x")', 'email' => '+cmd@example.test']);
        $this->addMember($this->org, ['scanner'], user: $attacker);
        $this->actingAsUser($this->owner);

        $id = $this->postJson($this->orgUrl($this->org, 'exports/members'))->assertAccepted()->json('data.id');
        $csv = $this->get($this->orgUrl($this->org, "exports/{$id}/download"))->assertOk()->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'+cmd@example.test", $csv);
        $this->assertDoesNotMatchRegularExpression('/(^|,)"?[=+\-@]/m', $csv);
    }

    public function test_job_is_idempotent_and_writes_to_the_tenant_path(): void
    {
        $this->actingAsUser($this->owner);
        $id = $this->postJson($this->orgUrl($this->org, 'exports/members'))->assertAccepted()->json('data.id');
        $export = DataExport::query()->where('public_id', $id)->firstOrFail();
        $this->assertSame('completed', $this->getJson($this->orgUrl($this->org, "exports/{$id}"))->json('data.attributes.status'));

        // A retried job must not rewrite or duplicate the export.
        (new GenerateMemberExport($this->org->id, $export->id))->handle();

        $export->refresh();
        $this->assertSame("tenants/{$this->org->public_id}/exports/{$id}.csv", $export->storage_path);
        $this->assertSame([$export->storage_path], Storage::disk('local')->allFiles('tenants'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'export.requested')->count());
    }

    public function test_download_needs_permission_and_a_live_export(): void
    {
        $this->actingAsUser($this->owner);
        $id = $this->postJson($this->orgUrl($this->org, 'exports/members'))->assertAccepted()->json('data.id');

        [$scanner] = $this->addMember($this->org, ['scanner']);
        $this->actingAsUser($scanner);
        $this->postJson($this->orgUrl($this->org, 'exports/members'))->assertForbidden();
        $this->get($this->orgUrl($this->org, "exports/{$id}/download"), ['Accept' => 'application/json'])->assertForbidden();

        $this->actingAsUser($this->owner);
        $this->get($this->orgUrl($this->org, "exports/{$id}/download"))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('audit_logs', ['action' => 'export.downloaded', 'target_id' => $id]);

        $this->travel((int) config('ticketos.exports.ttl_hours') + 1)->hours();
        $this->get($this->orgUrl($this->org, "exports/{$id}/download"), ['Accept' => 'application/json'])
            ->assertConflict()->assertJsonPath('error.code', 'export_not_available');
    }
}
