ssh user@IP_Address
sudo -i

export SITE_USER='erp.gwosevo.com_cwqrsff9a4'
export PHP_BIN='/opt/plesk/php/8.4/bin/php'
APP='/var/www/vhosts/erp.gwosevo.com/httpdocs/gwosevo-erp'
cd "$APP"

git status --short --branch
git fetch origin
git log -1 --oneline HEAD
git log -1 --oneline origin/v2
git diff --stat HEAD..origin/v2
git pull --ff-only origin v2

node --version
npm --version
npm ci
npm run build

artisan() {
  sudo -u "$SITE_USER" -- "$PHP_BIN" "$APP/artisan" "$@"
}

artisan migrate:status --no-ansi
artisan migrate --force
artisan db:seed --class=IdentitySeeder --force

artisan config:clear
artisan route:clear
artisan view:clear
artisan event:clear

artisan queue:restart
# If Horizon is running:
artisan horizon:terminate

artisan horizon:status

curl -sS -o /dev/null -w 'HTTP %{http_code}\n' https://erp.gwosevo.com
artisan migrate:status --no-ansi

curl -fsS --max-time 15 -o /dev/null \
  -w 'ERP health: HTTP %{http_code}\n' https://erp.gwosevo.com/up

  artisan tinker --execute='dump(config("queue.default"));'
pgrep -af 'artisan (horizon|queue:work|queue:listen)'
command -v supervisorctl >/dev/null && supervisorctl status