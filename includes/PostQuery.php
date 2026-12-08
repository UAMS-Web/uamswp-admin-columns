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

        return '';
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

        return '';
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
        if (isset($this->columns[$id]) && $this->columns[$id]['filter'] && $value !== '' && strlen($value) <= 200) {
            $this->filter($query, $this->columns[$id], $value);
        }

        $id = ListScreen::input('orderby');
        if (! isset($this->columns[$id]) || ! $this->columns[$id]['sort']) {
            return;
        }

        $column = $this->columns[$id];
        $sort = self::sort_type($this->screen, $column);
        if ($sort !== '') {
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
