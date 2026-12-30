<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * HMAC-signeret klient der sender payloads til Kundeskab.
 * Non-blocking, med retry-kø ved fejl.
 */
class RSK_Kundeskab_Client {

    const QUEUE_OPTION = 'rsk_kundeskab_retry_queue';
    const MAX_ATTEMPTS = 5;

    /**
     * Send en formularindsendelse til Kundeskab.
     *
     * @param string $provider    fx 'gravityforms', 'cf7'
     * @param string $external_id unik id fra formular-pluginet
     * @param array  $fields      liste af felter: [['key'=>..,'label'=>..,'type'=>..,'value'=>..], ...]
     * @param array  $extra       ekstra payload-nøgler (consent, utm, meta)
     * @param string|int|null $form_id formularens id i formular-pluginet
     */
    public function send($provider, $external_id, array $fields, array $extra = array(), $form_id = null) {
        $endpoint  = get_option('rsk_kundeskab_endpoint');
        $source_id = get_option('rsk_kundeskab_source_id');
        $secret    = get_option('rsk_kundeskab_secret');

        if (!$endpoint || !$source_id || !$secret) {
            return;
        }

        // Kun formularer valgt under Indstillinger → Kundeskab Leads.
        if (!RSK_Kundeskab_Forms::is_allowed($provider, $form_id)) {
            return;
        }

        // Giver et site mulighed for at tilføje egen spam-/filtreringslogik
        // (fx et selvskrevet spamfilter eller en ekstra plugin-integration)
        // uden at skulle ændre selve pluginnet.
        if (!apply_filters('rsk_kundeskab_should_send', true, $provider, $external_id, $fields, $form_id)) {
            return;
        }

        // Kundeskabs modtager afviser en 'meta'-nøgle med værdien null eller
        // et array (kræver rene strenge) — nogle providers (Elementor,
        // Ninja Forms) kan levere netop det, hvis fx en IP eller user-agent
        // ikke kunne udledes. Fjern dem her, i stedet for at hele
        // indsendelsen kasseres server-side med en 422.
        if (isset($extra['meta']) && is_array($extra['meta'])) {
            foreach ($extra['meta'] as $key => $value) {
                if (!is_string($value) || $value === '') {
                    unset($extra['meta'][$key]);
                }
            }
        }

        $payload = wp_json_encode(array_merge(array(
            'provider'     => $provider,
            'external_id'  => (string) $external_id,
            'site_url'     => home_url(),
            'submitted_at' => gmdate('c'),
            'fields'       => $fields,
        ), $extra));

        $this->dispatch($endpoint, $source_id, $secret, $payload);
    }

    /**
     * Beregn signatur og send request (non-blocking).
     */
    private function dispatch($endpoint, $source_id, $secret, $payload, $is_retry = false, $queue_key = null) {
        $timestamp = time();
        $signature = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        $response = wp_remote_post($endpoint, array(
            'timeout'  => 8,
            'blocking' => false, // Kundens formular må ALDRIG vente på os
            'headers'  => array(
                'Content-Type'          => 'application/json',
                'X-Kundeskab-Source'    => $source_id,
                'X-Kundeskab-Timestamp' => (string) $timestamp,
                'X-Kundeskab-Signature' => $signature,
            ),
            'body' => $payload,
        ));

        // Ved non-blocking kan vi ikke se svaret; kun WP-fejl fanges her.
        if (is_wp_error($response)) {
            $this->queue_retry($payload);
        } elseif ($is_retry && $queue_key !== null) {
            // Retry sendt uden WP-fejl -> fjern fra kø (best-effort)
            $this->remove_from_queue($queue_key);
        }
    }

    private function queue_retry($payload) {
        $queue = get_option(self::QUEUE_OPTION, array());
        $queue[] = array(
            'payload'  => $payload,
            'attempts' => 0,
            'next_try' => time() + 60,
        );
        update_option(self::QUEUE_OPTION, $queue, false);
    }

    private function remove_from_queue($key) {
        $queue = get_option(self::QUEUE_OPTION, array());
        if (isset($queue[$key])) {
            unset($queue[$key]);
            update_option(self::QUEUE_OPTION, array_values($queue), false);
        }
    }

