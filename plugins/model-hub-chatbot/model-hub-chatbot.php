<?php
/**
 * Plugin Name: Model Hub Chatbot
 * Description: Shortcode para renderizar un widget tipo chatbot que se comunica con el Modelo IA del Model Hub.
 * Version:     0.1.0
 * Author:      Aleix Martí
 * License:     GPL v2 or later
 * Text Domain: model-hub-chatbot
 */

// ─────────────────────────────────────────────
// Evitar acceso directo
// ─────────────────────────────────────────────
if (!defined('ABSPATH')) {
    exit;
}

define('MHC_VERSION', '0.1.0');
define('MHC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MHC_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Clase principal del plugin.
 */
class Model_Hub_Chatbot
{
    private static $instance = null;

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
            self::$instance->init_hooks();
        }
        return self::$instance;
    }

    private function __construct() {}

    private function init_hooks(): void
    {
        // Shortcode
        add_shortcode('mhc_chatbot', [$this, 'render_shortcode']);

        // Enqueues front-end (solo cuando el shortcode está presente)
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        // AJAX (logged in y guest)
        add_action('wp_ajax_mhc_send_message', [$this, 'handle_ajax']);
        add_action('wp_ajax_nopriv_mhc_send_message', [$this, 'handle_ajax']);

        // Ajustes en wp-admin
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
    }

    // ─────────────────────────────────────────
    // SHORTCODE
    // ─────────────────────────────────────────
    public function render_shortcode(array $atts = []): string
    {
        // Atributos opcionales del shortcode
        $atts = shortcode_atts([
            'width'  => '100%',
            'height' => '480px',
            'title'  => get_option('mhc_default_model_label', 'Asistente IA'),
        ], $atts, 'mhc_chatbot');

        $width  = $atts['width'];
        $height = $atts['height'];
        $title  = $atts['title'];

        // Marcar que necesitamos los assets en esta página
        do_action('mhc_need_assets');

        ob_start();
        include MHC_PLUGIN_DIR . 'templates/widget-chat.php';
        return ob_get_clean();
    }

    // ─────────────────────────────────────────
    // ASSETS (CSS + JS)
    // ─────────────────────────────────────────
    public function enqueue_assets(): void
    {
        // Solo cargamos si el shortcode se va a usar en la página actual
        global $post;
        if (is_a($post, 'WP_Post') && has_shortcode($post->post_content, 'mhc_chatbot')) {
            $this->load_assets();
        } elseif (is_home() || is_front_page()) {
            // Fallback simple: cargar siempre en portada
            $this->load_assets();
        }
    }

    /**
     * Disparado por el propio shortcode para asegurar carga de assets.
     */
    public function load_assets(): void
    {
        wp_enqueue_style(
            'mhc-chatbot',
            MHC_PLUGIN_URL . 'assets/css/mhc-chatbot.css',
            [],
            MHC_VERSION
        );

        wp_enqueue_script(
            'mhc-chatbot',
            MHC_PLUGIN_URL . 'assets/js/mhc-chatbot.js',
            ['jquery'],
            MHC_VERSION,
            true
        );

        // Solo datos públicos: la URL de la API y la clave se quedan en el servidor.
        wp_localize_script('mhc-chatbot', 'MHCConfig', [
            'ajaxUrl'   => admin_url('admin-ajax.php'),
            'nonce'     => wp_create_nonce('mhc_chat'),
        ]);
    }

    // ─────────────────────────────────────────
    // AJAX HANDLER
    // ─────────────────────────────────────────
    public function handle_ajax(): void
    {
        check_ajax_referer('mhc_chat', 'nonce');

        $userMessage = sanitize_textarea_field($_POST['message'] ?? '');
        $history     = isset($_POST['history']) ? json_decode(stripslashes_deep(wp_unslash($_POST['history'])), true) : [];

        if ($userMessage === '') {
            wp_die(json_encode(['error' => 'Mensaje vacío']), 400);
        }

        $response = $this->call_model_hub($userMessage, $history);

        if (is_wp_error($response)) {
            wp_die(json_encode(['error' => $response->get_error_message()]), 500);
        }

        wp_send_json_success([
            'reply' => $response,
        ]);
    }

    /**
     * Llamada HTTP al endpoint del Model Hub.
     * Se espera una API compatible con formato OpenAI /chat/completions.
     * Ajusta según la documentación real de tu Model Hub.
     */
    private function call_model_hub(string $message, array $history): mixed
    {
        $apiBase   = get_option('mhc_api_base');
        $apiKey    = get_option('mhc_api_key');
        $model     = get_option('mhc_model');
        $maxTok    = (int) get_option('mhc_max_tokens', 1024);
        $temp      = (float) get_option('mhc_temperature', 0.7);

        if (!$apiBase || !$apiKey) {
            return new WP_Error('config', 'Faltan credenciales API. Revisa la configuración.');
        }

        // Construir mensajes (sistema + historial + nuevo)
        $messages = [[
            'role'    => 'system',
            'content' => 'Eres un asistente amable e integrado en una web WordPress. Responde de forma concisa.',
        ]];

        // Solo se aceptan turnos de usuario y asistente (evita inyectar instrucciones de sistema).
        foreach (is_array($history) ? array_slice($history, -20) : [] as $h) {
            if (in_array($h['role'] ?? '', ['user', 'assistant'], true) && is_string($h['content'] ?? null)) {
                $messages[] = ['role' => $h['role'], 'content' => sanitize_textarea_field($h['content'])];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $body = json_encode([
            'model'       => $model ?: '',
            'messages'    => $messages,
            'max_tokens'  => $maxTok,
            'temperature' => $temp,
        ]);

        $url = rtrim($apiBase, '/') . '/chat/completions';

        $args = [
            'method'  => 'POST',
            'headers' => [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $apiKey,
            ],
            'body'    => $body,
            'timeout' => 120, // Ollama sin GPU puede tardar más de 30 s
        ];

        $resp = wp_remote_post($url, $args);

        if (is_wp_error($resp)) {
            return $resp;
        }

        $code = wp_remote_retrieve_response_code($resp);
        if ($code !== 200) {
            return new WP_Error('http_' . $code, 'Error HTTP ' . $code . ' desde Model Hub.');
        }

        $data = json_decode(wp_remote_retrieve_body($resp), true);

        if (empty($data['choices'][0]['message']['content'])) {
            return new WP_Error('parse', 'Respuesta no válida del modelo.');
        }

        return $data['choices'][0]['message']['content'];
    }

    // ─────────────────────────────────────────
    // PÁGINA DE AJUSTES (wp-admin)
    // ─────────────────────────────────────────
    public function add_settings_page(): void
    {
        add_options_page(
            __('Model Hub Chatbot', 'model-hub-chatbot'),
            __('Model Hub Chatbot', 'model-hub-chatbot'),
            'manage_options',
            'mhc-settings',
            [$this, 'render_settings_page']
        );
    }

    public function register_settings(): void
    {
        register_setting('mhc_settings_group', 'mhc_api_base');
        register_setting('mhc_settings_group', 'mhc_api_key');
        register_setting('mhc_settings_group', 'mhc_model');
        register_setting('mhc_settings_group', 'mhc_max_tokens', [
            'type'       => 'integer',
            'sanitize_callback' => 'absint',
        ]);
        register_setting('mhc_settings_group', 'mhc_temperature', [
            'type'       => 'float',
            'sanitize_callback' => 'floatval',
        ]);
        register_setting('mhc_settings_group', 'mhc_default_model_label');
    }

    public function render_settings_page(): void
    {
        if (!current_user_can('manage_options')) return;
        ?>
        <div class="wrap">
            <h1>⚙️ Model Hub Chatbot – Configuración</h1>
            <form action="options.php" method="POST">
                <?php settings_fields('mhc_settings_group'); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th><label for="mhc_api_base">Base URL del Model Hub</label></th>
                        <td>
                            <input type="url" id="mhc_api_base" name="mhc_api_base"
                                   class="regular-text"
                                   value="<?php echo esc_attr(get_option('mhc_api_base')); ?>"
                                   placeholder="https://tu-modelhub.example.com/v1" />
                        </td>
                    </tr>
                    <tr>
                        <th><label for="mhc_api_key">API Key</label></th>
                        <td>
                            <input type="password" id="mhc_api_key" name="mhc_api_key"
                                   class="regular-text"
                                   value="<?php echo esc_attr(get_option('mhc_api_key')); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th><label for="mhc_model">Modelo</label></th>
                        <td>
                            <input type="text" id="mhc_model" name="mhc_model"
                                   class="regular-text"
                                   value="<?php echo esc_attr(get_option('mhc_model')); ?>"
                                   placeholder="gpt-4o-mini" />
                            <p class="description">Identificador exacto del modelo en tu hub.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="mhc_max_tokens">Max Tokens</label></th>
                        <td>
                            <input type="number" id="mhc_max_tokens" name="mhc_max_tokens"
                                   value="<?php echo esc_attr(get_option('mhc_max_tokens', 1024)); ?>"
                                   min="1" max="4096" />
                        </td>
                    </tr>
                    <tr>
                        <th><label for="mhc_temperature">Temperature</label></th>
                        <td>
                            <input type="number" id="mhc_temperature" name="mhc_temperature"
                                   value="<?php echo esc_attr(get_option('mhc_temperature', 0.7)); ?>"
                                   min="0" max="2" step="0.1" />
                        </td>
                    </tr>
                    <tr>
                        <th><label for="mhc_default_model_label">Título por defecto</label></th>
                        <td>
                            <input type="text" id="mhc_default_model_label" name="mhc_default_model_label"
                                   value="<?php echo esc_attr(get_option('mhc_default_model_label', 'Asistente IA')); ?>" />
                        </td>
                    </tr>
                </table>

                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}

// Arrancar
Model_Hub_Chatbot::instance();