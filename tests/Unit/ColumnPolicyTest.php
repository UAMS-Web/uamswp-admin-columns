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

it('keeps scalar text and bounded display lists readable', function (): void {
    when('wp_strip_all_tags')->alias(static fn (string $value): string => strip_tags($value));
    expect(Values::as_text(['<b>Room</b>', '', 0, ['West', ['Wing', ['Not displayed']]], new stdClass]))->toBe('Room, 0, West, Wing')
        ->and(Values::as_text(null))->toBe('')
        ->and(Values::as_text(false))->toBe('')
        ->and(Values::as_text('  <i>Place</i>  '))->toBe('Place')
        ->and(explode(', ', Values::as_text(range(1, 101))))->toHaveCount(100);
});

it('reads native post values and resolves optional relationships under WordPress permissions', function (): void {
    $post = new WP_Post;
    $post->post_name = 'example-post';
    $post->post_date = '2026-01-01';
    $post->post_modified = '2026-02-01';
    $post->post_parent = 22;
    $post->menu_order = 5;
    when('get_post')->justReturn($post);
    when('get_permalink')->justReturn('https://example.org/example-post/');
    when('get_the_author_meta')->justReturn('Fixture author');
    when('get_the_title')->justReturn('Fixture parent');
    when('get_page_template_slug')->justReturn('wide.php');
    when('get_post_thumbnail_id')->justReturn(24);
    when('wp_get_attachment_url')->justReturn('https://example.org/image.png');
    when('wp_get_attachment_metadata')->justReturn(['width' => 120, 'height' => 60]);
    when('get_the_terms')->alias(static fn (int $id, string $taxonomy): array => [(object) ['name' => $taxonomy]]);
    when('wp_list_pluck')->alias(static fn (array $objects, string $key): array => array_map(static fn (object $row): string => (string) ($row->{$key} ?? ''), $objects));

    foreach ([
        'id' => '11', 'name' => 'Original', 'slug' => 'example-post', 'status' => 'publish',
        'date' => '2026-01-01', 'modified' => '2026-02-01', 'author' => 'Fixture author',
        'parent' => 'Fixture parent', 'permalink' => 'https://example.org/example-post/',
        'menu_order' => '5', 'page_template' => 'wide.php', 'featured_image' => 'https://example.org/image.png',
        'dimensions' => '120 × 60', 'categories' => 'category', 'tags' => 'post_tag', 'unsupported' => '',
    ] as $source => $expected) {
        expect(Values::read('post', 11, ['kind' => 'builtin', 'source' => $source]))->toBe($expected);
    }

    when('current_user_can')->alias(static fn (string $capability, int $id): bool => $id === 11);
    expect(Values::read('post', 11, ['kind' => 'builtin', 'source' => 'parent']))->toBe('')
        ->and(Values::read('post', 11, ['kind' => 'builtin', 'source' => 'featured_image']))->toBe('')
        ->and(Values::read('post', 11, ['kind' => 'taxonomy', 'source' => 'topic']))->toBe('topic');
});

it('selects native editor types and rejects a fractional menu order before saving', function (): void {
    expect(Values::editor('post', 11, ['kind' => 'builtin', 'source' => 'excerpt']))
        ->toBe(['type' => 'textarea', 'value' => 'Fixture excerpt', 'choices' => []])
        ->and(Values::editor('post', 11, ['kind' => 'native', 'source' => 'menu_order']))
        ->toBe(['type' => 'number', 'value' => '0', 'choices' => []])
        ->and(Values::editor('post', 11, ['kind' => 'native', 'source' => 'status']))->toBeNull();

    expectFunction('wp_update_post')->once()->with(['ID' => 11, 'menu_order' => -2], true)->andReturn(11);
    $column = ['kind' => 'native', 'source' => 'menu_order'];
    expect(Values::write('post', 11, $column, '1.5'))->toBeFalse()
        ->and(Values::write('post', 11, $column, 'not numeric'))->toBeFalse()
        ->and(Values::write('post', 11, $column, '-2'))->toBeTrue();
});

it('gives the normal media alt editor a field-policy veto and avoids redundant writes', function (): void {
    $post = new WP_Post;
    $post->post_type = 'attachment';
    when('get_post')->justReturn($post);
    $alt = ['kind' => 'meta', 'source' => '_wp_attachment_image_alt'];
    when('get_post_meta')->justReturn('Original alt');
    when('get_metadata')->justReturn('Original alt');
    when('apply_filters')->returnArg(2);
    expectFunction('update_post_meta')->once()->with(11, '_wp_attachment_image_alt', 'Updated alt')->andReturn(true);

    expect(Values::read('wp-media', 11, $alt, 'export'))->toBe('Original alt')
        ->and(Values::editor('wp-media', 11, $alt))->toBe(['type' => 'text', 'value' => 'Original alt', 'choices' => []])
        ->and(Values::write('wp-media', 11, $alt, 'Original alt'))->toBeTrue()
        ->and(Values::write('wp-media', 11, $alt, 'Updated alt'))->toBeTrue();

    when('apply_filters')->justReturn(false);
    expect(Values::read('wp-media', 11, $alt, 'export'))->toBe('')
        ->and(Values::editor('wp-media', 11, $alt))->toBeNull()
        ->and(Values::write('wp-media', 11, $alt, 'Rejected'))->toBeFalse();
});

