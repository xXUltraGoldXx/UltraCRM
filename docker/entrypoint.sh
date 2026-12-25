#!/bin/sh
set -eu

data=/var/lib/crm
mkdir -p "$data/jwt"

# Generated on first start and kept in the volume. APP_SECRET also encrypts
# the stored mail credentials, so losing it makes them unreadable.
if [ ! -f "$data/secrets.env" ]; then
    (
        umask 077
        php -r 'printf("APP_SECRET=%s\nJWT_PASSPHRASE=%s\n", bin2hex(random_bytes(32)), bin2hex(random_bytes(32)));' > "$data/secrets.env"
    )
fi
. "$data/secrets.env"
export APP_SECRET JWT_PASSPHRASE
chown -R www-data:www-data "$data/jwt" var

tries=0
until crm-console dbal:run-sql -q 'SELECT 1' >/dev/null 2>&1; do
    tries=$((tries + 1))
    if [ "$tries" -ge 60 ]; then
        echo "Database not reachable, check DATABASE_URL." >&2
        exit 1
    fi
    sleep 2
done

crm-console lexik:jwt:generate-keypair --skip-if-exists

# Creates the schema on an empty database only. Upgrades never happen
# automatically, see README.
if ! crm-console dbal:run-sql -q 'SELECT 1 FROM tenant LIMIT 1' >/dev/null 2>&1; then
    crm-console doctrine:schema:create
fi

crm-console app:setup --company="${CRM_COMPANY:-Meine Firma}" --username="${CRM_ADMIN_USER:-admin}"

if [ "${CRM_DEMO:-0}" = "1" ]; then
    crm-console app:demo:laden
fi

exec "$@"
