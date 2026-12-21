<?php

namespace Database\Seeders;

use App\Models\DiaryDay;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class DiaryDaySeeder extends Seeder
{
    public const TOTAL_DAYS = 100;

    public const DATA_PATH = __DIR__.'/data/diary_days_ru.json';

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $texts = collect(self::loadTexts())->keyBy('day_number');

        for ($dayNumber = 1; $dayNumber <= self::TOTAL_DAYS; $dayNumber++) {
            $day = $texts->get($dayNumber);

            DiaryDay::query()->updateOrCreate(
                ['day_number' => $dayNumber],
                [
                    'title' => ['ru' => $day['title'] ?? self::placeholder($dayNumber)],
                    'task_text' => ['ru' => $day['task_text'] ?? self::placeholder($dayNumber)],
                ],
            );
        }
    }

    /**
     * Fixed diary texts (TZ 5.8), laid out once by the developer.
     *
     * @return list<array{day_number: int, title: string, task_text: string}>
     */
    public static function loadTexts(): array
    {
        /** @var list<array{day_number: int, title: string, task_text: string}> */
        return json_decode(File::get(self::DATA_PATH), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function placeholder(int $dayNumber): string
    {
        return "День {$dayNumber}: заголовок-заглушка";
    }
}
