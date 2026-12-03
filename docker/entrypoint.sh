#!/bin/sh
# Starts the portal's container (T26), then hands over to Apache.
set -e

# Apache listens where Render says (PORT, 10000 by default)
export PORT="${PORT:-10000}"

# The database's CA certificate. On Render it is a Secret File (/etc/secrets/ca.pem,
# DB_SSL_CA points at it); given as text in DB_SSL_CA_PEM instead, it is written here.
if [ -z "$DB_SSL_CA" ] && [ -n "$DB_SSL_CA_PEM" ]; then
    printf '%s\n' "$DB_SSL_CA_PEM" > /tmp/db-ca.pem
    export DB_SSL_CA=/tmp/db-ca.pem
fi

# Render's secret files can be readable by root only, while Apache's PHP runs as
# www-data: without this copy every connection fails with "Cannot connect to MySQL
# using SSL". This script still runs as root, so it gives PHP a readable copy.
if [ -n "$DB_SSL_CA" ] && [ -f "$DB_SSL_CA" ]; then
    cp "$DB_SSL_CA" /usr/local/etc/db-ca.pem
    chmod 0644 /usr/local/etc/db-ca.pem
    export DB_SSL_CA=/usr/local/etc/db-ca.pem
fi

exec "$@"
