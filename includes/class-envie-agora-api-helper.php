<?PHP

if (!defined('ABSPATH'))
    exit;

class Envie_Agora_Api_Helper
{

    private const BASE_URL = 'http://192.168.10.103:8000/api/v1/woocommerce';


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

        if ($token === '') {
            return new WP_Error('missing_token', 'Token da API ENVIE AGORA não configurado.');
        }

        $url = rtrim(self::BASE_URL, '/') . '/' . ltrim($uri, '/');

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
        $type = in_array($type, $allowed_types, true) ? $type : 'debug';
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
}