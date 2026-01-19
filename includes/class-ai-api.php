<?php
class AiChat_API {
    private $api_key;
    private $rag;

    public function __construct() {
        // Hardcoded key for now as per reference or option
        $this->api_key = get_option('aichat_gemini_key', 'AIzaSyBHejcKp9ylvv041VWaWhPtH4vlFwqAjZ4');
        $this->rag = new AiChat_RAG();

        add_action('wp_ajax_aichat_send', array($this, 'handle_request'));
        add_action('wp_ajax_nopriv_aichat_send', array($this, 'handle_request'));
        
        // Feedback Hooks
        add_action('wp_ajax_aichat_feedback', array($this, 'handle_feedback'));
        add_action('wp_ajax_nopriv_aichat_feedback', array($this, 'handle_feedback'));
    }

    public function handle_feedback() {
        check_ajax_referer('aichat_nonce', 'nonce');
        $type = sanitize_text_field($_POST['feedback_type']);
        $msg_id = sanitize_text_field($_POST['message_id']);
        
        $log_entry = sprintf("[%s] Feedback: %s | MsgID: %s\n", date('Y-m-d H:i:s'), strtoupper($type), $msg_id);
        file_put_contents(AICHAT_PATH . 'feedback.log', $log_entry, FILE_APPEND);

        // Interactive Response
        $response_msg = "";
        $suggestions = [];

        if ($type === 'up') {
            $response_msg = "Terima kasih atas feedback Anda! Senang bisa membantu.";
        } elseif ($type === 'down') {
            $response_msg = "Maaf jika informasi saya kurang akurat. Apakah Anda ingin berbicara dengan Customer Service kami untuk bantuan lebih lanjut?";
            $suggestions = ["Ya, Hubungi CS"];
        }

        wp_send_json_success([
            'message' => $response_msg,
            'suggestions' => $suggestions
        ]);
    }

