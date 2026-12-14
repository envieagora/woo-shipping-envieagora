<?PHP

if (!defined('ABSPATH'))
    exit;


class Envie_Agora_Label_Manager
{

    public function __construct()
    {
        add_filter('woocommerce_order_actions', array($this, 'add_order_action'));
        add_action('woocommerce_order_action_envie_agora_gerar_etiqueta', array($this, 'process_order_action'));
    }

    public function add_order_action(array $actions): array
    {
        $actions['envie_agora_gerar_etiqueta'] = 'Gerar Etiqueta ENVIE AGORA';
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

        $dest_nome = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name());

        if (empty($dest_nome)) {
            $dest_nome = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        }

        $logradouroNumero = $order->get_shipping_address_1() ?: $order->get_billing_address_1();
        $logradouroNumero = explode(",", $logradouroNumero);

        $complmento = $order->get_shipping_address_2() ?: $order->get_billing_address_2();

        $produtos = [];

        // foreach ($order->get_items() as $item) {
            
        //     $produto = $item->get_product();
        //     $qtd = max(1, $produto->get_quantity());
        // }


        $payload = [
            "pedidoid" => $order_id,
            "numberpedido" => $order->get_order_number(),
            "codigoservico" => "",
            "valorsubtotal" => round($order->get_subtotal(), 2),
            "destino" => [
                "nome" => $dest_nome,
                "cep" => $order->get_shipping_postcode() ?: $order->get_billing_postcode(),
                "logradouro" => $logradouroNumero[0] ?? "",
                "numero" => $logradouroNumero[1] ?? "sn",
                "complemento" => $complmento,
                "bairro" => "", // Ver como fazer aqui
                "cidade" => $order->get_shipping_city() ?: $order->get_billing_city(),
                "uf" => $order->get_shipping_state() ?: $order->get_billing_state(),
                "celular" => $order->get_shipping_phone() ?: $order->get_billing_phone(),
                "email" => $order->get_billing_email(),
            ],
        ];

        return true;

    }

}