# French Flash Cards

French Flash Cards is a complete LAMP web app for building a custom English-to-French vocabulary list and studying it as randomized flash cards.

## Features

- Secure PHP session login with forced first-login password change
- Password hashing with `password_hash()` and `password_verify()`
- Basic login throttling through `audit_log`
- PDO-only MySQL/MariaDB access
- CSRF protection for forms and AJAX endpoints
- Vocabulary add, edit, delete, activate/deactivate, search, and reset
- Vocabulary lists, flashcard progress, and completion state are scoped per user
- User menu with password change and persistent per-user dark mode
- Admin user create, edit, delete, role assignment, and password reset
- Bulk import for `English,French` rows
- English-only vocabulary entries are translated to French server-side with a real translation provider
- Randomized flashcard sessions with French-to-English and English-to-French modes
- Completed cards are removed from active study rotation until reset
- Optional French TTS pronunciation with OpenAI-compatible providers or a local llama.cpp/OuteTTS wrapper
- Cached MP3/WAV pronunciation files in `storage/tts/`
- Bootstrap 5.3 responsive layout and toast notifications
- Vanilla JavaScript for app behavior, with jQuery/DataTables used on Admin tables

## Requirements

- Ubuntu 24.04
- Apache
- MariaDB or MySQL
- PHP 8.3 or compatible PHP 8.x
- PHP extensions: `pdo_mysql`, `curl`, `mbstring`, `xml`
- Internet access for Bootstrap 5.3, jQuery, and DataTables CDN assets unless you choose to self-host them
- Optional for local TTS testing: Docker with NVIDIA GPU support for the `llamacpp-fr/` wrapper stack

## Installation

This installer assumes Apache, PHP, and MySQL are already installed and running. It does not install, remove, upgrade, replace, enable, disable, start, stop, or reload system packages or services.

From the project directory on the Ubuntu server:

```bash
chmod +x install.sh
sudo ./install.sh
```

The installer uses these defaults:

```bash
APP_DIR="/var/www/html/frenchflash"
APP_URL="http://localhost/frenchflash/"
DB_NAME="frenchflash"
DB_USER="apache"
DB_PASS="apache"
DB_HOST="localhost"
ADMIN_USER="admin"
ADMIN_PASS="ChangeMe123!"
```

After installation, open:

```text
http://localhost/frenchflash/
```

Default login:

```text
Username: admin
Password: ChangeMe123!
```

The app forces a password change on first login. New passwords must be at least 10 characters and include uppercase, lowercase, number, and special character.

## Apache Virtual Host Example

The installer works under `/var/www/html/frenchflash`. For a dedicated host, create `/etc/apache2/sites-available/frenchflash.conf`:

```apache
<VirtualHost *:80>
    ServerName frenchflash.local
    DocumentRoot /var/www/html/frenchflash

    <Directory /var/www/html/frenchflash>
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/frenchflash-error.log
    CustomLog ${APACHE_LOG_DIR}/frenchflash-access.log combined
</VirtualHost>
```

Enable it:

```bash
sudo a2ensite frenchflash.conf
sudo systemctl reload apache2
```

## Database Setup

The schema is in [database/schema.sql](database/schema.sql). The installer creates the database, imports the schema, grants the configured MySQL user, inserts the default admin account, and seeds the admin user's default TTS provider settings.

If you change database credentials, update both [install.sh](install.sh) and [includes/config.php](includes/config.php).

## Styling

This build uses Bootstrap 5.3 as requested during setup clarification. Project-specific styles live in [assets/css/output.css](assets/css/output.css), with [assets/css/input.css](assets/css/input.css) kept as the source override file. There is no Node/Tailwind build step.

## Adding Vocabulary

Open Admin, then use the Vocabulary tab to add English text. The app translates it to French server-side before saving. Each user manages their own vocabulary list; existing English phrases are unique per user, so the same English word can exist separately for different users.

The table supports:

- Edit
- Delete
- Activate or deactivate
- Reset one completed card
- Search/filter
- Reset all completed cards

## Managing Users

Open Admin, then Users. This tab is visible only to admin accounts. Admins can create users, edit usernames and roles, set or reset passwords, force password changes, and delete users. The app prevents deleting your own account, removing your own admin role, or deleting/demoting the last admin account.

## Bulk Import

Open Admin, then Bulk Import. English-only rows are translated automatically. English/French pairs can still be used when you want to control the French text:

```text
apple,pomme
house,maison
I would like coffee,je voudrais du cafe
```

Automatic translation uses a real external provider from PHP. If the provider is unreachable or cannot translate a row, that row is counted as failed rather than saved with fake text.

