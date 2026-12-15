<?PHP

if (!defined('ABSPATH'))
    exit;


class Envie_Agora_Label_Manager
{

    use Envie_Agora_Helper;

    private const BULK_ACTION_KEY = "envie_agora_gerar_etiqueta_em_massa";
    private const ORDER_ACTION_KEY = "envie_agora_gerar_etiqueta";

    public function __construct()
    {
        add_filter('woocommerce_order_actions', array($this, 'add_order_action'));
        add_action('woocommerce_order_action_' . self::ORDER_ACTION_KEY, array($this, 'process_order_action'));

        add_action('admin_init', array($this, 'register_bulk_action'));
        add_action('admin_notices', array($this, 'display_bulk_action_notice'));
    }

    public function register_bulk_action()
    {
        $screen_id = wc_get_page_screen_id('shop-order');

        if (empty($screen_id))
            return;

        add_filter("bulk_actions-{$screen_id}", array($this, 'add_bulk_action'));
        add_filter("handle_bulk_actions-{$screen_id}", array($this, 'handle_bulk_action'), 10, 3);
    }

    public function add_bulk_action(array $bulk_actions)
    {
        $bulk_actions[self::BULK_ACTION_KEY] = 'Enviar pedido para ENVIE AGORA';
        return $bulk_actions;
    }

    public function handle_bulk_action(string $redirect_to, string $action, array $order_ids): string
    {
        if ($action !== self::BULK_ACTION_KEY) {
            return $redirect_to;
        }

        $order_ids = array_slice($order_ids, 0, 15);

        $procesadas = 0;
        $successos = 0;
        $erros = 0;

        foreach ($order_ids as $o) {
            if ($o <= 0) {
                continue;
            }

            $procesadas++;

            if ($this->generate_label_for_order($o)) {
                $successos++;
            } else {
                $erros++;
            }
        }

        return add_query_arg(
            array('bulk_processed' => $procesadas, 'bulk_success' => $successos, 'bulk_errs' => $erros),
            $redirect_to
        );
    }

    public function display_bulk_action_notice(): void
    {
        if (empty($_REQUEST['bulk_processed'])) {
            return;
        }

        $success = $_REQUEST['bulk_success'] ?? 0;
        $failed = $_REQUEST['bulk_errs'] ?? 0;

        $class = $failed > 0 ? 'notice-warning' : 'notice-success';
        $message = sprintf(
            'ENVIE AGORA: %d etiqueta(s) gerada(s) com sucesso e %d falha(s).',
            $success,
            $failed
        );

        printf(
            '<div class="notice %s is-dismissible"><p>%s</p></div>',
            esc_attr($class),
            esc_html($message)
        );
    }

    public function add_order_action(array $actions): array
    {
        $actions[self::ORDER_ACTION_KEY] = 'Enviar pedido para ENVIE AGORA';
        return $actions;
    }

    public function process_order_action(WC_Order $order): void
    {
        $this->generate_label_for_order($order->get_id());
    }


    private function generate_label_for_order(int $order_id): bool
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return false;
        }

        if (empty($order->get_meta(Envie_Agora_Constants::META_DATA_ETIQUETA_ID)))
            return false;

        $codigo_servico = null;
        $instance_id = 0;
        foreach ($order->get_shipping_methods() as $s) {
            if ($s->get_method_id() !== "envie_agora_shipping") {
                continue;
            }

            $codigo_servico = (string) $s->get_meta(Envie_Agora_Constants::META_DATA_CODIGO_SERVICO);
            $instance_id = $s->get_instance_id();

            if (!empty($codigo_servico)) {
                break;
            }
        }

        $dest_nome = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name());

        if (empty($dest_nome)) {
            $dest_nome = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        }

        $produtos = [];

        foreach ($order->get_items() as $item) {
            /**
             * @var WC_Order_Item_Product $item
             */
            $produto = $item->get_product();

            if (!$produto)
                continue;

            $produtos[] = [
                'altura' => self::transform_to_cm($produto->get_height() ?: 1),
                'largura' => self::transform_to_cm($produto->get_width() ?: 8),
                'comprimento' => self::transform_to_cm($produto->get_length() ?: 13),
                'peso' => self::transform_to_kg($produto->get_weight() ?: 0),
                'quantidade' => max(1, $item->get_quantity()),
                'valor' => $produto->get_price(),
                'nome' => $item->get_name(),
            ];
        }


        $payload = [
            "pedidoid" => $order_id,
            "numberpedido" => $order->get_order_number(),
            "codigoservico" => $codigo_servico,
            "valorsubtotal" => round($order->get_subtotal(), 2),
            "destino" => [
                "nome" => $dest_nome,
                "cep" => $order->get_shipping_postcode() ?: $order->get_billing_postcode(),
                "logradouro" => $order->get_shipping_address_1() ?: $order->get_billing_address_1(),
                "numero" => $order->get_meta('_shipping_number') ?: $order->get_meta('_billing_number') ?: 'sn',
                "complemento" => $order->get_shipping_address_2() ?: $order->get_billing_address_2(),
                "bairro" => $order->get_meta('_shipping_neighborhood') ?: $order->get_meta('_billing_neighborhood'),
                "cidade" => $order->get_shipping_city() ?: $order->get_billing_city(),
                "uf" => $order->get_shipping_state() ?: $order->get_billing_state(),
                "celular" => $order->get_shipping_phone() ?: $order->get_billing_phone(),
                "email" => $order->get_billing_email(),
                "cpfcnpj" => $order->get_meta('_billing_cpf') ?: $order->get_meta('_billing_cnpj'),
            ],
            "produtos" => $produtos,
        ];

        $response = self::request_post("geraretiqueta", $payload, $instance_id);
        $result = json_decode(wp_remote_retrieve_body($response), true);

        if (!self::verify_success($response)) {
            $message = $result;

            if (is_wp_error($response))
                $message = $response->get_error_message();

            self::save_logs("envie_agora_label", "ERRO AO GERAR ETIQUETA", 'error', $message);
            return false;
        }

        $order->set_meta_data(array(Envie_Agora_Constants::META_DATA_ETIQUETA_ID => $result['etiqueta_id']));

        return true;
    }
}