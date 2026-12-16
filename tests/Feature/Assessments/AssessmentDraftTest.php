<?php

namespace Tests\Feature\Assessments;

use App\Enums\Band;
use App\Enums\ElementStatus;
use App\Enums\MaturityLevel;
use App\Enums\Role;
use App\Mail\DegradationAlertMail;
use App\Models\Assessment;
use App\Models\AssessmentDraft;
use App\Models\ComplianceDeadline;
use App\Models\NcsbElement;
use App\Models\NcsbTemplate;
use App\Models\Sector;
use App\Models\SectorConstruct;
use App\Models\SectorCoreConstruct;
use App\Models\User;
use Database\Seeders\NcsbElementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AssessmentDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(NcsbElementSeeder::class);
        $this->travelTo('2026-12-16 10:00');
    }

    public function test_officer_starts_an_assessment_from_a_template(): void
    {
        $officer = User::factory()->complianceOfficer()->create();
        $template = NcsbTemplate::query()->sole();

        $this->signIn($officer)->get(route('assessments.drafts.create'))->assertOk()->assertSeeText('NCSB v1.4 (current) — 33 elements, 125 questions');

        $response = $this->post(route('assessments.drafts.store'), [
            'ncsb_template_id' => $template->id,
            'cycle_label' => 'Cycle 2026 H2',
            'assessment_date' => '2026-12-01',
        ]);

        $draft = AssessmentDraft::query()->sole();
        $response->assertRedirect(route('assessments.drafts.show', $draft));
        $this->assertSame($officer->id, $draft->created_by);
        $this->assertSame([], $draft->answers);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assessment.draft_started', 'user_id' => $officer->id]);

        $this->get(route('assessments.drafts.show', $draft))
            ->assertOk()
            ->assertSeeText('Cyber Security Policy & Objectives')
            ->assertSeeText('GV-01 · Cyber Security Policy')
            ->assertSeeText('a) Does the organisation have a Cyber security policy?');
        $this->get(route('assessments.index'))->assertOk()->assertSeeText('In progress')->assertSeeText('0 of 33 elements complete');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidDetails')]
    public function test_rejects_invalid_details_when_starting(array $input, string $field, string $message): void
    {
        Assessment::factory()->create(['cycle_label' => 'Cycle 2026 H1', 'assessment_date' => '2026-06-01']);

        $this->signIn(User::factory()->complianceOfficer()->create())
            ->post(route('assessments.drafts.store'), [
                'ncsb_template_id' => NcsbTemplate::query()->sole()->id,
                'cycle_label' => 'Cycle 2026 H2',
                'assessment_date' => '2026-12-01',
                ...$input,
            ])
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('assessment_drafts', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidDetails(): array
    {
        return [
            'no template' => [['ncsb_template_id' => null], 'ncsb_template_id', 'Choose the NCSB template to answer.'],
            'label in use' => [['cycle_label' => 'Cycle 2026 H1'], 'cycle_label', 'This cycle label is already used by another assessment.'],
            'future date' => [['assessment_date' => '2026-12-17'], 'assessment_date', 'The assessment date cannot be in the future.'],
            'not after the latest cycle' => [['assessment_date' => '2026-06-01'], 'assessment_date', 'The assessment date must be later than the latest cycle, Cycle 2026 H1 (1 Jun 2026).'],
        ];
    }

    public function test_autosave_merges_changed_elements_and_records_the_editor(): void
    {
        $draft = AssessmentDraft::factory()->create(['answers' => ['GV-02' => [true, true, true]]]);
        $colleague = User::factory()->complianceOfficer()->create();

        $this->signIn($colleague)
            ->patchJson(route('assessments.drafts.update', $draft), ['answers' => ['GV-01' => [true, false, null, null, null]]])
            ->assertOk()
            ->assertExactJson(['saved_at' => '10:00']);

        $draft->refresh();
        $this->assertSame(['GV-02' => [true, true, true], 'GV-01' => [true, false, null, null, null]], $draft->answers);
        $this->assertSame($colleague->id, $draft->updated_by);
        $this->assertStringNotContainsString('GV-01', DB::table('assessment_drafts')->value('answers'));
    }

    /**
     * The toolkit stops an element at its first "No" and is answered in order.
     *
     * @param  list<?bool>  $sent
     * @param  list<?bool>  $stored
     */
    #[TestWith([[true, false, true], [true, false, null]])]
    #[TestWith([[true, null, true], [true, null, null]])]
    public function test_autosave_drops_answers_after_a_no_or_a_gap(array $sent, array $stored): void
    {
        $draft = AssessmentDraft::factory()->create();

        $this->signIn(User::factory()->complianceOfficer()->create())
            ->patchJson(route('assessments.drafts.update', $draft), ['answers' => ['GV-02' => $sent]])
            ->assertOk();

        $this->assertSame($stored, $draft->refresh()->answers['GV-02']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidAnswers')]
    public function test_autosave_rejects_answers_that_do_not_fit_the_template(array $payload, string $field): void
    {
        $draft = AssessmentDraft::factory()->create();

        $this->signIn(User::factory()->complianceOfficer()->create())
            ->patchJson(route('assessments.drafts.update', $draft), $payload)
            ->assertJsonValidationErrors($field);

        $this->assertSame([], $draft->refresh()->answers);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidAnswers(): array
    {
        return [
            'unknown element' => [['answers' => ['XX-99' => [true]]], 'answers'],
            'too few answers' => [['answers' => ['GV-02' => [true]]], 'answers.GV-02'],
            'not yes or no' => [['answers' => ['GV-02' => ['Maybe', null, null]]], 'answers.GV-02.0'],
            'rating without a sector' => [['sector_levels' => [1 => 3]], 'sector_levels'],
        ];
    }

    public function test_submitting_scores_the_answers_like_an_uploaded_toolkit(): void
    {
        Mail::fake();
        $officer = User::factory()->complianceOfficer()->create();
        Assessment::factory()->withElements(defaultLevel: 3)->create(['assessment_date' => '2026-01-01']);
        $deadline = ComplianceDeadline::factory()->create(['due_date' => '2026-12-31']);
        $draft = AssessmentDraft::factory()->answered([
            'GV-01' => [true, true, true, false, null],
            'RS-01' => [false, null, null],
        ])->create();

        $response = $this->signIn($officer)->post(route('assessments.drafts.submit', $draft), ['cycle_label' => 'Cycle 2026 H2', 'assessment_date' => '2026-12-10']);

        $assessment = Assessment::query()->where('cycle_label', 'Cycle 2026 H2')->sole();
        $response->assertRedirect(route('assessments.show', $assessment));
        $this->assertSame('0.970', $assessment->overall_score);
        $this->assertSame(Band::Advanced, $assessment->overall_band);
        $this->assertSame('2.86', $assessment->govern_score);
        $this->assertSame('0.00', $assessment->respond_score);
        $this->assertSame([0, 0, null], [$assessment->unanswered_count, $assessment->defaulted_cell_count, $assessment->parse_warnings]);
        $this->assertSame(MaturityLevel::Intermediate, $assessment->elements()->where('element_code', 'GV-01')->sole()->maturity_level);
        $this->assertSame('v1.4', $assessment->template->version);
        $this->assertTrue($assessment->wasCompletedInSystem());

        $this->assertSame('-3.00', $assessment->trend->respond_delta);
        Mail::assertSent(DegradationAlertMail::class, fn (DegradationAlertMail $mail): bool => $mail->hasTo($officer->email));
        $this->assertSame($assessment->id, $deadline->refresh()->met_by_assessment_id);
        $this->assertModelMissing($draft);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assessment.submitted', 'user_id' => $officer->id, 'auditable_id' => $assessment->id]);

        $this->get(route('assessments.show', $assessment))->assertOk()->assertSeeText('Completed in the system')->assertSeeText('submitted by');
    }

    public function test_cannot_submit_until_every_element_is_complete(): void
    {
        $draft = AssessmentDraft::factory()->answered(['GV-02' => [true, null, null], 'PR-03' => [null, null, null, null]])->create();

        $this->signIn(User::factory()->complianceOfficer()->create())
            ->from(route('assessments.drafts.show', $draft))
            ->post(route('assessments.drafts.submit', $draft), ['cycle_label' => 'Cycle 2026 H2', 'assessment_date' => '2026-12-10'])
            ->assertRedirect(route('assessments.drafts.show', $draft))
            ->assertSessionHasErrors(['answers' => 'Answer every element before submitting. Still incomplete: GV-02, PR-03.']);

        $this->assertDatabaseCount('assessments', 0);
        $this->assertModelExists($draft);
    }

    public function test_cannot_submit_with_a_date_that_another_cycle_has_overtaken(): void
    {
        $draft = AssessmentDraft::factory()->answered()->create(['assessment_date' => '2026-06-01']);
        Assessment::factory()->create(['cycle_label' => 'Cycle 2026 Q3', 'assessment_date' => '2026-09-01']);

        $this->signIn(User::factory()->complianceOfficer()->create())
            ->post(route('assessments.drafts.submit', $draft), ['cycle_label' => 'Cycle 2026 H1', 'assessment_date' => '2026-06-01'])
            ->assertSessionHasErrors(['assessment_date' => 'The assessment date must be later than the latest cycle, Cycle 2026 Q3 (1 Sep 2026).']);

        $this->assertModelExists($draft);
    }

    public function test_a_sector_assessment_leaves_out_na_controls_and_keeps_its_ratings(): void
    {
        $sector = Sector::factory()->create(['name' => 'Energy']);
        SectorCoreConstruct::factory()->for($sector)->for(NcsbElement::query()->where('code', 'GV-01')->sole())->create();
        $construct = SectorConstruct::factory()->for($sector)->create();
        $draft = AssessmentDraft::factory()->for($sector)->answered(['GV-01' => []])->create();

        $this->signIn(User::factory()->complianceOfficer()->create())->get(route('assessments.drafts.show', $draft))
            ->assertOk()
            ->assertDontSeeText('GV-01 · Cyber Security Policy')
            ->assertSeeText('Marked N/A for Energy and left out: GV-01.')
            ->assertSeeText($construct->name);
        $this->patchJson(route('assessments.drafts.update', $draft), ['answers' => ['GV-01' => [true, true, true, true, true]]])->assertJsonValidationErrors('answers');
        $this->patchJson(route('assessments.drafts.update', $draft), ['sector_levels' => [$construct->id => 2]])->assertOk();

        $this->post(route('assessments.drafts.submit', $draft), ['cycle_label' => 'Energy 2026', 'assessment_date' => '2026-12-10'])->assertSessionHasNoErrors();

        $assessment = $sector->assessments()->sole();
        $this->assertSame('1.000', $assessment->overall_score);
        $this->assertSame(ElementStatus::Disabled, $assessment->elements()->where('element_code', 'GV-01')->sole()->status);
        $this->assertSame(2.0, $assessment->sectorMaturityAverage());
    }

    public function test_a_cycle_completed_in_the_system_can_be_deleted(): void
    {
        $draft = AssessmentDraft::factory()->answered()->create();
        $this->signIn(User::factory()->complianceOfficer()->create())
            ->post(route('assessments.drafts.submit', $draft), ['cycle_label' => 'Cycle 2026 H2', 'assessment_date' => '2026-12-10']);

        $this->delete(route('assessments.destroy', Assessment::query()->sole()), ['reason' => 'Submitted too early'])
            ->assertRedirect(route('assessments.index'));

        $this->assertDatabaseCount('assessments', 0);
    }

    public function test_officer_can_discard_a_draft(): void
    {
        $draft = AssessmentDraft::factory()->create(['cycle_label' => 'Wrong cycle']);

        $this->signIn(User::factory()->complianceOfficer()->create())
            ->delete(route('assessments.drafts.destroy', $draft))
            ->assertRedirect(route('assessments.index'))
            ->assertSessionHas('status', 'The draft Wrong cycle was discarded.');

        $this->assertModelMissing($draft);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assessment.draft_discarded', 'auditable_id' => $draft->id]);
    }

    #[TestWith([Role::ComplianceOfficer, true])]
    #[TestWith([Role::ExecutiveReviewer, false])]
    #[TestWith([Role::Admin, false])]
    public function test_only_officers_work_on_drafts(Role $role, bool $allowed): void
    {
        $user = User::factory()->create(['role' => $role]);
        $draft = AssessmentDraft::factory()->create();

        $this->assertSame($allowed, $user->can('create', AssessmentDraft::class));
        $this->assertSame($allowed, $user->can('update', $draft));
        $this->signIn($user)->get(route('assessments.drafts.show', $draft))->assertStatus($allowed ? 200 : 403);
    }

    public function test_guest_is_sent_to_sign_in(): void
    {
        $draft = AssessmentDraft::factory()->create();

        $this->get(route('assessments.drafts.show', $draft))->assertRedirect(route('login'));
        $this->patchJson(route('assessments.drafts.update', $draft))->assertUnauthorized();
    }
}
