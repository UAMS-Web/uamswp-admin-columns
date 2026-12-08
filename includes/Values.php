<?php

declare(strict_types=1);

namespace UAMSWeb\AdminColumns;

use WP_Post;
use WP_Term;
use WP_User;

defined('ABSPATH') || exit;

final class Values
{
    private const SIMPLE_ACF = ['text', 'textarea', 'number', 'range', 'email', 'url', 'true_false', 'select', 'radio', 'button_group'];

    private const DISPLAY_ACF = ['checkbox', 'image', 'file', 'gallery', 'relationship', 'post_object', 'taxonomy', 'google_map', 'link'];

    /** @return array<string, string> */
    public static function builtins(): array
    {
        return [
            'id' => __('ID', 'uamswp-admin-columns'),
            'title' => __('Title', 'uamswp-admin-columns'),
            'slug' => __('Slug', 'uamswp-admin-columns'),
            'status' => __('Status', 'uamswp-admin-columns'),
            'date' => __('Published Date', 'uamswp-admin-columns'),
            'modified' => __('Last Modified', 'uamswp-admin-columns'),
            'author' => __('Author', 'uamswp-admin-columns'),
            'parent' => __('Parent', 'uamswp-admin-columns'),
            'excerpt' => __('Excerpt', 'uamswp-admin-columns'),
            'content' => __('Content', 'uamswp-admin-columns'),
            'permalink' => __('Permalink', 'uamswp-admin-columns'),
            'menu_order' => __('Order', 'uamswp-admin-columns'),
            'featured_image' => __('Featured Image', 'uamswp-admin-columns'),
            'image' => __('Image Preview', 'uamswp-admin-columns'),
            'file_size' => __('File Size', 'uamswp-admin-columns'),
            'dimensions' => __('Dimensions', 'uamswp-admin-columns'),
            'file' => __('File URL', 'uamswp-admin-columns'),
            'page_template' => __('Page Template', 'uamswp-admin-columns'),
        ];
    }

    public static function object(string $screen, int $id): WP_Post|WP_User|WP_Term|null
    {
        $type = Screens::type($screen);
        $object = match (Screens::kind($screen)) {
            'user' => get_userdata($id),
            'term' => get_term($id, $type),
            default => get_post($id),
        };

        return match (true) {
            $object instanceof WP_Post && $object->post_type === $type && current_user_can('read_post', $id) => $object,
            $object instanceof WP_Term && $object->taxonomy === $type && Screens::can_view($screen) => $object,
            $object instanceof WP_User && current_user_can('list_users') && (! is_multisite() || is_user_member_of_blog($id)) => $object,
            default => null,
        };
    }

    public static function can_edit(string $screen, int $id): bool
    {
        $capability = match (Screens::kind($screen)) {
            'term' => 'edit_term',
            'user' => 'edit_user',
            default => 'edit_post',
        };

        return current_user_can($capability, $id);
    }

    /**
     * @param  array<string, mixed>  $column
     * @return array<string, mixed>|null
     */
    public static function field(array $column): ?array
    {
        if ($column['kind'] !== 'acf' || ! function_exists('acf_get_field')) {
            return null;
        }

        $field = acf_get_field($column['source']);

        return is_array($field) ? $field : null;
    }

    /**
     * @param  array<string, mixed>  $column
     */
    public static function meta_key(array $column): string
    {
        $key = match ($column['kind']) {
            'acf' => Views::text(self::field($column)['name'] ?? ''),
            'meta' => $column['source'],
            default => '',
        };

        // A field name beginning with an underscore is normally hidden by WordPress.
        return ! str_starts_with($key, '_') || $key === '_wp_attachment_image_alt' ? $key : '';
    }

    /**
     * @param  array<string, mixed>  $column
     */
    public static function label(array $column): string
    {
        if ($column['label'] !== '') {
            return $column['label'];
        }

        return match ($column['kind']) {
            'builtin' => self::builtins()[$column['source']] ?? $column['source'],
            'acf' => Views::text(self::field($column)['label'] ?? '') ?: $column['source'],
            'native' => self::native_label($column['source']),
            default => $column['source'],
        };
    }

