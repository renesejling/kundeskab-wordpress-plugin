<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Indstillingsside under WP-admin -> Indstillinger -> Kundeskab Leads.
 */
class RSK_Kundeskab_Settings {

    public function __construct() {
        add_action('admin_menu', array($this, 'add_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_post_rsk_test_connection', array($this, 'handle_test'));
    }

    public function add_menu() {
        add_options_page(
            'Kundeskab Leads',
            'Kundeskab Leads',
            'manage_options',
            'rsk-kundeskab-leads',
            array($this, 'render_page')
        );
    }

    public function register_settings() {
        register_setting('rsk_kundeskab', 'rsk_kundeskab_endpoint');
        register_setting('rsk_kundeskab', 'rsk_kundeskab_source_id');
        register_setting('rsk_kundeskab', 'rsk_kundeskab_secret');
    }

    public function handle_test() {
        if (!current_user_can('manage_options') || !check_admin_referer('rsk_test_connection')) {
            wp_die('Ikke autoriseret');
        }
        $client = new RSK_Kundeskab_Client();
        $result = $client->test_connection();
        $status = $result['ok'] ? 'success' : 'error';
        $msg = $result['ok']
            ? 'Forbindelsen virker! (HTTP ' . intval($result['code']) . ')'
            : 'Forbindelse fejlede (HTTP ' . intval($result['code']) . '): ' . esc_html($result['body']);
        set_transient('rsk_test_result', array('status' => $status, 'msg' => $msg), 60);
        wp_redirect(admin_url('options-general.php?page=rsk-kundeskab-leads'));
        exit;
    }

    public function render_page() {
        $test = get_transient('rsk_test_result');
        delete_transient('rsk_test_result');
        ?>
        <div class="wrap">
            <h1>Kundeskab Leads</h1>
            <p>Send formularindsendelser fra dette WordPress-site til Kundeskab som leads.</p>

            <?php if ($test): ?>
                <div class="notice notice-<?php echo esc_attr($test['status']); ?> is-dismissible">
                    <p><?php echo esc_html($test['msg']); ?></p>
                </div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php settings_fields('rsk_kundeskab'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="rsk_kundeskab_endpoint">Endpoint URL</label></th>
                        <td>
                            <input name="rsk_kundeskab_endpoint" id="rsk_kundeskab_endpoint" type="url"
                                   class="regular-text"
                                   value="<?php echo esc_attr(get_option('rsk_kundeskab_endpoint', 'https://kundeskab.app/api/inbound/leads')); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rsk_kundeskab_source_id">Source ID</label></th>
                        <td>
                            <input name="rsk_kundeskab_source_id" id="rsk_kundeskab_source_id" type="text"
                                   class="regular-text"
                                   value="<?php echo esc_attr(get_option('rsk_kundeskab_source_id')); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rsk_kundeskab_secret">Secret</label></th>
                        <td>
                            <input name="rsk_kundeskab_secret" id="rsk_kundeskab_secret" type="password"
                                   class="regular-text"
                                   value="<?php echo esc_attr(get_option('rsk_kundeskab_secret')); ?>" />
                            <p class="description">Hentes fra Kundeskab under Indstillinger → Lead-kilder.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('Gem indstillinger'); ?>
            </form>

            <hr />
            <h2>Test forbindelse</h2>
            <p>Send en syntetisk indsendelse for at bekræfte at opsætningen virker.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="rsk_test_connection" />
                <?php wp_nonce_field('rsk_test_connection'); ?>
                <?php submit_button('Test forbindelse', 'secondary'); ?>
            </form>
        </div>
        <?php
    }
}
