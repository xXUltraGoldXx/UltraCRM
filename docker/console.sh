#!/bin/sh
# bin/console with the generated secrets, running as the web server user.
set -eu
. /var/lib/crm/secrets.env
export APP_SECRET JWT_PASSPHRASE
cd /var/www/crm/api
exec runuser -u www-data -- php bin/console "$@"
