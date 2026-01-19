<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AICHAT_PATH', plugin_dir_path( __FILE__ ) );
define( 'AICHAT_URL', plugin_dir_url( __FILE__ ) );

// Include Classes
require_once AICHAT_PATH . 'includes/class-ai-api.php';
require_once AICHAT_PATH . 'includes/class-rag.php';
require_once AICHAT_PATH . 'includes/class-aichat-admin.php';

// Initialize
add_action( 'plugins_loaded', 'aichat_init' );
function aichat_init() {
	new AiChat_API();
    if (is_admin()) {
        new AiChat_Admin();
    }
}

// Enqueue Assets
add_action( 'wp_enqueue_scripts', 'aichat_assets' );
function aichat_assets() {
	wp_enqueue_style( 'aichat-style', AICHAT_URL . 'assets/css/style.css', array(), '2.0.0' );
	wp_enqueue_script( 'aichat-script', AICHAT_URL . 'assets/js/script.js', array( 'jquery' ), '2.0.0', true );

    // Get WhatsApp link from options or use default
    $whatsapp_link = get_option('aichat_operator_link', 'https://api.whatsapp.com/send/?phone=62895403214100&text=Halo+Customer+Service&type=phone_number&app_absent=0');

	wp_localize_script(
		'aichat-script',
		'aichatData',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'aichat_nonce' ),
            'whatsappLink' => $whatsapp_link
		)
	);
    
    // Polyfill for Material Symbols
    wp_enqueue_style('material-symbols', 'https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,1,0');
    // Google Fonts: Poppins
    wp_enqueue_style('google-fonts-poppins', 'https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
}

// Render Chatbot in Footer
add_action( 'wp_footer', 'aichat_render' );
function aichat_render() {
	?>
	<div id="aichat-widget">
        <div id="aichat-toggle">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
                <path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z" fill="white"/>
            </svg>
        </div>
        <div id="aichat-container" style="display: none;">
            <div id="aichat-header">
                <h3>
                    <span class="material-symbols-rounded notranslate" style="font-size: 20px; margin-right: 8px;">support_agent</span>
                    Customer Support
                </h3>
                <button id="aichat-close">&times;</button>
            </div>
            <div id="aichat-messages"></div>
            <div id="aichat-actions">
                <button id="aichat-operator" class="aichat-btn-secondary">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.592 2.654-.696c1.001.572 2.073.88 3.143.891 4.888 0 8.019-3.955 8.019-8.791 0-3.181-2.586-5.767-5.766-5.767zm6.756 8.974c-1.859 2.046-5.068 2.529-5.068 2.529-.028.005-.054.011-.081.015-.027-.004-.053-.01-.081-.015 0 0-3.21-.483-5.068-2.529-1.859-2.045-.295-8.037-.295-8.037.147-.393.18-1.282.203-1.921l.006-.18c.023-.639.23-1.096.23-1.096s.901-.901 2.219-.901h1.597c1.317 0 2.218.901 2.218.901s.207.456.229 1.095l.007.18c.023.639.056 1.529.202 1.922 0 0 1.564 5.991-2.296 8.038l6.027 10.979h-10.979l6.028-10.979z" fill="none"/>
                        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.008-.57-.008-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
                    </svg>
                    Hubungi CS
                </button>
            </div>
            <div id="aichat-input-area">
                <!-- --- LIMIT INPUT CHARACTERS HERE (maxlength) --- -->
                <input type="text" id="aichat-input" placeholder="Tanyakan..." maxlength="1000">
                <button id="aichat-send">Kirim</button>
            </div>
        </div>
	</div>
	<?php
}
