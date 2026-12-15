<?php

if (!defined('ABSPATH')) {
    exit;
}

class Envie_Agora_Tracking_Manager
{
    use Envie_Agora_Helper;

    private const CRON_HOOK        = 'envie_agora_sync_tracking_cron';
    private const SINGLE_HOOK      = 'envie_agora_sync_single_order_tracking';
    private const CRON_GROUP       = 'envie_agora';
    private const META_RASTREIO    = '_envie_agora_codigo_rastreio';
    private const META_ENTREGUE    = '_envie_agora_entregue';

    public function __construct()
    {
        add_action('init', array($this, 'schedule_recurring_sync'));

        add_action(self::CRON_HOOK, array($this, 'process_all_pending_trackings'));
        add_action(self::SINGLE_HOOK, array($this, 'sync_single_order_tracking'), 10, 1);

        add_filter('woocommerce_order_actions', array($this, 'add_manual_tracking_action'));
        add_action('woocommerce_order_action_envie_agora_buscar_rastreio', array($this, 'process_manual_order_action'));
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
            'limit'      => 25,
            'status'     => array('wc-processing', 'wc-on-hold', 'wc-enviado'),
            'meta_query' => array(
                'relation' => 'AND',
                array(
                    'key'     => Envie_Agora_Constants::META_DATA_ETIQUETA_ID,
                    'compare' => 'EXISTS',
                ),
                array(
                    'key'     => self::META_ENTREGUE,
                    'compare' => 'NOT EXISTS',
                ),
            ),
            'return' => 'ids',
        ));

        if (empty($orders)) {
            return;
        }

        foreach ($orders as $order_id) {
            if (!as_has_scheduled_action(self::SINGLE_HOOK, array('order_id' => $order_id), self::CRON_GROUP)) {
                as_enqueue_async_action(
                    self::SINGLE_HOOK,
                    array('order_id' => (int) $order_id),
                    self::CRON_GROUP
                );
            }
        }
    }

    /**
     * Consulta a API para um único pedido e atualiza os metadados / notas
     */
    public function sync_single_order_tracking(int $order_id): void
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $etiqueta_id = $order->get_meta(Envie_Agora_Constants::META_DATA_ETIQUETA_ID);
        if (empty($etiqueta_id)) {
            return;
        }

        $instance_id = 0;
        foreach ($order->get_shipping_methods() as $s) {
            if ($s->get_method_id() === 'envie_agora_shipping') {
                $instance_id = $s->get_instance_id();
                break;
            }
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
        $this->sync_single_order_tracking($order->get_id());
    }
}