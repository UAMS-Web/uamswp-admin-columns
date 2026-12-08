<?php

declare(strict_types=1);

use UAMSWeb\AdminColumns\Values;

final class AcfPolicyTest extends WP_UnitTestCase
{
    public function test_opt_in_does_not_replace_field_location_and_value_validation(): void
    {
        if (! function_exists('acf_add_local_field_group') || ! function_exists('update_field') || ! function_exists('get_field') || ! function_exists('acf_get_field_groups')) {
            self::markTestSkipped('Set WP_TESTS_ACF_FILE to exercise the real ACF plugin.');
        }

        $field = 'field_audit_number';
        acf_add_local_field_group([
            'key' => 'group_audit_fixture',
            'title' => 'Audit fixture',
            'fields' => [['key' => $field, 'name' => 'audit_number', 'label' => 'Example number', 'type' => 'number', 'min' => 1, 'max' => 5]],
            'location' => [[['param' => 'post_type', 'operator' => '==', 'value' => 'post']]],
        ]);

        $user = self::factory()->user->create(['role' => 'editor']);
        $post = self::factory()->post->create(['post_type' => 'post']);
        $page = self::factory()->post->create(['post_type' => 'page']);
        self::assertIsInt($user);
        self::assertIsInt($post);
        self::assertIsInt($page);
        wp_set_current_user($user);

        $column = ['kind' => 'acf', 'source' => $field];
        update_field($field, '2', $post);
        self::assertSame('2', (string) get_field($field, $post, false), 'ACF fixture initialized');
        self::assertContains('group_audit_fixture', wp_list_pluck(acf_get_field_groups(['post_id' => $post]), 'key'), 'Field group matches fixture');
        self::assertNull(Values::editor('post', $post, $column));

        $allow = static fn (bool $allowed, string $screen, int $id, array $field, string $operation): bool => in_array($operation, ['read', 'write'], true);
        add_filter('uamswp_admin_columns_allow_field', $allow, 10, 5);
        try {
            self::assertNull(Values::editor('post', $post, $column));
            self::assertTrue(register_post_meta('', 'audit_number', [
                'type' => 'string',
                'single' => true,
                'show_in_rest' => false,
                'auth_callback' => static fn (bool $allowed, string $key, int $id, int $userId): bool => user_can($userId, 'edit_post', $id),
            ]));
            self::assertTrue(current_user_can('edit_post_meta', $post, 'audit_number'));
            self::assertSame('2', Values::read('post', $post, $column));
            self::assertSame('', Values::read('post', $post, $column, 'export'));
            self::assertNull(Values::editor('page', $page, $column));
            self::assertFalse(Values::write('post', $post, $column, '6'));
            self::assertSame('2', Values::read('post', $post, $column));
            self::assertTrue(Values::write('post', $post, $column, '3'));
            self::assertSame('3', Values::read('post', $post, $column));
        } finally {
            unregister_post_meta('', 'audit_number');
            remove_filter('uamswp_admin_columns_allow_field', $allow);
        }
    }
}
