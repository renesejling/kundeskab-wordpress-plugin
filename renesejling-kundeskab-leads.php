<?php
/**
 * Plugin Name: Kundeskab Leads
 * Description: Sender formularindsendelser (Gravity Forms, Contact Form 7, WPForms, Fluent Forms, Elementor Forms, Ninja Forms) til Kundeskab som leads.
 * Version: 1.3.0
 * Author: René Sejling
 * Text Domain: renesejling-kundeskab-leads
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Update URI: https://github.com/renesejling/kundeskab-wordpress-plugin
 */

if (!defined('ABSPATH')) {
    exit; // Ingen direkte adgang
}

define('RSK_LEADS_VERSION', '1.3.0');
define('RSK_LEADS_PATH', plugin_dir_path(__FILE__));
define('RSK_LEADS_FILE', __FILE__);

require_once RSK_LEADS_PATH . 'includes/class-renesejling-kundeskab-forms.php';
require_once RSK_LEADS_PATH . 'includes/class-renesejling-kundeskab-client.php';
require_once RSK_LEADS_PATH . 'includes/class-renesejling-kundeskab-settings.php';

// Automatiske opdateringer via GitHub Releases (plugin-update-checker, vendoret i vendor/)
if (file_exists(RSK_LEADS_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php')) {
    require_once RSK_LEADS_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php';

    add_action('plugins_loaded', function () {
        if (!class_exists('YahnisElsts\\PluginUpdateChecker\\v5\\PucFactory')) {
            return;
        }
        $updateChecker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
            'https://github.com/renesejling/kundeskab-wordpress-plugin',
            RSK_LEADS_FILE,
            'renesejling-kundeskab-leads'
        );
        $updateChecker->getVcsApi()->enableReleaseAssets();
    });
}

// Indlæs provider-integrationer
require_once RSK_LEADS_PATH . 'includes/providers/gravityforms.php';
require_once RSK_LEADS_PATH . 'includes/providers/cf7.php';
require_once RSK_LEADS_PATH . 'includes/providers/wpforms.php';
require_once RSK_LEADS_PATH . 'includes/providers/fluentforms.php';
require_once RSK_LEADS_PATH . 'includes/providers/elementor.php';
require_once RSK_LEADS_PATH . 'includes/providers/ninjaforms.php';

// Init settings-side
add_action('plugins_loaded', function () {
    new RSK_Kundeskab_Settings();
});

// Retry-kø via WP-cron hvert 5. minut
add_filter('cron_schedules', function ($schedules) {
    $schedules['rsk_five_minutes'] = array(
        'interval' => 300,
        'display'  => 'Hvert 5. minut (Kundeskab retry)',
    );
    return $schedules;
});

register_activation_hook(__FILE__, function () {
    if (!wp_next_scheduled('rsk_kundeskab_retry')) {
        wp_schedule_event(time() + 300, 'rsk_five_minutes', 'rsk_kundeskab_retry');
    }
});

register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('rsk_kundeskab_retry');
});

add_action('rsk_kundeskab_retry', function () {
    $client = new RSK_Kundeskab_Client();
    $client->process_retry_queue();
});
