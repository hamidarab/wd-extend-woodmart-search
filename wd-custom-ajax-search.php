<?php
/**
 * Plugin Name: WD Custom AJAX Search (Woodmart-like)
 * Description: شورتکد سرچ ایجکس مشابه وودمارت برای محصولات ووکامرس (عنوان + SKU + meta: english_name).
 * Version: 1.0.0
 * Author: Hamid Arab
 * Author Url: https://hamidarab.ir
 * Text Domain: wdcas
 */

if ( ! defined('ABSPATH') ) exit;

class WDCAS_Plugin {
    const ACTION = 'wdcas_search';
    const NONCE  = 'wdcas_nonce';
    const HANDLE = 'wdcas-assets';

    public function __construct() {
        add_shortcode('wd_ajax_search', [$this, 'shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
        add_action('wp_ajax_' . self::ACTION, [$this, 'ajax_search']);
        add_action('wp_ajax_nopriv_' . self::ACTION, [$this, 'ajax_search']);
    }

    public function register_assets() {
        wp_register_style(self::HANDLE, plugins_url('assets/wdcas.css', __FILE__), [], '1.0.0');
        wp_register_script(self::HANDLE, plugins_url('assets/wdcas.js', __FILE__), ['jquery'], '1.0.0', true);
        wp_localize_script(self::HANDLE, 'WDCAS', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce(self::NONCE),
            'action'   => self::ACTION,
            'i18n'     => [
                'nores' => __('No results', 'wdcas'),
                'error' => __('Search error', 'wdcas'),
            ],
        ]);
    }

    public function shortcode($atts) {
        $a = shortcode_atts([
            'placeholder'          => 'جستجوی محصولات',
            'count'                => 10,      // data-count
            'min_symbols'          => 3,       // data-symbols_count
            'show_thumbnail'       => 1,       // data-thumbnail (1/0)
            'show_price'           => 1,       // data-price (1/0)
            'post_type'            => 'product', // data-post_type
            'include_cat_search'   => 'no',    // data-include_cat_search
            'sku'                  => 1,       // data-sku (1/0) - فقط برای UI؛ بک‌اند مستقل کار می‌کند
            'english_meta_key'     => 'english_name', // فیلد متا برای نام انگلیسی
            'btn_text'             => 'جستجو',
            'wrap_extra_class'     => '',      // کلاس اضافی برای div بیرونی
            'input_name'           => 's',
        ], $atts, 'wd_ajax_search');

        // enqueue
        wp_enqueue_style(self::HANDLE);
        wp_enqueue_script(self::HANDLE);

        // رندر مارک‌آپ با کلاس‌ها و data-attributes مشابه وودمارت
        ob_start(); ?>
<div class="wd-search-form wd-header-search-form wd-display-form <?php echo esc_attr($a['wrap_extra_class']); ?>">
  <form role="search" method="get"
        class="searchform wd-style-default wdcas-form"
        action="<?php echo esc_url(home_url('/')); ?>"
        data-thumbnail="<?php echo (int)$a['show_thumbnail']; ?>"
        data-price="<?php echo (int)$a['show_price']; ?>"
        data-post_type="<?php echo esc_attr($a['post_type']); ?>"
        data-count="<?php echo (int)$a['count']; ?>"
        data-sku="<?php echo (int)$a['sku']; ?>"
        data-symbols_count="<?php echo (int)$a['min_symbols']; ?>"
        data-include_cat_search="<?php echo esc_attr($a['include_cat_search']); ?>"
        autocomplete="off">
      <input type="text" class="s wdcas-input"
             placeholder="<?php echo esc_attr($a['placeholder']); ?>"
             value="" name="<?php echo esc_attr($a['input_name']); ?>"
             aria-label="<?php echo esc_attr($a['btn_text']); ?>"
             title="<?php echo esc_attr($a['placeholder']); ?>"
             required autocomplete="off">
      <?php if ( $a['post_type'] ) : ?>
        <input type="hidden" name="post_type" value="<?php echo esc_attr($a['post_type']); ?>">
      <?php endif; ?>

      <input type="hidden" class="wdcas-english-meta" value="<?php echo esc_attr($a['english_meta_key']); ?>" />
      <span class="wd-clear-search wd-hide"></span>
      <button type="submit" class="searchsubmit">
        <span><?php echo esc_html($a['btn_text']); ?></span>
      </button>
  </form>

  <div class="wd-search-results-wrapper">
    <div class="wd-search-results wd-dropdown-results wd-dropdown wd-scroll">
      <div class="wd-scroll-content">
        <div class="wd-search-suggestions" style="position:absolute; display:none; max-height:300px; z-index:9999;"></div>
      </div>
    </div>
  </div>
</div>
<?php
        return ob_get_clean();
    }

    public function ajax_search() {
        // check_ajax_referer(self::NONCE, 'nonce');
    
        $q        = isset($_POST['q']) ? sanitize_text_field(wp_unslash($_POST['q'])) : '';
        $limit    = isset($_POST['limit']) ? max(1, (int)$_POST['limit']) : 10;
        $pt       = isset($_POST['post_type']) ? sanitize_key($_POST['post_type']) : 'product';
        $show_img = ! empty($_POST['thumbnail']);
        $show_price = ! empty($_POST['price']);
        $en_meta  = isset($_POST['english_meta']) ? sanitize_key($_POST['english_meta']) : 'english_name';
    
        if ( empty($q) || mb_strlen($q) < 2 || $pt !== 'product' || ! class_exists('WooCommerce') ) {
            wp_send_json_success(['html' => $this->render_list([], $q, $pt, $show_img, $show_price)]);
        }
    
        // جمع‌آوری IDها: SKU -> Title -> english_meta
        $ids = [];
    
        $sku_ids = get_posts([
            'post_type'      => ['product','product_variation'],
            'post_status'    => 'publish',
            'fields'         => 'ids',
            'posts_per_page' => $limit,
            'meta_query'     => [[
                'key'     => '_sku',
                'value'   => $q,
                'compare' => 'LIKE',
            ]],
        ]);
        $ids = array_merge($ids, $sku_ids);
    
        $title_q = new WP_Query([
            'post_type'      => 'product',
            'post_status'    => 'publish',
            's'              => $q,
            'fields'         => 'ids',
            'posts_per_page' => $limit,
            'orderby'        => 'relevance',
        ]);
        $ids = array_merge($ids, $title_q->posts);
    
        if ( $en_meta ) {
            $meta_ids = get_posts([
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'fields'         => 'ids',
                'posts_per_page' => $limit,
                'meta_query'     => [[
                    'key'     => $en_meta,
                    'value'   => $q,
                    'compare' => 'LIKE',
                ]],
            ]);
            $ids = array_merge($ids, $meta_ids);
        }
    
        $ids = array_values(array_unique($ids));
        if ( count($ids) > $limit ) $ids = array_slice($ids, 0, $limit);
    
        // ساخت آرایه‌ی آیتم‌ها برای رندر لیست
        $items = [];
        foreach ( $ids as $id ) {
            $p = wc_get_product($id);
            if ( ! $p ) continue;
            if ( $p->is_type('variation') ) {
                $parent_id = $p->get_parent_id();
                if ( $parent_id ) $p = wc_get_product($parent_id);
            }
            $pid   = $p->get_id();
            $items[] = [
                'id'    => $pid,
                'title' => html_entity_decode(get_the_title($pid), ENT_QUOTES, 'UTF-8'),
                'url'   => get_permalink($pid),
                'img'   => $show_img ? ( get_the_post_thumbnail_url($pid, 'woocommerce_thumbnail') ?: wc_placeholder_img_src() ) : '',
                'price' => $show_price ? $this->format_suggestion_price($p) : '',
                'sku'   => $p->get_sku(),
            ];
        }
    
        $html = $this->render_list($items, $q, $pt, $show_img, $show_price);
        wp_send_json_success(['html' => $html]);
    }
    
    private function render_list(array $items, $q, $post_type, $show_img, $show_price) {
        // لیست شبیه وودمارت: UL/LI + فوتر با «مشاهده همه نتایج»
        $out  = '<div class="wd-results-inner">';
        if ( empty($items) ) {
            $out .= '<div class="wd-empty">'.esc_html__('No results', 'wdcas').'</div>';
        } else {
            $out .= '<ul class="wd-results-list" role="listbox">';
            foreach ( $items as $i => $it ) {
                $out .= '<li class="wd-suggest-item" role="option" data-index="'.esc_attr($i).'">';
                $out .=   '<a class="wd-suggest-link" href="'.esc_url($it['url']).'">';
                if ( $show_img && ! empty($it['img']) ) {
                    $out .=   '<span class="wd-thumb"><img src="'.esc_url($it['img']).'" alt="'.esc_attr($it['title']).'"></span>';
                }
                $out .=     '<span class="wd-meta">';
                $out .=       '<span class="wd-title">'.esc_html($it['title']).'</span>';
                if ( ! empty($it['sku']) ) {
                    $out .=     '<span class="wd-sku">SKU: '.esc_html($it['sku']).'</span>';
                }
                if ( ! empty($it['price']) ) {
                    $out .=     '<span class="wd-price">'.wp_kses_post($it['price']).'</span>';
                }
                $out .=     '</span>';
                $out .=   '</a>';
                $out .= '</li>';
            }
            $out .= '</ul>';
        }
    
        // لینک مشاهده همه نتایج
        $search_url = add_query_arg([
            's'         => $q,
            'post_type' => $post_type,
        ], home_url('/'));
    
        $out .= '<div class="wd-results-footer">'
              .   '<a class="wd-view-all" href="'.esc_url($search_url).'">'
              .     sprintf( esc_html__('مشاهده همه نتایج برای "%s"', 'wdcas'), esc_html($q) )
              .   '</a>'
              . '</div>';
    
        $out .= '</div>';
        return $out;
    }

    private function render_empty() {
        return '<div class="wd-empty">'.esc_html__('No results', 'wdcas').'</div>';
    }

    /**
     * Build a clean price HTML snippet for suggestions.
     *
     * @param WC_Product $product
     */
    private function format_suggestion_price( $product ) {
        if ( ! $product || ! class_exists('WC_Product') || ! is_a( $product, 'WC_Product' ) ) {
            return '';
        }

        if ( $product->is_type('variable') ) {
            return $this->format_variable_price($product);
        }

        $raw_price = $product->get_price();
        if ( '' === $raw_price ) {
            return '';
        }

        $current_price = wc_price( wc_get_price_to_display( $product ) );
        $regular_price = $product->get_regular_price();
        $sale_price    = $product->get_sale_price();

        if (
            $product->is_on_sale()
            && '' !== $regular_price
            && '' !== $sale_price
            && (float) $sale_price < (float) $regular_price
        ) {
            $regular_display = wc_price( wc_get_price_to_display( $product, ['price' => $regular_price] ) );
            $sale_display    = wc_price( wc_get_price_to_display( $product, ['price' => $sale_price] ) );

            return sprintf(
                '<del class="wd-price-old">%s</del><span class="wd-price-sep">&ndash;</span><ins class="wd-price-current">%s</ins>',
                $regular_display,
                $sale_display
            );
        }

        return sprintf('<span class="wd-price-single">%s</span>', $current_price);
    }

    /**
     * Format price ranges for variable products.
     *
     * @param WC_Product_Variable $product
     */
    private function format_variable_price( $product ) {
        if ( ! class_exists('WC_Product_Variable') || ! is_a( $product, 'WC_Product_Variable' ) ) {
            return '';
        }

        $min_price = $product->get_variation_price('min', true);
        $max_price = $product->get_variation_price('max', true);

        if ( '' === $min_price ) {
            return '';
        }

        $range_html = $this->format_price_range_html( $min_price, $max_price );

        if ( $product->is_on_sale() ) {
            $min_regular = $product->get_variation_regular_price('min', true);
            $max_regular = $product->get_variation_regular_price('max', true);

            if ( '' !== $min_regular && (float) $min_regular > (float) $min_price ) {
                $regular_html = $this->format_price_range_html( $min_regular, $max_regular ?: $min_regular );

                if ( $regular_html ) {
                    return sprintf(
                        '<del class="wd-price-old">%s</del><span class="wd-price-sep">&ndash;</span><ins class="wd-price-current">%s</ins>',
                        $regular_html,
                        $range_html
                    );
                }
            }
        }

        return sprintf('<span class="wd-price-range">%s</span>', $range_html);
    }

    private function format_price_range_html( $min, $max ) {
        $min = (float) $min;
        $max = ( '' === $max ) ? $min : (float) $max;

        $min_display = wc_price( $min );
        $max_display = wc_price( $max );

        if ( abs( $min - $max ) < pow( 10, - wc_get_price_decimals() ) ) {
            return $min_display;
        }

        return wc_format_price_range( $min_display, $max_display );
    }
}
new WDCAS_Plugin();

// جستجوی عادی فرانت‌اند را هم به SKU و english_name گسترش بده
add_filter('posts_search', function($search, $wp_query){
    if ( is_admin() ) return $search;
    if ( ! $wp_query->is_search() ) return $search;

    // فقط برای محصولات
    $pt = (array) $wp_query->get('post_type');
    if ( empty($pt) ) $pt = ['post'];
    if ( ! in_array('product', $pt, true) ) return $search;

    $s = $wp_query->get('s');
    if ( ! $s ) return $search;

    global $wpdb;
    $like = '%' . $wpdb->esc_like($s) . '%';

    $extra = $wpdb->prepare(
        " OR EXISTS (
            SELECT 1 FROM {$wpdb->postmeta} pm
            WHERE pm.post_id = {$wpdb->posts}.ID
              AND pm.meta_key IN (%s, %s)
              AND pm.meta_value LIKE %s
        )",
        'english_name',
        '_sku',
        $like
    );

    if ( $search ) {
        $search = preg_replace('/\)\s*\)\s*$/', $extra . '))', $search, 1);
    }
    return $search;
}, 10, 2);
