document.getElementById('loginForm').addEventListener('submit', function(e) {
    e.preventDefault();

    // This grabs the data based on the "name" attributes in your HTML
    const formData = new FormData(this);

    fetch('login_process.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Redirects to dashboard.php
            window.location.href = data.redirect;
        } else {
            // Shows the error message from PHP (e.g., "User not found")
            alert(data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Server connection error.');
    });
});