<?php
/**
 * Lógica de cotação de frete - ENVIE AGORA (Integração API v1)
 * 
 */

if (!defined('ABSPATH'))
    exit;

class WC_Envie_Agora_Shipping extends WC_Shipping_Method
{

    protected $api_token;
    protected $zip_origin;
    protected $standard_measures;
    protected $height;
    protected $width;
    protected $length;
    protected $saved_logs;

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
        $this->api_token = $this->get_option('api_token');
        $this->standard_measures = $this->get_option('standard_measures');
        $this->height = $this->get_option('height');
        $this->width = $this->get_option('width');
        $this->length = $this->get_option('length');
        $this->saved_logs = $this->get_option('saved_logs', 'no');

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
        $origin_zip = preg_replace('/\D/', '', $this->get_option('zip_origin'));
        $dest_zip = preg_replace('/\D/', '', $package['destination']['postcode']);

        [$max_l, $max_h, $max_w] = $this->get_dimensions();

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

        $response = wp_remote_post('https://envieagora.com.br/api/v1/precosprazos', array(
            'method' => 'POST',
            'timeout' => 30,
            'sslverify' => true,
            'headers' => array(
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'apitoken' => trim($this->api_token)
            ),
            'body' => json_encode($body),
        ));

        if (is_wp_error($response)) {
            $this->save_logs('ERRO AO FAZER COTAÇÃO', 'error', $response->get_error_message());
            return;
        }

        $result = json_decode(wp_remote_retrieve_body($response), true);
        $this->save_logs('COTAÇÃO (REQUEST, RESPONSE): ', 'debug', $body, $result);

        if (isset($result['data']['precosprazos']) && is_array($result['data']['precosprazos'])) {
            foreach ($result['data']['precosprazos'] as $opcao) {
                $this->add_rate(array(
                    'id' => $this->id . '_' . $opcao['codigoServico'],
                    'label' => $opcao['nomeServico'] . " (via ENVIE AGORA)",
                    'cost' => (float) $opcao['valor'],
                    'package' => $package,
                ));
            }
        }
    }

    private function get_dimensions($package = array()) : array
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
            $p_l = $this->transform_to_cm((float) $product->get_length());
            $p_h = $this->transform_to_cm((float) $product->get_height());
            $p_w = $this->transform_to_cm((float) $product->get_width());

            if ($p_l > $max_l) $max_l = $p_l;
            if ($p_h > $max_h) $max_h = $p_h;
            if ($p_w > $max_w) $max_w = $p_w;
        }

        return [$max_l, $max_h, $max_w];
    }

    private function get_weight($package = array()) : float
    {
        $items = $package['contents'] ?? [];
        if (empty($items)) {
            return $this->transform_to_kg((float) WC()->cart->get_cart_contents_weight());
        }

        $total_weight = 0;

        foreach ($items as $item) {
            $product = $item['data'];

            $qty = (int) ($item['quantity'] ?? 1);
            $total_weight += (float) $product->get_weight() * $qty;
        }


        return $this->transform_to_kg($total_weight);
    }

    private function transform_to_kg($weight = 0) : float
    {
        if (is_string($weight)) {
            $weight = str_replace(',', '.', trim($weight));
        }
        $option = get_option('woocommerce_weight_unit', 'kg');

        switch ($option) {
            case 'g':
                $weight /= 1000;
                break;
            case 'lbs':
                $weight /= 2.20462;
                break;
            case 'oz':
                $weight /= 35.274;
                break;
        }
        
        return (float) round($weight, 3);

    }

    private function transform_to_cm($dimension = 0) : int
    {
        if (is_string($dimension)) {
            $dimension = str_replace(',', '.', trim($dimension));
        }
        $option = get_option('woocommerce_dimension_unit', 'cm');

        switch ($option) {
            case 'm':
                $dimension *= 100;
                break;
            case 'mm':
                $dimension /= 10;
                break;
            case 'in':
                $dimension *= 2.54;
                break;
            case 'yd':
                $dimension *= 91.44;
                break;
        }
        
        return (int) ceil($dimension);
    }

    private function save_logs($title = "LOG ENVIE AGORA", $type = "debug", ...$args)
    {
        if ($this->saved_logs !== "yes") {
            return;
        }
        $allowed_types = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];
        $type = in_array($type, $allowed_types, true) ? $type : 'debug';
        $logger = wc_get_logger();
        $context = ['source' => $this->id];
        $lines = [$title];

        foreach ($args as $a) {
            if (is_array($a) || is_object($a)) $a = wp_json_encode($a);
            if ($a === null) $a = 'null';

            $lines[] = $a;
        }

        $logger->$type(implode("\n", $lines), $context);
    }
}