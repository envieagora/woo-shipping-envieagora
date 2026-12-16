<?php

if (!defined('ABSPATH')) {
    exit;
}

class Envie_Agora_Tracking_Manager
{
    use Envie_Agora_Helper;

    private const CRON_HOOK = 'envie_agora_sync_tracking_cron';
    private const BATCH_HOOK = 'envie_agora_sync_batch_orders_tracking';
    private const CRON_GROUP = 'envie_agora';
    private const META_RASTREIO = '_ea_codigo_rastreio';
    private const META_URL_RASTREIO = '_ea_url_rastreio';
    private const META_ENTREGUE = '_ea_entregue';
    private const BATCH_SIZE = 25;

    public function __construct()
    {
        add_action('init', array($this, 'schedule_recurring_sync'));

        add_action(self::CRON_HOOK, array($this, 'process_all_pending_trackings'));
        add_action(self::BATCH_HOOK, array($this, 'sync_orders_tracking'), 10, 1);

        add_filter('woocommerce_order_actions', array($this, 'add_manual_tracking_action'));
        add_action('woocommerce_order_action_envie_agora_buscar_rastreio', array($this, 'process_manual_order_action'));

        add_action('woocommerce_order_details_after_order_table', array($this, 'envie_agora_exibir_rastreio_cliente'), 10, 1);
        add_action('woocommerce_admin_order_data_after_shipping_address', array($this, 'envie_agora_exibir_rastreio_admin'), 10, 1);
    }

    /**
     * Registra uma tarefa recorrente a cada 30 minutos no Action Scheduler do WooCommerce
     */
    public function schedule_recurring_sync(): void
    {
        if (!function_exists('as_has_scheduled_action')) {
            return;
        }

        if (!as_has_scheduled_action(self::CRON_HOOK, array(), self::CRON_GROUP)) {
            as_schedule_recurring_action(
                time() + 60,
                30 * MINUTE_IN_SECONDS, // Intervalo: 30 minutos
                self::CRON_HOOK,
                array(),
                self::CRON_GROUP
            );
        }
    }

    /**
     * Busca pedidos pendentes de entrega e enfileira um job individual para cada um
     */
    public function process_all_pending_trackings(): void
    {
        $orders = wc_get_orders(array(
            'limit' => -1,
            'status' => array('wc-processing', 'wc-on-hold', 'wc-enviado'),
            'meta_query' => array(
                'relation' => 'AND',
                array(
                    'key' => Envie_Agora_Constants::META_DATA_ETIQUETA_ID,
                    'compare' => 'EXISTS',
                ),
                array(
                    'key' => self::META_ENTREGUE,
                    'compare' => 'NOT EXISTS',
                ),
            ),
            'return' => 'ids',
        ));

        self::save_logs("envie-agora-tracking", "PROCESS_ALL_PENDING_TRACKING", 'debug', $orders);

        if (empty($orders)) {
            return;
        }

        $batches = array_chunk($orders, self::BATCH_SIZE);

        foreach ($batches as $b) {
            $args = array('orders' => $b);
            if (!as_has_scheduled_action(self::BATCH_HOOK, $args, self::CRON_GROUP)) {
                as_enqueue_async_action(
                    self::BATCH_HOOK,
                    $args,
                    self::CRON_GROUP
                );
            }
        }
    }

    /**
     * Summary of sync_orders_tracking
     * @param array $orders
     * @return void
     */
    public function sync_orders_tracking(array $orders = []): void
    {
        $grouped_orders = [];
        $instance_id = 0;
        foreach ($orders as $o) {
            $order = wc_get_order($o);
            if (empty($order))
                continue;

            $etiqueta_id = $order->get_meta(Envie_Agora_Constants::META_DATA_ETIQUETA_ID);
            if (empty($etiqueta_id)) {
                continue;
            }

            if (empty($instance_id)) {
                foreach ($order->get_shipping_methods() as $s) {
                    if ($s->get_method_id() === 'envie_agora_shipping') {
                        $instance_id = $s->get_instance_id();
                        break;
                    }
                }
            }

            $grouped_orders[$o] = $order;
        }

        if (empty($grouped_orders))
            return;

        $payload = [
            "campo" => "pedido_id",
            "objetos" => array_keys($grouped_orders),
        ];

        $response = self::request_post("rastreio", $payload, $instance_id);
        $result = json_decode(wp_remote_retrieve_body($response), true);

        if (!self::verify_success($response)) {
            $message = is_wp_error($response) ? $response->get_error_message() : $result;
            self::save_logs("envie-agora-tracking", "Erro no tracking", 'error', $payload, $message);
            return;
        }

        if (empty($result)) {
            return;
        }

        foreach ($grouped_orders as $id => $obj) {
            $match = array_filter($result, fn($a) => $a['pedido_id'] == $id);
            if (empty($match))
                continue;
            $etq = reset($match);


            if (empty($etq['numero_objeto']))
                continue;

            $obj->update_meta_data(self::META_RASTREIO, sanitize_text_field($etq['numero_objeto']));
            $obj->update_meta_data(self::META_URL_RASTREIO, esc_url_raw($etq['url'] ?? ""));

            if ($etq['concluido']) {
                $obj->update_meta_data(self::META_ENTREGUE, sanitize_text_field($etq['concluido']));
            }

            $obj->save();
        }
    }

    /**
     * Adiciona opção no dropdown "Ações do pedido"
     */
    public function add_manual_tracking_action(array $actions): array
    {
        $actions['envie_agora_buscar_rastreio'] = 'Atualizar Rastreio ENVIE AGORA';
        return $actions;
    }

    public function process_manual_order_action(WC_Order $order): void
    {
        $this->sync_orders_tracking(array($order->get_id()));
    }

    public function envie_agora_exibir_rastreio_admin(WC_Order $order): void
    {
        $codigo = (string) $order->get_meta('_ea_codigo_rastreio');
        $url = (string) $order->get_meta('_ea_url_rastreio');

        if ($codigo === '') {
            return;
        }

        echo '<div class="envie-agora-tracking-box" style="margin-top: 12px;">';
        echo '<p><strong>Código de Rastreio:</strong> ' . esc_html($codigo) . '</p>';

        if ($url !== '') {
            echo '<p><a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">Acompanhar entrega</a></p>';
        }

        echo '</div>';
    }

    public function envie_agora_exibir_rastreio_cliente(WC_Order $order): void
    {
        $codigo = (string) $order->get_meta('_ea_codigo_rastreio');
        $url = (string) $order->get_meta('_ea_url_rastreio');

        if (empty($codigo)) {
            return;
        }

        echo '<section class="woocommerce-order-tracking" style="margin-top: 20px;">';
        echo '<h2>' . esc_html__('Rastreamento do envio', 'default') . '</h2>';
        echo '<p><strong>' . esc_html__('Código de rastreio:', 'default') . '</strong> ' . esc_html($codigo) . '</p>';

        if ($url !== '') {
            echo '<p><a class="button" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Rastrear pedido', 'default') . '</a></p>';
        }

        echo '</section>';
    }
}