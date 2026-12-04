<?php

declare(strict_types=1);

namespace UAMSWeb\AdminColumns;

defined('ABSPATH') || exit;

final class Legacy
{
    private const BUILTIN = [
        'column-postid' => 'id', 'column-termid' => 'id', 'column-title_raw' => 'title',
        'column-slug' => 'slug', 'column-status' => 'status', 'column-modified' => 'modified',
        'Modified' => 'modified', 'column-date_published' => 'date', 'column-excerpt' => 'excerpt',
        'column-content' => 'content', 'column-permalink' => 'permalink', 'column-order' => 'menu_order',
        'column-parent' => 'parent', 'column-term_parent' => 'parent', 'column-author_name' => 'author',
        'column-featured_image' => 'featured_image', 'featured_image' => 'featured_image',
        'column-image' => 'image', 'provider_post_thumbs' => 'featured_image', 'column-file_size' => 'file_size',
        'column-dimensions' => 'dimensions', 'column-full_path' => 'file', 'column-caption' => 'excerpt',
        'column-page_template' => 'page_template',
    ];

    private const META = ['column-alternate_text' => '_wp_attachment_image_alt', 'column-nickname' => 'nickname'];

    /** @return list<array<string, string>>|null */
    public static function rows(): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix.'admin_columns';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            return [];
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare('SELECT list_id, list_key, title, columns, settings FROM %i ORDER BY id', $table),
            ARRAY_A
        );

        if (! is_array($rows) || $wpdb->last_error !== '') {
            return null;
        }

        $layouts = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $layouts[] = [
                    'list_id' => (string) ($row['list_id'] ?? ''),
                    'list_key' => (string) ($row['list_key'] ?? ''),
                    'title' => (string) ($row['title'] ?? ''),
                    'columns' => (string) ($row['columns'] ?? ''),
                    'settings' => (string) ($row['settings'] ?? ''),
                ];
            }
        }

        return $layouts;
    }

    /** @param list<array<string, string>> $rows
     * @return array{imported: int, skipped: int, unsupported: int, saved: bool}
     */
    public static function import(array $rows): array
    {
        $views = Views::all();
        $screens = Screens::choices();
        $imported = $skipped = $unsupported = 0;

        foreach ($rows as $row) {
            $id = 'legacy-'.sanitize_key($row['list_id']);
            if ($id === 'legacy-' || isset($views[$id]) || ! isset($screens[$row['list_key']])) {
                $skipped++;

                continue;
            }

            $original = self::decode($row['columns']);
            $settings = self::decode_checked($row['settings']);
            if ($settings === null || ! self::access_is_known($settings)) {
                $skipped++;

                continue;
            }
            $columns = [];
            foreach ($original as $column) {
                if (is_array($column)) {
                    $normalized = self::column($column, $settings);
                    if ($normalized !== []) {
                        $columns[] = $normalized;
                    }
                }
            }

            if ($columns === []) {
                $skipped++;

                continue;
            }

            $unsupported += count($original) - count($columns);
            $views[$id] = Views::clean([
                'screen' => $row['list_key'],
                'title' => $row['title'] !== '' ? $row['title'] : $screens[$row['list_key']],
                'roles' => $settings['roles'] ?? [],
                'users' => $settings['users'] ?? [],
                'scroll' => $settings['horizontal_scrolling'] ?? false,
                'columns' => $columns,
            ]);
            $imported++;
        }

        return ['imported' => $imported, 'skipped' => $skipped, 'unsupported' => $unsupported, 'saved' => Views::save($views)];
    }

    /** @return array<array-key, mixed> */
    public static function decode(?string $value): array
    {
        return self::decode_checked($value) ?? [];
    }

    /** @return array<array-key, mixed>|null */
    private static function decode_checked(?string $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        if (! str_starts_with($value, 'a:')) {
            return null;
        }

        // Legacy data uses PHP arrays. Never allow stored objects to be created.
        $decoded = @unserialize($value, ['allowed_classes' => false]); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

        return is_array($decoded) ? $decoded : null;
    }

    /** @param array<array-key, mixed> $settings */
    public static function access_is_known(array $settings): bool
    {
        $hasRoles = array_key_exists('roles', $settings);
        $hasUsers = array_key_exists('users', $settings);
        if (! $hasRoles && ! $hasUsers) {
            return false;
        }

        $roles = $hasRoles ? self::access_list($settings['roles']) : [];
        $users = $hasUsers ? self::access_list($settings['users']) : [];
        if ($roles === null || $users === null) {
            return false;
        }

        foreach ($roles as $role) {
            if (! is_string($role) || ! preg_match('/^[a-z0-9_-]+$/D', trim($role))) {
                return false;
            }
        }

        foreach ($users as $user) {
            if ((! is_string($user) && ! is_int($user))
                || filter_var(trim((string) $user), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                return false;
            }
        }

        // A shared view must explicitly declare both lists empty.
        return $roles !== [] || $users !== [] || ($hasRoles && $hasUsers);
    }

    /** @return list<mixed>|null */
    private static function access_list(mixed $value): ?array
    {
        if (is_string($value)) {
            return trim($value) === '' ? [] : explode(',', $value);
        }

        return is_array($value) && array_is_list($value) ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $column
     * @param  array<array-key, mixed>  $settings
     * @return array<string, mixed>
     */
    public static function column(array $column, array $settings = []): array
    {
        $type = Views::text($column['type'] ?? '');
        $kind = match (true) {
            str_starts_with($type, 'field_') || $type === 'column-acf_field' => 'acf',
            $type === 'column-meta' || isset(self::META[$type]) => 'meta',
            $type === 'column-taxonomy' || str_starts_with($type, 'taxonomy-') => 'taxonomy',
            isset(self::BUILTIN[$type]) => 'builtin',
            default => 'native',
        };

        $source = match ($kind) {
            'acf' => Views::text($column['field'] ?? $column['acf_field'] ?? $type),
            'meta' => self::META[$type] ?? Views::text($column['custom_field'] ?? $column['field'] ?? $column['meta_key'] ?? ''),
            'taxonomy' => Views::text($column['taxonomy'] ?? ($type !== 'column-taxonomy' ? substr($type, 9) : '')),
            'builtin' => self::BUILTIN[$type],
            default => $type,
        };

        if ($source === '' || in_array($source, ['column-actions', 'cb'], true)) {
            return [];
        }

        return [
            'kind' => $kind,
            'source' => $source,
            'label' => $column['label'] ?? '',
            'width' => $column['width'] ?? 0,
            'unit' => $column['width_unit'] ?? '',
            'sort' => $column['sort'] ?? false,
            'filter' => ($settings['hide_smart_filters'] ?? '') !== 'on'
                && in_array('on', [$column['filter'] ?? '', $column['search'] ?? ''], true),
            'edit' => ($settings['hide_inline_edit'] ?? '') !== 'on' && ($column['edit'] ?? '') === 'on',
            'bulk' => ($settings['hide_bulk_edit'] ?? '') !== 'on' && ($column['bulk_edit'] ?? '') === 'on',
            'export' => ($settings['hide_export'] ?? '') !== 'on' && ($column['export'] ?? '') === 'on',
        ];
    }
}
