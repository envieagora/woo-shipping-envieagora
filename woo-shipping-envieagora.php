<?php
/**
 * Plugin Name: WooCommerce ENVIE AGORA Shipping
 * Plugin URI : https://github.com/envieagora/woo-shipping-envieagora
 * Description: O plguin oficial do ENVIE AGORA para WooCommerce, além de aproveitar nossa cotação também tem a opção de enviar os pedidos para geração de etiqueta diretamente
 * Version: 1.0.3
 * Author: Equipe ENVIE AGORA
 * Author URI: https://envieagora.com.br
 * Requires PHP: 7.4
 */

// Segurança: Impede acesso direto ao arquivo
if (!defined('ABSPATH')) {
    exit;
}

define('ENVIE_AGORA_PLUGIN_DIR', plugin_dir_path(__FILE__));

function load_core()
{
    require_once ENVIE_AGORA_PLUGIN_DIR . 'includes/util/trait-envie-agora-helper.php';
    require_once ENVIE_AGORA_PLUGIN_DIR . 'includes/util/class-envie-agora-constants.php';
}

/**
 * Inicializa o método de entrega após o WooCommerce carregar
 */

add_action('woocommerce_shipping_init', 'envie_agora_init_shipping');

function envie_agora_init_shipping()
{
    load_core();

    if (!class_exists('WC_Envie_Agora_Shipping')) {
        require_once ENVIE_AGORA_PLUGIN_DIR . 'includes/class-wc-shipping-envie-agora.php';
    }
}

add_action('woocommerce_loaded', 'envie_agora_init_admin_features');

function envie_agora_init_admin_features()
{
    load_core();

    if (!class_exists('Envie_Agora_Tracking_Manager')) {
        require_once ENVIE_AGORA_PLUGIN_DIR . 'includes/class-envie-agora-tracking.php';
    }

    new Envie_Agora_Tracking_Manager();


    if (!is_admin())
        return;


    if (!class_exists('Envie_Agora_Label_Manager')) {
        require_once ENVIE_AGORA_PLUGIN_DIR . 'includes/class-envie-agora-label.php';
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
