<?php

declare(strict_types=1);

use UAMSWeb\AdminColumns\ListActions;
use UAMSWeb\AdminColumns\ListScreen;
use UAMSWeb\AdminColumns\Values;

use function Brain\Monkey\Functions\expect as expectFunction;
use function Brain\Monkey\Functions\when;

// Minimal post shape for unit tests that do not boot WordPress.
final class WP_Post
{
    public string $post_type = 'post';

    public string $post_title = 'Original';

    public string $post_content = 'Fixture body';

    public string $post_excerpt = 'Fixture excerpt';

    public string $post_name = '';

    public string $post_status = 'publish';

    public string $post_date = '';

    public string $post_modified = '';

    public string $post_author = '1';

    public int $post_parent = 0;

    public int $menu_order = 0;
}

beforeEach(function (): void {
    when('get_post')->alias(static fn (int $id): ?WP_Post => in_array($id, [11, 12], true) ? new WP_Post : null);
    when('current_user_can')->justReturn(true);
    when('sanitize_text_field')->returnArg();
    when('wp_strip_all_tags')->returnArg();
    when('wp_slash')->returnArg();
});

it('redacts password-protected text for readers but not editors', function (): void {
    when('post_password_required')->justReturn(true);
    when('current_user_can')->alias(static fn (string $capability): bool => $capability === 'read_post');
    $content = ['kind' => 'builtin', 'source' => 'content'];
    $excerpt = ['kind' => 'native', 'source' => 'excerpt'];

    expect(Values::read('post', 11, $content))->toBe('')
        ->and(Values::read('post', 11, $excerpt, 'export'))->toBe('')
        ->and(Values::read('post', 11, ['kind' => 'builtin', 'source' => 'title'], 'export'))->toBe('Original');

    when('post_password_required')->justReturn(false);
    expect(Values::read('post', 11, $content, 'export'))->toBe('Fixture body');

    when('post_password_required')->justReturn(true);
    when('current_user_can')->justReturn(true);
    expect(Values::read('post', 11, $excerpt, 'export'))->toBe('Fixture excerpt');
});

it('rejects missing and wrong-type rows without looking up their metadata', function (): void {
    expectFunction('get_metadata')->never();
    $column = ['kind' => 'meta', 'source' => 'fixture_label'];

    expect(Values::read('post', 99, $column, 'export'))->toBe('')
        ->and(Values::read('page', 11, $column, 'export'))->toBe('')
        ->and(Values::editor('page', 11, ['kind' => 'native', 'source' => 'title']))->toBeNull();
});

it('requires separate approval to include custom metadata in an export', function (): void {
    when('is_protected_meta')->justReturn(false);
    $column = ['kind' => 'meta', 'source' => 'fixture_label'];
    expectFunction('get_metadata')->once()->with('post', 11, 'fixture_label', true)->andReturn('Synthetic label');
    when('apply_filters')->alias(static fn (string $hook, bool $default, string $screen, int $id, array $field, string $operation): bool => $hook === 'uamswp_admin_columns_allow_field'
        && ! $default && $screen === 'post' && $id === 11 && $field['source'] === 'fixture_label' && $operation === 'read');

    expect(Values::read('post', 11, $column))->toBe('Synthetic label')
        ->and(Values::read('post', 11, $column, 'export'))->toBe('')
        ->and(Values::editor('post', 11, $column))->toBeNull();
});

it('does not let a field policy override WordPress metadata permissions', function (): void {
    when('is_protected_meta')->justReturn(false);
    expectFunction('get_metadata')->never();
    expectFunction('apply_filters')->never();
    when('current_user_can')->alias(static fn (string $capability): bool => in_array($capability, ['read_post', 'edit_post'], true));

    expect(Values::read('post', 11, ['kind' => 'meta', 'source' => 'fixture_label'], 'export'))->toBe('')
        ->and(Values::read('post', 11, ['kind' => 'meta', 'source' => '_fixture_hidden']))->toBe('');
});

it('does not persist any of a mixed-permission batch', function (): void {
    when('current_user_can')->alias(static fn (string $capability, int $id): bool => $capability === 'read_post' || ($capability === 'edit_post' && $id === 11));
    expectFunction('wp_update_post')->never();

    expect(Values::write_batch('post', [11, 12], ['kind' => 'native', 'source' => 'title'], 'Updated'))
        ->toBe(['saved' => [], 'invalid' => [12], 'failed' => []]);
});

it('reports individual persistence failures without counting them as saved', function (): void {
    expectFunction('wp_update_post')->once()->with(['ID' => 11, 'post_title' => 'Updated'], true)->andReturn(11);
    expectFunction('wp_update_post')->once()->with(['ID' => 12, 'post_title' => 'Updated'], true)->andReturn(0);

    expect(Values::write_batch('post', [11, 12], ['kind' => 'native', 'source' => 'title'], 'Updated'))
        ->toBe(['saved' => [11], 'invalid' => [], 'failed' => [12]]);
});

it('rejects a stale export revision before emitting a download', function (): void {
    $shown = ['screen' => 'post', 'roles' => [], 'users' => [], 'columns' => [['id' => 'column-one', 'export' => true]]];
    $current = $shown;
    $current['columns'][0]['export'] = false;
    $request = ['screen' => 'post', 'view' => 'example', 'revision' => ListScreen::revision($shown), 'ids' => '11'];

    expectFunction('check_admin_referer')->once()->with(ListActions::EXPORT);
    when('wp_unslash')->returnArg();
    when('sanitize_key')->returnArg();
    when('__')->returnArg();
    when('esc_html__')->returnArg();
    when('get_post_types')->justReturn([(object) ['name' => 'post', 'labels' => (object) ['name' => 'Posts']]]);
    when('get_taxonomies')->justReturn([]);
    when('get_post_type_object')->justReturn((object) ['cap' => (object) ['edit_posts' => 'edit_posts']]);
    when('wp_get_current_user')->justReturn((object) ['ID' => 1, 'roles' => ['editor']]);
    when('get_option')->justReturn(['example' => $current]);
    expectFunction('nocache_headers')->never();
    expectFunction('wp_die')->once()
        ->with('This view changed. Reload the page before exporting.', '', ['response' => 409])
        ->andThrow(new DomainException('Stale export'));

    $prior = $_POST;
    $_POST = $request;
    try {
        expect(static fn () => ListActions::export())->toThrow(DomainException::class, 'Stale export');
    } finally {
        $_POST = $prior;
    }
});
