<?php

namespace Tests\Feature\Diary;

use App\Models\DiaryDay;
use App\Models\DiaryEntry;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DiaryAnswersMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_21_120000_replace_answer_text_with_answers_on_diary_entries_table.php');
    }

    public function test_existing_single_answer_becomes_the_first_item_of_answers(): void
    {
        $migration = $this->migration();
        $migration->down();

        $this->assertTrue(Schema::hasColumn('diary_entries', 'answer_text'));
        $this->assertFalse(Schema::hasColumn('diary_entries', 'answers'));

        $user = User::factory()->create();
        $dayOne = DiaryDay::factory()->create(['day_number' => 1]);
        $dayTwo = DiaryDay::factory()->create(['day_number' => 2]);
        $now = now();

        DB::table('diary_entries')->insert([
            ['user_id' => $user->id, 'diary_day_id' => $dayOne->id, 'answer_text' => 'Старый ответ', 'completed_date' => $now->toDateString(), 'completed_at' => $now, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $user->id, 'diary_day_id' => $dayTwo->id, 'answer_text' => null, 'completed_date' => $now->toDateString(), 'completed_at' => $now, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $migration->up();

        $this->assertFalse(Schema::hasColumn('diary_entries', 'answer_text'));
        $this->assertSame(2, DiaryEntry::query()->count());
        $this->assertSame(['Старый ответ'], DiaryEntry::query()->where('diary_day_id', $dayOne->id)->sole()->answers);
        $this->assertSame([], DiaryEntry::query()->where('diary_day_id', $dayTwo->id)->sole()->answers);
    }

    public function test_rolling_back_joins_filled_answers_into_answer_text(): void
    {
        $user = User::factory()->create();
        $day = DiaryDay::factory()->create(['day_number' => 1]);
        DiaryEntry::factory()->create(['user_id' => $user->id, 'diary_day_id' => $day->id, 'answers' => ['One', '', 'Three']]);

        $this->migration()->down();

        $this->assertSame("One\n\nThree", DB::table('diary_entries')->value('answer_text'));

        $this->migration()->up();

        $this->assertSame(["One\n\nThree"], DiaryEntry::query()->sole()->answers);
    }
}
