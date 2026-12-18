<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    public function test_excel_and_pdf_are_generated(): void
    {
        $s = $this->submitted('submitter');

        $xlsx = $this->actingAs($this->person('reviewer'))->get('/inspections/export.xlsx');
        $xlsx->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsx->headers->get('Content-Type'));

        $pdf = $this->actingAs($this->person('submitter'))->get("/inspections/{$s->reference}/pdf");
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_a_submitter_cannot_export_the_list_or_someone_elses_pdf(): void
    {
        $theirs = $this->submitted('operator');
        $me = $this->person('submitter');
        $this->actingAs($me)->get('/inspections/export.xlsx')->assertForbidden();
        $this->actingAs($me)->get("/inspections/{$theirs->reference}/pdf")->assertForbidden();
    }

    public function test_the_dashboard_renders_with_data(): void
    {
        $this->submitted('submitter');
        $this->submitted('operator', ['load_checks' => array_replace($this->answers()['load_checks'], ['c03' => 'no']), 'deviations' => 'Insects seen']);
        $this->actingAs($this->person('admin'))->get('/admin')->assertOk()->assertSee('50');
    }
}
