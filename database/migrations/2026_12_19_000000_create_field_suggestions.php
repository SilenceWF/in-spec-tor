<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Values people added to a dropdown by typing them (for example a new vehicle plate). Shared by everyone.
        Schema::create('field_suggestions', function (Blueprint $table) {
            $table->id();
            $table->string('list', 40);
            $table->string('value', 80);
            $table->string('normalised', 80);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['list', 'normalised']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_suggestions');
    }
};
