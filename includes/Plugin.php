<?php

/**
 * Wires the plugin into WordPress.
 */

declare(strict_types=1);

namespace UAMSWeb\AdminColumns;

defined('ABSPATH') || exit;

final class Plugin
{
    /**
     * Register every hook the plugin uses.
     */
    public static function boot(): void
    {
        add_action('init', [self::class, 'load_textdomain']);
        add_action('admin_menu', [Settings::class, 'register_page']);
        add_action('current_screen', [ListScreen::class, 'register']);
        add_action('wp_ajax_'.ListActions::EDIT, [ListActions::class, 'edit']);
        add_action('admin_post_'.ListActions::EXPORT, [ListActions::class, 'export']);
        add_action('admin_post_'.Settings::ACTION, [Settings::class, 'handle_save']);
    }

    public static function assets(): void
    {
        $base = plugin_dir_url(UAMSWP_ADMIN_COLUMNS_FILE);
        wp_enqueue_style('uamswp-admin-columns', $base.'assets/admin.css', [], UAMSWP_ADMIN_COLUMNS_VERSION);
        wp_enqueue_script('uamswp-admin-columns', $base.'assets/admin.js', [], UAMSWP_ADMIN_COLUMNS_VERSION, true);
    }

    /**
     * Load the plugin's translations.
     *
     * WordPress loads them on demand for plugins on WordPress.org; a plugin
     * that is not hosted there loads them itself.
     */
    public static function load_textdomain(): void
    {
        load_plugin_textdomain(
            'uamswp-admin-columns',
            false,
            dirname(plugin_basename(UAMSWP_ADMIN_COLUMNS_FILE)).'/languages'
        );
    }

    /**
     * Run on activation. Never deletes data.
     *
     * The first activation records the version so a later release can tell
     * which migrations to run. Network activation runs this once for the
     * network; per-site setup belongs in a `wp_initialize_site` callback.
     */
    public static function activate(): void
    {
        add_option('uamswp_admin_columns_version', UAMSWP_ADMIN_COLUMNS_VERSION, '', false);
    }

    /**
     * Run on deactivation. Never deletes data: removal belongs to uninstall.php alone.
     */
    public static function deactivate(): void
    {
        // Saved views remain available after reactivation.
    }
}