    /**
     * Kaldes af WP-cron. Eksponentiel backoff: 1, 5, 15, 60 min. Maks 5 forsøg.
     */
    public function process_retry_queue() {
        $endpoint  = get_option('rsk_kundeskab_endpoint');
        $source_id = get_option('rsk_kundeskab_source_id');
        $secret    = get_option('rsk_kundeskab_secret');
        if (!$endpoint || !$source_id || !$secret) {
            return;
        }

        $queue = get_option(self::QUEUE_OPTION, array());
        if (empty($queue)) {
            return;
        }

        $backoff = array(60, 300, 900, 3600, 3600); // sekunder
        $now = time();
        $updated = array();

        foreach ($queue as $item) {
            if ($item['next_try'] > $now) {
                $updated[] = $item;
                continue;
            }

            $attempts = intval($item['attempts']);
            if ($attempts >= self::MAX_ATTEMPTS) {
                // Efter 5 fejl: notificér admin
                $this->notify_admin_failure();
                continue; // drop
            }

            // Genberegn signatur med NYT timestamp ved retry
            $timestamp = time();
            $signature = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $item['payload'], $secret);

            $response = wp_remote_post($endpoint, array(
                'timeout'  => 15,
                'blocking' => true, // ved retry vil vi gerne se resultatet
                'headers'  => array(
                    'Content-Type'          => 'application/json',
                    'X-Kundeskab-Source'    => $source_id,
                    'X-Kundeskab-Timestamp' => (string) $timestamp,
                    'X-Kundeskab-Signature' => $signature,
                ),
                'body' => $item['payload'],
            ));

            $code = is_wp_error($response) ? 0 : wp_remote_retrieve_response_code($response);

            if ($code >= 200 && $code < 300) {
                // Succes -> fjern fra kø (behold ikke)
                continue;
            }

            // Fejl -> planlæg næste forsøg
            $item['attempts'] = $attempts + 1;
            $item['next_try'] = $now + $backoff[min($attempts, count($backoff) - 1)];
            $updated[] = $item;
        }

        update_option(self::QUEUE_OPTION, $updated, false);
    }

    private function notify_admin_failure() {
        $admin_email = get_option('admin_email');
        if ($admin_email) {
            wp_mail(
                $admin_email,
                'Kundeskab Leads: kunne ikke sende lead',
                'En eller flere formularindsendelser kunne ikke sendes til Kundeskab efter flere forsøg. Tjek indstillingerne under Kundeskab Leads.'
            );
        }
    }

    /**
     * Send en syntetisk testindsendelse (bruges af "Test forbindelse").
     * Blocking, så vi kan vise resultatet.
     *
     * @return array ['ok'=>bool, 'code'=>int, 'body'=>string]
     */
    public function test_connection() {
        $endpoint  = get_option('rsk_kundeskab_endpoint');
        $source_id = get_option('rsk_kundeskab_source_id');
        $secret    = get_option('rsk_kundeskab_secret');

        if (!$endpoint || !$source_id || !$secret) {
            return array('ok' => false, 'code' => 0, 'body' => 'Manglende indstillinger');
        }

        $payload = wp_json_encode(array(
            'provider'    => 'api',
            'external_id' => 'test-' . time(),
            'site_url'    => home_url(),
            'fields'      => array(
                array('key' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => 'test@example.dk'),
                array('key' => 'name', 'label' => 'Navn', 'type' => 'text', 'value' => 'Testforbindelse'),
            ),
        ));

        $timestamp = time();
        $signature = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        $response = wp_remote_post($endpoint, array(
            'timeout'  => 15,
            'blocking' => true,
            'headers'  => array(
                'Content-Type'          => 'application/json',
                'X-Kundeskab-Source'    => $source_id,
                'X-Kundeskab-Timestamp' => (string) $timestamp,
                'X-Kundeskab-Signature' => $signature,
            ),
            'body' => $payload,
        ));

        if (is_wp_error($response)) {
            return array('ok' => false, 'code' => 0, 'body' => $response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        return array(
            'ok'   => ($code >= 200 && $code < 300),
            'code' => $code,
            'body' => wp_remote_retrieve_body($response),
        );
    }
}
