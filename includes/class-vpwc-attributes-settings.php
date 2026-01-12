<?php
/**
 * Settings functions for VPWC Attributes Display
 *
 * @package VPWC_Attributes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class VPWC_Attributes_Settings
 */
class VPWC_Attributes_Settings {

    /**
     * Get all attribute taxonomies
     *
     * @return array<string, array{tax: string, name: string, label: string}>
     */
    public static function get_taxonomies(): array {
        if (!function_exists('wc_get_attribute_taxonomies')) {
            return [];
        }

        $items = [];
        foreach ((array) wc_get_attribute_taxonomies() as $a) {
            $tax = function_exists('wc_attribute_taxonomy_name')
                ? wc_attribute_taxonomy_name($a->attribute_name)
                : 'pa_' . $a->attribute_name;

            $items[$tax] = [
                'tax'   => $tax,
                'name'  => $a->attribute_name,
                'label' => !empty($a->attribute_label) ? $a->attribute_label : $a->attribute_name,
            ];
        }
        return $items;
    }

    /**
     * Get settings
     *
     * @return array<string, array{show_loop: int, show_single: int, show_filter: int, order: int, custom_label: string, unit: string}>
     */
    public static function get(): array {
        $opt = get_option('vpwc_attr_settings', []);
        return is_array($opt) ? $opt : [];
    }

    /**
     * Save settings
     *
     * @param array<string, array{show_loop?: int, show_single?: int, show_filter?: int, order?: int, custom_label?: string, unit?: string}> $data Settings data.
     */
    public static function save(array $data): void {
        update_option('vpwc_attr_settings', $data, false);
    }

    /**
     * Get limits
     *
     * @return array{loop_limit: int, single_limit: int}
     */
    public static function get_limits(): array {
        $opt = get_option('vpwc_attr_limits', [
            'loop_limit' => 3,
            'single_limit' => 3,
        ]);
        return [
            'loop_limit' => isset($opt['loop_limit']) ? (int) $opt['loop_limit'] : 3,
            'single_limit' => isset($opt['single_limit']) ? (int) $opt['single_limit'] : 3,
        ];
    }

    /**
     * Save limits
     *
     * @param array{loop_limit?: int, single_limit?: int} $data Limits data.
     */
    public static function save_limits(array $data): void {
        $loop_limit = isset($data['loop_limit']) ? absint($data['loop_limit']) : 3;
        $single_limit = isset($data['single_limit']) ? absint($data['single_limit']) : 3;

        // Ограничение диапазона значений
        $loop_limit = max(1, min(20, $loop_limit));
        $single_limit = max(1, min(20, $single_limit));

        update_option('vpwc_attr_limits', [
            'loop_limit' => $loop_limit,
            'single_limit' => $single_limit,
        ], false);
    }
}

