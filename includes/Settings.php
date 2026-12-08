<?php

declare(strict_types=1);

namespace UAMSWeb\AdminColumns;

defined('ABSPATH') || exit;

final class Settings
{
    public const ACTION = 'uamswp_admin_columns_save';

    public const PAGE = 'uamswp-admin-columns';

    public const CAPABILITY = 'manage_options';

    public static function register_page(): void
    {
        $hook = add_options_page(
            __('UAMSWP Admin Columns', 'uamswp-admin-columns'),
            __('Admin Columns', 'uamswp-admin-columns'),
            self::CAPABILITY,
            self::PAGE,
            [self::class, 'render']
        );

        if ($hook !== false) {
            add_action('load-'.$hook, [self::class, 'assets']);
        }
    }

    public static function assets(): void
    {
        Plugin::assets();
    }

    /**
     * @param  array<string, int|string>  $args
     */
    public static function url(array $args = []): string
    {
        return add_query_arg(['page' => self::PAGE] + $args, admin_url('options-general.php'));
    }

    public static function render(): void
    {
        if (! current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to view this page.', 'uamswp-admin-columns'), '', ['response' => 403]);
        }

        $views = Views::all();
        $screens = Screens::choices();
        // This GET parameter only picks which saved view the settings screen displays.
        $id = sanitize_key(ListScreen::input('view'));
        $view = $views[$id] ?? Views::clean([]);
        $form = admin_url('admin-post.php');
        ?>
        <div class="wrap uams-columns-settings">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <?php self::notice(); ?>
            <p><?php esc_html_e('Set up views for WordPress list screens. Use a view to choose which columns to show, in what order, and who can use it.', 'uamswp-admin-columns'); ?></p>

            <h2><?php esc_html_e('Saved views', 'uamswp-admin-columns'); ?></h2>
            <?php if ($views === []) { ?>
                <p><?php esc_html_e('No views are saved on this site.', 'uamswp-admin-columns'); ?></p>
            <?php } else { ?>
                <details <?php echo $id === '' ? 'open' : ''; ?>>
                    <summary><?php echo esc_html(sprintf(
                        /* translators: %d: number of saved views. */
                        __('Show saved views (%d)', 'uamswp-admin-columns'),
                        count($views)
                    )); ?></summary>
                    <ul class="uams-columns-view-list">
                    <?php foreach ($views as $viewId => $saved) { ?>
                        <li><a href="<?php echo esc_url(self::url(['view' => $viewId])); ?>">
                            <?php echo esc_html($saved['title']); ?></a>
                            <span><?php echo esc_html($screens[$saved['screen']] ?? $saved['screen']); ?></span>
                        </li>
                    <?php } ?>
                    </ul>
                </details>
            <?php } ?>

            <h2><?php echo esc_html($id !== '' && isset($views[$id]) ? __('Edit view', 'uamswp-admin-columns') : __('New view', 'uamswp-admin-columns')); ?></h2>
            <form method="post" action="<?php echo esc_url($form); ?>">
                <?php self::action_field(); ?>
                <input type="hidden" name="view" value="<?php echo esc_attr($id); ?>">
                <p>
                    <label for="uams-columns-title"><?php esc_html_e('View name', 'uamswp-admin-columns'); ?></label><br>
                    <input class="regular-text" id="uams-columns-title" name="title" required value="<?php echo esc_attr($view['title']); ?>">
                </p>
                <p>
                    <label for="uams-columns-screen"><?php esc_html_e('List screen', 'uamswp-admin-columns'); ?></label><br>
                    <select id="uams-columns-screen" name="screen" required>
                        <option value=""><?php esc_html_e('Choose a screen', 'uamswp-admin-columns'); ?></option>
                        <?php foreach ($screens as $key => $label) { ?>
                            <option value="<?php echo esc_attr($key); ?>" <?php selected($view['screen'], $key); ?>><?php echo esc_html($label); ?></option>
                        <?php } ?>
                    </select>
                </p>
                <p>
                    <label for="uams-columns-roles"><?php esc_html_e('Allowed roles', 'uamswp-admin-columns'); ?></label><br>
                    <select id="uams-columns-roles" name="roles[]" multiple>
                        <?php foreach (wp_roles()->get_names() as $role => $label) { ?>
                            <option value="<?php echo esc_attr($role); ?>" <?php selected(in_array($role, $view['roles'], true)); ?>><?php echo esc_html(translate_user_role($label)); ?></option>
                        <?php } ?>
                    </select>
                </p>
                <p>
                    <label for="uams-columns-users"><?php esc_html_e('Allowed user IDs, separated by commas', 'uamswp-admin-columns'); ?></label><br>
                    <input class="regular-text" id="uams-columns-users" name="users" value="<?php echo esc_attr(implode(', ', $view['users'])); ?>">
                </p>
                <p class="description"><?php esc_html_e('Leave both access fields empty to share the view with everyone who can open the list.', 'uamswp-admin-columns'); ?></p>
                <p><label><input name="scroll" type="checkbox" value="1" <?php checked($view['scroll']); ?>> <?php esc_html_e('Allow wide tables to scroll', 'uamswp-admin-columns'); ?></label></p>

                <h3><?php esc_html_e('Columns', 'uamswp-admin-columns'); ?></h3>
                <p><?php esc_html_e('Use a WordPress column key, an ACF field key, a custom field name, or a taxonomy name. For a built-in value, use one of the keys below.', 'uamswp-admin-columns'); ?></p>
                <details>
                    <summary><?php esc_html_e('Built-in value keys', 'uamswp-admin-columns'); ?></summary>
                    <ul class="uams-columns-view-list">
                        <?php foreach (Values::builtins() as $key => $label) { ?>
                            <li><code><?php echo esc_html($key); ?></code> <?php echo esc_html($label); ?></li>
                        <?php } ?>
                    </ul>
                </details>
                <p class="description"><?php esc_html_e('Sort, filter, and edit are offered where the field and list screen support them.', 'uamswp-admin-columns'); ?></p>
                <div data-uams-column-rows>
                    <?php foreach ($view['columns'] as $index => $column) {
                        self::column_row((string) $index, $column);
                    } ?>
                </div>
                <template id="uams-columns-new-row"><?php self::column_row('__index__'); ?></template>
                <p><button type="button" class="button" data-uams-add><?php esc_html_e('Add column', 'uamswp-admin-columns'); ?></button></p>
                <p>
                    <button type="submit" name="intent" value="save" class="button button-primary"><?php esc_html_e('Save view', 'uamswp-admin-columns'); ?></button>
                    <?php if ($id !== '' && isset($views[$id])) { ?>
                        <a class="button" href="<?php echo esc_url(self::url()); ?>"><?php esc_html_e('New view', 'uamswp-admin-columns'); ?></a>
                        <button type="submit" name="intent" value="delete" formnovalidate class="button" data-uams-delete data-confirm="<?php esc_attr_e('Delete this saved view?', 'uamswp-admin-columns'); ?>"><?php esc_html_e('Delete view', 'uamswp-admin-columns'); ?></button>
                    <?php } ?>
                </p>
            </form>

            <h2><?php esc_html_e('Import from Admin Columns Pro', 'uamswp-admin-columns'); ?></h2>
            <p><?php esc_html_e('Copy saved views from this site. Importing again skips views already copied. Review the imported fields before testing with other users.', 'uamswp-admin-columns'); ?></p>
            <form method="post" action="<?php echo esc_url($form); ?>">
                <?php self::action_field(); ?>
                <button type="submit" name="intent" value="import" class="button"><?php esc_html_e('Import saved views', 'uamswp-admin-columns'); ?></button>
            </form>
        </div>
        <?php
    }

