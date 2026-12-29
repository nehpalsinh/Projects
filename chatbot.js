(function () {
    const chatbotButton = document.getElementById('chatbot-button');
    const chatbotBox = document.getElementById('chatbot-box');
    const chatbotClose = document.getElementById('chatbot-close');
    const chatbotMessages = document.getElementById('chatbot-messages');
    const chatbotInput = document.getElementById('chatbot-input');
    const chatbotSend = document.getElementById('chatbot-send');
    const chatbotMic = document.getElementById('chatbot-mic');
    const chatbotVoice = document.getElementById('chatbot-voice');
    const chatbotLanguage = document.getElementById('chatbot-language');

    if (!chatbotButton || !chatbotBox || !chatbotClose || !chatbotMessages || !chatbotInput || !chatbotSend) {
        return;
    }

    chatbotButton.type = 'button';
    chatbotButton.setAttribute('aria-label', 'Open restaurant assistant');
    chatbotButton.setAttribute('aria-expanded', 'false');
    chatbotBox.setAttribute('role', 'dialog');
    chatbotBox.setAttribute('aria-label', 'Restaurant assistant');
    chatbotBox.hidden = true;
    chatbotClose.setAttribute('role', 'button');
    chatbotClose.setAttribute('tabindex', '0');
    chatbotClose.setAttribute('aria-label', 'Close restaurant assistant');
    chatbotMessages.setAttribute('aria-live', 'polite');

    let menuItems = [
        { id: 'veg-pizza', name: 'Veg-Pizza', price: 8.99, category: 'pizza', aliases: ['veg pizza', 'vegetable pizza'] },
        { id: 'margharita', name: 'Margharita', price: 9.99, category: 'pizza', aliases: ['margherita', 'margarita'] },
        { id: 'italian-pizza', name: 'Italian Pizza', price: 10.99, category: 'pizza', aliases: ['italian pizza'] },
        { id: 'meat-pizza', name: 'Meat Pizza', price: 11.99, category: 'pizza', aliases: ['meat pizza'] },
        { id: 'Penne', name: 'Penne', price: 7.5, category: 'pasta', aliases: ['penne pasta'] },
        { id: 'Macaroni', name: 'Macaroni', price: 6.5, category: 'pasta', aliases: ['macaroni pasta', 'macaroni'] },
        { id: 'Fusilli', name: 'Fusilli', price: 7, category: 'pasta', aliases: ['fusilli pasta'] },
        { id: 'Rigatoni', name: 'Rigatoni', price: 8, category: 'pasta', aliases: ['rigatoni pasta'] },
        { id: 'Aloo Tikki Burger', name: 'Aloo Tikki Burger', price: 4.5, category: 'burger', aliases: ['aloo tikki burger', 'potato burger'] },
        { id: 'Veg Burger', name: 'Veg Burger', price: 4, category: 'burger', aliases: ['veg burger', 'vegetable burger'] },
        { id: 'Cheese Sandwich', name: 'Cheese Sandwich', price: 3.5, category: 'burger', aliases: ['cheese sandwich'] },
        { id: 'Paneer Sandwich', name: 'Paneer Sandwich', price: 4.5, category: 'burger', aliases: ['paneer sandwich'] },
        { id: 'Gujarati Thali', name: 'Gujarati Thali', price: 12, category: 'thali', aliases: ['gujarati thali'] },
        { id: 'Rajasthani Thali', name: 'Rajasthani Thali', price: 13, category: 'thali', aliases: ['rajasthani thali'] },
        { id: 'South Indian Thali', name: 'South Indian Thali', price: 11, category: 'thali', aliases: ['south indian thali'] },
        { id: 'Punjabi Thali', name: 'Punjabi Thali', price: 12.5, category: 'thali', aliases: ['punjabi thali'] }
    ];

    let categories = [
        { id: 'pizza', name: 'Pizza', pattern: /\b(pizza|पिज्जा|પિઝ્ઝા)\b/ },
        { id: 'pasta', name: 'Pasta', pattern: /\b(pasta|पास्ता|પાસ્તા)\b/ },
        { id: 'burger', name: 'Burger and sandwiches', pattern: /\b(burger|sandwich|सैंडविच|बर्गर|બર્ગર|સેન્ડવિચ)\b/ },
        { id: 'thali', name: 'Thali', pattern: /\b(thali|थाली|થાળી)\b/ }
    ];

    let speakReplies = false;
    let recognition = null;
    let isListening = false;
    let lastMenuItem = null;
    let lastCategory = null;
    let menuRatings = {};
    let ratingsLoadState = 'loading';
    let menuLoadState = 'loading';

    fetch('menu-ratings.php')
        .then(async (response) => {
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to load menu ratings');
            }
            menuRatings = result.ratings || {};
            ratingsLoadState = 'ready';
        })
        .catch((error) => {
            ratingsLoadState = 'error';
            console.error('Assistant could not load menu ratings:', error);
        });

    fetch('menu-api.php', { cache: 'no-store' })
        .then(async (response) => {
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to load the current menu');
            }
            menuItems = result.items.map((item) => ({
                id: item.id,
                name: item.name,
                price: Number(item.price),
                category: item.category_id,
                aliases: [item.name.toLowerCase()]
            }));
            const knownCategoryIds = new Set(categories.map((category) => category.id));
            categories = categories.concat(result.categories
                .filter((category) => !knownCategoryIds.has(category.id))
                .map((category) => ({ id: category.id, name: category.name, pattern: /$a/ })));
            menuLoadState = 'ready';
        })
        .catch((error) => {
            menuLoadState = 'error';
            console.error('Assistant could not load the current menu:', error);
        });

    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (chatbotMic && Recognition) {
        recognition = new Recognition();
        recognition.continuous = false;
        recognition.interimResults = false;
        recognition.maxAlternatives = 3;
        recognition.lang = chatbotLanguage?.value || 'en-IN';
        recognition.onstart = function () {
            isListening = true;
            chatbotMic.setAttribute('aria-pressed', 'true');
            chatbotMic.textContent = '⏹️';
            chatbotMic.setAttribute('aria-label', 'Stop voice input');
        };
        recognition.onresult = function (event) {
            const transcript = Array.from(event.results)
                .filter((result) => result.isFinal)
                .map((result) => result[0].transcript)
                .join(' ')
                .trim();
            if (!transcript) {
                addMessage('I did not catch that. Please try speaking again or type your question.', 'bot-message');
                return;
            }
            chatbotInput.value = transcript;
            sendMessage();
        };
        recognition.onerror = function (event) {
            const messages = {
                'not-allowed': 'Microphone access is blocked. Allow microphone access for this site in your browser settings, then try again.',
                'service-not-allowed': 'This browser does not allow its speech recognition service. Try the site in Chrome or Edge, or type your question.',
                'audio-capture': 'No microphone is available. Connect or enable a microphone, then try again.',
                'no-speech': 'I could not hear anything. Check your microphone and try speaking again, or type your question.',
                network: 'The speech recognition service could not connect. Check your internet connection and try again.',
                'language-not-supported': 'Speech recognition does not support the selected language in this browser. Choose another language or type your question.',
                aborted: 'Voice input was stopped. Tap the microphone to try again.'
            };
            const message = messages[event.error]
                || `Voice input failed (${event.error || 'unknown error'}). Check microphone permission and internet access, or type your question.`;
            addMessage(message, 'bot-message');
        };
        recognition.onend = function () {
            isListening = false;
            chatbotMic.setAttribute('aria-pressed', 'false');
            chatbotMic.textContent = '🎙️';
            chatbotMic.setAttribute('aria-label', 'Start voice input');
        };
    } else if (chatbotMic) {
        chatbotMic.disabled = true;
        chatbotMic.title = 'Voice input is not supported by this browser.';
        chatbotMic.setAttribute('aria-label', 'Voice input is not supported');
    }

    if (chatbotVoice && !('speechSynthesis' in window)) {
        chatbotVoice.disabled = true;
        chatbotVoice.title = 'Voice replies are not supported by this browser.';
        chatbotVoice.setAttribute('aria-label', 'Voice replies are not supported');
    }

    function setChatbotOpen(isOpen) {
        chatbotBox.hidden = !isOpen;
        chatbotButton.setAttribute('aria-expanded', String(isOpen));
        chatbotButton.setAttribute('aria-label', isOpen ? 'Close restaurant assistant' : 'Open restaurant assistant');
        if (isOpen) chatbotInput.focus();
        if (!isOpen && recognition && isListening) recognition.stop();
    }

    function addMessage(message, className, action) {
        const messageElement = document.createElement('div');
        messageElement.className = className;
        const text = document.createElement('span');
        text.textContent = message;
        messageElement.appendChild(text);
        if (action) {
            const link = document.createElement('a');
            link.className = 'chatbot-action';
            link.href = action.href;
            link.textContent = action.label;
            messageElement.appendChild(link);
        }
        chatbotMessages.appendChild(messageElement);
        chatbotMessages.scrollTop = chatbotMessages.scrollHeight;
    }

    function speak(message) {
        if (!speakReplies || !('speechSynthesis' in window)) return;
        window.speechSynthesis.cancel();
        const utterance = new SpeechSynthesisUtterance(message);
        utterance.lang = 'en-IN';
        const voice = window.speechSynthesis.getVoices().find((candidate) =>
            candidate.lang.toLowerCase() === utterance.lang.toLowerCase()
        );
        if (voice) utterance.voice = voice;
        window.speechSynthesis.speak(utterance);
    }

    function normalizeQuestion(question) {
        return question
            .toLowerCase()
            .normalize('NFKD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9\u0900-\u097f\u0a80-\u0aff\s]/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function getAvailableMenuItems() {
        return menuItems.slice();
    }

    function findMenuItem(question, normalizedQuestion) {
        return getAvailableMenuItems()
            .flatMap((item) => [item.name.toLowerCase(), ...(item.aliases || [])]
                .map((alias) => ({ item, alias: normalizeQuestion(alias) })))
            .filter(({ alias }) => alias.length > 2 && normalizedQuestion.includes(alias))
            .sort((left, right) => right.alias.length - left.alias.length)[0]?.item;
    }

    function findCategory(question) {
        const normalizedQuestion = normalizeQuestion(question);
        return categories.find((entry) => entry.pattern.test(normalizedQuestion)
            || (entry.id && !['pizza', 'pasta', 'burger', 'thali'].includes(entry.id)
                && normalizeQuestion(entry.name).length > 2
                && normalizedQuestion.includes(normalizeQuestion(entry.name))))
            || (question.includes('પિઝ્ઝા') || question.includes('પિઝા') ? categories[0]
                : question.includes('પાસ્તા') ? categories[1]
                    : question.includes('બર્ગર') || question.includes('સેન્ડવિચ') ? categories[2]
                        : question.includes('થાળી') ? categories[3]
                            : question.includes('पिज्जा') ? categories[0]
                                : question.includes('पास्ता') ? categories[1]
                                    : question.includes('बर्गर') || question.includes('सैंडविच') ? categories[2]
                                        : question.includes('थाली') ? categories[3] : null);
    }

    function itemMatchesCategory(item, category) {
        if (item.category && (item.category === category.id || item.category === category.name)) return true;
        const name = item.name.toLowerCase();
        if (category.name === 'Pizza') return name.includes('pizza');
        if (category.name === 'Pasta') return ['penne', 'macaroni', 'fusilli', 'rigatoni', 'pasta'].some((pasta) => name.includes(pasta));
        if (category.name === 'Burger and sandwiches') return /burger|sandwich/i.test(name);
        if (category.name === 'Thali') return name.includes('thali');
        return item.category === category.id || item.category === category.name;
    }

    function getItemsInCategory(category) {
        return getAvailableMenuItems().filter((item) => itemMatchesCategory(item, category));
    }

    function getCategoryForItem(item) {
        const savedCategory = categories.find((category) => category.id === item.category);
        if (savedCategory) return savedCategory;

        const nameCategory = findCategory(item.name);
        if (nameCategory) return nameCategory;
        return null;
    }

    function getResponse(question) {
        const normalizedQuestion = normalizeQuestion(question);
        const englishQuestion = question.toLowerCase();
        let matchedItem = findMenuItem(question, normalizedQuestion);
        const asksPrice = /\b(price|cost|how much|rate|rupees|kitna|keemat|daam|price|bhav|kimat)\b/.test(normalizedQuestion)
            || /[₹]|ભાવ|કિંમત|कितना|कीमत|दाम/.test(question);
        const asksRating = /\b(rating|rated|stars?|review|recommended|recommendation|popular|favorite|favourite|best|top)\b/.test(normalizedQuestion)
            || /રેટિંગ|સ્ટાર|લોકપ્રિય|સૌથી સારું|रेटिंग|स्टार|लोकप्रिय|सबसे अच्छा/.test(question);
        const category = findCategory(question) || (/\b(it|that|this one|same one)\b/.test(normalizedQuestion) ? lastCategory : null);
        const menuItemsNow = getAvailableMenuItems();
        const mentionsBudget = /\b(cheap|cheapest|lowest|low price|affordable|budget|sasta|sasti|saste|સસ્તું|સસ્તી|સૌથી ઓછું|सस्ता|सस्ती|सबसे सस्ता|कम कीमत)\b/.test(normalizedQuestion)
            || /સસ્તું|સસ્તી|સૌથી ઓછું|સૌથી સસ્તું|સૌથી સસ્તી|सबसे सस्ता|सबसे सस्ती/.test(question);
        const mentionsHighestPrice = /\b(expensive|costliest|highest price|most costly|mahanga|મોંઘું|મોંઘી|महंगा|महंगी|सबसे महंगा)\b/.test(normalizedQuestion)
            || /મોંઘું|મોંઘી|સૌથી મોંઘું|સૌથી મોંઘી|सबसे महंगा|सबसे महंगी/.test(question);
        const asksForVegetarian = /\b(veg|vegetarian|શાકાહારી|શાક|शाकाहारी|शाक)\b/.test(normalizedQuestion)
            || /શાકાહારી|શાક|શાકવાળું|શાકવાળી|शाकाहारी|शाक/.test(question);

        if (menuLoadState !== 'ready' && (asksRating || asksPrice || category
            || /\b(menu|food|dish|eat|pizza|pasta|burger|sandwich|thali|cheap|cheapest|expensive)\b/.test(normalizedQuestion))) {
            return {
                message: menuLoadState === 'loading'
                    ? 'I am loading the current menu. Please ask again in a moment.'
                    : 'I could not load the current menu from the database. Please try again later or check the menu page.',
                action: { label: 'View menu', href: 'menu.html' }
            };
        }

        if (matchedItem && asksPrice) {
            lastMenuItem = matchedItem;
            lastCategory = category;
            return {
                message: `${matchedItem.name} costs ₹${matchedItem.price.toFixed(2)}. Menu prices may change; please check the menu for the latest details.`,
                action: { label: 'View menu', href: 'menu.html' }
            };
        }

        if (/^(hi|hello|hey|hii|namaste|kem cho)$/.test(normalizedQuestion) || ['નમસ્તે', 'કેમ છો', 'नमस्ते'].includes(question.trim().toLowerCase())) {
            return { message: 'Hello! I can help with menu items and prices, reservations, ordering, and contact details. You can type a question or use the microphone.' };
        }

        if (/\b(thank|thanks|thank you|dhanyavad|shukriya)\b/.test(normalizedQuestion) || question.includes('આભાર') || question.includes('धन्यवाद')) {
            return { message: 'You are welcome! We look forward to serving you at The Golden Spoon.' };
        }

        if (asksRating) {
            if (ratingsLoadState === 'loading') {
                return { message: 'I am loading the latest customer ratings. Please ask again in a moment.' };
            }
            if (ratingsLoadState === 'error') {
                return { message: 'I could not load customer ratings right now. Please check the menu page or try again shortly.', action: { label: 'View menu', href: 'menu.html' } };
            }

            if (matchedItem && (/\b(rating|rated|stars?|review)\b/.test(normalizedQuestion)
                || /રેટિંગ|સ્ટાર|रेटिंग|स्टार/.test(question))) {
                const itemRating = menuRatings[matchedItem.id];
                if (!itemRating) {
                    return { message: `${matchedItem.name} has not been rated yet. Log in and rate it on the menu to help other customers choose.`, action: { label: 'Rate this item', href: 'menu.html' } };
                }
                return {
                    message: `${matchedItem.name} is rated ${Number(itemRating.average).toFixed(1)} out of 5 from ${itemRating.count} ${itemRating.count === 1 ? 'customer rating' : 'customer ratings'}.`,
                    action: { label: 'View menu', href: 'menu.html' }
                };
            }

            const rankingCategory = category || (matchedItem ? getCategoryForItem(matchedItem) : null);
            let rankingItems = (rankingCategory
                ? getItemsInCategory(rankingCategory)
                : menuItemsNow);
            if (asksForVegetarian) {
                rankingItems = rankingItems.filter((item) => !/\b(meat|chicken|beef|fish|seafood|non.?veg)\b/i.test(item.name));
            }
            const itemsToRank = rankingItems
                .map((item) => ({ item, rating: menuRatings[item.id] }))
                .filter((entry) => entry.rating && entry.rating.count > 0)
                .sort((left, right) => Number(right.rating.average) - Number(left.rating.average)
                    || Number(right.rating.count) - Number(left.rating.count));
            if (!itemsToRank.length) {
                return { message: `There are no customer ratings${rankingCategory ? ` for ${rankingCategory.name.toLowerCase()}` : ''} yet, so I cannot recommend a top-rated item. Log in and rate menu items to help build reliable recommendations.`, action: { label: 'Rate menu items', href: 'menu.html' } };
            }
            const topRated = itemsToRank[0];
            lastMenuItem = topRated.item;
            lastCategory = rankingCategory;
            return {
                message: `${topRated.item.name} is currently the top-rated${rankingCategory ? ` ${rankingCategory.name.toLowerCase()}` : ''} item at ${Number(topRated.rating.average).toFixed(1)} out of 5 from ${topRated.rating.count} ${topRated.rating.count === 1 ? 'customer rating' : 'customer ratings'}.`,
                action: { label: 'View menu', href: 'menu.html' }
            };
        }

        if (!matchedItem && lastMenuItem && (asksPrice || /^(and|what about|how about|price|its price|iska price|iska daam|ane|આનો ભાવ|इसकी कीमत)\b/.test(normalizedQuestion))) {
            matchedItem = lastMenuItem;
            if (asksPrice || /price|daam|bhav|kimat|કિંમત|ભાવ|कीमत|दाम/.test(normalizedQuestion)) {
                return {
                    message: `${matchedItem.name} costs ₹${matchedItem.price.toFixed(2)}. Would you like to compare it with another dish?`,
                    action: { label: 'View menu', href: 'menu.html' }
                };
            }
        }

        if (mentionsBudget || mentionsHighestPrice) {
            let itemsToCompare = category ? getItemsInCategory(category) : menuItemsNow;
            if (asksForVegetarian) {
                itemsToCompare = itemsToCompare.filter((item) => !/\b(meat|chicken|beef|fish|seafood|non.?veg)\b/i.test(item.name));
            }
            if (!itemsToCompare.length) {
                return { message: `I could not find any matching${asksForVegetarian ? ' vegetarian' : ''}${category ? ` ${category.name.toLowerCase()}` : ''} items on the current menu. Please check the menu for available dishes.`, action: { label: 'Browse menu', href: 'menu.html' } };
            }
            const sortedItems = itemsToCompare.slice().sort((left, right) => left.price - right.price);
            const selectedItem = mentionsBudget ? sortedItems[0] : sortedItems[sortedItems.length - 1];
            lastMenuItem = selectedItem;
            lastCategory = category;
            return {
                message: `${mentionsBudget ? 'The lowest-priced' : 'The highest-priced'}${category ? ` ${category.name.toLowerCase()}` : ''} item is ${selectedItem.name} at ₹${selectedItem.price.toFixed(2)}. These are menu prices; please check the menu for the latest details.`,
                action: { label: 'Browse menu', href: 'menu.html' }
            };
        }

        const mentionedItems = menuItemsNow.filter((item) => [item.name, ...(item.aliases || [])]
            .some((alias) => normalizeQuestion(alias).length > 2 && normalizedQuestion.includes(normalizeQuestion(alias))));
        if (/\b(compare|difference|versus|vs)\b/.test(normalizedQuestion) && mentionedItems.length >= 2) {
            const [firstItem, secondItem] = mentionedItems.sort((left, right) => right.name.length - left.name.length);
            const difference = Math.abs(firstItem.price - secondItem.price);
            lastMenuItem = secondItem;
            return {
                message: `${firstItem.name} is ₹${firstItem.price.toFixed(2)} and ${secondItem.name} is ₹${secondItem.price.toFixed(2)}. The price difference is ₹${difference.toFixed(2)}.`,
                action: { label: 'View menu', href: 'menu.html' }
            };
        }

        if (matchedItem) {
            lastMenuItem = matchedItem;
            lastCategory = category;
            return {
                message: `${matchedItem.name} is on our menu for ₹${matchedItem.price.toFixed(2)}. Would you like to see the full menu?`,
                action: { label: 'View menu', href: 'menu.html' }
            };
        }

        if (category) {
            lastCategory = category;
            const itemsInCategory = getItemsInCategory(category);
            const list = itemsInCategory.map((item) => `${item.name} (₹${item.price.toFixed(2)})`).join(', ');
            return {
                message: list
                    ? `${category.name} options: ${list}. Open the menu to browse and order.`
                    : `There are no ${category.name.toLowerCase()} items currently listed. Please check the menu for available dishes.`,
                action: { label: 'Browse menu', href: 'menu.html' }
            };
        }

        if (/\b(menu|food|dish|eat|khana|khan|jamvanu|jamva)\b/.test(normalizedQuestion)
            || ['ભોજન', 'ખાવાનું', 'મેનુ', 'खाना', 'भोजन'].some((term) => question.includes(term))) {
            const availableItems = getAvailableMenuItems();
            const itemSummary = availableItems.length
                ? `Current items include ${availableItems.slice(0, 6).map((item) => item.name).join(', ')}${availableItems.length > 6 ? ', and more' : ''}.`
                : 'There are no menu items listed right now.';
            return {
                message: `${itemSummary} Ask about a dish for its listed price, or open the menu to browse all items.`,
                action: { label: 'Browse menu', href: 'menu.html' }
            };
        }

        if (/\b(reserv|reservation|reserve|book|booking|table)\b/.test(normalizedQuestion)
            || ['બુક', 'રિઝર્વેશન', 'आरक्षण', 'बुकिंग', 'टेबल'].some((term) => question.includes(term))) {
            return {
                message: 'To request a table, open Reservations and submit your name, email, 10-digit phone number, guest count, reservation date and visit time, and reservation type.',
                action: { label: 'Open reservations', href: 'Resevation.html' }
            };
        }

        if (/\b(order|delivery|deliver|checkout|pay|payment|upi|cash)\b/.test(normalizedQuestion)
            || ['ઓર્ડર', 'ચુકવણી', 'ऑर्डर'].some((term) => question.includes(term))) {
            return {
                message: 'To place an order, choose dishes on the menu and tap Pay. You must be logged in; checkout fills your saved name, phone, and address. UPI payments are checked manually, or choose cash on delivery.',
                action: { label: 'Open menu', href: 'menu.html' }
            };
        }

        if (/\b(hour|hours|open|opening|close|closing|timing|time|samay|ketla|ketli)\b/.test(normalizedQuestion)
            || /\b(kyare|khule|khullu|band)\b/.test(normalizedQuestion)
            || ['સમય', 'समय', 'कब खुलता', 'ક્યારે ખુલ્લું'].some((term) => question.includes(term))) {
            return {
                message: 'Restaurant hours listed on our contact page are Monday–Friday 10:00 AM–11:00 PM, Saturday 11:00 AM–12:00 AM, and Sunday 11:00 AM–10:00 PM.',
                action: { label: 'Contact details', href: 'contact.html' }
            };
        }

        if (/\b(contact|phone|call|email|location|address|where|kyan)\b/.test(normalizedQuestion)
            || ['ક્યાં', 'સરનામું', 'संपर्क', 'फोन', 'पता', 'लोकेशन'].some((term) => question.includes(term))) {
            return {
                message: 'Contact details listed on our site: +1 (555) 123-4567 and +1 (555) 987-6543; info@restaurant.com. Address: 123 Restaurant Street, Food City, FC 12345, Country.',
                action: { label: 'Contact page', href: 'contact.html' }
            };
        }

        if (/\b(login|sign in|signup|account|profile|logout)\b/.test(normalizedQuestion)
            || question.includes('लॉगिन') || question.includes('પ્રોફાઇલ')) {
            return {
                message: 'Use the Login page to sign in, or create an account there. After login, open Profile to see your saved account details.',
                action: { label: 'Login', href: 'login.html' }
            };
        }

        if (/\b(help|madad|sahay)\b/.test(normalizedQuestion) || question.includes('મદદ') || question.includes('मदद')) {
            return {
                message: 'Try asking: “How much is Veg Pizza?”, “Book a table”, “How do I order?”, “What are your hours?”, or “Where are you located?”.'
            };
        }

        return {
            message: 'I could not match that question to the restaurant information I have. Try asking about a menu item or price, reservations, ordering, opening hours, phone, email, or address.'
        };
    }

    function sendMessage() {
        const question = chatbotInput.value.trim();
        if (!question) return;

        addMessage(question, 'user-message');
        chatbotInput.value = '';
        const response = getResponse(question);
        addMessage(response.message, 'bot-message', response.action);
        speak(response.message);
    }

    chatbotButton.addEventListener('click', function () {
        setChatbotOpen(chatbotBox.hidden);
    });

    chatbotClose.addEventListener('click', function () {
        setChatbotOpen(false);
    });

    chatbotClose.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            setChatbotOpen(false);
        }
    });

    chatbotSend.addEventListener('click', sendMessage);

    chatbotInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            sendMessage();
        }
    });

    chatbotMic?.addEventListener('click', function () {
        if (!recognition) return;
        if (isListening) {
            recognition.stop();
            return;
        }
        recognition.lang = chatbotLanguage?.value || 'en-IN';
        try {
            recognition.start();
        } catch (error) {
            console.error('Could not start voice input:', error);
            addMessage('Voice input could not start. Please try again or type your question.', 'bot-message');
        }
    });

    chatbotVoice?.addEventListener('click', function () {
        if (!('speechSynthesis' in window)) return;
        speakReplies = !speakReplies;
        chatbotVoice.textContent = speakReplies ? '🔊' : '🔇';
        chatbotVoice.setAttribute('aria-pressed', String(speakReplies));
        chatbotVoice.setAttribute('aria-label', speakReplies ? 'Turn voice replies off' : 'Turn voice replies on');
        chatbotVoice.title = speakReplies ? 'Voice replies are on' : 'Voice replies are off';
        if (!speakReplies) window.speechSynthesis.cancel();
    });
})();
