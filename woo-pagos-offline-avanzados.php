<?php
/**
 * Plugin Name: Woo Pagos Offline Avanzados
 * Plugin URI:  https://frankielenceriamayorista.com
 * Description: Sistema de cobro manual con lógica de cuentas bancarias variables y link de pago único para WooCommerce.
 * Version:     1.1.2
 * Author:      Tu Nombre
 * Author URI:  https://frankielenceriamayorista.com
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: woo-pagos-offline-avanzados
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Define constantes
define( 'WPOA_PAGOS_OFFLINE_AVANZADOS_VERSION', '1.1.2' ); // Versión actualizada
define( 'WPOA_PAGOS_OFFLINE_AVANZADOS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPOA_PAGOS_OFFLINE_AVANZADOS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Clase principal del plugin.
 */
class WPOA_Pagos_Offline_Avanzados {

    public function __construct() {
        // Inicializar funcionalidades después de que todos los plugins estén cargados
        add_action( 'plugins_loaded', array( $this, 'init_plugin' ) );
    }

    /**
     * Inicializa las clases y funcionalidades del plugin.
     */
    public function init_plugin() {
        // Verificar si WooCommerce está activo
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
            return;
        }

        // Cargar y requerir las clases NECESARIAS DESPUÉS de que WooCommerce esté disponible.
        require_once WPOA_PAGOS_OFFLINE_AVANZADOS_PLUGIN_DIR . 'includes/class-wpoa-payment-gateway.php';
        require_once WPOA_PAGOS_OFFLINE_AVANZADOS_PLUGIN_DIR . 'includes/class-wpoa-admin-settings.php';
        require_once WPOA_PAGOS_OFFLINE_AVANZADOS_PLUGIN_DIR . 'includes/class-wpoa-order-handler.php';
        require_once WPOA_PAGOS_OFFLINE_AVANZADOS_PLUGIN_DIR . 'includes/class-wpoa-thankyou-page.php';
        require_once WPOA_PAGOS_OFFLINE_AVANZADOS_PLUGIN_DIR . 'includes/class-wpoa-email-handler.php';
        
        // Registrar la pasarela de pago
        add_filter( 'woocommerce_payment_gateways', array( $this, 'add_wpoa_payment_gateway' ) );

        // Inicializar las demás clases (instanciar los objetos)
        new WPOA_Admin_Settings();
        new WPOA_Order_Handler();
        new WPOA_Thankyou_Page();
        new WPOA_Email_Handler();

