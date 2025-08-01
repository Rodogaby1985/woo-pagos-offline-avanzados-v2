<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * WPOA_Order_Handler
 *
 * Maneja la lógica de pedidos: asignación de cuenta, generación de link, caducidad.
 */
class WPOA_Order_Handler {

    public function __construct() {
        add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'assign_bank_account' ), 10, 2 );
        add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'display_payment_details_in_admin' ) );
        add_action( 'add_meta_boxes', array( $this, 'add_order_action_metabox' ) );
        add_action( 'admin_post_wpoa_manual_payment_cancel_order', array( $this, 'admin_cancel_order_action' ) );
    }

    /**
     * Asigna la cuenta bancaria al pedido.
     * Se ejecuta cuando el pedido es creado/actualizado en el checkout.
     */
    public function assign_bank_account( $order_id, $data ) {
        $order = wc_get_order( $order_id );

        // Solo procesar si el método de pago es el nuestro
        if ( $order->get_payment_method() !== 'wpoa_manual_payment' ) {
            return;
        }

        $order_total = (float) $order->get_total();
        $account_data = array();

        // Obtener datos de las cuentas configuradas
        $amount_threshold = floatval( get_option( 'wpoa_amount_threshold', 400000 ) ); // Obtener el monto límite configurable
        $account_1 = get_option( 'wpoa_bank_account_1', array() );
        $account_2 = get_option( 'wpoa_bank_account_2', array() );

        // Lógica de asignación de cuenta
        if ( $order_total < $amount_threshold ) { // Usar el monto límite configurable
            $account_data = $account_1;
            $assigned_account_id = 'account_1';
        } else {
            $account_data = $account_2;
            $assigned_account_id = 'account_2';
        }

        // Guardar en metadatos del pedido
        $order->update_meta_data( '_wpoa_assigned_bank_account', $account_data );
        $order->update_meta_data( '_wpoa_assigned_bank_account_id', $assigned_account_id ); // Para fácil referencia

        // Guardar fecha de caducidad si está habilitado
        if ( 'yes' === get_option( 'wpoa_link_expiration_enabled', 'no' ) ) {
            $expiration_hours = absint( get_option( 'wpoa_expiration_hours', 24 ) );
            $expiration_timestamp = strtotime( "+{$expiration_hours} hours", time() );
            $order->update_meta_data( '_wpoa_payment_link_expiration', $expiration_timestamp );
        }

        $order->save();
    }

    /**
     * Muestra los detalles de pago asignados en el panel de admin del pedido.
     */
    public function display_payment_details_in_admin( $order ) {
        // Solo mostrar si el método de pago es el nuestro
        if ( $order->get_payment_method() !== 'wpoa_manual_payment' ) {
            return;
        }

        $view_order_url = $order->get_view_order_url();
        $assigned_account = $order->get_meta( '_wpoa_assigned_bank_account' );
        $expiration_timestamp = $order->get_meta( '_wpoa_payment_link_expiration' );

        echo '<h3>' . esc_html__( 'Detalles de Pago Manual Avanzados', 'woo-pagos-offline-avanzados' ) . '</h3>';
        echo '<div class="address">';
        echo '<p><strong>' . esc_html__( 'Link de Pedido (WooCommerce):', 'woo-pagos-offline-avanzados' ) . '</strong> <a href="' . esc_url( $view_order_url ) . '" target="_blank">' . esc_html( $view_order_url ) . '</a></p>';

        if ( ! empty( $assigned_account ) ) {
            echo '<p><strong>' . esc_html__( 'Cuenta Asignada:', 'woo-pagos-offline-avanzados' ) . '</strong></p>';
            echo '<ul>';
            if ( ! empty( $assigned_account['titular'] ) ) { echo '<li>' . esc_html__( 'Titular:', 'woo-pagos-offline-avanzados' ) . ' ' . esc_html( $assigned_account['titular'] ) . '</li>'; }
            if ( ! empty( $assigned_account['banco'] ) ) { echo '<li>' . esc_html__( 'Banco:', 'woo-pagos-offline-avanzados' ) . ' ' . esc_html( $assigned_account['banco'] ) . '</li>'; }
            if ( ! empty( $assigned_account['alias'] ) ) { echo '<li>' . esc_html__( 'Alias/CVU:', 'woo-pagos-offline-avanzados' ) . ' ' . esc_html( $assigned_account['alias'] ) . '</li>'; }
            if ( ! empty( $assigned_account['cbu'] ) ) { echo '<li>' . esc_html__( 'CBU/Cuenta:', 'woo-pagos-offline-avanzados' ) . ' ' . esc_html( $assigned_account['cbu'] ) . '</li>'; }
            echo '</ul>';
        }

        if ( $expiration_timestamp && 'yes' === get_option( 'wpoa_link_expiration_enabled', 'no' ) ) {
            $expired_text = ( time() > $expiration_timestamp ) ? '<span style="color: red;">' . esc_html__( '(Caducado)', 'woo-pagos-offline-avanzados' ) . '</span>' : '';
            echo '<p><strong>' . esc_html__( 'Caducidad para el Pago:', 'woo-pagos-offline-avanzados' ) . '</strong> ' . esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $expiration_timestamp ) ) . ' ' . $expired_text . '</p>';
        }

        echo '</div>';
    }

    /**
     * Añade un metabox con acciones al lado del pedido en el admin.
     */
    public function add_order_action_metabox() {
        add_meta_box(
            'wpoa-manual-payment-actions',
            __( 'Acciones de Pago Manual Avanzadas', 'woo-pagos-offline-avanzados' ),
            array( $this, 'order_action_metabox_content' ),
            'shop_order',
            'side',
            'high'
        );
    }

    /**
     * Contenido del metabox de acciones.
     */
    public function order_action_metabox_content( $post ) {
        $order = wc_get_order( $post->ID );
        if ( $order->get_payment_method() !== 'wpoa_manual_payment' ) {
            echo '<p>' . esc_html__( 'No aplica para este método de pago.', 'woo-pagos-offline-avanzados' ) . '</p>';
            return;
        }

        $expiration_timestamp = $order->get_meta( '_wpoa_payment_link_expiration' );
        $is_expired = ( $expiration_timestamp && time() > $expiration_timestamp );

        // Mostrar el botón de cancelar solo si está habilitada la caducidad, ha expirado y el pedido está en estado "on-hold"
        if ( 'yes' === get_option( 'wpoa_link_expiration_enabled', 'no' ) && $is_expired && $order->get_status() === 'on-hold' ) {
            $cancel_url = wp_nonce_url(
                admin_url( 'admin-post.php?action=wpoa_manual_payment_cancel_order&order_id=' . $order->get_id() ),
                'wpoa_cancel_order_' . $order->get_id()
            );
            echo '<p><a href="' . esc_url( $cancel_url ) . '" class="button button-primary">' . esc_html__( 'Cancelar Pedido (Link Caducado)', 'woo-pagos-offline-avanzados' ) . '</a></p>';
        } else {
            echo '<p>' . esc_html__( 'Sin acciones automáticas disponibles por el momento para este pedido.', 'woo-pagos-offline-avanzados' ) . '</p>';
        }
    }

    /**
     * Maneja la acción de cancelar pedido desde el link del email/metabox.
     */
    public function admin_cancel_order_action() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'No tienes permisos para realizar esta acción.', 'woo-pagos-offline-avanzados' ) );
        }

        $order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
        $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( $_GET['_wpnonce'] ) : '';

        if ( ! $order_id || ! wp_verify_nonce( $nonce, 'wpoa_cancel_order_' . $order_id ) ) {
            wp_die( esc_html__( 'Acción inválida o nonce de seguridad expirado.', 'woo-pagos-offline-avanzados' ) );
        }

        $order = wc_get_order( $order_id );

        if ( ! $order || $order->get_payment_method() !== 'wpoa_manual_payment' ) {
            wp_die( esc_html__( 'Pedido no encontrado o método de pago incorrecto.', 'woo-pagos-offline-avanzados' ) );
        }

        // Si el pedido ya está en un estado final (completado, cancelado, etc.), no hacer nada.
        $status_to_cancel_from = apply_filters( 'wpoa_cancel_order_from_statuses', array( 'on-hold' ) );
        if ( ! in_array( $order->get_status(), $status_to_cancel_from ) ) {
            wc_add_notice( sprintf( __( 'El pedido #%d ya no puede ser cancelado por esta acción (estado actual: %s).', 'woo-pagos-offline-avanzados' ), $order_id, wc_get_order_status_name( $order->get_status() ) ), 'error' );
        } else {
            $order->update_status( 'cancelled', __( 'Pedido cancelado por acción manual del vendedor (link de pago caducado).', 'woo-pagos-offline-avanzados' ) );
            wc_add_notice( sprintf( __( 'Pedido #%d cancelado correctamente.', 'woo-pagos-offline-avanzados' ), $order_id ), 'success' );
        }


        // Redirigir al listado de pedidos
        wp_safe_redirect( admin_url( 'edit.php?post_type=shop_order' ) );
        exit;
    }


    /**
     * Verifica y notifica sobre pedidos caducados (para Cron Job).
     */
    public function check_and_notify_expired_orders() {
        if ( 'yes' !== get_option( 'wpoa_link_expiration_enabled', 'no' ) ) {
            return; // Funcionalidad de caducidad deshabilitada
        }

        $args = array(
            'post_type'      => 'shop_order',
            'post_status'    => 'wc-on-hold', // O el estado que uses para "pendiente de pago"
            'meta_query'     => array(
                'relation' => 'AND',
                array(
                    'key'     => '_wpoa_payment_link_expiration',
                    'value'   => time(),
                    'compare' => '<', // Expirado
                    'type'    => 'numeric'
                ),
                array(
                    'key'     => '_wpoa_assigned_bank_account_id', // Para asegurar que es nuestro método
                    'compare' => 'EXISTS'
                ),
                array( // Evitar notificar si ya fue notificado
                    'key'     => '_wpoa_expiration_notified',
                    'compare' => 'NOT EXISTS'
                )
            ),
            'posts_per_page' => 20, // Limitar para no sobrecargar
            'fields'         => 'ids' // Solo obtener IDs para eficiencia
        );

        $expired_orders = get_posts( $args );

        if ( empty( $expired_orders ) ) {
            return;
        }

        $admin_email = get_option( 'admin_email' );
        $site_name = get_bloginfo( 'name' );

        foreach ( $expired_orders as $order_id ) {
            $order = wc_get_order( $order_id );
            if ( ! $order ) continue;

            $order->update_meta_data( '_wpoa_expiration_notified', 'yes' ); // Marcar como notificado
            $order->save();

            $cancel_url = wp_nonce_url(
                admin_url( 'admin-post.php?action=wpoa_manual_payment_cancel_order&order_id=' . $order->get_id() ),
                'wpoa_cancel_order_' . $order->get_id()
            );

            $subject = sprintf( __( 'Alerta: Pedido #%d caducado en %s', 'woo-pagos-offline-avanzados' ), $order->get_id(), $site_name );
            $message = sprintf(
                __( "El link de pago para el pedido #%d ha caducado.\n\nMonto: %s\nCliente: %s %s\n\nPuedes ver el pedido aquí: %s\n\nPara cancelar el pedido directamente, haz clic aquí: %s\n\n", 'woo-pagos-offline-avanzados' ),
                $order->get_id(),
                $order->get_formatted_order_total(),
                $order->get_billing_first_name(),
                $order->get_billing_last_name(),
                admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' ),
                $cancel_url
            );

            wp_mail( $admin_email, $subject, $message );
        }
    }
}