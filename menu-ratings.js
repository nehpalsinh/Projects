(function () {
    const ratingDataByItem = new Map();
    let userRatings = {};

    function updateRatingDisplay(card, data) {
        const display = card.querySelector('.menu-rating-summary');
        if (!display) return;
        display.textContent = data
            ? `★ ${data.average.toFixed(1)} / 5 (${data.count} ${data.count === 1 ? 'rating' : 'ratings'})`
            : 'Not rated yet';
    }

    function updateStars(card, selectedRating) {
        card.querySelectorAll('.menu-rating-star').forEach((button) => {
            const active = Number(button.dataset.rating) <= selectedRating;
            button.classList.toggle('selected', active);
            button.setAttribute('aria-pressed', String(Number(button.dataset.rating) === selectedRating));
        });
    }

    function showStatus(card, message, linkToLogin) {
        const status = card.querySelector('.menu-rating-status');
        status.replaceChildren();
        status.appendChild(document.createTextNode(message));
        if (linkToLogin) {
            const link = document.createElement('a');
            link.href = 'login.html?return=menu.html';
            link.textContent = ' Log in';
            status.appendChild(link);
        }
    }

    function renderCard(card) {
        if (!card.id || !card.querySelector('h3') || card.querySelector('.menu-rating')) return;

        const itemName = card.querySelector('h3').textContent.trim();
        const rating = document.createElement('div');
        rating.className = 'menu-rating';
        rating.setAttribute('role', 'group');
        rating.setAttribute('aria-label', `Rate ${itemName}`);

        const summary = document.createElement('span');
        summary.className = 'menu-rating-summary';
        summary.textContent = 'Loading ratings...';
        rating.appendChild(summary);

        const stars = document.createElement('div');
        stars.className = 'menu-rating-stars';
        for (let value = 1; value <= 5; value += 1) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'menu-rating-star';
            button.textContent = '★';
            button.dataset.rating = String(value);
            button.setAttribute('aria-label', `Rate ${itemName} ${value} out of 5 stars`);
            button.setAttribute('aria-pressed', 'false');
            button.addEventListener('click', async function () {
                const selectedRating = Number(button.dataset.rating);
                card.querySelectorAll('.menu-rating-star').forEach((star) => {
                    star.disabled = true;
                });
                showStatus(card, 'Saving your rating...', false);
                try {
                    const response = await fetch('menu-ratings.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ item_id: card.id, item_name: itemName, rating: selectedRating })
                    });
                    const result = await response.json();
                    if (response.status === 401) {
                        showStatus(card, result.message, true);
                        return;
                    }
                    if (!response.ok || !result.success) {
                        throw new Error(result.message || 'Unable to save your rating');
                    }

                    userRatings[card.id] = selectedRating;
                    showStatus(card, result.message, false);
                    await loadRatings();
                } catch (error) {
                    showStatus(card, error instanceof TypeError
                        ? 'Could not connect to the server. Open this page through XAMPP.'
                        : error.message, false);
                } finally {
                    card.querySelectorAll('.menu-rating-star').forEach((star) => {
                        star.disabled = false;
                    });
                }
            });
            stars.appendChild(button);
        }
        rating.appendChild(stars);

        const status = document.createElement('span');
        status.className = 'menu-rating-status';
        status.setAttribute('role', 'status');
        rating.appendChild(status);
        card.appendChild(rating);

        const data = ratingDataByItem.get(card.id);
        updateRatingDisplay(card, data);
        updateStars(card, userRatings[card.id] || 0);
    }

    async function loadRatings() {
        const response = await fetch('menu-ratings.php');
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Unable to load menu ratings');
        }
        ratingDataByItem.clear();
        Object.entries(result.ratings || {}).forEach(([itemId, data]) => {
            ratingDataByItem.set(itemId, data);
        });
        userRatings = result.user_ratings || {};
        document.querySelectorAll('.recipes .card').forEach((card) => {
            renderCard(card);
            updateRatingDisplay(card, ratingDataByItem.get(card.id));
            updateStars(card, userRatings[card.id] || 0);
        });
        window.dispatchEvent(new CustomEvent('menu-ratings-updated', { detail: result.ratings || {} }));
    }

    document.querySelectorAll('.recipes .card').forEach(renderCard);
    window.addEventListener('database-menu-loaded', () => {
        loadRatings().catch((error) => {
            console.error('Menu ratings refresh failed:', error);
        });
    });
    loadRatings().catch((error) => {
        console.error('Menu ratings load failed:', error);
        document.querySelectorAll('.menu-rating-summary').forEach((summary) => {
            summary.textContent = 'Ratings unavailable';
        });
    });
})();
