<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Elementor Pro Forms-integration. Sender alle felter rå til Kundeskab efter indsendelse.
 * Feltmapping sker i Kundeskab, ikke her.
 */
add_action('elementor_pro/forms/new_record', function ($record, $handler) {
    if (!class_exists('RSK_Kundeskab_Client')) {
        return;
    }

    // Elementor Pro Forms markerer en spam-blokeret indsendelse via
    // record-status'en (fx honeypot/Akismet-integrationer) i stedet for at
    // stoppe hooket — uden dette tjek sendes spam videre til Kundeskab.
    if (method_exists($record, 'get') && $record->get('status') === 'spam') {
        return;
    }

    $raw_fields = $record->get('fields');
    if (empty($raw_fields) || !is_array($raw_fields)) {
        return;
    }

    $out = array();
    foreach ($raw_fields as $id => $field) {
        $value = isset($field['value']) ? $field['value'] : '';
        if (is_array($value)) {
            $value = implode(', ', $value);
        }
        if ($value === '' || $value === null) {
            continue;
        }
        $out[] = array(
            'key'   => (string) $id,
            'label' => isset($field['title']) ? $field['title'] : (string) $id,
            'type'  => isset($field['type']) ? $field['type'] : 'text',
            'value' => $value,
        );
    }

    if (empty($out)) {
        return;
    }

    // Elementor har intet globalt entry-id uden Pro-registret; brug record-id + hash for idempotens.
    $meta = $record->get('meta');
    $entry_id = isset($meta['id']) ? $meta['id'] : null;
    $form_name = $record->get_form_settings('id');

    $external_id = $entry_id
        ? 'elementor_' . $entry_id
        : 'elementor_' . $form_name . '_' . md5(wp_json_encode($raw_fields) . floor(time() / 60));

    $client = new RSK_Kundeskab_Client();
    $client->send('elementor', $external_id, $out, array(
        'meta' => array(
            'ip'         => isset($meta['remote_ip']) ? $meta['remote_ip'] : null,
            'user_agent' => isset($meta['user_agent']) ? $meta['user_agent'] : null,
            'referer'    => isset($meta['referer']) ? $meta['referer'] : null,
        ),
    ), $record->get_form_settings('id'));
}, 10, 2);