    private static function native_label(string $source): string
    {
        return match ($source) {
            'name', 'username' => __('Name', 'uamswp-admin-columns'),
            'title' => __('Title', 'uamswp-admin-columns'),
            'author' => __('Author', 'uamswp-admin-columns'),
            'date' => __('Date', 'uamswp-admin-columns'),
            'email' => __('Email', 'uamswp-admin-columns'),
            'posts' => __('Posts', 'uamswp-admin-columns'),
            'role' => __('Role', 'uamswp-admin-columns'),
            default => $source,
        };
    }

    /**
     * @param  array<string, mixed>  $column
     */
    public static function read(string $screen, int $id, array $column, string $operation = 'read'): string
    {
        $object = self::object($screen, $id);
        if ($object === null) {
            return '';
        }

        if ($column['kind'] === 'native' || $column['kind'] === 'builtin') {
            if ($object instanceof WP_Post && in_array($column['source'], ['content', 'excerpt'], true)
                && ! self::can_edit($screen, $id) && post_password_required($object)) {
                return '';
            }

            return self::native_value($object, $id, $column['source']);
        }

        if ($column['kind'] === 'taxonomy' && $object instanceof WP_Post) {
            $terms = get_the_terms($id, $column['source']);

            return is_array($terms) ? implode(', ', wp_list_pluck($terms, 'name')) : '';
        }

        if (! self::field_access($screen, $id, $column, $operation)) {
            return '';
        }

        if ($column['kind'] === 'acf') {
            $field = self::field($column);
            $value = self::acf_raw($screen, $id, $column);

            return self::acf_text($field ?? [], $value);
        }

        return self::as_text(get_metadata(Screens::kind($screen), $id, self::meta_key($column), true));
    }

    /**
     * @param  array<string, mixed>  $column
     */
    public static function image(string $screen, int $id, array $column): string
    {
        $object = self::object($screen, $id);
        if ($object === null) {
            return '';
        }

        $image = match (true) {
            $column['kind'] === 'acf' && self::field_access($screen, $id, $column, 'read') && (self::field($column)['type'] ?? '') === 'image' => absint(self::acf_raw($screen, $id, $column)),
            $column['kind'] === 'builtin' && $object instanceof WP_Post && $column['source'] === 'featured_image' => (int) get_post_thumbnail_id($id),
            $column['kind'] === 'builtin' && $screen === 'wp-media' && $column['source'] === 'image' => $id,
            default => 0,
        };

        return $image > 0 && current_user_can('read_post', $image)
            ? wp_get_attachment_image($image, [60, 60])
            : '';
    }

