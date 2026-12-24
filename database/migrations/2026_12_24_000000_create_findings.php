<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What can be wrong with an inspection, found afterwards. Never deleted, only switched off.
        Schema::create('finding_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // A mistake an administrator recorded against an inspection. The inspection itself is not touched.
        Schema::create('findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained('finding_categories')->restrictOnDelete();
            $table->text('note');
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->index(['submission_id', 'voided_at']);
        });

        $now = now();
        foreach (['Λάθος είδος', 'Λάθος ποσότητα', 'Λάθος παρτίδα / ημ. λήξης', 'Παλέτα / συσκευασία', 'Ελλιπής ή λανθασμένη συμπλήρωση', 'Άλλο'] as $i => $name) {
            DB::table('finding_categories')->insert(['name' => $name, 'sort_order' => $i + 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        // A finding is voided with a reason, never removed.
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            DB::unprepared("CREATE TRIGGER findings_no_delete BEFORE DELETE ON findings BEGIN SELECT RAISE(ABORT, 'findings are never deleted'); END;");
        } elseif (in_array($driver, ['mysql', 'mariadb'])) {
            DB::unprepared("CREATE TRIGGER findings_no_delete BEFORE DELETE ON findings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'findings are never deleted'");
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS findings_no_delete');
        Schema::dropIfExists('findings');
        Schema::dropIfExists('finding_categories');
    }
};
