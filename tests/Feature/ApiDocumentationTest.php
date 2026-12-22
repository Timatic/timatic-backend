<?php

declare(strict_types=1);

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;

afterEach(fn () => Scramble::throwOnError(false));

it('documents the filters, includes, sorts and pagination of a list endpoint', function () {
    Scramble::throwOnError();

    $operation = app(Generator::class)()['paths']['/entries']['get'];
    $parameters = collect($operation['parameters'])->keyBy('name');

    expect($parameters)->toHaveKeys([
        'filter[userId]',
        'filter[startedAt]',
        'filter[startedAt][gte]',
        'include',
        'sort',
        'page[size]',
        'page[number]',
    ])
        ->and($parameters['filter[settlement]']['schema']['enum'])->toBe(['budget', 'internal', 'paid-per-hour'])
        ->and($parameters['include']['description'])->toContain('`customer`', '`budget`')
        ->and($parameters['sort']['description'])->toContain('`id`', '`startedAt`')
        ->and($parameters['page[size]']['schema']['default'])->toBe(30)
        ->and($operation['responses'][200]['content']['application/vnd.api+json']['schema']['required'])->toBe(['data', 'links', 'meta']);
});
