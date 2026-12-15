<?php
/**
 * Lógica de cotação de frete - ENVIE AGORA (Integração API v1)
 * 
 */

if (!defined('ABSPATH'))
    exit;

class WC_Envie_Agora_Shipping extends WC_Shipping_Method
{
    use Envie_Agora_Helper;

    protected $api_token;
    protected $zip_origin;
    protected $standard_measures;
    protected $height;
    protected $width;
    protected $length;
    protected $saved_logs;
    protected $delivery_time;

    public function __construct($instance_id = 0)
    {
        $this->instance_id = absint($instance_id);
        $this->id = 'envie_agora_shipping';
        $this->method_title = 'ENVIE AGORA';
        $this->method_description = 'Cálculo de frete em tempo real do ENVIE AGORA';
        $this->supports = array('shipping-zones', 'instance-settings');

        $this->init();
    }

    public function init()
    {
        $this->init_form_fields();
        $this->init_settings();

        $this->enabled = $this->get_option('enabled');
        $this->title = $this->get_option('title');
        $this->zip_origin = $this->get_option('zip_origin');
        $this->api_token = $this->get_option('api_token');
        $this->standard_measures = $this->get_option('standard_measures');
        $this->height = $this->get_option('height');
        $this->width = $this->get_option('width');
        $this->length = $this->get_option('length');
        $this->saved_logs = $this->get_option('saved_logs', 'no');
        $this->delivery_time = $this->get_option('delivery_time', 'no');

        add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
    }

    public function init_form_fields()
    {
        $this->instance_form_fields = array(
            'enabled' => array(
                'title' => 'Ativar',
                'type' => 'checkbox',
                'default' => 'yes'
            ),
            'title' => array(
                'title' => 'Título do Método',
                'type' => 'text',
                'description' => 'Nome exibido no painel e no checkout.',
                'default' => 'ENVIE AGORA',
                'desc_tip' => true
            ),
            'api_token' => array(
                'title' => 'Token da API',
                'type' => 'text',
                'description' => 'Cole aqui o Token.',
                'default' => ''
            ),
            'zip_origin' => array(
                'title' => 'CEP de Origem',
                'type' => 'text',
                'default' => ''
            ),
            'delivery_time' => [
                'title' => 'Mostrar o prazo de entrega',
                'type' => 'checkbox',
                'description' => 'Será demonstrado o prazo de entrega junto ao nome do serviço. Exemplo: Pac (via ENVIE AGORA). Entrega em até 5 dia(s) úteis',
                'default' => 'no'
            ],
            'standard_measures' => [
                'title' => 'Medidas padrões',
                'type' => 'checkbox',
                'description' => 'Utilize medidas padrões ao invés das medidas configuradas nos produtos',
                'default' => 'no'
            ],
            'height' => [
                'title' => 'Altura padrão (cm)',
                'type' => 'text',
                'description' => 'Não utilize ponto ou virgula (ex: 1)'
            ],
            'width' => [
                'title' => 'Largura padrão (cm)',
                'type' => 'text',
                'description' => 'Não utilize ponto ou virgula (ex: 8)'
            ],
            'length' => [
                'title' => 'Comprimento padrão (cm)',
                'type' => 'text',
                'description' => 'Não utilize ponto ou virgula (ex: 13)'
            ],
            'saved_logs' => [
                'title' => 'Salvar Logs',
                'type' => 'checkbox',
                'description' => 'Registra os dados enviados e as respostas recebidas nas cotações de frete. Os registros ficam disponíveis em WooCommerce > Status > Logs.',
                'default' => 'no'
            ],
        );

        $this->form_fields = $this->instance_form_fields;
    }

    public function calculate_shipping($package = array()): void
    {
        $origin_zip = preg_replace('/\D/', '', $this->zip_origin);
        $dest_zip = preg_replace('/\D/', '', $package['destination']['postcode']);

        [$max_l, $max_h, $max_w] = $this->get_dimensions($package);

        $weight = $this->get_weight($package);
        $vd = (float) ($package['contents_cost'] ?? WC()->cart->get_subtotal());


        $body = array(
            'ceporigem' => $origin_zip,
            'cepdestino' => $dest_zip,
            'peso' => $weight,
            'comprimento' => $max_l,
            'altura' => $max_h,
            'largura' => $max_w,
            'valordeclarado' => $vd,
            'avisorecebimento' => 'N',
            'maopropria' => 'N',
        );

        $response = self::request_post('cotacao', $body, $this->instance_id);
        $result = json_decode(wp_remote_retrieve_body($response), true);

        if (!self::verify_success($response)) {
            $message = $result;
            if (is_wp_error($response)) {
                $message = $response->get_error_message();
            }

            if ($this->saved_logs === "yes")
                self::save_logs($this->id, 'ERRO AO FAZER COTAÇÃO', 'error', $message);
            return;
        }

        if ($this->saved_logs === "yes")
            self::save_logs($this->id, 'COTAÇÃO (REQUEST, RESPONSE): ', 'debug', $body, $result);

        if (!isset($result['data']))
            return;

        foreach ($result['data'] as $opcao) {
            $label = $opcao['nomeServico'] . " (via ENVIE AGORA)";

            if ($this->delivery_time === "yes" && !empty($opcao['prazoDias'])) {
                $label .= ". Entrega em até " . $opcao['prazoDias'] . " dia(s) úteis";
            }

            $this->add_rate(array(
                'id' => $this->id . '_' . $opcao['codigoServico'],
                'label' => $label,
                'cost' => (float) $opcao['valor'],
                'meta_data' => array(
                    Envie_Agora_Constants::META_DATA_CODIGO_SERVICO => (string) $opcao['codigoServico'],
                ),
            ));
        }
    }

    private function get_dimensions($package = array()): array
    {
        if ($this->standard_measures === "yes") {
            return [$this->length, $this->height, $this->width];
        }

        // Dimensões Dinâmicas baseadas nos itens do carrinho
        $items = !empty($package['contents']) ? $package['contents'] : WC()->cart->get_cart();
        $max_l = 13;
        $max_h = 1;
        $max_w = 8;

        foreach ($items as $item) {
            $product = $item['data'];
            $p_l = self::transform_to_cm((float) $product->get_length());
            $p_h = self::transform_to_cm((float) $product->get_height());
            $p_w = self::transform_to_cm((float) $product->get_width());

            if ($p_l > $max_l)
                $max_l = $p_l;
            if ($p_h > $max_h)
                $max_h = $p_h;
            if ($p_w > $max_w)
                $max_w = $p_w;
        }

        return [$max_l, $max_h, $max_w];
    }

    private function get_weight($package = array()): float
    {
        $items = $package['contents'] ?? [];
        if (empty($items)) {
            return self::transform_to_kg((float) WC()->cart->get_cart_contents_weight());
        }

        $total_weight = 0;

        foreach ($items as $item) {
            $product = $item['data'];

            $qty = (int) ($item['quantity'] ?? 1);
            $total_weight += (float) $product->get_weight() * $qty;
        }


        return self::transform_to_kg($total_weight);
    }
}