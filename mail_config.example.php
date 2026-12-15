<?php
// Copy this file to mail_config.php and fill in your own details.
// Used by forgot_password.php (PHPMailer over Gmail SMTP).
// Use a Gmail "App Password", not your normal password.
// mail_config.php is listed in .gitignore and must never be committed.
define('MAIL_FROM_ADDRESS', 'your-sender@gmail.com');
define('MAIL_FROM_NAME',    'TradeAvenue Consumer Goods Trading');
define('MAIL_APP_PASSWORD', 'your-16-character-app-password');
define('SYSTEM_URL',        'http://localhost/tradeavenue'); // base URL used in reset links
