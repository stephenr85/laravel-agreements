<?php

$root = dirname(__DIR__, 2);

it('requires only foundation packages and nothing in the family', function () use ($root): void {
    $composer = json_decode(file_get_contents("{$root}/composer.json"), true, flags: JSON_THROW_ON_ERROR);

    foreach (array_keys($composer['require']) as $name) {
        expect($name === 'php' || str_starts_with($name, 'illuminate/'))->toBeTrue("unexpected require {$name}");
    }

    $all = array_keys($composer['require'] + ($composer['require-dev'] ?? []));
    $family = array_filter($all, fn (string $name): bool => (bool) preg_match('#^(rushing|splicewire|schemastud)/#', $name));

    expect($family)->toBe([]);
});

it('ships no migration', function () use ($root): void {
    expect(is_dir("{$root}/database"))->toBeFalse();
});

it('opens AGENTS.md with the family self-ID header', function () use ($root): void {
    $first = strtok(file_get_contents("{$root}/AGENTS.md"), "\n");

    expect($first)->toStartWith('> You are in **rushing/laravel-agreements**');
});
