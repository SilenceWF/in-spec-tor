<?php

namespace Tests\Feature;

use App\Models\FieldSuggestion;
use App\Models\Submission;
use App\Services\ErpLookup;
use App\Services\UserSignature;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

/** "Everything compliant" in one tap, vehicle/load sections, document number, saved signature, ERP lookup. */
class FasterFormTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        Storage::fake('local');
    }

    private function submit(array $answers = [], array $extra = [], string $who = 'submitter')
    {
        return $this->actingAs($this->person($who))->post('/inspections/new/loading-inspection', array_replace_recursive($this->payload($answers), $extra));
    }

    public function test_one_tap_confirms_every_item_in_a_section(): void
    {
        // The browser still posts the radios, but a bare "all" is enough on the server.
        $this->submit(['vehicle_checks' => [], 'load_checks' => []], ['methods' => ['vehicle_checks' => 'all', 'load_checks' => 'all']])->assertSessionHasNoErrors();

        $s = Submission::latest('id')->firstOrFail();
        $this->assertSame(array_fill_keys(['c01', 'c02', 'c11'], 'yes'), $s->answers['vehicle_checks']);
        $this->assertCount(8, $s->answers['load_checks']);
        $this->assertEquals(['vehicle_checks' => 'all', 'load_checks' => 'all'], $s->answers['_meta']['methods']);
        $this->assertFalse($s->has_deviation);
    }

    public function test_a_tampered_all_never_turns_a_deviation_into_compliance(): void
    {
        $load = $this->answers()['load_checks'];
        $load['c05'] = 'no';
        $this->submit(['load_checks' => $load, 'deviations' => 'Wrong batch'], ['methods' => ['vehicle_checks' => 'all', 'load_checks' => 'all']])->assertSessionHasNoErrors();

        $s = Submission::latest('id')->firstOrFail();
        $this->assertSame('no', $s->answers['load_checks']['c05']);
        $this->assertSame('items', $s->answers['_meta']['methods']['load_checks']);
        $this->assertTrue($s->has_deviation);
    }

    public function test_a_deviation_in_either_section_requires_the_deviation_text(): void
    {
        $vehicle = $this->answers()['vehicle_checks'];
        $vehicle['c11'] = 'no';
        $this->submit(['vehicle_checks' => $vehicle])->assertSessionHasErrors('data.deviations');
        $this->submit(['vehicle_checks' => $vehicle, 'deviations' => 'Seal missing'])->assertSessionHasNoErrors();
        $this->assertTrue(Submission::latest('id')->firstOrFail()->has_deviation);
    }

    public function test_an_unanswered_section_is_still_refused(): void
    {
        $this->submit(['load_checks' => []])->assertSessionHasErrors('data.load_checks');
    }

    public function test_the_document_number_is_shown_big_beside_the_reference(): void
    {
        $s = $this->submitted('submitter', ['document' => 'ΤΔΑ-Α01-98765']);
        $this->assertSame('ΤΔΑ-Α01-98765', $s->documentNumber());
        $this->actingAs($this->person('submitter'))->get("/inspections/{$s->reference}")->assertOk()->assertSee('ΤΔΑ-Α01-98765')->assertSee('text-5xl', false);
        $this->actingAs($this->person('submitter'))->get('/inspections')->assertOk()->assertSee('ΤΔΑ-Α01-98765');
        // The paper numbers stay: vehicle checks are 1, 2 and 11.
        $this->actingAs($this->person('submitter'))->get("/inspections/{$s->reference}")->assertSeeInOrder(['>1<', '>2<', '>11<'], false);
    }

    public function test_another_document_for_the_same_vehicle_carries_the_vehicle_details_over(): void
    {
        $s = $this->submitted('submitter', ['document' => 'ΤΔΑ-Α01-10001', 'customer' => 'Alpha Retail', 'carrier' => 'Aegean Freight', 'vehicle' => 'ΖΗΤ-555']);
        $me = $this->person('submitter');

        $this->actingAs($me)->get("/inspections/{$s->reference}")->assertSee(__('ui.submission.next_document'));
        $this->actingAs($me)->post("/inspections/{$s->reference}/next")->assertRedirect();

        $draft = Submission::latest('id')->firstOrFail();
        $this->assertNotSame($s->id, $draft->id);
        $this->assertTrue($draft->isDraft());
        $this->assertSame('ΖΗΤ-555', $draft->answers['vehicle']);
        $this->assertSame('Aegean Freight', $draft->answers['carrier']);
        $this->assertSame('Α01', $draft->answers['site']);
        $this->assertSame($s->answers['vehicle_checks'], $draft->answers['vehicle_checks']);
        $this->assertArrayNotHasKey('document', $draft->answers);
        $this->assertArrayNotHasKey('customer', $draft->answers);
        $this->assertArrayNotHasKey('load_checks', $draft->answers);
        $this->assertSame($s->reference, $draft->answers['_meta']['reused']['vehicle_checks']);

        // Finishing it keeps the "carried over" note, because the vehicle checks were not changed.
        $this->actingAs($me)->put("/inspections/{$draft->reference}", $this->payload(['document' => 'ΤΔΑ-Α01-10002'])['data'] ? $this->payload(['document' => 'ΤΔΑ-Α01-10002', 'vehicle' => 'ΖΗΤ-555']) : [])->assertSessionHasNoErrors();
        $this->assertSame($s->reference, $draft->fresh()->answers['_meta']['reused']['vehicle_checks']);

        // Answering the section differently drops it.
        $vehicle = $this->answers()['vehicle_checks'];
        $vehicle['c02'] = 'na';
        $this->actingAs($this->person('admin'))->put("/inspections/{$draft->reference}", $this->payload(['vehicle_checks' => $vehicle, 'document' => 'ΤΔΑ-Α01-10002']))->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('reused', $draft->fresh()->answers['_meta'] ?? []);
    }

    public function test_only_the_owner_or_an_admin_can_start_the_next_document(): void
    {
        $s = $this->submitted('submitter');
        $this->actingAs($this->person('operator'))->post("/inspections/{$s->reference}/next")->assertForbidden();
        $this->actingAs($this->person('reviewer'))->post("/inspections/{$s->reference}/next")->assertForbidden();
        $this->actingAs($this->person('admin'))->post("/inspections/{$s->reference}/next")->assertRedirect();
    }

    public function test_a_saved_signature_is_applied_with_one_tap_and_each_record_keeps_its_own_copy(): void
    {
        $me = $this->person('submitter');
        $this->actingAs($me)->get('/profile')->assertOk()->assertSee(__('ui.profile.none'));
        $this->actingAs($me)->post('/profile/signature', ['drawn' => self::signature()])->assertRedirect('/profile');
        $this->actingAs($me)->get('/profile')->assertOk()->assertSee(__('ui.profile.replace'));
        $this->assertTrue(app(UserSignature::class)->has($me->fresh()));
        $this->actingAs($me)->get('/profile/signature')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.signature_saved']);

        // The form offers it, and submitting without drawing uses it.
        $this->actingAs($me)->get('/inspections/new/loading-inspection')->assertOk()->assertSee(__('ui.profile.using_saved'), false);
        $this->actingAs($me)->post('/inspections/new/loading-inspection', ['action' => 'submit', 'data' => $this->answers(), 'signature_profile' => ['signature' => '1']])->assertSessionHasNoErrors();
        $s = Submission::latest('id')->firstOrFail();
        $this->assertSame('profile', $s->answers['_meta']['signatures']['signature']);
        $this->assertNotNull($s->attachments()->where('kind', 'signature')->first());

        // Removing it later never touches a signed record.
        $this->actingAs($me)->delete('/profile/signature')->assertRedirect('/profile');
        $this->assertFalse(app(UserSignature::class)->has($me->fresh()));
        $this->actingAs($me)->get("/inspections/{$s->reference}")->assertOk()->assertSee(__('ui.submission.sig_profile'));
        $att = $s->attachments()->where('kind', 'signature')->firstOrFail();
        $this->actingAs($me)->get("/attachments/{$att->id}")->assertOk();
    }

    public function test_a_saved_signature_cannot_be_used_when_there_is_none_or_by_someone_else(): void
    {
        $this->submit([], ['signature_data' => ['signature' => ''], 'signature_profile' => ['signature' => '1']])->assertSessionHasErrors('data.signature');

        $owner = $this->person('submitter');
        app(UserSignature::class)->storeDrawn($owner, self::signature());
        $s = $this->submitted('submitter');
        // An admin editing the owner's record cannot sign it with the admin's own saved signature.
        $admin = $this->person('admin');
        app(UserSignature::class)->storeDrawn($admin, self::signature());
        $this->actingAs($admin)->put("/inspections/{$s->reference}", ['action' => 'submit', 'data' => $this->answers(), 'signature_profile' => ['signature' => '1']])->assertSessionHasErrors('data.signature');
        $this->assertSame('drawn', $s->fresh()->answers['_meta']['signatures']['signature']);
    }

    public function test_signature_pictures_are_checked_and_resized(): void
    {
        $me = $this->person('submitter');
        $this->actingAs($me)->post('/profile/signature', ['upload' => UploadedFile::fake()->createWithContent('x.png', 'not an image')])->assertSessionHasErrors('signature');

        $img = imagecreatetruecolor(2000, 600);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagejpeg($img);
        $jpeg = (string) ob_get_clean();
        $this->actingAs($me)->post('/profile/signature', ['upload' => UploadedFile::fake()->createWithContent('sig.jpg', $jpeg)])->assertSessionHasNoErrors();
        $info = getimagesizefromstring((string) app(UserSignature::class)->bytes($me->fresh()));
        $this->assertSame(IMAGETYPE_PNG, $info[2]);
        $this->assertLessThanOrEqual(800, $info[0]);
        $this->assertLessThanOrEqual(300, $info[1]);
    }

    public function test_reviewers_have_no_profile_or_signature_routes(): void
    {
        $r = $this->person('reviewer');
        $this->actingAs($r)->get('/profile')->assertForbidden();
        $this->actingAs($r)->post('/profile/signature', ['drawn' => self::signature()])->assertForbidden();
        $this->actingAs($r)->delete('/profile/signature')->assertForbidden();
        $this->actingAs($r)->get('/erp/document?number=ABC123&form=loading-inspection')->assertForbidden();
    }

    // ── ERP ──────────────────────────────────────────────────────────────────

    private function fakeErp(): string
    {
        $dir = sys_get_temp_dir().'/erp-test-'.uniqid();
        mkdir($dir);
        $db = new PDO('sqlite:'.$dir.'/erp.sqlite');
        $db->exec('CREATE TABLE docs (doc_no TEXT, customer_name TEXT, carrier_name TEXT, site_name TEXT)');
        $db->exec('CREATE TABLE carriers_tbl (name TEXT)');
        $db->exec("INSERT INTO carriers_tbl VALUES ('Trans-Hellas'), ('Αιγαίο Μεταφορές'), ('Trans-Hellas'), ('')");
        $db->exec("INSERT INTO docs VALUES ('94532', '  Alpha   Retail ', 'Trans-Hellas', 'ΑΠΟΘΗΚΗ'), ('77001', 'Nordic Trade', NULL, 'Unknown site')");
        file_put_contents($dir.'/erp.yaml', "query: |\n  SELECT customer_name, carrier_name, site_name FROM docs WHERE doc_no = :document\nmap:\n  customer: customer_name\n  carrier: carrier_name\n  site: site_name\nlists:\n  carriers: |\n    SELECT name FROM carriers_tbl ORDER BY 1\n");
        config(['erp.enabled' => true, 'erp.driver' => 'sqlite', 'erp.database' => $dir.'/erp.sqlite', 'erp.mapping_file' => $dir.'/erp.yaml']);

        return $dir;
    }

    public function test_the_erp_fills_in_the_form_fields_from_a_document_number(): void
    {
        $this->fakeErp();
        $me = $this->person('submitter');

        $res = $this->actingAs($me)->getJson('/erp/document?number=94532&form=loading-inspection')->assertOk();
        $res->assertJson(['enabled' => true, 'found' => true, 'fields' => ['customer' => 'Alpha Retail', 'carrier' => 'Trans-Hellas']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'erp.lookup']);

        // Missing columns and sites that match no option are simply left out.
        $res = $this->actingAs($me)->getJson('/erp/document?number=77001&form=loading-inspection')->assertOk()->json();
        $this->assertSame(['customer' => 'Nordic Trade'], $res['fields']);

        $this->actingAs($me)->getJson('/erp/document?number=00000&form=loading-inspection')->assertOk()->assertJson(['enabled' => true, 'found' => false]);
    }

    public function test_the_form_offers_the_erp_lookup_only_when_it_is_set_up(): void
    {
        $me = $this->person('submitter');
        $this->actingAs($me)->get('/inspections/new/loading-inspection')->assertOk()->assertDontSee('erpUrl\u0022:\u0022http', false);
        $this->fakeErp();
        $this->actingAs($me)->get('/inspections/new/loading-inspection')->assertOk()->assertSee('erpUrl\u0022:\u0022http', false);
        config(['erp.enabled' => false]);
        $this->actingAs($me)->getJson('/erp/document?number=94532&form=loading-inspection')->assertOk()->assertExactJson(['enabled' => false]);
    }

    public function test_erp_numbers_are_checked_and_failures_never_leak_details(): void
    {
        $dir = $this->fakeErp();
        $me = $this->person('submitter');
        $this->actingAs($me)->getJson('/erp/document?number='.urlencode("1' OR '1'='1").'&form=loading-inspection')->assertStatus(422);
        $this->actingAs($me)->getJson('/erp/document?number=94532')->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->getJson('/erp/document?number=94532&form=loading-inspection')->assertUnauthorized();

        // A broken connection answers "error" and tells nothing else.
        config(['erp.database' => $dir.'/missing/erp.sqlite']);
        $res = $this->actingAs($me)->getJson('/erp/document?number=94532&form=loading-inspection')->assertOk();
        $res->assertExactJson(['enabled' => true, 'error' => true]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'erp.lookup_failed']);
    }

    public function test_dropdown_options_are_the_erp_list_plus_what_people_added(): void
    {
        $this->fakeErp();
        $me = $this->person('submitter');

        // The ERP list: de-duplicated, empty values dropped, searched without caring about case or Greek accents.
        $res = $this->actingAs($me)->getJson('/lookups/carriers')->assertOk()->json();
        $this->assertEqualsCanonicalizing(['Trans-Hellas', 'Αιγαίο Μεταφορές'], $res['items']);
        $this->assertFalse($res['can_add']);
        $this->assertTrue($res['from_erp']);
        $this->assertSame(['Αιγαίο Μεταφορές'], $this->actingAs($me)->getJson('/lookups/carriers?q='.urlencode('αιγαιο'))->json('items'));

        // New values can only be added to a list whose field allows it (vehicles), and are shared.
        $this->actingAs($me)->postJson('/lookups/carriers', ['value' => 'Fast Cargo'])->assertForbidden();
        $this->actingAs($me)->postJson('/lookups/vehicles', ['value' => 'ΥΝΑ-1234'])->assertOk()->assertJson(['value' => 'ΥΝΑ-1234', 'added' => true]);
        // The same plate written another way (Latin letters, space instead of dash) is the same plate.
        $this->actingAs($this->person('operator'))->postJson('/lookups/vehicles', ['value' => 'yna 1234'])->assertOk()->assertJson(['value' => 'ΥΝΑ-1234', 'added' => false]);
        $this->assertDatabaseCount('field_suggestions', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'suggestion.added']);
        $this->assertSame(['ΥΝΑ-1234'], $this->actingAs($this->person('operator'))->getJson('/lookups/vehicles')->json('items'));
        $this->assertTrue($this->actingAs($me)->getJson('/lookups/vehicles')->json('can_add'));

        // Bad values and unknown lists.
        foreach (["x'--", 'a', str_repeat('A', 61), '<b>x</b>'] as $bad) {
            $this->actingAs($me)->postJson('/lookups/vehicles', ['value' => $bad])->assertStatus(422);
        }
        $this->actingAs($me)->getJson('/lookups/nope')->assertNotFound();
        $this->actingAs($me)->getJson('/lookups/Bad..Name')->assertNotFound();
    }

    public function test_only_admins_remove_added_values_and_reviewers_have_no_access(): void
    {
        $this->actingAs($this->person('submitter'))->postJson('/lookups/vehicles', ['value' => 'ΙΚΒ-5555'])->assertOk();
        $row = FieldSuggestion::firstOrFail();

        $this->actingAs($this->person('submitter'))->delete("/admin/suggestions/{$row->id}")->assertForbidden();
        $this->actingAs($this->person('reviewer'))->getJson('/lookups/vehicles')->assertForbidden();
        $this->actingAs($this->person('reviewer'))->postJson('/lookups/vehicles', ['value' => 'ΙΚΒ-6666'])->assertForbidden();
        $this->actingAs($this->person('admin'))->get('/admin/suggestions')->assertOk()->assertSee('ΙΚΒ-5555');
        $this->actingAs($this->person('admin'))->delete("/admin/suggestions/{$row->id}")->assertRedirect();
        $this->assertDatabaseCount('field_suggestions', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'suggestion.removed']);
    }

    public function test_greek_document_codes_are_accepted_and_the_lists_are_checked(): void
    {
        $this->fakeErp();
        $me = $this->person('submitter');
        $this->actingAs($me)->getJson('/erp/document?number='.urlencode('ΤΔΑ-Ν25-56217').'&form=loading-inspection')->assertOk()->assertJson(['enabled' => true, 'found' => false]);

        $erp = app(ErpLookup::class);
        $this->assertNull($erp->queryProblem('SELECT name FROM carriers_tbl', false));
        $this->assertNotNull($erp->queryProblem('DELETE FROM carriers_tbl', false));
        $this->assertNotNull($erp->queryProblem('SELECT 1; SELECT 2', false));

        $dir = dirname((string) config('erp.mapping_file'));
        file_put_contents($dir.'/erp.yaml', "query: |\n  SELECT 1 AS a FROM docs WHERE doc_no = :document\nmap:\n  customer: a\nlists:\n  evil: |\n    UPDATE docs SET doc_no = 'x'\n");
        $this->expectException(\RuntimeException::class);
        $erp->mapping();
    }

    public function test_the_erp_test_command_reports_what_it_finds(): void
    {
        $this->artisan('erp:test')->assertFailed();
        $this->fakeErp();
        $this->artisan('erp:test')->expectsOutputToContain('Mapping is valid')->expectsOutputToContain('List carriers: 2 values')->assertSuccessful();
        $this->artisan('erp:test 94532')->expectsOutputToContain('customer = Alpha Retail')->assertSuccessful();
        $this->artisan('erp:test 00000')->expectsOutputToContain('no row was found')->assertSuccessful();
        $this->artisan('erp:test')->doesntExpectOutputToContain('password')->assertSuccessful();
    }

    public function test_the_setup_helpers_need_a_connection_and_safe_names(): void
    {
        config(['erp.host' => null, 'erp.username' => null, 'erp.driver' => 'dblib']);
        $this->artisan('erp:discover')->expectsOutputToContain('ERP_HOST (or ERP_IP)')->assertFailed();
        $this->artisan('erp:peek ESFIDocumentTrade --columns=Code')->assertFailed();

        config(['erp.host' => '127.0.0.1', 'erp.username' => 'reader']);
        $this->artisan('erp:peek "Docs; DROP TABLE x" --columns=Code')->expectsOutputToContain('Usage')->assertFailed();
        $this->artisan('erp:peek ESFIDocumentTrade')->expectsOutputToContain('Usage')->assertFailed();
        $this->artisan('erp:peek ESFIDocumentTrade --summary="a b"')->expectsOutputToContain('Usage')->assertFailed();
        $this->assertTrue(ErpLookup::identifier('ESFIDocumentTrade'));
        $this->assertFalse(ErpLookup::identifier('a b'));
        $this->assertFalse(ErpLookup::identifier("x'--"));
        $this->assertFalse(ErpLookup::identifier('1abc'));
    }

    public function test_only_a_single_read_only_select_is_accepted_as_the_erp_query(): void
    {
        $erp = app(ErpLookup::class);
        $this->assertNull($erp->queryProblem('SELECT a, b FROM v WHERE n = :document'));
        $this->assertNull($erp->queryProblem('WITH x AS (SELECT 1 AS a) SELECT a FROM x JOIN d ON d.n = :document;'));
        foreach ([
            'DELETE FROM v WHERE n = :document',
            'UPDATE v SET a = 1 WHERE n = :document',
            'SELECT 1 WHERE n = :document; DROP TABLE v',
            'SELECT * FROM v',
            'SELECT * INTO copy FROM v WHERE n = :document',
            'SELECT * FROM v WHERE n = :document -- x',
            'SELECT * FROM v WHERE n = :document AND 1 = (SELECT 1 FROM xp_cmdshell)',
            'EXEC sp_who',
        ] as $q) {
            $this->assertNotNull($erp->queryProblem($q), $q);
        }
    }
}
