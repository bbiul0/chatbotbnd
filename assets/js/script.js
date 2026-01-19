jQuery(document).ready(function ($) {
    const chatContainer = $('#aichat-container');
    const messagesDiv = $('#aichat-messages');
    const inputField = $('#aichat-input');
    const sendBtn = $('#aichat-send');
    // Removed static typingIndicator reference

    let history = [];

    // Toggle Chat
    $('#aichat-toggle').on('click', function () {
        chatContainer.slideToggle(300);

        // Initial Greeting Check (wait for slide to start/finish isn't strictly necessary for logic)
        if (messagesDiv.children().length === 0) {
            addBotMessage("Halo! Ada yang bisa saya bantu hari ini?", ["Tentang Perusahaan", "Daftar Produk"], false);
        }
    });

    $('#aichat-close').on('click', function () {
        chatContainer.slideUp(300);
    });

    // Operator Button (Hubungi CS)
    $('#aichat-operator').on('click', function () {
        addSystemMessage("Mengarahkan ke WhatsApp CS...");
        window.open(aichatData.whatsappLink, '_blank');
    });

    // Send Message
    function sendMessage() {
        const msg = inputField.val().trim();
        if (!msg) return;

        // Add User Message
        addUserMessage(msg);
        inputField.val('');
        history.push({ role: 'user', content: msg });

        // Show Typing
        showTyping();
        inputField.prop('disabled', true);
        scrollToBottom();

        // AJAX Request
        $.ajax({
            url: aichatData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aichat_send',
                nonce: aichatData.nonce,
                message: msg,
                history: JSON.stringify(history)
            },
            success: function (res) {
                hideTyping();
                inputField.prop('disabled', false);
                inputField.focus();

                if (res.success) {
                    const data = res.data;

                    // 1. Add Bot Message (Clean Text)
                    addBotMessage(data.message, data.suggestions, data.show_feedback);
                    history.push({ role: 'model', content: data.message });

                    // 2. Handle Action (Redirect)
                    if (data.action === 'redirect') {
                        setTimeout(() => {
                            $('#aichat-operator').click(); // Trigger the button click
                        }, 1000);
                    }
                } else {
                    addBotMessage("Maaf, terjadi kesalahan. Silakan coba lagi.", [], false);
                }
            },
            error: function () {
                hideTyping();
                inputField.prop('disabled', false);
                addBotMessage("Maaf, koneksi terputus.", [], false);
            }
        });
    }

    sendBtn.on('click', sendMessage);
    inputField.on('keypress', function (e) {
        if (e.which === 13) sendMessage();
    });

    // Suggestions Click
    $(document).on('click', '.aichat-suggestion-btn', function () {
        inputField.val($(this).text());
        sendMessage();
    });

    // Feedback Click
    // Feedback Click
    window.sendFeedback = function (id, type) {
        const btn = $(`#${id} .aichat-feedback-btn.${type}`);
        $(`#${id} .aichat-feedback-btn`).removeClass('active');
        btn.addClass('active');

        $.post(aichatData.ajaxUrl, {
            action: 'aichat_feedback',
            nonce: aichatData.nonce,
            message_id: id,
            feedback_type: type
        }, function (res) {
            if (res.success && res.data && res.data.message) {
                // Display the feedback response from bot
                // Don't show feedback buttons for this response key (false)
                addBotMessage(res.data.message, res.data.suggestions || [], false);
            }
        });
    };

    // --- VIEW HELPERS --- //

    function addUserMessage(text) {
        const html = `<div class="aichat-message aichat-message-user">
            <div class="aichat-message-content"><p>${escapeHtml(text)}</p></div>
        </div>`;
        messagesDiv.append(html);
        scrollToBottom();
    }

    function addBotMessage(text, suggestions = [], showFeedback = true) {
        const parsedText = parseMarkdown(text);
        const msgId = 'msg-' + Date.now();

        let feedbackHtml = '';
        if (showFeedback) {
            feedbackHtml = `
            <div class="aichat-feedback">
                <button class="aichat-feedback-btn up" onclick="sendFeedback('${msgId}', 'up')">
                    <span class="material-symbols-rounded">thumb_up</span>
                </button>
                <button class="aichat-feedback-btn down" onclick="sendFeedback('${msgId}', 'down')">
                    <span class="material-symbols-rounded">thumb_down</span>
                </button>
            </div>`;
        }

        let html = `<div class="aichat-message aichat-message-bot" id="${msgId}">
            <div class="aichat-message-content">${parsedText}</div>
            ${feedbackHtml}
        `;

        if (suggestions && suggestions.length > 0) {
            html += `<div class="aichat-suggestions">`;
            suggestions.forEach(s => {
                if (s && s.trim() !== "") {
                    html += `<button class="aichat-suggestion-btn">${escapeHtml(s)}</button>`;
                }
            });
            html += `</div>`;
        }

        html += `</div>`;
        messagesDiv.append(html);
        scrollToBottom();
    }

    function addSystemMessage(text) {
        const html = `<div class="aichat-message aichat-message-bot" style="font-style:italic; color:#666; font-size:12px;">
            <div class="aichat-message-content">${escapeHtml(text)}</div>
        </div>`;
        messagesDiv.append(html);
        scrollToBottom();
    }

    function scrollToBottom() {
        // Use a small timeout to ensure content is rendered
        setTimeout(() => {
            messagesDiv.scrollTop(messagesDiv[0].scrollHeight);
        }, 10);
    }

    function showTyping() {
        const html = `
            <div class="aichat-message aichat-message-bot" id="aichat-typing">
                 <div class="aichat-message-content" style="background:transparent; border:none; padding:0;">
                    <div class="aichat-typing">
                        <span></span><span></span><span></span>
                    </div>
                </div>
            </div>
        `;
        messagesDiv.append(html);
        scrollToBottom();
    }

    function hideTyping() {
        $('#aichat-typing').remove();
    }

    // --- UTILS --- //

    function escapeHtml(text) {
        if (!text) return '';
        return text
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function parseMarkdown(text) {
        if (!text) return '';

        // 1. Escape HTML first (Security)
        let md = escapeHtml(text);

        // 2. Code Blocks (```code```)
        md = md.replace(/```(\w*)\n([\s\S]*?)```/g, '<pre><code class="language-$1">$2</code></pre>');
        md = md.replace(/```([\s\S]*?)```/g, '<pre><code>$1</code></pre>');

        // 3. Inline Code (`code`)
        md = md.replace(/`(.*?)`/g, '<code>$1</code>');

        // 4. Headers (#)
        md = md.replace(/^### (.*$)/gim, '<h3>$1</h3>');
        md = md.replace(/^## (.*$)/gim, '<h2>$1</h2>');
        md = md.replace(/^# (.*$)/gim, '<h1>$1</h1>');

        // 5. Bold & Italic
        md = md.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
        md = md.replace(/\*(.*?)\*/g, '<em>$1</em>');
        md = md.replace(/__(.*?)__/g, '<strong>$1</strong>');
        md = md.replace(/_(.*?)_/g, '<em>$1</em>');

        // 6. Links [text](url)
        md = md.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');

        // 7. Blockquotes (> text)
        md = md.replace(/^> (.*$)/gim, '<blockquote>$1</blockquote>');

        // 8. Lists (Bulleted and Numbered) with Nesting Support
        const lines = md.split('\n');
        let html = '';
        let stack = []; // Array of { type: 'ul'|'ol', indent: number }

        lines.forEach(line => {
            // Count leading spaces for indentation (assuming tab=4 spaces if tabs exist, but simple space count usually works)
            const indentMatch = line.match(/^(\s*)/);
            const indent = indentMatch ? indentMatch[1].length : 0;

            const trimmed = line.trim();
            if (!trimmed) return; // Skip empty lines

            // Determine line type
            let type = null;
            let content = '';

            // Check for tags from previous regex steps (headers, pre, blockquotes)
            if (trimmed.startsWith('<h') || trimmed.startsWith('<pre') || trimmed.startsWith('<blockquote')) {
                // Close all open lists
                while (stack.length > 0) {
                    html += `</${stack.pop().type}>`;
                }
                html += trimmed;
                return;
            }

            // Check List Markers
            if (/^[\*\-]\s+/.test(trimmed)) {
                type = 'ul';
                content = trimmed.replace(/^[\*\-]\s+/, '');
            } else if (/^\d+\.\s+/.test(trimmed)) {
                type = 'ol';
                content = trimmed.replace(/^\d+\.\s+/, '');
            }

            if (type) {
                // List Item Found

                // 1. Determine stack adjustments
                if (stack.length === 0) {
                    // Start new list
                    stack.push({ type: type, indent: indent });
                    html += `<${type}><li>${content}</li>`;
                } else {
                    const last = stack[stack.length - 1];

                    if (indent > last.indent) {
                        // Nested list
                        stack.push({ type: type, indent: indent });
                        // We need to append the new list INSIDE the previous LI? 
                        // HTML5 allows UL inside LI or UL directly inside UL? 
                        // Correct structure: <ul><li>Parent <ul><li>Child</li></ul></li></ul>
                        // But strictly parsing line-by-line is hard to close the LI perfectly.
                        // Simplified approach: just append <type>
                        html += `<${type}><li>${content}</li>`;
                    } else if (indent < last.indent) {
                        // Close levels until we match indent or empty
                        while (stack.length > 0 && stack[stack.length - 1].indent > indent) {
                            html += `</${stack.pop().type}>`;
                        }

                        // If we closed everything, or start new
                        if (stack.length === 0 || stack[stack.length - 1].indent < indent) {
                            // Should rarely happen if spacing is consistent, treat as new/current
                            if (stack.length > 0 && stack[stack.length - 1].type !== type) {
                                // Mismatch type at same level? Close and reopen
                                html += `</${stack.pop().type}>`;
                                html += `<${type}><li>${content}</li>`;
                                stack.push({ type: type, indent: indent });
                            } else {
                                // Same level continue
                                html += `<li>${content}</li>`;
                                if (stack.length === 0) stack.push({ type: type, indent: indent }); // Safety
                            }
                        } else {
                            // Matched level
                            if (stack[stack.length - 1].type !== type) {
                                // Close mismatch, open new
                                html += `</${stack.pop().type}>`;
                                stack.push({ type: type, indent: indent });
                                html += `<${type}>`;
                            }
                            html += `<li>${content}</li>`;
                        }
                    } else {
                        // Same indentation level
                        if (last.type !== type) {
                            // Switch list type (e.g. was ul, now ol at same level)
                            html += `</${stack.pop().type}>`;
                            html += `<${type}>`;
                            stack.push({ type: type, indent: indent });
                        }
                        html += `<li>${content}</li>`;
                    }
                }
            } else {
                // Non-list line (Paragraph)
                while (stack.length > 0) {
                    html += `</${stack.pop().type}>`;
                }

                // If it's HTML tag
                if (trimmed.startsWith('<')) {
                    html += trimmed;
                } else {
                    html += `<p>${trimmed}</p>`;
                }
            }
        });

        while (stack.length > 0) {
            html += `</${stack.pop().type}>`;
        }

        return html;
    }
});
