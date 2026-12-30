<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Contact Form 7-integration. Sender alle felter rå til Kundeskab når mail er sendt.
 */
add_action('wpcf7_mail_sent', function ($contact_form) {
    if (!class_exists('RSK_Kundeskab_Client') || !class_exists('WPCF7_Submission')) {
        return;
    }

    $submission = WPCF7_Submission::get_instance();
    if (!$submission) {
        return;
    }

    $data = $submission->get_posted_data();
    if (empty($data) || !is_array($data)) {
        return;
    }

    $fields = array();
    foreach ($data as $key => $value) {
        // Spring interne CF7-felter over
        if (strpos($key, '_wpcf7') === 0) {
            continue;
        }
        if (is_array($value)) {
            $value = implode(', ', $value);
        }
        if ($value === '' || $value === null) {
            continue;
        }
        $fields[] = array(
            'key'   => $key,
            'label' => $key,
            'type'  => 'text',
            'value' => $value,
        );
    }

    if (empty($fields)) {
        return;
    }

    // CF7 har intet stabilt entry-id; brug hash af felter + tid for idempotens
    $external_id = 'cf7_' . $contact_form->id() . '_' . md5(wp_json_encode($data) . floor(time() / 60));

    $client = new RSK_Kundeskab_Client();
    $client->send('cf7', $external_id, $fields, array(
        'meta' => array(
            'ip'         => $submission->get_meta('remote_ip'),
            'user_agent' => $submission->get_meta('user_agent'),
            'referer'    => $submission->get_meta('url'),
        ),
    ), $contact_form->id());
});
