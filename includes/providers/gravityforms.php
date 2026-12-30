<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Gravity Forms-integration. Sender alle felter rå til Kundeskab efter indsendelse.
 * Feltmapping sker i Kundeskab, ikke her.
 */
add_action('gform_after_submission', function ($entry, $form) {
    if (!class_exists('RSK_Kundeskab_Client')) {
        return;
    }

    // gform_after_submission kører også for entries som Gravity Forms selv
    // (Akismet, honeypot, reCAPTCHA m.fl.) har markeret som spam — se
    // https://docs.gravityforms.com/gform_after_submission/, eksempel 9.
    // Uden dette tjek sendes spam-indsendelser videre til Kundeskab, selvom
    // de aldrig når GF's egen indbakke.
    if (rgar($entry, 'status') === 'spam') {
        return;
    }

    $fields = array();
    foreach ($form['fields'] as $field) {
        $inputs = $field->get_entry_inputs();
        if (is_array($inputs)) {
            // Sammensatte felter (fx navn/adresse)
            foreach ($inputs as $input) {
                $id = (string) $input['id'];
                $value = rgar($entry, $id);
                if ($value !== '' && $value !== null) {
                    $fields[] = array(
                        'key'   => 'input_' . str_replace('.', '_', $id),
                        'label' => $field->label . ' ' . rgar($input, 'label'),
                        'type'  => $field->type,
                        'value' => $value,
                    );
                }
            }
        } else {
            $id = (string) $field->id;
            $value = rgar($entry, $id);
            if ($value !== '' && $value !== null) {
                $fields[] = array(
                    'key'   => 'input_' . $id,
                    'label' => $field->label,
                    'type'  => $field->type,
                    'value' => $value,
                );
            }
        }
    }

    $client = new RSK_Kundeskab_Client();
    $client->send('gravityforms', rgar($entry, 'id'), $fields, array(
        'meta' => array(
            'ip'         => rgar($entry, 'ip'),
            'user_agent' => rgar($entry, 'user_agent'),
            'referer'    => rgar($entry, 'source_url'),
        ),
    ), rgar($form, 'id'));
}, 10, 2);
