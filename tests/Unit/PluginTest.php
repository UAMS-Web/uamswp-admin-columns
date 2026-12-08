<?php

/**
 * UAMSWeb\AdminColumns\Plugin, with WordPress mocked.
 *
 * @see includes/Plugin.php
 */

declare(strict_types=1);

use Brain\Monkey\Functions;
use UAMSWeb\AdminColumns\ListActions;
use UAMSWeb\AdminColumns\ListScreen;
use UAMSWeb\AdminColumns\Plugin;
use UAMSWeb\AdminColumns\Settings;

use function Brain\Monkey\Actions\expectAdded;

beforeEach(function (): void {
    if (! defined('UAMSWP_ADMIN_COLUMNS_FILE')) {
        define('UAMSWP_ADMIN_COLUMNS_FILE', '/plugins/uamswp-admin-columns/uamswp-admin-columns.php');
        define('UAMSWP_ADMIN_COLUMNS_VERSION', '0.1.0');
    }
});

it('registers its hooks on boot', function (): void {
    expectAdded('init')->once()->with([Plugin::class, 'load_textdomain']);
    expectAdded('admin_menu')->once()->with([Settings::class, 'register_page']);
    expectAdded('current_screen')->once()->with([ListScreen::class, 'register']);
    expectAdded('wp_ajax_'.ListActions::EDIT)->once()->with([ListActions::class, 'edit']);
    expectAdded('admin_post_'.ListActions::EXPORT)->once()->with([ListActions::class, 'export']);
    expectAdded('admin_post_'.Settings::ACTION)->once()->with([Settings::class, 'handle_save']);

    Plugin::boot();
});

it('loads the translations from the languages folder', function (): void {
    Functions\when('plugin_basename')->justReturn('uamswp-admin-columns/uamswp-admin-columns.php');
    Functions\expect('load_plugin_textdomain')
        ->once()
        ->with('uamswp-admin-columns', false, 'uamswp-admin-columns/languages');

    Plugin::load_textdomain();
});

it('records the version on activation and deletes nothing', function (): void {
    Functions\expect('add_option')->once()->with('uamswp_admin_columns_version', '0.1.0', '', false);
    Functions\expect('delete_option')->never();

    Plugin::activate();
});

it('deletes nothing on deactivation', function (): void {
    Functions\expect('delete_option')->never();

    Plugin::deactivate();
});

it('loads the correct stylesheet and footer script with cache versions', function (): void {
    Functions\when('plugin_dir_url')->justReturn('https://example.org/plugins/uamswp-admin-columns/');
    Functions\expect('wp_enqueue_style')->once()->with('uamswp-admin-columns', 'https://example.org/plugins/uamswp-admin-columns/assets/admin.css', [], '0.1.0');
    Functions\expect('wp_enqueue_script')->once()->with('uamswp-admin-columns', 'https://example.org/plugins/uamswp-admin-columns/assets/admin.js', [], '0.1.0', true);

    Plugin::assets();
});
