const accountNav = document.getElementById('accountNav');

if (accountNav) {
    fetch('login.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'status' })
    })
        .then(async (response) => {
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to check login status');
            }

            if (!result.logged_in) return;

            const accountLink = document.createElement('a');
            const accountName = document.createElement('i');
            accountLink.href = 'profile.html';
            accountLink.append('👤 Profile: ');
            accountName.textContent = result.user?.username || result.username;
            accountLink.append(accountName);
            accountNav.replaceChildren(accountLink);
        })
        .catch((error) => console.error('Unable to check login status:', error));
}
