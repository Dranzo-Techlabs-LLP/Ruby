#!/bin/bash
# ------------------------------------------------------------------
#  Rubys Admin: first-time setup of an admin in a folder of rubyserenity.com
#  (cPanel account rubydranzo; its domain was ruby.dranzo.com until 2026-12-03). Run as root in WHM Terminal:
#
#    bash setup-hosted-admin.sh <folder> <db-suffix> <bundle.zip>
#    bash setup-hosted-admin.sh teaktown tt ruby-teaktown-20261201.zip
#    bash setup-hosted-admin.sh whisperingwillows ww ruby-whisperingwillows-20261201.zip
#
#  Creates, for that admin only:
#    - MySQL database rubydranzo_<suffix> and user rubydranzo_<suffix>app (random password,
#      generated here and written only to config.php; never printed)
#    - public_html/<folder>/admin and public_html/<folder>/api from the bundle
#    - public_html/<folder>/api/config.php (mode 600)
#    - ~/<folder>_admin_uploads (outside the web folder)
#  then runs the installer once (tables, roles, invoice settings and admin@ruby.com with a
#  random password nobody sees), deletes install.php and removes the seed list from config.php.
#  Set the real password afterwards with set-admin-password.php.
#
#  Refuses to run when the folder, database or user already exists. Never touches
#  public_html itself (its group must stay `nobody`), the portal files or any other account.
# ------------------------------------------------------------------
set -euo pipefail

FOLDER=${1:?folder}; SFX=${2:?db suffix}; BUNDLE=${3:?bundle zip}
ACCT=rubydranzo
HOME_DIR=/home/$ACCT
WEB=$HOME_DIR/public_html
DEST=$WEB/$FOLDER
DB=${ACCT}_${SFX}
DBUSER=${ACCT}_${SFX}app
UPLOADS=$HOME_DIR/${FOLDER}_admin_uploads

[[ $FOLDER =~ ^[a-z]+$ && $SFX =~ ^[a-z]+$ ]] || { echo "folder and suffix: lowercase letters only"; exit 1; }
[[ -f $BUNDLE ]] || { echo "bundle not found: $BUNDLE"; exit 1; }
[[ -e $DEST ]] && { echo "$DEST already exists; nothing changed"; exit 1; }
mysql -N -e "SHOW DATABASES LIKE '$DB'" | grep -q . && { echo "database $DB already exists; nothing changed"; exit 1; }
mysql -N -e "SELECT 1 FROM mysql.user WHERE user='$DBUSER'" | grep -q . && { echo "MySQL user $DBUSER already exists; nothing changed"; exit 1; }

# Unpack into a scratch folder first and check it
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
unzip -q "$BUNDLE" -d "$TMP"
for f in admin/index.html admin/.htaccess api/index.php api/lib.php api/install.php api/.htaccess; do
  [[ -f $TMP/$FOLDER/$f ]] || { echo "bundle is missing $FOLDER/$f; nothing changed"; exit 1; }
done
[[ -e $TMP/$FOLDER/api/config.php ]] && { echo "bundle must not contain config.php; nothing changed"; exit 1; }
php -l "$TMP/$FOLDER/api/lib.php" >/dev/null

# Database and user (cPanel keeps track of both, so they show in the account's MySQL page)
DBPASS=$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c 32)
ADMINPW=$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c 24)
INSTALLKEY=$(openssl rand -hex 24)
uapi --user=$ACCT Mysql create_database name="$DB" | grep -q 'status: 1' || { echo "could not create $DB"; exit 1; }
uapi --user=$ACCT Mysql create_user name="$DBUSER" password="$DBPASS" | grep -q 'status: 1' || { echo "could not create $DBUSER"; exit 1; }
uapi --user=$ACCT Mysql set_privileges_on_database user="$DBUSER" database="$DB" privileges='ALL PRIVILEGES' | grep -q 'status: 1' \
  || { echo "could not grant $DBUSER on $DB"; exit 1; }

# Files
cp -a "$TMP/$FOLDER" "$DEST"
mkdir -p "$UPLOADS"
umask 077
cat > "$DEST/api/config.php" <<PHP
<?php
// Settings for the $FOLDER admin at https://rubyserenity.com/$FOLDER/admin/
// Written by setup-hosted-admin.sh on $(date -u +%Y-%m-%d). Server-side only; never part of a release.
declare(strict_types=1);

const DB_HOST = 'localhost';
const DB_PORT = 3306;
const DB_NAME = '$DB';
const DB_USER = '$DBUSER';
const DB_PASS = '$DBPASS';
const DB_CHARSET = 'utf8mb4';

const INSTALL_KEY = '$INSTALLKEY';

// First sign-in account, created by install.php (removed again right after it runs).
const SEED_ACCOUNTS = [
  ['u1', 'Administrator', 'admin@ruby.com', '$ADMINPW', 'Administrator'],
];

const ENQUIRY_TO_EMAIL = '';
const ENQUIRY_FROM_EMAIL = '';
const ENQUIRY_LOG_ONLY = false;

// The admin page and the API share this origin.
const ALLOWED_ORIGINS = [
  'https://rubyserenity.com',
];

// Uploads (ID proofs, bills, deposit slips) outside the web folder.
const UPLOAD_DIR = '$UPLOADS';
PHP
unset DBPASS ADMINPW
chown -R $ACCT:$ACCT "$DEST" "$UPLOADS"
# Zips made on Windows carry 777; folders 755, files 644, config 600.
find "$DEST" -type d -exec chmod 755 {} +
find "$DEST" -type f -exec chmod 644 {} +
chmod 700 "$UPLOADS"
chmod 600 "$DEST/api/config.php"

# Install as the account's user, then remove the installer and the seed password
su -s /bin/sh $ACCT -c "php $DEST/api/install.php"
rm -f "$DEST/api/install.php"
php -r '
  $f = $argv[1]; $s = file_get_contents($f);
  $s = preg_replace("/const SEED_ACCOUNTS = \[.*?\];/s", "const SEED_ACCOUNTS = []; // admin@ruby.com was created on install; set its password with set-admin-password.php", $s, 1, $n);
  if ($n !== 1) { fwrite(STDERR, "could not clear SEED_ACCOUNTS\n"); exit(1); }
  file_put_contents($f, $s);
' "$DEST/api/config.php"
php -l "$DEST/api/config.php" >/dev/null

echo
echo "== $FOLDER ready: https://rubyserenity.com/$FOLDER/admin/  (database $DB)"
echo "   admin page: $(curl -s -o /dev/null -w '%{http_code}' https://rubyserenity.com/$FOLDER/admin/)"
echo "   API login check (expect 401): $(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Content-Type: application/json' -d '{}' https://rubyserenity.com/$FOLDER/api/login)"
echo "   Next: php set-admin-password.php $DEST/api"
