#!/bin/sh
set -e

case "${FEDE_ACTIVE:-false}" in
    true|false) ;;
    *) echo "FEDE_ACTIVE must be true or false" >&2; exit 1 ;;
esac

cat <<EOF > /var/www/frontend/config.js
window.APP_CONFIG = {
    API_URL: "${API_URL}",
    FRONT_URL: "${FRONT_URL}",
    FEDE_ACTIVE: "${FEDE_ACTIVE:-false}",
};
EOF

exec nginx -g 'daemon off;'