<?php

namespace Tests\Feature;

use App\Models\Submission;
use App\Services\Submissions;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Who may do what: submitters create and edit their own, reviewers only read, admins control everything. */
class SubmissionAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    public function test_submitter_creates_edits_and_never_deletes(): void
    {
        $s = $this->submitted('submitter');
        $this->assertSame(Submission::SUBMITTED, $s->status);
        $this->assertStringStartsWith('INS-', $s->reference);

        $me = $this->person('submitter');
        $this->actingAs($me)->get("/inspections/{$s->reference}")->assertOk();
        $this->actingAs($me)->get("/inspections/{$s->reference}/edit")->assertOk();
        $this->actingAs($me)->put("/inspections/{$s->reference}", $this->payload(['carrier' => 'Other Carrier']))->assertRedirect();
        $this->assertSame('Other Carrier', $s->fresh()->answers['carrier']);

        $this->actingAs($me)->delete("/inspections/{$s->reference}")->assertForbidden();
        $this->actingAs($me)->post("/inspections/{$s->reference}/lock")->assertForbidden();
        $this->assertNull($s->fresh()->deleted_at);
    }

    public function test_submitters_see_only_their_own(): void
    {
        $mine = $this->submitted('submitter');
        $theirs = $this->submitted('operator');
        $me = $this->person('submitter');

        $this->actingAs($me)->get("/inspections/{$theirs->reference}")->assertForbidden();
        $this->actingAs($me)->put("/inspections/{$theirs->reference}", $this->payload())->assertForbidden();
        $this->actingAs($me)->get('/inspections')->assertSee($mine->reference)->assertDontSee($theirs->reference);
    }

    public function test_reviewer_sees_every_submitted_inspection_but_not_drafts(): void
    {
        $a = $this->submitted('submitter');
        $b = $this->submitted('operator');
        $this->actingAs($this->person('operator'))->post('/inspections/new/loading-inspection/draft', ['data' => ['customer' => 'Draft only']])->assertSuccessful();
        $draft = Submission::latest('id')->first();
        $this->assertTrue($draft->isDraft());

        $reviewer = $this->person('reviewer');
        $this->actingAs($reviewer)->get('/inspections')->assertSee($a->reference)->assertSee($b->reference)->assertDontSee($draft->reference);
        $this->actingAs($reviewer)->get("/inspections/{$a->reference}")->assertOk()->assertDontSee("/inspections/{$a->reference}/edit");
        $this->actingAs($reviewer)->get("/inspections/{$draft->reference}")->assertForbidden();
        $this->actingAs($reviewer)->get('/inspections/export.xlsx')->assertOk();
        $this->actingAs($reviewer)->get("/inspections/{$a->reference}/pdf")->assertOk();
    }

    public function test_reviewer_cannot_change_anything(): void
    {
        $s = $this->submitted('submitter');
        $r = $this->person('reviewer');
        $ref = $s->reference;

        $this->actingAs($r)->get("/inspections/{$ref}/edit")->assertForbidden();
        $this->actingAs($r)->get('/inspections/new/loading-inspection')->assertForbidden();
        $this->actingAs($r)->post('/inspections/new/loading-inspection', $this->payload())->assertForbidden();
        $this->actingAs($r)->post('/inspections/new/loading-inspection/draft', ['data' => []])->assertForbidden();
        $this->actingAs($r)->put("/inspections/{$ref}", $this->payload(['carrier' => 'Hacked']))->assertForbidden();
        $this->actingAs($r)->put("/inspections/{$ref}/draft", ['data' => []])->assertForbidden();
        $this->actingAs($r)->post("/inspections/{$ref}/photos")->assertForbidden();
        $this->actingAs($r)->delete("/inspections/{$ref}")->assertForbidden();
        $this->actingAs($r)->post("/inspections/{$ref}/lock")->assertForbidden();
        $this->actingAs($r)->post("/inspections/{$ref}/unlock")->assertForbidden();
        $this->actingAs($r)->post("/inspections/{$ref}/restore")->assertForbidden();
        $this->assertSame('Trans-Hellas', $s->fresh()->answers['carrier']);
        $this->assertNull($s->fresh()->deleted_at);
    }

    /** Every write route in the app must refuse a reviewer (except sign-out, language and theme). */
    public function test_reviewer_gets_403_on_every_write_route(): void
    {
        $s = $this->submitted('submitter');
        $reviewer = $this->person('reviewer');
        $allowed = ['logout', 'locale', 'theme', 'login', 'auth.microsoft', 'setup'];

        foreach (Route::getRoutes() as $route) {
            $methods = array_diff($route->methods(), ['GET', 'HEAD']);
            $name = (string) $route->getName();
            if (! $methods || in_array($name, $allowed, true) || str_starts_with($name, 'setup') || str_starts_with($name, 'login') || str_starts_with($name, 'ignition') || str_starts_with($name, 'storage')) {
                continue;
            }
            $uri = preg_replace(['/\{reference\}/', '/\{submission\}/', '/\{form\}/', '/\{attachment\}/', '/\{number\}/', '/\{[^}]+\}/'], [$s->reference, $s->reference, 'loading-inspection', '1', '1', '1'], $route->uri());
            $method = array_values($methods)[0];
            $response = $this->actingAs($reviewer)->call($method, '/'.$uri);
            $this->assertContains($response->getStatusCode(), [403, 404, 419, 302], "{$method} /{$uri} ({$name}) must not work for a reviewer, got {$response->getStatusCode()}");
            if ($response->getStatusCode() === 302) {
                $this->assertStringNotContainsString('/inspections', (string) $response->headers->get('Location'), "{$method} /{$uri} redirected like a success");
            }
        }
    }

    public function test_a_reviewer_opening_an_inspection_locks_it(): void
    {
        $s = $this->submitted('submitter');
        $me = $this->person('submitter');
        $reviewer = $this->person('reviewer');
        $this->actingAs($me)->get("/inspections/{$s->reference}/edit")->assertOk();
        $this->actingAs($me)->get("/inspections/{$s->reference}")->assertOk(); // the inspector looking does not lock
        $this->assertFalse($s->fresh()->isLocked());

        $this->actingAs($reviewer)->get("/inspections/{$s->reference}")->assertOk()->assertSee(__('ui.submission.locked_by_review', ['date' => local_dt(now()), 'name' => $reviewer->name]));
        $s->refresh();
        $this->assertTrue($s->isLocked());
        $this->assertSame('review', $s->lock_reason);
        $this->assertSame($reviewer->id, $s->locked_by_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'submission.locked', 'actor_user_id' => $reviewer->id]);

        $this->actingAs($me)->get("/inspections/{$s->reference}/edit")->assertForbidden();
        $this->actingAs($me)->put("/inspections/{$s->reference}", $this->payload(['carrier' => 'Late fix']))
            ->assertRedirect("/inspections/{$s->reference}")->assertSessionHasErrors('locked');
        $this->assertSame('Trans-Hellas', $s->fresh()->answers['carrier']);
    }

    public function test_only_opening_the_detail_page_locks(): void
    {
        $reviewer = $this->person('reviewer');
        $a = $this->submitted('submitter');
        $this->actingAs($reviewer)->get('/inspections')->assertOk();
        $this->actingAs($reviewer)->get('/inspections/export.xlsx')->assertOk();
        $this->actingAs($reviewer)->get("/inspections/{$a->reference}/pdf")->assertOk();
        $this->actingAs($reviewer)->get("/inspections/{$a->reference}/revisions/1")->assertOk();
        $this->assertFalse($a->fresh()->isLocked());

        $b = $this->submitted('operator');
        $this->actingAs($this->person('admin'))->get("/inspections/{$b->reference}")->assertOk();
        $this->assertFalse($b->fresh()->isLocked());
    }

    public function test_after_an_admin_unlocks_the_next_review_locks_again(): void
    {
        $s = $this->submitted('submitter');
        $reviewer = $this->person('reviewer');
        $this->actingAs($reviewer)->get("/inspections/{$s->reference}");
        $this->assertTrue($s->fresh()->isLocked());

        $this->actingAs($this->person('admin'))->post("/inspections/{$s->reference}/unlock");
        $this->assertFalse($s->fresh()->isLocked());
        $this->assertNull($s->fresh()->lock_reason);
        $this->actingAs($this->person('submitter'))->get("/inspections/{$s->reference}/edit")->assertOk();

        $this->actingAs($reviewer)->get("/inspections/{$s->reference}");
        $this->assertTrue($s->fresh()->isLocked());
    }

    public function test_a_stale_save_cannot_overwrite_a_locked_inspection(): void
    {
        $s = $this->submitted('submitter');
        $service = app(Submissions::class);
        $stale = Submission::find($s->id); // loaded while still editable
        $service->lockForReview($s->fresh(), $this->person('reviewer'));

        $this->expectException(ValidationException::class);
        $service->save($stale, null, $this->answers(['carrier' => 'Sneaky']) + ['__signatures' => []], $this->person('submitter'), true);
    }

    public function test_drafts_are_never_locked_by_review(): void
    {
        $this->actingAs($this->person('operator'))->post('/inspections/new/loading-inspection/draft', ['data' => ['customer' => 'x']]);
        $draft = Submission::latest('id')->first();
        app(Submissions::class)->lockForReview($draft, $this->person('reviewer'));
        $this->assertTrue($draft->fresh()->isDraft());
    }

    public function test_admin_locks_unlocks_deletes_and_restores(): void
    {
        $s = $this->submitted('submitter');
        $admin = $this->person('admin');
        $me = $this->person('submitter');

        $this->actingAs($admin)->post("/inspections/{$s->reference}/lock")->assertRedirect();
        $this->assertTrue($s->fresh()->isLocked());
        $this->actingAs($me)->get("/inspections/{$s->reference}/edit")->assertForbidden();
        $this->actingAs($me)->put("/inspections/{$s->reference}", $this->payload())->assertRedirect()->assertSessionHasErrors('locked');

        $this->actingAs($admin)->post("/inspections/{$s->reference}/unlock")->assertRedirect();
        $this->actingAs($me)->get("/inspections/{$s->reference}/edit")->assertOk();

        $this->actingAs($admin)->delete("/inspections/{$s->reference}")->assertRedirect();
        $this->assertSoftDeleted($s);
        $this->actingAs($me)->get("/inspections/{$s->reference}")->assertForbidden();
        $this->actingAs($this->person('reviewer'))->get("/inspections/{$s->reference}")->assertForbidden();
        $this->actingAs($admin)->get("/inspections/{$s->reference}")->assertOk();

        $this->actingAs($admin)->post("/inspections/{$s->reference}/restore")->assertRedirect();
        $this->assertNull($s->fresh()->deleted_at);
        foreach (['submission.locked', 'submission.unlocked', 'submission.deleted', 'submission.restored'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action]);
        }
    }

    public function test_admin_pages_are_admin_only(): void
    {
        foreach (['/admin', '/admin/users', '/admin/forms', '/admin/audit', '/admin/settings'] as $url) {
            $this->actingAs($this->person('admin'))->get($url)->assertOk();
            $this->actingAs($this->person('reviewer'))->get($url)->assertForbidden();
            $this->actingAs($this->person('submitter'))->get($url)->assertForbidden();
        }
    }
}
