<?php
/**
 * Config/secrets.example.php — TEMPLATE of the private keys (this file IS pushed, with empty values).
 * 1. Copy it to Config/secrets.php (that copy is in .gitignore and never pushed)
 * 2. Fill in your own values. An empty value simply disables the feature.
 */

// Gmail account that sends the password-reset codes (Google App password, 16 characters)
define('MAIL_USERNAME', '');   // e.g. 'winwselna.team@gmail.com'
define('MAIL_PASSWORD', '');   // e.g. 'abcd efgh ijkl mnop'

// Face++ (faceplusplus.com → Console → API Key) — face login
define('FACEPP_API_KEY', '');
define('FACEPP_API_SECRET', '');
