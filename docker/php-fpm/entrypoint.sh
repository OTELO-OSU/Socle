#!/bin/sh
set -e

# Clés JWT (volume jwt_keys) : générées si absentes, régénérées si elles ne s'ouvrent pas avec
# JWT_PASSPHRASE (passphrase modifiée dans .env après la première génération). Sans cela,
# toute connexion échoue avec « JWTEncodeFailureException ». Régénérer les clés invalide
# seulement les sessions en cours : les utilisateurs doivent se reconnecter.
CLE_PRIVEE=/var/www/backend/config/jwt/private.pem
etat_cle=0
php -r '
    $f = $argv[1];
    if (!is_file($f)) { exit(1); }
    exit(openssl_pkey_get_private("file://" . $f, (string) getenv("JWT_PASSPHRASE")) ? 0 : 2);
' "$CLE_PRIVEE" || etat_cle=$?

if [ "$etat_cle" -ne 0 ]; then
    if [ "$etat_cle" -eq 1 ]; then
        echo "[socle] Clés JWT absentes : génération."
    else
        echo "[socle] ATTENTION : la clé JWT ne s'ouvre pas avec JWT_PASSPHRASE (passphrase modifiée ?) : régénération des clés, les utilisateurs devront se reconnecter."
    fi
    php bin/console lexik:jwt:generate-keypair --overwrite --no-interaction
    chown www-data:www-data /var/www/backend/config/jwt/*.pem
    chmod 640 "$CLE_PRIVEE"
    # La commande a tourné en root : on rend à www-data les fichiers de cache éventuellement créés
    chown -R www-data:www-data /var/www/backend/var
fi

# crond hérite de l'environnement du conteneur (APP_ENV, DATABASE_URL, ...) pour les tâches planifiées
crond -b -l 8 -L /dev/stdout

exec "$@"
