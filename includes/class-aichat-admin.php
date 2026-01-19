<?php
class AiChat_Admin {
    public function __construct() {
        add_action('admin_menu', array($this, 'add_menu_page'));
    }

    public function add_menu_page() {
        add_menu_page(
            'AI Chatbot Feedback',
            'AI Chatbot',
            'manage_options',
            'aichat-feedback',
            array($this, 'render_dashboard'),
            'dashicons-format-chat',
            25
        );
    }

    public function render_dashboard() {
        $log_file = AICHAT_PATH . 'feedback.log';
        $logs = [];
        
        if (file_exists($log_file)) {
            $lines = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines) {
                $logs = array_reverse($lines); // Show newest first
            }
        }
        
        ?>
        <div class="wrap">
            <h1>AI Chatbot Feedback Logs</h1>
            
            <?php if (empty($logs)) : ?>
                <p>Belum ada feedback yang masuk.</p>
            <?php else : ?>
                <table class="widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Type (UP/DOWN)</th>
                            <th>Message ID</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log) : 
                            // Expected format: "[2026-01-15 14:00:00] Feedback: UP | MsgID: msg-123"
                            preg_match('/\[(.*?)\] Feedback: (.*?) \| MsgID: (.*)/', $log, $matches);
                            if (count($matches) === 4) :
                        ?>
                            <tr>
                                <td><?php echo esc_html($matches[1]); ?></td>
                                <td>
                                    <?php 
                                    $type = trim($matches[2]);
                                    $color = ($type === 'UP') ? 'green' : 'red';
                                    echo "<strong style='color:$color'>" . esc_html($type) . "</strong>"; 
                                    ?>
                                </td>
                                <td><?php echo esc_html($matches[3]); ?></td>
                            </tr>
                        <?php else : ?>
                            <tr><td colspan="3"><?php echo esc_html($log); ?></td></tr>
                        <?php endif; endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
}
