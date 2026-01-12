<?php
/**
 * Public/Frontend functionality
 *
 * @package VPWC_Attributes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Public class
 */
class VPWC_Attributes_Public {

    /**
     * Instance of this class
     *
     * @var VPWC_Attributes_Public
     */
    private static $instance = null;

    /**
     * Get instance
     *
     * @return VPWC_Attributes_Public
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        add_action('woocommerce_after_shop_loop_item_title', [$this, 'render_loop'], 15);
        add_action('woocommerce_single_product_summary', [$this, 'render_single'], 25);
        add_shortcode('vpwc_attribute_filters', [$this, 'filters_shortcode']);

        // Legacy function support
        $this->register_legacy_functions();
    }

    /**
     * Register legacy functions for backward compatibility
     */
    private function register_legacy_functions() {
        if (!function_exists('vpwc_attr_pick')) {
            /**
             * Pick attributes for display (legacy function)
             * 
             * @param string $mode Display mode (loop, single, filter).
             * @param int    $limit Limit of attributes.
             * @param int|null $product_id Optional product ID. If provided, will use product-specific settings and exclusions.
             * @return array
             */
            function vpwc_attr_pick($mode, $limit = 3, $product_id = null) {
                // Если передан product_id, используем функцию с учетом исключений и настроек товара
                if (null !== $product_id) {
                    $product_id = absint($product_id);
                    if ($product_id > 0) {
                        $attrs = VPWC_Attributes_Public::pick_attributes_for_product($product_id, $mode, $limit);
                        // Преобразуем формат для обратной совместимости (убираем 'names')
                        $result = [];
                        foreach ($attrs as $attr) {
                            $result[] = [
                                'tax' => $attr['tax'],
                                'order' => $attr['order'],
                                'custom_label' => $attr['custom_label'],
                                'unit' => $attr['unit'],
                            ];
                        }
                        return $result;
                    }
                }
                
                // Если product_id не передан, пытаемся получить из глобальной переменной $product
                global $product;
                if ($product instanceof WC_Product) {
                    $product_id = $product->get_id();
                    $attrs = VPWC_Attributes_Public::pick_attributes_for_product($product_id, $mode, $limit);
                    // Преобразуем формат для обратной совместимости (убираем 'names')
                    $result = [];
                    foreach ($attrs as $attr) {
                        $result[] = [
                            'tax' => $attr['tax'],
                            'order' => $attr['order'],
                            'custom_label' => $attr['custom_label'],
                            'unit' => $attr['unit'],
                        ];
                    }
                    return $result;
                }
                
                // Fallback: используем старую функцию без учета исключений (для обратной совместимости)
                return VPWC_Attributes_Public::pick_attributes($mode, $limit);
            }
        }

        if (!function_exists('vpwc_attr_term_names')) {
            function vpwc_attr_term_names($product_id, $taxonomy) {
                return VPWC_Attributes_Public::get_term_names($product_id, $taxonomy);
            }
        }

        if (!function_exists('vpwc_attr_label')) {
            function vpwc_attr_label($taxonomy, $custom_label = '') {
                return VPWC_Attributes_Public::get_label($taxonomy, $custom_label);
            }
        }

        if (!function_exists('vpwc_attr_limits_get')) {
            function vpwc_attr_limits_get() {
                return VPWC_Attributes_Settings::get_limits();
            }
        }

        if (!function_exists('vpwc_attr_render_loop')) {
            function vpwc_attr_render_loop() {
                VPWC_Attributes_Public::get_instance()->render_loop();
            }
        }

        if (!function_exists('vpwc_attr_render_single')) {
            function vpwc_attr_render_single() {
                VPWC_Attributes_Public::get_instance()->render_single();
            }
        }
    }

