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
        register_setting('rsk_kundeskab', RSK_Kundeskab_Forms::MODE_OPTION, array(
            'sanitize_callback' => array('RSK_Kundeskab_Forms', 'sanitize_mode'),
        ));
        register_setting('rsk_kundeskab', RSK_Kundeskab_Forms::SELECTED_OPTION, array(
            'sanitize_callback' => array('RSK_Kundeskab_Forms', 'sanitize_selected'),
        ));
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
                <?php $this->render_form_selection(); ?>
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

    private function render_form_selection() {
        $mode     = RSK_Kundeskab_Forms::get_mode();
        $selected = RSK_Kundeskab_Forms::get_selected();
        $labels   = RSK_Kundeskab_Forms::provider_labels();
        $found    = RSK_Kundeskab_Forms::find_all();

        // Valgte formularer der ikke findes lige nu (fx fordi formular-pluginet
        // er deaktiveret) vises stadig, så valget ikke forsvinder ved næste gem.
        $missing = array();
        foreach ($selected as $key) {
            list($provider, $form_id) = explode(':', $key, 2);
            if (!isset($found[$provider][$form_id])) {
                $missing[$key] = (isset($labels[$provider]) ? $labels[$provider] : $provider) . ', id ' . $form_id;
            }
        }
        ?>
        <h2>Formularer</h2>
        <table class="form-table">
            <tr>
                <th scope="row">Send leads fra</th>
                <td>
                    <fieldset id="rsk-form-mode">
                        <legend class="screen-reader-text">Send leads fra</legend>
                        <label>
                            <input type="radio" name="<?php echo esc_attr(RSK_Kundeskab_Forms::MODE_OPTION); ?>"
                                   value="all" <?php checked($mode, RSK_Kundeskab_Forms::MODE_ALL); ?> />
                            Alle formularer, også nye
                        </label><br />
                        <label>
                            <input type="radio" name="<?php echo esc_attr(RSK_Kundeskab_Forms::MODE_OPTION); ?>"
                                   value="selected" <?php checked($mode, RSK_Kundeskab_Forms::MODE_SELECTED); ?> />
                            Kun de formularer, jeg vælger
                        </label>
                    </fieldset>
                </td>
            </tr>
            <tr id="rsk-form-list">
                <th scope="row">Vælg formularer</th>
                <td>
                    <?php if ($mode === RSK_Kundeskab_Forms::MODE_SELECTED && !$selected): ?>
                        <div class="notice notice-warning inline">
                            <p>Ingen formularer er valgt, så der sendes ingen leads til Kundeskab.</p>
                        </div>
                    <?php endif; ?>

                    <?php if (!$found): ?>
                        <p>Der blev ikke fundet et understøttet formular-plugin på sitet.</p>
                    <?php endif; ?>

                    <?php foreach ($found as $provider => $forms): ?>
                        <fieldset style="margin-bottom: 16px;">
                            <legend><strong><?php echo esc_html($labels[$provider]); ?></strong></legend>
                            <?php if (!$forms): ?>
                                <p class="description">Ingen formularer fundet.</p>
                            <?php endif; ?>
                            <?php foreach ($forms as $form_id => $title): ?>
                                <?php
                                $key = $provider . ':' . $form_id;
                                $this->render_form_checkbox($key, $title !== '' ? $title : 'Formular uden navn, id ' . $form_id, in_array($key, $selected, true));
                                ?>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endforeach; ?>

                    <?php if ($missing): ?>
                        <fieldset style="margin-bottom: 16px;">
                            <legend><strong>Valgt, men ikke fundet på sitet</strong></legend>
                            <?php foreach ($missing as $key => $title): ?>
                                <?php $this->render_form_checkbox($key, $title, true); ?>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endif; ?>

                    <p class="description">Nye formularer sender først leads, når du har valgt dem her.</p>
                </td>
            </tr>
        </table>
        <script>
            (function () {
                var mode = document.getElementById('rsk-form-mode');
                var list = document.getElementById('rsk-form-list');
                function update() {
                    list.style.display = mode.querySelector('input[value="selected"]').checked ? '' : 'none';
                }
                mode.addEventListener('change', update);
                update();
            })();
        </script>
        <?php
    }

    private function render_form_checkbox($key, $title, $checked) {
        ?>
        <label>
            <input type="checkbox" name="<?php echo esc_attr(RSK_Kundeskab_Forms::SELECTED_OPTION); ?>[]"
                   value="<?php echo esc_attr($key); ?>" <?php checked($checked); ?> />
            <?php echo esc_html($title); ?>
        </label><br />
        <?php
    }
}
