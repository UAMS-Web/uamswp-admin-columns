<?php

declare(strict_types=1);

use UAMSWeb\AdminColumns\Legacy;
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
