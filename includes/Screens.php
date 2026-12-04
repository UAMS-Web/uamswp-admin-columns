<?php

declare(strict_types=1);

namespace UAMSWeb\AdminColumns;

use WP_Screen;

defined('ABSPATH') || exit;

final class Screens
{
    /** @return array<string, string> */
    public static function choices(): array
    {
        $choices = [
            'wp-media' => __('Media Library', 'uamswp-admin-columns'),
            'wp-users' => __('Users', 'uamswp-admin-columns'),
        ];

        foreach (get_post_types(['show_ui' => true], 'objects') as $postType) {
            if ($postType->name !== 'attachment') {
                $choices[$postType->name] = $postType->labels->name;
            }
        }

        foreach (get_taxonomies(['show_ui' => true], 'objects') as $taxonomy) {
            $choices['wp-taxonomy_'.$taxonomy->name] = $taxonomy->labels->name;
        }

        return $choices;
    }

    public static function key(WP_Screen $screen): string
    {
        if ($screen->in_admin('network')) {
            return '';
        }

        return match ($screen->base) {
            'upload' => 'wp-media',
            'users' => 'wp-users',
            'edit-tags' => 'wp-taxonomy_'.$screen->taxonomy,
            'edit' => $screen->post_type,
            default => '',
        };
    }

    public static function kind(string $key): string
    {
        return match (true) {
            $key === 'wp-users' => 'user',
            str_starts_with($key, 'wp-taxonomy_') => 'term',
            default => 'post',
        };
    }

    public static function type(string $key): string
    {
        return match (self::kind($key)) {
            'term' => substr($key, strlen('wp-taxonomy_')),
            'user' => '',
            default => $key === 'wp-media' ? 'attachment' : $key,
        };
    }

    public static function can_view(string $key): bool
    {
        $type = self::type($key);

        return match (self::kind($key)) {
            'term' => ($taxonomy = get_taxonomy($type)) && current_user_can($taxonomy->cap->manage_terms),
            'user' => current_user_can('list_users'),
            default => ($postType = get_post_type_object($type)) && current_user_can($postType->cap->edit_posts),
        };
    }

    public static function url(string $key): string
    {
        $type = self::type($key);

        return match (true) {
            $key === 'wp-users' => admin_url('users.php'),
            $key === 'wp-media' => add_query_arg('mode', 'list', admin_url('upload.php')),
            self::kind($key) === 'term' => add_query_arg('taxonomy', $type, admin_url('edit-tags.php')),
            default => add_query_arg('post_type', $type, admin_url('edit.php')),
        };
    }
}
