<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\Submission;
use App\Services\Submissions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** The document number as prefix · site code · number, the sites behind it, and the PDF without photos. */
class DocumentRowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function submit(array $answers, string $who = 'submitter')
    {
        return $this->actingAs($this->person($who))->post('/inspections/new/loading-inspection', $this->payload($answers));
    }

    public function test_the_pack_brings_the_sites_with_their_codes(): void
    {
        $this->assertSame(['Α01' => 'Αποθήκη', 'Λ01' => 'Logistics'], Site::pluck('name', 'code')->all());
        // Installing again never overwrites a name changed in Admin or duplicates a site.
        Site::where('code', 'Α01')->update(['name' => 'Κεντρική αποθήκη']);
        $this->installDemo();
        $this->assertSame('Κεντρική αποθήκη', Site::where('code', 'Α01')->value('name'));
        $this->assertSame(2, Site::count());
    }

    public function test_the_site_is_taken_from_the_document_number(): void
    {
        // Whatever the form posts for the site, the code inside the document number decides.
        $this->submit(['document' => 'ΔΑΠ-Λ01-4567', 'site' => 'Α01'])->assertSessionHasNoErrors();
        $s = Submission::latest('id')->firstOrFail();
        $this->assertSame('ΔΑΠ-Λ01-4567', $s->answers['document']);
        $this->assertSame('Λ01', $s->answers['site']);
        $this->assertSame('Logistics', $s->site);
        $this->actingAs($this->person('submitter'))->get("/inspections/{$s->reference}")->assertOk()->assertSee('Logistics')->assertSee('ΔΑΠ-Λ01-4567');
    }

    public function test_the_third_prefix_and_the_site_banner_are_there(): void
    {
        $this->submit(['document' => 'ΠΔΣ-Α01-777'])->assertSessionHasNoErrors();
        $this->assertSame('ΠΔΣ-Α01-777', Submission::latest('id')->firstOrFail()->answers['document']);

        $this->actingAs($this->person('submitter'))->get('/inspections/new/loading-inspection')->assertOk()
            ->assertSee('value="ΠΔΣ"', false)->assertSee(__('ui.document.site_is'))->assertSee('x-text="siteName(doc.site)"', false);
    }

    public function test_bad_document_numbers_are_refused(): void
    {
        foreach (['ΤΔΑ-Α01-12ab', 'XYZ-Α01-123', 'ΤΔΑ-Ζ99-123', 'ΤΔΑ-123', 'ΤΔΑ-Α01-', "ΤΔΑ-Α01-1' OR 1=1"] as $bad) {
            $this->submit(['document' => $bad])->assertSessionHasErrors('data.document');
        }
        $this->assertSame(0, Submission::count());

        // A site switched off in Admin can no longer be chosen…
        Site::where('code', 'Λ01')->update(['is_active' => false]);
        $this->submit(['document' => 'ΤΔΑ-Λ01-123'])->assertSessionHasErrors('data.document');
    }

    public function test_a_record_keeps_a_site_that_was_switched_off_later(): void
    {
        $this->submit(['document' => 'ΤΔΑ-Λ01-5555'])->assertSessionHasNoErrors();
        $s = Submission::latest('id')->firstOrFail();
        Site::where('code', 'Λ01')->update(['is_active' => false]);

        $this->actingAs($this->person('admin'))->put("/inspections/{$s->reference}", $this->payload(['document' => 'ΤΔΑ-Λ01-5555', 'carrier' => 'Other']))->assertSessionHasNoErrors();
        $this->assertSame('Other', $s->fresh()->answers['carrier']);
    }

    public function test_the_form_shows_three_parts_in_one_row_with_the_sites(): void
    {
        $this->actingAs($this->person('submitter'))->get('/inspections/new/loading-inspection')->assertOk()
            ->assertSee('doc.prefix', false)->assertSee('doc.site', false)->assertSee('doc.number', false)
            ->assertSee('value="ΔΑΠ"', false)->assertSee('value="Α01"', false)->assertSee('value="Λ01"', false);
    }

    public function test_only_admins_manage_sites_and_codes_stay_unique(): void
    {
        $this->actingAs($this->person('submitter'))->get('/admin/sites')->assertForbidden();
        $admin = $this->person('admin');
        $this->actingAs($admin)->get('/admin/sites')->assertOk()->assertSee('Α01');

        $this->actingAs($admin)->post('/admin/sites', ['code' => 'ν25', 'name' => 'Νέα εγκατάσταση'])->assertSessionHasNoErrors();
        $site = Site::where('code', 'Ν25')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', ['action' => 'site.created']);
        $this->actingAs($admin)->post('/admin/sites', ['code' => 'Ν25', 'name' => 'Άλλη'])->assertSessionHasErrors('code');
        $this->actingAs($admin)->post('/admin/sites', ['code' => 'bad code!', 'name' => 'X'])->assertSessionHasErrors('code');

        $this->actingAs($admin)->put("/admin/sites/{$site->id}", ['code' => 'Ν25', 'name' => 'Μετονομασμένη'])->assertSessionHasNoErrors();
        $this->assertFalse($site->fresh()->is_active);   // the box was not ticked: switched off
        $this->assertSame('Μετονομασμένη', $site->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'site.updated']);
    }

    public function test_the_pdf_has_no_inspection_photos(): void
    {
        $this->submit([])->assertSessionHasNoErrors();
        $plain = Submission::latest('id')->firstOrFail();

        $this->submit([])->assertSessionHasNoErrors();
        $with = Submission::latest('id')->firstOrFail();
        $img = imagecreatetruecolor(60, 40);
        ob_start();
        imagejpeg($img);
        $jpeg = (string) ob_get_clean();
        $photo = app(Submissions::class)->attachPhoto($with, 'photos', UploadedFile::fake()->createWithContent('p.jpg', $jpeg), $this->person('submitter'));
        $with->forceFill(['answers' => $with->answers + ['photos' => [$photo->id]]])->save();

        $me = $this->person('admin');
        $images = fn (Submission $s) => substr_count((string) $this->actingAs($me)->get("/inspections/{$s->reference}/pdf")->assertOk()->getContent(), '/Subtype /Image');
        $this->assertGreaterThan(0, $images($plain)); // the signature is there
        $this->assertSame($images($plain), $images($with));
        // The photo itself is still on the record page.
        $this->actingAs($me)->get("/inspections/{$with->reference}")->assertOk()->assertSee('/attachments/'.$photo->id, false);
    }
}
