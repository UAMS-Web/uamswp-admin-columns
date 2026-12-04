<?php

declare(strict_types=1);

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