    /**
     * A saved view describes presentation, not authority over object metadata.
     *
     * @param  array<string, mixed>  $column
     */
    private static function field_access(string $screen, int $id, array $column, string $operation): bool
    {
        if (! self::can_edit($screen, $id)) {
            return false;
        }

        $kind = Screens::kind($screen);
        $key = self::meta_key($column);
        if ($key === '') {
            return false;
        }

        // WordPress exposes attachment alt text to editors on its own media screen.
        if ($column['kind'] === 'meta' && $screen === 'wp-media' && $key === '_wp_attachment_image_alt') {
            return apply_filters('uamswp_admin_columns_allow_field', true, $screen, $id, $column, $operation) === true;
        }

        if ($operation === 'write' && $column['kind'] !== 'acf') {
            return false;
        }

        if (is_protected_meta($key, $kind) || ! current_user_can('edit_'.$kind.'_meta', $id, $key)
            || apply_filters('uamswp_admin_columns_allow_field', false, $screen, $id, $column, $operation) !== true) {
            return false;
        }

        if ($column['kind'] !== 'acf') {
            return $column['kind'] === 'meta';
        }

        // Limit to top-level fields in groups that actually appear on this post.
        if ($kind !== 'post' || ! str_starts_with($column['source'], 'field_')
            || (! registered_meta_key_exists('post', $key, Screens::type($screen)) && ! registered_meta_key_exists('post', $key))
            || ! function_exists('acf_get_field_groups') || ! function_exists('acf_get_fields')) {
            return false;
        }

        $field = self::field($column);
        if ($field === null || ! in_array($field['type'] ?? '', [...self::SIMPLE_ACF, ...self::DISPLAY_ACF], true)) {
            return false;
        }

        foreach (acf_get_field_groups(['post_id' => $id]) as $group) {
            foreach (acf_get_fields($group) ?: [] as $candidate) {
                if (($candidate['key'] ?? '') === $column['source']) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function native_value(WP_Post|WP_User|WP_Term $object, int $id, string $source): string
    {
        if ($source === 'id') {
            return (string) $id;
        }

        if ($object instanceof WP_User) {
            return match ($source) {
                'username' => $object->user_login,
                'name' => trim($object->first_name.' '.$object->last_name) ?: $object->display_name,
                'email' => $object->user_email,
                'role' => implode(', ', $object->roles),
                'posts' => (string) count_user_posts($id),
                default => '',
            };
        }

        if ($object instanceof WP_Term) {
            $parent = $object->parent ? get_term($object->parent, $object->taxonomy) : null;

            return match ($source) {
                'name', 'title' => $object->name,
                'slug' => $object->slug,
                'description' => self::as_text($object->description),
                'parent' => $parent instanceof WP_Term ? $parent->name : '',
                'posts' => (string) $object->count,
                default => '',
            };
        }

        return match ($source) {
            'title', 'name' => $object->post_title,
            'slug' => $object->post_name,
            'status' => $object->post_status,
            'date' => $object->post_date,
            'modified' => $object->post_modified,
            'author' => get_the_author_meta('display_name', (int) $object->post_author),
            'parent' => self::post_title($object->post_parent),
            'excerpt' => self::as_text($object->post_excerpt),
            'content' => self::as_text($object->post_content),
            'permalink' => get_permalink($object) ?: '',
            'menu_order' => (string) $object->menu_order,
            'featured_image' => self::attachment_url((int) get_post_thumbnail_id($id)),
            'image', 'file' => self::attachment_url($id),
            'file_size' => $object->post_type === 'attachment' ? self::file_size($id) : '',
            'dimensions' => self::dimensions($id),
            'page_template' => get_page_template_slug($object) ?: '',
            'categories', 'tags' => self::post_terms($id, $source === 'categories' ? 'category' : 'post_tag'),
            default => '',
        };
    }

    private static function file_size(int $id): string
    {
        $file = get_attached_file($id);
        $size = $file ? wp_filesize($file) : 0;

        return $size > 0 ? size_format($size) ?: '' : '';
    }

    private static function dimensions(int $id): string
    {
        $data = wp_get_attachment_metadata($id);

        return isset($data['width'], $data['height']) ? $data['width'].' × '.$data['height'] : '';
    }

    private static function post_terms(int $id, string $taxonomy): string
    {
        $terms = get_the_terms($id, $taxonomy);

        return is_array($terms) ? implode(', ', wp_list_pluck($terms, 'name')) : '';
    }

    private static function post_title(int $id): string
    {
        return $id > 0 && current_user_can('read_post', $id) ? get_the_title($id) : '';
    }

    private static function attachment_url(int $id): string
    {
        return $id > 0 && current_user_can('read_post', $id) ? wp_get_attachment_url($id) ?: '' : '';
    }

    private static function selector(string $screen, int $id): int|string
    {
        return match (Screens::kind($screen)) {
            'user' => 'user_'.$id,
            'term' => 'term_'.$id,
            default => $id,
        };
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private static function acf_raw(string $screen, int $id, array $column): mixed
    {
        return function_exists('get_field') ? get_field($column['source'], self::selector($screen, $id), false) : null;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private static function acf_text(array $field, mixed $value): string
    {
        $type = $field['type'] ?? '';
        if ($type === 'true_false') {
            return (string) $value === '1' ? __('Yes', 'uamswp-admin-columns') : ((string) $value === '0' ? __('No', 'uamswp-admin-columns') : '');
        }

        if ($type === 'google_map' || $type === 'link') {
            return self::as_text(is_array($value) ? ($value['address'] ?? $value['url'] ?? '') : $value);
        }

        $labels = match ($type) {
            'relationship', 'post_object' => array_map(static fn ($item): string => self::post_title(absint($item)), (array) $value),
            'image', 'file', 'gallery' => array_map(static fn ($item): string => self::attachment_url(absint($item)), (array) $value),
            'taxonomy' => array_map(static function ($item): string {
                $term = get_term(absint($item));

                return $term instanceof WP_Term ? $term->name : '';
            }, (array) $value),
            'select', 'radio', 'checkbox', 'button_group' => array_map(static fn ($item) => is_scalar($item) ? ($field['choices'][(string) $item] ?? $item) : '', (array) $value),
            'user', 'password' => [],
            default => (array) $value,
        };

        return self::as_text($labels);
    }

    public static function as_text(mixed $value, int $depth = 0): string
    {
        if (is_array($value) && $depth < 3) {
            return implode(', ', array_filter(
                array_map(static fn ($item): string => self::as_text($item, $depth + 1), array_slice($value, 0, 100)),
                static fn (string $item): bool => $item !== ''
            ));
        }

        return is_scalar($value) ? trim(wp_strip_all_tags((string) $value)) : '';
    }

    /**
     * @param  array<string, mixed>  $column
     * @return array{type: string, value: string, choices: array<string, string>}|null
     */
    public static function editor(string $screen, int $id, array $column): ?array
    {
        if (self::object($screen, $id) === null || ! self::can_edit($screen, $id)) {
            return null;
        }

        $kind = $column['kind'];
        $field = self::field($column);

        if ($kind === 'acf' && self::field_access($screen, $id, $column, 'write') && $field !== null
            && in_array($field['type'], self::SIMPLE_ACF, true) && empty($field['multiple'])) {
            $value = self::acf_raw($screen, $id, $column);
            $choices = (array) ($field['choices'] ?? []);
            if ($field['type'] === 'true_false') {
                $choices = ['0' => __('No', 'uamswp-admin-columns'), '1' => __('Yes', 'uamswp-admin-columns')];
            }

            return ['type' => $field['type'], 'value' => is_scalar($value) ? (string) $value : '', 'choices' => $choices];
        }

        if ($kind === 'meta') {
            $key = self::meta_key($column);
            // Arbitrary metadata can have plugin-specific validation or side effects.
            if ($key !== '_wp_attachment_image_alt' || ! self::field_access($screen, $id, $column, 'write')) {
                return null;
            }

            return ['type' => 'text', 'value' => self::as_text(get_post_meta($id, $key, true)), 'choices' => []];
        }

        $source = $column['source'];
        $allowed = match (Screens::kind($screen)) {
            'post' => ['title', 'slug', 'excerpt', 'menu_order'],
            'term' => ['name', 'slug', 'description'],
            default => [],
        };

        if (in_array($kind, ['native', 'builtin'], true) && in_array($source, $allowed, true)) {
            return [
                'type' => in_array($source, ['excerpt', 'description'], true) ? 'textarea' : ($source === 'menu_order' ? 'number' : 'text'),
                'value' => self::read($screen, $id, $column),
                'choices' => [],
            ];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $column
     */
    public static function write(string $screen, int $id, array $column, string $value): bool
    {
        return self::write_batch($screen, [$id], $column, $value)['saved'] === [$id];
    }

    /**
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $column
     * @return array{saved: list<int>, invalid: list<int>, failed: list<int>}
     */
    public static function write_batch(string $screen, array $ids, array $column, string $value): array
    {
        $prepared = $invalid = $saved = $failed = [];
        foreach ($ids as $id) {
            $candidate = self::prepare_write($screen, $id, $column, $value);
            if ($candidate === null) {
                $invalid[] = $id;
            } else {
                $prepared[$id] = $candidate;
            }
        }

        if ($invalid !== []) {
            return ['saved' => [], 'invalid' => $invalid, 'failed' => []];
        }

        foreach ($prepared as $id => $candidate) {
            if (self::editor($screen, $id, $column) === null
                || ! self::persist($screen, $id, $column, $candidate['value'], $candidate['previous'])) {
                $failed[] = $id;
            } else {
                $saved[] = $id;
            }
        }

        return ['saved' => $saved, 'invalid' => [], 'failed' => $failed];
    }

    /**
     * @param  array<string, mixed>  $column
     * @return array{value: string, previous: string}|null
     */
    private static function prepare_write(string $screen, int $id, array $column, string $value): ?array
    {
        $editor = self::editor($screen, $id, $column);
        if ($editor === null) {
            return null;
        }

        $input = $value;
        $value = match ($editor['type']) {
            'textarea' => sanitize_textarea_field($value),
            'url' => esc_url_raw($value, ['http', 'https']),
            'email' => sanitize_email($value),
            default => sanitize_text_field($value),
        };

        if (($editor['choices'] !== [] && ! array_key_exists($value, $editor['choices']))
            || (in_array($editor['type'], ['url', 'email'], true) && trim($input) !== '' && $value === '')
            || (in_array($editor['type'], ['number', 'range'], true) && $value !== '' && ! is_numeric($value))) {
            return null;
        }

        if (in_array($column['kind'], ['builtin', 'native'], true) && $column['source'] === 'menu_order'
            && filter_var($value, FILTER_VALIDATE_INT) === false) {
            return null;
        }

        if ($column['kind'] === 'acf') {
            $field = self::field($column);
            if ($field === null || ! function_exists('update_field') || ! function_exists('acf_validate_value')
                || (! empty($field['required']) && $value === '')) {
                return null;
            }

            if ($value !== '' && in_array($editor['type'], ['number', 'range'], true)
                && ((is_numeric($field['min'] ?? '') && (float) $value < (float) $field['min'])
                    || (is_numeric($field['max'] ?? '') && (float) $value > (float) $field['max']))) {
                return null;
            }

            if (! acf_validate_value($value, $field, $column['source'])) {
                return null;
            }
        }

        return ['value' => $value, 'previous' => $editor['value']];
    }

    /** @param array<string, mixed> $column */
    private static function persist(string $screen, int $id, array $column, string $value, string $previous): bool
    {
        if ($column['kind'] === 'acf') {
            return function_exists('update_field')
                && ($previous === $value || (bool) update_field($column['source'], $value, self::selector($screen, $id)));
        }

        if ($column['kind'] === 'meta') {
            return $previous === $value || (bool) update_post_meta($id, '_wp_attachment_image_alt', wp_slash($value));
        }

        $source = $column['source'];
        if (Screens::kind($screen) === 'term') {
            $taxonomy = Screens::type($screen);
            $updated = match ($source) {
                'name' => wp_update_term($id, $taxonomy, ['name' => wp_slash($value)]),
                'slug' => wp_update_term($id, $taxonomy, ['slug' => wp_slash($value)]),
                'description' => wp_update_term($id, $taxonomy, ['description' => wp_slash($value)]),
                default => null,
            };

            return is_array($updated);
        }

        $updated = match ($source) {
            'title' => wp_update_post(['ID' => $id, 'post_title' => wp_slash($value)], true),
            'slug' => wp_update_post(['ID' => $id, 'post_name' => wp_slash($value)], true),
            'excerpt' => wp_update_post(['ID' => $id, 'post_excerpt' => wp_slash($value)], true),
            'menu_order' => wp_update_post(['ID' => $id, 'menu_order' => (int) $value], true),
            default => null,
        };

        return $updated === $id;
    }
}
