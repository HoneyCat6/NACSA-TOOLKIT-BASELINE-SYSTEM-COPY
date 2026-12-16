<?php

namespace Tests\Feature\Templates;

use App\Enums\Role;
use App\Models\Assessment;
use App\Models\AssessmentTrend;
use App\Models\NcsbTemplate;
use App\Models\Sector;
use App\Models\SectorConstruct;
use App\Models\SectorCoreConstruct;
use App\Models\User;
use App\Services\NcsbTemplateService;
use Database\Seeders\NcsbElementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\ToolkitWorkbook;
use Tests\TestCase;

class NcsbTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(NcsbElementSeeder::class);
        Storage::fake('local');
    }

    public function test_uploading_a_new_version_adds_it_as_current_and_keeps_the_old_one(): void
    {
        $officer = User::factory()->complianceOfficer()->create();
        SectorConstruct::factory()->create(['code' => 'PR-20']);
        $workbook = ToolkitWorkbook::blankWithCloudSecurity()->setCell(ToolkitWorkbook::QuestionnaireSheet, 'G3', 'a) Is there an approved policy?');

        $response = $this->signIn($officer)->post(route('templates.store'), ['file' => $workbook->toUploadedFile('NCSB-v1.5.xlsx'), 'version' => '1.5']);

        $template = NcsbTemplate::query()->where('version', 'v1.5')->sole();
        $response->assertRedirect(route('templates.show', $template));
        $this->assertTrue($template->is($this->currentTemplate()));
        $this->assertSame([34, 128], [$template->element_count, $template->question_count]);
        Storage::disk('local')->assertExists($template->stored_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'template.uploaded', 'user_id' => $officer->id, 'auditable_id' => $template->id]);

        // Known elements keep their code; a new one skips numbers a sector construct already uses.
        $previous = NcsbTemplate::query()->where('version', 'v1.4')->sole();
        $this->assertSame([...$previous->elements->pluck('code'), 'PR-21'], $template->elements->pluck('code')->all());
        $this->assertSame('a) Is there an approved policy?', $template->elements->first()->questions[0]);
        $this->assertSame('a) Does the organisation have a Cyber security policy?', $previous->elements->first()->questions[0]);

        $this->get(route('templates.show', $template))->assertOk()->assertSeeText('Cloud Security')->assertSeeText('a) Is there an approved policy?');
    }

    public function test_an_unreadable_template_is_reported_and_nothing_is_stored(): void
    {
        $this->signIn(User::factory()->complianceOfficer()->create())
            ->from(route('templates.index'))
            ->post(route('templates.store'), [
                'file' => ToolkitWorkbook::blank()->renameSheet('CS Baseline Model', 'Model')->toUploadedFile(),
                'version' => 'v1.5',
            ])
            ->assertRedirect(route('templates.index'))
            ->assertSessionHasErrors(['file' => "Sheet 'CS Baseline Model' missing. Upload the official blank NCSB toolkit."])
            ->assertSessionHasInput('version', 'v1.5');

        $this->assertDatabaseCount('ncsb_templates', 1);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[TestWith(['1.4', 'This version is already in the system.'])]
    #[TestWith(['latest', 'Write the version as it appears on the toolkit, e.g. v1.5.'])]
    public function test_rejects_a_version_that_is_taken_or_malformed(string $version, string $message): void
    {
        $this->signIn(User::factory()->complianceOfficer()->create())
            ->post(route('templates.store'), ['file' => ToolkitWorkbook::blank()->toUploadedFile(), 'version' => $version])
            ->assertSessionHasErrors(['version' => $message]);
    }

    public function test_rejects_a_file_that_is_already_a_template(): void
    {
        $officer = User::factory()->complianceOfficer()->create();
        $file = ToolkitWorkbook::blankWithCloudSecurity()->toUploadedFile();
        $template = $this->app->make(NcsbTemplateService::class)->register($file, 'v1.5', $officer);

        $this->signIn($officer)->post(route('templates.store'), ['file' => $file, 'version' => 'v1.6'])
            ->assertSessionHasErrors(['file' => "This exact file is already in the system as NCSB {$template->version}."]);
    }

    public function test_an_earlier_version_can_be_made_current_again(): void
    {
        $officer = User::factory()->complianceOfficer()->create();
        $this->registerCloudVersion($officer);
        $original = NcsbTemplate::query()->where('version', 'v1.4')->sole();

        $this->signIn($officer)->post(route('templates.current', $original))->assertRedirect(route('templates.index'));

        $this->assertSame('v1.4', $this->currentTemplate()->version);
        $this->assertDatabaseHas('audit_logs', ['action' => 'template.made_current', 'user_id' => $officer->id, 'auditable_id' => $original->id]);
    }

    #[TestWith([Role::Admin, true])]
    #[TestWith([Role::ComplianceOfficer, true])]
    #[TestWith([Role::ExecutiveReviewer, false])]
    public function test_officers_and_admins_manage_templates(Role $role, bool $allowed): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->assertSame($allowed, $user->can('viewAny', NcsbTemplate::class));
        $this->assertSame($allowed, $user->can('create', NcsbTemplate::class));
        $this->assertSame($allowed, $user->can('update', $this->currentTemplate()));
        $this->signIn($user)->get(route('templates.index'))->assertStatus($allowed ? 200 : 403);
    }

    public function test_completed_workbooks_of_either_version_are_recognised(): void
    {
        $officer = User::factory()->complianceOfficer()->create();
        $cloud = $this->registerCloudVersion($officer);
        $cloudAnswers = ToolkitWorkbook::blankWithCloudSecurity()->answerAll('Yes');
        foreach (['H128' => 'Yes', 'H129' => 'Yes', 'H130' => 'No'] as $cell => $answer) {
            $cloudAnswers->setCell(ToolkitWorkbook::QuestionnaireSheet, $cell, $answer);
        }

        $this->signIn($officer)->post('/assessments', ['file' => ToolkitWorkbook::allYes()->toUploadedFile(), 'cycle_label' => 'Old version', 'assessment_date' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->post('/assessments', ['file' => $cloudAnswers->toUploadedFile(), 'cycle_label' => 'New version', 'assessment_date' => '2026-06-01'])->assertSessionHasNoErrors();

        $old = Assessment::query()->where('cycle_label', 'Old version')->sole();
        $new = Assessment::query()->where('cycle_label', 'New version')->sole();
        $this->assertSame('v1.4', $old->template->version);
        $this->assertSame(33, $old->elements()->count());
        $this->assertTrue($new->template->is($cloud));
        $this->assertSame(2, $new->elements()->where('element_code', 'PR-20')->sole()->maturity_level->value);

        // DECISIONS D-75: the versions score different elements, so no change is reported between them.
        $this->assertNull(AssessmentTrend::query()->whereBelongsTo($new)->first());
        $this->get(route('assessments.show', $new))->assertOk()->assertSeeText('No comparable previous cycle')->assertSeeText('the 34 elements');
        $this->get(route('trends.index'))->assertOk()->assertSeeText('Cloud Security');
        $this->get(route('simulator.index', ['baseline' => $new->id]))->assertOk();
        $this->postJson(route('simulator.project'), ['baseline_assessment_id' => $new->id, 'overrides' => ['PR-20' => 3]])
            ->assertOk()->assertJsonPath('projected.elements_at_target', 34);
    }

    public function test_a_reworded_version_with_the_same_scoring_still_records_trends(): void
    {
        $officer = User::factory()->complianceOfficer()->create();
        $reworded = fn (ToolkitWorkbook $workbook): ToolkitWorkbook => $workbook->setCell(ToolkitWorkbook::QuestionnaireSheet, 'G3', 'a) Is there an approved policy?');
        $this->app->make(NcsbTemplateService::class)->register($reworded(ToolkitWorkbook::blank())->toUploadedFile(), 'v1.5', $officer);

        $this->signIn($officer)->post('/assessments', ['file' => ToolkitWorkbook::allYes()->toUploadedFile(), 'cycle_label' => 'Old version', 'assessment_date' => '2026-01-01']);
        $this->post('/assessments', ['file' => $reworded(ToolkitWorkbook::allYes()->withYesCount('RS-01', 1))->toUploadedFile(), 'cycle_label' => 'New version', 'assessment_date' => '2026-06-01']);

        $this->assertSame('-2.00', Assessment::query()->where('cycle_label', 'New version')->sole()->trend->respond_delta);
    }

    public function test_a_sectors_not_applicable_controls_carry_over_to_a_new_version(): void
    {
        $admin = User::factory()->admin()->create();
        $sector = Sector::factory()->create();
        SectorCoreConstruct::factory()->for($sector)->for($this->currentTemplate()->elements->firstWhere('code', 'GV-01'))->create();
        $cloud = $this->registerCloudVersion($admin);

        $this->signIn($admin)->get(route('admin.constructs.index', $sector))->assertOk()->assertSeeText('Core NCSB v1.5 constructs')->assertSeeText('Disabled (N/A)');
        $this->patch(route('admin.constructs.core.update', [$sector, $cloud->elements->firstWhere('code', 'GV-01')]), ['status' => 'active']);

        $this->assertSame([], $sector->disabledCoreCodes());
        $this->assertDatabaseCount('sector_core_constructs', 1);
    }

    private function registerCloudVersion(User $uploader): NcsbTemplate
    {
        return $this->app->make(NcsbTemplateService::class)->register(ToolkitWorkbook::blankWithCloudSecurity()->toUploadedFile(), 'v1.5', $uploader);
    }

    private function currentTemplate(): NcsbTemplate
    {
        return NcsbTemplate::query()->where('is_current', true)->sole();
    }
}
