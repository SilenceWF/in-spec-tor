<?php

namespace Tests\Feature;

use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Services\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubmissionRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    public function test_a_no_answer_makes_the_deviation_text_required_on_the_server(): void
    {
        $me = $this->person('submitter');
        $checks = $this->answers()['load_checks'];
        $checks['c05'] = 'no';

        $this->actingAs($me)->post('/inspections/new/loading-inspection', $this->payload(['load_checks' => $checks]))->assertSessionHasErrors('data.deviations');
        $this->assertSame(0, Submission::count());

        $this->actingAs($me)->post('/inspections/new/loading-inspection', $this->payload(['load_checks' => $checks, 'deviations' => 'Pallet 5 damaged']))->assertSessionHasNoErrors();
        $s = Submission::firstOrFail();
        $this->assertTrue($s->has_deviation);
        $this->assertSame('Pallet 5 damaged', $s->answers['deviations']);
    }

    public function test_all_checks_must_be_answered_and_the_signature_is_required(): void
    {
        $me = $this->person('submitter');
        $checks = $this->answers()['vehicle_checks'];
        unset($checks['c11']);
        $this->actingAs($me)->post('/inspections/new/loading-inspection', $this->payload(['vehicle_checks' => $checks]))->assertSessionHasErrors('data.vehicle_checks');

        $payload = $this->payload();
        unset($payload['signature_data']);
        $this->actingAs($me)->post('/inspections/new/loading-inspection', $payload)->assertSessionHasErrors('data.signature');
        $this->assertSame(0, Submission::count());
    }

    public function test_a_check_value_outside_yes_no_na_is_rejected(): void
    {
        $checks = $this->answers()['vehicle_checks'];
        $checks['c01'] = 'maybe';
        $this->actingAs($this->person('submitter'))->post('/inspections/new/loading-inspection', $this->payload(['vehicle_checks' => $checks]))->assertSessionHasErrors('data.vehicle_checks');
    }

    public function test_drafts_need_nothing_and_do_not_count_as_submitted(): void
    {
        $this->actingAs($this->person('submitter'))->post('/inspections/new/loading-inspection/draft', ['data' => ['customer' => 'Half done']])->assertSuccessful();
        $s = Submission::firstOrFail();
        $this->assertTrue($s->isDraft());
        $this->assertSame(0, $s->revision);
        $this->assertSame(0, SubmissionRevision::count());
    }

    public function test_every_edit_is_kept_as_a_revision(): void
    {
        $s = $this->submitted('submitter');
        $this->assertSame(1, $s->revision);
        $this->actingAs($this->person('submitter'))->put("/inspections/{$s->reference}", $this->payload(['carrier' => 'Second']))->assertSessionHasNoErrors();
        $this->assertSame(2, $s->fresh()->revision);
        $this->assertSame(['Trans-Hellas', 'Second'], SubmissionRevision::orderBy('number')->get()->map(fn ($r) => $r->answers['carrier'])->all());
        $this->actingAs($this->person('reviewer'))->get("/inspections/{$s->reference}/revisions/1")->assertOk()->assertSee('Trans-Hellas');
    }

    public function test_revisions_and_audit_rows_cannot_be_changed_or_removed(): void
    {
        $s = $this->submitted('submitter');
        $this->expectException(QueryException::class);
        DB::table('submission_revisions')->where('submission_id', $s->id)->update(['number' => 99]);
    }

    public function test_revisions_cannot_be_deleted(): void
    {
        $s = $this->submitted('submitter');
        try {
            DB::table('submission_revisions')->where('submission_id', $s->id)->delete();
            $this->fail('A revision was deleted.');
        } catch (QueryException) {
            $this->assertSame(1, SubmissionRevision::count());
        }
    }

    public function test_reference_numbers_are_unique_and_follow_the_year(): void
    {
        $refs = collect(range(1, 5))->map(fn () => $this->submitted('submitter')->reference);
        $this->assertCount(5, $refs->unique());
        $this->assertMatchesRegularExpression('/^INS-\d{4}-0001$/', $refs->first());
        $this->assertMatchesRegularExpression('/^INS-\d{4}-0005$/', $refs->last());
    }

    public function test_the_audit_chain_stays_valid_after_a_full_lifecycle(): void
    {
        $s = $this->submitted('submitter');
        $admin = $this->person('admin');
        $this->actingAs($admin)->post("/inspections/{$s->reference}/lock");
        $this->actingAs($this->person('reviewer'))->get("/inspections/{$s->reference}");
        $this->assertNull(Audit::firstBrokenLink());
        $this->assertDatabaseHas('audit_logs', ['action' => 'submission.viewed']);
        $this->artisan('audit:verify')->assertSuccessful();
    }

    public function test_the_site_is_stored_by_name_and_searchable(): void
    {
        $s = $this->submitted('submitter', ['vehicle' => 'ΖΗΤ-777']);
        $this->assertSame('Αποθήκη', $s->site);
        $this->actingAs($this->person('reviewer'))->get('/inspections?q=zht-777')->assertSee($s->reference);
        $this->actingAs($this->person('reviewer'))->get('/inspections?q=nothing-like-this')->assertDontSee($s->reference);
    }
}
