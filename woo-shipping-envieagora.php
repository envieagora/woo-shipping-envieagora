<?php
/**
 * Plugin Name: WooCommerce ENVIE AGORA Shipping
 * Plugin URI : https://github.com/envieagora/woo-shipping-envieagora
 * Description: Integração de cotação de frete da ENVIE AGORA.
 * Version: 1.0.3
 * Author: Equipe ENVIE AGORA
 * Author URI: https://envieagora.com.br
 * Requires PHP: 7.4
 */

// Segurança: Impede acesso direto ao arquivo
if (!defined('ABSPATH')) {
    exit;
}

function load_helper()
{
    if (!class_exists('Envie_Agora_Api_Helper')) {
        require_once plugin_dir_path(__FILE__) . 'includes/class-envie-agora-api-helper.php';
    }
}

/**
 * Inicializa o método de entrega após o WooCommerce carregar
 */

add_action('woocommerce_shipping_init', 'envie_agora_init_shipping');

function envie_agora_init_shipping()
{
    load_helper();

    if (!class_exists('Envie_Agora_Label_Manager')) {
        require_once plugin_dir_path(__FILE__) . 'includes/class-envie-agora-label.php';
    }
}

add_action('woocommerce_loaded', 'envie_agora_init_admin_features');

function envie_agora_init_admin_features()
{
    if (!is_admin())
        return;

    load_helper();

    if (!class_exists('Envie_Agora_Label_Manager')) {
        require_once plugin_dir_path(__FILE__) . 'includes/class-envie-agora-label.php';
    }

    new Envie_Agora_Label_Manager();
}

/**
 * Adiciona o método da ENVIE AGORA á lista de métodos do WooCommerce
 */
add_filter('woocommerce_shipping_methods', 'envie_agora_add_method');

function envie_agora_add_method($methods)
{
    $methods['envie_agora_shipping'] = 'WC_Envie_Agora_Shipping';
    return $methods;
}
