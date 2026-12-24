<?php

namespace Tests\Feature;

use App\Models\Finding;
use App\Models\FindingCategory;
use App\Models\Submission;
use Illuminate\Database\QueryException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Mistakes found after an inspection, and the monthly statistics built from them. */
class FindingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->travelTo('2026-03-15 10:00:00');
    }

    private function record(Submission $s, string $note = 'Wrong item on pallet 2'): Finding
    {
        $this->actingAs($this->person('admin'))
            ->post("/inspections/{$s->reference}/findings", ['category_id' => FindingCategory::ordered()->first()->id, 'note' => $note])
            ->assertSessionHasNoErrors()->assertRedirect();

        return Finding::latest('id')->firstOrFail();
    }

    public function test_recording_a_finding_keeps_the_inspection_as_signed_and_locks_it(): void
    {
        $s = $this->submitted('submitter');
        $answers = $s->answers;

        $finding = $this->record($s);

        $s->refresh();
        $this->assertSame($answers, $s->answers);
        $this->assertTrue($s->isLocked());
        $this->assertFalse($s->has_deviation);
        $this->assertSame($this->person('admin')->id, $finding->created_by_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'finding.recorded']);
        $this->actingAs($this->person('submitter'))->put("/inspections/{$s->reference}", $this->payload(['carrier' => 'Changed']));
        $this->assertSame('Trans-Hellas', $s->fresh()->answers['carrier']);
    }

    public function test_only_admins_record_and_void(): void
    {
        $s = $this->submitted('submitter');
        $finding = $this->record($s);

        foreach (['submitter', 'reviewer'] as $who) {
            $this->actingAs($this->person($who))->post("/inspections/{$s->reference}/findings", ['category_id' => 1, 'note' => 'x'])->assertForbidden();
            $this->actingAs($this->person($who))->post("/inspections/{$s->reference}/findings/{$finding->id}/void", ['void_reason' => 'x'])->assertForbidden();
        }
        $this->assertSame(1, Finding::count());
        $this->assertNull($finding->fresh()->voided_at);
    }

    public function test_drafts_take_no_findings_and_a_note_and_category_are_required(): void
    {
        $admin = $this->person('admin');
        $this->actingAs($this->person('submitter'))->post('/inspections/new/loading-inspection', $this->payload(action: 'draft'));
        $draft = Submission::latest('id')->firstOrFail();
        $this->actingAs($admin)->post("/inspections/{$draft->reference}/findings", ['category_id' => 1, 'note' => 'x'])->assertForbidden();

        $s = $this->submitted('submitter');
        $this->actingAs($admin)->post("/inspections/{$s->reference}/findings", [])->assertSessionHasErrors(['category_id', 'note']);
    }

    public function test_voiding_needs_a_reason_and_findings_are_never_deleted(): void
    {
        $s = $this->submitted('submitter');
        $finding = $this->record($s);
        $admin = $this->person('admin');

        $this->actingAs($admin)->post("/inspections/{$s->reference}/findings/{$finding->id}/void", [])->assertSessionHasErrors('void_reason');
        $this->actingAs($admin)->post("/inspections/{$s->reference}/findings/{$finding->id}/void", ['void_reason' => 'Wrong record'])->assertSessionHasNoErrors();
        $this->assertNotNull($finding->fresh()->voided_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'finding.voided']);

        $this->expectException(QueryException::class);
        $finding->delete();
    }

    public function test_the_inspector_sees_their_own_findings_but_not_voided_ones(): void
    {
        $s = $this->submitted('submitter');
        $this->record($s, 'Visible mistake');
        $voided = $this->record($s, 'Entered by accident');
        $this->actingAs($this->person('admin'))->post("/inspections/{$s->reference}/findings/{$voided->id}/void", ['void_reason' => 'Mistake']);

        $this->actingAs($this->person('submitter'))->get("/inspections/{$s->reference}")->assertOk()
            ->assertSee('Visible mistake')->assertDontSee('Entered by accident')->assertDontSee(__('ui.finding.add'));
        $this->actingAs($this->person('reviewer'))->get("/inspections/{$s->reference}")->assertOk()
            ->assertSee('Visible mistake')->assertSee('Entered by accident')->assertDontSee(__('ui.finding.add'));
        $this->actingAs($this->person('operator'))->get("/inspections/{$s->reference}")->assertForbidden();
    }

    public function test_the_list_can_show_only_inspections_with_findings(): void
    {
        $with = $this->submitted('submitter');
        $without = $this->submitted('submitter');
        $this->record($with);

        $this->actingAs($this->person('reviewer'))->get('/inspections?finding=1')
            ->assertSee("/inspections/{$with->reference}\"", false)->assertDontSee("/inspections/{$without->reference}\"", false);
    }

    public function test_statistics_per_checker_for_one_month(): void
    {
        $a = $this->submitted('submitter');
        $this->submitted('submitter');
        $this->submitted('submitter');
        $this->submitted('submitter');
        $voidedOnly = $this->submitted('operator');
        $february = $this->submitted('operator', ['inspected_at' => '2026-02-27T10:00']);
        $deleted = $this->submitted('operator');
        $this->record($a, 'First');
        $this->record($a, 'Second');
        $this->record($february);
        $this->record($deleted);
        $voided = $this->record($voidedOnly);
        $admin = $this->person('admin');
        $this->actingAs($admin)->post("/inspections/{$voidedOnly->reference}/findings/{$voided->id}/void", ['void_reason' => 'Mistake']);
        $this->actingAs($admin)->delete("/inspections/{$deleted->reference}");

        $response = $this->actingAs($this->person('reviewer'))->get('/quality?month=2026-03')->assertOk();
        $checkers = $response->viewData('checkers')->keyBy('name');
        $first = $checkers[$this->person('submitter')->name];
        $this->assertSame([4, 1, 2, 75.0], [$first['total'], $first['flagged'], $first['findings'], $first['accuracy']]);
        $second = $checkers[$this->person('operator')->name];
        $this->assertSame([1, 0, 0, 100.0], [$second['total'], $second['flagged'], $second['findings'], $second['accuracy']]);
        $this->assertSame(80.0, $response->viewData('totals')['accuracy']);

        $this->actingAs($admin)->get('/quality?month=2026-02')->assertOk()->assertViewHas('totals', fn ($t) => $t['inspections'] === 1 && $t['findings'] === 1);
        $this->actingAs($admin)->get('/quality?month=nonsense')->assertOk();
        $this->actingAs($this->person('submitter'))->get('/quality')->assertForbidden();
        $this->actingAs($this->person('submitter'))->get('/quality/export.xlsx')->assertForbidden();
    }

    public function test_excel_keeps_typed_text_as_text(): void
    {
        $s = $this->submitted('submitter');
        $this->record($s, '=1+1');

        $response = $this->actingAs($this->person('admin'))->get('/quality/export.xlsx?month=2026-03')->assertOk();
        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, $response->streamedContent());
        $book = IOFactory::load($file);
        unlink($file);

        $this->assertSame(2, $book->getSheetCount());
        $cell = $book->getSheet(1)->getCell('H2');
        $this->assertSame('=1+1', $cell->getValue());
        $this->assertSame('s', $cell->getDataType());
        $this->assertSame(1, (int) $book->getSheet(0)->getCell('C2')->getValue());
    }

    public function test_admins_manage_the_categories(): void
    {
        $admin = $this->person('admin');
        $this->assertSame(6, FindingCategory::count());
        $this->actingAs($admin)->post('/admin/finding-categories', ['name' => 'Damaged goods'])->assertSessionHasNoErrors();
        $category = FindingCategory::where('name', 'Damaged goods')->firstOrFail();
        $this->actingAs($admin)->put("/admin/finding-categories/{$category->id}", ['name' => 'Damaged'])->assertSessionHasNoErrors();
        $this->assertFalse($category->fresh()->is_active);

        $s = $this->submitted('submitter');
        $this->actingAs($admin)->post("/inspections/{$s->reference}/findings", ['category_id' => $category->id, 'note' => 'x'])->assertSessionHasErrors('category_id');
        $this->actingAs($this->person('reviewer'))->get('/admin/finding-categories')->assertForbidden();
    }
}