    /**
     * Pick attributes for display
     *
     * @param string $mode Display mode (loop, single, filter).
     * @param int    $limit Limit of attributes.
     * @return array<int, array{tax: string, order: int, custom_label: string, unit: string}>
     */
    public static function pick_attributes(string $mode, int $limit = 3): array {
        // Санитизация параметров
        $mode = sanitize_key($mode);
        $limit = absint($limit);

        // Валидация режима
        $allowed_modes = ['loop', 'single', 'filter'];
        if (!in_array($mode, $allowed_modes, true)) {
            return [];
        }

        // Ограничение лимита
        $limit = max(1, min(50, $limit));

        /**
         * Filter the limit of attributes to display
         *
         * @since 1.0.0
         * @param int    $limit Current limit.
         * @param string $mode  Display mode (loop, single, filter).
         */
        $limit = apply_filters('vpwc_attributes_limit', $limit, $mode);

        $set = VPWC_Attributes_Settings::get();
        if (!is_array($set)) {
            return [];
        }

        $items = [];

        foreach ($set as $tax => $row) {
            if (!is_array($row)) {
                continue;
            }

            $mode_key = 'show_' . $mode;
            if (empty($row[$mode_key])) {
                continue;
            }

            $items[] = [
                'tax' => sanitize_key($tax),
                'order' => isset($row['order']) ? absint($row['order']) : 100,
                'custom_label' => isset($row['custom_label']) ? sanitize_text_field($row['custom_label']) : '',
                'unit' => isset($row['unit']) ? sanitize_text_field($row['unit']) : '',
            ];
        }

        usort($items, function($a, $b) {
            return $a['order'] <=> $b['order'];
        });

        return array_slice($items, 0, $limit);
    }

    /**
     * Pick attributes for product with exclusions and empty value checks
     *
     * @param int    $product_id Product ID.
     * @param string $mode Display mode (loop, single).
     * @param int    $limit Limit of attributes.
     * @return array<int, array{tax: string, order: int, custom_label: string, unit: string, names: array<int, string>}>
     */
    public static function pick_attributes_for_product(int $product_id, string $mode, int $limit = 3): array {
        // Сначала проверяем, есть ли настройки для этого товара
        $product_attrs = self::get_product_attributes($product_id, $mode);

        // Если есть настройки товара, используем их, иначе используем глобальные настройки
        if (null !== $product_attrs && !empty($product_attrs)) {
            $all_attrs = $product_attrs;
        } else {
            // Получаем все доступные атрибуты из глобальных настроек, отсортированные по порядку
            $all_attrs = self::pick_attributes($mode, 100); // Берем больше, чтобы было из чего выбирать
        }

        if (empty($all_attrs)) {
            return [];
        }

        $result = [];
        $count = 0;

        foreach ($all_attrs as $attr) {
            // Если уже достигли лимита, прекращаем
            if ($count >= $limit) {
                break;
            }

            // Проверяем, не исключен ли атрибут для этого товара
            if (self::is_attribute_excluded($product_id, $attr['tax'])) {
                continue;
            }

            // Получаем значения атрибута для товара
            $names = self::get_term_names($product_id, $attr['tax']);

            // Если значение пустое, пропускаем и берем следующий
            if (empty($names)) {
                continue;
            }

            // Добавляем атрибут в результат
            $result[] = array_merge($attr, ['names' => $names]);
            $count++;
        }

        return $result;
    }

    /**
     * Get term names for product
     *
     * @param int    $product_id Product ID.
     * @param string $taxonomy Taxonomy name.
     * @return array<int, string>
     */
    public static function get_term_names(int $product_id, string $taxonomy): array {
        if (!taxonomy_exists($taxonomy)) {
            return [];
        }
        if (!function_exists('wc_get_product_terms')) {
            return [];
        }

        $product_id = absint($product_id);
        if (!$product_id) {
            return [];
        }

        $taxonomy = sanitize_key($taxonomy);
        if (!$taxonomy) {
            return [];
        }

        return (array) wc_get_product_terms($product_id, $taxonomy, ['fields' => 'names', 'orderby' => 'menu_order']);
    }

