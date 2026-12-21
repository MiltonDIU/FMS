<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a duplicate profile went. Set by App\Services\TeacherMerger on the
 * profile that was merged away, which is then archived and soft-deleted:
 * the row is kept as the record that the person once had two profiles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->foreignId('merged_into_teacher_id')->nullable()->after('is_archived')
                ->constrained('teachers')->nullOnDelete();
            $table->timestamp('merged_at')->nullable()->after('merged_into_teacher_id');
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_teacher_id');
            $table->dropColumn('merged_at');
        });
    }
};
