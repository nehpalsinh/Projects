(function () {
    if (document.getElementById('chatbot-button')) return;

    const launcher = document.createElement('button');
    launcher.id = 'chatbot-button';
    launcher.type = 'button';
    launcher.textContent = '💬';

    const panel = document.createElement('div');
    panel.id = 'chatbot-box';
    panel.innerHTML = `
        <div id="chatbot-header">
            Restaurant Assistant
            <span id="chatbot-close">×</span>
        </div>
        <div id="chatbot-messages">
            <div class="bot-message">
                👋 Hi! I can help with menu items and prices, reservations, orders, and restaurant contact details.
            </div>
        </div>
        <div id="chatbot-input-area">
            <select id="chatbot-language" aria-label="Voice input language">
                <option value="en-IN">English</option>
                <option value="hi-IN">हिन्दी</option>
                <option value="gu-IN">ગુજરાતી</option>
            </select>
            <input type="text" id="chatbot-input" placeholder="Ask about menu, prices, booking..." aria-label="Ask the restaurant assistant">
            <button id="chatbot-mic" type="button" aria-label="Start voice input" title="Speak">🎙️</button>
            <button id="chatbot-voice" type="button" aria-label="Turn voice replies on" aria-pressed="false" title="Voice replies">🔇</button>
            <button id="chatbot-send" type="button">Send</button>
        </div>
    `;

    document.body.append(launcher, panel);

    const stylesheet = document.createElement('link');
    stylesheet.rel = 'stylesheet';
    stylesheet.href = 'chatbot.css';
    document.head.appendChild(stylesheet);

    const assistant = document.createElement('script');
    assistant.src = 'chatbot.js';
    assistant.async = false;
    document.body.appendChild(assistant);
})();
