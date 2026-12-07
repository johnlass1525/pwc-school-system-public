<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty_questionnaires', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->json('groups');
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('faculty_evaluations', function (Blueprint $table) {
            $table->foreignId('faculty_questionnaire_id')->nullable()->constrained()->restrictOnDelete();
        });

        $original = config('faculty-questionnaires.1');
        $now = now();
        $originalId = DB::table('faculty_questionnaires')->insertGetId([
            'title' => $original['title'],
            'instructions' => $original['instructions'],
            'groups' => json_encode($original['groups'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'locked_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('faculty_evaluations')->where('questionnaire_version', 1)->update(['faculty_questionnaire_id' => $originalId]);
    }

    public function down(): void
    {
        Schema::table('faculty_evaluations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('faculty_questionnaire_id');
        });

        Schema::dropIfExists('faculty_questionnaires');
    }
};
