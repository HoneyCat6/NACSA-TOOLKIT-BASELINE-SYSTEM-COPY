<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('ncsb_template_id')->constrained()->restrictOnDelete();
            $table->foreignId('sector_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('cycle_label', 50)->unique();
            $table->date('assessment_date');
            // Encrypted like assessment_elements.responses (SEC-05), so text rather than json.
            $table->text('answers');
            $table->json('sector_levels');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_drafts');
    }
};
