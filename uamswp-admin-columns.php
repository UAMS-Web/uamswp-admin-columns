<?php

/**
 * Plugin Name:       UAMSWP Admin Columns
 * Plugin URI:        https://github.com/UAMS-Web/uamswp-admin-columns
 * Description:       Manage WordPress admin list columns and import existing Admin Columns Pro views.
 * Version:           0.2.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Author:            UAMS Web Services
 * Author URI:        https://communications.uams.edu/web/
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       uamswp-admin-columns
 * Domain Path:       /languages
 * Update URI:        false
 *
 * UAMSWP Admin Columns
 * Copyright (C) 2026 University of Arkansas for Medical Sciences
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU General Public License as published by the Free Software
 * Foundation, either version 3 of the License, or (at your option) any later
 * version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with
 * this program. If not, see <https://www.gnu.org/licenses/>.
 */

// Enforce strict scalar types in this file, so a wrong argument type raises an error instead of being coerced
declare(strict_types=1);

// Import the main class so the hook registrations and the boot call below name it without its namespace
use UAMSWeb\AdminColumns\Plugin;

// Stop when the file is requested directly, outside WordPress, so nothing below runs without its functions
defined('ABSPATH') || exit;

/*
 * The floor guard. `Requires PHP` in the header stops an install on an older
 * PHP, but not a site that is downgraded underneath an active plugin, where the
 * alternative to this notice is a fatal error.
 */

// Check whether the running PHP is older than the 8.2 floor the plugin is written for
if (version_compare(PHP_VERSION, '8.2', '<')) {
    // Tell administrators why the plugin is inactive, in place of a fatal error
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>'
            .esc_html__('UAMSWP Admin Columns requires PHP 8.2 or newer and has not loaded.', 'uamswp-admin-columns')
            .'</p></div>';
    });

    // Stop the plugin from loading, so none of its code runs on an unsupported PHP
    return;
}

// Define the version constant. The header's Version is the only place the release number is written.
define('UAMSWP_ADMIN_COLUMNS_VERSION', get_file_data(__FILE__, ['Version' => 'Version'])['Version']);

// Define the file constant, so code outside this file can locate the plugin's main file
define('UAMSWP_ADMIN_COLUMNS_FILE', __FILE__);

// Require the autoloader, which loads the plugin's classes without depending on Composer's `vendor/` directory
require_once __DIR__.'/includes/autoload.php';

// Register the activation hook, which stores the installed version when the plugin is activated
register_activation_hook(__FILE__, [Plugin::class, 'activate']);

// Register the deactivation hook, which preserves saved views
register_deactivation_hook(__FILE__, [Plugin::class, 'deactivate']);

// Boot the plugin, which registers every hook it uses with WordPress
Plugin::boot();