    private static function action_field(): void
    {
        ?>
        <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
        <?php wp_nonce_field(self::ACTION);
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private static function column_row(string $index, array $column = []): void
    {
        $prefix = 'columns['.$index.']';
        $kinds = [
            'native' => __('WordPress column', 'uamswp-admin-columns'),
            'builtin' => __('Built-in value', 'uamswp-admin-columns'),
            'acf' => __('ACF field', 'uamswp-admin-columns'),
            'meta' => __('Custom field', 'uamswp-admin-columns'),
            'taxonomy' => __('Taxonomy', 'uamswp-admin-columns'),
        ];
        $flags = [
            'sort' => __('Sort', 'uamswp-admin-columns'),
            'filter' => __('Filter', 'uamswp-admin-columns'),
            'edit' => __('Edit in list', 'uamswp-admin-columns'),
            'bulk' => __('Bulk edit', 'uamswp-admin-columns'),
            'export' => __('CSV', 'uamswp-admin-columns'),
        ];
        ?>
        <fieldset class="uams-columns-row" data-uams-row>
            <input type="hidden" name="<?php echo esc_attr($prefix.'[id]'); ?>" value="<?php echo esc_attr($column['id'] ?? ''); ?>">
            <legend class="screen-reader-text"><?php esc_html_e('Column settings', 'uamswp-admin-columns'); ?></legend>
            <label><?php esc_html_e('Type', 'uamswp-admin-columns'); ?>
                <select name="<?php echo esc_attr($prefix.'[kind]'); ?>">
                    <?php foreach ($kinds as $kind => $label) { ?>
                        <option value="<?php echo esc_attr($kind); ?>" <?php selected($column['kind'] ?? '', $kind); ?>><?php echo esc_html($label); ?></option>
                    <?php } ?>
                </select>
            </label>
            <label><?php esc_html_e('Key', 'uamswp-admin-columns'); ?>
                <input name="<?php echo esc_attr($prefix.'[source]'); ?>" value="<?php echo esc_attr($column['source'] ?? ''); ?>" required>
            </label>
            <label><?php esc_html_e('Heading', 'uamswp-admin-columns'); ?>
                <input name="<?php echo esc_attr($prefix.'[label]'); ?>" value="<?php echo esc_attr($column['label'] ?? ''); ?>">
            </label>
            <label><?php esc_html_e('Width', 'uamswp-admin-columns'); ?>
                <input type="number" min="0" max="1000" name="<?php echo esc_attr($prefix.'[width]'); ?>" value="<?php echo esc_attr($column['width'] ?? ''); ?>">
            </label>
            <label><?php esc_html_e('Unit', 'uamswp-admin-columns'); ?>
                <select name="<?php echo esc_attr($prefix.'[unit]'); ?>">
                    <option value="px" <?php selected($column['unit'] ?? 'px', 'px'); ?>>px</option>
                    <option value="%" <?php selected($column['unit'] ?? '', '%'); ?>>%</option>
                </select>
            </label>
            <div class="uams-columns-flags">
                <?php foreach ($flags as $flag => $label) { ?>
                    <label><input type="checkbox" name="<?php echo esc_attr($prefix.'['.$flag.']'); ?>" value="1" <?php checked($column[$flag] ?? false); ?>><?php echo esc_html($label); ?></label>
                <?php } ?>
            </div>
            <div class="uams-columns-row-actions">
                <button type="button" class="button button-small" data-uams-move="up"><?php esc_html_e('Move up', 'uamswp-admin-columns'); ?></button>
                <button type="button" class="button button-small" data-uams-move="down"><?php esc_html_e('Move down', 'uamswp-admin-columns'); ?></button>
                <button type="button" class="button button-small" data-uams-remove><?php esc_html_e('Remove', 'uamswp-admin-columns'); ?></button>
            </div>
        </fieldset>
        <?php
    }

    private static function notice(): void
    {
        $status = sanitize_key(ListScreen::input('uams_notice'));
        $message = match ($status) {
            'saved' => __('View saved.', 'uamswp-admin-columns'),
            'deleted' => __('View deleted.', 'uamswp-admin-columns'),
            'invalid' => __('Enter a view name, choose a list screen, and add at least one column.', 'uamswp-admin-columns'),
            'empty' => __('No Admin Columns Pro views were found for this site.', 'uamswp-admin-columns'),
            'error' => __('The changes could not be saved. Try again.', 'uamswp-admin-columns'),
            'imported' => sprintf(
                /* translators: 1: number imported, 2: number skipped, 3: number of columns skipped. */
                __('Imported %1$d views. Skipped %2$d views and %3$d columns.', 'uamswp-admin-columns'),
                absint($_GET['imported'] ?? 0), // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
                absint($_GET['skipped'] ?? 0), // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
                absint($_GET['unsupported'] ?? 0) // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
            ),
            default => '',
        };

        if ($message !== '') {
            $type = in_array($status, ['error', 'invalid'], true) ? 'notice-error' : 'notice-info';
            echo '<div class="notice '.esc_attr($type).'"><p>'.esc_html($message).'</p></div>';
        }
    }

    public static function handle_save(): void
    {
        if (! current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to change views.', 'uamswp-admin-columns'), '', ['response' => 403]);
        }

        check_admin_referer(self::ACTION);

        // The nonce is verified above; Views::clean validates the submitted view structure.
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $input = wp_unslash($_POST);
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $intent = Views::text($input['intent'] ?? '');
        $id = sanitize_key(Views::text($input['view'] ?? ''));
        $views = Views::all();
        $args = [];

        if ($intent === 'import') {
            $rows = Legacy::rows();
            if ($rows === null || $rows === []) {
                $args['uams_notice'] = $rows === null ? 'error' : 'empty';
            } else {
                $result = Legacy::import($rows);
                $args = $result + ['uams_notice' => $result['saved'] ? 'imported' : 'error'];
                unset($args['saved']);
            }
        } elseif ($intent === 'delete' && isset($views[$id])) {
            unset($views[$id]);
            $args['uams_notice'] = Views::save($views) ? 'deleted' : 'error';
        } elseif ($intent === 'save') {
            $view = Views::clean($input);
            if ($view['title'] === '' || $view['columns'] === [] || ! isset(Screens::choices()[$view['screen']])) {
                $args = ['uams_notice' => 'invalid', 'view' => $id];
            } elseif ($id !== '' && ! isset($views[$id])) {
                $args = ['uams_notice' => 'error'];
            } else {
                $id = $id !== '' ? $id : wp_generate_uuid4();
                $views[$id] = $view;
                $args = ['uams_notice' => Views::save($views) ? 'saved' : 'error', 'view' => $id];
            }
        }

        wp_safe_redirect(self::url($args));
        exit;
    }
}