it('renders attachment images only for readable media', function (): void {
    $post = new WP_Post;
    when('get_post')->justReturn($post);
    when('get_post_thumbnail_id')->justReturn(24);
    expectFunction('wp_get_attachment_image')->once()->with(24, [60, 60])->andReturn('<img src="example.png" alt="">');
    $column = ['kind' => 'builtin', 'source' => 'featured_image'];
    expect(Values::image('post', 11, $column))->toBe('<img src="example.png" alt="">')
        ->and(Values::image('post', 11, ['kind' => 'native', 'source' => 'title']))->toBe('');

    when('current_user_can')->alias(static fn (string $capability, int $id): bool => $id === 11);
    expect(Values::image('post', 11, $column))->toBe('');
});

it('uses ACF choices only for a registered field in a matching group', function (): void {
    $column = ['kind' => 'acf', 'source' => 'field_fixture'];
    $field = ['key' => 'field_fixture', 'name' => 'fixture_choice', 'type' => 'select', 'choices' => ['red' => 'Red', 'blue' => 'Blue']];
    when('acf_get_field')->justReturn($field);
    when('acf_get_field_groups')->justReturn([['key' => 'group_fixture']]);
    when('acf_get_fields')->justReturn([$field]);
    when('registered_meta_key_exists')->justReturn(true);
    when('is_protected_meta')->justReturn(false);
    when('apply_filters')->justReturn(true);
    when('get_field')->justReturn('red');
    when('acf_validate_value')->justReturn(true);
    expectFunction('update_field')->once()->with('field_fixture', 'blue', 11)->andReturn(true);

    expect(Values::read('post', 11, $column))->toBe('Red')
        ->and(Values::editor('post', 11, $column))->toBe(['type' => 'select', 'value' => 'red', 'choices' => ['red' => 'Red', 'blue' => 'Blue']])
        ->and(Values::write('post', 11, $column, 'unknown'))->toBeFalse()
        ->and(Values::write('post', 11, $column, 'red'))->toBeTrue()
        ->and(Values::write('post', 11, $column, 'blue'))->toBeTrue();

    when('registered_meta_key_exists')->justReturn(false);
    expect(Values::read('post', 11, $column, 'export'))->toBe('')
        ->and(Values::editor('post', 11, $column))->toBeNull();

    when('registered_meta_key_exists')->justReturn(true);
    when('acf_get_fields')->justReturn([['key' => 'field_other']]);
    expect(Values::read('post', 11, $column, 'export'))->toBe('');
});

it('validates ACF numbers and treats required empty values as invalid', function (): void {
    $column = ['kind' => 'acf', 'source' => 'field_fixture'];
    $field = ['key' => 'field_fixture', 'name' => 'fixture_number', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 5];
    when('acf_get_field')->justReturn($field);
    when('acf_get_field_groups')->justReturn([['key' => 'group_fixture']]);
    when('acf_get_fields')->justReturn([$field]);
    when('registered_meta_key_exists')->justReturn(true);
    when('is_protected_meta')->justReturn(false);
    when('apply_filters')->justReturn(true);
    when('get_field')->justReturn('3');
    when('acf_validate_value')->alias(static fn (string $value): bool => $value !== '4');
    expectFunction('update_field')->once()->with('field_fixture', '1', 11)->andReturn(true);
    expectFunction('update_field')->once()->with('field_fixture', '5', 11)->andReturn(false);

    foreach (['0', '6', '', '44 letters', '4'] as $value) {
        expect(Values::write('post', 11, $column, $value))->toBeFalse();
    }
    expect(Values::write('post', 11, $column, '1'))->toBeTrue()
        ->and(Values::write('post', 11, $column, '5'))->toBeFalse();
});

it('displays a multiple ACF choice without offering a single-value editor', function (): void {
    $column = ['kind' => 'acf', 'source' => 'field_fixture'];
    $field = ['key' => 'field_fixture', 'name' => 'fixture_choices', 'type' => 'select', 'multiple' => true, 'choices' => ['red' => 'Red', 'blue' => 'Blue']];
    when('acf_get_field')->justReturn($field);
    when('acf_get_field_groups')->justReturn([['key' => 'group_fixture']]);
    when('acf_get_fields')->justReturn([$field]);
    when('registered_meta_key_exists')->justReturn(true);
    when('is_protected_meta')->justReturn(false);
    when('apply_filters')->justReturn(true);
    when('get_field')->justReturn(['red', 'blue', 'additional', []]);

    expect(Values::read('post', 11, $column, 'export'))->toBe('Red, Blue, additional')
        ->and(Values::editor('post', 11, $column))->toBeNull()
        ->and(Values::read('post', 11, ['kind' => 'acf', 'source' => 'fixture_choices']))->toBe('');
});

