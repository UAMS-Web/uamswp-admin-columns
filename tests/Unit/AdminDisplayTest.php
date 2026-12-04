<?php

declare(strict_types=1);

use UAMSWeb\AdminColumns\ListActions;
use UAMSWeb\AdminColumns\ListScreen;
use UAMSWeb\AdminColumns\Settings;
use UAMSWeb\AdminColumns\Views;

use function Brain\Monkey\Actions\expectAdded as expectAction;
use function Brain\Monkey\Filters\expectAdded as expectFilter;
use function Brain\Monkey\Functions\expect as expectFunction;
use function Brain\Monkey\Functions\when;

final class WP_Screen
{
    public function __construct(
        public string $base = 'edit',
        public string $id = 'edit-post',
        public string $post_type = 'post',
        public string $taxonomy = '',
        private readonly bool $network = false,
    ) {}

    public function in_admin(string $area): bool
    {
        return $area === 'network' && $this->network;
    }
}

beforeEach(function (): void {
    when('__')->returnArg();
    when('esc_html__')->returnArg();
    when('esc_html')->alias(static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES));
    when('sanitize_text_field')->returnArg();
    when('sanitize_key')->returnArg();
    when('wp_unslash')->returnArg();
    when('absint')->alias(static fn (mixed $value): int => abs((int) $value));
    when('get_taxonomies')->justReturn([]);
    when('get_post_types')->justReturn([(object) ['name' => 'post', 'labels' => (object) ['name' => 'Posts']]]);
    when('get_post_type_object')->justReturn((object) ['cap' => (object) ['edit_posts' => 'edit_posts']]);
    when('wp_get_current_user')->justReturn((object) ['ID' => 1, 'roles' => ['administrator']]);
});

it('requires administrator permission before a settings request can write', function (): void {
    expectFunction('current_user_can')->once()->with(Settings::CAPABILITY)->andReturn(false);
    expectFunction('wp_die')->once()->with('You do not have permission to change views.', '', ['response' => 403])->andThrow(new DomainException('Denied'));
    expectFunction('check_admin_referer')->never();
    expectFunction('update_option')->never();

    expect(static fn () => Settings::handle_save())->toThrow(DomainException::class, 'Denied');
});

it('only registers settings assets when WordPress creates the settings page', function (): void {
    expectFunction('add_options_page')->once()->with('UAMSWP Admin Columns', 'Admin Columns', Settings::CAPABILITY, Settings::PAGE, [Settings::class, 'render'])->andReturn('settings_page_example');
    expectAction('load-settings_page_example')->once()->with([Settings::class, 'assets']);
    Settings::register_page();
});

it('does not register assets for a settings page WordPress did not create', function (): void {
    when('add_options_page')->justReturn(false);
    expectAction('load-')->never();
    Settings::register_page();
});

