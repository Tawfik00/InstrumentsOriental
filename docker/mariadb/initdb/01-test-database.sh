#!/bin/bash
# Base de test (env=test de Symfony) : Doctrine ajoute le suffixe « _test » au nom de la
# base de DATABASE_URL (dbname_suffix dans config/packages/doctrine.yaml), soit « app_test »,
# voire « app_test<TEST_TOKEN> » avec ParaTest.
#
# Ce script n'est exécuté par l'image MariaDB que sur un volume VIERGE (premier démarrage).
# Sur un volume existant, appliquer manuellement le même SQL avec le compte root
# (voir docs/devops/ quand docker-setup.md existera).
#
# Droits accordés sur le motif `<base>\_test%` : couvre la base de test et ses variantes ParaTest,
# et permet à doctrine:database:create de la créer. Aucun droit sur d'autres bases.
set -euo pipefail

DB="${MARIADB_DATABASE:?MARIADB_DATABASE non défini}"
USER_NAME="${MARIADB_USER:?MARIADB_USER non défini}"

mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB}_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${DB}\\_test%\`.* TO '${USER_NAME}'@'%';
FLUSH PRIVILEGES;
SQL