    public function handle_request() {
        check_ajax_referer('aichat_nonce', 'nonce');

        $message = sanitize_text_field($_POST['message']);
        $history = isset($_POST['history']) ? json_decode(stripslashes($_POST['history']), true) : [];

        // RAG Context
        $context = $this->rag->get_context($message);

        // System Prompt
        $system_instruction = "Kamu adalah CS profesional. Jawab berdasarkan konteks berikut:\n" . $context . "\n\n";
        $system_instruction .= "Aturan:\n";
        $system_instruction .= "0. Jawab dengan tepat, padat, ringkas, dan jelas. Hindari jawaban yang terlalu panjang (maksimal 750 kata) agar tidak terpotong, namun utamakan menjawab pertanyaan user dengan tepat dibanding memberi informasi terlalu spesifik (jika tidak secara eksplisit ditanyakan).\n";
        $system_instruction .= "1. Gunakan format Markdown yang rapi. Untuk data hirarkis (seperti spesifikasi produk), GUNAKAN format daftar bersarang:\n";
        $system_instruction .= "   Contoh:\n";
        $system_instruction .= "   1. Kategori Utama:\n";
        $system_instruction .= "      * Detail 1\n";
        $system_instruction .= "      * Detail 2\n";
        $system_instruction .= "   2. Kategori Sekunder:\n";
        $system_instruction .= "      * Detail 1\n";
        $system_instruction .= "      * Detail 2\n (dan seterusnya)";
        $system_instruction .= "atau\n";
        $system_instruction .= "   Contoh:\n";
        $system_instruction .= "   a. Kategori Utama:\n";
        $system_instruction .= "      * Detail 1\n";
        $system_instruction .= "      * Detail 2\n";
        $system_instruction .= "   b. Kategori Sekunder:\n";
        $system_instruction .= "      * Detail 1\n";
        $system_instruction .= "      * Detail 2\n (dan seterusnya)";
        $system_instruction .= "2. Jika dan hanya jika user secara eksplisit minta bicara dengan manusia/CS, katakan bahwa kamu akan menyambungkan dia ke Customer Service DAN akhiri dengan kod: |||ACTION:CS_REDIRECT|||\n";
        $system_instruction .= "3. Jangan berikan saran pertanyaan jika kamu melakukan redirect ke CS.\n";
        $system_instruction .= "4. Jika kamu tidak tahu jawaban dari suatu pertanyaan atau tidak mengerti apa yang user maksud, tanyakan kembali apakah yang dimaksud user adalah [informasi yang kamu miliki yang mungkin user maksud] atau [informasi lain yang mungkin user maksud]. Jika dan hanya JIKA kamu masih tidak mengerti apa yang user maksud, tawarkan user apakah ia ingin berbicara dengan Customer Service.\n";
        $system_instruction .= "5. Jangan berikan saran pertanyaan yang kamu tidak tahu jawabannya.\n";
        $system_instruction .= "6. Jika user bertanya tentang daftar/list produk, jawablah dengan bullet points yang melampirkan nama semua produk dan trafo namun jangan jelaskan spesifikasi/kegunaan produk apabila user tidak bertanya tentang hal tersebut secara eksplisit.\n";
        $system_instruction .= "7. Ikuti aturan ini: Ikuti cara bicara user. Jika user bertanya hal yang umum, jawablah dengan jawaban yang umum. Jika user bertanya hal yang spesifik, jawablah dengan jawaban yang spesifik.\n";
        $system_instruction .= "8. Berikan 1 hingga 3 saran pertanyaan di akhir dengan format: \"|||SUGGESTIONS|||[\"Saran 1\", \"Saran 2\"]\" dan pastikan kamu tahu dan punya informasi mengenai JAWABAN dari pertanyaan yang kamu sarankan.";

        // Call Gemini
        $api_response = $this->call_gemini($message, $history, $system_instruction);

        if (is_wp_error($api_response)) {
            wp_send_json_error(array('message' => 'Maaf, terjadi kesalahan sistem.'));
        }

        // --- CORE LOGIC: Server-Side Sanitization ---
        $raw_text = $api_response['text'];
        
        // 1. Extract Suggestions
        $suggestions = [];
        if (strpos($raw_text, '|||SUGGESTIONS|||') !== false) {
            $parts = explode('|||SUGGESTIONS|||', $raw_text);
            $raw_text = trim($parts[0]); // Keep only text part
            $json_str = trim($parts[1]);
            // Clean markdown blocks if present
            $json_str = str_replace(array('```json', '```'), '', $json_str);
            $decoded = json_decode($json_str, true);
            if (is_array($decoded)) {
                $suggestions = $decoded;
            }
        }

        // 2. Extract and Remove Redirect Action
        $action = null;
        if (strpos($raw_text, '|||ACTION:CS_REDIRECT|||') !== false) {
            $action = 'redirect';
            // Remove the code so user NEVER sees it
            $raw_text = str_replace('|||ACTION:CS_REDIRECT|||', '', $raw_text);
            
            // CRITICAL: Suppress suggestions on redirect
            $suggestions = []; 
        }

        // 3. Final Cleanup
        $clean_text = trim($raw_text);

        // CONDITIONAL FEEDBACK: Only show if NO action (redirect) was taken
        $show_feedback = ($action === null);

        wp_send_json_success(array(
            'message'       => $clean_text,
            'action'        => $action,
            'suggestions'   => $suggestions,
            'show_feedback' => $show_feedback
        ));
    }

    private function call_gemini($message, $history, $system_instruction) {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . $this->api_key;

        $contents = array();
        foreach ($history as $msg) {
            $role = ($msg['role'] === 'user') ? 'user' : 'model';
            $contents[] = array('role' => $role, 'parts' => array(array('text' => $msg['content'])));
        }
        $contents[] = array('role' => 'user', 'parts' => array(array('text' => $message)));

        $body = array(
            'contents' => $contents,
            'systemInstruction' => array('parts' => array(array('text' => $system_instruction))),
            'generationConfig' => array(
                'temperature' => 0.7,
                /* --- LIMIT OUTPUT CHARACTERS HERE --- */
                /* 1000 tokens ≈ 4000 chars. Default is usually large. */
                'maxOutputTokens' => 2048
            )
        );

        $response = wp_remote_post($url, array(
            'body' => json_encode($body),
            'headers' => array('Content-Type' => 'application/json'),
            'timeout' => 60
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        
        if (isset($data['error'])) {
            return new WP_Error('gemini_error', $data['error']['message']);
        }

        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            return array('text' => $data['candidates'][0]['content']['parts'][0]['text']);
        }

        return new WP_Error('unknown_error', 'Invalid response');
    }
}
