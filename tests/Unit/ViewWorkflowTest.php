<?php

declare(strict_types=1);

use UAMSWeb\AdminColumns\Legacy;
use UAMSWeb\AdminColumns\PostQuery;
use UAMSWeb\AdminColumns\Screens;
use UAMSWeb\AdminColumns\Views;

use function Brain\Monkey\Functions\expect as expectFunction;
use function Brain\Monkey\Functions\when;

// Lightweight query fixture; integration tests load the real WordPress class.
final class WP_Query
{
    /** @param array<string, mixed> $values */
    public function __construct(private array $values = [], private readonly bool $main = true) {}

    public function is_main_query(): bool
    {
        return $this->main;
    }

    public function get(string $key, mixed $default = ''): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }
}

beforeEach(function (): void {
    when('sanitize_text_field')->alias(static fn (string $value): string => trim(strip_tags($value)));
    when('sanitize_key')->alias(static fn (string $value): string => preg_replace('/[^a-z0-9_-]/', '', strtolower($value)) ?? '');
    when('absint')->alias(static fn (mixed $value): int => abs((int) $value));
    when('wp_unslash')->returnArg();
    when('wp_generate_uuid4')->justReturn('99999999-9999-4999-8999-999999999999');
    when('__')->returnArg();
});

it('normalizes saved views with access controls, bounded widths, and stable IDs', function (): void {
    $view = Views::clean([
        'screen' => 'Post', 'title' => ' Sample ', 'roles' => ' Editor, author, ',
        'users' => [12, '8', false, []], 'scroll' => 1,
        'columns' => [
            42,
            ['kind' => 'external', 'source' => 'location'],
            ['kind' => 'native', 'source' => ''],
            ['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'title', 'width' => 1001, 'sort' => true],
            ['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'builtin', 'source' => 'modified', 'width' => 140, 'unit' => '%', 'filter' => '1', 'edit' => 'on', 'bulk' => 'off', 'export' => 'yes'],
        ],
    ]);

    expect($view)->toBe([
        'screen' => 'post', 'title' => 'Sample', 'roles' => ['editor', 'author'], 'users' => [12, 8], 'scroll' => true,
        'columns' => [
            ['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'title', 'label' => '', 'sort' => true, 'filter' => false, 'edit' => false, 'bulk' => false, 'export' => false, 'width' => 1000, 'unit' => 'px'],
            ['id' => '99999999-9999-4999-8999-999999999999', 'kind' => 'builtin', 'source' => 'modified', 'label' => '', 'sort' => false, 'filter' => true, 'edit' => true, 'bulk' => false, 'export' => false, 'width' => 100, 'unit' => '%'],
        ],
    ]);

    $columns = array_map(static fn (int $n): array => ['id' => sprintf('%016d', $n), 'kind' => 'native', 'source' => 'title'], range(1, 71));
    expect(Views::clean(['columns' => $columns])['columns'])->toHaveCount(70)
        ->and(Views::clean([])['scroll'])->toBeFalse()
        ->and(Views::text(12))->toBe('');
});

it('restricts views to the current screen and honors explicit users and roles independently', function (): void {
    $open = ['screen' => 'post', 'roles' => [], 'users' => []];
    $byUser = ['screen' => 'post', 'roles' => ['editor'], 'users' => [12]];
    $byRole = ['screen' => 'post', 'roles' => ['author'], 'users' => [13]];
    $denied = ['screen' => 'post', 'roles' => ['editor'], 'users' => [13]];
    $differentScreen = ['screen' => 'page', 'roles' => [], 'users' => []];
    when('get_option')->justReturn(['open' => $open, 'byUser' => $byUser, 'byRole' => $byRole, 'denied' => $denied, 'differentScreen' => $differentScreen]);
    when('wp_get_current_user')->justReturn((object) ['ID' => 12, 'roles' => ['author']]);

    expect(Views::for_screen('post'))->toBe(['open' => $open, 'byUser' => $byUser, 'byRole' => $byRole])
        ->and(Views::for_screen('page'))->toBe(['differentScreen' => $differentScreen]);
});

it('does not rewrite unchanged views and does not turn a failed save into success', function (): void {
    when('get_option')->justReturn(['original' => []]);
    expectFunction('update_option')->once()->with(Views::OPTION, ['replacement' => []], false)->andReturn(false);

    expect(Views::save(['original' => []]))->toBeTrue()
        ->and(Views::save(['replacement' => []]))->toBeFalse();
});

/** @param array<string, mixed> $column */
it('recognizes legacy column kinds without reading stored objects', function (array $column, string $kind, string $source): void {
    expect(Legacy::column($column))->toMatchArray(['kind' => $kind, 'source' => $source]);
})->with([
    'explicit taxonomy' => [['type' => 'column-taxonomy', 'taxonomy' => 'category'], 'taxonomy', 'category'],
    'taxonomy prefix' => [['type' => 'taxonomy-topic'], 'taxonomy', 'topic'],
    'known media field' => [['type' => 'column-alternate_text'], 'meta', '_wp_attachment_image_alt'],
    'generic field fallback' => [['type' => 'column-meta', 'meta_key' => 'room'], 'meta', 'room'],
    'ACF fallback' => [['type' => 'column-acf_field', 'acf_field' => 'field_example'], 'acf', 'field_example'],
    'native fallback' => [['type' => 'author'], 'native', 'author'],
    'built-in lookup' => [['type' => 'column-term_parent'], 'builtin', 'parent'],
]);

it('drops empty and non-data columns and respects every legacy opt-out', function (): void {
    foreach (['', 'column-actions', 'cb', 'column-taxonomy'] as $type) {
        expect(Legacy::column(['type' => $type]))->toBe([]);
    }

    $raw = [
        'type' => 'title', 'label' => 'Record', 'width' => 12, 'width_unit' => '%',
        'sort' => 'on', 'filter' => 'off', 'search' => 'on',
        'edit' => 'on', 'bulk_edit' => 'on', 'export' => 'on',
    ];
    $expected = ['kind' => 'native', 'source' => 'title', 'label' => 'Record', 'width' => 12, 'unit' => '%', 'sort' => 'on', 'filter' => true, 'edit' => true, 'bulk' => true, 'export' => true];
    expect(Legacy::column($raw))->toBe($expected);

    foreach (['hide_smart_filters' => 'filter', 'hide_inline_edit' => 'edit', 'hide_bulk_edit' => 'bulk', 'hide_export' => 'export'] as $setting => $flag) {
        expect(Legacy::column($raw, [$setting => 'on']))->toBe(array_replace($expected, [$flag => false]));
    }

    expect(Legacy::decode(''))->toBe([])
        ->and(Legacy::access_is_known(['users' => '12, 14']))->toBeTrue()
        ->and(Legacy::access_is_known(['roles' => 'author, editor']))->toBeTrue()
        ->and(Legacy::access_is_known(['users' => [0]]))->toBeFalse()
        ->and(Legacy::access_is_known(['users' => [true]]))->toBeFalse()
        ->and(Legacy::access_is_known(['users' => 12]))->toBeFalse();
});

it('imports supported columns and counts skipped rows without overwriting existing views', function (): void {
    $existing = ['title' => 'Keep existing'];
    when('get_option')->justReturn(['legacy-existing' => $existing]);
    when('get_taxonomies')->justReturn([]);
    when('get_post_types')->justReturn([(object) ['name' => 'post', 'labels' => (object) ['name' => 'Posts']]]);
    $row = [
        'list_id' => 'new', 'list_key' => 'post', 'title' => '',
        'columns' => serialize([['type' => 'column-postid'], ['type' => 'cb'], 'invalid']),
        'settings' => serialize(['users' => '12', 'horizontal_scrolling' => 'on']),
    ];
    $imported = Views::clean(['screen' => 'post', 'title' => 'Posts', 'users' => '12', 'scroll' => true, 'columns' => [['kind' => 'builtin', 'source' => 'id']]]);
    expectFunction('update_option')->once()->with(Views::OPTION, ['legacy-existing' => $existing, 'legacy-new' => $imported], false)->andReturn(true);

    expect(Legacy::import([
        $row,
        array_replace($row, ['list_id' => 'existing']),
        array_replace($row, ['list_id' => 'bad-screen', 'list_key' => 'missing']),
        array_replace($row, ['list_id' => '???']),
        array_replace($row, ['list_id' => 'bad-settings', 'settings' => '{}']),
        array_replace($row, ['list_id' => 'empty-columns', 'columns' => '[]']),
    ]))->toBe(['imported' => 1, 'skipped' => 5, 'unsupported' => 2, 'saved' => true]);
});

it('only offers supported native sorting and registered taxonomy filters', function (): void {
    when('is_object_in_taxonomy')->alias(static fn (string $type, string $taxonomy): bool => $type === 'post' && $taxonomy === 'topic');
    expect(PostQuery::sort_type('post', ['kind' => 'native', 'source' => 'slug']))->toBe('name')
        ->and(PostQuery::sort_type('post', ['kind' => 'builtin', 'source' => 'id']))->toBe('ID')
        ->and(PostQuery::sort_type('post', ['kind' => 'meta', 'source' => 'title']))->toBe('')
        ->and(PostQuery::sort_type('post', ['kind' => 'native', 'source' => 'missing']))->toBe('')
        ->and(PostQuery::sort_type('wp-users', ['kind' => 'native', 'source' => 'title']))->toBe('')
        ->and(PostQuery::filter_type('post', ['kind' => 'taxonomy', 'source' => 'topic']))->toBe('taxonomy')
        ->and(PostQuery::filter_type('page', ['kind' => 'taxonomy', 'source' => 'topic']))->toBe('')
        ->and(PostQuery::filter_type('post', ['kind' => 'acf', 'source' => 'title']))->toBe('')
        ->and(PostQuery::filter_type('wp-taxonomy_topic', ['kind' => 'native', 'source' => 'title']))->toBe('')
        ->and(PostQuery::filter_type('post', ['kind' => 'native', 'source' => 'missing']))->toBe('');
});

it('intersects supported taxonomy constraints without changing unrelated queries', function (): void {
    when('sanitize_title')->justReturn('hot-topic');
    $tax = ['taxonomy' => 'category', 'field' => 'slug', 'terms' => ['existing']];
    $clause = ['taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => ['hot-topic'], 'include_children' => false];
    $handler = new PostQuery('post', [
        'tag' => ['kind' => 'native', 'source' => 'tags', 'filter' => true, 'sort' => false],
        'slug' => ['kind' => 'native', 'source' => 'slug', 'sort' => true],
        'private' => ['kind' => 'meta', 'source' => 'title', 'filter' => true, 'sort' => true],
        'disabled' => ['kind' => 'native', 'source' => 'tags', 'filter' => false, 'sort' => false],
    ]);
    $prior = $_GET;
    try {
        $_GET = [PostQuery::FIELD => 'tag', PostQuery::VALUE => 'Hot Topic', 'orderby' => 'slug'];
        $query = new WP_Query(['tax_query' => [$tax]]);
        $handler->apply($query);
        expect($query->get('tax_query'))->toBe(['relation' => 'AND', [$tax], $clause])
            ->and($query->get('orderby'))->toBe('name');

        $empty = new WP_Query;
        $handler->apply($empty);
        expect($empty->get('tax_query'))->toBe([$clause]);

        foreach ([new WP_Query(['post_type' => 'page']), new WP_Query([], false)] as $unrelated) {
            $handler->apply($unrelated);
            expect($unrelated->get('tax_query'))->toBe('')
                ->and($unrelated->get('orderby'))->toBe('');
        }

        foreach (['private' => 'term', 'disabled' => 'term', 'unknown' => 'term', 'tag' => str_repeat('x', 201)] as $field => $value) {
            $_GET = [PostQuery::FIELD => $field, PostQuery::VALUE => $value, 'orderby' => 'private'];
            $query = new WP_Query;
            $handler->apply($query);
            expect($query->get('tax_query'))->toBe('')
                ->and($query->get('orderby'))->toBe('');
        }
    } finally {
        $_GET = $prior;
    }
});

it('maps WordPress screens to the correct content types', function (): void {
    expect(Screens::kind('wp-users'))->toBe('user')
        ->and(Screens::kind('wp-taxonomy_category'))->toBe('term')
        ->and(Screens::kind('page'))->toBe('post')
        ->and(Screens::type('wp-users'))->toBe('')
        ->and(Screens::type('wp-taxonomy_category'))->toBe('category')
        ->and(Screens::type('wp-media'))->toBe('attachment')
        ->and(Screens::type('page'))->toBe('page');
});
