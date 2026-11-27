<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('distribution_event_person', function (Blueprint $table) {
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('distribution_event_id')->constrained('distribution_events')->cascadeOnDelete();
            $table->boolean('assigned_directly')->default(false);
            $table->timestamps();
            $table->primary(['person_id', 'distribution_event_id']);
        });

        Schema::table('assessments', function (Blueprint $table) {
            $table->string('followup_reason', 40)->nullable();
        });

        $now = now();
        $batch = [];
        foreach (DB::table('assessments')->whereNotNull('distribution_event_id')
            ->select('person_id', 'distribution_event_id')->distinct()->cursor() as $assessment) {
            $batch[] = [
                'person_id' => $assessment->person_id,
                'distribution_event_id' => $assessment->distribution_event_id,
                'assigned_directly' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($batch) === 500) {
                DB::table('distribution_event_person')->insertOrIgnore($batch);
                $batch = [];
            }
        }
        if ($batch) DB::table('distribution_event_person')->insertOrIgnore($batch);
    }

    public function down(): void
    {
        if (DB::table('distribution_event_person')->exists() || DB::table('assessments')->whereNotNull('followup_reason')->exists()) {
            throw new RuntimeException('Distribution links and follow-up reasons must be reviewed before reversing this migration.');
        }
        Schema::table('assessments', fn (Blueprint $table) => $table->dropColumn('followup_reason'));
        Schema::dropIfExists('distribution_event_person');
    }
};
