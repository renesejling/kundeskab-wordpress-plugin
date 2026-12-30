<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ninja Forms-integration. Sender alle felter rå til Kundeskab efter indsendelse.
 * Feltmapping sker i Kundeskab, ikke her.
 */
add_action('ninja_forms_after_submission', function ($form_data) {
    if (!class_exists('RSK_Kundeskab_Client') || !class_exists('Ninja_Forms')) {
        return;
    }

    // Ninja Forms' anti-spam-handlinger (Akismet, honeypot m.fl.) sætter en
    // 'spam'-handling på submissionen i stedet for at stoppe hooket — uden
    // dette tjek sendes spam videre til Kundeskab.
    $actions = isset($form_data['actions']) ? $form_data['actions'] : array();
    if (isset($actions['spam']) || isset($actions['akismet']['spam']) || !empty($form_data['spam'])) {
        return;
    }

    $fields = isset($form_data['fields']) ? $form_data['fields'] : array();
    if (empty($fields) || !is_array($fields)) {
        return;
    }

    $out = array();
    foreach ($fields as $field) {
        $value = isset($field['value']) ? $field['value'] : '';
        if (is_array($value)) {
            $value = implode(', ', $value);
        }
        if ($value === '' || $value === null) {
            continue;
        }
        $out[] = array(
            'key'   => isset($field['key']) ? $field['key'] : (isset($field['id']) ? 'field_' . $field['id'] : 'field_' . count($out)),
            'label' => isset($field['label']) ? $field['label'] : '',
            'type'  => isset($field['type']) ? $field['type'] : 'text',
            'value' => $value,
        );
    }

    if (empty($out)) {
        return;
    }

    $sub_id = isset($form_data['actions']['save']['sub_id']) ? $form_data['actions']['save']['sub_id'] : null;
    $form_id = isset($form_data['form_id']) ? $form_data['form_id'] : '0';

    $external_id = $sub_id
        ? 'ninjaforms_' . $sub_id
        : 'ninjaforms_' . $form_id . '_' . md5(wp_json_encode($fields) . floor(time() / 60));

    $client = new RSK_Kundeskab_Client();
    $client->send('ninjaforms', $external_id, $out, array(
        'meta' => array(
            'ip'         => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field($_SERVER['REMOTE_ADDR']) : null,
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : null,
            'referer'    => isset($_SERVER['HTTP_REFERER']) ? sanitize_text_field($_SERVER['HTTP_REFERER']) : null,
        ),
    ), isset($form_data['form_id']) ? $form_data['form_id'] : null);
});