    /**
     * Get attribute label
     *
     * @param string $taxonomy Taxonomy name.
     * @param string $custom_label Custom label.
     * @return string
     */
    public static function get_label(string $taxonomy, string $custom_label = ''): string {
        if (!empty($custom_label)) {
            return sanitize_text_field($custom_label);
        }

        $taxonomy = sanitize_key($taxonomy);
        if (function_exists('wc_attribute_label')) {
            return wc_attribute_label($taxonomy);
        }

        return $taxonomy;
    }

    /**
     * Check if attribute is excluded for product
     *
     * @param int    $product_id Product ID.
     * @param string $taxonomy Taxonomy name.
     * @return bool
     */
    public static function is_attribute_excluded(int $product_id, string $taxonomy): bool {
        $product_id = absint($product_id);
        if (!$product_id) {
            return false;
        }

        $taxonomy = sanitize_key($taxonomy);
        if (empty($taxonomy)) {
            return false;
        }

        $excluded = get_post_meta($product_id, '_vpwc_attr_excluded', true);
        if (!is_array($excluded) || empty($excluded)) {
            return false;
        }

        // Проверяем точное совпадение
        return in_array($taxonomy, $excluded, true);
    }

    /**
     * Get product-specific attribute settings
     *
     * @param int    $product_id Product ID.
     * @param string $mode Display mode (loop, single).
     * @return array<int, array{tax: string, order: int, custom_label: string, unit: string}>|null Returns null if no product-specific settings, array otherwise.
     */
    public static function get_product_attributes(int $product_id, string $mode): ?array {
        $product_id = absint($product_id);
        if (!$product_id) {
            return null;
        }

        $meta_key = 'loop' === $mode ? '_vpwc_attr_selected_loop' : '_vpwc_attr_selected_single';
        $selected = get_post_meta($product_id, $meta_key, true);

        if (!is_array($selected) || empty($selected)) {
            return null;
        }

        $set = VPWC_Attributes_Settings::get();
        $taxes = VPWC_Attributes_Settings::get_taxonomies();

        if (empty($set)) {
            return null;
        }

        $items = [];

        foreach ($selected as $tax) {
            $tax = sanitize_key($tax);
            if (empty($tax) || !isset($set[$tax])) {
                continue;
            }

            // Пропускаем исключенные атрибуты
            if (self::is_attribute_excluded($product_id, $tax)) {
                continue;
            }

            $row = $set[$tax];
            if (!is_array($row)) {
                continue;
            }

            $items[] = [
                'tax' => $tax,
                'order' => isset($row['order']) ? absint($row['order']) : 100,
                'custom_label' => isset($row['custom_label']) ? sanitize_text_field($row['custom_label']) : '',
                'unit' => isset($row['unit']) ? sanitize_text_field($row['unit']) : '',
            ];
        }

        // Сортируем по порядку
        usort($items, function($a, $b) {
            return $a['order'] <=> $b['order'];
        });

        return $items;
    }

