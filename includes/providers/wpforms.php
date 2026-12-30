<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * WPForms-integration. Sender alle felter rå til Kundeskab efter indsendelse.
 * Feltmapping sker i Kundeskab, ikke her.
 */
add_action('wpforms_process_complete', function ($fields, $entry, $form_data, $entry_id) {
    if (!class_exists('RSK_Kundeskab_Client') || !function_exists('wpforms')) {
        return;
    }

    $out = array();
    foreach ((array) $fields as $field) {
        $value = isset($field['value']) ? $field['value'] : '';
        if (is_array($value)) {
            $value = implode(', ', $value);
        }
        if ($value === '' || $value === null) {
            continue;
        }
        $out[] = array(
            'key'   => 'field_' . (isset($field['id']) ? $field['id'] : count($out)),
            'label' => isset($field['name']) ? $field['name'] : '',
            'type'  => isset($field['type']) ? $field['type'] : 'text',
            'value' => $value,
        );
    }

    if (empty($out)) {
        return;
    }

    // $entry_id er WPForms' entry-id, men findes kun hvis "Entry Storage" er aktiveret.
    // Falder tilbage til hash af felterne + tid, så vi altid har noget stabilt at dubletbeskytte på.
    $external_id = !empty($entry_id)
        ? 'wpforms_' . $entry_id
        : 'wpforms_' . (isset($form_data['id']) ? $form_data['id'] : '0') . '_' . md5(wp_json_encode($fields) . floor(time() / 60));

    $client = new RSK_Kundeskab_Client();
    $client->send('wpforms', $external_id, $out, array(
        'meta' => array(
            'ip'         => isset($entry['ip_address']) ? $entry['ip_address'] : (isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field($_SERVER['REMOTE_ADDR']) : null),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : null,
            'referer'    => isset($_SERVER['HTTP_REFERER']) ? sanitize_text_field($_SERVER['HTTP_REFERER']) : null,
        ),
    ), isset($form_data['id']) ? $form_data['id'] : null);
}, 10, 4);
