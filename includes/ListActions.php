<?php

declare(strict_types=1);

namespace UAMSWeb\AdminColumns;

defined('ABSPATH') || exit;

final class ListActions
{
    public const EDIT = 'uamswp_admin_columns_edit';

    public const EXPORT = 'uamswp_admin_columns_export';

    private const ROW_LIMIT = 500;

    public static function edit(): void
    {
        check_ajax_referer(self::EDIT, 'nonce');

        // The verified request can reference only a saved view available to the current user.
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $input = wp_unslash($_POST);
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $screen = sanitize_key(Views::text($input['screen'] ?? ''));
        $view = sanitize_key(Views::text($input['view'] ?? ''));
        $field = sanitize_key(Views::text($input['column'] ?? ''));
        $ids = self::ids(Views::text($input['ids'] ?? ''));
        $columns = self::columns($screen, $view);
        $column = $columns[$field] ?? null;
        $bulk = ($input['bulk'] ?? '') === '1';

        if ($column === null || $ids === [] || ($bulk ? ! $column['bulk'] : (! $column['edit'] || count($ids) !== 1))) {
            wp_send_json_error(['message' => __('This column cannot be edited.', 'uamswp-admin-columns')], 403);
        }

        if (($input['phase'] ?? '') === 'load') {
            $first = null;
            foreach ($ids as $id) {
                $editor = Values::editor($screen, $id, $column);
                if ($editor === null) {
                    wp_send_json_error(['message' => __('One or more selected rows cannot be edited.', 'uamswp-admin-columns')], 403);
                }

                $first ??= $editor;
            }

            if ($bulk) {
                $first['value'] = '';
            }

            wp_send_json_success(['editor' => $first, 'label' => Values::label($column)]);
        }

        $value = $input['value'] ?? null;
        if (($input['phase'] ?? '') !== 'save' || ! is_string($value) || strlen($value) > 100000) {
            wp_send_json_error(['message' => __('Enter a valid value.', 'uamswp-admin-columns')], 400);
        }

        foreach ($ids as $id) {
            if (Values::editor($screen, $id, $column) === null) {
                wp_send_json_error(['message' => __('One or more selected rows cannot be edited.', 'uamswp-admin-columns')], 403);
            }
        }

        $saved = [];
        foreach ($ids as $id) {
            if (Values::write($screen, $id, $column, $value)) {
                $saved[] = $id;
            }
        }

        $message = sprintf(
            /* translators: 1: number of rows saved, 2: number of rows selected. */
            __('Saved %1$d of %2$d rows.', 'uamswp-admin-columns'),
            count($saved),
            count($ids)
        );
        wp_send_json_success(['saved' => $saved, 'total' => count($ids), 'message' => $message]);
    }

    public static function export(): void
    {
        check_admin_referer(self::EXPORT);
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $input = wp_unslash($_POST);
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $screen = sanitize_key(Views::text($input['screen'] ?? ''));
        $view = sanitize_key(Views::text($input['view'] ?? ''));
        $ids = self::ids(Views::text($input['ids'] ?? ''));
        $columns = array_filter(self::columns($screen, $view), static fn (array $column): bool => $column['export']);
        if ($columns === [] || $ids === []) {
            wp_die(esc_html__('Choose a view with export columns and select rows to export.', 'uamswp-admin-columns'), '', ['response' => 400]);
        }

        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="admin-columns.csv"');
        $output = fopen('php://output', 'w');
        if ($output === false) {
            exit;
        }

        fputcsv($output, array_map(static fn (array $column): string => self::csv_value(Values::label($column)), $columns), ',', '"', '');
        foreach ($ids as $id) {
            if (Values::object($screen, $id) === null) {
                continue;
            }

            $values = array_map(static fn (array $column): string => self::csv_value(Values::read($screen, $id, $column)), $columns);
            fputcsv($output, $values, ',', '"', '');
        }

        fclose($output);
        exit;
    }

    public static function csv_value(string $value): string
    {
        // Spreadsheet apps can interpret formula-like text in a CSV as executable formulas.
        return preg_match('/^(?:[\t\r\n]|[\p{Zs}\s]*[=+\-@＝＋－＠])/u', $value) === 1 ? "'".$value : $value;
    }

    /** @return list<int> */
    public static function ids(string $input): array
    {
        if (strlen($input) > self::ROW_LIMIT * 20) {
            return [];
        }

        $ids = explode(',', $input);
        if (count($ids) > self::ROW_LIMIT) {
            return [];
        }

        $result = [];
        foreach ($ids as $id) {
            if (! ctype_digit($id) || (int) $id < 1) {
                return [];
            }

            $result[] = (int) $id;
        }

        return array_values(array_unique($result));
    }

    /** @return array<string, array<string, mixed>> */
    private static function columns(string $screen, string $view): array
    {
        if ($screen === '' || ! isset(Screens::choices()[$screen]) || ! Screens::can_view($screen) || ListScreen::legacy_active()) {
            return [];
        }

        $layout = Views::for_screen($screen)[$view] ?? null;

        return $layout !== null ? ListScreen::column_map($view, $layout['columns']) : [];
    }
}
