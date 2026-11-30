#!/usr/bin/env bash
# Run the smoke and integration PHPUnit suites against ClassicPress in Docker.
#
# Usage: tools/test-classicpress.sh
# Env:   CP_TAG  ClassicPress dev repo tag to test against (default 2.7.4+dev)
#        PHP_TAG PHP Docker image tag (default 8.3-cli)
#        PLUGIN_DIR Plugin checkout to test (default: this repo)
set -e

readonly CP_TAG="${CP_TAG:-2.7.4+dev}"
readonly PHP_TAG="${PHP_TAG:-8.3-cli}"
readonly CP_REPO="https://github.com/ClassicPress/ClassicPress.git"
readonly PLUGIN_DIR="${PLUGIN_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
readonly WORK_DIR="$(mktemp -d)"
readonly CP_DIR="$WORK_DIR/classicpress"
readonly NETWORK="classic-cache-test-$$"
readonly DB_CONTAINER="classic-cache-test-db-$$"
readonly DB_PASSWORD="password"
readonly DB_NAME="classicpress_tests"

__main() {
	trap __cleanup EXIT
	__fetch_classicpress
	__write_tests_config
	__start_database
	__wait_for_database
	__run_tests
}

__fetch_classicpress() {
	echo "Fetching ClassicPress $CP_TAG"
	git clone --quiet --depth 1 --branch "$CP_TAG" "$CP_REPO" "$CP_DIR"
}

# The ClassicPress test bootstrap reads wp-tests-config.php from the repo root.
__write_tests_config() {
	cat > "$CP_DIR/wp-tests-config.php" <<EOF
<?php
define( 'ABSPATH', '/classicpress/src/' );
define( 'DB_NAME', '$DB_NAME' );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', '$DB_PASSWORD' );
define( 'DB_HOST', '$DB_CONTAINER' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
\$table_prefix = 'cptests_';
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Classic Cache Tests' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
// A cache site sets this in wp-config.php. AdminTabsRenderTest needs it.
define( 'WP_CACHE', true );
EOF
}

__start_database() {
	echo "Starting MariaDB"
	docker network create "$NETWORK" > /dev/null
	docker run --detach --rm \
		--name "$DB_CONTAINER" \
		--network "$NETWORK" \
		--env MARIADB_ROOT_PASSWORD="$DB_PASSWORD" \
		--env MARIADB_DATABASE="$DB_NAME" \
		mariadb:11.8 > /dev/null
}

__wait_for_database() {
	echo "Waiting for MariaDB"
	for attempt in $(seq 1 30); do
		if docker exec "$DB_CONTAINER" mariadb -uroot -p"$DB_PASSWORD" -e "SELECT 1" > /dev/null 2>&1; then
			return
		fi
		sleep 2
	done
	echo "MariaDB did not start" >&2
	exit 1
}

# Composer runs with --no-scripts and --no-plugins, so no dependency code runs at install time.
__run_tests() {
	echo "Running tests on ClassicPress $CP_TAG with PHP $PHP_TAG"
	docker run --rm \
		--network "$NETWORK" \
		--volume "$PLUGIN_DIR":/plugin \
		--volume "$CP_DIR":/classicpress \
		--volume "$WORK_DIR":/work \
		--env WP_TESTS_DIR=/classicpress/tests/phpunit \
		--env COMPOSER_VENDOR_DIR=/work/vendor \
		--workdir /plugin \
		"php:$PHP_TAG" \
		bash -c '
			set -e
			apt-get update -qq > /dev/null
			apt-get install -y -qq git unzip libpng-dev libjpeg-dev libzip-dev > /dev/null
			docker-php-ext-install -j4 mysqli gd > /dev/null
			curl -sS https://getcomposer.org/installer | php -- --quiet --install-dir=/usr/local/bin --filename=composer
			composer install --no-scripts --no-plugins --no-progress --quiet --ignore-platform-reqs
			ln -sfn /work/vendor /plugin/vendor
			echo "== Smoke suite"
			/work/vendor/bin/phpunit -c phpunit.9.xml.dist
			echo "== Integration suite"
			/work/vendor/bin/phpunit -c phpunit-integration.9.xml.dist
		'
}

# The test container writes as root, so delete its files from a container too.
__cleanup() {
	rm -f "$PLUGIN_DIR/vendor"
	docker rm --force "$DB_CONTAINER" > /dev/null 2>&1 || true
	docker network rm "$NETWORK" > /dev/null 2>&1 || true
	docker run --rm --volume "$WORK_DIR":/work "php:$PHP_TAG" rm -rf /work/classicpress /work/vendor
	rm -rf "$WORK_DIR"
}

__main "$@"
