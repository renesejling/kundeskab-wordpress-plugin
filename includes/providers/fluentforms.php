<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Fluent Forms-integration. Sender alle felter rå til Kundeskab efter indsendelse.
 * Feltmapping sker i Kundeskab, ikke her.
 */
add_action('fluentform/submission_inserted', function ($entry_id, $form_data, $form) {
    if (!class_exists('RSK_Kundeskab_Client') || !function_exists('wpFluent')) {
        return;
    }

    // Fluent Forms' spamfiltre (Akismet-integration, honeypot m.fl.) gemmer
    // stadig submissionen med status 'denied'/'spam' i stedet for at stoppe
    // hooket — uden dette tjek sendes spam videre til Kundeskab.
    if (function_exists('wpFluent') && $entry_id) {
        $status = wpFluent()->table('fluentform_submissions')
            ->where('id', $entry_id)
            ->value('status');
        if (in_array($status, array('denied', 'spam', 'trashed'), true)) {
            return;
        }
    }

    $data = is_array($form_data) ? $form_data : array();

    $out = array();
    foreach ($data as $key => $value) {
        if (strpos($key, '__') === 0) {
            continue; // interne Fluent Forms-felter
        }
        if (is_array($value)) {
            $value = implode(', ', $value);
        }
        if ($value === '' || $value === null) {
            continue;
        }
        $out[] = array(
            'key'   => (string) $key,
            'label' => (string) $key,
            'type'  => 'text',
            'value' => $value,
        );
    }

    if (empty($out)) {
        return;
    }

    $client = new RSK_Kundeskab_Client();
    $client->send('fluentforms', 'fluentforms_' . $entry_id, $out, array(
        'meta' => array(
            'ip'         => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field($_SERVER['REMOTE_ADDR']) : null,
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : null,
            'referer'    => isset($_SERVER['HTTP_REFERER']) ? sanitize_text_field($_SERVER['HTTP_REFERER']) : null,
        ),
    ), isset($form->id) ? $form->id : null);
}, 20, 3);