    /**
     * Render attributes in loop
     */
    public function render_loop() {
        global $product;

        if (!($product instanceof WC_Product)) {
            return;
        }

        $limits = VPWC_Attributes_Settings::get_limits();
        $pid = $product->get_id();
        
        // Используем новую функцию, которая учитывает исключения и пустые значения
        $attrs = self::pick_attributes_for_product($pid, 'loop', $limits['loop_limit']);
        if (!$attrs) {
            return;
        }

        $out = [];

        foreach ($attrs as $a) {
            // Значения уже получены в pick_attributes_for_product
            $names = $a['names'];
            
            $label = self::get_label($a['tax'], $a['custom_label']);
            $val = implode(', ', $names);
            if (!empty($a['unit'])) {
                $val .= ' ' . $a['unit'];
            }

            $out[] = '<div class="vpwc-attr"><strong>' . esc_html($label) . ':</strong> ' . esc_html($val) . '</div>';
        }

        if (!$out) {
            return;
        }

        /**
         * Filter the HTML output for loop attributes
         *
         * @since 1.0.0
         * @param string $output The HTML output.
         * @param array<int, array{tax: string, order: int, custom_label: string, unit: string, names: array<int, string>}> $attrs Attributes array.
         * @param WC_Product $product Product object.
         */
        $output = apply_filters('vpwc_attributes_loop_output', '<div class="vpwc-attrs vpwc-attrs--loop">' . implode('', $out) . '</div>', $attrs, $product);
        echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Render attributes on single product page
     */
    public function render_single() {
        global $product;

        if (!($product instanceof WC_Product)) {
            return;
        }

        $limits = VPWC_Attributes_Settings::get_limits();
        $pid = $product->get_id();
        
        // Используем новую функцию, которая учитывает исключения и пустые значения
        $attrs = self::pick_attributes_for_product($pid, 'single', $limits['single_limit']);
        if (!$attrs) {
            return;
        }

        $out = [];

        foreach ($attrs as $a) {
            // Значения уже получены в pick_attributes_for_product
            $names = $a['names'];
            
            $label = self::get_label($a['tax'], $a['custom_label']);
            $val = implode(', ', $names);
            if (!empty($a['unit'])) {
                $val .= ' ' . $a['unit'];
            }

            $out[] = '<div class="vpwc-attr"><strong>' . esc_html($label) . ':</strong> ' . esc_html($val) . '</div>';
        }

        if (!$out) {
            return;
        }

        /**
         * Filter the HTML output for single product attributes
         *
         * @since 1.0.0
         * @param string $output The HTML output.
         * @param array<int, array{tax: string, order: int, custom_label: string, unit: string, names: array<int, string>}> $attrs Attributes array.
         * @param WC_Product $product Product object.
         */
        $output = apply_filters('vpwc_attributes_single_output', '<div class="vpwc-attrs vpwc-attrs--single">' . implode('', $out) . '</div>', $attrs, $product);
        echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Filters shortcode
     *
     * @param array<string, mixed> $atts Shortcode attributes.
     * @return string
     */
    public function filters_shortcode(array $atts = []): string {
        // Санитизация атрибутов шорткода
        $atts = shortcode_atts([], $atts, 'vpwc_attribute_filters');

        if (!class_exists('WC_Widget_Layered_Nav')) {
            return '';
        }

        // сам виджет показывает только на shop/tax страницах — ок.
        $set = VPWC_Attributes_Settings::get();
        $attrs = [];
        foreach ($set as $tax => $row) {
            if (empty($row['show_filter'])) {
                continue;
            }
            $attrs[] = [
                'tax' => $tax,
                'order' => isset($row['order']) ? (int) $row['order'] : 100,
                'custom_label' => $row['custom_label'] ?? '',
            ];
        }
        if (!$attrs) {
            return '';
        }

        usort($attrs, function($a, $b) {
            return $a['order'] <=> $b['order'];
        });

        ob_start();
        echo '<div class="vpwc-filters">';
        foreach ($attrs as $a) {
            // widget ожидает attribute без pa_
            $attr_name = preg_replace('~^pa_~', '', sanitize_key($a['tax']));
            if (empty($attr_name)) {
                continue;
            }

            $title = !empty($a['custom_label'])
                ? sanitize_text_field($a['custom_label'])
                : (function_exists('wc_attribute_label') ? wc_attribute_label($a['tax']) : sanitize_text_field($a['tax']));

            $w = new WC_Widget_Layered_Nav();
            $instance = [
                'title'        => $title,
                'attribute'    => $attr_name,
                'query_type'   => 'and',
                'display_type' => 'list',
            ];
            $w->widget(['before_widget' => '<div class="vpwc-filter">', 'after_widget' => '</div>'], $instance);
        }
        echo '</div>';
        return ob_get_clean();
    }
}

