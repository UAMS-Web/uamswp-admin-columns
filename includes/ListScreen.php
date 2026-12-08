<?php

declare(strict_types=1);

namespace UAMSWeb\AdminColumns;

use WP_Screen;

defined('ABSPATH') || exit;

final readonly class ListScreen
{
    public const VIEW = 'uams_columns_view';

    /** @param array<string, array<string, mixed>> $views */
    private function __construct(
        private string $screen,
        private string $id,
        private array $views
    ) {}

    public static function register(WP_Screen $screen): void
    {
        $key = Screens::key($screen);
        if ($key === '' || ! Screens::can_view($key) || self::legacy_active()) {
            return;
        }

        $views = Views::for_screen($key);
        if ($views === []) {
            return;
        }

        if ($key === 'wp-media') {
            // The Media Library's grid does not use the WordPress table API.
            $mode = self::input('mode') ?: get_user_option('media_library_mode');
            if ($mode !== 'list') {
                return;
            }
        }

        $requested = self::input(self::VIEW);
        // Keep the standard WordPress view available and use it until one is selected.
        $id = isset($views[$requested]) ? $requested : '';
        $list = new self($key, $id, $views);
        add_action('admin_notices', [$list, 'toolbar']);
        add_action('admin_enqueue_scripts', [$list, 'assets']);

        if ($id === '') {
            return;
        }

        // These are the final header filters used by get_column_headers().
        add_filter('manage_'.$screen->id.'_columns', [$list, 'headers'], 100);
        add_filter('manage_'.$screen->id.'_sortable_columns', [$list, 'sortable'], 100);

        switch ($key) {
            case 'wp-media':
                add_action('manage_media_custom_column', [$list, 'echo_cell'], 10, 2);
                break;
            case 'wp-users':
                add_filter('manage_users_custom_column', [$list, 'cell'], 10, 3);
                break;
            default:
                if (Screens::kind($key) === 'term') {
                    add_filter('manage_'.Screens::type($key).'_custom_column', [$list, 'cell'], 10, 3);
                } else {
                    add_action('manage_'.Screens::type($key).'_posts_custom_column', [$list, 'echo_cell'], 10, 2);
                }
                break;
        }

        if (Screens::kind($key) === 'post') {
            $query = new PostQuery($key, $list->columns());
            $query->register();
        }
    }

    public static function legacy_active(): bool
    {
        return defined('ACP_FILE') || defined('AC_FILE') || class_exists('AC\\ListScreen', false);
    }

    public static function input(string $key): string
    {
        // These are read-only list display controls.
        return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    /** @return array<string, array<string, mixed>> */
    private function columns(): array
    {
        return self::column_map($this->id, $this->views[$this->id]['columns']);
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @return array<string, array<string, mixed>>
     */
    public static function column_map(string $viewId, array $columns): array
    {
        $prefix = 'uamscol-'.substr(hash('sha256', $viewId), 0, 10).'-';
        $result = [];
        foreach ($columns as $column) {
            $id = $column['id'] ?? substr(hash('sha256', serialize($column)), 0, 32);
            $base = $prefix.$id;
            $key = $base;
            for ($i = 2; isset($result[$key]); $i++) {
                $key = $base.'-'.$i;
            }
            $result[$key] = $column;
        }

        return $result;
    }

    /** @param array<string, mixed> $view */
    public static function revision(array $view): string
    {
        return hash('sha256', serialize($view));
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    public function headers(array $headers): array
    {
        $result = array_intersect_key($headers, ['cb' => true]);
        $primary = match ($this->screen) {
            'wp-media' => 'title',
            'wp-users' => 'username',
            default => Screens::kind($this->screen) === 'term' ? 'name' : 'title',
        };

        foreach ($this->columns() as $id => $column) {
            if ($column['kind'] === 'native' && isset($headers[$column['source']])) {
                $key = $column['source'];
                if ($key !== 'cb') {
                    $result[$key] = $column['label'] !== '' ? esc_html($column['label']) : $headers[$key];
                }
            } elseif ($column['kind'] !== 'native' || $column['label'] !== '') {
                $result[$id] = esc_html(Values::label($column));
            }
        }

        // Keep the native row actions and identifier even when a saved view omits them.
        if (! isset($result[$primary]) && isset($headers[$primary])) {
            $result = array_slice($result, 0, isset($result['cb']) ? 1 : 0, true)
                + [$primary => $headers[$primary]] + $result;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $sortable
     * @return array<string, mixed>
     */
    public function sortable(array $sortable): array
    {
        foreach ($this->columns() as $id => $column) {
            if ($column['kind'] === 'native' && isset($sortable[$column['source']])) {
                if (! $column['sort']) {
                    unset($sortable[$column['source']]);
                }
            } elseif ($column['sort'] && PostQuery::sort_type($this->screen, $column) !== '') {
                $sortable[$id] = [$id, false];
            }
        }

        return $sortable;
    }

    public function echo_cell(string $column, int $id): void
    {
        echo wp_kses($this->cell('', $column, $id), self::cell_tags());
    }

    public function cell(string $output, string $columnId, int $id): string
    {
        $column = $this->columns()[$columnId] ?? null;
        if ($column === null) {
            return $output;
        }

        $value = Values::read($this->screen, $id, $column);
        $image = Values::image($this->screen, $id, $column);
        $display = $image !== '' ? $image : ($value !== '' ? esc_html($value) : '&ndash;');
        $html = '<span class="uams-columns-value">'.$display.'</span>';

        if ($column['edit'] && Values::editor($this->screen, $id, $column) !== null) {
            $html .= '<button class="button-link uams-columns-edit" type="button" data-uams-edit="'.esc_attr((string) $id).'" data-column="'.esc_attr($columnId).'">'
                .esc_html__('Edit', 'uamswp-admin-columns').'</button>';
        }

        return $html;
    }

    /** @return array<string, array<string, bool>> */
    public static function cell_tags(): array
    {
        return [
            'span' => ['class' => true],
            'img' => ['src' => true, 'srcset' => true, 'sizes' => true, 'width' => true, 'height' => true, 'alt' => true, 'loading' => true, 'decoding' => true, 'class' => true],
            'button' => ['class' => true, 'type' => true, 'data-uams-edit' => true, 'data-column' => true],
        ];
    }

    public function assets(): void
    {
        Plugin::assets();
        if ($this->id === '') {
            return;
        }

        $css = '';
        foreach ($this->columns() as $id => $column) {
            if ($column['width'] > 0) {
                $key = $column['kind'] === 'native' ? sanitize_html_class($column['source']) : $id;
                $css .= '.wp-list-table .column-'.$key.' { width: '.(int) $column['width'].$column['unit'].'; }';
            }
        }

        if ($css !== '') {
            wp_add_inline_style('uamswp-admin-columns', $css);
        }
    }

    private function list_url(string $id): string
    {
        $args = [];
        foreach (['post_status', 'role', 'author', 'm', 'cat', 's', 'attachment-filter', 'post_mime_type'] as $key) {
            $value = self::input($key);
            if ($value !== '') {
                $args[$key] = $value;
            }
        }

        if ($id !== '') {
            $args[self::VIEW] = $id;
        }

        return add_query_arg($args, Screens::url($this->screen));
    }

    public function toolbar(): void
    {
        $active = $this->id !== '';
        $columns = $active ? $this->columns() : [];
        $revision = $active ? self::revision($this->views[$this->id]) : '';
        $filters = array_filter($columns, fn (array $column): bool => $column['filter'] && PostQuery::filter_type($this->screen, $column) !== '');
        $bulk = array_filter($columns, static fn (array $column): bool => $column['bulk']);
        $export = array_filter($columns, static fn (array $column): bool => $column['export']);
        ?>
        <div class="notice uams-columns-tools" id="uams-columns-tools"
             data-view="<?php echo esc_attr($this->id); ?>"
             data-revision="<?php echo esc_attr($revision); ?>"
             data-screen="<?php echo esc_attr($this->screen); ?>"
             data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
             data-action="<?php echo esc_attr(ListActions::EDIT); ?>"
             data-nonce="<?php echo esc_attr(wp_create_nonce(ListActions::EDIT)); ?>"
             data-scroll="<?php echo $active && $this->views[$this->id]['scroll'] ? '1' : '0'; ?>">
            <nav aria-label="<?php esc_attr_e('Column views', 'uamswp-admin-columns'); ?>">
                <a class="button" href="<?php echo esc_url($this->list_url('')); ?>" <?php echo ! $active ? 'aria-current="page"' : ''; ?>>
                    <?php esc_html_e('WordPress view', 'uamswp-admin-columns'); ?>
                </a>
                <?php foreach ($this->views as $id => $view) { ?>
                    <a class="button" href="<?php echo esc_url($this->list_url($id)); ?>" <?php echo $this->id === $id ? 'aria-current="page"' : ''; ?>>
                        <?php echo esc_html($view['title']); ?>
                    </a>
                <?php } ?>
                <?php if (current_user_can(Settings::CAPABILITY)) { ?>
                    <a href="<?php echo esc_url(Settings::url($active ? ['view' => $this->id] : [])); ?>"><?php esc_html_e('Manage views', 'uamswp-admin-columns'); ?></a>
                <?php } ?>
            </nav>
            <?php if ($active) { ?>
                <?php if ($filters !== []) {
                    $this->filters($filters);
                } ?>
                <div class="uams-columns-actions">
                    <?php if ($bulk !== []) { ?>
                        <label for="uams-columns-bulk"><?php esc_html_e('Edit selected rows', 'uamswp-admin-columns'); ?></label>
                        <select id="uams-columns-bulk">
                            <?php foreach ($bulk as $id => $column) { ?>
                                <option value="<?php echo esc_attr($id); ?>"><?php echo esc_html(Values::label($column)); ?></option>
                            <?php } ?>
                        </select>
                        <button type="button" class="button" data-uams-bulk><?php esc_html_e('Edit selected', 'uamswp-admin-columns'); ?></button>
                    <?php } ?>
                    <?php if ($export !== []) { ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-uams-export>
                            <?php wp_nonce_field(ListActions::EXPORT); ?>
                            <input type="hidden" name="action" value="<?php echo esc_attr(ListActions::EXPORT); ?>">
                            <input type="hidden" name="screen" value="<?php echo esc_attr($this->screen); ?>">
                            <input type="hidden" name="view" value="<?php echo esc_attr($this->id); ?>">
                            <input type="hidden" name="revision" value="<?php echo esc_attr($revision); ?>">
                            <input type="hidden" name="ids" value="">
                            <button type="submit" class="button"><?php esc_html_e('Export selected to CSV', 'uamswp-admin-columns'); ?></button>
                        </form>
                    <?php } ?>
                    <output class="uams-columns-message" aria-live="polite"
                            data-empty="<?php esc_attr_e('Select rows in the table first.', 'uamswp-admin-columns'); ?>"
                            data-save="<?php esc_attr_e('Save', 'uamswp-admin-columns'); ?>"
                            data-cancel="<?php esc_attr_e('Cancel', 'uamswp-admin-columns'); ?>"
                            data-error="<?php esc_attr_e('The request could not be completed.', 'uamswp-admin-columns'); ?>"></output>
                </div>
                <dialog class="uams-columns-dialog" aria-labelledby="uams-columns-edit-title">
                    <h2 id="uams-columns-edit-title"><?php esc_html_e('Edit column value', 'uamswp-admin-columns'); ?></h2>
                    <form data-uams-editor></form>
                </dialog>
            <?php } ?>
        </div>
        <?php
    }

    /**
     * @param  array<string, array<string, mixed>>  $filters
     */
    private function filters(array $filters): void
    {
        $selected = self::input(PostQuery::FIELD);
        $url = $this->list_url($this->id);
        $query = [];
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
        ?>
        <form method="get" action="<?php echo esc_url(explode('?', $url, 2)[0]); ?>" class="uams-columns-filter">
            <?php foreach ($query as $key => $value) {
                if (! is_string($value)) {
                    continue;
                } ?>
                <input type="hidden" name="<?php echo esc_attr((string) $key); ?>" value="<?php echo esc_attr($value); ?>">
            <?php } ?>
            <label for="uams-columns-filter-field"><?php esc_html_e('Filter by column', 'uamswp-admin-columns'); ?></label>
            <select id="uams-columns-filter-field" name="<?php echo esc_attr(PostQuery::FIELD); ?>">
                <?php foreach ($filters as $id => $column) { ?>
                    <option value="<?php echo esc_attr($id); ?>" <?php selected($selected, $id); ?>><?php echo esc_html(Values::label($column)); ?></option>
                <?php } ?>
            </select>
            <label for="uams-columns-filter-value" class="screen-reader-text"><?php esc_html_e('Filter value', 'uamswp-admin-columns'); ?></label>
            <input id="uams-columns-filter-value" name="<?php echo esc_attr(PostQuery::VALUE); ?>" type="text" maxlength="200" value="<?php echo esc_attr(self::input(PostQuery::VALUE)); ?>">
            <button class="button"><?php esc_html_e('Filter', 'uamswp-admin-columns'); ?></button>
            <?php if (self::input(PostQuery::VALUE) !== '') { ?>
                <a href="<?php echo esc_url($url); ?>"><?php esc_html_e('Clear column filter', 'uamswp-admin-columns'); ?></a>
            <?php } ?>
        </form>
        <?php
    }
}
