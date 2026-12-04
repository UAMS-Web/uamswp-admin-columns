<?php

declare(strict_types=1);

use UAMSWeb\AdminColumns\Legacy;
use UAMSWeb\AdminColumns\PostQuery;
use UAMSWeb\AdminColumns\Values;
use UAMSWeb\AdminColumns\Views;

final class ViewsTest extends WP_UnitTestCase
{
    public function test_import_keeps_column_order_access_and_local_edits(): void
    {
        $admin = self::factory()->user->create(['role' => 'administrator']);
        $editor = self::factory()->user->create(['role' => 'editor']);
        self::assertIsInt($admin);
        self::assertIsInt($editor);
        wp_set_current_user($admin);

        $rows = [[
            'list_id' => 'example',
            'list_key' => 'page',
            'title' => 'Example',
            'columns' => serialize([['type' => 'title'], ['type' => 'column-postid']]),
            'settings' => serialize(['roles' => ['administrator']]),
        ]];

        self::assertSame(1, Legacy::import($rows)['imported']);
        $views = Views::all();
        self::assertSame(['title', 'id'], array_column($views['legacy-example']['columns'], 'source'));
        self::assertArrayHasKey('legacy-example', Views::for_screen('page'));
        wp_set_current_user($editor);
        self::assertSame([], Views::for_screen('page'));

        $views['legacy-example']['title'] = 'Local title';
        self::assertTrue(Views::save($views));
        self::assertSame(0, Legacy::import($rows)['imported']);
        self::assertSame('Local title', Views::all()['legacy-example']['title']);
    }

    public function test_inline_edits_require_access_to_the_exact_post_and_screen(): void
    {
        $own = self::factory()->user->create(['role' => 'author']);
        $other = self::factory()->user->create(['role' => 'author']);
        $post = self::factory()->post->create(['post_author' => $own, 'post_title' => 'Before']);
        $column = ['kind' => 'native', 'source' => 'title'];

        self::assertIsInt($own);
        self::assertIsInt($other);
        self::assertIsInt($post);
        wp_set_current_user($other);
        self::assertFalse(Values::write('post', $post, $column, 'Blocked'));
        self::assertSame('Before', get_post_field('post_title', $post));

        wp_set_current_user($own);
        self::assertFalse(Values::write('page', $post, $column, 'Wrong screen'));
        self::assertTrue(Values::write('post', $post, $column, 'After \\ edit'));
        self::assertSame('After \\ edit', get_post_field('post_title', $post));
    }

    public function test_password_protected_content_is_redacted_for_other_authors(): void
    {
        $owner = self::factory()->user->create(['role' => 'author']);
        $reader = self::factory()->user->create(['role' => 'author']);
        $post = self::factory()->post->create([
            'post_author' => $owner,
            'post_status' => 'publish',
            'post_password' => 'fixture-password',
            'post_content' => 'Private fixture body',
            'post_excerpt' => 'Private fixture excerpt',
        ]);

        self::assertIsInt($post);
        self::assertIsInt($reader);
        self::assertIsInt($owner);
        wp_set_current_user($reader);
        self::assertNotNull(Values::object('post', $post));
        foreach (['read', 'export'] as $operation) {
            foreach (['content', 'excerpt'] as $source) {
                self::assertSame('', Values::read('post', $post, ['kind' => 'builtin', 'source' => $source], $operation));
            }
        }
        wp_set_current_user($owner);
        self::assertSame('Private fixture body', Values::read('post', $post, ['kind' => 'builtin', 'source' => 'content']));
    }

    public function test_custom_field_policy_negotiates_permissions_per_operation(): void
    {
        $editor = self::factory()->user->create(['role' => 'editor']);
        $post = self::factory()->post->create();
        self::assertIsInt($editor);
        self::assertIsInt($post);
        wp_set_current_user($editor);
        $column = ['kind' => 'meta', 'source' => 'audit_example'];
        update_post_meta($post, 'audit_example', 'Synthetic value');

        self::assertSame('', Values::read('post', $post, $column));
        $allow = static fn (bool $allowed, string $screen, int $id, array $field, string $operation): bool => $operation === 'read';
        add_filter('uamswp_admin_columns_allow_field', $allow, 10, 5);
        try {
            self::assertSame('Synthetic value', Values::read('post', $post, $column));
            self::assertSame('', Values::read('post', $post, $column, 'export'));
            self::assertNull(Values::editor('post', $post, $column));
            self::assertSame('', PostQuery::sort_type('post', $column));
            self::assertSame('', PostQuery::filter_type('post', $column));
        } finally {
            remove_filter('uamswp_admin_columns_allow_field', $allow);
        }
    }

    public function test_import_skips_columns_with_an_unknown_access_policy(): void
    {
        $row = ['list_id' => 'unknown', 'list_key' => 'post', 'title' => 'Unknown access',
            'columns' => serialize([['type' => 'title']]), 'settings' => '{'];
        $result = Legacy::import([$row]);
        self::assertSame(1, $result['skipped']);
        self::assertSame(0, $result['imported']);
        self::assertArrayNotHasKey('legacy-unknown', Views::all());
    }

    public function test_batch_validation_preserves_existing_rows_when_any_row_is_ineligible(): void
    {
        $actor = self::factory()->user->create(['role' => 'author']);
        $other = self::factory()->user->create(['role' => 'author']);
        $first = self::factory()->post->create(['post_author' => $actor, 'post_title' => 'First']);
        $second = self::factory()->post->create(['post_author' => $other, 'post_title' => 'Second']);
        self::assertIsInt($actor);
        self::assertIsInt($first);
        self::assertIsInt($second);
        wp_set_current_user($actor);
        $result = Values::write_batch('post', [$first, $second], ['kind' => 'native', 'source' => 'title'], 'Updated');
        self::assertSame(['saved' => [], 'invalid' => [$second], 'failed' => []], $result);
        self::assertSame('First', get_post_field('post_title', $first));
        self::assertSame('Second', get_post_field('post_title', $second));
    }

    public function test_views_are_saved_per_site(): void
    {
        if (! is_multisite()) {
            self::markTestSkipped('This test uses separate sites in a WordPress network.');
        }

        Views::save(['first' => Views::clean(['title' => 'First'])]);
        $site = self::factory()->blog->create();
        self::assertIsInt($site);
        switch_to_blog($site);
        try {
            self::assertSame([], Views::all());
            Views::save(['second' => Views::clean(['title' => 'Second'])]);
            self::assertArrayHasKey('second', Views::all());
        } finally {
            restore_current_blog();
        }

        self::assertArrayHasKey('first', Views::all());
        self::assertArrayNotHasKey('second', Views::all());
    }
}