        // Registrar scripts y estilos
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
    }

    /**
     * Añade la pasarela de pago personalizada.
     */
    public function add_wpoa_payment_gateway( $gateways ) {
        $gateways[] = 'WPOA_Payment_Gateway';
        return $gateways;
    }

    /**
     * Muestra aviso si WooCommerce no está activo.
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php esc_html_e( 'Woo Pagos Offline Avanzados requiere que WooCommerce esté instalado y activo.', 'woo-pagos-offline-avanzados' ); ?></p>
        </div>
        <?php
    }

    /**
     * Carga los assets (CSS/JS).
     */
    public function enqueue_assets() {
        wp_register_style( 'wpoa-pagos-offline-avanzados-css', WPOA_PAGOS_OFFLINE_AVANZADOS_PLUGIN_URL . 'assets/css/wpoa-pagos.css', array(), WPOA_PAGOS_OFFLINE_AVANZADOS_VERSION );
        wp_register_script( 'wpoa-pagos-offline-avanzados-js', WPOA_PAGOS_OFFLINE_AVANZADOS_PLUGIN_URL . 'assets/js/wpoa-pagos.js', array( 'jquery' ), WPOA_PAGOS_OFFLINE_AVANZADOS_VERSION, true );

        // Cargar assets solo en la página de agradecimiento y en "Ver Pedido"
        if ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'view-order' ) ) {
            wp_enqueue_style( 'wpoa-pagos-offline-avanzados-css' );
            wp_enqueue_script( 'wpoa-pagos-offline-avanzados-js' );
        }
    }

    /**
     * Determina la URL base de WhatsApp según el dispositivo y la configuración.
     * Esta función auxiliar es estática para poder llamarla desde otras clases.
     *
     * @param string $phone_number Número de teléfono de WhatsApp.
     * @param string $message Mensaje a codificar (ya debe tener saltos de línea \n o \r\n).
     * @return string URL completa de WhatsApp.
     */
    public static function wpoa_get_whatsapp_url( $phone_number, $message ) {
        $user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

        $mobile_base_option = get_option( 'wpoa_whatsapp_base_url_mobile', 'api' ); // 'api' o 'protocol'
        $desktop_base_option = get_option( 'wpoa_whatsapp_base_url_desktop', 'web' ); // 'web', 'api' o 'protocol'

        $base_url = '';

        // Priorizar la opción de escritorio si estamos en un dispositivo no-móvil
        if ( !wp_is_mobile() ) { // Si no es un dispositivo móvil (usamos la detección de WP)
            if ( $desktop_base_option === 'web' ) {
                $base_url = 'https://web.whatsapp.com/send?'; // Forzar WhatsApp Web si está seleccionado
            } elseif ( $desktop_base_option === 'api' ) {
                $base_url = 'https://api.whatsapp.com/send?';
            } elseif ( $desktop_base_option === 'protocol' ) {
                $base_url = 'whatsapp://send?';
            } else { // Fallback (debería ser web por defecto)
                 $base_url = 'https://web.whatsapp.com/send?';
            }
        } else { // Es un dispositivo móvil (o wp_is_mobile() lo detecta así)
            if ( $mobile_base_option === 'protocol' ) {
                $base_url = 'whatsapp://send?';
            } else { // 'api' (por defecto)
                $base_url = 'https://api.whatsapp.com/send?';
            }
        }
        
        $encoded_phone = urlencode( $phone_number );
        // Usar rawurlencode para que los \n se conviertan a %0A y \r a %0D correctamente
        $encoded_message = rawurlencode( $message ); 
        
        return $base_url . 'phone=' . $encoded_phone . '&text=' . $encoded_message;
    }

    /**
     * Genera el contenido del mensaje de WhatsApp.
     * Centralizado aquí para ser usado por ThankYou y Email handlers.
     *
     * @param WC_Order $order El objeto de pedido.
     * @param string $context El contexto de donde se llama (ej. 'thankyou', 'email', 'view_order').
     * @return string El mensaje de WhatsApp sin URL-encode (se codifica más tarde).
     */
    public static function generate_whatsapp_raw_message( $order, $context = 'general' ) {
        $whatsapp_message = ""; // Concatenaremos directamente la cadena
        $view_order_link = $order->get_view_order_url();

        // Primera línea del mensaje
        $whatsapp_message .= "Hola solicito el envio de";
        $whatsapp_message .= "\r\n\r\n"; // Doble salto de línea (CRLF)

        // Solicitud N°
        $whatsapp_message .= "*Solicitud n°*: #" . $order->get_id();
        $whatsapp_message .= "\r\n\r\n"; // Doble salto de línea (CRLF)
        
        // Detalles de Productos
        foreach ( $order->get_items() as $item_id => $item ) {
            $product_name = html_entity_decode(wp_strip_all_tags( $item->get_name() ), ENT_QUOTES, 'UTF-8');
            $quantity = $item->get_quantity();
            $whatsapp_message .= sprintf( "%dx - *%s*", $quantity, $product_name );
            $whatsapp_message .= "\r\n"; // Salto de línea después del nombre del producto

            $product = $item->get_product();
            if ($product) {
                if ($product->is_type('variation')) {
                    $variation_attributes = $product->get_variation_attributes();
                    foreach ($variation_attributes as $attribute_name => $attribute_value) {
                        $taxonomy_name = str_replace('attribute_', '', $attribute_name);
                        $attribute_label = html_entity_decode(wp_strip_all_tags( wc_attribute_label($taxonomy_name, $product) ), ENT_QUOTES, 'UTF-8');
                        $cleaned_attribute_value = html_entity_decode(wp_strip_all_tags( $attribute_value ), ENT_QUOTES, 'UTF-8');
                        $whatsapp_message .= "     - ```" . $attribute_label . ":``` ```" . $cleaned_attribute_value . "```";
                        $whatsapp_message .= "\r\n"; // Salto de línea después de cada atributo
                    }
                }
                $formatted_meta_data = $item->get_formatted_meta_data('_', true);
                foreach ( $formatted_meta_data as $meta ) {
                    if ( ! empty( $meta->value ) && ! str_starts_with($meta->key, '_') && ! str_starts_with($meta->key, 'attribute_pa_') ) {
                        $cleaned_meta_value = html_entity_decode(wp_strip_all_tags( $meta->display_value ), ENT_QUOTES, 'UTF-8');
                        $whatsapp_message .= "     - ```" . html_entity_decode(wp_strip_all_tags($meta->display_key), ENT_QUOTES, 'UTF-8') . ":``` ```" . $cleaned_meta_value . "```";
                        $whatsapp_message .= "\r\n"; // Salto de línea después de cada meta
                    }
                }
            }
            $whatsapp_message .= "\r\n"; // Salto de línea adicional después de cada ítem de producto (como en el ejemplo)
        }

        // Total
        $whatsapp_message .= "*Total:*" . "\r\n";
        $whatsapp_message .= html_entity_decode(wp_strip_all_tags($order->get_formatted_order_total()), ENT_QUOTES, 'UTF-8');
        $whatsapp_message .= "\r\n\r\n"; // Doble salto de línea

        // Forma de Pago
        $whatsapp_message .= "*Forma de pago:*" . "\r\n";
        $whatsapp_message .= html_entity_decode(wp_strip_all_tags($order->get_payment_method_title()), ENT_QUOTES, 'UTF-8');
        $whatsapp_message .= "\r\n\r\n"; // Doble salto de línea

        // Detalles de Cliente
        $whatsapp_message .= "*Detalles de cliente*" . "\r\n";
        $whatsapp_message .= html_entity_decode(wp_strip_all_tags($order->get_billing_first_name() . " " . $order->get_billing_last_name()), ENT_QUOTES, 'UTF-8') . ( ! empty( $order->get_billing_company() ) ? ' ' . html_entity_decode(wp_strip_all_tags($order->get_billing_company()), ENT_QUOTES, 'UTF-8') : '' );
        $whatsapp_message .= "\r\n";
        
        // --- Adaptación para DNI ---
        $dni_value = $order->get_meta('_billing_dni_field_name'); // Asume que esta es tu meta-key para DNI
        if ( empty($dni_value) && method_exists($order, 'get_billing_vat_id') && !empty($order->get_billing_vat_id()) ) {
            $dni_value = $order->get_billing_vat_id();
        }
        if ( ! empty( $dni_value ) ) {
            $whatsapp_message .= "DNI: " . html_entity_decode(wp_strip_all_tags($dni_value), ENT_QUOTES, 'UTF-8') . "\r\n";
        }
        // --- Fin Adaptación para DNI ---

        // Dirección de Facturación
        $billing_address_parts = array_filter([
            html_entity_decode(wp_strip_all_tags($order->get_billing_address_1()), ENT_QUOTES, 'UTF-8'),
            html_entity_decode(wp_strip_all_tags($order->get_billing_address_2()), ENT_QUOTES, 'UTF-8'),
            html_entity_decode(wp_strip_all_tags($order->get_billing_city()), ENT_QUOTES, 'UTF-8'),
            html_entity_decode(wp_strip_all_tags($order->get_billing_state()), ENT_QUOTES, 'UTF-8'), // Provincia
            html_entity_decode(wp_strip_all_tags($order->get_billing_postcode()), ENT_QUOTES, 'UTF-8')
        ]);
        $whatsapp_message .= implode("\r\n", $billing_address_parts); // Usar \r\n para saltos de línea en WhatsApp
        $whatsapp_message .= "\r\n";

        $whatsapp_message .= html_entity_decode(wp_strip_all_tags($order->get_billing_phone()), ENT_QUOTES, 'UTF-8');
        $whatsapp_message .= "\r\n";
        $whatsapp_message .= html_entity_decode(wp_strip_all_tags($order->get_billing_email()), ENT_QUOTES, 'UTF-8');
        $whatsapp_message .= "\r\n\r\n"; // Doble salto de línea

        // Detalles de Envío (si aplica)
        $shipping_methods = $order->get_shipping_methods();
        if ( ! empty( $shipping_methods ) ) {
            $whatsapp_message .= "*Envío:*" . "\r\n";
            foreach ( $shipping_methods as $shipping_method ) {
                $shipping_method_name = html_entity_decode(wp_strip_all_tags( $shipping_method->get_name() ), ENT_QUOTES, 'UTF-8');
                $shipping_cost = html_entity_decode(wp_strip_all_tags(wc_price( $shipping_method->get_total(), array( 'currency' => $order->get_currency() ) )), ENT_QUOTES, 'UTF-8');
                $whatsapp_message .= $shipping_method_name . " - " . $shipping_cost;
                $whatsapp_message .= "\r\n";
            }
            $shipping_address_1 = $order->get_shipping_address_1();
            $billing_address_1 = $order->get_billing_address_1();
            
            if ( $shipping_address_1 !== $billing_address_1 || !empty($order->get_shipping_address_2()) || !empty($order->get_shipping_city()) || !empty($order->get_shipping_state()) ) {
                 $whatsapp_message .= "-----------"; // Separador
                 $shipping_address_parts = array_filter([
                    html_entity_decode(wp_strip_all_tags($order->get_shipping_address_1()), ENT_QUOTES, 'UTF-8'),
                    html_entity_decode(wp_strip_all_tags($order->get_shipping_address_2()), ENT_QUOTES, 'UTF-8'),
                    html_entity_decode(wp_strip_all_tags($order->get_shipping_city()), ENT_QUOTES, 'UTF-8'),
                    html_entity_decode(wp_strip_all_tags($order->get_shipping_state()), ENT_QUOTES, 'UTF-8'),
                    html_entity_decode(wp_strip_all_tags($order->get_shipping_postcode()), ENT_QUOTES, 'UTF-8')
                 ]);
                 $whatsapp_message .= implode("\r\n", $shipping_address_parts);
                 $whatsapp_message .= "\r\n"; // Salto de línea
            }
        }

        // Total Final
        $whatsapp_message .= "*Total Final*: " . html_entity_decode(wp_strip_all_tags($order->get_formatted_order_total()), ENT_QUOTES, 'UTF-8');
        $whatsapp_message .= "\r\n\r\n"; // Doble salto de línea

        // Link de Ver Pedido
        $whatsapp_message .= "*View Order*:" . "\r\n"; // Nombre de etiqueta consistente con el ejemplo de OneClick
        $whatsapp_message .= $view_order_link;
        $whatsapp_message .= "\r\n\r\n"; // Doble salto de línea

        $whatsapp_message .= "Gracias!" . "\r\n"; // Cambiado a 'Gracias!' sin ¡ para coincidir con el ejemplo.
        $whatsapp_message .= "\r\n"; // Línea en blanco
        $whatsapp_message .= "(" . date_i18n( 'F j, Y - g:i A', current_time( 'timestamp' ) ) . ")";

        return $whatsapp_message;
    }

}

// Inicializar el plugin
new WPOA_Pagos_Offline_Avanzados();

// Para la funcionalidad de cron job (caducidad)
register_activation_hook( __FILE__, 'wpoa_pagos_offline_avanzados_activate' );
register_deactivation_hook( __FILE__, 'wpoa_pagos_offline_avanzados_deactivate' );

function wpoa_pagos_offline_avanzados_activate() {
    if ( ! wp_next_scheduled( 'wpoa_check_expired_orders' ) ) {
        wp_schedule_event( time(), 'hourly', 'wpoa_check_expired_orders' );
    }
}

function wpoa_pagos_offline_avanzados_deactivate() {
    wp_clear_scheduled_hook( 'wpoa_check_expired_orders' );
}

add_action( 'wpoa_check_expired_orders', 'wpoa_process_expired_orders' );

function wpoa_process_expired_orders() {
    $order_handler = new WPOA_Order_Handler();
    $order_handler->check_and_notify_expired_orders();
}