/** @param array<string, mixed> $request */
it('redirects settings submissions without writing an invalid or unknown view', function (array $request, string $notice, string $view): void {
    when('current_user_can')->justReturn(true);
    when('get_option')->justReturn([]);
    when('admin_url')->returnArg();
    expectFunction('check_admin_referer')->once()->with(Settings::ACTION);
    expectFunction('update_option')->never();
    $args = ['page' => Settings::PAGE, 'uams_notice' => $notice] + ($view === '' ? [] : ['view' => $view]);
    expectFunction('add_query_arg')->once()->with($args, 'options-general.php')->andReturn('/fixture-settings');
    expectFunction('wp_safe_redirect')->once()->with('/fixture-settings')->andThrow(new DomainException('Redirect captured'));

    $old = $_POST;
    $_POST = $request;
    try {
        expect(static fn () => Settings::handle_save())->toThrow(DomainException::class, 'Redirect captured');
    } finally {
        $_POST = $old;
    }
})->with([
    'empty title' => [['intent' => 'save', 'screen' => 'post', 'view' => 'example', 'columns' => [['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'title']]], 'invalid', 'example'],
    'unknown view' => [['intent' => 'save', 'screen' => 'post', 'view' => 'example', 'title' => 'Named view', 'columns' => [['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'title']]], 'error', ''],
]);

it('keeps native row controls and exposes sorting only for supported columns', function (): void {
    when('current_user_can')->justReturn(true);
    $view = Views::clean([
        'screen' => 'post', 'title' => 'Named view',
        'columns' => [
            ['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'date', 'label' => 'Date & time'],
            ['id' => '22222222-2222-4222-8222-222222222222', 'kind' => 'builtin', 'source' => 'slug', 'label' => 'Address', 'sort' => true],
            ['id' => '33333333-3333-4333-8333-333333333333', 'kind' => 'meta', 'source' => 'fixture_label', 'label' => 'Custom label', 'sort' => true],
        ],
    ]);
    when('get_option')->justReturn(['view' => $view]);
    $headers = ['cb' => 'Select', 'title' => 'Title', 'date' => 'Date', 'author' => 'Author'];
    $sortable = ['date' => ['date', false]];
    $keys = array_keys(ListScreen::column_map('view', $view['columns']));
    expectFilter('manage_edit-post_columns')->once()->with(Mockery::on(static function (array $callback) use ($headers, $keys): bool {
        expect($callback[0]->headers($headers))->toBe([
            'cb' => 'Select', 'title' => 'Title', 'date' => 'Date &amp; time',
            $keys[1] => 'Address', $keys[2] => 'Custom label',
        ]);

        return $callback[1] === 'headers';
    }), 100);
    expectFilter('manage_edit-post_sortable_columns')->once()->with(Mockery::on(static function (array $callback) use ($keys, $sortable): bool {
        expect($callback[0]->sortable($sortable))->toBe([$keys[1] => [$keys[1], false]]);

        return $callback[1] === 'sortable';
    }), 100);
    expectAction('manage_post_posts_custom_column')->once();
    expectAction('pre_get_posts')->once();
    $old = $_GET;
    $_GET = [ListScreen::VIEW => 'view'];
    try {
        ListScreen::register(new WP_Screen);
    } finally {
        $_GET = $old;
    }
});

it('leaves the standard WordPress list available and does not attach to network admin', function (): void {
    when('current_user_can')->justReturn(true);
    when('get_option')->justReturn(['view' => ['screen' => 'post', 'roles' => [], 'users' => [], 'columns' => []]]);
    expectFilter('manage_edit-post_columns')->never();
    expectAction('admin_notices')->once();
    $old = $_GET;
    $_GET = [ListScreen::VIEW => 'unknown'];
    try {
        ListScreen::register(new WP_Screen(network: true));
        ListScreen::register(new WP_Screen);
    } finally {
        $_GET = $old;
    }
});

it('returns a blank bulk editor, then saves only the selected authorized rows', function (): void {
    when('current_user_can')->justReturn(true);
    when('get_post')->alias(static fn (int $id): ?WP_Post => in_array($id, [11, 12], true) ? new WP_Post : null);
    when('wp_slash')->returnArg();
    $view = Views::clean(['screen' => 'post', 'columns' => [['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'title', 'label' => 'Title', 'edit' => true, 'bulk' => true]]]);
    when('get_option')->justReturn(['fixture' => $view]);
    $column = array_key_first(ListScreen::column_map('fixture', $view['columns']));
    $request = ['screen' => 'post', 'view' => 'fixture', 'column' => $column, 'revision' => ListScreen::revision($view), 'ids' => '11,12', 'bulk' => '1'];
    expectFunction('check_ajax_referer')->twice()->with(ListActions::EDIT, 'nonce');
    expectFunction('wp_update_post')->once()->with(['ID' => 11, 'post_title' => 'New title'], true)->andReturn(11);
    expectFunction('wp_update_post')->once()->with(['ID' => 12, 'post_title' => 'New title'], true)->andReturn(12);
    expectFunction('wp_send_json_success')->once()->with(['editor' => ['type' => 'text', 'value' => '', 'choices' => []], 'label' => 'Title'])->andThrow(new DomainException('Editor loaded'));
    expectFunction('wp_send_json_success')->once()->with(['saved' => [11, 12], 'failed' => [], 'total' => 2, 'message' => 'Saved 2 of 2 rows.'])->andThrow(new DomainException('Rows saved'));

    $old = $_POST;
    try {
        $_POST = $request + ['phase' => 'load'];
        expect(static fn () => ListActions::edit())->toThrow(DomainException::class, 'Editor loaded');
        $_POST = $request + ['phase' => 'save', 'value' => 'New title'];
        expect(static fn () => ListActions::edit())->toThrow(DomainException::class, 'Rows saved');
    } finally {
        $_POST = $old;
    }
});

/** @param array<string, mixed> $overrides */
it('denies invalid edit requests before touching stored values', function (array $overrides, string $message, int $status): void {
    when('current_user_can')->justReturn(true);
    when('get_post')->justReturn();
    $view = Views::clean(['screen' => 'post', 'columns' => [['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'title', 'edit' => true]]]);
    when('get_option')->justReturn(['fixture' => $view]);
    $column = array_key_first(ListScreen::column_map('fixture', $view['columns']));
    $request = ['screen' => 'post', 'view' => 'fixture', 'column' => $column, 'revision' => ListScreen::revision($view), 'ids' => '11', 'phase' => 'save', 'value' => 'Updated'];

    expectFunction('check_ajax_referer')->once()->with(ListActions::EDIT, 'nonce');
    expectFunction('wp_update_post')->never();
    expectFunction('wp_send_json_success')->never();
    expectFunction('wp_send_json_error')->once()->with(['message' => $message], $status)->andThrow(new DomainException('Edit denied'));

    $old = $_POST;
    $_POST = array_replace($request, $overrides);
    try {
        expect(static fn () => ListActions::edit())->toThrow(DomainException::class, 'Edit denied');
    } finally {
        $_POST = $old;
    }
})->with([
    'view is not available' => [['view' => 'unavailable'], 'This view is unavailable.', 403],
    'stale view' => [['revision' => 'earlier'], 'This view changed. Reload the page before editing.', 409],
    'selection disallows editing' => [['bulk' => '1'], 'This column cannot be edited.', 403],
    'single edit with multiple rows' => [['ids' => '11,12'], 'This column cannot be edited.', 403],
    'invalid phase' => [['phase' => 'unknown'], 'Enter a valid value.', 400],
    'invalid value shape' => [['value' => ['Updated']], 'Enter a valid value.', 400],
    'oversized value' => [['value' => str_repeat('x', 100001)], 'Enter a valid value.', 400],
    'row is unavailable on load' => [['phase' => 'load'], 'One or more selected rows cannot be edited.', 403],
    'row is unavailable on save' => [[], 'One or more selected rows cannot be edited.', 403],
]);

it('rejects an export without both an eligible column and selected rows', function (): void {
    when('current_user_can')->justReturn(true);
    $view = Views::clean(['screen' => 'post', 'columns' => [['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'title', 'export' => true]]]);
    when('get_option')->justReturn(['fixture' => $view]);
    expectFunction('check_admin_referer')->once()->with(ListActions::EXPORT);
    expectFunction('nocache_headers')->never();
    expectFunction('wp_die')->once()->with('Choose a view with export columns and select rows to export.', '', ['response' => 400])->andThrow(new DomainException('Export requires a selection'));

    $old = $_POST;
    $_POST = ['screen' => 'post', 'view' => 'fixture', 'revision' => ListScreen::revision($view), 'ids' => ''];
    try {
        expect(static fn () => ListActions::export())->toThrow(DomainException::class, 'Export requires a selection');
    } finally {
        $_POST = $old;
    }
});

it('renders a named list with its revision and supported controls', function (): void {
    when('current_user_can')->justReturn(true);
    when('get_post')->justReturn(new WP_Post);
    when('esc_attr')->alias(static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES));
    when('esc_url')->returnArg();
    when('esc_html_e')->alias(static function (string $value): void {
        echo htmlspecialchars($value, ENT_QUOTES);
    });
    when('esc_attr_e')->alias(static function (string $value): void {
        echo htmlspecialchars($value, ENT_QUOTES);
    });
    when('admin_url')->alias(static fn (string $path): string => '/wp-admin/'.$path);
    when('wp_create_nonce')->justReturn('fixture-nonce');
    when('wp_nonce_field')->justReturn('');
    when('wp_parse_url')->alias(static function (string $url, int $part): string {
        $parsed = parse_url($url, $part);

        return is_string($parsed) ? $parsed : '';
    });
    when('selected')->justReturn('');
    when('add_query_arg')->alias(static function (mixed $key, mixed $value, mixed $url = ''): string {
        if (is_array($key) && is_string($value)) {
            return $value.($key === [] ? '' : (str_contains($value, '?') ? '&' : '?').http_build_query($key));
        }

        if (is_string($key) && is_string($value) && is_string($url)) {
            return $url.'?'.http_build_query([$key => $value]);
        }

        throw new LogicException('Unexpected URL arguments');
    });
    $view = Views::clean([
        'screen' => 'post', 'title' => 'Names & labels', 'scroll' => true,
        'columns' => [
            ['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'builtin', 'source' => 'title', 'label' => 'Column title', 'filter' => true, 'edit' => true, 'bulk' => true, 'export' => true],
            ['id' => '22222222-2222-4222-8222-222222222222', 'kind' => 'meta', 'source' => 'fixture_label', 'label' => 'Hidden field', 'filter' => true],
        ],
    ]);
    when('get_option')->justReturn(['fixture' => $view]);
    $column = (string) array_key_first(ListScreen::column_map('fixture', $view['columns']));
    $registered = null;
    expectAction('admin_notices')->once()->with(Mockery::on(static function (array $callback) use (&$registered): bool {
        $registered = $callback[0];

        return $callback[1] === 'toolbar';
    }));
    $old = $_GET;
    $_GET = [ListScreen::VIEW => 'fixture', 'uams_columns_filter' => $column, 'uams_columns_value' => 'example', 'post_status' => 'publish'];
    try {
        ListScreen::register(new WP_Screen);
        if (! $registered instanceof ListScreen) {
            throw new RuntimeException('List toolbar was not registered');
        }
        ob_start();
        try {
            $registered->toolbar();
            $markup = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        expect($markup)->toContain(
            'data-view="fixture"',
            'data-revision="'.ListScreen::revision($view).'"',
            'data-scroll="1"',
            'Names &amp; labels',
            'Manage views',
            'Export selected to CSV',
            'Edit selected rows',
            'Clear column filter',
            'name="post_status" value="publish"',
            'name="uams_columns_value" type="text" maxlength="200" value="example"'
        );
        expect(str_contains($markup, 'Hidden field'))->toBeFalse();
        expect($registered->cell('Original cell', 'unregistered', 11))->toBe('Original cell')
            ->and($registered->cell('', $column, 11))->toContain('Original', 'data-uams-edit="11"', 'data-column="'.$column.'"');
    } finally {
        $_GET = $old;
    }
});

it('shows existing view settings and escapes configured display labels', function (): void {
    when('current_user_can')->justReturn(true);
    when('esc_attr')->alias(static fn (string|int $value): string => htmlspecialchars((string) $value, ENT_QUOTES));
    when('esc_url')->returnArg();
    when('esc_html_e')->alias(static function (string $value): void {
        echo htmlspecialchars($value, ENT_QUOTES);
    });
    when('esc_attr_e')->alias(static function (string $value): void {
        echo htmlspecialchars($value, ENT_QUOTES);
    });
    when('wp_roles')->justReturn(new class
    {
        /** @return array<string, string> */
        public function get_names(): array
        {
            return ['author' => 'Author'];
        }
    });
    when('translate_user_role')->returnArg();
    when('get_admin_page_title')->justReturn('Admin Columns');
    when('admin_url')->alias(static fn (string $path): string => '/wp-admin/'.$path);
    when('wp_nonce_field')->justReturn('');
    when('selected')->justReturn('');
    when('checked')->justReturn('');
    when('add_query_arg')->alias(static fn (array $args, string $url): string => $url.'?'.http_build_query($args));

    $view = Views::clean([
        'screen' => 'post', 'title' => 'Safety & review', 'roles' => ['author'], 'users' => [17], 'scroll' => true,
        'columns' => [
            ['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'title', 'label' => 'Title "label"', 'width' => 45, 'unit' => '%', 'export' => true],
        ],
    ]);
    when('get_option')->justReturn(['fixture' => $view]);
    $old = $_GET;
    $_GET = ['view' => 'fixture', 'uams_notice' => 'saved'];
    ob_start();
    try {
        Settings::render();
        $markup = (string) ob_get_contents();
    } finally {
        ob_end_clean();
        $_GET = $old;
    }

    expect($markup)->toContain(
        'Admin Columns',
        'View saved.',
        'Edit view',
        'Show saved views (1)',
        'Safety &amp; review',
        'value="fixture"',
        'name="columns[0][id]" value="11111111-1111-4111-8111-111111111111"',
        'name="columns[0][label]" value="Title &quot;label&quot;"',
        'name="columns[0][width]" value="45"',
        'name="columns[0][export]" value="1"',
        'name="users" value="17"',
        'Author',
        'Delete view',
        'Import saved views',
    );
    expect(str_contains($markup, 'No views are saved on this site.'))->toBeFalse();
});

it('saves only a normalized view and deletes only the selected existing view', function (string $intent, bool $saved, string $notice): void {
    when('current_user_can')->justReturn(true);
    when('admin_url')->returnArg();
    $original = Views::clean(['screen' => 'post', 'title' => 'Original']);
    when('get_option')->justReturn(['fixture' => $original, 'retained' => $original]);
    $request = [
        'intent' => $intent, 'view' => 'fixture', 'screen' => 'post', 'title' => 'Updated',
        'columns' => [['id' => '11111111-1111-4111-8111-111111111111', 'kind' => 'native', 'source' => 'title']],
    ];
    $expected = $intent === 'save'
        ? ['fixture' => Views::clean($request), 'retained' => $original]
        : ['retained' => $original];
    expectFunction('check_admin_referer')->once()->with(Settings::ACTION);
    expectFunction('update_option')->once()->with(Views::OPTION, $expected, false)->andReturn($saved);
    $args = ['page' => Settings::PAGE, 'uams_notice' => $notice] + ($intent === 'save' ? ['view' => 'fixture'] : []);
    expectFunction('add_query_arg')->once()->with($args, 'options-general.php')->andReturn('/fixture-settings');
    expectFunction('wp_safe_redirect')->once()->with('/fixture-settings')->andThrow(new DomainException('Redirect captured'));
    $old = $_POST;
    $_POST = $request;
    try {
        expect(static fn () => Settings::handle_save())->toThrow(DomainException::class, 'Redirect captured');
    } finally {
        $_POST = $old;
    }
})->with([
    'save succeeded' => ['save', true, 'saved'],
    'save failed' => ['save', false, 'error'],
    'delete succeeded' => ['delete', true, 'deleted'],
    'delete failed' => ['delete', false, 'error'],
]);

it('does not attach the list view to the media grid', function (): void {
    when('current_user_can')->justReturn(true);
    when('get_option')->justReturn(['fixture' => ['screen' => 'wp-media', 'roles' => [], 'users' => [], 'columns' => []]]);
    when('get_user_option')->justReturn('grid');
    expectAction('admin_notices')->never();
    $old = $_GET;
    $_GET = [ListScreen::VIEW => 'fixture'];
    try {
        ListScreen::register(new WP_Screen(base: 'upload', id: 'upload', post_type: 'attachment'));
    } finally {
        $_GET = $old;
    }
});

it('attaches media, user, and taxonomy hooks to their own lists', function (string $base, string $screen, string $hook): void {
    when('current_user_can')->justReturn(true);
    when('get_taxonomy')->justReturn((object) ['cap' => (object) ['manage_terms' => 'manage_categories']]);
    when('get_option')->justReturn(['fixture' => ['screen' => $screen, 'roles' => [], 'users' => [], 'columns' => []]]);
    if ($base === 'upload') {
        expectAction($hook)->once();
        expectAction('pre_get_posts')->once();
    } else {
        expectFilter($hook)->once();
        expectAction('pre_get_posts')->never();
    }

    $old = $_GET;
    $_GET = [ListScreen::VIEW => 'fixture', 'mode' => 'list'];
    try {
        ListScreen::register(new WP_Screen(base: $base, id: $base, taxonomy: 'category'));
    } finally {
        $_GET = $old;
    }
})->with([
    'media' => ['upload', 'wp-media', 'manage_media_custom_column'],
    'users' => ['users', 'wp-users', 'manage_users_custom_column'],
    'taxonomy' => ['edit-tags', 'wp-taxonomy_category', 'manage_category_custom_column'],
]);
