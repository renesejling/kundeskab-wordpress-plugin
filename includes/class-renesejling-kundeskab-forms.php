<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finder sitets formularer og afgør, hvilke der må sende leads til Kundeskab.
 *
 * En formular identificeres som "provider:formular-id", fx "cf7:42".
 */
class RSK_Kundeskab_Forms {

    const MODE_OPTION     = 'rsk_kundeskab_form_mode';
    const SELECTED_OPTION = 'rsk_kundeskab_selected_forms';

    const MODE_ALL      = 'all';
    const MODE_SELECTED = 'selected';

    /**
     * 'all' er standard, så installationer fra før v1.3.0 (hvor valget ikke
     * fandtes) bliver ved med at sende fra alle formularer efter opdatering.
     */
    public static function get_mode() {
        return get_option(self::MODE_OPTION) === self::MODE_SELECTED ? self::MODE_SELECTED : self::MODE_ALL;
    }

    /**
     * @return string[] liste af "provider:formular-id"
     */
    public static function get_selected() {
        return self::sanitize_selected(get_option(self::SELECTED_OPTION, array()));
    }

    public static function sanitize_mode($value) {
        return $value === self::MODE_SELECTED ? self::MODE_SELECTED : self::MODE_ALL;
    }

    public static function sanitize_selected($value) {
        if (!is_array($value)) {
            return array();
        }
        $keys = array();
        foreach ($value as $key) {
            if (is_string($key) && preg_match('/^[a-z0-9]+:[A-Za-z0-9_-]+$/', $key)) {
                $keys[] = $key;
            }
        }
        return array_values(array_unique($keys));
    }

    /**
     * Må denne formular sende leads?
     */
    public static function is_allowed($provider, $form_id) {
        if (self::get_mode() === self::MODE_ALL) {
            return true;
        }
        // Kan formularen ikke identificeres, sendes der alligevel: et lead for
        // meget kan slettes i Kundeskab, et tabt lead opdages aldrig.
        if ($form_id === null || $form_id === '') {
            return true;
        }
        return in_array($provider . ':' . $form_id, self::get_selected(), true);
    }

    public static function provider_labels() {
        return array(
            'gravityforms' => 'Gravity Forms',
            'cf7'          => 'Contact Form 7',
            'wpforms'      => 'WPForms',
            'fluentforms'  => 'Fluent Forms',
            'elementor'    => 'Elementor Forms',
            'ninjaforms'   => 'Ninja Forms',
        );
    }

    /**
     * Alle formularer fra de aktive formular-plugins.
     *
     * @return array [provider => [formular-id => titel]]; et formular-plugin
     *               uden formularer har en tom liste, et inaktivt er udeladt.
     */
    public static function find_all() {
        $finders = array(
            'gravityforms' => array(class_exists('GFAPI'), 'find_gravityforms'),
            'cf7'          => array(class_exists('WPCF7_ContactForm'), 'find_cf7'),
            'wpforms'      => array(function_exists('wpforms'), 'find_wpforms'),
            'fluentforms'  => array(function_exists('wpFluent'), 'find_fluentforms'),
            'elementor'    => array(defined('ELEMENTOR_PRO_VERSION'), 'find_elementor'),
            'ninjaforms'   => array(function_exists('Ninja_Forms'), 'find_ninjaforms'),
        );

        $found = array();
        foreach ($finders as $provider => $finder) {
            list($active, $method) = $finder;
            if (!$active) {
                continue;
            }
            try {
                $found[$provider] = self::$method();
            } catch (Throwable $e) {
                // Et formular-plugin der fejler, må ikke vælte indstillingssiden.
                $found[$provider] = array();
            }
        }
        return $found;
    }

    private static function find_gravityforms() {
        $forms = array();
        // Også inaktive formularer, så et valg ikke forsvinder, mens en formular er slået fra.
        foreach (array(true, false) as $active) {
            foreach (GFAPI::get_forms($active) as $form) {
                $forms[(string) $form['id']] = (string) $form['title'];
            }
        }
        return $forms;
    }