## Studying Flash Cards

Open Flash Cards, set the F-E / E-F switch, and click Start. The browser fetches active, incomplete cards for the logged-in user's own vocabulary list, shuffles them in memory, and shows one card at a time.

- F-E shows the French word first, then Reveal English shows the answer.
- E-F shows the English word first, then Reveal French shows the answer.
- The left and right arrow buttons on the card move through the current session deck.
- The speaker button always plays the French pronunciation when TTS is configured by an admin.
- Next advances through the current randomized deck.
- Stop clears the active session.
- Checking the box marks the card completed, removes it from the current session, and keeps it out of future sessions.
- Reset Completed in Admin or the empty state returns completed cards to the study pool.

## TTS Configuration

Admin users can open Config or Admin > Config. Regular users cannot see or run config pages, but they can use the speaker button on flashcards when an admin has enabled and configured TTS. The app supports OpenAI-compatible `/v1/audio/speech` providers and can switch between OpenAI and the local llama.cpp/OuteTTS wrapper.

Default values:

```text
Provider: openai
Base URL: https://api.openai.com
Model: tts-1
Voice: alloy
Speed: 1.0
```

Local llama.cpp/OuteTTS defaults:

```text
Provider: llamacpp
Base URL: http://localhost:8082
Model: Llama-OuteTTS-1.0-1B-Q8_0.gguf
Voice: EN-FEMALE-1-NEUTRAL
Speed: 1.0
```

The API key is stored only in the server-side `settings` table and is never sent to JavaScript. After saving, the UI masks the key. Browser requests go to [api/pronounce.php](api/pronounce.php), and PHP calls the provider server-side.

Audio files are cached under `storage/tts/` as MP3 for OpenAI-compatible cloud providers or WAV for the local wrapper. Files older than 24 hours are removed by cleanup logic when TTS is used.

## Local OuteTTS Wrapper

The optional local TTS stack lives in [llamacpp-fr](llamacpp-fr). Place `Llama-OuteTTS-1.0-1B-Q8_0.gguf` in `llamacpp-fr/models/`, then from that directory run:

```bash
docker compose up -d --build
```

The stack exposes llama.cpp on port 8081 and the OpenAI-style wrapper on port 8082. Configure FrenchFlash with provider `llamacpp` and base URL `http://localhost:8082`.

## Security Notes

- All protected pages call `require_login()`.
- Forced password change is enforced after login.
- Sessions use HttpOnly cookies, SameSite=Lax, strict mode, and secure cookies when HTTPS is active.
- Every AJAX endpoint validates CSRF tokens.
- Every vocabulary-specific endpoint checks ownership by `user_id`; users cannot view or modify another user's vocabulary.
- All database access uses PDO prepared statements.
- User output is escaped with `htmlspecialchars()` or rendered with DOM text APIs.
- Production deployments should use HTTPS and stronger database credentials.

## Troubleshooting

- Blank page: check Apache/PHP logs in `/var/log/apache2/`.
- Database errors: confirm credentials in [includes/config.php](includes/config.php) match MariaDB grants.
- Translation fails: confirm `php-curl` is installed and the server can reach `api.mymemory.translated.net` over HTTPS.
- TTS fails: confirm `php-curl` is installed, TTS is enabled, the API key is valid, and the provider supports `/v1/audio/speech`.
- Local TTS fails: confirm `llamacpp-fr` is running, `http://localhost:8082/health` returns `{"status":"ok"}`, and `/debug/generate?text=bonjour` reports nonzero audio codebook counts.
- Audio does not play: browsers may block playback if the click did not originate from a direct user action.
- Bootstrap not styled: confirm the server can reach `cdn.jsdelivr.net`, or self-host Bootstrap assets and update [includes/header.php](includes/header.php).
- Cannot write audio files: run `sudo chown -R www-data:www-data /var/www/html/frenchflash/storage` and `sudo chmod -R 775 /var/www/html/frenchflash/storage`.

## File Structure

```text
api/
  get_cards.php
  mark_completed.php
  increment_shown.php
  reset_completed.php
  pronounce.php
  preferences.php
  users.php
  vocabulary.php
assets/
  css/input.css
  css/output.css
  js/app.js
  js/flashcards.js
  js/admin.js
  js/config.js
  icons/
database/schema.sql
includes/
  auth.php
  config.php
  csrf.php
  db.php
  footer.php
  header.php
  settings.php
  translation.php
  toast.php
  tts.php
llamacpp-fr/
  api/
  docker-compose.yaml
storage/tts/
admin.php
change_password.php
config.php
dashboard.php
flashcards.php
index.php
login.php
logout.php
install.sh
README.md
```
