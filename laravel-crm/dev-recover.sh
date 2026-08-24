#!/usr/bin/env bash
# One-shot recovery after a container reset (reinstalls PHP+MariaDB+Composer, DB, seed, services).
set -e
cd /app/laravel-crm

echo "==> [1/7] system packages"
sudo apt-get update -qq >/dev/null 2>&1 || true
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -qq \
  php8.2 php8.2-cli php8.2-mbstring php8.2-xml php8.2-curl php8.2-mysql php8.2-zip php8.2-gd php8.2-bcmath php8.2-intl php8.2-sqlite3 \
  mariadb-server mariadb-client unzip >/dev/null 2>&1 || true

echo "==> [2/7] composer"
if ! command -v composer >/dev/null 2>&1; then
  php -r "copy('https://getcomposer.org/installer','/tmp/ci.php');"
  sudo php /tmp/ci.php --install-dir=/usr/local/bin --filename=composer >/dev/null 2>&1
fi

echo "==> [3/7] mariadb"
sudo mkdir -p /var/run/mysqld && sudo chown -R mysql:mysql /var/run/mysqld /var/lib/mysql
if [ ! -d /var/lib/mysql/mysql ]; then
  sudo mariadb-install-db --user=mysql --datadir=/var/lib/mysql >/dev/null 2>&1
fi

echo "==> [4/7] supervisor programs"
sudo cp -f /app/laravel-crm/.supervisor-crm.conf /etc/supervisor/conf.d/crm.conf 2>/dev/null || true
sudo supervisorctl stop frontend >/dev/null 2>&1 || true
sudo supervisorctl reread >/dev/null 2>&1 || true
sudo supervisorctl update >/dev/null 2>&1 || true
sudo supervisorctl restart crm-mariadb >/dev/null 2>&1 || true
sleep 8

echo "==> [5/7] db + user"
sudo mysql -e "CREATE DATABASE IF NOT EXISTS crm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER IF NOT EXISTS 'crm'@'localhost' IDENTIFIED BY 'crmpass'; GRANT ALL PRIVILEGES ON crm.* TO 'crm'@'localhost'; FLUSH PRIVILEGES;"

echo "==> [6/7] composer install + migrate/seed"
[ -d vendor ] || composer install --no-interaction --prefer-dist --no-dev >/dev/null 2>&1
TABLES=$(mysql -ucrm -pcrmpass crm -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='crm';" 2>/dev/null || echo 0)
if [ "$TABLES" -lt 5 ]; then
  php artisan migrate:fresh --seed --force && php artisan db:seed --class=CvfInventorySeeder --force
fi

echo "==> [7/7] restart app + mark onboarding complete"
sudo supervisorctl restart crm-laravel crm-proxy >/dev/null 2>&1 || true
sleep 5
API=http://localhost:3000/crm-api/v1
TOKEN=$(curl -s -X POST $API/auth/login -H "Content-Type: application/json" -d '{"email":"admin@crm.local","password":"Admin@12345"}' | php -r "echo json_decode(file_get_contents('php://stdin'))->token ?? '';")
[ -n "$TOKEN" ] && curl -s -X PUT $API/onboarding -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" -d '{"completed":true}' >/dev/null
echo "DONE. App: http://localhost:3000  (admin@crm.local / Admin@12345)"