    private static function find_cf7() {
        return self::find_posts('wpcf7_contact_form');
    }

    private static function find_wpforms() {
        return self::find_posts('wpforms');
    }

    private static function find_posts($post_type) {
        $forms = array();
        $posts = get_posts(array(
            'post_type'        => $post_type,
            'post_status'      => array('publish', 'private', 'draft', 'pending', 'future'),
            'numberposts'      => -1,
            'orderby'          => 'title',
            'order'            => 'ASC',
            'suppress_filters' => true, // alle sprogversioner, også med WPML
        ));
        foreach ($posts as $post) {
            $forms[(string) $post->ID] = $post->post_title;
        }
        return $forms;
    }

    private static function find_fluentforms() {
        global $wpdb;
        $forms = array();
        $rows = $wpdb->get_results("SELECT id, title FROM {$wpdb->prefix}fluentform_forms ORDER BY title");
        foreach ((array) $rows as $row) {
            $forms[(string) $row->id] = (string) $row->title;
        }
        return $forms;
    }

    private static function find_ninjaforms() {
        $forms = array();
        foreach (Ninja_Forms()->form()->get_forms() as $form) {
            $forms[(string) $form->get_id()] = (string) $form->get_setting('title');
        }
        return $forms;
    }

    /**
     * Elementor-formularer er widgets inde i sidernes indhold og har ingen
     * samlet liste. De findes derfor i '_elementor_data' på sider, skabeloner
     * og popups. Element-id'et er det samme, som følger med indsendelsen.
     */
    private static function find_elementor() {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID, p.post_title, m.meta_value
             FROM {$wpdb->postmeta} m
             INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
             WHERE m.meta_key = '_elementor_data'
               AND p.post_type <> 'revision'
               AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
               AND (m.meta_value LIKE %s OR m.meta_value LIKE %s)
             ORDER BY p.post_title",
            '%' . $wpdb->esc_like('"widgetType":"form"') . '%',
            '%' . $wpdb->esc_like('"widgetType":"global"') . '%'
        ));

        $names = array(); // element-id => formularnavn
        $pages = array(); // element-id => sidetitler
        foreach ((array) $rows as $row) {
            // Skabelonen bag en global widget sender ikke selv; det gør siderne, der bruger den.
            if (get_post_meta($row->ID, '_elementor_template_type', true) === 'widget') {
                continue;
            }
            $elements = json_decode($row->meta_value, true);
            if (!is_array($elements)) {
                continue;
            }
            foreach (self::elementor_forms_in($elements) as $id => $name) {
                $names[$id]   = $name;
                $pages[$id][] = $row->post_title !== '' ? $row->post_title : '#' . $row->ID;
            }
        }

        $forms = array();
        foreach ($names as $id => $name) {
            $forms[(string) $id] = ($name !== '' ? $name : 'Formular uden navn')
                . ' (' . implode(', ', array_unique($pages[$id])) . ')';
        }
        return $forms;
    }

    /**
     * @return array [element-id => formularnavn]
     */
    private static function elementor_forms_in(array $elements) {
        $forms = array();
        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }
            $type = isset($element['widgetType']) ? $element['widgetType'] : '';
            if ($type === 'form' && !empty($element['id'])) {
                $forms[$element['id']] = self::elementor_form_name($element);
            } elseif ($type === 'global' && !empty($element['id']) && !empty($element['templateID'])) {
                // Global widget: indholdet ligger i en skabelon, men
                // indsendelsen bruger id'et fra siden.
                $template = json_decode((string) get_post_meta((int) $element['templateID'], '_elementor_data', true), true);
                if (isset($template[0]['widgetType']) && $template[0]['widgetType'] === 'form') {
                    $forms[$element['id']] = self::elementor_form_name($template[0]);
                }
            }
            if (!empty($element['elements']) && is_array($element['elements'])) {
                $forms += self::elementor_forms_in($element['elements']);
            }
        }
        return $forms;
    }

    private static function elementor_form_name(array $element) {
        return isset($element['settings']['form_name']) ? (string) $element['settings']['form_name'] : '';
    }
}
