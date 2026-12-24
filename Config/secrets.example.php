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

// Win Event (optional — defaults in Config/database.php keep mails and SMS in storage/, offline)
// define('MAIL_TRANSPORT', 'smtp');   // also send the event mails (ticket PDF attached) with the Gmail account above
// define('SMS_TRANSPORT', 'twilio');  // also send the event SMS with Twilio (twilio.com → Account SID / Auth Token)
// define('TWILIO_SID', '');           // Account SID (AC...)
// define('TWILIO_TOKEN', '');         // Auth Token ...
// define('TWILIO_API_KEY', '');       // ... or an API key (SK...)
// define('TWILIO_API_SECRET', '');    //     and its secret
// define('SMS_FROM', '+15005550006'); // your Twilio number

// Win Projects AI — Groq (console.groq.com → API Keys → Create API Key, free): AI summaries and reports
define('GROQ_API_KEY', '');
// define('GROQ_MODEL', 'openai/gpt-oss-120b');       // optional: preferred Groq chat model (default; others are tried if retired)

// 3am Win chatbot — its OWN Groq key (console.groq.com → API Keys → Create API Key), so the chat never uses
// the quota of the Win Projects AI texts. Same model as above (GROQ_MODEL). Empty = the chatbot answers "not configured".
define('GROQ_CHAT_API_KEY', '');

// Win News — community bad-word check (English, French, Arabic, Darija) and automatic translation: Groq again.
// Optional: empty = the key GROQ_API_KEY above is used. The live headlines need NO key (RSS feeds of the newspapers).
define('GROQ_NEWS_API_KEY', '');
// Win News — optional: any valid email raises the free quota of the second translation engine (MyMemory) from
// 5 000 to 50 000 characters a day. No account to create. The email is sent to mymemory.translated.net with each request.
define('MYMEMORY_EMAIL', '');

// Win Event — optional: votes needed before a citizen proposal goes to the administrator (default 20; 3 is handy for a demo).
// The map, the weather and the calendar need NO key.
// define('PROPOSAL_VOTES', 3);
