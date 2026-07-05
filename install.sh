#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/html/frenchflash"
APP_URL="http://localhost/frenchflash/"
DB_NAME="frenchflash"
DB_USER="apache"
DB_PASS="apache"
DB_HOST="localhost"
ADMIN_USER="admin"
ADMIN_PASS="ChangeMe123!"
WEB_USER="www-data"
WEB_GROUP="www-data"

SOURCE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

require_command() {
  if ! command -v "$1" >/dev/null 2>&1; then
    echo "Required command '$1' was not found. Install/configure it first, then re-run this script."
    exit 1
  fi
}

run_mysql() {
  if [[ "${EUID:-$(id -u)}" -eq 0 ]]; then
    mysql "$@"
  else
    sudo mysql "$@"
  fi
}

run_privileged() {
  if [[ "${EUID:-$(id -u)}" -eq 0 ]]; then
    "$@"
  else
    sudo "$@"
  fi
}

require_command mysql
require_command php

echo "Configuring French Flash Cards application only."
echo "No packages will be installed, removed, upgraded, or replaced."

if [[ "$SOURCE_DIR" != "$APP_DIR" ]]; then
  echo "Copying application files to $APP_DIR..."
  run_privileged mkdir -p "$APP_DIR"
  run_privileged cp -a "$SOURCE_DIR"/. "$APP_DIR"/
else
  echo "Application is already in $APP_DIR."
fi

echo "Creating writable storage directory..."
run_privileged mkdir -p "$APP_DIR/storage/tts"

echo "Writing database configuration to includes/config.php..."
CONFIG_FILE="$APP_DIR/includes/config.php"
if [[ ! -f "$CONFIG_FILE" ]]; then
  echo "Missing $CONFIG_FILE"
  exit 1
fi

run_privileged sed -i \
  -e "s/const DB_HOST = '.*';/const DB_HOST = '$DB_HOST';/" \
  -e "s/const DB_NAME = '.*';/const DB_NAME = '$DB_NAME';/" \
  -e "s/const DB_USER = '.*';/const DB_USER = '$DB_USER';/" \
  -e "s/const DB_PASS = '.*';/const DB_PASS = '$DB_PASS';/" \
  "$CONFIG_FILE"

echo "Creating database and database user..."
run_mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'$DB_HOST' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'$DB_HOST' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'$DB_HOST';
FLUSH PRIVILEGES;
SQL

echo "Importing schema..."
run_mysql "$DB_NAME" < "$APP_DIR/database/schema.sql"

echo "Creating default admin user if it does not already exist..."
ADMIN_HASH="$(ADMIN_PASS_ENV="$ADMIN_PASS" php -r 'echo password_hash(getenv("ADMIN_PASS_ENV"), PASSWORD_DEFAULT);')"
run_mysql "$DB_NAME" <<SQL
INSERT IGNORE INTO users (username, password_hash, role, force_password_change)
VALUES ('$ADMIN_USER', '$ADMIN_HASH', 'admin', 1)
SQL

echo "Seeding default TTS settings for the admin user..."
run_mysql "$DB_NAME" <<SQL
INSERT INTO settings (user_id, setting_key, setting_value)
SELECT u.id, defaults.setting_key, defaults.setting_value
FROM users u
JOIN (
  SELECT 'tts_enabled' AS setting_key, '0' AS setting_value
  UNION ALL SELECT 'ui_dark_mode', '0'
  UNION ALL SELECT 'tts_provider', 'openai'
  UNION ALL SELECT 'tts_base_url', 'https://api.openai.com'
  UNION ALL SELECT 'tts_model', 'tts-1'
  UNION ALL SELECT 'tts_voice', 'alloy'
  UNION ALL SELECT 'tts_speed', '1.0'
  UNION ALL SELECT 'tts_openai_base_url', 'https://api.openai.com'
  UNION ALL SELECT 'tts_openai_model', 'tts-1'
  UNION ALL SELECT 'tts_openai_voice', 'alloy'
  UNION ALL SELECT 'tts_openai_speed', '1.0'
  UNION ALL SELECT 'tts_llamacpp_base_url', 'http://localhost:8082'
  UNION ALL SELECT 'tts_llamacpp_model', 'Llama-OuteTTS-1.0-1B-Q8_0.gguf'
  UNION ALL SELECT 'tts_llamacpp_voice', 'EN-FEMALE-1-NEUTRAL'
  UNION ALL SELECT 'tts_llamacpp_speed', '1.0'
) defaults
WHERE u.username = '$ADMIN_USER'
ON DUPLICATE KEY UPDATE setting_value = settings.setting_value;
SQL

echo "Setting application permissions..."
if id "$WEB_USER" >/dev/null 2>&1; then
  run_privileged chown -R "$WEB_USER:$WEB_GROUP" "$APP_DIR/storage"
  run_privileged find "$APP_DIR" -type d -exec chmod 755 {} \;
  run_privileged find "$APP_DIR" -type f -exec chmod 644 {} \;
  run_privileged chmod -R 775 "$APP_DIR/storage"
else
  echo "Web user $WEB_USER not found; skipped ownership changes."
fi

cat <<EOF

French Flash Cards configuration complete.

No system packages were installed, removed, upgraded, or replaced.

URL:
  $APP_URL

Database:
  Host: $DB_HOST
  Name: $DB_NAME
  User: $DB_USER
  Password: $DB_PASS

Default admin login:
  Username: $ADMIN_USER
  Password: $ADMIN_PASS

The first login for a newly created admin user will force a password change.
If the admin user already existed, its password was left unchanged.

EOF
