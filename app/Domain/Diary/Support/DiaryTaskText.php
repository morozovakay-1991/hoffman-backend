<?php

namespace App\Domain\Diary\Support;

/**
 * A diary day's task text interleaves prose with answer fields: every place
 * the user writes an answer is marked in the text by ANSWER_MARKER. This
 * class turns that text into the ordered list of blocks the client renders
 * (text, field, text, field, ...) and counts the fields, so the number of
 * answers a day expects is always derived from its text alone.
 */
final class DiaryTaskText
{
    public const ANSWER_MARKER = '[[answer]]';

    public static function answerFieldCount(string $taskText): int
    {
        return substr_count($taskText, self::ANSWER_MARKER);
    }

    /**
     * Split the text into display blocks, in order. Answer fields are
     * numbered from 1. The line breaks that put a marker on its own line
     * are dropped from the neighbouring text blocks, and text blocks that
     * would be blank (e.g. between two adjacent markers) are omitted.
     *
     * @return list<array{type: 'text', text: string}|array{type: 'answer', field: int}>
     */
    public static function blocks(string $taskText): array
    {
        $blocks = [];
        $field = 0;

        foreach (explode(self::ANSWER_MARKER, $taskText) as $index => $segment) {
            if ($index > 0) {
                $blocks[] = ['type' => 'answer', 'field' => ++$field];
            }

            $text = trim($segment, "\r\n");

            if (trim($text) !== '') {
                $blocks[] = ['type' => 'text', 'text' => $text];
            }
        }

        return $blocks;
    }
}
