<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A form (e.g. the loading inspection). Its definition is versioned: a submission keeps
        // the version it was filled in on, so editing the form never changes old records.
        Schema::create('forms', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('name');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('current_version_id')->nullable();
            // The builder works on a draft until an admin publishes it.
            $table->json('draft')->nullable();
            $table->unsignedInteger('draft_rev')->default(0);
            $table->foreignId('draft_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('draft_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('form_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('definition');
            $table->string('hash', 64);
            $table->string('source', 20)->default('pack');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['form_id', 'version']);
        });

        Schema::create('form_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last')->default(0);
            $table->unique(['form_id', 'year']);
        });

        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('form_id')->constrained();
            $table->foreignId('form_version_id')->constrained('form_versions');
            $table->foreignId('submitter_id')->constrained('users');
            $table->string('title')->nullable();
            // Copied from the form's "site" field so reviewers can filter and group on it.
            $table->string('site')->nullable()->index();
            $table->timestamp('inspected_at')->nullable()->index();
            $table->json('answers');
            // True when any checklist item was answered "no" (a deviation).
            $table->boolean('has_deviation')->default(false)->index();
            // draft: still being filled in · submitted: complete · locked: closed by an admin
            $table->string('status', 12)->default('draft')->index();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('lock_reason', 10)->nullable(); // review: a reviewer opened it · admin: locked by hand
            // Lower-cased, accent-free text of the answers, for search.
            $table->text('search_text')->nullable();
            // Only an admin can delete, and only softly: the record and its revisions stay.
            $table->timestamp('deleted_at')->nullable()->index();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['submitter_id', 'status']);
        });

        // Every saved state of a submission. Append-only (triggers below).
        Schema::create('submission_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->json('answers');
            $table->json('changed')->nullable();
            $table->string('status', 12);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->unique(['submission_id', 'number']);
        });

        // Photos and signatures. Kept on the private disk; served only after a permission check.
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->restrictOnDelete();
            $table->string('field_key', 40);
            $table->string('kind', 12)->default('photo');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });

        $driver = DB::getDriverName();
        foreach (['submission_revisions'] as $t) {
            if ($driver === 'sqlite') {
                DB::unprepared("CREATE TRIGGER {$t}_no_update BEFORE UPDATE ON {$t} BEGIN SELECT RAISE(ABORT, '{$t} is append-only'); END;");
                DB::unprepared("CREATE TRIGGER {$t}_no_delete BEFORE DELETE ON {$t} BEGIN SELECT RAISE(ABORT, '{$t} is append-only'); END;");
            } elseif (in_array($driver, ['mysql', 'mariadb'])) {
                DB::unprepared("CREATE TRIGGER {$t}_no_update BEFORE UPDATE ON {$t} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$t} is append-only'");
                DB::unprepared("CREATE TRIGGER {$t}_no_delete BEFORE DELETE ON {$t} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$t} is append-only'");
            }
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS submission_revisions_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS submission_revisions_no_delete');
        foreach (['attachments', 'submission_revisions', 'submissions', 'form_counters', 'form_versions', 'forms'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
