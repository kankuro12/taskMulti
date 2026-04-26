<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('attendance_logs')) {
            return;
        }

        DB::table('attendance_logs')->orderBy('id')->chunkById(100, function ($attendanceLogs): void {
            foreach ($attendanceLogs as $attendanceLog) {
                DB::table('work_logs')->insert([
                    'user_id' => $attendanceLog->user_id,
                    'logged_at' => $attendanceLog->created_at ?? Carbon::parse($attendanceLog->work_date)->startOfDay(),
                    'work_summary' => $attendanceLog->work_summary,
                    'created_at' => $attendanceLog->created_at,
                    'updated_at' => $attendanceLog->updated_at,
                ]);

                DB::table('attendance_records')->insert([
                    'user_id' => $attendanceLog->user_id,
                    'clocked_in_at' => Carbon::parse($attendanceLog->work_date.' '.$attendanceLog->in_time),
                    'clocked_out_at' => $attendanceLog->out_time
                        ? Carbon::parse($attendanceLog->work_date.' '.$attendanceLog->out_time)
                        : null,
                    'created_at' => $attendanceLog->created_at,
                    'updated_at' => $attendanceLog->updated_at,
                ]);
            }
        });

        Schema::dropIfExists('attendance_logs');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->time('in_time');
            $table->time('out_time')->nullable();
            $table->text('work_summary');
            $table->timestamps();

            $table->unique(['user_id', 'work_date']);
            $table->index(['user_id', 'work_date']);
        });
    }
};
