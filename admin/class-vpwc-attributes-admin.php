<?php
/**
 * Admin functionality
 *
 * @package VPWC_Attributes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin class
 */
class VPWC_Attributes_Admin {

    /**
     * Instance of this class
     *
     * @var VPWC_Attributes_Admin
     */
    private static $instance = null;

    /**
     * Get instance
     *
     * @return VPWC_Attributes_Admin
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
        add_action('admin_menu', [$this, 'admin_menu'], 99);
        add_action('admin_post_vpwc_attr_save', [$this, 'admin_post_save']);
        add_action('add_meta_boxes', [$this, 'add_product_meta_box']);
        add_action('save_post_product', [$this, 'save_product_meta_box'], 10, 2);
    }

    /**
     * Add admin menu
     */
    public function admin_menu() {
        if (!function_exists('wc_get_attribute_taxonomies')) {
            return;
        }

        add_submenu_page(
            'woocommerce',
            __('Атрибуты: вывод', 'vpwc-attributes'),
            __('Атрибуты: вывод', 'vpwc-attributes'),
            'manage_woocommerce',
            'vpwc-attrs-display',
            [$this, 'admin_page']
        );
    }

    /**
     * Handle form save
     */
    public function admin_post_save() {
        // Проверка прав доступа
        if (!current_user_can('manage_woocommerce')) {
            wp_die(
                esc_html__('У вас нет прав для выполнения этого действия.', 'vpwc-attributes'),
                esc_html__('Ошибка доступа', 'vpwc-attributes'),
                ['response' => 403]
            );
        }

        // Проверка nonce
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'vpwc_attr_save')) {
            wp_die(
                esc_html__('Ошибка проверки безопасности. Пожалуйста, обновите страницу и попробуйте снова.', 'vpwc-attributes'),
                esc_html__('Ошибка безопасности', 'vpwc-attributes'),
                ['response' => 403]
            );
        }

        // Проверка существования WooCommerce
        if (!function_exists('wc_get_attribute_taxonomies')) {
            wp_die(
                esc_html__('WooCommerce не установлен или не активирован.', 'vpwc-attributes'),
                esc_html__('Ошибка', 'vpwc-attributes'),
                ['response' => 500]
            );
        }

        $taxes = VPWC_Attributes_Settings::get_taxonomies();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $in = isset($_POST['attr']) && is_array($_POST['attr']) ? wp_unslash($_POST['attr']) : [];

        $out = [];
        foreach ($taxes as $tax => $meta) {
            $row = isset($in[$tax]) && is_array($in[$tax]) ? $in[$tax] : [];

            $out[$tax] = [
                'show_loop'   => !empty($row['show_loop']) ? 1 : 0,
                'show_single' => !empty($row['show_single']) ? 1 : 0,
                'show_filter' => !empty($row['show_filter']) ? 1 : 0,
                'order'       => isset($row['order']) ? absint($row['order']) : 100,
                'custom_label'=> isset($row['custom_label']) ? sanitize_text_field($row['custom_label']) : '',
                'unit'        => isset($row['unit']) ? sanitize_text_field($row['unit']) : '',
            ];
        }

        VPWC_Attributes_Settings::save($out);

        // Сохраняем лимиты с санитизацией
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (isset($_POST['loop_limit']) || isset($_POST['single_limit'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $loop_limit = isset($_POST['loop_limit']) ? absint($_POST['loop_limit']) : 3;
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $single_limit = isset($_POST['single_limit']) ? absint($_POST['single_limit']) : 3;

            // Ограничение диапазона
            $loop_limit = max(1, min(20, $loop_limit));
            $single_limit = max(1, min(20, $single_limit));

            VPWC_Attributes_Settings::save_limits([
                'loop_limit' => $loop_limit,
                'single_limit' => $single_limit,
            ]);
        }

        wp_safe_redirect(add_query_arg(['page' => 'vpwc-attrs-display', 'updated' => '1'], admin_url('admin.php')));
        exit;
    }

    /**
     * Admin page
     */
    public function admin_page() {
        // Проверка прав доступа
        if (!current_user_can('manage_woocommerce')) {
            wp_die(
                esc_html__('У вас нет прав для доступа к этой странице.', 'vpwc-attributes'),
                esc_html__('Ошибка доступа', 'vpwc-attributes'),
                ['response' => 403]
            );
        }

        // Проверка существования WooCommerce
        if (!function_exists('wc_get_attribute_taxonomies')) {
            echo '<div class="wrap"><h1>' . esc_html__('Атрибуты: вывод', 'vpwc-attributes') . '</h1>';
            echo '<div class="notice notice-error"><p>' . esc_html__('WooCommerce не установлен или не активирован.', 'vpwc-attributes') . '</p></div>';
            echo '</div>';
            return;
        }

        $taxes = VPWC_Attributes_Settings::get_taxonomies();
        $set = VPWC_Attributes_Settings::get();
        $limits = VPWC_Attributes_Settings::get_limits();

        echo '<div class="wrap"><h1>' . esc_html__('Атрибуты: вывод', 'vpwc-attributes') . '</h1>';

        // Безопасная проверка параметра updated
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $updated = isset($_GET['updated']) ? sanitize_text_field(wp_unslash($_GET['updated'])) : '';
        if ('1' === $updated) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Сохранено.', 'vpwc-attributes') . '</p></div>';
        }

        $this->render_limits_form($limits);
        $this->render_attributes_table($taxes, $set, $limits);
        $this->render_instructions();

        echo '</div>';
    }

    /**
     * Render limits form
     *
     * @param array $limits Limits array.
     */
    private function render_limits_form($limits) {
        echo '<div style="background: #fff; border: 1px solid #ccd0d4; padding: 15px; margin: 20px 0;">';
        echo '<h2 style="margin-top: 0;">' . esc_html__('Настройки количества атрибутов', 'vpwc-attributes') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display: inline-block;">';
        echo '<input type="hidden" name="action" value="vpwc_attr_save">';
        wp_nonce_field('vpwc_attr_save');
        echo '<table class="form-table">';
        echo '<tr>';
        echo '<th scope="row"><label for="loop_limit">' . esc_html__('Количество на листинге:', 'vpwc-attributes') . '</label></th>';
        echo '<td><input type="number" id="loop_limit" name="loop_limit" value="' . esc_attr($limits['loop_limit']) . '" min="1" max="20" style="width:80px"> <span class="description">' . esc_html__('Сколько атрибутов показывать в карточке товара на странице каталога', 'vpwc-attributes') . '</span></td>';
        echo '</tr>';
        echo '<tr>';
        echo '<th scope="row"><label for="single_limit">' . esc_html__('Количество на детальной:', 'vpwc-attributes') . '</label></th>';
        echo '<td><input type="number" id="single_limit" name="single_limit" value="' . esc_attr($limits['single_limit']) . '" min="1" max="20" style="width:80px"> <span class="description">' . esc_html__('Сколько атрибутов показывать на странице товара', 'vpwc-attributes') . '</span></td>';
        echo '</tr>';
        echo '</table>';
        echo '<p><button type="submit" class="button button-primary">' . esc_html__('Сохранить количество', 'vpwc-attributes') . '</button></p>';
        echo '</form>';
        echo '</div>';
    }

    /**
     * Render attributes table
     *
     * @param array $taxes Taxonomies array.
     * @param array $set Settings array.
     * @param array $limits Limits array.
     */
    private function render_attributes_table($taxes, $set, $limits) {
        echo '<p>' . esc_html__('Отметь, где показывать атрибут. В листинге будет выведено максимум', 'vpwc-attributes') . ' <b>' . esc_html($limits['loop_limit']) . '</b> ' . esc_html__('атрибутов, на детальной —', 'vpwc-attributes') . ' <b>' . esc_html($limits['single_limit']) . '</b> ' . esc_html__('атрибутов (по полю "Порядок").', 'vpwc-attributes') . '</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="vpwc_attr_save">';
        wp_nonce_field('vpwc_attr_save');

        echo '<table class="widefat striped">';
        echo '<thead><tr>
            <th>' . esc_html__('Атрибут', 'vpwc-attributes') . '</th>
            <th>' . esc_html__('Таксономия', 'vpwc-attributes') . '</th>
            <th style="width:110px">' . esc_html__('Листинг', 'vpwc-attributes') . '</th>
            <th style="width:110px">' . esc_html__('Детальная', 'vpwc-attributes') . '</th>
            <th style="width:110px">' . esc_html__('Фильтр', 'vpwc-attributes') . '</th>
            <th style="width:110px">' . esc_html__('Порядок', 'vpwc-attributes') . '</th>
            <th style="width:220px">' . esc_html__('Кастомный лейбл', 'vpwc-attributes') . '</th>
            <th style="width:120px">' . esc_html__('Ед. изм.', 'vpwc-attributes') . '</th>
        </tr></thead><tbody>';

        foreach ($taxes as $tax => $meta) {
            $row = isset($set[$tax]) ? $set[$tax] : [];
            $show_loop   = !empty($row['show_loop']);
            $show_single = !empty($row['show_single']);
            $show_filter = !empty($row['show_filter']);
            $order       = isset($row['order']) ? (int) $row['order'] : 100;
            $custom_label= isset($row['custom_label']) ? $row['custom_label'] : '';
            $unit        = isset($row['unit']) ? $row['unit'] : '';

            echo '<tr>';
            echo '<td><b>' . esc_html($meta['label']) . '</b></td>';
            echo '<td><code>' . esc_html($tax) . '</code></td>';

            echo '<td><label><input type="checkbox" name="attr[' . esc_attr($tax) . '][show_loop]" value="1" ' . checked($show_loop, true, false) . '> ' . esc_html__('да', 'vpwc-attributes') . '</label></td>';
            echo '<td><label><input type="checkbox" name="attr[' . esc_attr($tax) . '][show_single]" value="1" ' . checked($show_single, true, false) . '> ' . esc_html__('да', 'vpwc-attributes') . '</label></td>';
            echo '<td><label><input type="checkbox" name="attr[' . esc_attr($tax) . '][show_filter]" value="1" ' . checked($show_filter, true, false) . '> ' . esc_html__('да', 'vpwc-attributes') . '</label></td>';

            echo '<td><input type="number" name="attr[' . esc_attr($tax) . '][order]" value="' . esc_attr($order) . '" style="width:90px"></td>';
            echo '<td><input type="text" name="attr[' . esc_attr($tax) . '][custom_label]" value="' . esc_attr($custom_label) . '" style="width:100%"></td>';
            echo '<td><input type="text" name="attr[' . esc_attr($tax) . '][unit]" value="' . esc_attr($unit) . '" style="width:100px"></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';

        echo '<p><button class="button button-primary">' . esc_html__('Сохранить', 'vpwc-attributes') . '</button></p>';
        echo '</form>';
    }

    /**
     * Render instructions
     */
    private function render_instructions() {
        echo '<hr><h2>' . esc_html__('Фильтр', 'vpwc-attributes') . '</h2>';
        echo '<p>' . esc_html__('Чтобы вывести фильтры выбранных атрибутов в сайдбаре/странице — используй шорткод:', 'vpwc-attributes') . '</p>';
        echo '<p><code>[vpwc_attribute_filters]</code></p>';

        echo '<hr><h2>' . esc_html__('Примеры использования', 'vpwc-attributes') . '</h2>';
        echo '<div style="background: #f9f9f9; padding: 15px; border-left: 4px solid #2271b1; margin: 20px 0;">';
        echo '<h3 style="margin-top: 0;">1. ' . esc_html__('Вывод атрибутов в шаблоне темы (PHP)', 'vpwc-attributes') . '</h3>';
        echo '<p><strong>' . esc_html__('На листинге (в цикле товаров):', 'vpwc-attributes') . '</strong></p>';
        echo '<pre style="background: #fff; padding: 10px; border: 1px solid #ddd; overflow-x: auto;"><code>// В файле темы, например: woocommerce/content-product.php
global $product;
if (function_exists(\'vpwc_attr_pick\')) {
    $limits = vpwc_attr_limits_get();
    $attrs = vpwc_attr_pick(\'loop\', $limits[\'loop_limit\']);
    if ($attrs) {
        foreach ($attrs as $a) {
            $names = vpwc_attr_term_names($product->get_id(), $a[\'tax\']);
            if ($names) {
                $label = vpwc_attr_label($a[\'tax\'], $a[\'custom_label\']);
                $val = implode(\', \', $names);
                if (!empty($a[\'unit\'])) $val .= \' \' . $a[\'unit\'];
                echo \'&lt;div&gt;&lt;strong&gt;\' . esc_html($label) . \':&lt;/strong&gt; \' . esc_html($val) . \'&lt;/div&gt;\';
            }
        }
    }
}</code></pre>';

        echo '<p><strong>' . esc_html__('На детальной странице товара:', 'vpwc-attributes') . '</strong></p>';
        echo '<pre style="background: #fff; padding: 10px; border: 1px solid #ddd; overflow-x: auto;"><code>// В файле темы, например: woocommerce/single-product.php или content-single-product.php
global $product;
if (function_exists(\'vpwc_attr_pick\')) {
    $limits = vpwc_attr_limits_get();
    $attrs = vpwc_attr_pick(\'single\', $limits[\'single_limit\']);
    if ($attrs) {
        echo \'&lt;div class="product-attributes"&gt;\';
        foreach ($attrs as $a) {
            $names = vpwc_attr_term_names($product->get_id(), $a[\'tax\']);
            if ($names) {
                $label = vpwc_attr_label($a[\'tax\'], $a[\'custom_label\']);
                $val = implode(\', \', $names);
                if (!empty($a[\'unit\'])) $val .= \' \' . $a[\'unit\'];
                echo \'&lt;div class="attr-item"&gt;&lt;span class="attr-label"&gt;\' . esc_html($label) . \':&lt;/span&gt; \';
                echo \'&lt;span class="attr-value"&gt;\' . esc_html($val) . \'&lt;/span&gt;&lt;/div&gt;\';
            }
        }
        echo \'&lt;/div&gt;\';
    }
}</code></pre>';

        echo '<h3>2. ' . esc_html__('Вывод через хуки WordPress (автоматически)', 'vpwc-attributes') . '</h3>';
        echo '<p>' . esc_html__('Плагин автоматически выводит атрибуты через хуки:', 'vpwc-attributes') . '</p>';
        echo '<ul>';
        echo '<li><strong>' . esc_html__('Листинг:', 'vpwc-attributes') . '</strong> <code>woocommerce_after_shop_loop_item_title</code> (' . esc_html__('приоритет 15', 'vpwc-attributes') . ')</li>';
        echo '<li><strong>' . esc_html__('Детальная:', 'vpwc-attributes') . '</strong> <code>woocommerce_single_product_summary</code> (' . esc_html__('приоритет 25', 'vpwc-attributes') . ')</li>';
        echo '</ul>';
        echo '<p>' . esc_html__('Если нужно изменить место вывода, можно отключить стандартные хуки и добавить свои:', 'vpwc-attributes') . '</p>';
        echo '<pre style="background: #fff; padding: 10px; border: 1px solid #ddd; overflow-x: auto;"><code>// Отключить стандартный вывод
remove_action(\'woocommerce_after_shop_loop_item_title\', \'vpwc_attr_render_loop\', 15);
remove_action(\'woocommerce_single_product_summary\', \'vpwc_attr_render_single\', 25);

// Добавить свой вывод в нужном месте
add_action(\'woocommerce_shop_loop_item_title\', \'my_custom_attr_display\', 20);
function my_custom_attr_display() {
    // Ваш код вывода
}</code></pre>';

        echo '<h3>3. ' . esc_html__('Получить только значения атрибута (без HTML)', 'vpwc-attributes') . '</h3>';
        echo '<pre style="background: #fff; padding: 10px; border: 1px solid #ddd; overflow-x: auto;"><code>global $product;
$product_id = $product->get_id();
$taxonomy = \'pa_color\'; // например, цвет

$values = vpwc_attr_term_names($product_id, $taxonomy);
// Вернет массив: [\'Красный\', \'Синий\']</code></pre>';

        echo '<h3>4. ' . esc_html__('Стилизация вывода (CSS)', 'vpwc-attributes') . '</h3>';
        echo '<pre style="background: #fff; padding: 10px; border: 1px solid #ddd; overflow-x: auto;"><code>/* Стили для листинга */
.vpwc-attrs--loop {
    margin: 10px 0;
    font-size: 14px;
}
.vpwc-attrs--loop .vpwc-attr {
    margin: 5px 0;
}

/* Стили для детальной страницы */
.vpwc-attrs--single {
    margin: 20px 0;
    padding: 15px;
    background: #f9f9f9;
    border-radius: 4px;
}
.vpwc-attrs--single .vpwc-attr {
    margin: 8px 0;
    padding-bottom: 8px;
    border-bottom: 1px solid #eee;
}
.vpwc-attrs--single .vpwc-attr:last-child {
    border-bottom: none;
}</code></pre>';

        echo '</div>';

        echo '<hr><h2>' . esc_html__('Инструкция', 'vpwc-attributes') . '</h2>';
        echo '<div style="background: #fff; padding: 15px; border: 1px solid #ccd0d4; margin: 20px 0;">';
        echo '<ol style="line-height: 1.8;">';
        echo '<li><strong>' . esc_html__('Настройте количество:', 'vpwc-attributes') . '</strong> ' . esc_html__('Укажите, сколько атрибутов показывать на листинге и детальной странице (верхняя форма).', 'vpwc-attributes') . '</li>';
        echo '<li><strong>' . esc_html__('Выберите атрибуты:', 'vpwc-attributes') . '</strong> ' . esc_html__('Отметьте галочками, какие атрибуты показывать в листинге, на детальной странице и в фильтрах.', 'vpwc-attributes') . '</li>';
        echo '<li><strong>' . esc_html__('Установите порядок:', 'vpwc-attributes') . '</strong> ' . esc_html__('Задайте порядок сортировки атрибутов (меньше число = выше в списке). Атрибуты будут выводиться по возрастанию этого значения.', 'vpwc-attributes') . '</li>';
        echo '<li><strong>' . esc_html__('Кастомные лейблы:', 'vpwc-attributes') . '</strong> ' . esc_html__('Если нужно изменить название атрибута при выводе, укажите его в поле "Кастомный лейбл".', 'vpwc-attributes') . '</li>';
        echo '<li><strong>' . esc_html__('Единицы измерения:', 'vpwc-attributes') . '</strong> ' . esc_html__('Добавьте единицы измерения (например, "см", "кг"), которые будут автоматически добавляться к значениям.', 'vpwc-attributes') . '</li>';
        echo '<li><strong>' . esc_html__('Сохраните:', 'vpwc-attributes') . '</strong> ' . esc_html__('Нажмите кнопку "Сохранить" внизу таблицы.', 'vpwc-attributes') . '</li>';
        echo '</ol>';
        echo '<p><strong>' . esc_html__('Важно:', 'vpwc-attributes') . '</strong> ' . esc_html__('Атрибуты выводятся в порядке, указанном в поле "Порядок" (от меньшего к большему). Если у товара нет значения для атрибута, он не будет показан. На странице редактирования товара можно исключить определенные атрибуты из вывода для этого товара.', 'vpwc-attributes') . '</p>';
        echo '</div>';
    }

    /**
     * Add meta box for product attribute exclusions
     *
     * @param string $post_type Post type.
     */
    public function add_product_meta_box($post_type) {
        if ('product' !== $post_type) {
            return;
        }

        add_meta_box(
            'vpwc_attr_exclusions',
            __('Исключение атрибутов', 'vpwc-attributes'),
            [$this, 'render_product_meta_box'],
            'product',
            'side',
            'default'
        );
    }

    /**
     * Render product meta box
     *
     * @param WP_Post $post Post object.
     */
    public function render_product_meta_box($post) {
        wp_nonce_field('vpwc_attr_exclusions_save', 'vpwc_attr_exclusions_nonce');

        $excluded = get_post_meta($post->ID, '_vpwc_attr_excluded', true);
        if (!is_array($excluded)) {
            $excluded = [];
        }

        $selected_loop = get_post_meta($post->ID, '_vpwc_attr_selected_loop', true);
        if (!is_array($selected_loop)) {
            $selected_loop = [];
        }

        $selected_single = get_post_meta($post->ID, '_vpwc_attr_selected_single', true);
        if (!is_array($selected_single)) {
            $selected_single = [];
        }

        $set = VPWC_Attributes_Settings::get();
        $taxes = VPWC_Attributes_Settings::get_taxonomies();

        if (empty($set)) {
            echo '<p>' . esc_html__('Нет настроенных атрибутов для вывода.', 'vpwc-attributes') . '</p>';
            return;
        }

        // Получаем все доступные атрибуты
        $available_attrs = [];
        foreach ($taxes as $tax => $meta) {
            $available_attrs[$tax] = $meta['label'];
        }

        if (empty($available_attrs)) {
            echo '<p>' . esc_html__('Нет доступных атрибутов.', 'vpwc-attributes') . '</p>';
            return;
        }

        // Секция выбора атрибутов для вывода
        echo '<div style="margin-bottom: 20px; padding-bottom: 15px; border-bottom: 1px solid #ddd;">';
        echo '<h4 style="margin-top: 0;">' . esc_html__('Выбор атрибутов для вывода', 'vpwc-attributes') . '</h4>';
        echo '<p class="description" style="margin-bottom: 10px;">' . esc_html__('Если выбраны атрибуты здесь, они будут использоваться вместо настроек со страницы "Атрибуты: вывод".', 'vpwc-attributes') . '</p>';

        // Листинг
        echo '<div style="margin-bottom: 15px;">';
        echo '<strong>' . esc_html__('Для листинга:', 'vpwc-attributes') . '</strong>';
        echo '<div style="max-height: 150px; overflow-y: auto; margin-top: 5px; border: 1px solid #ddd; padding: 8px; background: #f9f9f9;">';
        foreach ($available_attrs as $tax => $label) {
            $checked = in_array($tax, $selected_loop, true) ? 'checked="checked"' : '';
            echo '<label style="display: block; margin-bottom: 5px;">';
            echo '<input type="checkbox" name="vpwc_attr_selected_loop[]" value="' . esc_attr($tax) . '" ' . $checked . '> ';
            echo esc_html($label);
            echo '</label>';
        }
        echo '</div>';
        echo '</div>';

        // Детальная страница
        echo '<div>';
        echo '<strong>' . esc_html__('Для детальной страницы:', 'vpwc-attributes') . '</strong>';
        echo '<div style="max-height: 150px; overflow-y: auto; margin-top: 5px; border: 1px solid #ddd; padding: 8px; background: #f9f9f9;">';
        foreach ($available_attrs as $tax => $label) {
            $checked = in_array($tax, $selected_single, true) ? 'checked="checked"' : '';
            echo '<label style="display: block; margin-bottom: 5px;">';
            echo '<input type="checkbox" name="vpwc_attr_selected_single[]" value="' . esc_attr($tax) . '" ' . $checked . '> ';
            echo esc_html($label);
            echo '</label>';
        }
        echo '</div>';
        echo '</div>';
        echo '</div>';

        // Секция исключения атрибутов
        echo '<div>';
        echo '<h4 style="margin-top: 0;">' . esc_html__('Исключение атрибутов', 'vpwc-attributes') . '</h4>';
        echo '<p class="description" style="margin-bottom: 10px;">' . esc_html__('Отметьте атрибуты, которые не нужно выводить для этого товара:', 'vpwc-attributes') . '</p>';

        echo '<div style="max-height: 200px; overflow-y: auto; border: 1px solid #ddd; padding: 8px; background: #f9f9f9;">';
        foreach ($available_attrs as $tax => $label) {
            $checked = in_array($tax, $excluded, true) ? 'checked="checked"' : '';
            echo '<label style="display: block; margin-bottom: 5px;">';
            echo '<input type="checkbox" name="vpwc_attr_excluded[]" value="' . esc_attr($tax) . '" ' . $checked . '> ';
            echo esc_html($label);
            echo '</label>';
        }
        echo '</div>';
        echo '<p class="description" style="margin-top: 10px;">' . esc_html__('Если атрибут исключен или его значение пустое, будет показан следующий по порядку сортировки.', 'vpwc-attributes') . '</p>';
        echo '</div>';
    }

    /**
     * Save product meta box
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post Post object.
     */
    public function save_product_meta_box($post_id, $post) {
        // Проверка прав доступа
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Проверка nonce
        if (!isset($_POST['vpwc_attr_exclusions_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vpwc_attr_exclusions_nonce'])), 'vpwc_attr_exclusions_save')) {
            return;
        }

        // Проверка автосохранения
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Проверка типа поста
        if ('product' !== $post->post_type) {
            return;
        }

        // Сохранение выбранных атрибутов для листинга
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (isset($_POST['vpwc_attr_selected_loop']) && is_array($_POST['vpwc_attr_selected_loop'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $selected_loop = array_map('sanitize_key', wp_unslash($_POST['vpwc_attr_selected_loop']));
            $selected_loop = array_filter($selected_loop); // Удаляем пустые значения
            if (!empty($selected_loop)) {
                update_post_meta($post_id, '_vpwc_attr_selected_loop', $selected_loop);
            } else {
                delete_post_meta($post_id, '_vpwc_attr_selected_loop');
            }
        } else {
            delete_post_meta($post_id, '_vpwc_attr_selected_loop');
        }

        // Сохранение выбранных атрибутов для детальной страницы
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (isset($_POST['vpwc_attr_selected_single']) && is_array($_POST['vpwc_attr_selected_single'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $selected_single = array_map('sanitize_key', wp_unslash($_POST['vpwc_attr_selected_single']));
            $selected_single = array_filter($selected_single); // Удаляем пустые значения
            if (!empty($selected_single)) {
                update_post_meta($post_id, '_vpwc_attr_selected_single', $selected_single);
            } else {
                delete_post_meta($post_id, '_vpwc_attr_selected_single');
            }
        } else {
            delete_post_meta($post_id, '_vpwc_attr_selected_single');
        }

        // Сохранение исключенных атрибутов
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (isset($_POST['vpwc_attr_excluded']) && is_array($_POST['vpwc_attr_excluded'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $excluded = array_map('sanitize_key', wp_unslash($_POST['vpwc_attr_excluded']));
            $excluded = array_filter($excluded); // Удаляем пустые значения
            if (!empty($excluded)) {
                update_post_meta($post_id, '_vpwc_attr_excluded', $excluded);
            } else {
                delete_post_meta($post_id, '_vpwc_attr_excluded');
            }
        } else {
            delete_post_meta($post_id, '_vpwc_attr_excluded');
        }
    }
}

