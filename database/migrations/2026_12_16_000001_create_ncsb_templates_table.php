<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NCSB reference data becomes versioned: each template owns its elements (DECISIONS D-70).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ncsb_templates', function (Blueprint $table) {
            $table->id();
            $table->string('version', 20)->unique();
            $table->string('original_filename');
            $table->string('stored_path')->nullable();
            $table->char('file_hash', 64)->nullable()->unique();
            $table->json('layout');
            $table->unsignedSmallInteger('element_count');
            $table->unsignedSmallInteger('question_count');
            $table->boolean('is_current')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('ncsb_elements', function (Blueprint $table) {
            $table->foreignId('ncsb_template_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        Schema::table('assessments', function (Blueprint $table) {
            $table->foreignId('ncsb_template_id')->nullable()->after('created_by')->constrained()->restrictOnDelete();
            // Assessments completed in the system have no workbook (DECISIONS D-73).
            $table->string('original_filename')->nullable()->change();
            $table->string('stored_path')->nullable()->change();
            $table->char('file_hash', 64)->nullable()->change();
        });

        $this->assignExistingRowsToVersion14();

        Schema::table('ncsb_elements', function (Blueprint $table) {
            $table->unsignedBigInteger('ncsb_template_id')->nullable(false)->change();
            $table->dropUnique(['code']);
            $table->unique(['ncsb_template_id', 'code']);
        });
    }

    /**
     * Only reversible while v1.4 is the sole template and no assessment was completed in the system;
     * otherwise the restored unique and NOT NULL constraints fail rather than lose data.
     */
    public function down(): void
    {
        Schema::table('ncsb_elements', function (Blueprint $table) {
            $table->unique(['code']);
            $table->dropForeign(['ncsb_template_id']);
            $table->dropUnique(['ncsb_template_id', 'code']);
            $table->dropColumn('ncsb_template_id');
        });

        Schema::table('assessments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ncsb_template_id');
            $table->string('original_filename')->nullable(false)->change();
            $table->string('stored_path')->nullable(false)->change();
            $table->char('file_hash', 64)->nullable(false)->change();
        });

        Schema::dropIfExists('ncsb_templates');
    }

    private function assignExistingRowsToVersion14(): void
    {
        $questionCounts = DB::table('ncsb_elements')->pluck('question_count');

        if ($questionCounts->isEmpty()) {
            return;
        }

        $templateId = DB::table('ncsb_templates')->insertGetId([
            'version' => 'v1.4',
            'original_filename' => 'NCSB-SelfAssessment-v1.4.xlsx',
            'layout' => json_encode([
                'sheets' => [
                    'Using this CS Baseline Tool',
                    'CS Baseline Model',
                    'CS Baseline Questionnaires',
                    'CS Baseline Scoring Dashboard',
                    'CS Baseline Maturity Level ',
                    'FAQ',
                ],
                'element_column' => 'E',
                'question_column' => 'G',
                'response_column' => 'H',
            ]),
            'element_count' => $questionCounts->count(),
            'question_count' => $questionCounts->sum(),
            'is_current' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ncsb_elements')->update(['ncsb_template_id' => $templateId]);
        DB::table('assessments')->update(['ncsb_template_id' => $templateId]);
    }
};
