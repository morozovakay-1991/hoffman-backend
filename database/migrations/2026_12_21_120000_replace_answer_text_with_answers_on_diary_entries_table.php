<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A diary day can now hold several answer fields, so an entry stores a list
 * of answers (one string per field, in field order) instead of a single
 * answer_text. Each existing entry keeps its answer as the first item.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('diary_entries', function (Blueprint $table) {
            $table->json('answers')->nullable()->after('diary_day_id');
        });

        DB::table('diary_entries')->orderBy('id')->chunkById(500, function ($entries) {
            foreach ($entries as $entry) {
                DB::table('diary_entries')->where('id', $entry->id)->update([
                    'answers' => json_encode(
                        $entry->answer_text === null ? [] : [$entry->answer_text],
                        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                    ),
                ]);
            }
        });

        Schema::table('diary_entries', function (Blueprint $table) {
            $table->dropColumn('answer_text');
        });
    }

    public function down(): void
    {
        Schema::table('diary_entries', function (Blueprint $table) {
            $table->text('answer_text')->nullable()->after('diary_day_id');
        });

        DB::table('diary_entries')->orderBy('id')->chunkById(500, function ($entries) {
            foreach ($entries as $entry) {
                $answers = $entry->answers === null ? [] : json_decode($entry->answers, true, flags: JSON_THROW_ON_ERROR);
                $filled = array_values(array_filter($answers, fn ($answer) => is_string($answer) && $answer !== ''));

                DB::table('diary_entries')->where('id', $entry->id)->update([
                    'answer_text' => $filled === [] ? null : implode("\n\n", $filled),
                ]);
            }
        });

        Schema::table('diary_entries', function (Blueprint $table) {
            $table->dropColumn('answers');
        });
    }
};
