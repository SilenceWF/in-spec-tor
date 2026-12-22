<?php

namespace Tests\Feature;

use App\Models\Form;
use App\Models\Submission;
use App\Support\SystemCheck;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** Form E41-7 (goods receiving) next to E13-1 (loading): identity in the PDF, the temperature limit, tabs, export, chooser. */
class ReceivingFormTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function receiving(array $override = []): array
    {
        $goods = array_fill_keys(['c05', 'c06', 'c07', 'c08', 'c09', 'c10', 'c11', 'c12'], 'yes');
        $vehicle = array_fill_keys(['c01', 'c02', 'c03', 'c04'], 'yes');

        return array_replace([
            'inspected_at' => '2026-03-02T09:10', 'document' => 'ΠΠΡ-Α01-9001', 'site' => 'Α01', 'supplier' => 'Dates Co',
            'carrier' => 'Trans-Hellas', 'vehicle' => 'ΥΝΑ-5555', 'goods_checks' => $goods, 'vehicle_checks' => $vehicle, 'deviations' => '',
        ], $override);
    }

    private function receive(array $answers = [], string $who = 'submitter')
    {
        return $this->actingAs($this->person($who))->post('/inspections/new/receiving-inspection', [
            'action' => 'submit', 'data' => $this->receiving($answers), 'signature_data' => ['signature' => self::signature()],
        ]);
    }

    public function test_the_pack_installs_both_forms_with_their_identity(): void
    {
        $loading = Form::where('key', 'loading-inspection')->firstOrFail()->definition();
        $receiving = Form::where('key', 'receiving-inspection')->firstOrFail()->definition();
        $this->assertSame('Ε13-1', $loading->recordCode());
        $this->assertSame('Ε41-7', $receiving->recordCode());
        $this->assertSame('1_ 03/12/2026', $loading->recordEdition());
        $this->assertSame('1_ 03/12/2026', $receiving->recordEdition());
        $this->assertSame(['ΠΠΡ'], $receiving->field('document')['prefixes']);
        // Goods first, then the vehicle; the paper numbers are kept.
        $this->assertSame(['5', '6', '7', '8', '9', '10', '11', '12'], array_column($receiving->field('goods_checks')['items'], 'n'));
        $this->assertSame(['1', '2', '3', '4'], array_column($receiving->field('vehicle_checks')['items'], 'n'));
        $steps = array_map(fn ($s) => $s['fields'][0]['key'], $receiving->steps());
        $this->assertLessThan(array_search('vehicle_checks', $steps, true), array_search('goods_checks', $steps, true));
    }

    public function test_the_pdf_header_carries_code_title_and_edition_of_the_record_version(): void
    {
        $s = $this->submitted();
        $captured = null;
        View::composer('pdf.inspection', function ($view) use (&$captured) {
            $captured = $view->getData();
        });
        $me = $this->person('submitter');
        $this->actingAs($me)->get("/inspections/{$s->reference}/pdf")->assertOk();
        $html = view('pdf.inspection', $captured)->render();
        $this->assertMatchesRegularExpression('/Ε13-1&nbsp;&nbsp;\|&nbsp;&nbsp;Έντυπο Ελέγχου Φόρτωσης/u', $html);
        $this->assertStringContainsString('Έκδοση: 1_ 03/12/2026', $html);

        // A later edition does not rewrite the older record: it keeps the edition it was filled on.
        $form = $s->form;
        $d = $form->definition()->d;
        $d['record']['edition'] = '2_ 01/01/2027';
        $form->publish($d, 'builder');
        $captured = null;
        $this->actingAs($me)->get("/inspections/{$s->reference}/pdf")->assertOk();
        $this->assertStringContainsString('Έκδοση: 1_ 03/12/2026', view('pdf.inspection', $captured)->render());
        $new = $this->submitted();
        $captured = null;
        $this->actingAs($me)->get("/inspections/{$new->reference}/pdf")->assertOk();
        $this->assertStringContainsString('Έκδοση: 2_ 01/01/2027', view('pdf.inspection', $captured)->render());
    }

    public function test_a_receipt_is_saved_with_its_own_numbering_and_the_receipt_pdf_works(): void
    {
        $this->receive()->assertSessionHasNoErrors();
        $s = Submission::latest('id')->firstOrFail();
        $this->assertMatchesRegularExpression('/^REC-\d{4}-0001$/', $s->reference);
        $this->assertSame('Dates Co', $s->title);
        $this->assertFalse($s->has_deviation);
        $this->assertSame('ΠΠΡ-Α01-9001', $s->documentNumber());
        $this->actingAs($this->person('submitter'))->get("/inspections/{$s->reference}/pdf")->assertOk();
        // The loading form keeps its own counter.
        $this->assertMatchesRegularExpression('/^INS-\d{4}-0001$/', $this->submitted()->reference);
    }

    public function test_only_the_receipt_prefix_is_accepted_on_the_receipt(): void
    {
        $this->receive(['document' => 'ΤΔΑ-Α01-123'])->assertSessionHasErrors('data.document');
        $this->receive(['supplier' => ''])->assertSessionHasErrors('data.supplier');
        $this->assertSame(0, Submission::count());
    }

    public function test_a_temperature_over_the_limit_is_a_deviation_and_needs_the_text(): void
    {
        $this->receive(['temperature' => '6'])->assertSessionHasNoErrors();
        $this->assertFalse(Submission::latest('id')->firstOrFail()->has_deviation);
        $this->receive(['temperature' => '4,5'])->assertSessionHasNoErrors();
        $this->assertSame('4.5', Submission::latest('id')->firstOrFail()->answers['temperature']);

        $before = Submission::count();
        $this->receive(['temperature' => '7.5'])->assertSessionHasErrors('data.deviations');
        $this->assertSame($before, Submission::count());
        $this->receive(['temperature' => 'warm'])->assertSessionHasErrors('data.temperature');

        $this->receive(['temperature' => '7.5', 'deviations' => 'Dates arrived warm, held for QC.'])->assertSessionHasNoErrors();
        $s = Submission::latest('id')->firstOrFail();
        $this->assertTrue($s->has_deviation);
        $this->actingAs($this->person('submitter'))->get("/inspections/{$s->reference}")->assertSee('7.5 °C')->assertSee('max 6 °C');
        // The measurement is optional when no dates are received.
        $this->receive(['temperature' => ''])->assertSessionHasNoErrors();
    }

    public function test_the_list_has_a_tab_per_form_and_reviewers_also_get_all(): void
    {
        $this->submitted();
        $this->receive()->assertSessionHasNoErrors();
        $loading = Submission::where('reference', 'like', 'INS-%')->firstOrFail();
        $receipt = Submission::where('reference', 'like', 'REC-%')->firstOrFail();
        $me = $this->person('submitter');

        $link = fn (Submission $x) => 'href="'.url('/inspections/'.$x->reference).'"';

        // Default tab = first form; the other tab lists the receipts.
        $this->actingAs($me)->get('/inspections')->assertOk()->assertSee($link($loading), false)->assertDontSee($link($receipt), false);
        $this->actingAs($me)->get('/inspections?form=receiving-inspection')->assertOk()->assertSee($link($receipt), false)->assertDontSee($link($loading), false);
        // "all" is for people who see everything; a submitter asking for it still gets a form tab.
        $this->actingAs($me)->get('/inspections?form=all')->assertOk()->assertDontSee($link($receipt), false)->assertDontSee('?form=all');

        $reviewer = $this->person('reviewer');
        $this->actingAs($reviewer)->get('/inspections?form=all')->assertOk()->assertSee($link($loading), false)->assertSee($link($receipt), false);
        $this->actingAs($reviewer)->get('/inspections')->assertOk()->assertSee('form=all', false)->assertSee('form=receiving-inspection', false);
    }

    public function test_the_excel_export_follows_the_tab(): void
    {
        $this->submitted();
        $this->receive()->assertSessionHasNoErrors();
        $reviewer = $this->person('reviewer');
        $names = [];
        foreach (['loading-inspection', 'receiving-inspection', 'all'] as $tab) {
            $r = $this->actingAs($reviewer)->get('/inspections/export.xlsx?form='.$tab)->assertOk();
            $this->assertStringContainsString('spreadsheetml', (string) $r->headers->get('Content-Type'));
            $names[$tab] = (string) $r->headers->get('Content-Disposition');
        }
        $this->assertStringContainsString('loading-inspection', $names['loading-inspection']);
        $this->assertStringContainsString('receiving-inspection', $names['receiving-inspection']);
        $this->assertStringNotContainsString('inspection-', str_replace('inspections-', '', $names['all']));
    }

    public function test_new_asks_which_form_when_there_are_two_and_goes_straight_when_there_is_one(): void
    {
        $me = $this->person('submitter');
        $this->actingAs($me)->get('/inspections/new')->assertOk()
            ->assertSee('/inspections/new/loading-inspection', false)->assertSee('/inspections/new/receiving-inspection', false)->assertSee('Ε41-7');
        $this->actingAs($me)->get('/')->assertOk()->assertSee('/inspections/new/receiving-inspection', false);

        Form::where('key', 'receiving-inspection')->update(['is_active' => false]);
        $this->actingAs($me)->get('/inspections/new')->assertRedirect('/inspections/new/loading-inspection');
        // With one form there are no tabs and every record is listed.
        $this->actingAs($me)->get('/inspections')->assertOk()->assertDontSee('form=all', false);
    }

    public function test_reviewers_cannot_open_the_receipt_form_to_write(): void
    {
        $reviewer = $this->person('reviewer');
        $this->actingAs($reviewer)->get('/inspections/new')->assertForbidden();
        $this->actingAs($reviewer)->post('/inspections/new/receiving-inspection', ['action' => 'submit', 'data' => $this->receiving()])->assertForbidden();
    }

    /** The PDF html of a record, as the controller hands it to the view. */
    private function pdfHtml(Submission $s): string
    {
        $captured = null;
        View::composer('pdf.inspection', function ($view) use (&$captured) {
            $captured = $view->getData();
        });
        $this->actingAs($this->person('submitter'))->get("/inspections/{$s->reference}/pdf")->assertOk();

        return view('pdf.inspection', $captured)->render();
    }

    public function test_a_record_filled_before_the_code_was_set_still_prints_the_code_but_no_edition(): void
    {
        // The form had no code or edition when this record was made…
        $form = Form::where('key', 'loading-inspection')->firstOrFail();
        $d = $form->definition()->d;
        $with = $d['record'];
        $d['record']['code'] = null;
        $d['record']['edition'] = null;
        $form->publish($d, 'builder');
        $old = $this->submitted();
        $this->assertSame('', $old->definition()->recordCode());

        // …and the code was added afterwards.
        $d['record'] = $with;
        $form->refresh()->publish($d, 'builder');
        $html = $this->pdfHtml($old);
        $this->assertMatchesRegularExpression('/>\s*Ε13-1\s*<\/strong>/u', $html, 'the big code at the top right');
        $this->assertStringContainsString('Ε13-1&nbsp;&nbsp;|&nbsp;&nbsp;Έντυπο Ελέγχου Φόρτωσης', $html);
        $this->assertStringNotContainsString('Έκδοση:', $html);
        $this->assertSame('Ε13-1', $old->fresh()->formCode());

        // A record made on the new version prints both.
        $new = $this->submitted();
        $html = $this->pdfHtml($new);
        $this->assertMatchesRegularExpression('/>\s*Ε13-1\s*<\/strong>/u', $html);
        $this->assertStringContainsString('Έκδοση: 1_ 03/12/2026', $html);
        // The list shows the code as well.
        $this->actingAs($this->person('submitter'))->get('/inspections')->assertSee('Ε13-1');
    }

    public function test_the_system_check_warns_about_a_form_without_code_or_edition(): void
    {
        $identity = fn () => collect(app(SystemCheck::class)->report())->where('key', 'form_identity')->count();
        $this->actingAs($this->person('admin'));
        $this->assertSame(0, $identity());

        $form = Form::where('key', 'receiving-inspection')->firstOrFail();
        $d = $form->definition()->d;
        $d['record']['edition'] = null;
        $form->publish($d, 'builder');
        $this->assertSame(1, $identity());
    }
}
