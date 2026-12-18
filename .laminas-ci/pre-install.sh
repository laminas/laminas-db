#!/bin/bash

WORKING_DIRECTORY=$2
JOB=$3
PHP_VERSION=$(echo "${JOB}" | jq -r '.php')


if [ ! -z "$GITHUB_BASE_REF" ] && [[ "$GITHUB_BASE_REF" =~ ^[0-9]+\.[0-9] ]]; then
  readarray -td. TARGET_BRANCH_VERSION_PARTS <<<"${GITHUB_BASE_REF}.";
  unset 'TARGET_BRANCH_VERSION_PARTS[-1]';
  declare -a TARGET_BRANCH_VERSION_PARTS
  MAJOR_OF_TARGET_BRANCH=${TARGET_BRANCH_VERSION_PARTS[0]}
  MINOR_OF_TARGET_BRANCH=${TARGET_BRANCH_VERSION_PARTS[1]}

  export COMPOSER_ROOT_VERISON="${MAJOR_OF_TARGET_BRANCH}.${MINOR_OF_TARGET_BRANCH}.99"
  echo "Exported COMPOSER_ROOT_VERISON as ${COMPOSER_ROOT_VERISON}"
fi

# Install the sqlsrv extension.
# The laminas CI container installs extensions from apt (ondrej/php PPA), but there is no
# php8.6-sqlsrv package. Starting with msphpsql 5.14.0 (the first release supporting PHP 8.6),
# releases are distributed via PIE instead of PECL, so build it with PIE for PHP 8.6.
# See https://github.com/microsoft/msphpsql/releases/tag/v5.14.0
if [[ "${PHP_VERSION}" == "8.6" ]]; then
  echo "Installing sqlsrv for PHP ${PHP_VERSION} via PIE"
  apt-get update -qq
  apt-get install -yqq "php${PHP_VERSION}-dev" unixodbc-dev build-essential autoconf

  curl -fsSL -o /usr/local/bin/pie https://github.com/php/pie/releases/latest/download/pie.phar
  chmod +x /usr/local/bin/pie

  "php${PHP_VERSION}" /usr/local/bin/pie install \
    --with-php-config="/usr/bin/php-config${PHP_VERSION}" \
    microsoft/sqlsrv

  # Make sure the extension is enabled for all SAPIs
  if ! "php${PHP_VERSION}" -m | grep -qi '^sqlsrv$'; then
    echo "extension=sqlsrv.so" > "/etc/php/${PHP_VERSION}/mods-available/sqlsrv.ini"
    phpenmod -v "${PHP_VERSION}" sqlsrv
  fi
else
  echo "Installing sqlsrv for PHP ${PHP_VERSION} via apt"
  apt-get update -qq
  DEBIAN_FRONTEND=noninteractive apt-get install -yqq \
    -o Dpkg::Options::="--force-confdef" -o Dpkg::Options::="--force-confold" \
    "php${PHP_VERSION}-sqlsrv"
fi

"php${PHP_VERSION}" -m | grep -qi '^sqlsrv$' || { echo "sqlsrv extension failed to install"; exit 1; }
