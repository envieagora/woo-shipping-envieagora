<?PHP

if (!defined('ABSPATH'))
    exit;

trait Envie_Agora_Helper
{
    public static function get_token(int $instance_id = 0)
    {
        if ($instance_id > 0) {
            $settings = get_option("woocommerce_envie_agora_shipping_{$instance_id}_settings", array());

            if (!empty($settings['api_token'])) {
                return $settings['api_token'];
            }
        }
    }

    public static function request_post(string $uri, array $body, int $instance_id = 0)
    {
        $token = self::get_token($instance_id);

        if (empty($token)) {
            return new WP_Error('missing_token', 'Token da API ENVIE AGORA não configurado.');
        }

        $url = rtrim(Envie_Agora_Constants::BASE_URL, '/') . '/' . ltrim($uri, '/');

        return wp_remote_post($url, array(
            'method' => "POST",
            'timeout' => 30,
            'headers' => array(
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'token' => trim($token),
            ),
            'body' => wp_json_encode($body),
        ));
    }

    public static function save_logs($id, $title = "LOG ENVIE AGORA", $type = "debug", ...$args)
    {
        $allowed_types = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];
        $type = in_array($type, $allowed_types) ? $type : 'debug';
        $logger = wc_get_logger();
        $context = ['source' => $id];
        $lines = [$title];

        foreach ($args as $a) {
            if (is_array($a) || is_object($a))
                $a = wp_json_encode($a);
            if ($a === null)
                $a = 'null';

            $lines[] = $a;
        }

        $logger->$type(implode("\n", $lines), $context);
    }

    public static function verify_success($response)
    {
        if (is_wp_error($response)) {
            return false;
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);

        return $status_code >= 200 && $status_code <= 299;
    }

    public static function transform_to_kg($weight = 0): float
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

    public static function transform_to_cm($dimension = 0): int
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
}