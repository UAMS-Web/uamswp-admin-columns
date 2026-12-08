<?php

declare(strict_types=1);

use UAMSWeb\AdminColumns\Legacy;
use UAMSWeb\AdminColumns\ListActions;
use UAMSWeb\AdminColumns\ListScreen;
use UAMSWeb\AdminColumns\Views;

use function Brain\Monkey\Functions\when;

beforeEach(function (): void {
    when('sanitize_text_field')->alias(static fn (string $text): string => trim(strip_tags($text)));
    when('sanitize_key')->alias(static fn (string $text): string => preg_replace('/[^a-z0-9_\-]/', '', strtolower($text)) ?? '');
    when('absint')->alias(static fn (mixed $number): int => abs((int) $number));
    when('wp_generate_uuid4')->justReturn('22222222-2222-4222-8222-222222222222');
});

it('reads both storage formats and keeps false-like custom field values and flags distinct', function (): void {
    $column = [
        'type' => 'column-meta',
        'custom_field' => 'location_number',
        'label' => 'Location number',
        'edit' => 'on',
        'bulk_edit' => 'off',
        'search' => 'on',
        'sort' => 'on',
        'export' => 'off',
        'width' => '45',
        'width_unit' => '%',
    ];

    expect(Legacy::decode(serialize([$column])))->toBe([$column])
        ->and(Legacy::decode(json_encode([$column], JSON_THROW_ON_ERROR)))->toBe([$column])
        ->and(Legacy::decode(null))->toBe([])
        ->and(Legacy::decode('invalid'))->toBe([]);

    $view = Views::clean(['columns' => [Legacy::column($column, ['hide_inline_edit' => 'on'])]]);
    expect($view['columns'][0])->toMatchArray([
        'source' => 'location_number',
        'sort' => true,
        'filter' => true,
        'edit' => false,
        'bulk' => false,
        'export' => false,
        'width' => 45,
        'unit' => '%',
    ]);
});

it('maps ACF fields and WordPress fields without reusing their column identifiers', function (): void {
    $columns = [
        Legacy::column(['type' => 'field_physician_npi', 'field' => 'field_physician_npi']),
        Legacy::column(['type' => 'Modified']),
        Legacy::column(['type' => 'provider_post_thumbs']),
    ];
    $map = ListScreen::column_map('legacy-a', $columns);

    expect(array_column($map, 'source'))->toBe(['field_physician_npi', 'modified', 'featured_image'])
        ->and(array_intersect_key($map, ListScreen::column_map('legacy-b', $columns)))->toBe([]);
});

it('neutralizes spreadsheet formulas while keeping zero and everyday text', function (): void {
    expect(ListActions::csv_value('0'))->toBe('0')
        ->and(ListActions::csv_value('room 3'))->toBe('room 3')
        ->and(ListActions::csv_value(' =SUM(1,2)'))->toBe("' =SUM(1,2)")
        ->and(ListActions::csv_value("\tbroken"))->toBe("'\tbroken");
});

it('deduplicates valid row selections and rejects malformed or oversized ones', function (): void {
    expect(ListActions::ids('12,12,34'))->toBe([12, 34])
        ->and(ListActions::ids('8,-9'))->toBe([])
        ->and(ListActions::ids('0'))->toBe([])
        ->and(ListActions::ids(implode(',', range(1, 501))))->toBe([]);
});

it('does not instantiate classes stored in legacy column data', function (): void {
    $value = Legacy::decode(serialize([new stdClass]));
    expect($value[0])->toBeInstanceOf(__PHP_Incomplete_Class::class);
});

it('keeps column identities independent of presentation order and changes the view revision', function (): void {
    $view = [
        'columns' => [
            ['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'title'],
            ['id' => '22222222-2222-4222-8222-222222222222', 'kind' => 'native', 'source' => 'slug'],
        ],
    ];
    $reordered = ['columns' => array_reverse($view['columns'])];
    $expected = ListScreen::column_map('example', $view['columns']);
    $actual = ListScreen::column_map('example', $reordered['columns']);
    expect(array_reverse($expected, true))->toBe($actual)
        ->and(ListScreen::revision($view))->not->toBe(ListScreen::revision($reordered));
});

it('requires known access settings and intentional sharing for legacy views', function (): void {
    expect(Legacy::access_is_known([]))->toBeFalse()
        ->and(Legacy::access_is_known(['roles' => null]))->toBeFalse()
        ->and(Legacy::access_is_known(['roles' => ['administrator' => true]]))->toBeFalse()
        ->and(Legacy::access_is_known(['users' => ['not an ID']]))->toBeFalse()
        ->and(Legacy::access_is_known(['roles' => []]))->toBeFalse()
        ->and(Legacy::access_is_known(['roles' => [], 'users' => []]))->toBeTrue()
        ->and(Legacy::access_is_known(['roles' => ['editor']]))->toBeTrue();
});
