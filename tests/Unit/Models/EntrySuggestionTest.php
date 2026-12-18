<?php

use App\Exceptions\ConflictingSuggestionFieldException;
use App\Models\EntrySuggestion;
use App\Models\SuggestionBlock;

test('a block on another ticket can not be added to a suggestion', function () {
    $suggestion = new EntrySuggestion;
    $suggestion->ticket_number = 'TIC-1';
    $block = new SuggestionBlock;
    $block->ticket_number = 'TIC-2';

    $suggestion->addBlock($block);
})->throws(ConflictingSuggestionFieldException::class);

test('overlapping blocks are counted once in the minutes spent', function () {
    $suggestion = new EntrySuggestion;
    $suggestion->addBlock(new SuggestionBlock([
        'started_at' => '2026-11-02 09:00:00',
        'ended_at' => '2026-11-02 09:30:00',
    ]));
    $suggestion->addBlock(new SuggestionBlock([
        'started_at' => '2026-11-02 09:20:00',
        'ended_at' => '2026-11-02 09:45:00',
    ]));

    expect($suggestion->minutesSpent())->toBe(45);
});
