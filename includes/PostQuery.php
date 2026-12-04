<?php

declare(strict_types=1);

namespace UAMSWeb\AdminColumns;

use WP_Query;

defined('ABSPATH') || exit;

final readonly class PostQuery
{
    public const FIELD = 'uams_columns_filter';

    public const VALUE = 'uams_columns_value';

    private const ORDER = [
        'title' => 'title',
        'date' => 'date',
        'modified' => 'modified',
        'id' => 'ID',
        'author' => 'author',
        'slug' => 'name',
        'parent' => 'parent',
        'menu_order' => 'menu_order',
    ];

    /** @param array<string, array<string, mixed>> $columns */
    public function __construct(private string $screen, private array $columns) {}

    /**
     * @param  array<string, mixed>  $column
     */
    public static function sort_type(string $screen, array $column): string
    {
        if (Screens::kind($screen) !== 'post') {
            return '';
        }

        $source = $column['source'];
        if (in_array($column['kind'], ['builtin', 'native'], true)) {
            return self::ORDER[$source] ?? '';
        }

        return self::can_query_meta($screen) && Values::meta_key($column) !== '' ? 'meta' : '';
    }

    /**
     * @param  array<string, mixed>  $column
     */
    public static function filter_type(string $screen, array $column): string
    {
        if (Screens::kind($screen) !== 'post') {
            return '';
        }

        if ($column['kind'] === 'taxonomy' && is_object_in_taxonomy(Screens::type($screen), $column['source'])) {
            return 'taxonomy';
        }

        if (in_array($column['kind'], ['native', 'builtin'], true)) {
            return match ($column['source']) {
                'title' => 'title',
                'categories' => 'category',
                'tags' => 'post_tag',
                'status' => 'status',
                default => '',
            };
        }

        return self::can_query_meta($screen) && Values::meta_key($column) !== '' ? 'meta' : '';
    }

    private static function can_query_meta(string $screen): bool
    {
        $type = get_post_type_object(Screens::type($screen));

        return $type !== null && current_user_can($type->cap->edit_others_posts)
            && current_user_can($type->cap->read_private_posts);
    }

    public function register(): void
    {
        add_action('pre_get_posts', [$this, 'apply']);
    }

    public function apply(WP_Query $query): void
    {
        if (! $query->is_main_query() || $query->get('post_type', 'post') !== Screens::type($this->screen)) {
            return;
        }

        $id = ListScreen::input(self::FIELD);
        $value = ListScreen::input(self::VALUE);
        if (isset($this->columns[$id]) && $this->columns[$id]['filter'] && $value !== '') {
            $this->filter($query, $this->columns[$id], $value);
        }

        $id = ListScreen::input('orderby');
        if (! isset($this->columns[$id]) || ! $this->columns[$id]['sort']) {
            return;
        }

        $column = $this->columns[$id];
        $sort = self::sort_type($this->screen, $column);
        if ($sort === 'meta') {
            // Correlate one sort value per post so missing and duplicate metadata do not drop or repeat rows.
            $key = Values::meta_key($column);
            $numeric = in_array(Values::field($column)['type'] ?? '', ['number', 'range'], true);
            add_filter('posts_orderby', static function (string $orderby, WP_Query $candidate) use ($query, $key, $numeric): string {
                if ($candidate !== $query) {
                    return $orderby;
                }

                global $wpdb;
                $direction = strtolower(ListScreen::input('order')) === 'asc' ? 'ASC' : 'DESC';
                $value = $wpdb->prepare(
                    'SELECT meta_value FROM %i WHERE post_id = %i.ID AND meta_key = %s ORDER BY meta_id LIMIT 1',
                    $wpdb->postmeta,
                    $wpdb->posts,
                    $key
                );

                // The subquery is prepared above. Both the cast and direction use fixed values.
                $expression = $numeric ? "CAST(($value) AS DECIMAL(32,10))" : "($value)";

                return "$expression $direction, {$wpdb->posts}.ID $direction";
            }, 10, 2);
        } elseif ($sort !== '') {
            $query->set('orderby', $sort);
        }
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function filter(WP_Query $query, array $column, string $value): void
    {
        $kind = self::filter_type($this->screen, $column);
        switch ($kind) {
            case 'meta':
                $clause = [
                    'key' => Values::meta_key($column),
                    'value' => $value,
                    'compare' => 'LIKE',
                ];
                $current = $query->get('meta_query');
                $query->set('meta_query', is_array($current) ? ['relation' => 'AND', $current, $clause] : [$clause]);
                break;
            case 'title':
                add_filter('posts_where', static function (string $where, WP_Query $candidate) use ($query, $value): string {
                    if ($candidate !== $query) {
                        return $where;
                    }

                    global $wpdb;

                    return $where.$wpdb->prepare(' AND %i.post_title LIKE %s', $wpdb->posts, '%'.$wpdb->esc_like($value).'%');
                }, 10, 2);
                break;
            case 'status':
                // Intersect with WordPress' existing restrictions instead of overriding post status.
                add_filter('posts_where', static function (string $where, WP_Query $candidate) use ($query, $value): string {
                    if ($candidate !== $query) {
                        return $where;
                    }

                    global $wpdb;

                    return $where.$wpdb->prepare(' AND %i.post_status = %s', $wpdb->posts, sanitize_key($value));
                }, 10, 2);
                break;
            case 'category':
            case 'post_tag':
            case 'taxonomy':
                $clause = [
                    'taxonomy' => $kind === 'taxonomy' ? $column['source'] : $kind,
                    'field' => 'slug',
                    'terms' => [sanitize_title($value)],
                    'include_children' => false,
                ];
                $current = $query->get('tax_query');
                $query->set('tax_query', is_array($current) ? ['relation' => 'AND', $current, $clause] : [$clause]);
                break;
        }
    }
}
