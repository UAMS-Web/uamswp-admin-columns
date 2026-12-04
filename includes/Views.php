<?php

declare(strict_types=1);

namespace UAMSWeb\AdminColumns;

defined('ABSPATH') || exit;

final class Views
{
    public const OPTION = 'uamswp_admin_columns_views';

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $views = get_option(self::OPTION, []);

        return is_array($views) ? $views : [];
    }

    /** @return array<string, array<string, mixed>> */
    public static function for_screen(string $screen): array
    {
        $user = wp_get_current_user();

        return array_filter(self::all(), static function (array $view) use ($screen, $user): bool {
            if ($view['screen'] !== $screen) {
                return false;
            }

            return ($view['roles'] === [] && $view['users'] === [])
                || in_array($user->ID, $view['users'], true)
                || array_intersect($user->roles, $view['roles']) !== [];
        });
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        $columns = [];
        $ids = [];
        foreach (array_slice((array) ($input['columns'] ?? []), 0, 70) as $column) {
            if (! is_array($column)) {
                continue;
            }

            $kind = self::text($column['kind'] ?? '');
            $source = self::text($column['source'] ?? '');
            if (! in_array($kind, ['native', 'builtin', 'acf', 'meta', 'taxonomy'], true) || $source === '') {
                continue;
            }

            $id = self::text($column['id'] ?? '');
            if (! preg_match('/^[a-z0-9-]{16,64}$/D', $id) || isset($ids[$id])) {
                $id = wp_generate_uuid4();
            }
            $ids[$id] = true;

            $width = min(1000, absint($column['width'] ?? 0));
            $unit = ($column['unit'] ?? '') === '%' ? '%' : 'px';
            $columns[] = [
                'id' => $id,
                'kind' => $kind,
                'source' => $source,
                'label' => self::text($column['label'] ?? ''),
                'sort' => self::enabled($column['sort'] ?? false),
                'filter' => self::enabled($column['filter'] ?? false),
                'edit' => self::enabled($column['edit'] ?? false),
                'bulk' => self::enabled($column['bulk'] ?? false),
                'export' => self::enabled($column['export'] ?? false),
                'width' => $unit === '%' ? min(100, $width) : $width,
                'unit' => $unit,
            ];
        }

        $screen = sanitize_key(self::text($input['screen'] ?? ''));

        return [
            'screen' => $screen,
            'title' => self::text($input['title'] ?? ''),
            'roles' => array_values(array_filter(array_map(sanitize_key(...), self::items($input['roles'] ?? [])))),
            'users' => array_values(array_filter(array_map(absint(...), self::items($input['users'] ?? [])))),
            'scroll' => self::enabled($input['scroll'] ?? false),
            'columns' => $columns,
        ];
    }

    /** @param array<string, array<string, mixed>> $views */
    public static function save(array $views): bool
    {
        return $views === self::all() || update_option(self::OPTION, $views, false);
    }

    public static function text(mixed $value): string
    {
        return is_string($value) ? sanitize_text_field($value) : '';
    }

    /** @return list<string> */
    private static function items(mixed $value): array
    {
        $items = is_string($value) ? explode(',', $value) : (array) $value;

        return array_values(array_map(static fn ($item): string => is_scalar($item) ? trim((string) $item) : '', $items));
    }

    private static function enabled(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'on'], true);
    }
}