final class WP_User
{
    public int $ID = 11;

    public string $user_login = 'fixture';

    public string $first_name = 'Sample';

    public string $last_name = 'Person';

    public string $display_name = 'Fixture account';

    public string $user_email = 'fixture@example.org';

    /** @var list<string> */
    public array $roles = ['editor', 'author'];
}

final class WP_Term
{
    public string $taxonomy = 'category';

    public string $name = 'Example term';

    public string $slug = 'example';

    public string $description = 'Term description';

    public int $parent = 12;

    public int $count = 4;
}

it('displays the permitted user fields and enforces current-site membership', function (): void {
    $user = new WP_User;
    when('get_userdata')->justReturn($user);
    when('is_multisite')->justReturn(false);
    when('count_user_posts')->justReturn(7);
    foreach (['username' => 'fixture', 'name' => 'Sample Person', 'email' => 'fixture@example.org', 'role' => 'editor, author', 'posts' => '7', 'unsupported' => ''] as $source => $expected) {
        expect(Values::read('wp-users', 11, ['kind' => 'builtin', 'source' => $source]))->toBe($expected);
    }
    $user->first_name = '';
    $user->last_name = '';
    $name = ['kind' => 'native', 'source' => 'name'];
    expect(Values::read('wp-users', 11, $name))->toBe('Fixture account')
        ->and(Values::editor('wp-users', 11, $name))->toBeNull();

    when('is_multisite')->justReturn(true);
    when('is_user_member_of_blog')->justReturn(false);
    expect(Values::read('wp-users', 11, $name, 'export'))->toBe('');
    when('is_user_member_of_blog')->justReturn(true);
    expect(Values::read('wp-users', 11, $name))->toBe('Fixture account');
    when('current_user_can')->justReturn(false);
    expect(Values::read('wp-users', 11, $name))->toBe('');
});

it('reads term values in their own taxonomy and applies only supported term edits', function (): void {
    $term = new WP_Term;
    $parent = new WP_Term;
    $parent->name = 'Parent term';
    when('get_term')->alias(static fn (int $id): ?WP_Term => match ($id) {
        11 => $term, 12 => $parent, default => null
    });
    when('get_taxonomy')->justReturn((object) ['cap' => (object) ['manage_terms' => 'manage_categories']]);
    when('sanitize_textarea_field')->returnArg();
    $screen = 'wp-taxonomy_category';
    foreach (['name' => 'Example term', 'title' => 'Example term', 'slug' => 'example', 'description' => 'Term description', 'parent' => 'Parent term', 'posts' => '4', 'unsupported' => ''] as $source => $expected) {
        expect(Values::read($screen, 11, ['kind' => 'native', 'source' => $source]))->toBe($expected);
    }
    expect(Values::read('wp-taxonomy_other', 11, ['kind' => 'native', 'source' => 'name']))->toBe('');
    $term->parent = 0;
    expect(Values::read($screen, 11, ['kind' => 'native', 'source' => 'parent']))->toBe('');
    expectFunction('wp_update_term')->once()->with(11, 'category', ['name' => 'Changed'])->andReturn(['term_id' => 11, 'term_taxonomy_id' => 1]);
    expectFunction('wp_update_term')->once()->with(11, 'category', ['slug' => 'changed'])->andReturn(['term_id' => 11, 'term_taxonomy_id' => 1]);
    expectFunction('wp_update_term')->once()->with(11, 'category', ['description' => 'Changed'])->andReturn(new stdClass);
    expect(Values::write($screen, 11, ['kind' => 'native', 'source' => 'name'], 'Changed'))->toBeTrue()
        ->and(Values::write($screen, 11, ['kind' => 'native', 'source' => 'slug'], 'changed'))->toBeTrue()
        ->and(Values::write($screen, 11, ['kind' => 'native', 'source' => 'description'], 'Changed'))->toBeFalse();
});

it('displays ACF yes or no and uses the same choices for editing', function (): void {
    when('__')->returnArg();
    $column = ['kind' => 'acf', 'source' => 'field_fixture'];
    $field = ['key' => 'field_fixture', 'label' => 'Sample flag', 'name' => 'fixture_flag', 'type' => 'true_false'];
    when('acf_get_field')->justReturn($field);
    when('acf_get_field_groups')->justReturn([['key' => 'group_fixture']]);
    when('acf_get_fields')->justReturn([$field]);
    when('registered_meta_key_exists')->justReturn(true);
    when('is_protected_meta')->justReturn(false);
    when('apply_filters')->justReturn(true);
    when('get_field')->justReturn('1');
    expect(Values::read('post', 11, $column))->toBe('Yes');
    when('get_field')->justReturn('0');
    expect(Values::read('post', 11, $column))->toBe('No')
        ->and(Values::editor('post', 11, $column))->toBe(['type' => 'true_false', 'value' => '0', 'choices' => ['0' => 'No', '1' => 'Yes']])
        ->and(Values::label($column + ['label' => '']))->toBe('Sample flag');
    when('get_field')->justReturn('');
    expect(Values::read('post', 11, $column))->toBe('');
});
